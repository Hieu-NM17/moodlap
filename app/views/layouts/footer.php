<?php
declare(strict_types=1);

/**
 * Shared Moodle Boost + Theme ILAP Footer Layout.
 * Renders:
 * - Floating Pomodoro + Quiz Pacing popup & Break Lock Overlay when Study Mode is active
 * - Study Time Heartbeat Tracker JS on quiz attempt/summary/retry pages
 *
 * Optional flags set by page before including footer:
 * - $isQuizAttemptPage (bool): enables Quiz Pacing section inside Pomodoro popup
 * - $enableStudyTimeTracker (bool): enables 30s active study time heartbeat
 * - $trackerQuizId (int): quiz ID associated with tracked study time
 */

$user = current_user();
$studyModeActive = is_study_mode_active($user);
$isQuizAttemptPage = !empty($isQuizAttemptPage);
$enableStudyTimeTracker = !empty($enableStudyTimeTracker);
$trackerQuizId = (int) ($trackerQuizId ?? 0);
?>
</main>

<footer class="boost-footer mt-auto">
    <div class="container-fluid px-3 px-lg-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <strong><?= e(t('app_name')) ?></strong> — <?= e(t('app_tagline')) ?>
        </div>
        <div>
            Moodle Boost-inspired ILAP Edition • PHP &amp; MySQL (Laragon)
        </div>
    </div>
</footer>

<?php if ($user && $studyModeActive): ?>
    <!-- Floating Pomodoro + Quiz Pacing + Break Lock Overlay (local_studytimer) -->
    <div id="local-studytimer-root"
         class="local-studytimer-root"
         data-userid="<?= (int) $user['id'] ?>"
         data-str-start="<?= e(t('timer_start')) ?>"
         data-str-pause="<?= e(t('timer_pause')) ?>"
         data-str-resume="<?= e(t('timer_resume')) ?>"
         data-str-ready="<?= e(t('timer_status_ready')) ?>"
         data-str-studying="<?= e(t('timer_status_studying')) ?>"
         data-str-paused="<?= e(t('timer_status_paused')) ?>"
         data-str-break="<?= e(t('timer_status_break')) ?>"
         data-str-cycleprefix="<?= e(t('timer_cycle_prefix')) ?>"
         data-str-questionlabel="<?= e(t('question_label')) ?>">

        <div id="local-studytimer-popup"
             class="local-studytimer-popup d-none"
             role="dialog"
             aria-label="<?= e(t('timer_title')) ?>">

            <div id="local-studytimer-pacing-toast" class="local-studytimer-pacing-toast d-none" role="status" aria-live="polite">
                <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                <span><?= e(t('timer_pacing_overtime')) ?></span>
            </div>

            <div id="local-studytimer-drag-handle" class="local-studytimer-header">
                <div class="local-studytimer-title-wrap">
                    <i class="fa-regular fa-clock" aria-hidden="true"></i>
                    <span class="local-studytimer-title"><?= e(t('timer_title')) ?></span>
                    <span id="local-studytimer-cycle-badge" class="local-studytimer-cycle-badge"><?= e(t('timer_cycle_prefix')) ?> #1</span>
                    <span id="local-studytimer-status-pill" class="local-studytimer-status-pill"><?= e(t('timer_status_ready')) ?></span>
                </div>
                <button type="button"
                        id="local-studytimer-collapse-btn"
                        class="local-studytimer-icon-btn"
                        title="<?= e(t('timer_close')) ?>"
                        aria-label="<?= e(t('timer_close')) ?>">
                    <i class="fa-solid fa-minus" aria-hidden="true"></i>
                </button>
            </div>

            <div class="local-studytimer-body">
                <div class="local-studytimer-presets" role="group" aria-label="Timer presets">
                    <button type="button" class="local-studytimer-preset-btn active" data-preset="25-5" data-study="25" data-break="5"><?= e(t('timer_preset_25')) ?></button>
                    <button type="button" class="local-studytimer-preset-btn" data-preset="50-10" data-study="50" data-break="10"><?= e(t('timer_preset_50')) ?></button>
                    <button type="button" class="local-studytimer-preset-btn" data-preset="custom"><?= e(t('timer_preset_custom')) ?></button>
                </div>

                <div id="local-studytimer-custom-inputs" class="local-studytimer-custom-inputs d-none">
                    <label class="local-studytimer-input-group">
                        <span><?= e(t('timer_study_min')) ?></span>
                        <input type="number" id="local-studytimer-study-input" min="1" max="180" value="25">
                    </label>
                    <label class="local-studytimer-input-group">
                        <span><?= e(t('timer_break_min')) ?></span>
                        <input type="number" id="local-studytimer-break-input" min="1" max="60" value="5">
                    </label>
                </div>

                <div class="local-studytimer-clock-wrap">
                    <div id="local-studytimer-display" class="local-studytimer-display">25:00</div>
                </div>

                <div id="local-studytimer-transition-box" class="local-studytimer-transition-box d-none">
                    <div class="local-studytimer-transition-msg"><?= e(t('timer_session_done')) ?></div>
                    <div class="local-studytimer-transition-actions">
                        <button type="button" id="local-studytimer-take-break-btn" class="btn btn-primary btn-sm"><?= e(t('timer_take_break')) ?></button>
                        <button type="button" id="local-studytimer-continue-btn" class="btn btn-outline-secondary btn-sm"><?= e(t('timer_continue_study')) ?></button>
                    </div>
                </div>

                <div id="local-studytimer-controls" class="local-studytimer-controls">
                    <button type="button" id="local-studytimer-primary-btn" class="btn btn-primary btn-sm flex-grow-1"><?= e(t('timer_start')) ?></button>
                    <button type="button" id="local-studytimer-reset-btn" class="btn btn-outline-secondary btn-sm"><?= e(t('timer_reset')) ?></button>
                </div>

                <label class="local-studytimer-autoloop-row">
                    <input type="checkbox" id="local-studytimer-autoloop-toggle" checked>
                    <span><?= e(t('timer_autoloop')) ?></span>
                </label>
            </div>

            <?php if ($isQuizAttemptPage): ?>
                <div id="local-studytimer-pacing-section" class="local-studytimer-pacing-section">
                    <div class="local-studytimer-pacing-header">
                        <div class="local-studytimer-pacing-title">
                            <i class="fa-solid fa-gauge-high" aria-hidden="true"></i>
                            <span><?= e(t('timer_pacing_title')) ?></span>
                        </div>
                        <label class="local-studytimer-switch" title="<?= e(t('timer_pacing_enable')) ?>">
                            <input type="checkbox" id="local-studytimer-pacing-toggle" checked>
                            <span class="local-studytimer-switch-slider"></span>
                        </label>
                    </div>

                    <div id="local-studytimer-pacing-content" class="local-studytimer-pacing-content">
                        <div class="local-studytimer-pacing-row">
                            <div class="local-studytimer-pacing-qwrap">
                                <span id="local-studytimer-pacing-qnum" class="local-studytimer-pacing-qnum"><?= e(t('question_label')) ?> 1</span>
                                <span id="local-studytimer-pacing-display" class="local-studytimer-pacing-display">00:00</span>
                            </div>
                            <label class="local-studytimer-pacing-target">
                                <span><?= e(t('timer_pacing_seconds')) ?></span>
                                <input type="number" id="local-studytimer-pacing-seconds" min="10" max="600" step="5" value="60">
                            </label>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div id="local-studytimer-resize-handle"
                 class="local-studytimer-resize-handle"
                 title="<?= e(t('timer_resize')) ?>"
                 aria-label="<?= e(t('timer_resize')) ?>"></div>
        </div>

        <div id="local-studytimer-break-overlay" class="local-studytimer-break-overlay d-none" role="alertdialog" aria-modal="true" aria-labelledby="local-studytimer-break-title">
            <div class="local-studytimer-break-card">
                <div class="local-studytimer-break-icon">
                    <i class="fa-solid fa-mug-hot" aria-hidden="true"></i>
                </div>
                <h2 id="local-studytimer-break-title" class="local-studytimer-break-title"><?= e(t('timer_break_title')) ?></h2>
                <p class="local-studytimer-break-desc"><?= e(t('timer_break_desc')) ?></p>
                <div id="local-studytimer-break-display" class="local-studytimer-break-display">05:00</div>
                <button type="button" id="local-studytimer-end-break-btn" class="local-studytimer-end-break-btn">
                    <?= e(t('timer_end_break')) ?>
                </button>
            </div>
        </div>
    </div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if ($user && $studyModeActive): ?>
    <script src="<?= e(base_url('assets/js/studytimer.js')) ?>"></script>
<?php endif; ?>

<?php if ($user && $enableStudyTimeTracker): ?>
    <script>
        window.MOODLAP_TRACKER_CONFIG = {
            endpoint: <?= json_encode(base_url('api/studytime.php')) ?>,
            sesskey: <?= json_encode(csrf_token()) ?>,
            quizId: <?= $trackerQuizId ?>,
            heartbeatInterval: 30,
            idleTimeoutSeconds: 60
        };
    </script>
    <script src="<?= e(base_url('assets/js/studytime-tracker.js')) ?>"></script>
<?php endif; ?>

<?php if ($user): ?>
    <script>
        window.MOODLAP_UPDATER_CONFIG = {
            endpoint: <?= json_encode(base_url('api/updater.php')) ?>,
            sesskey: <?= json_encode(csrf_token()) ?>,
            intervalMs: 300000,
            isQuizActive: <?= $isQuizAttemptPage ? 'true' : 'false' ?>,
            strings: {
                title: <?= json_encode(t('updater_title'), JSON_UNESCAPED_UNICODE) ?>,
                commits_unit: <?= json_encode(t('updater_commits_unit'), JSON_UNESCAPED_UNICODE) ?>,
                update_now: <?= json_encode(t('updater_update_now'), JSON_UNESCAPED_UNICODE) ?>,
                updating: <?= json_encode(t('updater_updating'), JSON_UNESCAPED_UNICODE) ?>,
                later: <?= json_encode(t('updater_later'), JSON_UNESCAPED_UNICODE) ?>,
                updated_reloading: <?= json_encode(t('updater_updated_reloading'), JSON_UNESCAPED_UNICODE) ?>,
                err_dirty: <?= json_encode(t('updater_err_dirty'), JSON_UNESCAPED_UNICODE) ?>,
                err_diverged: <?= json_encode(t('updater_err_diverged'), JSON_UNESCAPED_UNICODE) ?>,
                err_pull: <?= json_encode(t('updater_err_pull'), JSON_UNESCAPED_UNICODE) ?>
            }
        };
    </script>
    <script src="<?= e(base_url('assets/js/updater.js')) ?>"></script>
<?php endif; ?>
</body>
</html>
