<?php
declare(strict_types=1);

/**
 * Moodle mod_quiz/edit.php equivalent ("Edit quiz — Questions"):
 * - Top summary bar: Question count, Total of marks, inline Maximum grade, Shuffle toggle
 * - Ordered slots with Move Up / Move Down, inline Mark editor, Remove from quiz
 * - Moodle "+ Add" menu:
 *   1. From Question Bank (modal with category filter + search + checkboxes)
 *   2. Random questions (modal: pick category + count N)
 *   3. A new question (direct link to qbank.php?new=1&return_quiz=ID)
 */

require_once dirname(__DIR__) . '/app/core/bootstrap.php';

$user = require_login();
$userId = (int) $user['id'];
$lang = current_lang();

if (!is_study_mode_active($user)) {
    redirect('space.php');
}

$pdo = db();
$quizId = (int) ($_GET['id'] ?? $_POST['quiz_id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM quizzes WHERE id = ? AND user_id = ?');
$stmt->execute([$quizId, $userId]);
$quiz = $stmt->fetch() ?: null;

if (!$quiz) {
    flash_set('danger', 'Quiz not found.');
    redirect('space.php');
}

// Re-sequence helper
$resequence = function () use ($pdo, $quizId): void {
    $rows = $pdo->prepare('SELECT question_id FROM quiz_questions WHERE quiz_id = ? ORDER BY sort_order ASC, question_id ASC');
    $rows->execute([$quizId]);
    $upd = $pdo->prepare('UPDATE quiz_questions SET sort_order = ? WHERE quiz_id = ? AND question_id = ?');
    $i = 1;
    foreach ($rows->fetchAll(PDO::FETCH_COLUMN) as $qid) {
        $upd->execute([$i++, $quizId, (int) $qid]);
    }
};

// =========================================================================
// POST ACTIONS
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $act = (string) ($_POST['act'] ?? '');

    if ($act === 'update_max_grade') {
        $mg = max(1, min(100, (float) ($_POST['max_grade'] ?? 10)));
        $pdo->prepare('UPDATE quizzes SET max_grade = ? WHERE id = ? AND user_id = ?')->execute([$mg, $quizId, $userId]);
        flash_set('success', $lang === 'en' ? 'Maximum grade updated.' : 'Đã cập nhật điểm tối đa.');
    } elseif ($act === 'toggle_shuffle') {
        $sh = !empty($_POST['shuffle_questions']) ? 1 : 0;
        $pdo->prepare('UPDATE quizzes SET shuffle_questions = ? WHERE id = ? AND user_id = ?')->execute([$sh, $quizId, $userId]);
    } elseif ($act === 'update_mark') {
        $qid = (int) ($_POST['question_id'] ?? 0);
        $mark = max(0.5, min(100, (float) ($_POST['mark'] ?? 1)));
        $pdo->prepare('UPDATE quiz_questions SET mark = ? WHERE quiz_id = ? AND question_id = ?')->execute([$mark, $quizId, $qid]);
    } elseif ($act === 'remove_question') {
        $qid = (int) ($_POST['question_id'] ?? 0);
        $pdo->prepare('DELETE FROM quiz_questions WHERE quiz_id = ? AND question_id = ?')->execute([$quizId, $qid]);
        $resequence();
    } elseif ($act === 'move_up' || $act === 'move_down') {
        $qid = (int) ($_POST['question_id'] ?? 0);
        $rows = $pdo->prepare('SELECT question_id, sort_order FROM quiz_questions WHERE quiz_id = ? ORDER BY sort_order ASC, question_id ASC');
        $rows->execute([$quizId]);
        $list = $rows->fetchAll();
        $idx = -1;
        foreach ($list as $i => $r) {
            if ((int) $r['question_id'] === $qid) {
                $idx = $i;
                break;
            }
        }
        $swapIdx = $act === 'move_up' ? $idx - 1 : $idx + 1;
        if ($idx >= 0 && $swapIdx >= 0 && $swapIdx < count($list)) {
            $tmp = $list[$idx];
            $list[$idx] = $list[$swapIdx];
            $list[$swapIdx] = $tmp;
            $upd = $pdo->prepare('UPDATE quiz_questions SET sort_order = ? WHERE quiz_id = ? AND question_id = ?');
            foreach ($list as $i => $r) {
                $upd->execute([$i + 1, $quizId, (int) $r['question_id']]);
            }
        }
    } elseif ($act === 'add_from_bank') {
        $qids = array_values(array_unique(array_filter(array_map('intval', $_POST['question_ids'] ?? []), fn($v) => $v > 0)));
        if (!empty($qids)) {
            $ph = implode(',', array_fill(0, count($qids), '?'));
            $stmtValid = $pdo->prepare("SELECT id, default_mark FROM questions WHERE user_id = ? AND id IN ($ph)");
            $stmtValid->execute(array_merge([$userId], $qids));
            $maxOrd = (int) $pdo->query("SELECT COALESCE(MAX(sort_order), 0) FROM quiz_questions WHERE quiz_id = $quizId")->fetchColumn();
            $stmtIns = $pdo->prepare('INSERT IGNORE INTO quiz_questions (quiz_id, question_id, sort_order, mark) VALUES (?, ?, ?, ?)');
            $added = 0;
            foreach ($stmtValid->fetchAll() as $vr) {
                $stmtIns->execute([$quizId, (int) $vr['id'], ++$maxOrd, (float) $vr['default_mark']]);
                $added += $stmtIns->rowCount();
            }
            $resequence();
            flash_set('success', $lang === 'en' ? "Added $added question(s) to quiz." : "Đã thêm $added câu hỏi vào bài Quiz.");
        }
    } elseif ($act === 'add_random') {
        $catId = (int) ($_POST['random_cat_id'] ?? 0);
        $count = max(1, min(50, (int) ($_POST['random_count'] ?? 3)));
        $sqlPool = 'SELECT q.id, q.default_mark
                    FROM questions q
                    WHERE q.user_id = ?
                      AND q.id NOT IN (SELECT question_id FROM quiz_questions WHERE quiz_id = ?)';
        $paramsPool = [$userId, $quizId];
        if ($catId > 0) {
            $sqlPool .= ' AND q.category_id = ?';
            $paramsPool[] = $catId;
        }
        $stmtPool = $pdo->prepare($sqlPool);
        $stmtPool->execute($paramsPool);
        $pool = $stmtPool->fetchAll();
        if (empty($pool)) {
            flash_set('warning', $lang === 'en' ? 'No remaining questions available in this category.' : 'Không còn câu hỏi nào chưa có trong đề ở danh mục này.');
        } else {
            shuffle($pool);
            $picked = array_slice($pool, 0, $count);
            $maxOrd = (int) $pdo->query("SELECT COALESCE(MAX(sort_order), 0) FROM quiz_questions WHERE quiz_id = $quizId")->fetchColumn();
            $stmtIns = $pdo->prepare('INSERT IGNORE INTO quiz_questions (quiz_id, question_id, sort_order, mark) VALUES (?, ?, ?, ?)');
            foreach ($picked as $p) {
                $stmtIns->execute([$quizId, (int) $p['id'], ++$maxOrd, (float) $p['default_mark']]);
            }
            $resequence();
            flash_set('success', $lang === 'en'
                ? 'Added ' . count($picked) . ' random question(s).'
                : 'Đã thêm ngẫu nhiên ' . count($picked) . ' câu hỏi vào bài Quiz.');
        }
    }

    redirect('quiz_questions.php?id=' . $quizId);
}

// Fetch current quiz questions
$stmtQQ = $pdo->prepare(
    'SELECT qq.question_id, qq.sort_order, qq.mark, q.qtype, q.question_text, c.name AS category_name
     FROM quiz_questions qq
     JOIN questions q ON q.id = qq.question_id
     LEFT JOIN question_categories c ON c.id = q.category_id
     WHERE qq.quiz_id = ?
     ORDER BY qq.sort_order ASC, qq.question_id ASC'
);
$stmtQQ->execute([$quizId]);
$quizQuestions = $stmtQQ->fetchAll();
$inQuizIds = array_map(fn($r) => (int) $r['question_id'], $quizQuestions);

$totalMarks = 0.0;
foreach ($quizQuestions as $qq) {
    $totalMarks += (float) $qq['mark'];
}

// Fetch learner's personal categories and bank questions only (excluding sample questions)
$stmtCats = $pdo->prepare(
    'SELECT c.id, c.name, c.user_id,
            (SELECT COUNT(*) FROM questions q WHERE q.category_id = c.id AND q.user_id = ?) AS qcount
     FROM question_categories c
     WHERE c.user_id = ?
     ORDER BY c.id ASC'
);
$stmtCats->execute([$userId, $userId]);
$allCats = $stmtCats->fetchAll();

$stmtBank = $pdo->prepare(
    'SELECT q.id, q.qtype, q.question_text, q.category_id, q.user_id, c.name AS category_name
     FROM questions q
     LEFT JOIN question_categories c ON c.id = q.category_id
     WHERE q.user_id = ?
     ORDER BY q.id DESC'
);
$stmtBank->execute([$userId]);
$bankQuestions = $stmtBank->fetchAll();

$pageTitle = ($lang === 'en' ? 'Questions: ' : 'Câu hỏi: ') . $quiz['title'];
$pageId = 'page-mod-quiz-edit';
$activeNav = 'space';
$breadcrumbs = [
    ['label' => t('nav_dashboard'), 'url' => base_url('dashboard.php')],
    ['label' => t('space_title'), 'url' => base_url('space.php')],
    ['label' => $quiz['title'], 'url' => base_url('quiz_view.php?id=' . $quizId)],
    ['label' => $lang === 'en' ? 'Questions' : 'Câu hỏi', 'url' => null],
];
require dirname(__DIR__) . '/app/views/layouts/header.php';
?>

<div class="boost-page-header">
    <h1><i class="fa-regular fa-circle-question text-primary me-2"></i><?= e($quiz['title']) ?></h1>
</div>

<!-- Moodle Boost Secondary Quiz Navigation -->
<ul class="nav nav-tabs mb-4">
    <li class="nav-item">
        <a class="nav-link" href="<?= e(base_url('quiz_view.php?id=' . $quizId)) ?>">
            <i class="fa-solid fa-list-check me-1"></i><?= $lang === 'en' ? 'Quiz' : 'Bài kiểm tra' ?>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link" href="<?= e(base_url('quiz_edit.php?id=' . $quizId)) ?>">
            <i class="fa-solid fa-sliders me-1"></i><?= $lang === 'en' ? 'Settings' : 'Cài đặt' ?>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link active fw-semibold" href="<?= e(base_url('quiz_questions.php?id=' . $quizId)) ?>">
            <i class="fa-regular fa-circle-question me-1"></i><?= $lang === 'en' ? 'Questions' : 'Câu hỏi' ?>
            <span class="badge bg-primary rounded-pill ms-1"><?= count($quizQuestions) ?></span>
        </a>
    </li>
</ul>

<div class="boost-main-card">
    <!-- Moodle Edit Quiz Top Bar -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 pb-3 mb-3 border-bottom">
        <div class="small">
            <span class="me-3"><strong><?= $lang === 'en' ? 'Questions:' : 'Số câu hỏi:' ?></strong> <?= count($quizQuestions) ?></span>
            <span><strong><?= $lang === 'en' ? 'Total of marks:' : 'Tổng điểm câu hỏi:' ?></strong> <?= number_format($totalMarks, 2) ?></span>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-3">
            <!-- Inline Maximum Grade -->
            <form method="post" action="<?= e(base_url('quiz_questions.php?id=' . $quizId)) ?>" class="d-flex align-items-center gap-1 m-0">
                <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="act" value="update_max_grade">
                <label class="small fw-semibold text-nowrap me-1"><?= $lang === 'en' ? 'Maximum grade' : 'Điểm tối đa' ?></label>
                <input type="number" name="max_grade" step="0.5" min="1" max="100" value="<?= (float) $quiz['max_grade'] ?>"
                       class="form-control form-control-sm" style="width:76px;">
                <button type="submit" class="btn btn-sm btn-outline-primary"><?= e(t('save')) ?></button>
            </form>

            <!-- Shuffle Questions toggle -->
            <form method="post" action="<?= e(base_url('quiz_questions.php?id=' . $quizId)) ?>" class="m-0">
                <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="act" value="toggle_shuffle">
                <div class="form-check m-0">
                    <input class="form-check-input" type="checkbox" name="shuffle_questions" id="shuffleToggle" value="1"
                           <?= !empty($quiz['shuffle_questions']) ? 'checked' : '' ?> onchange="this.form.submit()">
                    <label class="form-check-label small fw-semibold" for="shuffleToggle">
                        <?= $lang === 'en' ? 'Shuffle' : 'Xáo trộn câu hỏi' ?>
                    </label>
                </div>
            </form>
        </div>
    </div>

    <!-- Moodle "+ Add" Dropdown Bar -->
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div class="small text-muted">
            <?= $lang === 'en' ? 'Reorder questions, edit marks inline, or add more questions below.' : 'Sắp xếp thứ tự, sửa điểm trực tiếp từng câu hoặc thêm câu hỏi mới vào bài kiểm tra.' ?>
        </div>
        <div class="dropdown">
            <button class="btn btn-primary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="fa-solid fa-plus me-1"></i><?= $lang === 'en' ? 'Add' : 'Thêm' ?>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm small">
                <li>
                    <a class="dropdown-item" href="<?= e(base_url('qbank.php?new=1&return_quiz=' . $quizId)) ?>">
                        <i class="fa-solid fa-plus text-primary me-2"></i><?= $lang === 'en' ? 'a new question' : 'tạo câu hỏi mới' ?>
                    </a>
                </li>
                <li>
                    <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#addFromBankModal">
                        <i class="fa-solid fa-database text-primary me-2"></i><?= $lang === 'en' ? 'from question bank' : 'từ ngân hàng câu hỏi' ?>
                    </button>
                </li>
                <li>
                    <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#addRandomModal">
                        <i class="fa-solid fa-shuffle text-success me-2"></i><?= $lang === 'en' ? 'a random question' : 'câu hỏi ngẫu nhiên' ?>
                    </button>
                </li>
            </ul>
        </div>
    </div>

    <!-- Ordered Slots List -->
    <?php if (empty($quizQuestions)): ?>
        <div class="alert alert-warning small mb-0">
            <?= $lang === 'en'
                ? 'No questions have been added yet. Click "+ Add" above to pick from your Question Bank or add random questions.'
                : 'Bài kiểm tra chưa có câu hỏi nào. Hãy bấm nút "+ Thêm" ở góc phải để chọn từ Ngân hàng câu hỏi hoặc thêm câu hỏi ngẫu nhiên.' ?>
        </div>
    <?php else: ?>
        <div class="list-group mb-3">
            <?php foreach ($quizQuestions as $idx => $qq): ?>
                <?php
                $qid = (int) $qq['question_id'];
                $typeIcon = match ($qq['qtype']) {
                    'multiple' => '<i class="fa-regular fa-square-check text-success"></i>',
                    'truefalse' => '<i class="fa-solid fa-scale-balanced text-warning"></i>',
                    default => '<i class="fa-regular fa-circle-dot text-primary"></i>',
                };
                ?>
                <div class="list-group-item d-flex flex-wrap align-items-center justify-content-between gap-2 py-2">
                    <div class="d-flex align-items-center gap-2 flex-grow-1 min-w-0">
                        <span class="badge bg-light text-dark border"><?= $idx + 1 ?></span>
                        <div class="btn-group btn-group-sm" role="group">
                            <form method="post" action="<?= e(base_url('quiz_questions.php?id=' . $quizId)) ?>" class="d-inline">
                                <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="act" value="move_up">
                                <input type="hidden" name="question_id" value="<?= $qid ?>">
                                <button type="submit" class="btn btn-outline-secondary py-0 px-1" <?= $idx === 0 ? 'disabled' : '' ?> title="Up">↑</button>
                            </form>
                            <form method="post" action="<?= e(base_url('quiz_questions.php?id=' . $quizId)) ?>" class="d-inline">
                                <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="act" value="move_down">
                                <input type="hidden" name="question_id" value="<?= $qid ?>">
                                <button type="submit" class="btn btn-outline-secondary py-0 px-1" <?= $idx === count($quizQuestions) - 1 ? 'disabled' : '' ?> title="Down">↓</button>
                            </form>
                        </div>
                        <span><?= $typeIcon ?></span>
                        <div class="text-truncate small fw-medium"><?= e($qq['question_text']) ?></div>
                        <?php if (!empty($qq['category_name'])): ?>
                            <span class="badge bg-secondary-subtle text-secondary d-none d-md-inline"><?= e($qq['category_name']) ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="d-flex align-items-center gap-2">
                        <!-- Inline mark editor -->
                        <form method="post" action="<?= e(base_url('quiz_questions.php?id=' . $quizId)) ?>" class="d-flex align-items-center gap-1 m-0">
                            <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="act" value="update_mark">
                            <input type="hidden" name="question_id" value="<?= $qid ?>">
                            <input type="number" name="mark" step="0.5" min="0.5" max="100" value="<?= (float) $qq['mark'] ?>"
                                   class="form-control form-control-sm text-center" style="width:66px;">
                            <button type="submit" class="btn btn-sm btn-outline-success py-0 px-2" title="<?= e(t('save')) ?>">✓</button>
                        </form>
                        <form method="post" action="<?= e(base_url('quiz_questions.php?id=' . $quizId)) ?>" class="m-0">
                            <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="act" value="remove_question">
                            <input type="hidden" name="question_id" value="<?= $qid ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2" title="<?= $lang === 'en' ? 'Remove' : 'Gỡ khỏi đề' ?>">
                                <i class="fa-solid fa-trash"></i>
                            </button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="text-end">
            <a href="<?= e(base_url('quiz_view.php?id=' . $quizId)) ?>" class="btn btn-success btn-sm">
                <i class="fa-solid fa-play me-1"></i><?= $lang === 'en' ? 'Done — Go to Quiz' : 'Xong — Vào trang làm bài' ?>
            </a>
        </div>
    <?php endif; ?>
</div>

<!-- Modal 1: Add from Question Bank -->
<div class="modal fade" id="addFromBankModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="post" action="<?= e(base_url('quiz_questions.php?id=' . $quizId)) ?>" class="modal-content">
            <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="act" value="add_from_bank">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="fa-solid fa-database text-primary me-2"></i><?= $lang === 'en' ? 'Add from the question bank' : 'Thêm từ Ngân hàng câu hỏi' ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-2">
                    <div class="col-12 col-md-6">
                        <select id="modalCatFilter" class="form-select form-select-sm">
                            <option value="0"><?= $lang === 'en' ? 'All categories' : 'Tất cả danh mục' ?></option>
                            <?php foreach ($allCats as $c): ?>
                                <option value="<?= (int) $c['id'] ?>">
                                    <?= e($c['name']) ?> (<?= (int) $c['qcount'] ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-6">
                        <input type="text" id="modalSearchInput" class="form-control form-control-sm" placeholder="<?= $lang === 'en' ? 'Filter by keyword...' : 'Lọc theo từ khóa...' ?>">
                    </div>
                </div>

                <!-- Select All bar -->
                <div class="d-flex justify-content-between align-items-center bg-light border rounded px-3 py-2 mb-2 small">
                    <label class="form-check d-flex align-items-center gap-2 m-0 fw-semibold" style="cursor:pointer;">
                        <input type="checkbox" class="form-check-input mt-0" id="modalSelectAll">
                        <span><?= $lang === 'en' ? 'Select all visible questions' : 'Chọn tất cả câu hỏi đang hiển thị' ?></span>
                    </label>
                    <span class="text-muted" id="modalSelectedCount">0 <?= $lang === 'en' ? 'selected' : 'đã chọn' ?></span>
                </div>

                <div class="list-group small" id="modalBankList">
                    <?php if (empty($bankQuestions)): ?>
                        <div class="alert alert-info mb-0 small">
                            <?= $lang === 'en' ? 'Your Question Bank has no questions yet.' : 'Ngân hàng câu hỏi của bạn chưa có câu hỏi nào.' ?>
                        </div>
                    <?php endif; ?>
                    <?php foreach ($bankQuestions as $bq): ?>
                        <?php $already = in_array((int) $bq['id'], $inQuizIds, true); ?>
                        <label class="list-group-item d-flex align-items-start gap-2 modal-bank-row <?= $already ? 'bg-light text-muted' : '' ?>"
                               data-cat="<?= (int) $bq['category_id'] ?>"
                               data-text="<?= e(mb_strtolower($bq['question_text'])) ?>"
                               style="cursor:<?= $already ? 'default' : 'pointer' ?>;">
                            <input class="form-check-input mt-1 modal-bank-chk" type="checkbox" name="question_ids[]" value="<?= (int) $bq['id'] ?>" <?= $already ? 'disabled checked' : '' ?>>
                            <div class="flex-grow-1">
                                <div class="fw-medium"><?= e($bq['question_text']) ?></div>
                                <div style="font-size:0.74rem;" class="text-muted">
                                    <?= e(t('qtype_' . $bq['qtype'])) ?> • <?= e($bq['category_name'] ?? '') ?>
                                    <?= $already ? (' • <span class="text-success fw-semibold">' . ($lang === 'en' ? 'Already in quiz' : 'Đã có trong đề') . '</span>') : '' ?>
                                </div>
                            </div>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal"><?= e(t('cancel')) ?></button>
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="fa-solid fa-plus me-1"></i><?= $lang === 'en' ? 'Add selected questions to the quiz' : 'Thêm các câu đã chọn vào Quiz' ?>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 2: Add Random Questions -->
<div class="modal fade" id="addRandomModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" action="<?= e(base_url('quiz_questions.php?id=' . $quizId)) ?>" class="modal-content">
            <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="act" value="add_random">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="fa-solid fa-shuffle text-success me-2"></i><?= $lang === 'en' ? 'Add random questions' : 'Thêm câu hỏi ngẫu nhiên' ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-semibold"><?= e(t('category')) ?></label>
                    <select name="random_cat_id" class="form-select form-select-sm">
                        <option value="0"><?= $lang === 'en' ? 'All categories' : 'Tất cả danh mục' ?></option>
                        <?php foreach ($allCats as $c): ?>
                            <option value="<?= (int) $c['id'] ?>">
                                <?= e($c['name']) ?> (<?= (int) $c['qcount'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold"><?= $lang === 'en' ? 'Number of random questions' : 'Số lượng câu hỏi ngẫu nhiên' ?></label>
                    <input type="number" name="random_count" min="1" max="50" value="3" class="form-control form-control-sm" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal"><?= e(t('cancel')) ?></button>
                <button type="submit" class="btn btn-success btn-sm">
                    <i class="fa-solid fa-shuffle me-1"></i><?= $lang === 'en' ? 'Add random questions' : 'Thêm câu hỏi ngẫu nhiên' ?>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
(function() {
    var catSel = document.getElementById('modalCatFilter');
    var searchInp = document.getElementById('modalSearchInput');
    var selectAllChk = document.getElementById('modalSelectAll');
    var countEl = document.getElementById('modalSelectedCount');
    var countSuffix = <?= json_encode($lang === 'en' ? 'selected' : 'đã chọn', JSON_UNESCAPED_UNICODE) ?>;

    function getVisibleSelectableCheckboxes() {
        var list = [];
        document.querySelectorAll('.modal-bank-row').forEach(function(row) {
            if (row.classList.contains('d-none')) return;
            var chk = row.querySelector('.modal-bank-chk');
            if (chk && !chk.disabled) list.push(chk);
        });
        return list;
    }

    function updateSelectAllState() {
        var visible = getVisibleSelectableCheckboxes();
        var checkedTotal = 0;
        document.querySelectorAll('.modal-bank-chk:not(:disabled):checked').forEach(function() { checkedTotal++; });
        if (countEl) countEl.textContent = checkedTotal + ' ' + countSuffix;
        if (selectAllChk) {
            if (visible.length === 0) {
                selectAllChk.checked = false;
                selectAllChk.indeterminate = false;
            } else {
                var visChecked = visible.filter(function(c) { return c.checked; }).length;
                selectAllChk.checked = (visChecked === visible.length);
                selectAllChk.indeterminate = (visChecked > 0 && visChecked < visible.length);
            }
        }
    }

    function filterModal() {
        var c = catSel ? catSel.value : '0';
        var q = searchInp ? searchInp.value.trim().toLowerCase() : '';
        document.querySelectorAll('.modal-bank-row').forEach(function(row) {
            var matchCat = (c === '0' || row.dataset.cat === c);
            var matchTxt = (q === '' || (row.dataset.text || '').indexOf(q) !== -1);
            row.classList.toggle('d-none', !(matchCat && matchTxt));
        });
        updateSelectAllState();
    }

    if (selectAllChk) {
        selectAllChk.addEventListener('change', function() {
            var target = selectAllChk.checked;
            getVisibleSelectableCheckboxes().forEach(function(chk) { chk.checked = target; });
            updateSelectAllState();
        });
    }

    document.querySelectorAll('.modal-bank-chk:not(:disabled)').forEach(function(chk) {
        chk.addEventListener('change', updateSelectAllState);
    });

    if (catSel) catSel.addEventListener('change', filterModal);
    if (searchInp) searchInp.addEventListener('input', filterModal);
    updateSelectAllState();
})();
</script>

<?php require dirname(__DIR__) . '/app/views/layouts/footer.php'; ?>
