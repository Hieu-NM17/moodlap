<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/core/bootstrap.php';

$lang = (string) ($_GET['lang'] ?? 'vi');
if (in_array($lang, ['vi', 'en'], true)) {
    $_SESSION['lang'] = $lang;
    $user = current_user();
    if ($user) {
        $stmt = db()->prepare('UPDATE users SET lang = ? WHERE id = ?');
        $stmt->execute([$lang, (int) $user['id']]);
    }
}

$returnUrl = safe_local_return_url($_GET['return'] ?? null, current_user() ? 'dashboard.php' : 'login.php');
redirect($returnUrl);
