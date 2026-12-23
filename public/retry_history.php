<?php
declare(strict_types=1);

/**
 * Practice History for Retry Incorrect Questions (local_quizretry/index.php).
 */

require_once dirname(__DIR__) . '/app/core/bootstrap.php';
require_once dirname(__DIR__) . '/app/core/retry_engine.php';

$user = require_login();
$userId = (int) $user['id'];

if (!is_study_mode_active($user)) {
    flash_set('warning', t('space_requires_desc'));
    redirect('dashboard.php');
}

$quizId = (int) ($_GET['quiz'] ?? 0);
$quiz = get_quiz_for_user($quizId, $userId);
if (!$quiz) {
    flash_set('danger', 'Quiz not found.');
    redirect('courses.php');
}

$history = get_retry_history_for_quiz($quizId, $userId);

$pageTitle = t('retry_history_title') . ' - ' . $quiz['title'];
$pageId = 'page-local-quizretry-index';
$activeNav = $quiz['user_id'] ? 'space' : 'courses';
$breadcrumbs = [
    ['label' => t('nav_dashboard'), 'url' => base_url('dashboard.php')],
    ['label' => $quiz['title'], 'url' => base_url('quiz_view.php?id=' . $quizId)],
    ['label' => t('retry_history_title'), 'url' => null],
];
require dirname(__DIR__) . '/app/views/layouts/header.php';
?>

<div class="boost-page-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
        <div class="small text-muted"><?= e($quiz['course_name']) ?> • <?= e($quiz['title']) ?></div>
        <h1><i class="fa-solid fa-clock-rotate-left text-primary me-2"></i><?= e(t('retry_history_title')) ?></h1>
    </div>
    <a href="<?= e(base_url('quiz_view.php?id=' . $quizId)) ?>" class="btn btn-sm btn-outline-secondary">
        <?= e(t('retry_back_quiz')) ?>
    </a>
</div>

<div class="boost-main-card">
    <?php if (empty($history)): ?>
        <div class="alert alert-info mb-0"><?= e(t('retry_no_history')) ?></div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle border mb-0">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th><?= current_lang() === 'en' ? 'Source' : 'Nguồn' ?></th>
                        <th><?= e(t('col_state')) ?></th>
                        <th><?= current_lang() === 'en' ? 'Score' : 'Kết quả' ?></th>
                        <th><?= current_lang() === 'en' ? 'Created' : 'Thời gian' ?></th>
                        <th><?= e(t('col_review')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($history as $idx => $h): ?>
                        <tr>
                            <td class="fw-semibold">#<?= (int) $h['id'] ?></td>
                            <td>
                                <?= e(t('attempt_label', (int) $h['attempt_number'])) ?>
                                <?php if ((int) $h['parent_id'] > 0): ?>
                                    <span class="badge bg-info-subtle text-info-emphasis ms-1">↳ #<?= (int) $h['parent_id'] ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($h['status'] === 'finished'): ?>
                                    <span class="badge bg-success-subtle text-success"><?= e(t('state_finished')) ?></span>
                                <?php else: ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis"><?= e(t('state_inprogress')) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="fw-semibold">
                                <?= $h['status'] === 'finished'
                                    ? ((int) $h['correct_count'] . ' / ' . (int) $h['total_questions'])
                                    : ('— / ' . (int) $h['total_questions']) ?>
                            </td>
                            <td class="small text-muted"><?= e(date('d/m/Y H:i', strtotime((string) $h['created_at']))) ?></td>
                            <td>
                                <a href="<?= e(base_url('retry_attempt.php?id=' . (int) $h['id'])) ?>"
                                   class="btn btn-sm <?= $h['status'] === 'finished' ? 'btn-outline-primary' : 'btn-warning' ?>">
                                    <?= $h['status'] === 'finished' ? e(t('review_link')) : e(t('continue_link')) ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require dirname(__DIR__) . '/app/views/layouts/footer.php'; ?>
