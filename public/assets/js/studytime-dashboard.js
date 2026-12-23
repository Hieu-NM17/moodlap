/**
 * MoodLAP Interactive SVG Bar Chart for Study Time on Dashboard (/my/)
 * Faithful port of Hieu-NM17/moodle public/local/calculatestudytime/amd/src/dashboard.js
 */
(function () {
    'use strict';

    var summaryCard = document.getElementById('local-cst-summary-card');
    var barChartBody = document.getElementById('local-cst-barchart-body');
    if (!summaryCard || !barChartBody) {
        return;
    }

    var endpoint = summaryCard.getAttribute('data-endpoint') || '';

    function escapeHtml(str) {
        return String(str === null || str === undefined ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function renderBarChart(container, barData) {
        var bars = (barData && barData.bars) || [];
        var width = 680;
        var height = 220;
        var padLeft = 42;
        var padRight = 16;
        var padTop = 18;
        var padBottom = 32;
        var plotW = width - padLeft - padRight;
        var plotH = height - padTop - padBottom;

        var maxMin = 10;
        bars.forEach(function (b) {
            var v = Number(b.minutes) || 0;
            if (v > maxMin) maxMin = v;
        });

        var count = Math.max(1, bars.length);
        var slotW = plotW / count;
        var barW = Math.min(44, Math.max(20, slotW * 0.52));

        var yTicks = [0, 0.5, 1].map(function (ratio) {
            var val = Math.round(maxMin * ratio);
            var y = padTop + plotH - ratio * plotH;
            return '<line x1="' + padLeft + '" y1="' + y + '" x2="' + (width - padRight) + '" y2="' + y + '" stroke="#e2e8f0" stroke-dasharray="3,3"/>' +
                '<text x="' + (padLeft - 8) + '" y="' + (y + 4) + '" text-anchor="end" font-size="11" fill="#64748b">' + val + 'm</text>';
        }).join('');

        var rects = bars.map(function (b, idx) {
            var mins = Number(b.minutes) || 0;
            var barH = mins > 0 ? Math.max(4, (mins / maxMin) * plotH) : 2;
            var x = padLeft + idx * slotW + (slotW - barW) / 2;
            var y = padTop + plotH - barH;
            var fill = mins > 0 ? '#0f6cbf' : '#e2e8f0';
            var labelX = padLeft + idx * slotW + slotW / 2;
            return '<g class="local-cst-bar-item" data-idx="' + idx + '" style="cursor:pointer">' +
                '<rect x="' + (padLeft + idx * slotW).toFixed(1) + '" y="' + padTop + '" width="' + slotW.toFixed(1) + '" height="' + plotH + '" fill="transparent"/>' +
                '<rect x="' + x.toFixed(1) + '" y="' + y.toFixed(1) + '" width="' + barW.toFixed(1) + '" height="' + barH.toFixed(1) + '" rx="6" fill="' + fill + '"/>' +
                '<text x="' + labelX.toFixed(1) + '" y="' + (height - 8) + '" text-anchor="middle" font-size="11.5" fill="#475569">' + escapeHtml(b.label) + '</text>' +
                '</g>';
        }).join('');

        container.innerHTML =
            '<svg viewBox="0 0 ' + width + ' ' + height + '" style="width:100%;height:auto;display:block;" role="img" aria-label="Study time bar chart">' +
            yTicks + rects +
            '</svg>';

        var tooltip = document.getElementById('local-cst-barchart-tooltip');
        container.querySelectorAll('.local-cst-bar-item').forEach(function (item) {
            item.addEventListener('mouseenter', function (e) {
                var b = bars[Number(item.dataset.idx)];
                if (!tooltip || !b) return;
                tooltip.textContent = b.label + ': ' + b.formatted;
                tooltip.classList.remove('d-none');
                var parentRect = container.parentElement.getBoundingClientRect();
                var left = Math.min(Math.max(8, e.clientX - parentRect.left - 35), Math.max(8, parentRect.width - 120));
                var top = Math.max(4, e.clientY - parentRect.top - 34);
                tooltip.style.left = left + 'px';
                tooltip.style.top = top + 'px';
            });
            item.addEventListener('mouseleave', function () {
                if (tooltip) tooltip.classList.add('d-none');
            });
        });
    }

    try {
        var initialBarData = JSON.parse(summaryCard.getAttribute('data-barchart') || '{}');
        renderBarChart(barChartBody, initialBarData);
    } catch (e) {
        renderBarChart(barChartBody, { bars: [] });
    }

    summaryCard.querySelectorAll('.local-cst-period-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var period = btn.getAttribute('data-period') || 'week';
            summaryCard.querySelectorAll('.local-cst-period-btn').forEach(function (b) {
                b.classList.toggle('active', b === btn);
            });
            if (!endpoint) return;
            fetch(endpoint + '?period=' + encodeURIComponent(period), {
                headers: { 'Accept': 'application/json' }
            })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (res && res.barchart) {
                    renderBarChart(barChartBody, res.barchart);
                }
                if (res && res.kpi) {
                    var c = document.getElementById('local-cst-total-colon');
                    var hm = document.getElementById('local-cst-total-hm');
                    if (c && res.kpi.totalallcolon) c.textContent = res.kpi.totalallcolon;
                    if (hm && res.kpi.totalallformatted) hm.textContent = '(' + res.kpi.totalallformatted + ')';
                }
            })
            .catch(function () {});
        });
    });
})();
