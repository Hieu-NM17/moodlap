<?php
declare(strict_types=1);

/**
 * Independent Retry Incorrect Questions Engine (faithful port of local_quizretry).
 * Never alters original quiz_attempts, scores, or attempt counts.
 */

require_once __DIR__ . '/quiz_engine.php';

function count_wrong_questions_in_attempt(int $attemptId, int $userId, bool $includePartial = true): int
{
    $states = $includePartial ? ['incorrect', 'unanswered', 'partial'] : ['incorrect', 'unanswered'];
    $placeholders = implode(',', array_fill(0, count($states), '?'));
    $stmt = db()->prepare(
        "SELECT COUNT(*)
         FROM quiz_attempt_answers a
         JOIN quiz_attempts qa ON qa.id = a.attempt_id
         WHERE a.attempt_id = ? AND qa.user_id = ? AND qa.status = 'finished'
           AND a.state IN ($placeholders)"
    );
    $stmt->execute(array_merge([$attemptId, $userId], $states));
    return (int) $stmt->fetchColumn();
}

function get_latest_inprogress_retry(int $quizId, int $userId): ?array
{
    $stmt = db()->prepare(
        'SELECT * FROM quiz_retry_sessions
         WHERE quiz_id = ? AND user_id = ? AND status = "inprogress"
         ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([$quizId, $userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function create_retry_session_from_attempt(int $attemptId, int $userId, bool $includePartial = true): int
{
    $bundle = get_attempt_with_items($attemptId, $userId);
    if (!$bundle || $bundle['attempt']['status'] !== 'finished') {
        throw new RuntimeException('Source attempt is not finished.');
    }
    if ((int) $bundle['quiz']['allow_review_answers'] !== 1) {
        throw new RuntimeException('This quiz does not allow reviewing correct answers.');
    }

    $wrongItems = [];
    foreach ($bundle['items'] as $it) {
        $isWrong = in_array($it['state'], ['incorrect', 'unanswered'], true)
            || ($includePartial && $it['state'] === 'partial');
        if ($isWrong) {
            $wrongItems[] = $it;
        }
    }

    if (empty($wrongItems)) {
        throw new RuntimeException('No wrong questions to retry.');
    }

    return insert_retry_session_record(
        $userId,
        (int) $bundle['quiz']['id'],
        $attemptId,
        0,
        $wrongItems
    );
}

function create_retry_session_from_parent(int $parentSessionId, int $userId, bool $includePartial = true): int
{
    $parentBundle = get_retry_session_with_items($parentSessionId, $userId);
    if (!$parentBundle || $parentBundle['session']['status'] !== 'finished') {
        throw new RuntimeException('Parent retry session is not finished.');
    }
    if ((int) $parentBundle['quiz']['allow_review_answers'] !== 1) {
        throw new RuntimeException('This quiz does not allow reviewing correct answers.');
    }

    $wrongItems = [];
    foreach ($parentBundle['items'] as $it) {
        $isWrong = in_array($it['state'], ['incorrect', 'unanswered'], true)
            || ($includePartial && $it['state'] === 'partial');
        if ($isWrong) {
            $wrongItems[] = $it;
        }
    }

    if (empty($wrongItems)) {
        throw new RuntimeException('All questions in this practice session were answered correctly.');
    }

    return insert_retry_session_record(
        $userId,
        (int) $parentBundle['quiz']['id'],
        (int) $parentBundle['session']['source_attempt_id'],
        $parentSessionId,
        $wrongItems
    );
}

function insert_retry_session_record(int $userId, int $quizId, int $sourceAttemptId, int $parentId, array $wrongItems): int
{
    $pdo = db();
    $qids = array_map(fn($it) => (int) $it['question_id'], $wrongItems);
    $optsByQ = get_options_for_questions($qids);

    $pdo->beginTransaction();
    try {
        $stmtSess = $pdo->prepare(
            'INSERT INTO quiz_retry_sessions
             (user_id, quiz_id, source_attempt_id, parent_id, status, total_questions, correct_count)
             VALUES (?, ?, ?, ?, "inprogress", ?, 0)'
        );
        $stmtSess->execute([$userId, $quizId, $sourceAttemptId, $parentId, count($wrongItems)]);
        $sessionId = (int) $pdo->lastInsertId();

        $stmtItem = $pdo->prepare(
            'INSERT INTO quiz_retry_items
             (retry_session_id, question_id, slot_order, option_order_json, selected_options_json, checked, state, mark_earned, max_mark)
             VALUES (?, ?, ?, ?, "[]", 0, "todo", 0, ?)'
        );

        foreach ($wrongItems as $idx => $it) {
            $qid = (int) $it['question_id'];
            $opts = $optsByQ[$qid] ?? [];
            $optIds = array_map(fn($o) => (int) $o['id'], $opts);
            // Shuffle answer choices on retry (faithful to local_quizretry spec).
            if (count($optIds) > 2) {
                shuffle($optIds);
            }
            $stmtItem->execute([
                $sessionId,
                $qid,
                $idx + 1,
                json_encode($optIds),
                (float) ($it['max_mark'] ?? 1.0),
            ]);
        }

        $pdo->commit();
        return $sessionId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function get_retry_session_with_items(int $sessionId, int $userId): ?array
{
    $stmt = db()->prepare('SELECT * FROM quiz_retry_sessions WHERE id = ? AND user_id = ?');
    $stmt->execute([$sessionId, $userId]);
    $session = $stmt->fetch();
    if (!$session) {
        return null;
    }

    $quiz = get_quiz_for_user((int) $session['quiz_id'], $userId);
    if (!$quiz) {
        return null;
    }

    $stmtItems = db()->prepare(
        'SELECT ri.*, q.qtype, q.question_text, q.explanation
         FROM quiz_retry_items ri
         JOIN questions q ON q.id = ri.question_id
         WHERE ri.retry_session_id = ?
         ORDER BY ri.slot_order ASC'
    );
    $stmtItems->execute([$sessionId]);
    $items = $stmtItems->fetchAll();

    $qids = array_map(fn($it) => (int) $it['question_id'], $items);
    $optsByQ = get_options_for_questions($qids);

    foreach ($items as &$it) {
        $qid = (int) $it['question_id'];
        $it['options'] = order_options_by_json($optsByQ[$qid] ?? [], $it['option_order_json']);
        $sel = json_decode((string) $it['selected_options_json'], true);
        $it['selected_ids'] = is_array($sel) ? array_map('intval', $sel) : [];
    }
    unset($it);

    return [
        'session' => $session,
        'quiz' => $quiz,
        'items' => $items,
    ];
}

/**
 * Immediate feedback Check for a single question inside a retry session.
 */
function check_retry_item(int $sessionId, int $questionId, int $userId, array $selectedIds): ?array
{
    $bundle = get_retry_session_with_items($sessionId, $userId);
    if (!$bundle || $bundle['session']['status'] !== 'inprogress') {
        return null;
    }

    foreach ($bundle['items'] as $it) {
        if ((int) $it['question_id'] !== $questionId) {
            continue;
        }
        $selectedIds = array_values(array_unique(array_filter(array_map('intval', $selectedIds), fn($v) => $v > 0)));
        $eval = evaluate_question_response($it['qtype'], $it['options'], $selectedIds, (float) $it['max_mark']);

        $stmt = db()->prepare(
            'UPDATE quiz_retry_items
             SET selected_options_json = ?, checked = 1, state = ?, mark_earned = ?
             WHERE id = ?'
        );
        $stmt->execute([json_encode($selectedIds), $eval['state'], $eval['mark_earned'], (int) $it['id']]);

        $correctTexts = [];
        foreach ($it['options'] as $opt) {
            if ((int) $opt['is_correct'] === 1) {
                $correctTexts[] = $opt['option_text'];
            }
        }

        return [
            'state' => $eval['state'],
            'mark_earned' => $eval['mark_earned'],
            'max_mark' => (float) $it['max_mark'],
            'correct_answers' => $correctTexts,
            'explanation' => $it['explanation'] ?? '',
        ];
    }

    return null;
}

/**
 * Partial auto-save for an in-progress retry session without forcing Check state.
 * $changes is a map of question_id => ['selected' => int[]].
 */
function save_retry_responses_partial(int $sessionId, int $userId, array $changes): bool
{
    $bundle = get_retry_session_with_items($sessionId, $userId);
    if (!$bundle || $bundle['session']['status'] !== 'inprogress') {
        return false;
    }

    if (empty($changes)) {
        return true;
    }

    $itemsByQid = [];
    foreach ($bundle['items'] as $it) {
        $itemsByQid[(int) $it['question_id']] = $it;
    }

    $stmt = db()->prepare(
        'UPDATE quiz_retry_items
         SET selected_options_json = ?
         WHERE id = ? AND retry_session_id = ?'
    );

    foreach ($changes as $rawQid => $payload) {
        $qid = (int) $rawQid;
        if (!isset($itemsByQid[$qid]) || !is_array($payload) || !array_key_exists('selected', $payload)) {
            continue;
        }
        $it = $itemsByQid[$qid];
        $rawSel = $payload['selected'];
        if (!is_array($rawSel)) {
            $rawSel = ($rawSel !== '' && $rawSel !== null) ? [$rawSel] : [];
        }
        $validIds = array_map(fn($o) => (int) $o['id'], $it['options']);
        $selectedIds = array_values(array_intersect(
            array_values(array_unique(array_filter(array_map('intval', $rawSel), fn($v) => $v > 0))),
            $validIds
        ));
        if ($it['qtype'] !== 'multiple' && count($selectedIds) > 1) {
            $selectedIds = [$selectedIds[0]];
        }

        $stmt->execute([json_encode($selectedIds), (int) $it['id'], $sessionId]);
    }

    return true;
}

function submit_retry_session(int $sessionId, int $userId, array $postAnswers): bool
{
    $bundle = get_retry_session_with_items($sessionId, $userId);
    if (!$bundle) {
        return false;
    }
    if ($bundle['session']['status'] === 'finished') {
        return true;
    }

    $pdo = db();
    $correctCount = 0;

    $pdo->beginTransaction();
    try {
        $stmtUpd = $pdo->prepare(
            'UPDATE quiz_retry_items
             SET selected_options_json = ?, checked = 1, state = ?, mark_earned = ?
             WHERE id = ?'
        );

        foreach ($bundle['items'] as $it) {
            $qid = (int) $it['question_id'];
            if (array_key_exists($qid, $postAnswers)) {
                $raw = $postAnswers[$qid];
                if (!is_array($raw)) {
                    $raw = $raw !== '' ? [$raw] : [];
                }
                $selectedIds = array_values(array_unique(array_filter(array_map('intval', $raw), fn($v) => $v > 0)));
            } else {
                // Keep previously checked answer if input was disabled or omitted.
                $selectedIds = $it['selected_ids'];
            }

            $eval = evaluate_question_response($it['qtype'], $it['options'], $selectedIds, (float) $it['max_mark']);
            $stmtUpd->execute([json_encode($selectedIds), $eval['state'], $eval['mark_earned'], (int) $it['id']]);
            if ($eval['state'] === 'correct') {
                $correctCount++;
            }
        }

        $stmtSess = $pdo->prepare(
            'UPDATE quiz_retry_sessions
             SET status = "finished", correct_count = ?, finished_at = NOW()
             WHERE id = ?'
        );
        $stmtSess->execute([$correctCount, $sessionId]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function get_retry_history_for_quiz(int $quizId, int $userId): array
{
    $stmt = db()->prepare(
        'SELECT rs.*, qa.attempt_number
         FROM quiz_retry_sessions rs
         JOIN quiz_attempts qa ON qa.id = rs.source_attempt_id
         WHERE rs.quiz_id = ? AND rs.user_id = ?
         ORDER BY rs.created_at DESC, rs.id DESC'
    );
    $stmt->execute([$quizId, $userId]);
    return $stmt->fetchAll();
}
