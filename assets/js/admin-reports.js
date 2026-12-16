/* =====================================================================
   admin-reports.js - transaction summary, chart and printable report
   (requirements 5.iv and 5.v). Daily / Weekly / Monthly buttons re-query
   api/admin-report.php and redraw without reloading the page (LU4).
   The chart is drawn with Chart.js (assets/js/chart.umd.js, loaded from our
   own folder because the CSP only allows script-src 'self'). If that file is
   missing, a plain Canvas API chart is drawn instead so the page still works.
   Every server string goes through UI.esc() before it reaches the page.
   ===================================================================== */
(function () {
    'use strict';

    var page = document.querySelector('[data-page="reports"]');
    if (!page) { return; }

    var canvas = document.querySelector('[data-chart]');
    var wrap = document.querySelector('[data-chart-wrap]');
    var hint = document.querySelector('[data-chart-hint]');
    var rangeEl = document.querySelector('[data-report-range]');
    var topBody = document.querySelector('[data-top-body]');
    var txBody = document.querySelector('[data-tx-body]');
    var buttons = document.querySelectorAll('[data-period]');

    var LABEL = { daily: 'last 30 days', weekly: 'last 12 weeks', monthly: 'last 12 months' };
    var current = null;   // last data set, so the chart can redraw on resize
    var hover = -1;
    var geometry = null;  // bar positions for hover hit-testing

    /* ---------- summary cards, tables ---------- */
    function badge(status) {
        var cls = status === 'Completed' ? 'badge--ok'
                : status === 'Pending' ? 'badge--warn' : 'badge--info';
        return '<span class="badge ' + cls + '">' + UI.esc(status) + '</span>';
    }

    function renderTables(data) {
        ['orders', 'revenue', 'average', 'itemsSold'].forEach(function (k) {
            document.querySelector('[data-kpi="' + k + '"]').textContent = data.summary[k];
        });

        topBody.innerHTML = data.top.length
            ? data.top.map(function (t) {
                return '<tr><td>' + UI.esc(t.name) + '</td><td>' + UI.esc(t.qty) +
                       '</td><td>' + UI.esc(t.revenue) + '</td></tr>';
            }).join('')
            : '<tr><td colspan="3" class="cell-empty">No sales in this period.</td></tr>';

        txBody.innerHTML = data.transactions.length
            ? data.transactions.map(function (t) {
                return '<tr>' +
                    '<td><strong>' + UI.esc(t.code) + '</strong></td>' +
                    '<td>' + UI.esc(t.customer) + '</td>' +
                    '<td>' + UI.esc(t.outlet) + '</td>' +
                    '<td>' + badge(t.status) + '</td>' +
                    '<td>' + UI.esc(t.total) + '</td>' +
                    '<td>' + UI.esc(String(t.at).slice(0, 16)) + '</td>' +
                '</tr>';
            }).join('')
            : '<tr><td colspan="6" class="cell-empty">No transactions in this period.</td></tr>';

        rangeEl.textContent = 'Showing the ' + LABEL[data.period] + ' (from ' + data.from + ').';
    }

    /* ---------- bar chart (Canvas API) ---------- */
    function css(name) {
        return getComputedStyle(document.documentElement).getPropertyValue(name).trim();
    }

    function niceMax(v) {
        if (v <= 0) { return 10; }
        var p = Math.pow(10, Math.floor(Math.log10(v)));
        return Math.ceil(v / p * 2) / 2 * p;
    }

    function drawCanvas() {
        if (!current) { return; }
        var series = current.series;
        var n = series.length;
        var w = Math.max(260, wrap.clientWidth);
        var h = w < 480 ? 240 : 300;
        var dpr = window.devicePixelRatio || 1;

        canvas.width = Math.round(w * dpr);
        canvas.height = Math.round(h * dpr);
        canvas.style.width = w + 'px';      // CSSOM is allowed by the CSP; style="" attributes are not
        canvas.style.height = h + 'px';

        var ctx = canvas.getContext('2d');
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        ctx.clearRect(0, 0, w, h);

        var pad = { l: 50, r: 10, t: 12, b: 34 };
        var plotW = w - pad.l - pad.r;
        var plotH = h - pad.t - pad.b;
        var max = niceMax(Math.max.apply(null, series.map(function (s) { return s.revenue; })));

        ctx.font = '12px system-ui, sans-serif';
        ctx.fillStyle = css('--ink-muted');
        ctx.strokeStyle = css('--line');
        ctx.lineWidth = 1;
        ctx.textAlign = 'right';
        ctx.textBaseline = 'middle';

        for (var g = 0; g <= 4; g++) {
            var y = pad.t + plotH - (plotH * g / 4);
            ctx.beginPath();
            ctx.moveTo(pad.l, y);
            ctx.lineTo(w - pad.r, y);
            ctx.stroke();
            ctx.fillText(String(Math.round(max * g / 4)), pad.l - 6, y);
        }

        var slot = plotW / n;
        var barW = Math.max(3, slot * 0.62);
        var labelEvery = Math.ceil(n / Math.max(1, Math.floor(plotW / 52)));
        geometry = { padL: pad.l, slot: slot, n: n };

        ctx.textAlign = 'center';
        ctx.textBaseline = 'top';
        series.forEach(function (s, i) {
            var bh = max > 0 ? (s.revenue / max) * plotH : 0;
            var x = pad.l + i * slot + (slot - barW) / 2;
            ctx.fillStyle = i === hover ? css('--blue-500') : css('--navy-600');
            ctx.fillRect(x, pad.t + plotH - bh, barW, bh);

            if (i % labelEvery === 0) {
                ctx.fillStyle = css('--ink-muted');
                ctx.fillText(s.label, pad.l + i * slot + slot / 2, pad.t + plotH + 8);
            }
        });
    }

    /* ---------- Chart.js version ---------- */
    var chart = null;

    function drawLibrary() {
        var s = current.series;
        var labels = s.map(function (x) { return x.label; });
        var revenue = s.map(function (x) { return x.revenue; });
        var orders = s.map(function (x) { return x.orders; });

        if (chart) {
            chart.data.labels = labels;
            chart.data.datasets[0].data = revenue;
            chart.data.datasets[1].data = orders;
            chart.update();
            return;
        }
        chart = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [
                    { type: 'bar', label: 'Revenue (RM)', data: revenue, yAxisID: 'y',
                      backgroundColor: css('--navy-600'), order: 2 },
                    { type: 'line', label: 'Orders', data: orders, yAxisID: 'y1',
                      borderColor: css('--blue-500'), backgroundColor: css('--blue-500'),
                      tension: 0.25, order: 1 }
                ]
            },
            options: {
                responsive: true,
                interaction: { mode: 'index', intersect: false },
                scales: {
                    y:  { beginAtZero: true, title: { display: true, text: 'Revenue (RM)' } },
                    y1: { beginAtZero: true, position: 'right', grid: { drawOnChartArea: false },
                          ticks: { precision: 0 }, title: { display: true, text: 'Orders' } }
                },
                plugins: { legend: { position: 'bottom' } }
            }
        });
    }

    function draw() {
        if (!current) { return; }
        if (window.Chart) { drawLibrary(); } else { drawCanvas(); }
    }

    function showHint(i) {
        if (window.Chart) {
            hint.textContent = 'Hover or tap a bar for the figures.';
            return;
        }
        if (i < 0 || !current) {
            hint.textContent = 'Hover or tap a bar for the figures.';
            return;
        }
        var s = current.series[i];
        hint.textContent = s.label + ': RM ' + s.revenue.toFixed(2) + ' from ' + s.orders + ' order(s)';
    }

    function indexAt(clientX) {
        if (!geometry) { return -1; }
        var x = clientX - canvas.getBoundingClientRect().left - geometry.padL;
        var i = Math.floor(x / geometry.slot);
        return i >= 0 && i < geometry.n ? i : -1;
    }

    function setHover(i) {
        if (i === hover) { return; }
        hover = i;
        draw();
        showHint(i);
    }

    canvas.addEventListener('mousemove', function (e) { if (!window.Chart) { setHover(indexAt(e.clientX)); } });
    canvas.addEventListener('mouseleave', function () { if (!window.Chart) { setHover(-1); } });
    canvas.addEventListener('click', function (e) { if (!window.Chart) { setHover(indexAt(e.clientX)); } });
    window.addEventListener('resize', function () { if (!window.Chart) { drawCanvas(); } });

    /* ---------- loading + period buttons ---------- */
    function load(period) {
        rangeEl.textContent = 'Loading\u2026';
        ZUS.get('api/admin-report.php', { period: period }).then(function (data) {
            if (!data.ok) {
                rangeEl.textContent = data.error || 'Could not load the report.';
                return;
            }
            current = data;
            hover = -1;
            renderTables(data);
            draw();
            showHint(-1);
            document.querySelector('[data-report-generated]').textContent =
                'Generated ' + new Date().toLocaleString();
        });
    }

    buttons.forEach(function (b) {
        b.addEventListener('click', function () {
            buttons.forEach(function (o) {
                var on = o === b;
                o.setAttribute('aria-pressed', on ? 'true' : 'false');
                o.classList.toggle('btn--primary', on);
                o.classList.toggle('btn--ghost', !on);
            });
            load(b.getAttribute('data-period'));
        });
    });

    document.querySelector('[data-report-print]').addEventListener('click', function () {
        window.print();   // the print stylesheet hides the sidebar and buttons
    });

    load('daily');
})();
