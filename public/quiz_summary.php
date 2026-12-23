<?php
declare(strict_types=1);

/**
 * Moodle mod_quiz/summary.php equivalent:
 * Lists answered/unanswered status before final submission.
 * Study Time Heartbeat Tracker stays active here (mod-quiz-summary).
 */

require_once dirname(__DIR__) . '/app/core/bootstrap.php';
require_once dirname(__DIR__) . '/app/core/quiz_engine.php';

$user = require_login();
$userId = (int) $user['id'];
$attemptId = (int) ($_GET['attempt'] ?? $_POST['attempt'] ?? 0);

$bundle = get_attempt_with_items($attemptId, $userId);
if (!$bundle) {
    flash_set('danger', 'Attempt not found.');
    redirect('courses.php');
}

$attempt = $bundle['attempt'];
$quiz = $bundle['quiz'];
$items = $bundle['items'];

if ($attempt['status'] === 'finished') {
    redirect('quiz_review.php?attempt=' . $attemptId);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'finish_all') {
    require_csrf();
    finish_quiz_attempt($attemptId, $userId);
    redirect('quiz_review.php?attempt=' . $attemptId);
}

$pageTitle = t('summary_title') . ' - ' . $quiz['title'];
$pageId = 'page-mod-quiz-summary';
$activeNav = $quiz['user_id'] ? 'space' : 'courses';
$enableStudyTimeTracker = true;
$trackerQuizId = (int) $quiz['id'];
$breadcrumbs = [
    ['label' => t('nav_dashboard'), 'url' => base_url('dashboard.php')],
    ['label' => $quiz['title'], 'url' => base_url('quiz_view.php?id=' . (int) $quiz['id'])],
    ['label' => t('summary_title'), 'url' => null],
];
require dirname(__DIR__) . '/app/views/layouts/header.php';
?>

<div class="boost-page-header">
    <div class="small text-muted"><?= e($quiz['course_name']) ?></div>
    <h1><?= e($quiz['title']) ?></h1>
    <h2 class="h5 text-muted fw-normal"><?= e(t('summary_title')) ?></h2>
</div>

<div class="boost-main-card">
    <div class="table-responsive mb-4">
        <table class="table table-hover align-middle border">
            <thead class="table-light">
                <tr>
                    <th style="width:140px;"><?= e(t('question_label')) ?></th>
                    <th><?= e(t('col_state')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $it): ?>
                    <?php $hasAns = !empty($it['selected_ids']); ?>
                    <tr>
                        <td>
                            <a href="<?= e(base_url('quiz_attempt.php?attempt=' . $attemptId . '#question-' . (int) $it['slot_order'])) ?>" class="fw-semibold text-decoration-none">
                                <?= e(t('question_label')) ?> <?= (int) $it['slot_order'] ?>
                            </a>
                            <?php if ((int) $it['is_flagged'] === 1): ?>
                                <i class="fa-solid fa-flag text-danger ms-1" title="<?= e(t('flagged')) ?>"></i>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($hasAns): ?>
                                <span class="badge bg-success-subtle text-success"><?= e(t('summary_answered')) ?></span>
                            <?php else: ?>
                                <span class="badge bg-warning-subtle text-warning-emphasis"><?= e(t('summary_not_answered')) ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <a href="<?= e(base_url('quiz_attempt.php?attempt=' . $attemptId)) ?>" class="btn btn-outline-secondary">
            <i class="fa-solid fa-arrow-left me-1"></i><?= e(t('return_to_attempt')) ?>
        </a>
        <form method="post" action="<?= e(base_url('quiz_summary.php?attempt=' . $attemptId)) ?>" class="m-0">
            <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="finish_all">
            <input type="hidden" name="attempt" value="<?= $attemptId ?>">
            <button type="submit" class="btn btn-primary fw-semibold">
                <i class="fa-solid fa-paper-plane me-1"></i><?= e(t('submit_all_finish')) ?>
            </button>
        </form>
    </div>
</div>

<?php require dirname(__DIR__) . '/app/views/layouts/footer.php'; ?>
