/**
 * MoodLAP Active Study Time Heartbeat Tracker
 * Faithful port of Hieu-NM17/moodle public/local/calculatestudytime/amd/src/tracker.js
 *
 * Pauses counting when:
 * - User is on a studytimer Break (Break Lock Overlay visible or status pill is-break)
 * - Browser tab is hidden / switched away (Page Visibility API)
 * - User is idle for more than idleTimeoutSeconds (default 60s)
 */
(function () {
    'use strict';

    var config = window.MOODLAP_TRACKER_CONFIG;
    if (!config || !config.endpoint) {
        return;
    }

    var heartbeatInterval = Math.max(5, Number(config.heartbeatInterval) || 30);
    var idleTimeoutMs = Math.max(5, Number(config.idleTimeoutSeconds) || 60) * 1000;
    var quizId = Number(config.quizId) || 0;

    function isOnBreak() {
        var breakOverlay = document.getElementById('local-studytimer-break-overlay');
        if (breakOverlay && !breakOverlay.classList.contains('d-none')) {
            return true;
        }
        var statusPill = document.getElementById('local-studytimer-status-pill');
        if (statusPill && statusPill.classList.contains('is-break')) {
            return true;
        }
        return false;
    }

    function isTabHidden() {
        return document.visibilityState !== 'visible' || Boolean(document.hidden);
    }

    var lastTick = Date.now();
    var lastActivity = Date.now();
    var accumulatedSeconds = 0;
    var inFlight = false;

    function isIdle(now) {
        return (now - lastActivity) > idleTimeoutMs;
    }

    function shouldTrack(now) {
        return !isTabHidden() && !isOnBreak() && !isIdle(now);
    }

    function markActivity() {
        var now = Date.now();
        if (isIdle(now)) {
            lastTick = now;
        }
        lastActivity = now;
    }

    ['mousemove', 'mousedown', 'keydown', 'touchstart', 'scroll', 'wheel', 'click'].forEach(function (ev) {
        document.addEventListener(ev, markActivity, { passive: true });
    });
    window.addEventListener('focus', markActivity);

    function flush(useKeepalive) {
        var secondsToSend = Math.min(120, Math.floor(accumulatedSeconds));
        if (secondsToSend < 1 || (inFlight && !useKeepalive)) {
            return;
        }
        accumulatedSeconds -= secondsToSend;
        if (!useKeepalive) {
            inFlight = true;
        }

        fetch(config.endpoint, {
            method: 'POST',
            keepalive: Boolean(useKeepalive),
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': config.sesskey || ''
            },
            body: JSON.stringify({
                seconds: secondsToSend,
                quiz_id: quizId,
                sesskey: config.sesskey || ''
            })
        })
        .then(function (res) { return res.json(); })
        .then(function () {
            inFlight = false;
        })
        .catch(function () {
            accumulatedSeconds += secondsToSend;
            inFlight = false;
        });
    }

    window.setInterval(function () {
        var now = Date.now();
        if (!shouldTrack(now)) {
            lastTick = now;
            if (accumulatedSeconds >= 1) {
                flush(false);
            }
            return;
        }

        var deltaSeconds = Math.min(120, Math.max(0, (now - lastTick) / 1000));
        lastTick = now;
        accumulatedSeconds += deltaSeconds;

        if (accumulatedSeconds >= heartbeatInterval) {
            flush(false);
        }
    }, 1000);

    document.addEventListener('visibilitychange', function () {
        var now = Date.now();
        if (isTabHidden()) {
            if (!isOnBreak() && !isIdle(now)) {
                var deltaSeconds = Math.min(120, Math.max(0, (now - lastTick) / 1000));
                accumulatedSeconds += deltaSeconds;
            }
            lastTick = now;
            flush(true);
        } else {
            lastTick = now;
            lastActivity = now;
        }
    });

    window.addEventListener('pagehide', function () {
        var now = Date.now();
        if (shouldTrack(now)) {
            var deltaSeconds = Math.min(120, Math.max(0, (now - lastTick) / 1000));
            accumulatedSeconds += deltaSeconds;
        }
        lastTick = now;
        flush(true);
    });
})();
