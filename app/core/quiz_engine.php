<?php
declare(strict_types=1);

/**
 * Quiz & Question Engine for MoodLAP.
 * Supports single choice, multiple choice (with partial credit), and true/false.
 */

function get_quiz_for_user(int $quizId, int $userId): ?array
{
    $stmt = db()->prepare(
        'SELECT q.*,
                (SELECT COUNT(*) FROM quiz_questions qq WHERE qq.quiz_id = q.id) AS question_count
         FROM quizzes q
         WHERE q.id = ? AND (q.user_id IS NULL OR q.user_id = ?)'
    );
    $stmt->execute([$quizId, $userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function get_question_options(int $questionId): array
{
    $stmt = db()->prepare(
        'SELECT id, question_id, option_text, is_correct, sort_order
         FROM question_options
         WHERE question_id = ?
         ORDER BY sort_order ASC, id ASC'
    );
    $stmt->execute([$questionId]);
    return $stmt->fetchAll();
}

function get_options_for_questions(array $questionIds): array
{
    if (empty($questionIds)) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($questionIds), '?'));
    $stmt = db()->prepare(
        "SELECT id, question_id, option_text, is_correct, sort_order
         FROM question_options
         WHERE question_id IN ($placeholders)
         ORDER BY sort_order ASC, id ASC"
    );
    $stmt->execute(array_values($questionIds));
    $grouped = [];
    foreach ($stmt->fetchAll() as $opt) {
        $grouped[(int) $opt['question_id']][] = $opt;
    }
    return $grouped;
}

/**
 * Order options according to stored option_order_json (if available).
 */
function order_options_by_json(array $options, ?string $orderJson): array
{
    if (!$orderJson) {
        return $options;
    }
    $orderIds = json_decode($orderJson, true);
    if (!is_array($orderIds) || empty($orderIds)) {
        return $options;
    }
    $map = [];
    foreach ($options as $opt) {
        $map[(int) $opt['id']] = $opt;
    }
    $ordered = [];
    foreach ($orderIds as $oid) {
        $oid = (int) $oid;
        if (isset($map[$oid])) {
            $ordered[] = $map[$oid];
            unset($map[$oid]);
        }
    }
    foreach ($map as $remaining) {
        $ordered[] = $remaining;
    }
    return $ordered;
}

/**
 * Evaluate a learner's selected option IDs for a question.
 * Returns ['state' => ..., 'fraction' => float 0..1, 'mark_earned' => float].
 */
function evaluate_question_response(string $qtype, array $options, array $selectedIds, float $maxMark): array
{
    $selectedIds = array_values(array_unique(array_map('intval', $selectedIds)));
    $validIds = array_map(fn($o) => (int) $o['id'], $options);
    $selectedIds = array_values(array_intersect($selectedIds, $validIds));

    if (empty($selectedIds)) {
        return ['state' => 'unanswered', 'fraction' => 0.0, 'mark_earned' => 0.0];
    }

    $correctIds = [];
    $wrongIds = [];
    foreach ($options as $opt) {
        if ((int) $opt['is_correct'] === 1) {
            $correctIds[] = (int) $opt['id'];
        } else {
            $wrongIds[] = (int) $opt['id'];
        }
    }

    if ($qtype === 'single' || $qtype === 'truefalse') {
        $chosen = $selectedIds[0];
        $isCorrect = in_array($chosen, $correctIds, true);
        return [
            'state' => $isCorrect ? 'correct' : 'incorrect',
            'fraction' => $isCorrect ? 1.0 : 0.0,
            'mark_earned' => $isCorrect ? $maxMark : 0.0,
        ];
    }

    // Multiple-choice with Moodle-style partial credit:
    // +1 / count(correct) per correct choice, -1 / max(1, count(wrong)) per wrong choice, clamped [0, 1].
    $totalCorrect = max(1, count($correctIds));
    $totalWrong = max(1, count($wrongIds));
    $fraction = 0.0;
    foreach ($selectedIds as $sid) {
        if (in_array($sid, $correctIds, true)) {
            $fraction += 1.0 / $totalCorrect;
        } else {
            $fraction -= 1.0 / $totalWrong;
        }
    }
    $fraction = max(0.0, min(1.0, $fraction));

    if ($fraction >= 0.999) {
        $state = 'correct';
        $fraction = 1.0;
    } elseif ($fraction > 0.001) {
        $state = 'partial';
    } else {
        $state = 'incorrect';
        $fraction = 0.0;
    }

    return [
        'state' => $state,
        'fraction' => $fraction,
        'mark_earned' => round($maxMark * $fraction, 4),
    ];
}

function get_user_attempts_for_quiz(int $quizId, int $userId): array
{
    $stmt = db()->prepare(
        'SELECT * FROM quiz_attempts
         WHERE quiz_id = ? AND user_id = ?
         ORDER BY attempt_number ASC'
    );
    $stmt->execute([$quizId, $userId]);
    return $stmt->fetchAll();
}

function get_inprogress_attempt(int $quizId, int $userId): ?array
{
    $stmt = db()->prepare(
        'SELECT * FROM quiz_attempts
         WHERE quiz_id = ? AND user_id = ? AND status = "inprogress"
         ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([$quizId, $userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function start_quiz_attempt(array $quiz, int $userId): int
{
    $existing = get_inprogress_attempt((int) $quiz['id'], $userId);
    if ($existing) {
        return (int) $existing['id'];
    }

    $pdo = db();
    $stmtQ = $pdo->prepare(
        'SELECT qq.question_id, qq.mark, qq.sort_order
         FROM quiz_questions qq
         WHERE qq.quiz_id = ?
         ORDER BY qq.sort_order ASC, qq.question_id ASC'
    );
    $stmtQ->execute([(int) $quiz['id']]);
    $quizQuestions = $stmtQ->fetchAll();
    if (empty($quizQuestions)) {
        throw new RuntimeException('Quiz has no questions.');
    }

    if (!empty($quiz['shuffle_questions']) && (int) $quiz['shuffle_questions'] === 1 && count($quizQuestions) > 1) {
        shuffle($quizQuestions);
    }

    $qids = array_map(fn($r) => (int) $r['question_id'], $quizQuestions);
    $optsByQ = get_options_for_questions($qids);

    $pdo->beginTransaction();
    try {
        $stmtNum = $pdo->prepare('SELECT COALESCE(MAX(attempt_number), 0) + 1 FROM quiz_attempts WHERE quiz_id = ? AND user_id = ?');
        $stmtNum->execute([(int) $quiz['id'], $userId]);
        $nextNumber = (int) $stmtNum->fetchColumn();

        $maxMarks = 0.0;
        foreach ($quizQuestions as $qq) {
            $maxMarks += (float) $qq['mark'];
        }

        $stmtAtt = $pdo->prepare(
            'INSERT INTO quiz_attempts (quiz_id, user_id, attempt_number, status, sum_marks, max_marks, scaled_grade)
             VALUES (?, ?, ?, "inprogress", 0, ?, 0)'
        );
        $stmtAtt->execute([(int) $quiz['id'], $userId, $nextNumber, $maxMarks]);
        $attemptId = (int) $pdo->lastInsertId();

        $stmtAns = $pdo->prepare(
            'INSERT INTO quiz_attempt_answers
             (attempt_id, question_id, slot_order, option_order_json, selected_options_json, is_flagged, state, mark_earned, max_mark)
             VALUES (?, ?, ?, ?, "[]", 0, "todo", 0, ?)'
        );

        foreach ($quizQuestions as $idx => $qq) {
            $qid = (int) $qq['question_id'];
            $opts = $optsByQ[$qid] ?? [];
            $optIds = array_map(fn($o) => (int) $o['id'], $opts);
            if ((int) $quiz['shuffle_options'] === 1 && count($optIds) > 2) {
                shuffle($optIds);
            }
            $stmtAns->execute([
                $attemptId,
                $qid,
                $idx + 1,
                json_encode($optIds),
                (float) $qq['mark'],
            ]);
        }

        $pdo->commit();
        return $attemptId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function get_attempt_with_items(int $attemptId, int $userId): ?array
{
    $stmt = db()->prepare('SELECT * FROM quiz_attempts WHERE id = ? AND user_id = ?');
    $stmt->execute([$attemptId, $userId]);
    $attempt = $stmt->fetch();
    if (!$attempt) {
        return null;
    }

    $quiz = get_quiz_for_user((int) $attempt['quiz_id'], $userId);
    if (!$quiz) {
        return null;
    }

    $stmtItems = db()->prepare(
        'SELECT a.*, q.qtype, q.question_text, q.explanation
         FROM quiz_attempt_answers a
         JOIN questions q ON q.id = a.question_id
         WHERE a.attempt_id = ?
         ORDER BY a.slot_order ASC'
    );
    $stmtItems->execute([$attemptId]);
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
        'attempt' => $attempt,
        'quiz' => $quiz,
        'items' => $items,
    ];
}

function save_attempt_responses(int $attemptId, int $userId, array $postAnswers, array $postFlags): void
{
    $bundle = get_attempt_with_items($attemptId, $userId);
    if (!$bundle || $bundle['attempt']['status'] !== 'inprogress') {
        return;
    }

    $stmt = db()->prepare(
        'UPDATE quiz_attempt_answers
         SET selected_options_json = ?, is_flagged = ?
         WHERE id = ? AND attempt_id = ?'
    );

    foreach ($bundle['items'] as $it) {
        $qid = (int) $it['question_id'];
        $raw = $postAnswers[$qid] ?? [];
        if (!is_array($raw)) {
            $raw = $raw !== '' ? [$raw] : [];
        }
        $selectedIds = array_values(array_unique(array_filter(array_map('intval', $raw), fn($v) => $v > 0)));
        $flagged = !empty($postFlags[$qid]) ? 1 : 0;
        $stmt->execute([json_encode($selectedIds), $flagged, (int) $it['id'], $attemptId]);
    }
}

/**
 * Partial auto-save for an in-progress quiz attempt.
 * $changes is a map of question_id => ['selected' => int[], 'flagged' => bool|int] (either key optional).
 */
function save_attempt_responses_partial(int $attemptId, int $userId, array $changes): bool
{
    $bundle = get_attempt_with_items($attemptId, $userId);
    if (!$bundle || $bundle['attempt']['status'] !== 'inprogress') {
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
        'UPDATE quiz_attempt_answers
         SET selected_options_json = ?, is_flagged = ?
         WHERE id = ? AND attempt_id = ?'
    );

    foreach ($changes as $rawQid => $payload) {
        $qid = (int) $rawQid;
        if (!isset($itemsByQid[$qid]) || !is_array($payload)) {
            continue;
        }
        $it = $itemsByQid[$qid];

        $selectedIds = $it['selected_ids'];
        if (array_key_exists('selected', $payload)) {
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
        }

        $flagged = (int) $it['is_flagged'];
        if (array_key_exists('flagged', $payload)) {
            $flagged = !empty($payload['flagged']) ? 1 : 0;
        }

        $stmt->execute([json_encode($selectedIds), $flagged, (int) $it['id'], $attemptId]);
    }

    return true;
}

function finish_quiz_attempt(int $attemptId, int $userId): bool
{
    $bundle = get_attempt_with_items($attemptId, $userId);
    if (!$bundle) {
        return false;
    }
    if ($bundle['attempt']['status'] === 'finished') {
        return true;
    }

    $pdo = db();
    $quiz = $bundle['quiz'];
    $sumMarks = 0.0;
    $maxMarks = 0.0;

    $pdo->beginTransaction();
    try {
        $stmtUpd = $pdo->prepare(
            'UPDATE quiz_attempt_answers
             SET state = ?, mark_earned = ?
             WHERE id = ?'
        );

        foreach ($bundle['items'] as $it) {
            $maxMark = (float) $it['max_mark'];
            $eval = evaluate_question_response($it['qtype'], $it['options'], $it['selected_ids'], $maxMark);
            $stmtUpd->execute([$eval['state'], $eval['mark_earned'], (int) $it['id']]);
            $sumMarks += $eval['mark_earned'];
            $maxMarks += $maxMark;
        }

        $quizMaxGrade = (float) $quiz['max_grade'];
        $scaledGrade = $maxMarks > 0 ? round(($sumMarks / $maxMarks) * $quizMaxGrade, 2) : 0.0;

        $stmtAtt = $pdo->prepare(
            'UPDATE quiz_attempts
             SET status = "finished", sum_marks = ?, max_marks = ?, scaled_grade = ?, finished_at = NOW()
             WHERE id = ?'
        );
        $stmtAtt->execute([$sumMarks, $maxMarks, $scaledGrade, $attemptId]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function compute_attempt_pie_stats(array $items): array
{
    $correct = 0;
    $incorrect = 0;
    $partial = 0;

    foreach ($items as $it) {
        if ((float) $it['max_mark'] <= 0) {
            continue;
        }
        if ($it['state'] === 'correct') {
            $correct++;
        } elseif ($it['state'] === 'partial') {
            $partial++;
        } else {
            $incorrect++;
        }
    }

    return [
        'correct' => $correct,
        'incorrect' => $incorrect,
        'partial' => $partial,
        'total' => $correct + $incorrect + $partial,
    ];
}
