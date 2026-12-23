<?php
declare(strict_types=1);

/**
 * Moodle mod_quiz/attempt.php equivalent:
 * - Boost 2-column layout (question cards .que + Quiz Navigation sidebar)
 * - Compatible with Quiz Pacing (detects .que, .info .qno, URL ?attempt=ID)
 * - Compatible with Study Time Heartbeat Tracker (mod-quiz-attempt)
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

// Handle POST: save progress, go to summary, or auto-submit on timeout
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $postAnswers = $_POST['ans'] ?? [];
    $postFlags = $_POST['flag'] ?? [];
    save_attempt_responses($attemptId, $userId, $postAnswers, $postFlags);

    $submitMode = (string) ($_POST['submit_mode'] ?? 'summary');
    if ($submitMode === 'timeout_finish') {
        finish_quiz_attempt($attemptId, $userId);
        flash_set('warning', current_lang() === 'en' ? 'Time expired. Your attempt was submitted automatically.' : 'Hết giờ làm bài. Hệ thống đã tự động nộp bài của bạn.');
        redirect('quiz_review.php?attempt=' . $attemptId);
    } elseif ($submitMode === 'save') {
        flash_set('info', current_lang() === 'en' ? 'Progress saved.' : 'Đã lưu tạm câu trả lời.');
        redirect('quiz_attempt.php?attempt=' . $attemptId);
    }
    redirect('quiz_summary.php?attempt=' . $attemptId);
}

// Optional overall time limit remaining seconds
$remainingLimitSeconds = null;
if ((int) $quiz['time_limit_minutes'] > 0) {
    $elapsed = time() - strtotime((string) $attempt['started_at']);
    $remainingLimitSeconds = max(0, ((int) $quiz['time_limit_minutes'] * 60) - $elapsed);
    if ($remainingLimitSeconds <= 0) {
        finish_quiz_attempt($attemptId, $userId);
        redirect('quiz_review.php?attempt=' . $attemptId);
    }
}

$pageTitle = $quiz['title'];
$pageId = 'page-mod-quiz-attempt';
$activeNav = $quiz['user_id'] ? 'space' : 'courses';
$isQuizAttemptPage = true;
$enableStudyTimeTracker = true;
$trackerQuizId = (int) $quiz['id'];
$breadcrumbs = [
    ['label' => t('nav_dashboard'), 'url' => base_url('dashboard.php')],
    ['label' => $quiz['title'], 'url' => base_url('quiz_view.php?id=' . (int) $quiz['id'])],
    ['label' => t('attempt_label', (int) $attempt['attempt_number']), 'url' => null],
];
require dirname(__DIR__) . '/app/views/layouts/header.php';
?>

<div class="boost-page-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
        <div class="small text-muted"><?= e($quiz['course_name']) ?></div>
        <h1><?= e($quiz['title']) ?></h1>
    </div>
    <?php if ($remainingLimitSeconds !== null): ?>
        <div class="badge bg-danger-subtle text-danger border border-danger-subtle fs-6 px-3 py-2" id="overallQuizTimer" data-seconds="<?= (int) $remainingLimitSeconds ?>">
            <i class="fa-regular fa-hourglass-half me-1"></i><span id="overallQuizTimerText">--:--</span>
        </div>
    <?php endif; ?>
</div>

<form method="post" action="<?= e(base_url('quiz_attempt.php?attempt=' . $attemptId)) ?>" id="quizAttemptForm">
    <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="attempt" value="<?= $attemptId ?>">
    <input type="hidden" name="submit_mode" id="submitModeInput" value="summary">

    <div class="row g-4">
        <!-- Main Questions Column -->
        <div class="col-12 col-lg-9" id="region-main">
            <?php foreach ($items as $idx => $it): ?>
                <?php
                $qid = (int) $it['question_id'];
                $slotNum = (int) $it['slot_order'];
                $isMultiple = $it['qtype'] === 'multiple';
                $hasAnswer = !empty($it['selected_ids']);
                ?>
                <div class="que" id="question-<?= $slotNum ?>" data-qid="<?= $qid ?>">
                    <div class="info">
                        <h3 class="no"><?= e(t('question_label')) ?> <span class="qno"><?= $slotNum ?></span></h3>
                        <div class="state" id="qstate-<?= $qid ?>">
                            <?= $hasAnswer ? e(t('summary_answered')) : e(t('summary_not_answered')) ?>
                        </div>
                        <div class="grade"><?= number_format((float) $it['max_mark'], 2) ?> <?= current_lang() === 'en' ? 'pt' : 'điểm' ?></div>
                        <div class="mt-2">
                            <label class="small d-inline-flex align-items-center gap-1 text-secondary" style="cursor:pointer;">
                                <input type="checkbox" name="flag[<?= $qid ?>]" value="1" class="form-check-input mt-0 flag-checkbox"
                                       data-qid="<?= $qid ?>" data-slot="<?= $slotNum ?>" <?= (int) $it['is_flagged'] === 1 ? 'checked' : '' ?>>
                                <span><i class="fa-regular fa-flag me-1"></i><?= e(t('flag_question')) ?></span>
                            </label>
                        </div>
                    </div>

                    <div class="content">
                        <div class="formulation">
                            <div class="qtext"><?= nl2br(e($it['question_text'])) ?></div>
                            <?php if ($isMultiple): ?>
                                <div class="small text-primary fw-semibold mb-2">
                                    <i class="fa-solid fa-check-double me-1"></i>
                                    <?= current_lang() === 'en' ? 'Select one or more answers:' : 'Chọn một hoặc nhiều đáp án:' ?>
                                </div>
                            <?php endif; ?>

                            <div class="answer">
                                <?php foreach ($it['options'] as $optIdx => $opt): ?>
                                    <?php
                                    $oid = (int) $opt['id'];
                                    $checked = in_array($oid, $it['selected_ids'], true);
                                    $letter = chr(97 + $optIdx);
                                    ?>
                                    <label class="answer-option">
                                        <input type="<?= $isMultiple ? 'checkbox' : 'radio' ?>"
                                               class="form-check-input mt-1 quiz-choice-input"
                                               name="ans[<?= $qid ?>]<?= $isMultiple ? '[]' : '' ?>"
                                               value="<?= $oid ?>"
                                               data-qid="<?= $qid ?>"
                                               data-slot="<?= $slotNum ?>"
                                               <?= $checked ? 'checked' : '' ?>>
                                        <span><strong><?= e($letter) ?>.</strong> <?= e($opt['option_text']) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>

                            <div class="mt-2">
                                <button type="button" class="clear-choice-btn" data-qid="<?= $qid ?>" data-slot="<?= $slotNum ?>">
                                    <?= e(t('clear_choice')) ?>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-4">
                <button type="submit" class="btn btn-outline-secondary" onclick="document.getElementById('submitModeInput').value='save';">
                    <i class="fa-regular fa-floppy-disk me-1"></i><?= e(t('save_progress_btn')) ?>
                </button>
                <button type="submit" class="btn btn-primary" onclick="document.getElementById('submitModeInput').value='summary';">
                    <?= e(t('finish_attempt_btn')) ?> <i class="fa-solid fa-arrow-right ms-1"></i>
                </button>
            </div>
        </div>

        <!-- Quiz Navigation Sidebar (Moodle Boost block-region-side-pre) -->
        <div class="col-12 col-lg-3" id="block-region-side-pre">
            <div class="card border shadow-sm sticky-top" style="top:76px;border-radius:0.75rem;">
                <div class="card-header bg-white fw-bold py-2 small">
                    <i class="fa-solid fa-compass text-primary me-1"></i><?= e(t('quiz_nav_title')) ?>
                </div>
                <div class="card-body">
                    <div class="quiz-nav-grid mb-3">
                        <?php foreach ($items as $it): ?>
                            <?php
                            $slotNum = (int) $it['slot_order'];
                            $hasAnswer = !empty($it['selected_ids']);
                            ?>
                            <a href="#question-<?= $slotNum ?>"
                               class="quiz-nav-btn <?= $hasAnswer ? 'is-answered' : '' ?>"
                               id="qnav-<?= $slotNum ?>">
                                <span><?= $slotNum ?></span>
                                <span class="flag-dot <?= (int) $it['is_flagged'] === 1 ? '' : 'd-none' ?>" id="qnav-flag-<?= $slotNum ?>"></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm w-100" onclick="document.getElementById('submitModeInput').value='summary';">
                        <?= e(t('finish_attempt_btn')) ?>
                    </button>
                    <div class="small text-muted text-center mt-2" id="autosaveStatus" aria-live="polite"></div>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
(function() {
    var answeredTxt = <?= json_encode(t('summary_answered'), JSON_UNESCAPED_UNICODE) ?>;
    var notAnsweredTxt = <?= json_encode(t('summary_not_answered'), JSON_UNESCAPED_UNICODE) ?>;
    var autosaveEndpoint = <?= json_encode(base_url('api/attempt_autosave.php')) ?>;
    var sesskey = <?= json_encode(csrf_token()) ?>;
    var attemptId = <?= $attemptId ?>;
    var savingTxt = <?= json_encode(current_lang() === 'en' ? 'Saving...' : 'Đang tự động lưu...', JSON_UNESCAPED_UNICODE) ?>;
    var savedTxt = <?= json_encode(current_lang() === 'en' ? 'Progress auto-saved' : 'Đã tự động lưu tiến độ', JSON_UNESCAPED_UNICODE) ?>;
    var saveErrTxt = <?= json_encode(current_lang() === 'en' ? 'Auto-save failed. Click Save progress.' : 'Chưa tự động lưu được. Hãy bấm Lưu tạm.', JSON_UNESCAPED_UNICODE) ?>;

    var statusEl = document.getElementById('autosaveStatus');
    var formEl = document.getElementById('quizAttemptForm');
    var pendingChanges = {};
    var saveTimer = null;

    function setAutosaveStatus(html, cls) {
        if (!statusEl) return;
        statusEl.className = 'small text-center mt-2 ' + (cls || 'text-muted');
        statusEl.innerHTML = html;
    }

    function collectQuestionState(qid) {
        var selected = [];
        document.querySelectorAll('.quiz-choice-input[data-qid="' + qid + '"]:checked').forEach(function(inp) {
            selected.push(parseInt(inp.value, 10));
        });
        var flagChk = document.querySelector('.flag-checkbox[data-qid="' + qid + '"]');
        return {
            selected: selected,
            flagged: flagChk && flagChk.checked ? 1 : 0
        };
    }

    function flushAutosave(useKeepalive) {
        if (saveTimer) {
            window.clearTimeout(saveTimer);
            saveTimer = null;
        }
        var keys = Object.keys(pendingChanges);
        if (keys.length === 0) return;

        var payloadChanges = pendingChanges;
        pendingChanges = {};

        if (!useKeepalive) {
            setAutosaveStatus('<i class="fa-solid fa-spinner fa-spin me-1"></i>' + savingTxt, 'text-muted');
        }

        fetch(autosaveEndpoint, {
            method: 'POST',
            keepalive: Boolean(useKeepalive),
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': sesskey
            },
            body: JSON.stringify({
                attempt_id: attemptId,
                sesskey: sesskey,
                changes: payloadChanges
            })
        })
        .then(function(r) {
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r.json();
        })
        .then(function(res) {
            if (!res || !res.ok) throw new Error('Save failed');
            if (Object.keys(pendingChanges).length === 0) {
                setAutosaveStatus('<i class="fa-solid fa-cloud-arrow-up text-success me-1"></i>' + savedTxt, 'text-success');
            }
        })
        .catch(function() {
            // Re-queue failed changes unless newer edits already replaced them.
            Object.keys(payloadChanges).forEach(function(k) {
                if (!Object.prototype.hasOwnProperty.call(pendingChanges, k)) {
                    pendingChanges[k] = payloadChanges[k];
                }
            });
            setAutosaveStatus('<i class="fa-solid fa-triangle-exclamation me-1"></i>' + saveErrTxt, 'text-danger');
        });
    }

    function queueAutosave(qid) {
        pendingChanges[qid] = collectQuestionState(qid);
        if (saveTimer) {
            window.clearTimeout(saveTimer);
        }
        saveTimer = window.setTimeout(function() {
            flushAutosave(false);
        }, 250);
    }

    function refreshQuestionUi(qid, slot) {
        var inputs = document.querySelectorAll('.quiz-choice-input[data-qid="' + qid + '"]');
        var anyChecked = false;
        inputs.forEach(function(inp) { if (inp.checked) anyChecked = true; });
        var navBtn = document.getElementById('qnav-' + slot);
        if (navBtn) navBtn.classList.toggle('is-answered', anyChecked);
        var stateEl = document.getElementById('qstate-' + qid);
        if (stateEl) stateEl.textContent = anyChecked ? answeredTxt : notAnsweredTxt;
    }

    document.querySelectorAll('.quiz-choice-input').forEach(function(inp) {
        inp.addEventListener('change', function() {
            refreshQuestionUi(inp.dataset.qid, inp.dataset.slot);
            queueAutosave(inp.dataset.qid);
        });
    });

    document.querySelectorAll('.clear-choice-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var qid = btn.dataset.qid;
            document.querySelectorAll('.quiz-choice-input[data-qid="' + qid + '"]').forEach(function(inp) {
                inp.checked = false;
            });
            refreshQuestionUi(qid, btn.dataset.slot);
            queueAutosave(qid);
        });
    });

    document.querySelectorAll('.flag-checkbox').forEach(function(chk) {
        chk.addEventListener('change', function() {
            var dot = document.getElementById('qnav-flag-' + chk.dataset.slot);
            if (dot) dot.classList.toggle('d-none', !chk.checked);
            queueAutosave(chk.dataset.qid);
        });
    });

    if (formEl) {
        formEl.addEventListener('submit', function() {
            if (saveTimer) {
                window.clearTimeout(saveTimer);
                saveTimer = null;
            }
            pendingChanges = {};
        });
    }

    document.addEventListener('visibilitychange', function() {
        if (document.visibilityState === 'hidden') {
            flushAutosave(true);
        }
    });

    window.addEventListener('pagehide', function() {
        flushAutosave(true);
    });

    // Overall quiz time limit countdown (if set)
    var timerBox = document.getElementById('overallQuizTimer');
    var timerText = document.getElementById('overallQuizTimerText');
    if (timerBox && timerText) {
        var remain = parseInt(timerBox.dataset.seconds || '0', 10);
        function renderOverall() {
            var m = Math.floor(remain / 60);
            var s = remain % 60;
            timerText.textContent = (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
            if (remain <= 0) {
                document.getElementById('submitModeInput').value = 'timeout_finish';
                document.getElementById('quizAttemptForm').submit();
                return;
            }
            remain--;
        }
        renderOverall();
        window.setInterval(renderOverall, 1000);
    }
})();
</script>

<?php require dirname(__DIR__) . '/app/views/layouts/footer.php'; ?>
