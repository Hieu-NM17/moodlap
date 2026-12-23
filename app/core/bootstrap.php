<?php
declare(strict_types=1);

/**
 * Core bootstrap for MoodLAP: session, timezone, base URL, CSRF, escaping, flash messages.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Ho_Chi_Minh');

require_once dirname(__DIR__) . '/config/database.php';
require_once __DIR__ . '/lang.php';
require_once __DIR__ . '/auth.php';

/**
 * Auto-detect web base path so MoodLAP works seamlessly at both
 * http://localhost/moodlap/ and http://moodlap.test/
 */
function base_url(string $path = ''): string
{
    static $base = null;
    if ($base === null) {
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
        $dir = str_replace('\\', '/', dirname($script));
        $dir = rtrim($dir, '/');
        // Strip /api if called from public/api/*
        if (str_ends_with($dir, '/api')) {
            $dir = substr($dir, 0, -4);
        }
        $base = ($dir === '' || $dir === '.' || $dir === '/') ? '' : $dir;
    }
    $cleanPath = ltrim($path, '/');
    return $cleanPath === '' ? ($base === '' ? '/' : $base . '/') : $base . '/' . $cleanPath;
}

function e(?string $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['sesskey'])) {
        $_SESSION['sesskey'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['sesskey'];
}

function verify_csrf(?string $token = null): bool
{
    $candidate = $token ?? ($_POST['sesskey'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($candidate) && $candidate !== '' && hash_equals(csrf_token(), $candidate);
}

function require_csrf(): void
{
    if (!verify_csrf()) {
        http_response_code(403);
        die(e(t('err_csrf')));
    }
}

function flash_set(string $type, string $message): void
{
    $_SESSION['flash_messages'][] = ['type' => $type, 'message' => $message];
}

function flash_pop_all(): array
{
    $msgs = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return $msgs;
}

function redirect(string $path): never
{
    if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
        // Only allow local relative redirects for safety.
        $path = 'dashboard.php';
    }
    header('Location: ' . base_url($path));
    exit;
}

function safe_local_return_url(?string $raw, string $fallback = 'dashboard.php'): string
{
    if (!$raw) {
        return $fallback;
    }
    $raw = trim($raw);
    if (str_contains($raw, '://') || str_starts_with($raw, '//') || str_contains($raw, "\n") || str_contains($raw, "\r")) {
        return $fallback;
    }
    return ltrim($raw, '/');
}

function format_duration_hms(int $seconds): string
{
    $seconds = max(0, $seconds);
    $h = intdiv($seconds, 3600);
    $m = intdiv($seconds % 3600, 60);
    $s = $seconds % 60;
    if ($h > 0) {
        return sprintf('%dh %dm %ds', $h, $m, $s);
    }
    if ($m > 0) {
        return sprintf('%dm %ds', $m, $s);
    }
    return sprintf('%ds', $s);
}
