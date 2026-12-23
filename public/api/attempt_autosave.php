<?php
declare(strict_types=1);

/**
 * AJAX endpoint for auto-saving in-progress quiz attempt answers & flags.
 */

require_once dirname(__DIR__, 2) . '/app/core/bootstrap.php';
require_once dirname(__DIR__, 2) . '/app/core/quiz_engine.php';

header('Content-Type: application/json; charset=utf-8');

$user = current_user();
if (!$user) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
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

$attemptId = (int) ($input['attempt_id'] ?? 0);
$changes = is_array($input['changes'] ?? null) ? $input['changes'] : [];

if ($attemptId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing attempt_id']);
    exit;
}

$saved = save_attempt_responses_partial($attemptId, (int) $user['id'], $changes);
if (!$saved) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Attempt not found or already finished']);
    exit;
}

echo json_encode(['ok' => true]);
