<?php
declare(strict_types=1);

/**
 * Create an independent Retry Incorrect Questions session (POST + CSRF).
 * Accepts either:
 * - attempt=<attempt_id> (direct from a finished quiz attempt)
 * - parent=<retry_session_id> (follow-up round for remaining wrong questions)
 */

require_once dirname(__DIR__) . '/app/core/bootstrap.php';
require_once dirname(__DIR__) . '/app/core/retry_engine.php';

$user = require_login();
$userId = (int) $user['id'];

if (!is_study_mode_active($user)) {
    flash_set('warning', t('space_requires_desc'));
    redirect('dashboard.php');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('dashboard.php');
}

require_csrf();

$attemptId = (int) ($_POST['attempt'] ?? 0);
$parentId = (int) ($_POST['parent'] ?? 0);

try {
    if ($parentId > 0) {
        $newSessionId = create_retry_session_from_parent($parentId, $userId, true);
    } elseif ($attemptId > 0) {
        $newSessionId = create_retry_session_from_attempt($attemptId, $userId, true);
    } else {
        throw new RuntimeException('Missing source attempt or parent session.');
    }
    redirect('retry_attempt.php?id=' . $newSessionId);
} catch (Throwable $e) {
    flash_set('warning', $e->getMessage());
    if ($attemptId > 0) {
        redirect('quiz_review.php?attempt=' . $attemptId);
    }
    redirect('dashboard.php');
}
