<?php
declare(strict_types=1);

/**
 * GitHub Auto-Update Checker & Fast-Forward Pull Engine for MoodLAP.
 *
 * - Stores check cache and lock files in sys_get_temp_dir() so the git working tree stays clean.
 * - Uses proc_open() with argument arrays (no shell interpolation) and command timeout.
 * - Only pulls via `git pull --ff-only` when the working tree has no uncommitted changes.
 */

function updater_repo_root(): string
{
    return dirname(__DIR__, 2);
}

function updater_cache_path(): string
{
    $hash = substr(md5(updater_repo_root()), 0, 12);
    return rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'moodlap_updater_' . $hash . '.json';
}

function updater_lock_path(): string
{
    $hash = substr(md5(updater_repo_root()), 0, 12);
    return rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'moodlap_updater_' . $hash . '.lock';
}

/**
 * Locate the git binary (supports Laragon/Windows paths even if Apache PATH omits git).
 */
function updater_find_git_bin(): ?string
{
    static $cached = false;
    if ($cached !== false) {
        return $cached;
    }

    $candidates = [];
    $envBin = getenv('MOODLAP_GIT_BIN');
    if (is_string($envBin) && trim($envBin) !== '') {
        $candidates[] = trim($envBin);
    }
    $candidates[] = 'git';

    if (DIRECTORY_SEPARATOR === '\\') {
        $winPaths = [
            'C:\\Program Files\\Git\\cmd\\git.exe',
            'C:\\Program Files\\Git\\bin\\git.exe',
            'C:\\Program Files (x86)\\Git\\cmd\\git.exe',
            'C:\\laragon\\bin\\git\\bin\\git.exe',
            'C:\\laragon\\bin\\git\\cmd\\git.exe',
            'D:\\laragon\\bin\\git\\bin\\git.exe',
            'D:\\SOFTWARE\\laragon\\bin\\git\\bin\\git.exe',
            'D:\\SOFTWARE\\laragon\\bin\\git\\cmd\\git.exe',
        ];
        foreach ($winPaths as $p) {
            if (is_file($p)) {
                $candidates[] = $p;
            }
        }
    }

    foreach ($candidates as $bin) {
        $res = updater_run_process([$bin, '--version'], updater_repo_root(), 5);
        if ($res['exit_code'] === 0 && stripos($res['stdout'], 'git version') !== false) {
            $cached = $bin;
            return $cached;
        }
    }

    $cached = null;
    return null;
}

/**
 * Execute a process safely with timeout (seconds).
 *
 * @param string[] $cmd
 * @return array{exit_code:int, stdout:string, stderr:string, timed_out:bool}
 */
function updater_run_process(array $cmd, string $cwd, int $timeoutSec = 20): array
{
    if (!function_exists('proc_open')) {
        return ['exit_code' => -1, 'stdout' => '', 'stderr' => 'proc_open is disabled', 'timed_out' => false];
    }

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $env = null;
    // Prevent git from hanging on interactive credential prompts
    $currentEnv = getenv();
    if (is_array($currentEnv)) {
        $env = $currentEnv;
        $env['GIT_TERMINAL_PROMPT'] = '0';
        $env['GCM_INTERACTIVE'] = 'never';
    }

    $proc = @proc_open($cmd, $descriptors, $pipes, $cwd, $env);
    if (!is_resource($proc)) {
        return ['exit_code' => -1, 'stdout' => '', 'stderr' => 'Failed to start process', 'timed_out' => false];
    }

    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);

    $stdout = '';
    $stderr = '';
    $timedOut = false;
    $deadline = microtime(true) + max(1, $timeoutSec);

    while (true) {
        $stdout .= (string) stream_get_contents($pipes[1]);
        $stderr .= (string) stream_get_contents($pipes[2]);

        $status = proc_get_status($proc);
        if (!$status['running']) {
            break;
        }
        if (microtime(true) >= $deadline) {
            $timedOut = true;
            @proc_terminate($proc);
            break;
        }
        usleep(50000); // 50ms
    }

    $stdout .= (string) stream_get_contents($pipes[1]);
    $stderr .= (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    $exitCode = proc_close($proc);
    if ($timedOut) {
        $exitCode = 124;
    }

    return [
        'exit_code' => $exitCode,
        'stdout' => trim($stdout),
        'stderr' => trim($stderr),
        'timed_out' => $timedOut,
    ];
}

/**
 * Run a git command in the repository root.
 *
 * @param string[] $args
 */
function updater_git(array $args, int $timeoutSec = 20): array
{
    $bin = updater_find_git_bin();
    if ($bin === null) {
        return ['exit_code' => -1, 'stdout' => '', 'stderr' => 'Git executable not found', 'timed_out' => false];
    }
    return updater_run_process(array_merge([$bin], $args), updater_repo_root(), $timeoutSec);
}

function updater_is_valid_branch(string $branch): bool
{
    return $branch !== '' && $branch !== 'HEAD' && (bool) preg_match('/^[a-zA-Z0-9._\/-]+$/', $branch);
}

function updater_read_cache(): ?array
{
    $path = updater_cache_path();
    if (!is_file($path)) {
        return null;
    }
    $raw = @file_get_contents($path);
    if ($raw === false) {
        return null;
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}

function updater_write_cache(array $payload): void
{
    @file_put_contents(
        updater_cache_path(),
        json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        LOCK_EX
    );
}

function updater_clear_cache(): void
{
    $path = updater_cache_path();
    if (is_file($path)) {
        @unlink($path);
    }
}

/**
 * Check GitHub (origin) for updates on the current branch.
 */
function updater_check(bool $force = false, int $cacheTtlSeconds = 300): array
{
    $repoRoot = updater_repo_root();
    if (!is_dir($repoRoot . DIRECTORY_SEPARATOR . '.git')) {
        return [
            'ok' => false,
            'supported' => false,
            'code' => 'not_git_repo',
            'error' => t('updater_err_not_git'),
        ];
    }

    if (updater_find_git_bin() === null) {
        return [
            'ok' => false,
            'supported' => false,
            'code' => 'git_missing',
            'error' => t('updater_err_git_missing'),
        ];
    }

    $headRes = updater_git(['rev-parse', '--short', 'HEAD'], 5);
    $currentShort = $headRes['exit_code'] === 0 ? $headRes['stdout'] : '';

    if (!$force) {
        $cached = updater_read_cache();
        if (
            $cached !== null
            && !empty($cached['ok'])
            && isset($cached['checked_at'])
            && (time() - (int) $cached['checked_at']) < $cacheTtlSeconds
            && ($cached['local_hash'] ?? '') === $currentShort
        ) {
            // Re-check dirty flag quickly so UI reflects current local state
            $statusRes = updater_git(['status', '--porcelain'], 5);
            $cached['dirty'] = $statusRes['exit_code'] === 0 && $statusRes['stdout'] !== '';
            $cached['cached'] = true;
            return $cached;
        }
    }

    $lockFp = @fopen(updater_lock_path(), 'c');
    if ($lockFp) {
        @flock($lockFp, LOCK_EX);
    }

    try {
        $branchRes = updater_git(['rev-parse', '--abbrev-ref', 'HEAD'], 5);
        $branch = $branchRes['exit_code'] === 0 ? $branchRes['stdout'] : '';
        if (!updater_is_valid_branch($branch)) {
            return [
                'ok' => false,
                'supported' => false,
                'code' => 'detached_head',
                'error' => t('updater_err_detached'),
            ];
        }

        $fetchRes = updater_git(['fetch', 'origin', $branch, '--quiet'], 20);
        if ($fetchRes['exit_code'] !== 0) {
            return [
                'ok' => false,
                'supported' => true,
                'code' => 'fetch_failed',
                'error' => t('updater_err_fetch'),
                'detail' => $fetchRes['stderr'],
            ];
        }

        $localRes = updater_git(['rev-parse', '--short', 'HEAD'], 5);
        $remoteRef = 'origin/' . $branch;
        $remoteRes = updater_git(['rev-parse', '--short', $remoteRef], 5);
        if ($localRes['exit_code'] !== 0 || $remoteRes['exit_code'] !== 0) {
            return [
                'ok' => false,
                'supported' => true,
                'code' => 'ref_error',
                'error' => t('updater_err_fetch'),
            ];
        }

        $behindRes = updater_git(['rev-list', '--count', 'HEAD..' . $remoteRef], 5);
        $aheadRes = updater_git(['rev-list', '--count', $remoteRef . '..HEAD'], 5);
        $behind = $behindRes['exit_code'] === 0 ? (int) $behindRes['stdout'] : 0;
        $ahead = $aheadRes['exit_code'] === 0 ? (int) $aheadRes['stdout'] : 0;

        $latestMessage = '';
        if ($behind > 0) {
            $logRes = updater_git(['log', '-1', '--pretty=%s', $remoteRef], 5);
            if ($logRes['exit_code'] === 0) {
                $latestMessage = $logRes['stdout'];
            }
        }

        $statusRes = updater_git(['status', '--porcelain'], 5);
        $dirty = $statusRes['exit_code'] === 0 && $statusRes['stdout'] !== '';

        $result = [
            'ok' => true,
            'supported' => true,
            'branch' => $branch,
            'local_hash' => $localRes['stdout'],
            'remote_hash' => $remoteRes['stdout'],
            'behind_count' => $behind,
            'ahead_count' => $ahead,
            'has_update' => $behind > 0,
            'can_fast_forward' => $behind > 0 && $ahead === 0 && !$dirty,
            'dirty' => $dirty,
            'latest_message' => $latestMessage,
            'checked_at' => time(),
            'cached' => false,
        ];

        updater_write_cache($result);
        return $result;
    } finally {
        if ($lockFp) {
            @flock($lockFp, LOCK_UN);
            fclose($lockFp);
        }
    }
}

/**
 * Pull latest commits from origin/<current_branch> using fast-forward only.
 */
function updater_apply(): array
{
    $repoRoot = updater_repo_root();
    if (!is_dir($repoRoot . DIRECTORY_SEPARATOR . '.git')) {
        return ['ok' => false, 'code' => 'not_git_repo', 'error' => t('updater_err_not_git')];
    }

    if (updater_find_git_bin() === null) {
        return ['ok' => false, 'code' => 'git_missing', 'error' => t('updater_err_git_missing')];
    }

    $lockFp = @fopen(updater_lock_path(), 'c');
    if ($lockFp) {
        @flock($lockFp, LOCK_EX);
    }

    try {
        $branchRes = updater_git(['rev-parse', '--abbrev-ref', 'HEAD'], 5);
        $branch = $branchRes['exit_code'] === 0 ? $branchRes['stdout'] : '';
        if (!updater_is_valid_branch($branch)) {
            return ['ok' => false, 'code' => 'detached_head', 'error' => t('updater_err_detached')];
        }

        $statusRes = updater_git(['status', '--porcelain'], 5);
        if ($statusRes['exit_code'] !== 0) {
            return ['ok' => false, 'code' => 'status_failed', 'error' => t('updater_err_pull')];
        }
        if ($statusRes['stdout'] !== '') {
            return ['ok' => false, 'code' => 'dirty', 'error' => t('updater_err_dirty')];
        }

        $oldHashRes = updater_git(['rev-parse', '--short', 'HEAD'], 5);
        $oldHash = $oldHashRes['exit_code'] === 0 ? $oldHashRes['stdout'] : '';

        $pullRes = updater_git(['pull', '--ff-only', 'origin', $branch], 30);
        if ($pullRes['exit_code'] !== 0) {
            return [
                'ok' => false,
                'code' => 'pull_failed',
                'error' => t('updater_err_pull'),
                'detail' => $pullRes['stderr'] ?: $pullRes['stdout'],
            ];
        }

        $newHashRes = updater_git(['rev-parse', '--short', 'HEAD'], 5);
        $newHash = $newHashRes['exit_code'] === 0 ? $newHashRes['stdout'] : '';

        updater_write_cache([
            'ok' => true,
            'supported' => true,
            'branch' => $branch,
            'local_hash' => $newHash,
            'remote_hash' => $newHash,
            'behind_count' => 0,
            'ahead_count' => 0,
            'has_update' => false,
            'can_fast_forward' => false,
            'dirty' => false,
            'latest_message' => '',
            'checked_at' => time(),
            'cached' => false,
        ]);

        return [
            'ok' => true,
            'branch' => $branch,
            'old_hash' => $oldHash,
            'new_hash' => $newHash,
            'updated' => $oldHash !== $newHash,
        ];
    } finally {
        if ($lockFp) {
            @flock($lockFp, LOCK_UN);
            fclose($lockFp);
        }
    }
}
