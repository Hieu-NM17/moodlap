<?php
declare(strict_types=1);

/**
 * Moodle mod_quiz/view.php equivalent:
 * - Quiz information & Start / Continue / Re-attempt button
 * - Smooth Line Chart of Score Progression across finished attempts (theme_ilap mod_quiz_renderer)
 * - Attempts history table
 * - Retry Incorrect Questions card for latest finished attempt (when Study Mode ON)
 */

require_once dirname(__DIR__) . '/app/core/bootstrap.php';
require_once dirname(__DIR__) . '/app/core/quiz_engine.php';
require_once dirname(__DIR__) . '/app/core/retry_engine.php';

$user = require_login();
$userId = (int) $user['id'];
$quizId = (int) ($_GET['id'] ?? $_POST['quiz_id'] ?? 0);

$quiz = get_quiz_for_user($quizId, $userId);
if (!$quiz) {
    flash_set('danger', 'Quiz not found.');
    redirect('courses.php');
}

// Handle starting a new attempt (POST + CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'start_attempt') {
    require_csrf();
    try {
        $attId = start_quiz_attempt($quiz, $userId);
        redirect('quiz_attempt.php?attempt=' . $attId);
    } catch (Throwable $e) {
        flash_set('danger', $e->getMessage());
        redirect('quiz_view.php?id=' . $quizId);
    }
}

$attempts = get_user_attempts_for_quiz($quizId, $userId);
$inProgressAttempt = null;
$finishedAttempts = [];
foreach ($attempts as $att) {
    if ($att['status'] === 'inprogress') {
        $inProgressAttempt = $att;
    } elseif ($att['status'] === 'finished') {
        $finishedAttempts[] = $att;
    }
}

// Line chart data (chronological Attempt 1, 2, 3...)
$chartLabels = [];
$chartGrades = [];
foreach ($finishedAttempts as $fa) {
    $chartLabels[] = t('attempt_label', (int) $fa['attempt_number']);
    $chartGrades[] = round((float) $fa['scaled_grade'], 2);
}

// Retry card info for latest finished attempt (only when Study Mode is active)
$studyModeActive = is_study_mode_active($user);
$latestFinished = !empty($finishedAttempts) ? end($finishedAttempts) : null;
$retryWrongCount = 0;
$resumeRetry = null;
if ($studyModeActive && $latestFinished) {
    $retryWrongCount = count_wrong_questions_in_attempt((int) $latestFinished['id'], $userId, true);
    $resumeRetry = get_latest_inprogress_retry($quizId, $userId);
}

$pageTitle = $quiz['title'];
$pageId = 'page-mod-quiz-view';
$activeNav = $quiz['user_id'] ? 'space' : 'courses';
$breadcrumbs = [
    ['label' => t('nav_dashboard'), 'url' => base_url('dashboard.php')],
    ['label' => $quiz['user_id'] ? t('space_title') : t('nav_courses'), 'url' => base_url($quiz['user_id'] ? 'space.php' : 'courses.php')],
    ['label' => $quiz['title'], 'url' => null],
];
require dirname(__DIR__) . '/app/views/layouts/header.php';
?>

<div class="boost-page-header">
    <div class="small text-muted mb-1"><?= e($quiz['course_name']) ?></div>
    <h1><i class="fa-solid fa-list-check text-primary me-2"></i><?= e($quiz['title']) ?></h1>
</div>

<?php if ($studyModeActive && $quiz['user_id'] && (int) $quiz['user_id'] === $userId): ?>
    <!-- Moodle Boost Secondary Quiz Navigation -->
    <ul class="nav nav-tabs mb-4">
        <li class="nav-item">
            <a class="nav-link active fw-semibold" href="<?= e(base_url('quiz_view.php?id=' . $quizId)) ?>">
                <i class="fa-solid fa-list-check me-1"></i><?= current_lang() === 'en' ? 'Quiz' : 'Bài kiểm tra' ?>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="<?= e(base_url('quiz_edit.php?id=' . $quizId)) ?>">
                <i class="fa-solid fa-sliders me-1"></i><?= current_lang() === 'en' ? 'Settings' : 'Cài đặt' ?>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="<?= e(base_url('quiz_questions.php?id=' . $quizId)) ?>">
                <i class="fa-regular fa-circle-question me-1"></i><?= current_lang() === 'en' ? 'Questions' : 'Câu hỏi' ?>
                <span class="badge bg-secondary-subtle text-secondary ms-1"><?= (int) $quiz['question_count'] ?></span>
            </a>
        </li>
    </ul>
<?php endif; ?>

<div class="boost-main-card">
    <?php if (!empty($quiz['description'])): ?>
        <p class="text-muted mb-3"><?= nl2br(e($quiz['description'])) ?></p>
    <?php endif; ?>

    <div class="d-flex flex-wrap gap-3 small text-muted bg-light border rounded p-3 mb-4">
        <div><strong><i class="fa-regular fa-circle-question me-1"></i><?= e(t('questions_count', (int) $quiz['question_count'])) ?></strong></div>
        <div>• <i class="fa-regular fa-clock me-1"></i><?= (int) $quiz['time_limit_minutes'] > 0 ? e(t('time_limit_min', (int) $quiz['time_limit_minutes'])) : e(t('time_unlimited')) ?></div>
        <div>• <i class="fa-solid fa-star me-1"></i><?= e(t('col_grade', number_format((float) $quiz['max_grade'], 0))) ?></div>
        <?php if ((int) $quiz['allow_review_answers'] === 0): ?>
            <div class="text-warning-emphasis">• <i class="fa-solid fa-eye-slash me-1"></i><?= e(t('review_answers_hidden_notice')) ?></div>
        <?php endif; ?>
    </div>

    <!-- Primary Attempt Action Button -->
    <div class="mb-4 d-flex flex-wrap gap-2">
        <?php if ($inProgressAttempt): ?>
            <a href="<?= e(base_url('quiz_attempt.php?attempt=' . (int) $inProgressAttempt['id'])) ?>" class="btn btn-primary">
                <i class="fa-solid fa-play me-1"></i><?= e(t('quiz_continue_btn')) ?>
            </a>
        <?php else: ?>
            <form method="post" action="<?= e(base_url('quiz_view.php?id=' . $quizId)) ?>" class="d-inline">
                <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="start_attempt">
                <input type="hidden" name="quiz_id" value="<?= $quizId ?>">
                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-play me-1"></i><?= empty($attempts) ? e(t('quiz_start_btn')) : e(t('quiz_reattempt_btn')) ?>
                </button>
            </form>
        <?php endif; ?>
        <?php if ($studyModeActive && $quiz['user_id'] && (int) $quiz['user_id'] === $userId): ?>
            <a href="<?= e(base_url('quiz_edit.php?id=' . $quizId)) ?>" class="btn btn-outline-secondary">
                <i class="fa-solid fa-pen me-1"></i><?= e(t('space_edit')) ?>
            </a>
        <?php endif; ?>
    </div>

    <!-- Line Chart: Score Progression across attempts (theme_ilap/classes/output/mod_quiz_renderer.php) -->
    <?php if (count($finishedAttempts) >= 1): ?>
        <div class="card border shadow-sm p-3 quiz-progression-chart-card mb-4">
            <h2 class="h6 fw-bold text-center mb-3"><?= e(t('line_chart_title')) ?></h2>
            <div class="chart-image">
                <canvas id="ilapProgressionLineChart"></canvas>
            </div>
            <div class="text-center mt-2">
                <a class="chart-data-toggle" data-bs-toggle="collapse" href="#lineChartDataTable" role="button" aria-expanded="false">
                    <i class="fa-solid fa-table me-1"></i><?= e(t('show_chart_data')) ?>
                </a>
                <div class="collapse mt-2" id="lineChartDataTable">
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered small mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th><?= e(t('col_attempt')) ?></th>
                                    <th><?= e(t('line_series_label')) ?> (/ <?= number_format((float) $quiz['max_grade'], 2) ?>)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($chartLabels as $i => $lbl): ?>
                                    <tr>
                                        <td><?= e($lbl) ?></td>
                                        <td class="fw-semibold"><?= number_format((float) $chartGrades[$i], 2) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Attempts History Table -->
    <?php if (!empty($attempts)): ?>
        <h2 class="h5 fw-bold mb-3"><?= e(t('quiz_attempts_summary')) ?></h2>
        <div class="table-responsive mb-3">
            <table class="table table-hover align-middle border">
                <thead class="table-light">
                    <tr>
                        <th><?= e(t('col_attempt')) ?></th>
                        <th><?= e(t('col_state')) ?></th>
                        <th><?= e(t('col_marks')) ?></th>
                        <th><?= e(t('col_grade', number_format((float) $quiz['max_grade'], 2))) ?></th>
                        <th><?= e(t('col_review')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($attempts as $att): ?>
                        <tr>
                            <td class="fw-semibold"><?= (int) $att['attempt_number'] ?></td>
                            <td>
                                <?php if ($att['status'] === 'finished'): ?>
                                    <span class="badge bg-success-subtle text-success"><?= e(t('state_finished')) ?></span>
                                    <div class="small text-muted"><?= e(t('submitted_at')) ?>: <?= e(date('d/m/Y H:i', strtotime((string) $att['finished_at']))) ?></div>
                                <?php else: ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis"><?= e(t('state_inprogress')) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= $att['status'] === 'finished' ? number_format((float) $att['sum_marks'], 2) . ' / ' . number_format((float) $att['max_marks'], 2) : '—' ?>
                            </td>
                            <td class="fw-bold text-primary">
                                <?= $att['status'] === 'finished' ? number_format((float) $att['scaled_grade'], 2) : '—' ?>
                            </td>
                            <td>
                                <?php if ($att['status'] === 'finished'): ?>
                                    <a href="<?= e(base_url('quiz_review.php?attempt=' . (int) $att['id'])) ?>" class="btn btn-sm btn-outline-primary">
                                        <?= e(t('review_link')) ?>
                                    </a>
                                <?php else: ?>
                                    <a href="<?= e(base_url('quiz_attempt.php?attempt=' . (int) $att['id'])) ?>" class="btn btn-sm btn-warning">
                                        <?= e(t('continue_link')) ?>
                                    </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <!-- Retry Incorrect Questions Card on View page (only when Study Mode ON & has finished attempt) -->
    <?php if ($studyModeActive && $latestFinished): ?>
        <div class="local-quizretry-card card my-3 shadow-sm" data-region="local-quizretry-card">
            <div class="card-body">
                <h3 class="h5 card-title fw-bold">
                    <i class="fa-solid fa-rotate-right text-primary me-1"></i><?= e(t('retry_card_title')) ?>
                </h3>
                <?php if ((int) $quiz['allow_review_answers'] !== 1): ?>
                    <p class="card-text text-muted small mb-2"><?= e(t('retry_msg_unavailable')) ?></p>
                <?php elseif ($retryWrongCount === 0): ?>
                    <p class="card-text text-success small mb-2"><?= e(t('retry_msg_all_correct')) ?></p>
                <?php else: ?>
                    <p class="card-text text-muted small mb-3"><?= e(t('retry_msg_wrong', $retryWrongCount)) ?></p>
                <?php endif; ?>

                <div class="d-flex flex-wrap align-items-center gap-2">
                    <?php if ((int) $quiz['allow_review_answers'] === 1 && $retryWrongCount > 0): ?>
                        <form method="post" action="<?= e(base_url('retry_start.php')) ?>" class="d-inline">
                            <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="attempt" value="<?= (int) $latestFinished['id'] ?>">
                            <button type="submit" class="btn btn-primary btn-sm">
                                <i class="fa-solid fa-bolt me-1"></i><?= e(t('retry_start_btn', $retryWrongCount)) ?>
                            </button>
                        </form>
                    <?php endif; ?>
                    <?php if ($resumeRetry): ?>
                        <a class="btn btn-secondary btn-sm" href="<?= e(base_url('retry_attempt.php?id=' . (int) $resumeRetry['id'])) ?>">
                            <?= e(t('retry_resume_btn')) ?>
                        </a>
                    <?php endif; ?>
                    <a class="btn btn-link btn-sm" href="<?= e(base_url('retry_history.php?quiz=' . $quizId)) ?>">
                        <i class="fa-solid fa-clock-rotate-left me-1"></i><?= e(t('retry_history_link')) ?>
                    </a>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php if (count($finishedAttempts) >= 1): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(function() {
    var ctx = document.getElementById('ilapProgressionLineChart');
    if (!ctx) return;
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?= json_encode($chartLabels, JSON_UNESCAPED_UNICODE) ?>,
            datasets: [{
                label: <?= json_encode(t('line_series_label'), JSON_UNESCAPED_UNICODE) ?>,
                data: <?= json_encode($chartGrades) ?>,
                borderColor: '#2563EB',
                backgroundColor: 'rgba(37, 99, 235, 0.12)',
                borderWidth: 3,
                pointBackgroundColor: '#2563EB',
                pointRadius: 5,
                pointHoverRadius: 7,
                fill: true,
                tension: 0.35
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    min: 0,
                    max: <?= (int) ceil((float) $quiz['max_grade']) ?>,
                    title: { display: true, text: <?= json_encode(t('line_yaxis_label'), JSON_UNESCAPED_UNICODE) ?> }
                },
                x: {
                    title: { display: true, text: <?= json_encode(t('line_xaxis_label'), JSON_UNESCAPED_UNICODE) ?> }
                }
            },
            plugins: {
                legend: { display: true, position: 'bottom' }
            }
        }
    });
})();
</script>
<?php endif; ?>

<?php require dirname(__DIR__) . '/app/views/layouts/footer.php'; ?>
