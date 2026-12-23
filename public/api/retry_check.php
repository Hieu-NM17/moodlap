<?php
declare(strict_types=1);

/**
 * AJAX endpoint for immediate Check feedback inside Retry Incorrect Questions.
 */

require_once dirname(__DIR__, 2) . '/app/core/bootstrap.php';
require_once dirname(__DIR__, 2) . '/app/core/retry_engine.php';

header('Content-Type: application/json; charset=utf-8');

$user = current_user();
if (!$user || !is_study_mode_active($user)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Forbidden']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$input = json_decode((string) file_get_contents('php://input'), true) ?: $_POST;
if (!verify_csrf((string) ($input['sesskey'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

$sessionId = (int) ($input['session_id'] ?? 0);
$questionId = (int) ($input['question_id'] ?? 0);
$selected = is_array($input['selected'] ?? null) ? $input['selected'] : [];

$result = check_retry_item($sessionId, $questionId, (int) $user['id'], $selected);
if (!$result) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Item not found']);
    exit;
}

echo json_encode(array_merge(['ok' => true], $result), JSON_UNESCAPED_UNICODE);
