<?php
declare(strict_types=1);

/**
 * Personal Study Space (faithful port of local_studymode/space.php & templates/space.mustache).
 */

require_once dirname(__DIR__) . '/app/core/bootstrap.php';

$user = require_login();
$userId = (int) $user['id'];
$studyModeActive = is_study_mode_active($user);

// Handle deleting a personal quiz (POST + CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_quiz' && $studyModeActive) {
    require_csrf();
    $delId = (int) ($_POST['quiz_id'] ?? 0);
    if ($delId > 0) {
        $stmtDel = db()->prepare('DELETE FROM quizzes WHERE id = ? AND user_id = ?');
        $stmtDel->execute([$delId, $userId]);
        flash_set('success', current_lang() === 'en' ? 'Deleted personal quiz.' : 'Đã xóa bài Quiz cá nhân.');
    }
    redirect('space.php');
}

$questionCount = 0;
$categories = [];
$personalQuizzes = [];

if ($studyModeActive) {
    $pdo = db();
    // Ensure user has at least 1 default personal category
    $stmtCats = $pdo->prepare(
        'SELECT c.*, (SELECT COUNT(*) FROM questions q WHERE q.category_id = c.id AND q.user_id = ?) AS qcount
         FROM question_categories c
         WHERE c.user_id = ?
         ORDER BY c.id ASC'
    );
    $stmtCats->execute([$userId, $userId]);
    $categories = $stmtCats->fetchAll();

    if (empty($categories)) {
        $stmtNewCat = $pdo->prepare('INSERT INTO question_categories (user_id, name, description) VALUES (?, ?, ?)');
        $stmtNewCat->execute([$userId, t('space_qbank_heading'), '']);
        $stmtCats->execute([$userId, $userId]);
        $categories = $stmtCats->fetchAll();
    }

    $stmtQCount = $pdo->prepare('SELECT COUNT(*) FROM questions WHERE user_id = ?');
    $stmtQCount->execute([$userId]);
    $questionCount = (int) $stmtQCount->fetchColumn();

    $stmtQuizzes = $pdo->prepare(
        'SELECT q.*,
                (SELECT COUNT(*) FROM quiz_questions qq WHERE qq.quiz_id = q.id) AS question_count
         FROM quizzes q
         WHERE q.user_id = ?
         ORDER BY q.created_at DESC'
    );
    $stmtQuizzes->execute([$userId]);
    $personalQuizzes = $stmtQuizzes->fetchAll();
}

$pageTitle = t('space_title');
$pageId = 'page-local-studymode-space';
$activeNav = 'space';
$breadcrumbs = [
    ['label' => t('nav_dashboard'), 'url' => base_url('dashboard.php')],
    ['label' => t('space_title'), 'url' => null],
];
require dirname(__DIR__) . '/app/views/layouts/header.php';
?>

<div class="boost-page-header">
    <h1><i class="fa-solid fa-book-open-reader text-primary me-2"></i><?= e(t('space_title')) ?></h1>
</div>

<div class="local-studymode-space">
    <?php if (!$studyModeActive): ?>
        <div class="card border-warning shadow-sm mb-3" style="border-radius:0.75rem;">
            <div class="card-body">
                <h2 class="h5 card-title fw-bold"><?= e(t('space_requires_studymode')) ?></h2>
                <p class="card-text text-muted"><?= e(t('space_requires_desc')) ?></p>
                <form method="post" action="<?= e(base_url('studymode_toggle.php')) ?>" class="d-inline">
                    <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="returnurl" value="space.php">
                    <input type="hidden" name="enable" value="1">
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-toggle-on me-1"></i><?= e(t('space_enable_btn')) ?>
                    </button>
                </form>
            </div>
        </div>
    <?php else: ?>
        <p class="text-muted mb-4"><?= e(t('space_intro')) ?></p>

        <div class="row g-4">
            <!-- Left Card: Personal Question Bank -->
            <div class="col-12 col-lg-5">
                <div class="card h-100 border shadow-sm" style="border-radius:0.75rem;">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <h2 class="h5 card-title fw-bold mb-0"><?= e(t('space_qbank_heading')) ?></h2>
                            <span class="badge bg-primary text-white rounded-pill">
                                <?= e(t('questions_count', $questionCount)) ?>
                            </span>
                        </div>
                        <p class="card-text text-muted small mb-3"><?= e(t('space_qbank_desc')) ?></p>

                        <?php if (!empty($categories)): ?>
                            <div class="list-group list-group-flush mb-3">
                                <?php foreach ($categories as $cat): ?>
                                    <a href="<?= e(base_url('qbank.php?cat=' . (int) $cat['id'])) ?>"
                                       class="list-group-item list-group-item-action px-0 d-flex justify-content-between align-items-center">
                                        <span><i class="fa-regular fa-folder-open text-primary me-2"></i><?= e($cat['name']) ?></span>
                                        <span class="badge bg-light text-dark border"><?= (int) $cat['qcount'] ?></span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <div class="mt-auto d-flex flex-wrap gap-2">
                            <a href="<?= e(base_url('qbank.php')) ?>" class="btn btn-primary">
                                <i class="fa-solid fa-database me-1"></i><?= e(t('space_open_qbank')) ?>
                            </a>
                            <a href="<?= e(base_url('qbank.php?action=import')) ?>" class="btn btn-outline-secondary">
                                <i class="fa-solid fa-file-import me-1"></i><?= e(t('qbank_import')) ?>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Card: My Self-Study Quizzes -->
            <div class="col-12 col-lg-7">
                <div class="card h-100 border shadow-sm" style="border-radius:0.75rem;">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                            <h2 class="h5 card-title fw-bold mb-0">
                                <?= e(t('space_quizzes_heading')) ?>
                                <span class="badge bg-secondary text-white rounded-pill ms-1"><?= count($personalQuizzes) ?></span>
                            </h2>
                            <a href="<?= e(base_url('quiz_edit.php')) ?>" class="btn btn-success btn-sm">
                                <i class="fa-solid fa-plus me-1"></i><?= e(t('space_create_quiz')) ?>
                            </a>
                        </div>
                        <p class="card-text text-muted small mb-3"><?= e(t('space_quizzes_desc')) ?></p>

                        <?php if (!empty($personalQuizzes)): ?>
                            <div class="list-group mb-3">
                                <?php foreach ($personalQuizzes as $pq): ?>
                                    <div class="list-group-item d-flex justify-content-between align-items-center flex-wrap gap-2">
                                        <div>
                                            <a href="<?= e(base_url('quiz_view.php?id=' . (int) $pq['id'])) ?>" class="fw-semibold text-decoration-none">
                                                <?= e($pq['title']) ?>
                                            </a>
                                            <div class="small text-muted">
                                                <?= e(t('questions_count', (int) $pq['question_count'])) ?>
                                                • <?= (int) $pq['time_limit_minutes'] > 0 ? e(t('time_limit_min', (int) $pq['time_limit_minutes'])) : e(t('time_unlimited')) ?>
                                                <?php if ((int) $pq['allow_review_answers'] === 0): ?>
                                                    • <span class="text-warning-emphasis"><?= e(t('badge_answers_hidden')) ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="d-flex flex-wrap gap-1">
                                            <a href="<?= e(base_url('quiz_view.php?id=' . (int) $pq['id'])) ?>" class="btn btn-sm btn-primary">
                                                <?= e(t('space_attempt')) ?>
                                            </a>
                                            <a href="<?= e(base_url('quiz_questions.php?id=' . (int) $pq['id'])) ?>" class="btn btn-sm btn-outline-primary">
                                                <?= current_lang() === 'en' ? 'Questions' : 'Câu hỏi' ?>
                                            </a>
                                            <a href="<?= e(base_url('quiz_edit.php?id=' . (int) $pq['id'])) ?>" class="btn btn-sm btn-outline-secondary">
                                                <?= current_lang() === 'en' ? 'Settings' : 'Cài đặt' ?>
                                            </a>
                                            <form method="post" action="<?= e(base_url('space.php')) ?>" class="d-inline"
                                                  onsubmit="return confirm('<?= e(current_lang() === 'en' ? 'Delete this quiz?' : 'Xác nhận xóa bài Quiz này?') ?>');">
                                                <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="delete_quiz">
                                                <input type="hidden" name="quiz_id" value="<?= (int) $pq['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger"><?= e(t('space_delete')) ?></button>
                                            </form>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-info mb-3" role="status">
                                <?= e(t('space_no_quizzes')) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require dirname(__DIR__) . '/app/views/layouts/footer.php'; ?>
