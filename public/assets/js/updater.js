/**
 * MoodLAP Periodic GitHub Update Checker & Banner UI.
 * Polls api/updater.php every 5 minutes (default) and prompts user to pull when updates exist.
 */
(function () {
    'use strict';

    var cfg = window.MOODLAP_UPDATER_CONFIG;
    if (!cfg || !cfg.endpoint) {
        return;
    }

    var INTERVAL_MS = Number(cfg.intervalMs) || 300000; // 5 minutes
    var LS_LAST_CHECK = 'moodlap_updater_last_check_ts';
    var LS_LAST_DATA = 'moodlap_updater_last_data';
    var SS_DISMISSED = 'moodlap_updater_dismissed_hash';
    var str = cfg.strings || {};

    var bannerEl = null;
    var isPulling = false;
    var isChecking = false;

    function t(key, fallback) {
        return (str && typeof str[key] === 'string') ? str[key] : fallback;
    }

    function escapeHtml(text) {
        var div = document.createElement('div');
        div.textContent = String(text || '');
        return div.innerHTML;
    }

    function readJsonStorage(storage, key) {
        try {
            var raw = storage.getItem(key);
            return raw ? JSON.parse(raw) : null;
        } catch (e) {
            return null;
        }
    }

    function writeStorage(storage, key, value) {
        try {
            storage.setItem(key, value);
        } catch (e) {
            // Ignore quota / privacy mode errors
        }
    }

    function getDismissedHash() {
        try {
            return window.sessionStorage.getItem(SS_DISMISSED) || '';
        } catch (e) {
            return '';
        }
    }

    function dismissHash(hash) {
        writeStorage(window.sessionStorage, SS_DISMISSED, hash || '');
        removeBanner();
    }

    function removeBanner() {
        if (bannerEl && bannerEl.parentNode) {
            bannerEl.parentNode.removeChild(bannerEl);
        }
        bannerEl = null;
    }

    function renderBanner(data) {
        if (!data || !data.ok || !data.has_update) {
            removeBanner();
            return;
        }
        // Do not interrupt active quiz attempts
        if (cfg.isQuizActive) {
            return;
        }
        if (data.remote_hash && getDismissedHash() === data.remote_hash) {
            return;
        }

        if (!bannerEl) {
            bannerEl = document.createElement('div');
            bannerEl.id = 'moodlap-updater-banner';
            bannerEl.className = 'moodlap-updater-banner shadow-lg';
            bannerEl.setAttribute('role', 'status');
            bannerEl.setAttribute('aria-live', 'polite');
            document.body.appendChild(bannerEl);
        }

        var behind = Number(data.behind_count) || 1;
        var commitBadge = '+' + behind + ' ' + t('commits_unit', 'commit');
        var hashLine = (data.local_hash || '?') + ' → ' + (data.remote_hash || '?');
        var msgHtml = data.latest_message
            ? '<div class="moodlap-updater-msg text-truncate" title="' + escapeHtml(data.latest_message) + '">' + escapeHtml(data.latest_message) + '</div>'
            : '';

        var warningHtml = '';
        var canPull = true;
        if (data.dirty) {
            canPull = false;
            warningHtml = '<div class="moodlap-updater-warn"><i class="fa-solid fa-triangle-exclamation me-1"></i>' + escapeHtml(t('err_dirty', 'Có thay đổi cục bộ chưa commit.')) + '</div>';
        } else if (Number(data.ahead_count) > 0) {
            canPull = false;
            warningHtml = '<div class="moodlap-updater-warn"><i class="fa-solid fa-code-branch me-1"></i>' + escapeHtml(t('err_diverged', 'Nhánh local đang có commit chưa push.')) + '</div>';
        }

        bannerEl.innerHTML =
            '<div class="moodlap-updater-header">' +
                '<div class="d-flex align-items-center gap-2">' +
                    '<span class="moodlap-updater-icon"><i class="fa-solid fa-cloud-arrow-down"></i></span>' +
                    '<div>' +
                        '<div class="moodlap-updater-title">' + escapeHtml(t('title', 'Có bản cập nhật mới')) + '</div>' +
                        '<div class="moodlap-updater-meta">' +
                            '<span class="badge bg-primary-subtle text-primary me-1">' + escapeHtml(commitBadge) + '</span>' +
                            '<code>' + escapeHtml(hashLine) + '</code>' +
                        '</div>' +
                    '</div>' +
                '</div>' +
                '<button type="button" class="btn-close btn-sm" data-updater-dismiss aria-label="' + escapeHtml(t('later', 'Để sau')) + '"></button>' +
            '</div>' +
            msgHtml +
            warningHtml +
            '<div class="moodlap-updater-error d-none" data-updater-error></div>' +
            '<div class="moodlap-updater-actions">' +
                '<button type="button" class="btn btn-primary btn-sm flex-grow-1" data-updater-pull' + (canPull ? '' : ' disabled') + '>' +
                    '<i class="fa-solid fa-rotate me-1"></i>' + escapeHtml(t('update_now', 'Cập nhật ngay')) +
                '</button>' +
                '<button type="button" class="btn btn-outline-secondary btn-sm" data-updater-dismiss>' +
                    escapeHtml(t('later', 'Để sau')) +
                '</button>' +
            '</div>';

        var dismissBtns = bannerEl.querySelectorAll('[data-updater-dismiss]');
        dismissBtns.forEach(function (btn) {
            btn.addEventListener('click', function () {
                dismissHash(data.remote_hash || '1');
            });
        });

        var pullBtn = bannerEl.querySelector('[data-updater-pull]');
        if (pullBtn) {
            pullBtn.addEventListener('click', function () {
                triggerPull(pullBtn);
            });
        }
    }

    function showBannerError(message) {
        if (!bannerEl) return;
        var errBox = bannerEl.querySelector('[data-updater-error]');
        if (!errBox) return;
        errBox.textContent = message;
        errBox.classList.remove('d-none');
    }

    function triggerPull(pullBtn) {
        if (isPulling) return;
        isPulling = true;

        var originalHtml = pullBtn.innerHTML;
        pullBtn.disabled = true;
        pullBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>' + escapeHtml(t('updating', 'Đang cập nhật...'));

        var errBox = bannerEl ? bannerEl.querySelector('[data-updater-error]') : null;
        if (errBox) {
            errBox.classList.add('d-none');
        }

        fetch(cfg.endpoint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': cfg.sesskey || ''
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                action: 'pull',
                sesskey: cfg.sesskey || ''
            })
        })
            .then(function (resp) { return resp.json(); })
            .then(function (res) {
                if (res && res.ok) {
                    writeStorage(window.localStorage, LS_LAST_DATA, JSON.stringify({ ok: true, has_update: false }));
                    writeStorage(window.localStorage, LS_LAST_CHECK, String(Date.now()));
                    if (bannerEl) {
                        bannerEl.innerHTML =
                            '<div class="d-flex align-items-center gap-2 text-success fw-semibold">' +
                                '<i class="fa-solid fa-circle-check fa-lg"></i>' +
                                '<span>' + escapeHtml(t('updated_reloading', 'Đã cập nhật thành công! Đang tải lại trang...')) + '</span>' +
                            '</div>';
                    }
                    setTimeout(function () {
                        window.location.reload();
                    }, 1200);
                } else {
                    isPulling = false;
                    pullBtn.disabled = false;
                    pullBtn.innerHTML = originalHtml;
                    var msg = (res && res.error) ? res.error : t('err_pull', 'Không thể cập nhật mã nguồn.');
                    showBannerError(msg);
                }
            })
            .catch(function () {
                isPulling = false;
                pullBtn.disabled = false;
                pullBtn.innerHTML = originalHtml;
                showBannerError(t('err_pull', 'Không thể cập nhật mã nguồn.'));
            });
    }

    function checkForUpdates(forceNetwork) {
        if (isChecking || isPulling) {
            return;
        }
        if (document.hidden && !forceNetwork) {
            return;
        }

        var now = Date.now();
        var lastTs = Number(window.localStorage.getItem(LS_LAST_CHECK) || 0);
        if (!forceNetwork && lastTs > 0 && (now - lastTs) < INTERVAL_MS) {
            var cached = readJsonStorage(window.localStorage, LS_LAST_DATA);
            if (cached) {
                renderBanner(cached);
            }
            return;
        }

        isChecking = true;
        var url = cfg.endpoint + (cfg.endpoint.indexOf('?') === -1 ? '?' : '&') + 'action=check';
        fetch(url, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        })
            .then(function (resp) {
                if (!resp.ok) return null;
                return resp.json();
            })
            .then(function (data) {
                if (!data) return;
                writeStorage(window.localStorage, LS_LAST_CHECK, String(Date.now()));
                writeStorage(window.localStorage, LS_LAST_DATA, JSON.stringify(data));
                renderBanner(data);
            })
            .catch(function () {
                // Fail silently when offline or GitHub is unreachable
            })
            .finally(function () {
                isChecking = false;
            });
    }

    // Listen for updates checked in other open tabs
    window.addEventListener('storage', function (ev) {
        if (ev.key === LS_LAST_DATA && ev.newValue) {
            try {
                renderBanner(JSON.parse(ev.newValue));
            } catch (e) {
                // ignore
            }
        }
    });

    // Initial check shortly after page load (non-blocking)
    setTimeout(function () {
        checkForUpdates(false);
    }, 1500);

    // Periodic check every 5 minutes
    setInterval(function () {
        checkForUpdates(false);
    }, INTERVAL_MS);
})();
