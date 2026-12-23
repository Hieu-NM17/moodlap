<?php
declare(strict_types=1);

/**
 * Browse all available Quizzes (shared sample courses + personal self-study quizzes).
 */

require_once dirname(__DIR__) . '/app/core/bootstrap.php';

$user = require_login();
$userId = (int) $user['id'];

$stmt = db()->prepare(
    'SELECT q.*,
            (SELECT COUNT(*) FROM quiz_questions qq WHERE qq.quiz_id = q.id) AS question_count,
            (SELECT COUNT(*) FROM quiz_attempts qa WHERE qa.quiz_id = q.id AND qa.user_id = ? AND qa.status = "finished") AS finished_attempts,
            (SELECT MAX(qa.scaled_grade) FROM quiz_attempts qa WHERE qa.quiz_id = q.id AND qa.user_id = ? AND qa.status = "finished") AS best_grade
     FROM quizzes q
     WHERE q.user_id = ?
     ORDER BY q.created_at DESC'
);
$stmt->execute([$userId, $userId, $userId]);
$quizzes = $stmt->fetchAll();

$pageTitle = t('nav_courses');
$pageId = 'page-courses-index';
$activeNav = 'courses';
$breadcrumbs = [
    ['label' => t('nav_dashboard'), 'url' => base_url('dashboard.php')],
    ['label' => t('nav_courses'), 'url' => null],
];
require dirname(__DIR__) . '/app/views/layouts/header.php';
?>

<div class="boost-page-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
        <h1><?= e(t('nav_courses')) ?></h1>
    </div>
    <?php if (is_study_mode_active($user)): ?>
        <a href="<?= e(base_url('quiz_edit.php')) ?>" class="btn btn-sm btn-success">
            <i class="fa-solid fa-plus me-1"></i><?= e(t('space_create_quiz')) ?>
        </a>
    <?php endif; ?>
</div>

<?php if (empty($quizzes)): ?>
    <div class="alert alert-info">
        <?= current_lang() === 'en'
            ? 'You have no quizzes yet. Enable Study Mode and open My Study Space to create your first quiz.'
            : 'Bạn chưa có bài kiểm tra nào. Hãy bật Chế độ ôn tập và vào Không gian tự học để tạo bài Quiz đầu tiên.' ?>
    </div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach ($quizzes as $q): ?>
            <div class="col-12 col-md-6">
                <div class="card h-100 border shadow-sm" style="border-radius:0.75rem;">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <span class="badge <?= $q['user_id'] ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-primary-subtle text-primary border border-primary-subtle' ?>">
                                <?= e($q['user_id'] ? t('badge_personal') : $q['course_name']) ?>
                            </span>
                            <?php if ((int) $q['allow_review_answers'] === 0): ?>
                                <span class="badge bg-secondary-subtle text-secondary"><?= e(t('badge_answers_hidden')) ?></span>
                            <?php endif; ?>
                        </div>
                        <h2 class="h6 fw-bold mb-1"><?= e($q['title']) ?></h2>
                        <p class="small text-muted mb-3 flex-grow-1"><?= e((string) ($q['description'] ?? '')) ?></p>
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2 border-top">
                            <div class="small text-muted">
                                <i class="fa-regular fa-circle-question me-1"></i><?= e(t('questions_count', (int) $q['question_count'])) ?>
                                • <i class="fa-regular fa-clock me-1"></i><?= (int) $q['time_limit_minutes'] > 0 ? e(t('time_limit_min', (int) $q['time_limit_minutes'])) : e(t('time_unlimited')) ?>
                                <?php if ((int) $q['finished_attempts'] > 0): ?>
                                    • <strong class="text-primary"><?= number_format((float) $q['best_grade'], 2) ?>/<?= number_format((float) $q['max_grade'], 0) ?></strong>
                                <?php endif; ?>
                            </div>
                            <a href="<?= e(base_url('quiz_view.php?id=' . (int) $q['id'])) ?>" class="btn btn-sm btn-primary">
                                <?= e(t('timeline_open')) ?>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require dirname(__DIR__) . '/app/views/layouts/footer.php'; ?>
