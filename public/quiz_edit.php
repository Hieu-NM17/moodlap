<?php
declare(strict_types=1);

/**
 * Moodle mod_quiz Settings form (Step 1 of 2-step Quiz creation/editing).
 * Collapsible Boost accordion sections: General, Timing, Grade, Layout & Behaviour, Review Options.
 * Buttons: "Save and edit questions" (-> quiz_questions.php) & "Save and display" (-> quiz_view.php).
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
$quiz = null;

if ($quizId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM quizzes WHERE id = ? AND user_id = ?');
    $stmt->execute([$quizId, $userId]);
    $quiz = $stmt->fetch() ?: null;
    if (!$quiz) {
        flash_set('danger', 'Quiz not found.');
        redirect('space.php');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $title = trim((string) ($_POST['title'] ?? ''));
    $desc = trim((string) ($_POST['description'] ?? ''));
    $timeLimit = max(0, min(300, (int) ($_POST['time_limit_minutes'] ?? 0)));
    $maxGrade = max(1, min(100, (float) ($_POST['max_grade'] ?? 10)));
    $allowReview = !empty($_POST['allow_review_answers']) ? 1 : 0;
    $shuffleQuestions = !empty($_POST['shuffle_questions']) ? 1 : 0;
    $shuffleOpts = !empty($_POST['shuffle_options']) ? 1 : 0;
    $dueRaw = trim((string) ($_POST['due_date'] ?? ''));
    $dueDate = $dueRaw !== '' ? date('Y-m-d H:i:s', strtotime($dueRaw)) : null;
    $saveMode = (string) ($_POST['save_mode'] ?? 'questions');

    if ($title === '') {
        flash_set('danger', $lang === 'en' ? 'Please enter a quiz name.' : 'Vui lòng nhập tên bài Quiz.');
    } else {
        if ($quiz) {
            $stmtUpd = $pdo->prepare(
                'UPDATE quizzes
                 SET title = ?, description = ?, time_limit_minutes = ?, max_grade = ?,
                     allow_review_answers = ?, shuffle_questions = ?, shuffle_options = ?, due_date = ?
                 WHERE id = ? AND user_id = ?'
            );
            $stmtUpd->execute([$title, $desc, $timeLimit, $maxGrade, $allowReview, $shuffleQuestions, $shuffleOpts, $dueDate, $quizId, $userId]);
            $savedId = $quizId;
        } else {
            $stmtIns = $pdo->prepare(
                'INSERT INTO quizzes
                 (user_id, course_name, title, description, time_limit_minutes, max_grade, allow_review_answers, shuffle_questions, shuffle_options, due_date)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmtIns->execute([$userId, t('nav_space'), $title, $desc, $timeLimit, $maxGrade, $allowReview, $shuffleQuestions, $shuffleOpts, $dueDate]);
            $savedId = (int) $pdo->lastInsertId();
        }

        flash_set('success', $lang === 'en' ? 'Quiz settings saved.' : 'Đã lưu cài đặt bài Quiz.');
        if ($saveMode === 'display') {
            redirect('quiz_view.php?id=' . $savedId);
        }
        redirect('quiz_questions.php?id=' . $savedId);
    }
}

$pageTitle = $quiz
    ? (($lang === 'en' ? 'Settings: ' : 'Cài đặt: ') . $quiz['title'])
    : ($lang === 'en' ? 'Adding a new Quiz' : 'Thêm bài kiểm tra (Quiz) mới');
$pageId = 'page-mod-quiz-mod';
$activeNav = 'space';
$breadcrumbs = [
    ['label' => t('nav_dashboard'), 'url' => base_url('dashboard.php')],
    ['label' => t('space_title'), 'url' => base_url('space.php')],
    ['label' => $quiz ? $quiz['title'] : t('space_create_quiz'), 'url' => $quiz ? base_url('quiz_view.php?id=' . $quizId) : null],
];
require dirname(__DIR__) . '/app/views/layouts/header.php';
?>

<div class="boost-page-header">
    <h1><i class="fa-solid fa-sliders text-primary me-2"></i><?= e($pageTitle) ?></h1>
</div>

<?php if ($quiz): ?>
    <!-- Moodle Boost Secondary Quiz Navigation -->
    <ul class="nav nav-tabs mb-4">
        <li class="nav-item">
            <a class="nav-link" href="<?= e(base_url('quiz_view.php?id=' . $quizId)) ?>">
                <i class="fa-solid fa-list-check me-1"></i><?= $lang === 'en' ? 'Quiz' : 'Bài kiểm tra' ?>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link active fw-semibold" href="<?= e(base_url('quiz_edit.php?id=' . $quizId)) ?>">
                <i class="fa-solid fa-sliders me-1"></i><?= $lang === 'en' ? 'Settings' : 'Cài đặt' ?>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="<?= e(base_url('quiz_questions.php?id=' . $quizId)) ?>">
                <i class="fa-regular fa-circle-question me-1"></i><?= $lang === 'en' ? 'Questions' : 'Câu hỏi' ?>
            </a>
        </li>
    </ul>
<?php endif; ?>

<form method="post" action="<?= e(base_url('quiz_edit.php' . ($quiz ? '?id=' . $quizId : ''))) ?>">
    <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="quiz_id" value="<?= (int) ($quiz['id'] ?? 0) ?>">

    <div class="accordion shadow-sm mb-4" id="moodleQuizSettingsAccordion">
        <!-- Section 1: General -->
        <div class="accordion-item">
            <h2 class="accordion-header">
                <button class="accordion-button fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#secGeneral">
                    <?= $lang === 'en' ? 'General' : 'Chung' ?>
                </button>
            </h2>
            <div id="secGeneral" class="accordion-collapse collapse show">
                <div class="accordion-body">
                    <div class="row mb-3">
                        <label class="col-sm-3 col-form-label small fw-semibold"><?= $lang === 'en' ? 'Name *' : 'Tên bài kiểm tra *' ?></label>
                        <div class="col-sm-9">
                            <input type="text" name="title" class="form-control" value="<?= e($quiz['title'] ?? '') ?>" required>
                        </div>
                    </div>
                    <div class="row">
                        <label class="col-sm-3 col-form-label small fw-semibold"><?= $lang === 'en' ? 'Description' : 'Mô tả' ?></label>
                        <div class="col-sm-9">
                            <textarea name="description" rows="3" class="form-control"><?= e($quiz['description'] ?? '') ?></textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Section 2: Timing -->
        <div class="accordion-item">
            <h2 class="accordion-header">
                <button class="accordion-button fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#secTiming">
                    <?= $lang === 'en' ? 'Timing' : 'Thời gian' ?>
                </button>
            </h2>
            <div id="secTiming" class="accordion-collapse collapse show">
                <div class="accordion-body">
                    <div class="row mb-3">
                        <label class="col-sm-3 col-form-label small fw-semibold"><?= $lang === 'en' ? 'Time limit (minutes)' : 'Thời gian làm bài (phút)' ?></label>
                        <div class="col-sm-4">
                            <input type="number" name="time_limit_minutes" min="0" max="300" class="form-control" value="<?= (int) ($quiz['time_limit_minutes'] ?? 0) ?>">
                            <div class="form-text"><?= $lang === 'en' ? '0 = Unlimited' : '0 = Không giới hạn thời gian' ?></div>
                        </div>
                    </div>
                    <div class="row">
                        <label class="col-sm-3 col-form-label small fw-semibold"><?= $lang === 'en' ? 'Target due date (Timeline)' : 'Hạn ôn tập (hiện trên Timeline)' ?></label>
                        <div class="col-sm-5">
                            <input type="datetime-local" name="due_date" class="form-control"
                                   value="<?= !empty($quiz['due_date']) ? e(date('Y-m-d\TH:i', strtotime($quiz['due_date']))) : '' ?>">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Section 3: Grade -->
        <div class="accordion-item">
            <h2 class="accordion-header">
                <button class="accordion-button fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#secGrade">
                    <?= $lang === 'en' ? 'Grade' : 'Điểm số' ?>
                </button>
            </h2>
            <div id="secGrade" class="accordion-collapse collapse show">
                <div class="accordion-body">
                    <div class="row">
                        <label class="col-sm-3 col-form-label small fw-semibold"><?= $lang === 'en' ? 'Maximum grade' : 'Thang điểm tối đa' ?></label>
                        <div class="col-sm-4">
                            <input type="number" name="max_grade" min="1" max="100" step="0.5" class="form-control" value="<?= (float) ($quiz['max_grade'] ?? 10) ?>">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Section 4: Layout & Question behaviour -->
        <div class="accordion-item">
            <h2 class="accordion-header">
                <button class="accordion-button fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#secBehaviour">
                    <?= $lang === 'en' ? 'Layout & Question behaviour' : 'Bố cục & Hành vi câu hỏi' ?>
                </button>
            </h2>
            <div id="secBehaviour" class="accordion-collapse collapse show">
                <div class="accordion-body">
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" name="shuffle_questions" id="shuffleQ" value="1"
                               <?= !empty($quiz['shuffle_questions']) ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="shuffleQ">
                            <?= $lang === 'en' ? 'Shuffle question order on each attempt' : 'Xáo trộn thứ tự câu hỏi ở mỗi lần làm bài' ?>
                        </label>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="shuffle_options" id="shuffleOpts" value="1"
                               <?= ($quiz === null || (int) $quiz['shuffle_options'] === 1) ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="shuffleOpts">
                            <?= $lang === 'en' ? 'Shuffle within questions (answer choices)' : 'Đảo thứ tự phương án trả lời bên trong mỗi câu hỏi' ?>
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <!-- Section 5: Review options -->
        <div class="accordion-item">
            <h2 class="accordion-header">
                <button class="accordion-button fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#secReview">
                    <?= $lang === 'en' ? 'Review options' : 'Tùy chọn xem lại' ?>
                </button>
            </h2>
            <div id="secReview" class="accordion-collapse collapse show">
                <div class="accordion-body">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="allow_review_answers" id="allowReview" value="1"
                               <?= ($quiz === null || (int) $quiz['allow_review_answers'] === 1) ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="allowReview">
                            <?= $lang === 'en' ? 'Show right answers immediately after submission (required for Retry Incorrect Questions)' : 'Hiển thị đáp án đúng và giải thích sau khi nộp bài (cần bật để dùng Làm lại câu sai)' ?>
                        </label>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <button type="submit" name="save_mode" value="questions" class="btn btn-primary">
            <i class="fa-solid fa-list-ol me-1"></i><?= $lang === 'en' ? 'Save and edit questions' : 'Lưu và chỉnh sửa câu hỏi' ?>
        </button>
        <button type="submit" name="save_mode" value="display" class="btn btn-outline-primary">
            <i class="fa-solid fa-check me-1"></i><?= $lang === 'en' ? 'Save and display' : 'Lưu và xem bài kiểm tra' ?>
        </button>
        <a href="<?= e(base_url($quiz ? 'quiz_view.php?id=' . $quizId : 'space.php')) ?>" class="btn btn-outline-secondary">
            <?= e(t('cancel')) ?>
        </a>
    </div>
</form>

<?php require dirname(__DIR__) . '/app/views/layouts/footer.php'; ?>
