/* =====================================================================
   workspace.js - Outlet Staff and Administrator screens.

   This is where the "dynamic web application that changes its content in
   realtime without refreshing the entire webpage" requirement (LU4) is
   most visible: the member table searches, sorts, pages, suspends and
   reactivates without a single page reload, and the dashboard figures and
   access log are fetched as JSON.
   ===================================================================== */
(function () {
    'use strict';

    /* ================= dashboard ================= */
    function dashboard() {
        var page = document.querySelector('[data-page="admin-dashboard"]');
        if (!page) { return; }

        ZUS.get('api/stats.php').then(function (data) {
            if (!data.ok) { return; }

            num('[data-stat="customers"]', data.totals.customer);
            num('[data-stat="staff"]', data.totals.staff);
            num('[data-stat="sessions"]', data.activeSessions);
            num('[data-stat="failed"]', data.failedLogins);
            text('[data-stat="newWeek"]', data.newThisWeek + ' joined in the last 7 days');
            text('[data-stat="admins"]', data.totals.admin + ' administrator account(s)');
            text('[data-stat="failedNote"]',
                data.failedLogins > 10 ? 'Worth a look in the access log' : 'Nothing unusual');

            renderRecent(data.recent);
            renderActivity(data.activity);
        });
    }

    function renderRecent(rows) {
        var body = document.querySelector('[data-recent-body]');
        if (!body) { return; }
        if (!rows.length) {
            body.innerHTML = '<tr><td colspan="5" class="cell-empty">No accounts yet.</td></tr>';
            return;
        }
        body.innerHTML = rows.map(function (r) {
            return '<tr>' +
                '<td><strong>' + UI.esc(r.name) + '</strong></td>' +
                '<td>' + UI.esc(r.email) + '</td>' +
                '<td><span class="chip chip--' + UI.esc(r.role) + '">' + UI.esc(r.roleShort) + '</span></td>' +
                '<td>' + statusBadge(r.status) + '</td>' +
                '<td>' + UI.esc(Fmt.dateTime(r.createdAt)) + '</td>' +
            '</tr>';
        }).join('');
    }

    function renderActivity(rows) {
        var host = document.querySelector('[data-activity]');
        if (!host) { return; }
        if (!rows.length) {
            host.innerHTML = '<p class="muted small">Nothing logged in the last week.</p>';
            return;
        }
        var max = Math.max.apply(null, rows.map(function (r) { return r.total; })) || 1;
        host.innerHTML = rows.map(function (r) {
            var bad = /fail|denied|locked|mismatch/.test(r.event);
            return '<div class="u-mb-08">' +
                '<div class="field-row u-mb-025">' +
                  '<span class="small"><code>' + UI.esc(r.event) + '</code></span>' +
                  '<strong class="small">' + r.total + '</strong>' +
                '</div>' +
                '<progress class="bar' + (bad ? ' bar--err' : '') + '" max="' + max + '" value="' + r.total + '">' +
                  Math.round((r.total / max) * 100) + '%' +
                '</progress>' +
            '</div>';
        }).join('');
    }

    /* ================= members table ================= */
    function members() {
        var page = document.querySelector('[data-page="members"]');
        if (!page) { return; }

        var state = { q: '', role: '', sort: 'newest', page: 1 };
        var body = document.querySelector('[data-members-body]');
        var timer;

        function load() {
            body.innerHTML = '<tr><td colspan="8" class="cell-empty">Loading…</td></tr>';
            ZUS.get('api/members.php', state).then(function (data) {
                if (!data.ok) {
                    body.innerHTML = '<tr><td colspan="8" class="cell-empty">' +
                        UI.esc(data.error || 'Could not load members.') + '</td></tr>';
                    return;
                }
                render(data);
            });
        }

        function render(data) {
            text('[data-members-total]', data.total + ' account(s) found. Read-only, plus suspend and reactivate.');

            if (!data.members.length) {
                body.innerHTML = '<tr><td colspan="8" class="cell-empty">No accounts match this filter.</td></tr>';
            } else {
                body.innerHTML = data.members.map(function (m, i) {
                    var n = (data.page - 1) * 15 + i + 1;
                    return '<tr data-member="' + m.id + '">' +
                        '<td>' + n + '</td>' +
                        '<td><div class="inline-ident">' +
                            '<span class="avatar" aria-hidden="true">' + UI.esc(m.initials) + '</span>' +
                            '<span><strong>' + UI.esc(m.name) + '</strong><br>' +
                            '<span class="small muted">' + UI.esc(m.email) + '</span></span>' +
                        '</div></td>' +
                        '<td><span class="chip chip--' + UI.esc(m.role) + '">' + UI.esc(m.roleShort) + '</span></td>' +
                        '<td data-cell="status">' + statusBadge(m.status) + '</td>' +
                        '<td>' + UI.esc(m.outlet || '-') + '</td>' +
                        '<td>' + UI.esc(m.lastLogin ? Fmt.dateTime(m.lastLogin) : 'never') + '</td>' +
                        '<td>' + UI.esc(Fmt.dateTime(m.createdAt).split(',')[0]) + '</td>' +
                        '<td data-cell="action">' + actionButton(m) + '</td>' +
                    '</tr>';
                }).join('');
            }

            var pager = document.querySelector('[data-members-pager]');
            if (pager) {
                pager.innerHTML = data.pages > 1
                    ? (data.page > 1 ? '<button type="button" class="btn btn--ghost btn--sm" data-page="' + (data.page - 1) + '">Previous</button>' : '') +
                      '<span class="muted">Page ' + data.page + ' of ' + data.pages + '</span>' +
                      (data.page < data.pages ? '<button type="button" class="btn btn--ghost btn--sm" data-page="' + (data.page + 1) + '">Next</button>' : '')
                    : '';
            }
        }

        function actionButton(m) {
            if (!m.canSuspend) { return '<span class="muted">&mdash;</span>'; }
            return m.status === 'suspended'
                ? '<button type="button" class="btn btn--ghost btn--sm" data-action="activate">Reactivate</button>'
                : '<button type="button" class="btn btn--danger-soft btn--sm" data-action="suspend">Suspend</button>';
        }

        /* search as you type - no page reload (LU4) */
        var search = document.getElementById('member-search');
        if (search) {
            search.addEventListener('input', function () {
                clearTimeout(timer);
                timer = setTimeout(function () {
                    state.q = search.value.trim();
                    state.page = 1;
                    load();
                }, 300);
            });
        }

        var sort = document.getElementById('member-sort');
        if (sort) {
            sort.addEventListener('change', function () {
                state.sort = sort.value;
                state.page = 1;
                load();
            });
        }

        document.querySelectorAll('[data-role-filter]').forEach(function (pill) {
            pill.addEventListener('click', function (event) {
                event.preventDefault();
                document.querySelectorAll('[data-role-filter]').forEach(function (p) { p.removeAttribute('aria-current'); });
                pill.setAttribute('aria-current', 'true');
                state.role = pill.getAttribute('data-role-filter');
                state.page = 1;
                load();
            });
        });

        document.addEventListener('click', function (event) {
            var pageBtn = event.target.closest('[data-page]');
            if (pageBtn && pageBtn.closest('[data-members-pager]')) {
                state.page = parseInt(pageBtn.getAttribute('data-page'), 10);
                load();
                return;
            }

            var actionBtn = event.target.closest('[data-action]');
            if (!actionBtn) { return; }
            var row = actionBtn.closest('[data-member]');
            if (!row) { return; }

            var action = actionBtn.getAttribute('data-action');
            actionBtn.disabled = true;
            ZUS.post('api/member-status.php', {
                user_id: row.getAttribute('data-member'),
                action: action
            }).then(function (data) {
                actionBtn.disabled = false;
                if (!data.ok) {
                    UI.toast('error', data.error || 'Could not update that account.');
                    return;
                }
                // update the row in place instead of reloading the page
                row.querySelector('[data-cell="status"]').innerHTML = statusBadge(data.status);
                row.querySelector('[data-cell="action"]').innerHTML = actionButton({
                    canSuspend: true, status: data.status
                });
                UI.toast('success', data.message);
            });
        });

        load();
    }

    /* ================= access log ================= */
    function audit() {
        var page = document.querySelector('[data-page="audit"]');
        if (!page) { return; }

        var body = document.querySelector('[data-audit-body]');
        var select = document.getElementById('audit-event');

        function load(filter) {
            body.innerHTML = '<tr><td colspan="5" class="cell-empty">Loading…</td></tr>';
            ZUS.get('api/audit.php', filter ? { event: filter } : {}).then(function (data) {
                if (!data.ok) { return; }

                if (select && !select.dataset.filled) {
                    select.dataset.filled = '1';
                    select.innerHTML = '<option value="">All events</option>' +
                        data.events.map(function (e) {
                            return '<option value="' + UI.esc(e) + '">' + UI.esc(e) + '</option>';
                        }).join('');
                }

                body.innerHTML = data.entries.length
                    ? data.entries.map(function (r) {
                        return '<tr>' +
                            '<td>' + UI.esc(Fmt.dateTime(r.at)) + '</td>' +
                            '<td><span class="badge ' + eventBadge(r.event) + '">' + UI.esc(r.event) + '</span></td>' +
                            '<td>' + UI.esc(r.name || 'guest / unknown') +
                              (r.role ? ' <span class="chip chip--' + UI.esc(r.role) + '">' + UI.esc(r.role) + '</span>' : '') +
                            '</td>' +
                            '<td class="small">' + UI.esc(r.detail || '') + '</td>' +
                            '<td class="small muted">' + UI.esc(r.ip || '') + '</td>' +
                        '</tr>';
                    }).join('')
                    : '<tr><td colspan="5" class="cell-empty">Nothing logged yet.</td></tr>';
            });
        }

        if (select) {
            select.addEventListener('change', function () { load(select.value); });
        }
        load('');
    }

    /* ================= shared ================= */
    function statusBadge(status) {
        var cls = status === 'active' ? 'badge--ok' : (status === 'pending' ? 'badge--warn' : 'badge--err');
        return '<span class="badge ' + cls + '">' + UI.esc(Fmt.cap(status)) + '</span>';
    }

    function eventBadge(event) {
        if (/denied|fail|locked|mismatch/.test(event)) { return 'badge--err'; }
        if (/login_ok|verified|register/.test(event))  { return 'badge--ok'; }
        if (/suspend|password/.test(event))            { return 'badge--warn'; }
        return 'badge--neutral';
    }

    function num(selector, value) {
        document.querySelectorAll(selector).forEach(function (el) { el.textContent = value; });
    }
    function text(selector, value) { num(selector, value); }

    document.addEventListener('DOMContentLoaded', function () {
        dashboard();
        members();
        audit();
    });
})();
