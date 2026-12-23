<?php
declare(strict_types=1);

/**
 * AJAX API for Study Time Tracking & Dashboard Bar Chart (local_calculatestudytime).
 * - POST action=record: records active study seconds (1..120) and returns updated KPI stats
 * - GET action=dashboard&period=day|week|month: returns SVG bar chart dataset + KPI
 */

require_once dirname(__DIR__, 2) . '/app/core/bootstrap.php';
require_once dirname(__DIR__, 2) . '/app/core/studytime_engine.php';

header('Content-Type: application/json; charset=utf-8');

$user = current_user();
if (!$user) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

$userId = (int) $user['id'];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'POST') {
    $input = json_decode((string) file_get_contents('php://input'), true) ?: $_POST;
    $token = (string) ($input['sesskey'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!verify_csrf($token)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']);
        exit;
    }

    $seconds = (int) ($input['seconds'] ?? 0);
    $quizId = (int) ($input['quiz_id'] ?? 0);
    $kpi = record_study_time_seconds($userId, $seconds, $quizId);
    echo json_encode(array_merge(['ok' => true], $kpi), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method === 'GET') {
    $period = (string) ($_GET['period'] ?? 'week');
    $kpi = get_study_time_kpi($userId);
    $barchart = get_study_time_bar_chart($userId, $period);
    echo json_encode([
        'ok' => true,
        'kpi' => $kpi,
        'barchart' => $barchart,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
