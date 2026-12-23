<?php
declare(strict_types=1);

/**
 * Learner authentication & Study Mode state helpers.
 */

function current_user(bool $refresh = false): ?array
{
    static $cached = null;
    if (empty($_SESSION['user_id'])) {
        $cached = null;
        return null;
    }
    if ($cached !== null && !$refresh && (int) $cached['id'] === (int) $_SESSION['user_id']) {
        return $cached;
    }

    $stmt = db()->prepare('SELECT id, username, email, fullname, study_mode, lang, created_at FROM users WHERE id = ?');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user) {
        unset($_SESSION['user_id']);
        $cached = null;
        return null;
    }

    $_SESSION['lang'] = $user['lang'] ?: 'vi';
    $cached = $user;
    return $cached;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        redirect('login.php');
    }
    return $user;
}

function is_study_mode_active(?array $user = null): bool
{
    $u = $user ?? current_user();
    return $u !== null && (int) $u['study_mode'] === 1;
}

function set_study_mode(int $userId, bool $active): void
{
    $stmt = db()->prepare('UPDATE users SET study_mode = ? WHERE id = ?');
    $stmt->execute([$active ? 1 : 0, $userId]);
    current_user(true);
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['lang'] = $user['lang'] ?: 'vi';
    current_user(true);
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}
