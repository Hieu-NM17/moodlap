<?php
declare(strict_types=1);

/**
 * Moodle Boost Question Bank (mod_qbank) for MoodLAP.
 * Tabs: Questions | Categories | Import (Moodle XML, GIFT, JSON, CSV, AI Paste) | Export
 * Features: Filter/Search, Add/Edit, Preview modal, Duplicate, Bulk Move & Bulk Delete.
 */

require_once dirname(__DIR__) . '/app/core/bootstrap.php';
require_once dirname(__DIR__) . '/app/core/quiz_engine.php';
require_once dirname(__DIR__) . '/app/core/qbank_io.php';

$user = require_login();
$userId = (int) $user['id'];

if (!is_study_mode_active($user)) {
    redirect('space.php');
}

$pdo = db();
$lang = current_lang();

// Ensure user has at least 1 default personal category
$fetchCats = function () use ($pdo, $userId): array {
    $stmt = $pdo->prepare(
        'SELECT c.*, (SELECT COUNT(*) FROM questions q WHERE q.category_id = c.id AND q.user_id = ?) AS qcount
         FROM question_categories c
         WHERE c.user_id = ?
         ORDER BY c.id ASC'
    );
    $stmt->execute([$userId, $userId]);
    return $stmt->fetchAll();
};

$categories = $fetchCats();
if (empty($categories)) {
    $stmtNew = $pdo->prepare('INSERT INTO question_categories (user_id, name) VALUES (?, ?)');
    $stmtNew->execute([$userId, t('space_qbank_heading')]);
    $categories = $fetchCats();
}
$defaultCatId = (int) $categories[0]['id'];
$catIdsValid = array_map(fn($c) => (int) $c['id'], $categories);

$action = (string) ($_GET['action'] ?? '');
$tab = (string) ($_GET['tab'] ?? ($action === 'import' ? 'import' : 'questions'));
if (!in_array($tab, ['questions', 'categories', 'import', 'export'], true)) {
    $tab = 'questions';
}

$filterCat = (int) ($_GET['cat'] ?? 0);
$filterType = (string) ($_GET['qtype'] ?? '');
$searchQuery = trim((string) ($_GET['q'] ?? ''));
$returnQuizId = (int) ($_GET['return_quiz'] ?? $_POST['return_quiz'] ?? 0);

// =========================================================================
// DOWNLOAD SAMPLE TEMPLATES (JSON / CSV / XML / GIFT)
// =========================================================================
if (in_array($action, ['sample_json', 'sample_csv', 'sample_xml', 'sample_gift'], true)) {
    $sampleDir = dirname(__DIR__) . '/database/samples';
    $map = [
        'sample_json' => ['sample_qbank.json', 'application/json; charset=utf-8', 'moodlap_sample_qbank.json', false],
        'sample_csv'  => ['sample_qbank.csv',  'text/csv; charset=utf-8',         'moodlap_sample_qbank.csv',  true],
        'sample_xml'  => ['sample_qbank.xml',  'application/xml; charset=utf-8',  'moodlap_sample_moodle.xml', false],
        'sample_gift' => ['sample_qbank.gift', 'text/plain; charset=utf-8',       'moodlap_sample_moodle.gift', false],
    ];
    [$fname, $ctype, $dlName, $bom] = $map[$action];
    header('Content-Type: ' . $ctype);
    header('Content-Disposition: attachment; filename="' . $dlName . '"');
    if ($bom) {
        echo "\xEF\xBB\xBF";
    }
    readfile($sampleDir . '/' . $fname);
    exit;
}

// =========================================================================
// EXPORT (JSON / CSV / MOODLE XML / MOODLE GIFT)
// =========================================================================
if (in_array($action, ['export_json', 'export_csv', 'export_xml', 'export_gift'], true)) {
    $sqlExp = 'SELECT q.*, c.name AS category_name
               FROM questions q
               LEFT JOIN question_categories c ON c.id = q.category_id
               WHERE q.user_id = ?';
    $paramsExp = [$userId];
    if ($filterCat > 0) {
        $sqlExp .= ' AND q.category_id = ?';
        $paramsExp[] = $filterCat;
    }
    $sqlExp .= ' ORDER BY q.id ASC';
    $stmtExp = $pdo->prepare($sqlExp);
    $stmtExp->execute($paramsExp);
    $rows = $stmtExp->fetchAll();
    $optsByQ = get_options_for_questions(array_map(fn($r) => (int) $r['id'], $rows));

    if ($action === 'export_xml') {
        header('Content-Type: application/xml; charset=utf-8');
        header('Content-Disposition: attachment; filename="moodlap_moodle_' . date('Ymd_His') . '.xml"');
        echo qbank_export_moodle_xml($rows, $optsByQ);
        exit;
    }
    if ($action === 'export_gift') {
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="moodlap_moodle_' . date('Ymd_His') . '.gift"');
        echo qbank_export_gift($rows, $optsByQ);
        exit;
    }
    if ($action === 'export_json') {
        $payload = [];
        foreach ($rows as $r) {
            $opts = $optsByQ[(int) $r['id']] ?? [];
            $payload[] = [
                'category' => $r['category_name'] ?: t('space_qbank_heading'),
                'qtype' => $r['qtype'],
                'question_text' => $r['question_text'],
                'explanation' => $r['explanation'] ?? '',
                'default_mark' => (float) $r['default_mark'],
                'options' => array_map(fn($o) => [
                    'text' => $o['option_text'],
                    'is_correct' => (int) $o['is_correct'] === 1,
                ], $opts),
            ];
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="moodlap_qbank_' . date('Ymd_His') . '.json"');
        echo json_encode(['version' => '1.0', 'questions' => $payload], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }

    // CSV
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="moodlap_qbank_' . date('Ymd_His') . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['category', 'qtype', 'question_text', 'option_a', 'option_b', 'option_c', 'option_d', 'correct_letters', 'explanation']);
    foreach ($rows as $r) {
        $opts = $optsByQ[(int) $r['id']] ?? [];
        $letters = ['A', 'B', 'C', 'D', 'E', 'F'];
        $correctLetters = [];
        $optTexts = ['', '', '', ''];
        foreach ($opts as $i => $o) {
            if ($i < 4) {
                $optTexts[$i] = $o['option_text'];
            }
            if ((int) $o['is_correct'] === 1 && isset($letters[$i])) {
                $correctLetters[] = $letters[$i];
            }
        }
        fputcsv($out, [
            $r['category_name'] ?: t('space_qbank_heading'),
            $r['qtype'],
            $r['question_text'],
            $optTexts[0], $optTexts[1], $optTexts[2], $optTexts[3],
            implode('|', $correctLetters),
            $r['explanation'] ?? '',
        ]);
    }
    fclose($out);
    exit;
}

// Helper to insert parsed questions batch
$insertParsedBatch = function (array $items, int $targetCatId) use ($pdo, $userId): int {
    $imported = 0;
    $stmtQ = $pdo->prepare(
        'INSERT INTO questions (user_id, category_id, qtype, question_text, explanation, default_mark)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmtO = $pdo->prepare(
        'INSERT INTO question_options (question_id, option_text, is_correct, sort_order) VALUES (?, ?, ?, ?)'
    );
    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }
        $qtext = trim((string) ($item['question_text'] ?? ''));
        $qtype = in_array($item['qtype'] ?? '', ['single', 'multiple', 'truefalse'], true) ? $item['qtype'] : 'single';
        $opts = $item['options'] ?? [];
        if ($qtext === '' || !is_array($opts) || count($opts) < 2) {
            continue;
        }
        $stmtQ->execute([
            $userId,
            $targetCatId,
            $qtype,
            $qtext,
            trim((string) ($item['explanation'] ?? '')),
            max(0.5, (float) ($item['default_mark'] ?? 1.0)),
        ]);
        $qid = (int) $pdo->lastInsertId();
        foreach ($opts as $i => $o) {
            $txt = trim((string) ($o['text'] ?? ''));
            if ($txt === '') {
                continue;
            }
            $stmtO->execute([$qid, $txt, !empty($o['is_correct']) ? 1 : 0, $i + 1]);
        }
        $imported++;
    }
    return $imported;
};

// =========================================================================
// POST ACTIONS
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $postAction = (string) ($_POST['post_action'] ?? '');

    // --- Categories CRUD ---
    if ($postAction === 'add_category') {
        $catName = trim((string) ($_POST['cat_name'] ?? ''));
        $catDesc = trim((string) ($_POST['cat_desc'] ?? ''));
        if ($catName !== '') {
            $pdo->prepare('INSERT INTO question_categories (user_id, name, description) VALUES (?, ?, ?)')->execute([$userId, $catName, $catDesc]);
            flash_set('success', $lang === 'en' ? 'Category created.' : 'Đã thêm danh mục mới.');
        }
        redirect('qbank.php?tab=categories');
    }

    if ($postAction === 'rename_category') {
        $cid = (int) ($_POST['category_id'] ?? 0);
        $catName = trim((string) ($_POST['cat_name'] ?? ''));
        if ($cid > 0 && $catName !== '') {
            $pdo->prepare('UPDATE question_categories SET name = ? WHERE id = ? AND user_id = ?')->execute([$catName, $cid, $userId]);
            flash_set('success', $lang === 'en' ? 'Category updated.' : 'Đã cập nhật tên danh mục.');
        }
        redirect('qbank.php?tab=categories');
    }

    if ($postAction === 'delete_category') {
        $cid = (int) ($_POST['category_id'] ?? 0);
        if ($cid > 0 && count($categories) > 1 && $cid !== $defaultCatId) {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE questions SET category_id = ? WHERE category_id = ? AND user_id = ?')->execute([$defaultCatId, $cid, $userId]);
            $pdo->prepare('DELETE FROM question_categories WHERE id = ? AND user_id = ?')->execute([$cid, $userId]);
            $pdo->commit();
            flash_set('success', $lang === 'en' ? 'Category deleted (questions moved to default category).' : 'Đã xóa danh mục (các câu hỏi được chuyển về danh mục mặc định).');
        }
        redirect('qbank.php?tab=categories');
    }

    // --- Duplicate single question ---
    if ($postAction === 'duplicate_question') {
        $srcId = (int) ($_POST['question_id'] ?? 0);
        $stmtSrc = $pdo->prepare('SELECT * FROM questions WHERE id = ? AND user_id = ?');
        $stmtSrc->execute([$srcId, $userId]);
        $src = $stmtSrc->fetch();
        if ($src) {
            $srcOpts = get_question_options($srcId);
            $pdo->beginTransaction();
            $stmtIns = $pdo->prepare(
                'INSERT INTO questions (user_id, category_id, qtype, question_text, explanation, default_mark)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $copySuffix = $lang === 'en' ? ' (Copy)' : ' (Bản sao)';
            $stmtIns->execute([
                $userId,
                $src['category_id'],
                $src['qtype'],
                $src['question_text'] . $copySuffix,
                $src['explanation'],
                $src['default_mark'],
            ]);
            $newQid = (int) $pdo->lastInsertId();
            $stmtO = $pdo->prepare('INSERT INTO question_options (question_id, option_text, is_correct, sort_order) VALUES (?, ?, ?, ?)');
            foreach ($srcOpts as $o) {
                $stmtO->execute([$newQid, $o['option_text'], $o['is_correct'], $o['sort_order']]);
            }
            $pdo->commit();
            flash_set('success', $lang === 'en' ? 'Question duplicated.' : 'Đã nhân bản câu hỏi.');
        }
        redirect('qbank.php' . ($filterCat > 0 ? '?cat=' . $filterCat : ''));
    }

    // --- Delete single question ---
    if ($postAction === 'delete_question') {
        $qid = (int) ($_POST['question_id'] ?? 0);
        if ($qid > 0) {
            $pdo->prepare('DELETE FROM questions WHERE id = ? AND user_id = ?')->execute([$qid, $userId]);
            flash_set('success', $lang === 'en' ? 'Question deleted.' : 'Đã xóa câu hỏi.');
        }
        redirect('qbank.php' . ($filterCat > 0 ? '?cat=' . $filterCat : ''));
    }

    // --- Bulk actions (Move / Delete selected) ---
    if ($postAction === 'bulk_action') {
        $selectedIds = array_values(array_unique(array_filter(array_map('intval', $_POST['selected_ids'] ?? []), fn($v) => $v > 0)));
        $bulkType = (string) ($_POST['bulk_type'] ?? '');
        if (!empty($selectedIds)) {
            $ph = implode(',', array_fill(0, count($selectedIds), '?'));
            if ($bulkType === 'delete') {
                $stmt = $pdo->prepare("DELETE FROM questions WHERE user_id = ? AND id IN ($ph)");
                $stmt->execute(array_merge([$userId], $selectedIds));
                flash_set('success', $lang === 'en'
                    ? 'Deleted ' . count($selectedIds) . ' selected questions.'
                    : 'Đã xóa ' . count($selectedIds) . ' câu hỏi đã chọn.');
            } elseif ($bulkType === 'move') {
                $targetCat = (int) ($_POST['move_target_cat'] ?? $defaultCatId);
                if (in_array($targetCat, $catIdsValid, true)) {
                    $stmt = $pdo->prepare("UPDATE questions SET category_id = ? WHERE user_id = ? AND id IN ($ph)");
                    $stmt->execute(array_merge([$targetCat, $userId], $selectedIds));
                    flash_set('success', $lang === 'en'
                        ? 'Moved ' . count($selectedIds) . ' questions.'
                        : 'Đã chuyển ' . count($selectedIds) . ' câu hỏi sang danh mục mới.');
                }
            }
        }
        redirect('qbank.php' . ($filterCat > 0 ? '?cat=' . $filterCat : ''));
    }

    // --- Save (Add/Edit) Question ---
    if ($postAction === 'save_question') {
        $editId = (int) ($_POST['question_id'] ?? 0);
        $catId = (int) ($_POST['category_id'] ?? $defaultCatId);
        if (!in_array($catId, $catIdsValid, true)) {
            $catId = $defaultCatId;
        }
        $qtype = in_array($_POST['qtype'] ?? '', ['single', 'multiple', 'truefalse'], true) ? $_POST['qtype'] : 'single';
        $qtext = trim((string) ($_POST['question_text'] ?? ''));
        $explanation = trim((string) ($_POST['explanation'] ?? ''));
        $mark = max(0.5, min(100.0, (float) ($_POST['default_mark'] ?? 1.0)));

        $parsedOptions = [];
        if ($qtype === 'truefalse') {
            $tfCorrect = ($_POST['tf_correct'] ?? 'true') === 'true';
            $parsedOptions = [
                ['text' => $lang === 'en' ? 'True' : 'Đúng', 'is_correct' => $tfCorrect],
                ['text' => $lang === 'en' ? 'False' : 'Sai', 'is_correct' => !$tfCorrect],
            ];
        } else {
            $optTexts = $_POST['option_text'] ?? [];
            $optCorrectIndices = $_POST['option_correct'] ?? [];
            if (!is_array($optCorrectIndices)) {
                $optCorrectIndices = [$optCorrectIndices];
            }
            $correctSet = array_map('intval', $optCorrectIndices);
            foreach ($optTexts as $idx => $txt) {
                $cleanTxt = trim((string) $txt);
                if ($cleanTxt === '') {
                    continue;
                }
                $parsedOptions[] = ['text' => $cleanTxt, 'is_correct' => in_array((int) $idx, $correctSet, true)];
            }
        }

        $hasCorrect = false;
        foreach ($parsedOptions as $po) {
            if ($po['is_correct']) {
                $hasCorrect = true;
                break;
            }
        }

        if ($qtext === '' || count($parsedOptions) < 2 || !$hasCorrect) {
            flash_set('danger', $lang === 'en'
                ? 'Please provide question text, at least 2 options, and mark at least 1 correct answer.'
                : 'Vui lòng nhập nội dung câu hỏi, tối thiểu 2 đáp án và chọn ít nhất 1 đáp án đúng.');
            redirect('qbank.php' . ($editId > 0 ? '?edit=' . $editId : '?new=1'));
        }

        $pdo->beginTransaction();
        try {
            if ($editId > 0) {
                $pdo->prepare(
                    'UPDATE questions SET category_id = ?, qtype = ?, question_text = ?, explanation = ?, default_mark = ?
                     WHERE id = ? AND user_id = ?'
                )->execute([$catId, $qtype, $qtext, $explanation, $mark, $editId, $userId]);
                $pdo->prepare('DELETE FROM question_options WHERE question_id = ?')->execute([$editId]);
                $qid = $editId;
            } else {
                $pdo->prepare(
                    'INSERT INTO questions (user_id, category_id, qtype, question_text, explanation, default_mark)
                     VALUES (?, ?, ?, ?, ?, ?)'
                )->execute([$userId, $catId, $qtype, $qtext, $explanation, $mark]);
                $qid = (int) $pdo->lastInsertId();
            }

            $stmtOpt = $pdo->prepare('INSERT INTO question_options (question_id, option_text, is_correct, sort_order) VALUES (?, ?, ?, ?)');
            foreach ($parsedOptions as $i => $po) {
                $stmtOpt->execute([$qid, $po['text'], $po['is_correct'] ? 1 : 0, $i + 1]);
            }

            // If created from Edit Quiz ("Add a new question"), attach automatically to that quiz!
            if ($returnQuizId > 0 && $editId === 0) {
                $chkQ = $pdo->prepare('SELECT id FROM quizzes WHERE id = ? AND user_id = ?');
                $chkQ->execute([$returnQuizId, $userId]);
                if ($chkQ->fetch()) {
                    $maxOrd = (int) $pdo->query("SELECT COALESCE(MAX(sort_order), 0) FROM quiz_questions WHERE quiz_id = $returnQuizId")->fetchColumn();
                    $pdo->prepare('INSERT IGNORE INTO quiz_questions (quiz_id, question_id, sort_order, mark) VALUES (?, ?, ?, ?)')
                        ->execute([$returnQuizId, $qid, $maxOrd + 1, $mark]);
                }
            }

            $pdo->commit();
            flash_set('success', $lang === 'en' ? 'Question saved.' : 'Đã lưu câu hỏi thành công.');
            if ($returnQuizId > 0) {
                redirect('quiz_questions.php?id=' . $returnQuizId);
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash_set('danger', 'Error: ' . $e->getMessage());
        }
        redirect('qbank.php?cat=' . $catId);
    }

    // --- Import Pasted JSON from AI ---
    if ($postAction === 'import_json_text') {
        $targetCatId = (int) ($_POST['import_category_id'] ?? $defaultCatId);
        if (!in_array($targetCatId, $catIdsValid, true)) {
            $targetCatId = $defaultCatId;
        }
        $rawText = trim((string) ($_POST['json_text'] ?? ''));
        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/is', $rawText, $m)) {
            $rawText = trim($m[1]);
        }
        $decoded = json_decode($rawText, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            flash_set('danger', $lang === 'en'
                ? 'Invalid JSON format. Please check the pasted JSON.'
                : 'Định dạng JSON không hợp lệ. Vui lòng kiểm tra lại đoạn JSON đã dán.');
            redirect('qbank.php?tab=import');
        }
        $items = isset($decoded['questions']) && is_array($decoded['questions']) ? $decoded['questions'] : $decoded;

        $pdo->beginTransaction();
        try {
            $imported = $insertParsedBatch($items, $targetCatId);
            $pdo->commit();
            flash_set('success', $lang === 'en'
                ? "Imported $imported questions from pasted JSON."
                : "Đã nhập thành công $imported câu hỏi từ JSON.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash_set('danger', 'Import error: ' . $e->getMessage());
        }
        redirect('qbank.php?cat=' . $targetCatId);
    }

    // --- Import File (Moodle XML, Moodle GIFT, JSON, CSV) ---
    if ($postAction === 'import_file') {
        $targetCatId = (int) ($_POST['import_category_id'] ?? $defaultCatId);
        if (!in_array($targetCatId, $catIdsValid, true)) {
            $targetCatId = $defaultCatId;
        }
        $file = $_FILES['import_file'] ?? null;
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            flash_set('danger', $lang === 'en' ? 'Please choose a valid file.' : 'Vui lòng chọn tệp hợp lệ.');
            redirect('qbank.php?tab=import');
        }

        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        $raw = (string) file_get_contents($file['tmp_name']);
        $items = [];

        if ($ext === 'xml') {
            $items = qbank_parse_moodle_xml($raw);
        } elseif ($ext === 'gift' || $ext === 'txt') {
            $items = qbank_parse_gift($raw);
        } elseif ($ext === 'json') {
            $decoded = json_decode($raw, true);
            $items = isset($decoded['questions']) && is_array($decoded['questions'])
                ? $decoded['questions']
                : (is_array($decoded) ? $decoded : []);
        } elseif ($ext === 'csv') {
            $fh = fopen($file['tmp_name'], 'r');
            if ($fh) {
                $firstBytes = fread($fh, 3);
                if ($firstBytes !== "\xEF\xBB\xBF") {
                    rewind($fh);
                }
                fgetcsv($fh); // header
                $letterMap = ['A' => 0, 'B' => 1, 'C' => 2, 'D' => 3];
                while (($row = fgetcsv($fh)) !== false) {
                    if (count($row) < 8) {
                        continue;
                    }
                    $qtype = in_array(trim($row[1]), ['single', 'multiple', 'truefalse'], true) ? trim($row[1]) : 'single';
                    $qtext = trim($row[2]);
                    $optRaw = [trim($row[3]), trim($row[4]), trim($row[5]), trim($row[6])];
                    $correctTokens = array_map('strtoupper', array_map('trim', preg_split('/[|,;]+/', (string) $row[7])));
                    $expl = trim((string) ($row[8] ?? ''));
                    if ($qtext === '') {
                        continue;
                    }
                    $optsToSave = [];
                    foreach ($optRaw as $idx => $ot) {
                        if ($ot === '') {
                            continue;
                        }
                        $letter = array_search($idx, $letterMap, true);
                        $optsToSave[] = ['text' => $ot, 'is_correct' => in_array($letter, $correctTokens, true)];
                    }
                    if (count($optsToSave) >= 2) {
                        $items[] = [
                            'qtype' => $qtype,
                            'question_text' => $qtext,
                            'explanation' => $expl,
                            'default_mark' => 1.0,
                            'options' => $optsToSave,
                        ];
                    }
                }
                fclose($fh);
            }
        }

        $pdo->beginTransaction();
        try {
            $imported = $insertParsedBatch($items, $targetCatId);
            $pdo->commit();
            flash_set('success', $lang === 'en'
                ? "Imported $imported questions successfully."
                : "Đã nhập thành công $imported câu hỏi vào Ngân hàng câu hỏi.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash_set('danger', 'Import error: ' . $e->getMessage());
        }
        redirect('qbank.php?cat=' . $targetCatId);
    }
}

// Check if creating/editing a question
$editQuestion = null;
$editOptions = [];
$editId = (int) ($_GET['edit'] ?? 0);
$showQuestionForm = isset($_GET['new']) || $editId > 0;
if ($editId > 0) {
    $stmtEq = $pdo->prepare('SELECT * FROM questions WHERE id = ? AND user_id = ?');
    $stmtEq->execute([$editId, $userId]);
    $editQuestion = $stmtEq->fetch() ?: null;
    if ($editQuestion) {
        $editOptions = get_question_options($editId);
    }
}

// Fetch filtered questions for Questions tab
$sqlList = 'SELECT q.*, c.name AS category_name
            FROM questions q
            LEFT JOIN question_categories c ON c.id = q.category_id
            WHERE q.user_id = ?';
$paramsList = [$userId];
if ($filterCat > 0) {
    $sqlList .= ' AND q.category_id = ?';
    $paramsList[] = $filterCat;
}
if (in_array($filterType, ['single', 'multiple', 'truefalse'], true)) {
    $sqlList .= ' AND q.qtype = ?';
    $paramsList[] = $filterType;
}
if ($searchQuery !== '') {
    $sqlList .= ' AND q.question_text LIKE ?';
    $paramsList[] = '%' . $searchQuery . '%';
}
$sqlList .= ' ORDER BY q.id DESC';
$stmtList = $pdo->prepare($sqlList);
$stmtList->execute($paramsList);
$questions = $stmtList->fetchAll();
$optsByQ = get_options_for_questions(array_map(fn($r) => (int) $r['id'], $questions));

$pageTitle = t('qbank_title');
$pageId = 'page-mod-qbank-index';
$activeNav = 'space';
$breadcrumbs = [
    ['label' => t('nav_dashboard'), 'url' => base_url('dashboard.php')],
    ['label' => t('space_title'), 'url' => base_url('space.php')],
    ['label' => t('qbank_title'), 'url' => null],
];
require dirname(__DIR__) . '/app/views/layouts/header.php';
?>

<div class="boost-page-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
        <h1><i class="fa-solid fa-database text-primary me-2"></i><?= e(t('qbank_title')) ?></h1>
    </div>
    <div class="d-flex gap-2">
        <?php if ($returnQuizId > 0): ?>
            <a href="<?= e(base_url('quiz_questions.php?id=' . $returnQuizId)) ?>" class="btn btn-sm btn-outline-secondary">
                <i class="fa-solid fa-arrow-left me-1"></i><?= $lang === 'en' ? 'Back to Edit Quiz' : 'Quay lại Chỉnh sửa Quiz' ?>
            </a>
        <?php endif; ?>
        <a href="<?= e(base_url('quiz_edit.php')) ?>" class="btn btn-sm btn-success">
            <i class="fa-solid fa-plus me-1"></i><?= e(t('space_create_quiz')) ?>
        </a>
    </div>
</div>

<!-- Moodle Boost Secondary Navigation Tabs (mod_qbank) -->
<ul class="nav nav-tabs mb-4">
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'questions' ? 'active fw-semibold' : '' ?>" href="<?= e(base_url('qbank.php?tab=questions')) ?>">
            <i class="fa-regular fa-circle-question me-1"></i><?= $lang === 'en' ? 'Questions' : 'Câu hỏi' ?>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'categories' ? 'active fw-semibold' : '' ?>" href="<?= e(base_url('qbank.php?tab=categories')) ?>">
            <i class="fa-regular fa-folder-open me-1"></i><?= $lang === 'en' ? 'Categories' : 'Danh mục' ?>
            <span class="badge bg-secondary-subtle text-secondary ms-1"><?= count($categories) ?></span>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'import' ? 'active fw-semibold' : '' ?>" href="<?= e(base_url('qbank.php?tab=import')) ?>">
            <i class="fa-solid fa-file-import me-1"></i><?= $lang === 'en' ? 'Import' : 'Nhập' ?>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'export' ? 'active fw-semibold' : '' ?>" href="<?= e(base_url('qbank.php?tab=export')) ?>">
            <i class="fa-solid fa-file-export me-1"></i><?= $lang === 'en' ? 'Export' : 'Xuất' ?>
        </a>
    </li>
</ul>

<?php if ($tab === 'questions'): ?>
    <!-- Add / Edit Question Collapsible Card -->
    <div class="collapse <?= $showQuestionForm ? 'show' : '' ?> mb-4" id="qbankEditorCollapse">
        <div class="card border-primary shadow-sm" style="border-radius:0.75rem;">
            <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
                <span class="fw-bold text-primary">
                    <i class="fa-solid fa-pen-to-square me-1"></i>
                    <?= $editQuestion ? ($lang === 'en' ? 'Edit Question' : 'Chỉnh sửa câu hỏi') : e(t('qbank_add')) ?>
                </span>
                <a href="<?= e(base_url('qbank.php')) ?>" class="btn-close" aria-label="Close"></a>
            </div>
            <div class="card-body">
                <form method="post" action="<?= e(base_url('qbank.php')) ?>" id="qbankForm">
                    <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="post_action" value="save_question">
                    <input type="hidden" name="question_id" value="<?= (int) ($editQuestion['id'] ?? 0) ?>">
                    <input type="hidden" name="return_quiz" value="<?= $returnQuizId ?>">

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-4">
                            <label class="form-label small fw-semibold"><?= e(t('category')) ?></label>
                            <select name="category_id" class="form-select form-select-sm">
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?= (int) $c['id'] ?>"
                                        <?= ((int) ($editQuestion['category_id'] ?? ($filterCat ?: $defaultCatId)) === (int) $c['id']) ? 'selected' : '' ?>>
                                        <?= e($c['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-8 col-md-5">
                            <label class="form-label small fw-semibold"><?= $lang === 'en' ? 'Question type' : 'Loại câu hỏi' ?></label>
                            <select name="qtype" id="qtypeSelect" class="form-select form-select-sm">
                                <?php $curType = $editQuestion['qtype'] ?? 'single'; ?>
                                <option value="single" <?= $curType === 'single' ? 'selected' : '' ?>><?= e(t('qtype_single')) ?></option>
                                <option value="multiple" <?= $curType === 'multiple' ? 'selected' : '' ?>><?= e(t('qtype_multiple')) ?></option>
                                <option value="truefalse" <?= $curType === 'truefalse' ? 'selected' : '' ?>><?= e(t('qtype_truefalse')) ?></option>
                            </select>
                        </div>
                        <div class="col-4 col-md-3">
                            <label class="form-label small fw-semibold"><?= $lang === 'en' ? 'Default mark' : 'Điểm mặc định' ?></label>
                            <input type="number" name="default_mark" step="0.5" min="0.5" max="100" class="form-control form-control-sm"
                                   value="<?= e((string) ($editQuestion['default_mark'] ?? '1.00')) ?>">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold"><?= e(t('question_text')) ?></label>
                        <textarea name="question_text" rows="3" class="form-control form-control-sm" required><?= e($editQuestion['question_text'] ?? '') ?></textarea>
                    </div>

                    <?php
                    $tfIsTrue = true;
                    if ($editQuestion && $curType === 'truefalse' && !empty($editOptions)) {
                        $tfIsTrue = (int) $editOptions[0]['is_correct'] === 1;
                    }
                    ?>
                    <div id="tfOptionsPanel" class="mb-3 <?= $curType === 'truefalse' ? '' : 'd-none' ?>">
                        <label class="form-label small fw-semibold"><?= $lang === 'en' ? 'Correct answer' : 'Đáp án đúng' ?></label>
                        <div class="d-flex gap-3">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="tf_correct" id="tfTrue" value="true" <?= $tfIsTrue ? 'checked' : '' ?>>
                                <label class="form-check-label" for="tfTrue"><?= $lang === 'en' ? 'True' : 'Đúng' ?></label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="tf_correct" id="tfFalse" value="false" <?= !$tfIsTrue ? 'checked' : '' ?>>
                                <label class="form-check-label" for="tfFalse"><?= $lang === 'en' ? 'False' : 'Sai' ?></label>
                            </div>
                        </div>
                    </div>

                    <div id="mcOptionsPanel" class="mb-3 <?= $curType === 'truefalse' ? 'd-none' : '' ?>">
                        <label class="form-label small fw-semibold"><?= e(t('options_label')) ?></label>
                        <div class="row g-2">
                            <?php
                            $slots = max(4, count($editOptions));
                            for ($i = 0; $i < $slots; $i++):
                                $optText = $editOptions[$i]['option_text'] ?? '';
                                $optCorrect = isset($editOptions[$i]) && (int) $editOptions[$i]['is_correct'] === 1;
                            ?>
                                <div class="col-12 col-md-6">
                                    <div class="input-group input-group-sm">
                                        <div class="input-group-text">
                                            <input class="form-check-input mt-0 option-correct-input"
                                                   type="<?= $curType === 'multiple' ? 'checkbox' : 'radio' ?>"
                                                   name="option_correct[]"
                                                   value="<?= $i ?>"
                                                   title="<?= e(t('mark_correct')) ?>"
                                                   <?= $optCorrect ? 'checked' : '' ?>>
                                        </div>
                                        <input type="text" name="option_text[<?= $i ?>]" class="form-control"
                                               placeholder="<?= e(($lang === 'en' ? 'Option ' : 'Đáp án ') . chr(65 + $i)) ?>"
                                               value="<?= e($optText) ?>">
                                    </div>
                                </div>
                            <?php endfor; ?>
                        </div>
                        <div class="form-text"><?= $lang === 'en' ? 'Tick the box on the left to mark correct option(s).' : 'Tích vào ô bên trái để đánh dấu đáp án đúng.' ?></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold"><?= e(t('explanation')) ?></label>
                        <textarea name="explanation" rows="2" class="form-control form-control-sm"><?= e($editQuestion['explanation'] ?? '') ?></textarea>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm px-4"><?= e(t('save')) ?></button>
                        <a href="<?= e(base_url($returnQuizId > 0 ? 'quiz_questions.php?id=' . $returnQuizId : 'qbank.php')) ?>" class="btn btn-outline-secondary btn-sm"><?= e(t('cancel')) ?></a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Moodle Filter & Action Bar -->
    <div class="boost-main-card">
        <form method="get" action="<?= e(base_url('qbank.php')) ?>" class="row g-2 align-items-end mb-3">
            <input type="hidden" name="tab" value="questions">
            <div class="col-12 col-md-4">
                <label class="form-label small fw-semibold mb-1"><?= e(t('category')) ?></label>
                <select name="cat" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="0"><?= $lang === 'en' ? 'All categories' : 'Tất cả danh mục' ?></option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= (int) $c['id'] ?>" <?= $filterCat === (int) $c['id'] ? 'selected' : '' ?>>
                            <?= e($c['name']) ?> (<?= (int) $c['qcount'] ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small fw-semibold mb-1"><?= $lang === 'en' ? 'Type' : 'Loại câu hỏi' ?></label>
                <select name="qtype" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value=""><?= $lang === 'en' ? 'All types' : 'Tất cả loại' ?></option>
                    <option value="single" <?= $filterType === 'single' ? 'selected' : '' ?>><?= e(t('qtype_single')) ?></option>
                    <option value="multiple" <?= $filterType === 'multiple' ? 'selected' : '' ?>><?= e(t('qtype_multiple')) ?></option>
                    <option value="truefalse" <?= $filterType === 'truefalse' ? 'selected' : '' ?>><?= e(t('qtype_truefalse')) ?></option>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small fw-semibold mb-1"><?= $lang === 'en' ? 'Search' : 'Tìm kiếm' ?></label>
                <div class="input-group input-group-sm">
                    <input type="text" name="q" class="form-control" value="<?= e($searchQuery) ?>" placeholder="<?= $lang === 'en' ? 'Keyword...' : 'Từ khóa...' ?>">
                    <button class="btn btn-outline-secondary" type="submit"><i class="fa-solid fa-magnifying-glass"></i></button>
                </div>
            </div>
            <div class="col-12 col-md-2 text-md-end">
                <button type="button" class="btn btn-primary btn-sm w-100" data-bs-toggle="collapse" data-bs-target="#qbankEditorCollapse">
                    <i class="fa-solid fa-plus me-1"></i><?= $lang === 'en' ? 'Create question' : 'Tạo câu hỏi mới' ?>
                </button>
            </div>
        </form>

        <?php if (empty($questions)): ?>
            <div class="alert alert-info mb-0 small">
                <?= $lang === 'en'
                    ? 'No questions match your filter. Click "Create question" or go to the Import tab.'
                    : 'Chưa có câu hỏi nào khớp bộ lọc. Nhấn "Tạo câu hỏi mới" hoặc sang tab Nhập (Import) để thêm nhanh.' ?>
            </div>
        <?php else: ?>
            <form method="post" action="<?= e(base_url('qbank.php')) ?>" id="bulkForm">
                <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="post_action" value="bulk_action">

                <div class="table-responsive">
                    <table class="table table-hover align-middle border small mb-3">
                        <thead class="table-light">
                            <tr>
                                <th style="width:36px;"><input type="checkbox" class="form-check-input" id="selectAllQ"></th>
                                <th style="width:42px;"><?= $lang === 'en' ? 'T' : 'Loại' ?></th>
                                <th><?= e(t('question_text')) ?></th>
                                <th style="width:160px;"><?= e(t('category')) ?></th>
                                <th style="width:75px;"><?= $lang === 'en' ? 'Mark' : 'Điểm' ?></th>
                                <th style="width:170px;" class="text-end"><?= $lang === 'en' ? 'Actions' : 'Thao tác' ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($questions as $q): ?>
                                <?php
                                $qid = (int) $q['id'];
                                $opts = $optsByQ[$qid] ?? [];
                                $typeIcon = match ($q['qtype']) {
                                    'multiple' => '<i class="fa-regular fa-square-check text-success" title="' . e(t('qtype_multiple')) . '"></i>',
                                    'truefalse' => '<i class="fa-solid fa-scale-balanced text-warning" title="' . e(t('qtype_truefalse')) . '"></i>',
                                    default => '<i class="fa-regular fa-circle-dot text-primary" title="' . e(t('qtype_single')) . '"></i>',
                                };
                                $previewPayload = json_encode([
                                    'id' => $qid,
                                    'qtype' => $q['qtype'],
                                    'question_text' => $q['question_text'],
                                    'explanation' => $q['explanation'] ?? '',
                                    'options' => array_map(fn($o) => ['id' => (int) $o['id'], 'text' => $o['option_text'], 'is_correct' => (int) $o['is_correct'] === 1], $opts),
                                ], JSON_UNESCAPED_UNICODE);
                                ?>
                                <tr>
                                    <td><input type="checkbox" class="form-check-input q-row-chk" name="selected_ids[]" value="<?= $qid ?>"></td>
                                    <td class="text-center fs-6"><?= $typeIcon ?></td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= e(mb_strimwidth($q['question_text'], 0, 120, '...')) ?></div>
                                        <div class="text-muted" style="font-size:0.74rem;"><?= count($opts) ?> <?= $lang === 'en' ? 'options' : 'phương án' ?></div>
                                    </td>
                                    <td><span class="badge bg-light text-dark border"><?= e($q['category_name'] ?? '') ?></span></td>
                                    <td><?= number_format((float) $q['default_mark'], 2) ?></td>
                                    <td class="text-end text-nowrap">
                                        <button type="button" class="btn btn-sm btn-outline-info py-0 px-2 preview-q-btn"
                                                title="<?= $lang === 'en' ? 'Preview' : 'Xem trước' ?>"
                                                data-question="<?= e($previewPayload) ?>">
                                            <i class="fa-solid fa-magnifying-glass-plus"></i>
                                        </button>
                                        <a href="<?= e(base_url('qbank.php?edit=' . $qid)) ?>" class="btn btn-sm btn-outline-primary py-0 px-2"
                                           title="<?= $lang === 'en' ? 'Edit' : 'Sửa' ?>">
                                            <i class="fa-solid fa-pen"></i>
                                        </a>
                                        <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 dup-q-btn"
                                                data-qid="<?= $qid ?>" title="<?= $lang === 'en' ? 'Duplicate' : 'Nhân bản' ?>">
                                            <i class="fa-regular fa-clone"></i>
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 del-q-btn"
                                                data-qid="<?= $qid ?>" title="<?= $lang === 'en' ? 'Delete' : 'Xóa' ?>">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Moodle Bulk Actions Bar -->
                <div class="d-flex flex-wrap align-items-center gap-2 bg-light border rounded p-2 small">
                    <span class="fw-semibold text-muted"><?= $lang === 'en' ? 'With selected:' : 'Với các câu đã chọn:' ?></span>
                    <select name="move_target_cat" class="form-select form-select-sm" style="width:auto;">
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" name="bulk_type" value="move" class="btn btn-sm btn-outline-primary">
                        <i class="fa-solid fa-folder-tree me-1"></i><?= $lang === 'en' ? 'Move to' : 'Di chuyển' ?>
                    </button>
                    <button type="submit" name="bulk_type" value="delete" class="btn btn-sm btn-outline-danger"
                            onclick="return confirm('<?= e($lang === 'en' ? 'Delete all selected questions?' : 'Xác nhận xóa tất cả câu hỏi đã chọn?') ?>');">
                        <i class="fa-solid fa-trash me-1"></i><?= $lang === 'en' ? 'Delete selected' : 'Xóa hàng loạt' ?>
                    </button>
                </div>
            </form>

            <!-- Hidden helper forms for single duplicate / delete -->
            <form method="post" action="<?= e(base_url('qbank.php')) ?>" id="singleActionForm" class="d-none">
                <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="post_action" id="singlePostAction" value="">
                <input type="hidden" name="question_id" id="singleQuestionId" value="">
            </form>
        <?php endif; ?>
    </div>

<?php elseif ($tab === 'categories'): ?>
    <div class="row g-4">
        <div class="col-12 col-lg-5">
            <div class="boost-main-card">
                <h2 class="h6 fw-bold mb-3"><i class="fa-solid fa-folder-plus text-primary me-1"></i><?= $lang === 'en' ? 'Add Category' : 'Thêm danh mục mới' ?></h2>
                <form method="post" action="<?= e(base_url('qbank.php')) ?>">
                    <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="post_action" value="add_category">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold"><?= $lang === 'en' ? 'Category name' : 'Tên danh mục' ?></label>
                        <input type="text" name="cat_name" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold"><?= $lang === 'en' ? 'Description' : 'Mô tả' ?></label>
                        <textarea name="cat_desc" rows="2" class="form-control form-control-sm"></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm"><?= e(t('save')) ?></button>
                </form>
            </div>
        </div>
        <div class="col-12 col-lg-7">
            <div class="boost-main-card">
                <h2 class="h6 fw-bold mb-3"><?= $lang === 'en' ? 'Question Categories' : 'Danh sách danh mục câu hỏi' ?></h2>
                <div class="list-group">
                    <?php foreach ($categories as $c): ?>
                        <div class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <form method="post" action="<?= e(base_url('qbank.php')) ?>" class="d-flex align-items-center gap-2 flex-grow-1 m-0">
                                <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="post_action" value="rename_category">
                                <input type="hidden" name="category_id" value="<?= (int) $c['id'] ?>">
                                <input type="text" name="cat_name" class="form-control form-control-sm" value="<?= e($c['name']) ?>" required>
                                <span class="badge bg-primary-subtle text-primary text-nowrap"><?= (int) $c['qcount'] ?> <?= $lang === 'en' ? 'q' : 'câu' ?></span>
                                <button type="submit" class="btn btn-sm btn-outline-primary text-nowrap"><?= e(t('save')) ?></button>
                            </form>
                            <?php if ((int) $c['id'] !== $defaultCatId): ?>
                                <form method="post" action="<?= e(base_url('qbank.php')) ?>" class="m-0"
                                      onsubmit="return confirm('<?= e($lang === 'en' ? 'Delete category? Questions will move to default category.' : 'Xóa danh mục này? Câu hỏi sẽ được chuyển về danh mục mặc định.') ?>');">
                                    <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="post_action" value="delete_category">
                                    <input type="hidden" name="category_id" value="<?= (int) $c['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

<?php elseif ($tab === 'import'): ?>
    <div class="boost-main-card">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <h2 class="h5 fw-bold mb-0"><i class="fa-solid fa-file-import text-primary me-2"></i><?= $lang === 'en' ? 'Import questions into Question Bank' : 'Nhập câu hỏi vào Ngân hàng câu hỏi' ?></h2>
            <span class="badge bg-info-subtle text-info-emphasis">Moodle XML • Moodle GIFT • JSON • CSV • AI</span>
        </div>

        <!-- Sample Templates + 1-click AI Prompt -->
        <div class="bg-light border rounded p-3 mb-4">
            <div class="small fw-semibold mb-2">
                <i class="fa-solid fa-robot text-primary me-1"></i>
                <?= $lang === 'en'
                    ? 'Download sample templates or copy the AI prompt to convert Word/PDF/text into MoodLAP format:'
                    : 'Tải tệp mẫu chuẩn hoặc sao chép Prompt đưa vào AI (ChatGPT, Gemini, Claude) để chuyển đổi từ Word/PDF/đề cương:' ?>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="<?= e(base_url('qbank.php?action=sample_xml')) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-download me-1"></i>Moodle XML</a>
                <a href="<?= e(base_url('qbank.php?action=sample_gift')) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-download me-1"></i>Moodle GIFT</a>
                <a href="<?= e(base_url('qbank.php?action=sample_json')) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-download me-1"></i>JSON</a>
                <a href="<?= e(base_url('qbank.php?action=sample_csv')) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-file-csv me-1"></i>CSV</a>
                <button type="button" id="copyAiPromptBtn" class="btn btn-sm btn-primary">
                    <i class="fa-regular fa-copy me-1"></i><?= $lang === 'en' ? 'Copy AI Prompt' : 'Copy Prompt cho AI' ?>
                </button>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-12 col-lg-6">
                <div class="card border h-100">
                    <div class="card-header bg-white fw-bold small"><?= $lang === 'en' ? 'Upload file (.xml, .gift, .txt, .json, .csv)' : 'Tải tệp lên (.xml, .gift, .txt, .json, .csv)' ?></div>
                    <div class="card-body">
                        <form method="post" action="<?= e(base_url('qbank.php')) ?>" enctype="multipart/form-data">
                            <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="post_action" value="import_file">
                            <div class="mb-3">
                                <label class="form-label small fw-semibold"><?= e(t('category')) ?></label>
                                <select name="import_category_id" class="form-select form-select-sm">
                                    <?php foreach ($categories as $c): ?>
                                        <option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <input type="file" name="import_file" accept=".xml,.gift,.txt,.json,.csv" class="form-control form-control-sm" required>
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm w-100">
                                <i class="fa-solid fa-upload me-1"></i><?= $lang === 'en' ? 'Import file' : 'Nhập từ tệp' ?>
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-12 col-lg-6">
                <div class="card border h-100">
                    <div class="card-header bg-white fw-bold small"><?= $lang === 'en' ? 'Paste JSON directly from AI' : 'Dán trực tiếp JSON từ AI (không cần lưu file)' ?></div>
                    <div class="card-body">
                        <form method="post" action="<?= e(base_url('qbank.php')) ?>">
                            <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="post_action" value="import_json_text">
                            <div class="mb-2">
                                <label class="form-label small fw-semibold"><?= e(t('category')) ?></label>
                                <select name="import_category_id" class="form-select form-select-sm">
                                    <?php foreach ($categories as $c): ?>
                                        <option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-2">
                                <textarea name="json_text" rows="5" class="form-control form-control-sm font-monospace" placeholder='{"version":"1.0","questions":[...]}' required></textarea>
                            </div>
                            <button type="submit" class="btn btn-outline-primary btn-sm w-100">
                                <i class="fa-solid fa-bolt me-1"></i><?= $lang === 'en' ? 'Import pasted JSON' : 'Nhập câu hỏi từ JSON' ?>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

<?php elseif ($tab === 'export'): ?>
    <div class="boost-main-card">
        <h2 class="h5 fw-bold mb-3"><i class="fa-solid fa-file-export text-primary me-2"></i><?= $lang === 'en' ? 'Export questions from Question Bank' : 'Xuất câu hỏi từ Ngân hàng câu hỏi' ?></h2>
        <form method="get" action="<?= e(base_url('qbank.php')) ?>" class="row g-3 align-items-end">
            <div class="col-12 col-md-5">
                <label class="form-label small fw-semibold"><?= $lang === 'en' ? 'Export category' : 'Chọn danh mục xuất' ?></label>
                <select name="cat" class="form-select form-select-sm">
                    <option value="0"><?= $lang === 'en' ? 'All categories' : 'Tất cả danh mục' ?></option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?> (<?= (int) $c['qcount'] ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label small fw-semibold"><?= $lang === 'en' ? 'File format' : 'Định dạng tệp' ?></label>
                <select name="action" class="form-select form-select-sm">
                    <option value="export_xml">Moodle XML format (.xml)</option>
                    <option value="export_gift">Moodle GIFT format (.gift)</option>
                    <option value="export_json">MoodLAP JSON (.json)</option>
                    <option value="export_csv">CSV Spreadsheet (.csv)</option>
                </select>
            </div>
            <div class="col-12 col-md-3">
                <button type="submit" class="btn btn-primary btn-sm w-100">
                    <i class="fa-solid fa-download me-1"></i><?= $lang === 'en' ? 'Export questions' : 'Tải xuống tệp xuất' ?>
                </button>
            </div>
        </form>
    </div>
<?php endif; ?>

<!-- Moodle Question Preview Modal -->
<div class="modal fade" id="questionPreviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="fa-solid fa-magnifying-glass-plus text-primary me-2"></i><?= $lang === 'en' ? 'Preview Question' : 'Xem trước câu hỏi' ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="previewModalBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary btn-sm" id="previewCheckBtn"><i class="fa-solid fa-check me-1"></i><?= e(t('retry_check_btn')) ?></button>
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><?= $lang === 'en' ? 'Close' : 'Đóng' ?></button>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    var qtypeSelect = document.getElementById('qtypeSelect');
    if (qtypeSelect) {
        var tfPanel = document.getElementById('tfOptionsPanel');
        var mcPanel = document.getElementById('mcOptionsPanel');
        qtypeSelect.addEventListener('change', function() {
            var val = qtypeSelect.value;
            if (val === 'truefalse') {
                tfPanel.classList.remove('d-none');
                mcPanel.classList.add('d-none');
            } else {
                tfPanel.classList.add('d-none');
                mcPanel.classList.remove('d-none');
                document.querySelectorAll('.option-correct-input').forEach(function(inp) {
                    inp.type = val === 'multiple' ? 'checkbox' : 'radio';
                });
            }
        });
    }

    var selectAll = document.getElementById('selectAllQ');
    if (selectAll) {
        selectAll.addEventListener('change', function() {
            document.querySelectorAll('.q-row-chk').forEach(function(c) { c.checked = selectAll.checked; });
        });
    }

    var singleForm = document.getElementById('singleActionForm');
    document.querySelectorAll('.dup-q-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            document.getElementById('singlePostAction').value = 'duplicate_question';
            document.getElementById('singleQuestionId').value = btn.dataset.qid;
            singleForm.submit();
        });
    });
    document.querySelectorAll('.del-q-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!confirm(<?= json_encode($lang === 'en' ? 'Delete this question?' : 'Xác nhận xóa câu hỏi này?') ?>)) return;
            document.getElementById('singlePostAction').value = 'delete_question';
            document.getElementById('singleQuestionId').value = btn.dataset.qid;
            singleForm.submit();
        });
    });

    // Interactive Preview Modal
    var previewModalEl = document.getElementById('questionPreviewModal');
    var previewBody = document.getElementById('previewModalBody');
    var previewCheckBtn = document.getElementById('previewCheckBtn');
    var activePreview = null;

    function esc(s) {
        return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    document.querySelectorAll('.preview-q-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            activePreview = JSON.parse(btn.getAttribute('data-question') || '{}');
            var inputType = activePreview.qtype === 'multiple' ? 'checkbox' : 'radio';
            var optsHtml = (activePreview.options || []).map(function(o, idx) {
                return '<label class="answer-option">' +
                    '<input type="' + inputType + '" name="preview_ans" value="' + o.id + '" class="form-check-input mt-1">' +
                    '<span><strong>' + String.fromCharCode(97 + idx) + '.</strong> ' + esc(o.text) + '</span>' +
                    '</label>';
            }).join('');
            previewBody.innerHTML =
                '<div class="que mb-0"><div class="info"><h3 class="no"><?= e(t('question_label')) ?> <span class="qno">1</span></h3></div>' +
                '<div class="content"><div class="qtext">' + esc(activePreview.question_text) + '</div><div class="answer">' + optsHtml + '</div>' +
                '<div id="previewOutcome" class="outcome d-none"></div></div></div>';
            new bootstrap.Modal(previewModalEl).show();
        });
    });

    if (previewCheckBtn) {
        previewCheckBtn.addEventListener('click', function() {
            if (!activePreview) return;
            var checkedIds = [];
            previewBody.querySelectorAll('input[name="preview_ans"]:checked').forEach(function(i) { checkedIds.push(parseInt(i.value, 10)); });
            var correctOpts = (activePreview.options || []).filter(function(o) { return o.is_correct; });
            var correctIds = correctOpts.map(function(o) { return o.id; });
            var allRight = checkedIds.length === correctIds.length && checkedIds.every(function(id) { return correctIds.indexOf(id) !== -1; });
            var out = document.getElementById('previewOutcome');
            if (out) {
                out.classList.remove('d-none', 'is-correct', 'is-incorrect');
                out.classList.add(allRight ? 'is-correct' : 'is-incorrect');
                out.innerHTML = '<div><strong>' + (allRight ? '<?= e(t('status_correct')) ?>' : '<?= e(t('status_incorrect')) ?>') + '</strong> — <?= e(t('correct_answer_is')) ?> ' +
                    esc(correctOpts.map(function(o) { return o.text; }).join('; ')) + '</div>' +
                    (activePreview.explanation ? '<div class="mt-1 small">' + esc(activePreview.explanation) + '</div>' : '');
            }
        });
    }

    // Copy AI Prompt
    var copyBtn = document.getElementById('copyAiPromptBtn');
    if (copyBtn) {
        var aiPromptText = <?= json_encode(
            $lang === 'en'
                ? "Convert the attached document / text into a valid JSON object matching the MoodLAP Question Bank schema below. Return ONLY valid JSON.\n\nRules:\n- qtype: \"single\", \"multiple\", or \"truefalse\".\n- Each question needs >= 2 options and >= 1 option with \"is_correct\": true.\n\nSchema:\n{\"version\":\"1.0\",\"questions\":[{\"qtype\":\"single\",\"question_text\":\"...\",\"explanation\":\"...\",\"default_mark\":1,\"options\":[{\"text\":\"A\",\"is_correct\":true},{\"text\":\"B\",\"is_correct\":false}]}]}"
                : "Hãy chuyển đổi toàn bộ câu hỏi trắc nghiệm từ tài liệu đính kèm sang đúng định dạng JSON chuẩn của MoodLAP dưới đây. Chỉ trả về duy nhất khối JSON hợp lệ.\n\nQuy tắc:\n- qtype chỉ nhận: \"single\" (1 đáp án), \"multiple\" (nhiều đáp án), hoặc \"truefalse\" (Đúng/Sai).\n- Mỗi câu có tối thiểu 2 phương án và ít nhất 1 phương án \"is_correct\": true.\n\nCấu trúc mẫu:\n{\"version\":\"1.0\",\"questions\":[{\"qtype\":\"single\",\"question_text\":\"Nội dung câu hỏi?\",\"explanation\":\"Giải thích đáp án.\",\"default_mark\":1,\"options\":[{\"text\":\"Đáp án A\",\"is_correct\":true},{\"text\":\"Đáp án B\",\"is_correct\":false}]}]}",
            JSON_UNESCAPED_UNICODE
        ) ?>;
        var origHtml = copyBtn.innerHTML;
        copyBtn.addEventListener('click', function() {
            navigator.clipboard.writeText(aiPromptText).then(function() {
                copyBtn.classList.replace('btn-primary', 'btn-success');
                copyBtn.innerHTML = '<i class="fa-solid fa-check me-1"></i><?= $lang === 'en' ? 'Copied Prompt!' : 'Đã sao chép Prompt!' ?>';
                setTimeout(function() {
                    copyBtn.classList.replace('btn-success', 'btn-primary');
                    copyBtn.innerHTML = origHtml;
                }, 2200);
            });
        });
    }
})();
</script>

<?php require dirname(__DIR__) . '/app/views/layouts/footer.php'; ?>
