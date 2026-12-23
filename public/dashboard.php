<?php
declare(strict_types=1);

/**
 * Moodle /my/ Dashboard equivalent:
 * 1. Timeline block ([data-block="timeline"]) with upcoming quiz deadlines
 * 2. Study Time Summary & Interactive SVG Bar Chart (Day/Week/Month) directly below Timeline
 * 3. Available Quizzes quick overview
 */

require_once dirname(__DIR__) . '/app/core/bootstrap.php';
require_once dirname(__DIR__) . '/app/core/studytime_engine.php';

$user = require_login();
$userId = (int) $user['id'];

// Timeline items: quizzes with upcoming due_date
$stmtTimeline = db()->prepare(
    'SELECT q.id, q.title, q.course_name, q.due_date, q.user_id,
            (SELECT COUNT(*) FROM quiz_questions qq WHERE qq.quiz_id = q.id) AS question_count
     FROM quizzes q
     WHERE (q.user_id IS NULL OR q.user_id = ?) AND q.due_date IS NOT NULL
     ORDER BY q.due_date ASC
     LIMIT 6'
);
$stmtTimeline->execute([$userId]);
$timelineItems = $stmtTimeline->fetchAll();

// Available quizzes overview
$stmtQuizzes = db()->prepare(
    'SELECT q.*,
            (SELECT COUNT(*) FROM quiz_questions qq WHERE qq.quiz_id = q.id) AS question_count,
            (SELECT COUNT(*) FROM quiz_attempts qa WHERE qa.quiz_id = q.id AND qa.user_id = ? AND qa.status = "finished") AS finished_attempts,
            (SELECT MAX(qa.scaled_grade) FROM quiz_attempts qa WHERE qa.quiz_id = q.id AND qa.user_id = ? AND qa.status = "finished") AS best_grade
     FROM quizzes q
     WHERE q.user_id IS NULL OR q.user_id = ?
     ORDER BY q.user_id IS NULL DESC, q.created_at DESC
     LIMIT 8'
);
$stmtQuizzes->execute([$userId, $userId, $userId]);
$quizzes = $stmtQuizzes->fetchAll();

// Study Time KPI & initial Week bar chart data
$studyKpi = get_study_time_kpi($userId);
$initialBarChart = get_study_time_bar_chart($userId, 'week');

$pageTitle = t('dashboard_title');
$pageId = 'page-my-index';
$activeNav = 'dashboard';
require dirname(__DIR__) . '/app/views/layouts/header.php';
?>

<div class="boost-page-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
        <h1><?= e(t('dashboard_title')) ?></h1>
        <p class="text-muted mb-0"><?= e(t('welcome_back', $user['fullname'])) ?></p>
    </div>
    <?php if (is_study_mode_active($user)): ?>
        <a href="<?= e(base_url('space.php')) ?>" class="btn btn-primary btn-sm">
            <i class="fa-solid fa-book-open me-1"></i><?= e(t('nav_space')) ?>
        </a>
    <?php endif; ?>
</div>

<div id="region-main">
    <!-- Block 1: Moodle Timeline ([data-block="timeline"]) -->
    <section class="card border shadow-sm mb-3" data-block="timeline" style="border-radius:0.75rem;">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h5 fw-bold mb-0">
                    <i class="fa-regular fa-calendar-check text-primary me-2"></i><?= e(t('timeline_title')) ?>
                </h2>
                <a href="<?= e(base_url('courses.php')) ?>" class="small text-decoration-none fw-medium">
                    <?= e(t('view_all_quizzes')) ?> <i class="fa-solid fa-arrow-right ms-1"></i>
                </a>
            </div>

            <?php if (empty($timelineItems)): ?>
                <p class="text-muted small mb-0"><?= e(t('timeline_empty')) ?></p>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($timelineItems as $item): ?>
                        <div class="list-group-item px-0 py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div>
                                <div class="small text-muted">
                                    <?= e($item['course_name']) ?>
                                    • <?= e(t('timeline_due')) ?>
                                    <span class="fw-semibold text-dark"><?= e(date('d/m/Y H:i', strtotime($item['due_date']))) ?></span>
                                </div>
                                <a href="<?= e(base_url('quiz_view.php?id=' . (int) $item['id'])) ?>" class="fw-semibold text-decoration-none">
                                    <i class="fa-solid fa-list-check text-primary me-1"></i><?= e($item['title']) ?>
                                </a>
                            </div>
                            <a href="<?= e(base_url('quiz_view.php?id=' . (int) $item['id'])) ?>" class="btn btn-sm btn-outline-primary">
                                <?= e(t('timeline_open')) ?>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Block 2: Study Time Summary & SVG Bar Chart directly beneath Timeline (local_calculatestudytime) -->
    <section id="local-calculatestudytime-dashboard" class="local-cst-wrapper mb-4 mt-3" aria-label="<?= e(t('cst_summary_title')) ?>">
        <div class="local-cst-card"
             id="local-cst-summary-card"
             data-endpoint="<?= e(base_url('api/studytime.php')) ?>"
             data-barchart="<?= e(json_encode($initialBarChart, JSON_UNESCAPED_UNICODE)) ?>">
            <div class="local-cst-card-header">
                <div>
                    <div class="local-cst-card-title">
                        <span class="local-cst-icon" aria-hidden="true">📊</span>
                        <span><?= e(t('cst_summary_title')) ?></span>
                    </div>
                    <div class="text-muted" style="font-size:0.78rem;"><?= e(t('cst_tracking_note')) ?></div>
                </div>
                <div class="local-cst-period-tabs" role="tablist" aria-label="<?= e(t('cst_summary_title')) ?>">
                    <button type="button" class="local-cst-period-btn" data-period="day"><?= e(t('cst_filter_day')) ?></button>
                    <button type="button" class="local-cst-period-btn active" data-period="week"><?= e(t('cst_filter_week')) ?></button>
                    <button type="button" class="local-cst-period-btn" data-period="month"><?= e(t('cst_filter_month')) ?></button>
                </div>
            </div>

            <div class="local-cst-summary-banner">
                <div class="local-cst-summary-label"><?= e(t('cst_total_accumulated')) ?></div>
                <div class="local-cst-summary-value">
                    <span id="local-cst-total-colon"><?= e($studyKpi['totalallcolon']) ?></span>
                    <span class="local-cst-summary-sub" id="local-cst-total-hm">(<?= e($studyKpi['totalallformatted']) ?>)</span>
                </div>
            </div>

            <div class="local-cst-barchart-wrap">
                <div class="local-cst-barchart-body" id="local-cst-barchart-body"></div>
                <div class="local-cst-chart-tooltip d-none" id="local-cst-barchart-tooltip"></div>
            </div>
        </div>
    </section>

    <!-- Block 3: Available Quizzes Overview -->
    <section class="mt-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h5 fw-bold mb-0">
                <i class="fa-solid fa-layer-group text-primary me-2"></i><?= e(t('recent_quizzes_title')) ?>
            </h2>
            <a href="<?= e(base_url('courses.php')) ?>" class="small text-decoration-none fw-medium">
                <?= e(t('view_all_quizzes')) ?> <i class="fa-solid fa-arrow-right ms-1"></i>
            </a>
        </div>

        <?php if (empty($quizzes)): ?>
            <div class="alert alert-info small mb-0">
                <?= current_lang() === 'en'
                    ? 'No quizzes yet. Enable Study Mode on the top navbar and open My Study Space to add questions and create your first quiz.'
                    : 'Chưa có bài kiểm tra nào. Hãy bật Chế độ ôn tập trên thanh điều hướng và mở Không gian tự học để thêm câu hỏi và tạo bài Quiz đầu tiên.' ?>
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
                            <h3 class="h6 fw-bold mb-1">
                                <a href="<?= e(base_url('quiz_view.php?id=' . (int) $q['id'])) ?>" class="text-decoration-none text-dark stretched-link">
                                    <?= e($q['title']) ?>
                                </a>
                            </h3>
                            <p class="small text-muted mb-3 flex-grow-1"><?= e(mb_strimwidth((string) ($q['description'] ?? ''), 0, 125, '...')) ?></p>
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 small text-muted pt-2 border-top">
                                <span>
                                    <i class="fa-regular fa-circle-question me-1"></i><?= e(t('questions_count', (int) $q['question_count'])) ?>
                                    • <i class="fa-regular fa-clock me-1"></i><?= (int) $q['time_limit_minutes'] > 0 ? e(t('time_limit_min', (int) $q['time_limit_minutes'])) : e(t('time_unlimited')) ?>
                                </span>
                                <?php if ((int) $q['finished_attempts'] > 0): ?>
                                    <span class="fw-semibold text-primary">
                                        <?= number_format((float) $q['best_grade'], 2) ?>/<?= number_format((float) $q['max_grade'], 0) ?>
                                        (<?= e(t('attempts_count', (int) $q['finished_attempts'])) ?>)
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>
</div>

<script src="<?= e(base_url('assets/js/studytime-dashboard.js')) ?>"></script>
<?php require dirname(__DIR__) . '/app/views/layouts/footer.php'; ?>
