<?php
declare(strict_types=1);

/**
 * AJAX API for GitHub Auto-Update Check & Pull.
 * - GET  ?action=check[&force=1] : checks origin/<branch> (5-minute server cache unless force=1)
 * - POST { action: "pull", sesskey: "..." } : runs `git pull --ff-only` when working tree is clean
 */

require_once dirname(__DIR__, 2) . '/app/core/bootstrap.php';
require_once dirname(__DIR__, 2) . '/app/core/updater.php';

header('Content-Type: application/json; charset=utf-8');

$user = current_user();
if (!$user) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized'], JSON_UNESCAPED_UNICODE);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $force = !empty($_GET['force']) && (string) $_GET['force'] === '1';
    $result = updater_check($force, 300);
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method === 'POST') {
    $input = json_decode((string) file_get_contents('php://input'), true) ?: $_POST;
    $token = (string) ($input['sesskey'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!verify_csrf($token)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => t('err_csrf')], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $action = (string) ($input['action'] ?? 'pull');
    if ($action === 'pull') {
        $result = updater_apply();
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unknown action'], JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'error' => 'Method not allowed'], JSON_UNESCAPED_UNICODE);
