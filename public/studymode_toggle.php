<?php
declare(strict_types=1);

/**
 * Toggle Study Mode ON/OFF (faithful port of local_studymode/toggle.php).
 * - Requires login & CSRF sesskey
 * - Safely redirects to dashboard.php if disabling while inside Study Space or Quiz Retry pages
 */

require_once dirname(__DIR__) . '/app/core/bootstrap.php';

$user = require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('dashboard.php');
}

require_csrf();

$enable = isset($_POST['enable']) ? ((int) $_POST['enable'] === 1) : !is_study_mode_active($user);
set_study_mode((int) $user['id'], $enable);

$returnUrl = safe_local_return_url($_POST['returnurl'] ?? null, 'dashboard.php');

if ($enable) {
    flash_set('success', t('studymode_activated'));
} else {
    flash_set('info', t('studymode_deactivated'));
    // Safe redirect when turning off Study Mode from Study Space or Retry pages
    $studyOnlyPrefixes = ['space.php', 'qbank.php', 'quiz_edit.php', 'quiz_questions.php', 'retry_'];
    foreach ($studyOnlyPrefixes as $prefix) {
        if (str_starts_with($returnUrl, $prefix)) {
            $returnUrl = 'dashboard.php';
            break;
        }
    }
}

redirect($returnUrl);
