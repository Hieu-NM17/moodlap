<?php
declare(strict_types=1);

/**
 * Moodle mod_quiz/review.php equivalent:
 * - Responsive 7/5 row: Attempt Summary table + Doughnut Pie Chart (theme_ilap) with Show chart data
 * - Detailed per-question review respecting allow_review_answers
 * - Retry Incorrect Questions card right above Finish Review (when Study Mode ON)
 */

require_once dirname(__DIR__) . '/app/core/bootstrap.php';
require_once dirname(__DIR__) . '/app/core/quiz_engine.php';
require_once dirname(__DIR__) . '/app/core/retry_engine.php';

$user = require_login();
$userId = (int) $user['id'];
$attemptId = (int) ($_GET['attempt'] ?? 0);

$bundle = get_attempt_with_items($attemptId, $userId);
if (!$bundle) {
    flash_set('danger', 'Attempt not found.');
    redirect('courses.php');
}

$attempt = $bundle['attempt'];
$quiz = $bundle['quiz'];
$items = $bundle['items'];

if ($attempt['status'] !== 'finished') {
    redirect('quiz_attempt.php?attempt=' . $attemptId);
}

$pieStats = compute_attempt_pie_stats($items);
$quizMaxGrade = (float) $quiz['max_grade'];
$scaledGrade = (float) $attempt['scaled_grade'];
$percent = $quizMaxGrade > 0 ? round(($scaledGrade / $quizMaxGrade) * 100, 1) : 0;
$durationSec = max(0, strtotime((string) $attempt['finished_at']) - strtotime((string) $attempt['started_at']));
$allowReviewAnswers = (int) $quiz['allow_review_answers'] === 1;

// Build Pie Chart datasets
$pieLabels = [
    t('status_correct') . ' (' . $pieStats['correct'] . ')',
    t('status_incorrect') . ' (' . $pieStats['incorrect'] . ')',
];
$pieData = [$pieStats['correct'], $pieStats['incorrect']];
$pieColors = ['#10B981', '#EF4444'];
if ($pieStats['partial'] > 0) {
    $pieLabels[] = t('status_partial') . ' (' . $pieStats['partial'] . ')';
    $pieData[] = $pieStats['partial'];
    $pieColors[] = '#F59E0B';
}

// Retry card info (only when Study Mode ON)
$studyModeActive = is_study_mode_active($user);
$retryWrongCount = 0;
$resumeRetry = null;
if ($studyModeActive) {
    $retryWrongCount = count_wrong_questions_in_attempt($attemptId, $userId, true);
    $resumeRetry = get_latest_inprogress_retry((int) $quiz['id'], $userId);
}

$pageTitle = t('review_title') . ' - ' . $quiz['title'];
$pageId = 'page-mod-quiz-review';
$activeNav = $quiz['user_id'] ? 'space' : 'courses';
$breadcrumbs = [
    ['label' => t('nav_dashboard'), 'url' => base_url('dashboard.php')],
    ['label' => $quiz['title'], 'url' => base_url('quiz_view.php?id=' . (int) $quiz['id'])],
    ['label' => t('review_title'), 'url' => null],
];
require dirname(__DIR__) . '/app/views/layouts/header.php';
?>

<div class="boost-page-header">
    <div class="small text-muted"><?= e($quiz['course_name']) ?></div>
    <h1><?= e($quiz['title']) ?> — <?= e(t('attempt_label', (int) $attempt['attempt_number'])) ?></h1>
</div>

<!-- Top Row: 7/5 Attempt Summary + Doughnut Pie Chart (theme_ilap/classes/output/mod_quiz_renderer.php) -->
<div class="row quiz-summary-chart-row mb-4 align-items-stretch g-3">
    <div class="col-lg-7 col-md-12">
        <div class="card border shadow-sm h-100" style="border-radius:0.75rem;">
            <div class="card-body">
                <h2 class="h6 fw-bold mb-3"><i class="fa-solid fa-clipboard-check text-primary me-1"></i><?= e(t('review_title')) ?></h2>
                <table class="table table-sm table-striped mb-0 small">
                    <tbody>
                        <tr>
                            <th class="w-40"><?= e(t('review_started')) ?></th>
                            <td><?= e(date('d/m/Y H:i:s', strtotime((string) $attempt['started_at']))) ?></td>
                        </tr>
                        <tr>
                            <th><?= e(t('col_state')) ?></th>
                            <td><span class="badge bg-success-subtle text-success"><?= e(t('state_finished')) ?></span></td>
                        </tr>
                        <tr>
                            <th><?= e(t('review_completed')) ?></th>
                            <td><?= e(date('d/m/Y H:i:s', strtotime((string) $attempt['finished_at']))) ?></td>
                        </tr>
                        <tr>
                            <th><?= e(t('review_duration')) ?></th>
                            <td><?= e(format_duration_hms($durationSec)) ?></td>
                        </tr>
                        <tr>
                            <th><?= e(t('review_marks')) ?></th>
                            <td><?= number_format((float) $attempt['sum_marks'], 2) ?> / <?= number_format((float) $attempt['max_marks'], 2) ?></td>
                        </tr>
                        <tr>
                            <th><?= e(t('review_grade')) ?></th>
                            <td class="fw-bold text-primary">
                                <?= number_format($scaledGrade, 2) ?> / <?= number_format($quizMaxGrade, 2) ?> (<?= $percent ?>%)
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5 col-md-12">
        <div class="card border shadow-sm p-3 quiz-chart-card h-100 d-flex flex-column justify-content-center">
            <h2 class="h6 fw-bold text-center mb-2"><?= e(t('pie_chart_title')) ?></h2>
            <div class="chart-image">
                <canvas id="ilapReviewPieChart"></canvas>
            </div>
            <div class="text-center mt-2">
                <span class="text-muted fw-bold small"><?= e(t('pie_score_label')) ?></span>
                <span class="fw-bold text-primary fs-5 ms-1">
                    <?= number_format($scaledGrade, 2) ?> / <?= number_format($quizMaxGrade, 2) ?> (<?= $percent ?>%)
                </span>
            </div>
            <div class="text-center mt-1">
                <a class="chart-data-toggle" data-bs-toggle="collapse" href="#pieChartDataTable" role="button" aria-expanded="false">
                    <i class="fa-solid fa-table me-1"></i><?= e(t('show_chart_data')) ?>
                </a>
                <div class="collapse mt-2" id="pieChartDataTable">
                    <table class="table table-sm table-bordered small mb-0">
                        <thead class="table-light">
                            <tr>
                                <th><?= e(t('col_state')) ?></th>
                                <th><?= e(t('pie_series_label')) ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pieLabels as $i => $lbl): ?>
                                <tr>
                                    <td><?= e($lbl) ?></td>
                                    <td class="fw-semibold"><?= (int) $pieData[$i] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if (!$allowReviewAnswers): ?>
    <div class="alert alert-warning small">
        <i class="fa-solid fa-eye-slash me-1"></i><?= e(t('review_answers_hidden_notice')) ?>
    </div>
<?php endif; ?>

<!-- Per-Question Review List -->
<?php foreach ($items as $it): ?>
    <?php
    $slotNum = (int) $it['slot_order'];
    $state = $it['state'];
    $isMultiple = $it['qtype'] === 'multiple';
    $stateLabel = match ($state) {
        'correct' => t('status_correct'),
        'partial' => t('status_partial'),
        'unanswered' => t('status_unanswered'),
        default => t('status_incorrect'),
    };
    $stateBadgeClass = match ($state) {
        'correct' => 'bg-success text-white',
        'partial' => 'bg-warning text-dark',
        default => 'bg-danger text-white',
    };
    $correctTexts = [];
    foreach ($it['options'] as $opt) {
        if ((int) $opt['is_correct'] === 1) {
            $correctTexts[] = $opt['option_text'];
        }
    }
    ?>
    <div class="que" id="review-q-<?= $slotNum ?>">
        <div class="info">
            <h3 class="no"><?= e(t('question_label')) ?> <span class="qno"><?= $slotNum ?></span></h3>
            <div class="mb-1"><span class="badge <?= $stateBadgeClass ?>"><?= e($stateLabel) ?></span></div>
            <div class="grade">
                <?= number_format((float) $it['mark_earned'], 2) ?> / <?= number_format((float) $it['max_mark'], 2) ?>
            </div>
        </div>

        <div class="content">
            <div class="qtext"><?= nl2br(e($it['question_text'])) ?></div>
            <div class="answer">
                <?php foreach ($it['options'] as $optIdx => $opt): ?>
                    <?php
                    $oid = (int) $opt['id'];
                    $selected = in_array($oid, $it['selected_ids'], true);
                    $isCorrectOpt = (int) $opt['is_correct'] === 1;
                    $optClass = '';
                    $iconHtml = '';
                    if ($selected) {
                        if ($isCorrectOpt) {
                            $optClass = 'is-correct-choice';
                            $iconHtml = '<i class="fa-solid fa-check text-success ms-auto"></i>';
                        } else {
                            $optClass = 'is-wrong-choice';
                            $iconHtml = '<i class="fa-solid fa-xmark text-danger ms-auto"></i>';
                        }
                    } elseif ($allowReviewAnswers && $isCorrectOpt) {
                        $optClass = 'is-correct-choice';
                    }
                    ?>
                    <div class="answer-option <?= $optClass ?>" style="cursor:default;">
                        <input type="<?= $isMultiple ? 'checkbox' : 'radio' ?>"
                               class="form-check-input mt-1"
                               disabled
                               <?= $selected ? 'checked' : '' ?>>
                        <span><strong><?= e(chr(97 + $optIdx)) ?>.</strong> <?= e($opt['option_text']) ?></span>
                        <?= $iconHtml ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($allowReviewAnswers): ?>
                <div class="outcome is-<?= $state === 'correct' ? 'correct' : ($state === 'partial' ? 'partial' : 'incorrect') ?>">
                    <div><strong><?= e(t('correct_answer_is')) ?></strong> <?= e(implode('; ', $correctTexts)) ?></div>
                    <?php if (!empty($it['explanation'])): ?>
                        <div class="mt-1 small"><?= nl2br(e($it['explanation'])) ?></div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endforeach; ?>

<!-- Retry Incorrect Questions Card placed right above Finish Review (local_quizretry) -->
<?php if ($studyModeActive): ?>
    <div class="local-quizretry-card card my-4 shadow-sm" data-region="local-quizretry-card">
        <div class="card-body">
            <h3 class="h5 card-title fw-bold">
                <i class="fa-solid fa-rotate-right text-primary me-1"></i><?= e(t('retry_card_title')) ?>
            </h3>
            <?php if (!$allowReviewAnswers): ?>
                <p class="card-text text-muted small mb-2"><?= e(t('retry_msg_unavailable')) ?></p>
            <?php elseif ($retryWrongCount === 0): ?>
                <p class="card-text text-success small mb-2"><?= e(t('retry_msg_all_correct')) ?></p>
            <?php else: ?>
                <p class="card-text text-muted small mb-3"><?= e(t('retry_msg_wrong', $retryWrongCount)) ?></p>
            <?php endif; ?>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <?php if ($allowReviewAnswers && $retryWrongCount > 0): ?>
                    <form method="post" action="<?= e(base_url('retry_start.php')) ?>" class="d-inline">
                        <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="attempt" value="<?= $attemptId ?>">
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
                <a class="btn btn-link btn-sm" href="<?= e(base_url('retry_history.php?quiz=' . (int) $quiz['id'])) ?>">
                    <i class="fa-solid fa-clock-rotate-left me-1"></i><?= e(t('retry_history_link')) ?>
                </a>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="text-end mt-3">
    <a href="<?= e(base_url('quiz_view.php?id=' . (int) $quiz['id'])) ?>" class="btn btn-primary">
        <?= e(t('finish_review')) ?> <i class="fa-solid fa-arrow-right ms-1"></i>
    </a>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(function() {
    var ctx = document.getElementById('ilapReviewPieChart');
    if (!ctx) return;
    new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: <?= json_encode($pieLabels, JSON_UNESCAPED_UNICODE) ?>,
            datasets: [{
                label: <?= json_encode(t('pie_series_label'), JSON_UNESCAPED_UNICODE) ?>,
                data: <?= json_encode($pieData) ?>,
                backgroundColor: <?= json_encode($pieColors) ?>,
                borderWidth: 2,
                borderColor: '#ffffff'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '58%',
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: { boxWidth: 12, font: { size: 12 } }
                }
            }
        }
    });
})();
</script>

<?php require dirname(__DIR__) . '/app/views/layouts/footer.php'; ?>
