<?php
declare(strict_types=1);

/**
 * Independent Retry Incorrect Questions practice & result page (local_quizretry/attempt.php).
 * - Immediate feedback ("Check" button per question via AJAX)
 * - Submit practice & view score (correct / total)
 * - Multi-round retry button for remaining wrong questions (parent_id)
 */

require_once dirname(__DIR__) . '/app/core/bootstrap.php';
require_once dirname(__DIR__) . '/app/core/retry_engine.php';

$user = require_login();
$userId = (int) $user['id'];

if (!is_study_mode_active($user)) {
    flash_set('warning', t('space_requires_desc'));
    redirect('dashboard.php');
}

$sessionId = (int) ($_GET['id'] ?? $_POST['session_id'] ?? 0);
$bundle = get_retry_session_with_items($sessionId, $userId);
if (!$bundle) {
    flash_set('danger', 'Practice session not found.');
    redirect('dashboard.php');
}

$session = $bundle['session'];
$quiz = $bundle['quiz'];
$items = $bundle['items'];

// Handle submitting the retry practice session
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_retry') {
    require_csrf();
    submit_retry_session($sessionId, $userId, $_POST['ans'] ?? []);
    redirect('retry_attempt.php?id=' . $sessionId);
}

$isFinished = $session['status'] === 'finished';
$remainingWrong = 0;
if ($isFinished) {
    foreach ($items as $it) {
        if ($it['state'] !== 'correct') {
            $remainingWrong++;
        }
    }
}

$pageTitle = t('retry_attempt_title') . ' - ' . $quiz['title'];
$pageId = $isFinished ? 'page-local-quizretry-review' : 'page-mod-quiz-attempt';
$activeNav = $quiz['user_id'] ? 'space' : 'courses';
$isQuizAttemptPage = !$isFinished;
$enableStudyTimeTracker = !$isFinished;
$trackerQuizId = (int) $quiz['id'];
$breadcrumbs = [
    ['label' => t('nav_dashboard'), 'url' => base_url('dashboard.php')],
    ['label' => $quiz['title'], 'url' => base_url('quiz_view.php?id=' . (int) $quiz['id'])],
    ['label' => t('retry_attempt_title'), 'url' => null],
];
require dirname(__DIR__) . '/app/views/layouts/header.php';
?>

<div class="boost-page-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
        <div class="small text-muted"><?= e($quiz['course_name']) ?> • <?= e($quiz['title']) ?></div>
        <h1>
            <i class="fa-solid fa-rotate-right text-primary me-2"></i><?= e(t('retry_attempt_title')) ?>
            <?php if ((int) $session['parent_id'] > 0): ?>
                <span class="badge bg-info-subtle text-info-emphasis fs-6 align-middle ms-1">
                    <?= current_lang() === 'en' ? 'Follow-up round' : 'Vòng ôn tiếp theo' ?>
                </span>
            <?php endif; ?>
        </h1>
    </div>
    <a href="<?= e(base_url('retry_history.php?quiz=' . (int) $quiz['id'])) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fa-solid fa-clock-rotate-left me-1"></i><?= e(t('retry_history_link')) ?>
    </a>
</div>

<?php if ($isFinished): ?>
    <div class="card border shadow-sm mb-4 <?= $remainingWrong === 0 ? 'border-success' : 'border-primary' ?>" style="border-radius:0.75rem;">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h2 class="h5 fw-bold mb-1">
                    <?= e(t('retry_result_summary', (int) $session['correct_count'], (int) $session['total_questions'])) ?>
                </h2>
                <p class="small mb-0 <?= $remainingWrong === 0 ? 'text-success' : 'text-muted' ?>">
                    <?= $remainingWrong === 0
                        ? e(t('retry_mastered_msg'))
                        : (current_lang() === 'en'
                            ? 'Original quiz grade and attempts remain untouched.'
                            : 'Điểm số và số lượt làm bài gốc hoàn toàn không bị thay đổi.') ?>
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <?php if ($remainingWrong > 0 && (int) $quiz['allow_review_answers'] === 1): ?>
                    <form method="post" action="<?= e(base_url('retry_start.php')) ?>" class="m-0">
                        <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="parent" value="<?= $sessionId ?>">
                        <button type="submit" class="btn btn-primary btn-sm">
                            <i class="fa-solid fa-bolt me-1"></i><?= e(t('retry_again_btn', $remainingWrong)) ?>
                        </button>
                    </form>
                <?php endif; ?>
                <a href="<?= e(base_url('quiz_view.php?id=' . (int) $quiz['id'])) ?>" class="btn btn-outline-secondary btn-sm">
                    <?= e(t('retry_back_quiz')) ?>
                </a>
            </div>
        </div>
    </div>
<?php endif; ?>

<form method="post" action="<?= e(base_url('retry_attempt.php?id=' . $sessionId)) ?>" id="retryPracticeForm">
    <input type="hidden" name="sesskey" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="action" value="submit_retry">
    <input type="hidden" name="session_id" value="<?= $sessionId ?>">

    <?php foreach ($items as $it): ?>
        <?php
        $qid = (int) $it['question_id'];
        $slotNum = (int) $it['slot_order'];
        $isMultiple = $it['qtype'] === 'multiple';
        $isChecked = $isFinished || (int) $it['checked'] === 1;
        $state = $it['state'];
        $correctTexts = [];
        foreach ($it['options'] as $opt) {
            if ((int) $opt['is_correct'] === 1) {
                $correctTexts[] = $opt['option_text'];
            }
        }
        ?>
        <div class="que" id="retry-question-<?= $slotNum ?>" data-qid="<?= $qid ?>">
            <div class="info">
                <h3 class="no"><?= e(t('question_label')) ?> <span class="qno"><?= $slotNum ?></span></h3>
                <div class="mb-1" id="retry-badge-<?= $qid ?>">
                    <?php if ($isChecked): ?>
                        <?php
                        $badgeCls = $state === 'correct' ? 'bg-success text-white' : ($state === 'partial' ? 'bg-warning text-dark' : 'bg-danger text-white');
                        $badgeTxt = match ($state) {
                            'correct' => t('status_correct'),
                            'partial' => t('status_partial'),
                            'unanswered' => t('status_unanswered'),
                            default => t('status_incorrect'),
                        };
                        ?>
                        <span class="badge <?= $badgeCls ?>"><?= e($badgeTxt) ?></span>
                    <?php else: ?>
                        <span class="badge bg-secondary-subtle text-secondary"><?= current_lang() === 'en' ? 'Not checked' : 'Chưa kiểm tra' ?></span>
                    <?php endif; ?>
                </div>
                <div class="grade"><?= number_format((float) $it['max_mark'], 2) ?> <?= current_lang() === 'en' ? 'pt' : 'điểm' ?></div>
            </div>

            <div class="content">
                <div class="qtext"><?= nl2br(e($it['question_text'])) ?></div>
                <?php if ($isMultiple && !$isFinished): ?>
                    <div class="small text-primary fw-semibold mb-2">
                        <i class="fa-solid fa-check-double me-1"></i>
                        <?= current_lang() === 'en' ? 'Select one or more answers:' : 'Chọn một hoặc nhiều đáp án:' ?>
                    </div>
                <?php endif; ?>

                <div class="answer">
                    <?php foreach ($it['options'] as $optIdx => $opt): ?>
                        <?php
                        $oid = (int) $opt['id'];
                        $selected = in_array($oid, $it['selected_ids'], true);
                        $isCorrectOpt = (int) $opt['is_correct'] === 1;
                        $optClass = '';
                        if ($isChecked) {
                            if ($selected && $isCorrectOpt) {
                                $optClass = 'is-correct-choice';
                            } elseif ($selected && !$isCorrectOpt) {
                                $optClass = 'is-wrong-choice';
                            } elseif ($isCorrectOpt) {
                                $optClass = 'is-correct-choice';
                            }
                        }
                        ?>
                        <label class="answer-option <?= $optClass ?>">
                            <input type="<?= $isMultiple ? 'checkbox' : 'radio' ?>"
                                   class="form-check-input mt-1 retry-choice-input"
                                   name="ans[<?= $qid ?>]<?= $isMultiple ? '[]' : '' ?>"
                                   value="<?= $oid ?>"
                                   data-qid="<?= $qid ?>"
                                   <?= $selected ? 'checked' : '' ?>
                                   <?= $isFinished ? 'disabled' : '' ?>>
                            <span><strong><?= e(chr(97 + $optIdx)) ?>.</strong> <?= e($opt['option_text']) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>

                <?php if (!$isFinished): ?>
                    <div class="mt-2">
                        <button type="button" class="btn btn-sm btn-outline-primary retry-check-btn" data-qid="<?= $qid ?>">
                            <i class="fa-solid fa-check me-1"></i><?= e(t('retry_check_btn')) ?>
                        </button>
                    </div>
                <?php endif; ?>

                <div id="retry-outcome-<?= $qid ?>" class="outcome <?= $isChecked ? 'is-' . ($state === 'correct' ? 'correct' : ($state === 'partial' ? 'partial' : 'incorrect')) : 'd-none' ?>">
                    <?php if ($isChecked): ?>
                        <div><strong><?= e(t('correct_answer_is')) ?></strong> <?= e(implode('; ', $correctTexts)) ?></div>
                        <?php if (!empty($it['explanation'])): ?>
                            <div class="mt-1 small"><?= nl2br(e($it['explanation'])) ?></div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>

    <?php if (!$isFinished): ?>
        <div class="d-flex justify-content-between align-items-center mt-4">
            <a href="<?= e(base_url('quiz_view.php?id=' . (int) $quiz['id'])) ?>" class="btn btn-outline-secondary">
                <?= e(t('retry_back_quiz')) ?>
            </a>
            <button type="submit" class="btn btn-primary fw-semibold">
                <i class="fa-solid fa-paper-plane me-1"></i><?= e(t('retry_submit_btn')) ?>
            </button>
        </div>
    <?php endif; ?>
</form>

<?php if (!$isFinished): ?>
<script>
(function() {
    var endpoint = <?= json_encode(base_url('api/retry_check.php')) ?>;
    var autosaveEndpoint = <?= json_encode(base_url('api/retry_autosave.php')) ?>;
    var sesskey = <?= json_encode(csrf_token()) ?>;
    var sessionId = <?= $sessionId ?>;
    var labels = {
        correct: <?= json_encode(t('status_correct'), JSON_UNESCAPED_UNICODE) ?>,
        partial: <?= json_encode(t('status_partial'), JSON_UNESCAPED_UNICODE) ?>,
        incorrect: <?= json_encode(t('status_incorrect'), JSON_UNESCAPED_UNICODE) ?>,
        unanswered: <?= json_encode(t('status_unanswered'), JSON_UNESCAPED_UNICODE) ?>,
        correctPrefix: <?= json_encode(t('correct_answer_is'), JSON_UNESCAPED_UNICODE) ?>
    };

    var formEl = document.getElementById('retryPracticeForm');
    var pendingChanges = {};
    var saveTimer = null;

    function esc(s) {
        return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function collectSelected(qid) {
        var selected = [];
        document.querySelectorAll('.retry-choice-input[data-qid="' + qid + '"]:checked').forEach(function(inp) {
            selected.push(parseInt(inp.value, 10));
        });
        return selected;
    }

    function flushAutosave(useKeepalive) {
        if (saveTimer) {
            window.clearTimeout(saveTimer);
            saveTimer = null;
        }
        if (Object.keys(pendingChanges).length === 0) return;

        var payloadChanges = pendingChanges;
        pendingChanges = {};

        fetch(autosaveEndpoint, {
            method: 'POST',
            keepalive: Boolean(useKeepalive),
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': sesskey },
            body: JSON.stringify({ session_id: sessionId, sesskey: sesskey, changes: payloadChanges })
        }).catch(function() {
            Object.keys(payloadChanges).forEach(function(k) {
                if (!Object.prototype.hasOwnProperty.call(pendingChanges, k)) {
                    pendingChanges[k] = payloadChanges[k];
                }
            });
        });
    }

    function queueAutosave(qid) {
        pendingChanges[qid] = { selected: collectSelected(qid) };
        if (saveTimer) {
            window.clearTimeout(saveTimer);
        }
        saveTimer = window.setTimeout(function() {
            flushAutosave(false);
        }, 250);
    }

    document.querySelectorAll('.retry-choice-input').forEach(function(inp) {
        inp.addEventListener('change', function() {
            queueAutosave(inp.dataset.qid);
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

    document.querySelectorAll('.retry-check-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var qid = btn.dataset.qid;
            delete pendingChanges[qid];
            var selected = collectSelected(qid);

            btn.disabled = true;
            fetch(endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': sesskey },
                body: JSON.stringify({ session_id: sessionId, question_id: parseInt(qid, 10), selected: selected, sesskey: sesskey })
            })
            .then(function(r) { return r.json(); })
            .then(function(res) {
                btn.disabled = false;
                if (!res || !res.ok) return;
                var st = res.state;
                var badgeWrap = document.getElementById('retry-badge-' + qid);
                if (badgeWrap) {
                    var cls = st === 'correct' ? 'bg-success text-white' : (st === 'partial' ? 'bg-warning text-dark' : 'bg-danger text-white');
                    badgeWrap.innerHTML = '<span class="badge ' + cls + '">' + esc(labels[st] || st) + '</span>';
                }
                var out = document.getElementById('retry-outcome-' + qid);
                if (out) {
                    out.classList.remove('d-none', 'is-correct', 'is-partial', 'is-incorrect');
                    out.classList.add(st === 'correct' ? 'is-correct' : (st === 'partial' ? 'is-partial' : 'is-incorrect'));
                    var html = '<div><strong>' + esc(labels.correctPrefix) + '</strong> ' + esc((res.correct_answers || []).join('; ')) + '</div>';
                    if (res.explanation) {
                        html += '<div class="mt-1 small">' + esc(res.explanation) + '</div>';
                    }
                    out.innerHTML = html;
                }
            })
            .catch(function() { btn.disabled = false; });
        });
    });
})();
</script>
<?php endif; ?>

<?php require dirname(__DIR__) . '/app/views/layouts/footer.php'; ?>
