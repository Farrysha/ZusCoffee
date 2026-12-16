/* =====================================================================
   ui.js - shared interface behaviour, no library.
     - escaping helper used by every list that renders server data
     - toasts and inline alerts
     - show/hide password
     - workspace sidebar drawer
     - logout buttons
     - storefront header on the static .html pages
   ===================================================================== */
(function () {
    'use strict';

    /* ---------- escape before putting any value in the DOM ----------
       Server data is escaped again here, so a name like
       <img src=x onerror=...> can never execute (XSS, requirement 7.i). */
    function esc(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    /* ---------- messages ---------- */
    var ICONS = {
        success: '<path d="M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Z"/><path d="m8.2 12.3 2.6 2.6 5-5.2"/>',
        error:   '<path d="M12 4 2.8 20h18.4Z"/><path d="M12 10v4"/>',
        warning: '<path d="M12 4 2.8 20h18.4Z"/><path d="M12 10v4"/>',
        info:    '<path d="M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Z"/><path d="M12 11v5"/>'
    };

    function alertHtml(type, message) {
        return '<div class="alert alert--' + type + '" role="' + (type === 'error' ? 'alert' : 'status') + '">' +
            '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" ' +
            'stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
            (ICONS[type] || ICONS.info) + '</svg><span>' + esc(message) + '</span></div>';
    }

    /** Put a message at the top of the page's flash area. */
    function flash(type, message) {
        var host = document.querySelector('[data-flash]') || document.body;
        var box = document.createElement('div');
        box.innerHTML = alertHtml(type, message);
        host.insertBefore(box.firstChild, host.firstChild);
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    /** Short-lived message near the control the user just used. */
    function toast(type, message) {
        var old = document.querySelector('.zus-toast');
        if (old) { old.remove(); }
        var el = document.createElement('div');
        el.className = 'zus-toast zus-toast--' + type;
        el.setAttribute('role', 'status');
        el.textContent = message;
        document.body.appendChild(el);
        setTimeout(function () { el.classList.add('is-out'); }, 3200);
        setTimeout(function () { el.remove(); }, 3600);
    }

    /* ---------- forms ---------- */
    function setFieldError(name, message) {
        var slot = document.querySelector('[data-error-for="' + name + '"]');
        if (slot) { slot.textContent = message || ''; }
        var input = document.getElementById(name);
        if (input) {
            input.setAttribute('aria-invalid', message ? 'true' : 'false');
            var shell = input.closest('.input-shell');
            if (shell) { shell.classList.toggle('input-shell--invalid', !!message); }
        }
    }

    function clearFieldErrors(form) {
        form.querySelectorAll('[data-error-for]').forEach(function (slot) {
            setFieldError(slot.getAttribute('data-error-for'), '');
        });
    }

    function showFieldErrors(fields) {
        Object.keys(fields || {}).forEach(function (name) {
            setFieldError(name, fields[name]);
        });
        var first = document.querySelector('[aria-invalid="true"]');
        if (first) { first.focus(); }
    }

    function busy(form, on, label) {
        var btn = form.querySelector('button[type="submit"]');
        if (!btn) { return; }
        if (on) {
            btn.dataset.label = btn.innerHTML;
            btn.disabled = true;
            btn.textContent = label || 'Please wait…';
        } else {
            btn.disabled = false;
            if (btn.dataset.label) { btn.innerHTML = btn.dataset.label; }
        }
    }

    function formData(form) {
        var out = {};
        new FormData(form).forEach(function (value, key) { out[key] = value; });
        return out;
    }

    /* ---------- password reveal ---------- */
    function wirePasswordToggles(scope) {
        (scope || document).querySelectorAll('[data-toggle-password]').forEach(function (btn) {
            if (btn.dataset.wired) { return; }
            btn.dataset.wired = '1';
            btn.addEventListener('click', function () {
                var input = document.getElementById(btn.getAttribute('data-toggle-password'));
                if (!input) { return; }
                var reveal = input.type === 'password';
                input.type = reveal ? 'text' : 'password';
                btn.setAttribute('aria-pressed', reveal ? 'true' : 'false');
                btn.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
                var show = btn.querySelector('[data-eye="show"]');
                var hide = btn.querySelector('[data-eye="hide"]');
                if (show && hide) { show.hidden = reveal; hide.hidden = !reveal; }
                input.focus();
            });
        });
    }

    /* ---------- workspace drawer ---------- */
    function wireSidebar() {
        var btn = document.querySelector('[data-sidebar-toggle]');
        var shell = document.getElementById('workspace');
        if (!btn || !shell) { return; }
        function setOpen(open) {
            shell.classList.toggle('is-open', open);
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        btn.addEventListener('click', function () { setOpen(!shell.classList.contains('is-open')); });
        shell.addEventListener('click', function (e) { if (e.target === shell) { setOpen(false); } });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { setOpen(false); } });
    }

    /* ---------- logout ---------- */
    function wireLogout() {
        document.querySelectorAll('[data-logout]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (!window.confirm('Log out of your account?')) {
                    return;
                }
                ZUS.post('api/logout.php').then(function (data) {
                    ZUS.go(data.next || 'login.html?reason=logged_out');
                });
            });
        });
    }

    /* ---------- header on the static pages ----------
       index.html, menu.html and friends are plain HTML with no PHP, so the
       account box is filled in from api/session.php. */
    function renderGuestHeader(session) {
        var host = document.querySelector('[data-account-box]');
        if (!host) { return; }

        if (session.loggedIn) {
            host.innerHTML =
                '<span class="user-menu">' +
                  '<span class="avatar" aria-hidden="true">' + esc(session.user.initials) + '</span>' +
                  '<span><span class="user-menu__name">' + esc(session.user.name) + '</span><br>' +
                  '<span class="chip chip--' + esc(session.role) + '">' + esc(session.roleLabel) + '</span></span>' +
                '</span>' +
                '<a class="btn btn--ghost btn--sm" href="' + ZUS.url(session.home) + '">My dashboard</a>' +
                '<button type="button" class="btn btn--quiet btn--sm" data-logout>Log out</button>';
            wireLogout();
        } else {
            host.innerHTML =
                '<span class="chip chip--guest">Guest</span>' +
                '<a class="btn btn--ghost btn--sm" href="' + ZUS.url('login.html') + '">Log in</a>' +
                '<a class="btn btn--primary btn--sm" href="' + ZUS.url('register.html') + '">Register</a>';
        }

        // Links that only make sense for certain roles.
        // account.register is public, so a "register" banner cannot use it
        // to mean "guests only". data-guest-only follows the login itself.
        document.querySelectorAll('[data-needs-perm]').forEach(function (el) {
            el.hidden = !ZUS.can(el.getAttribute('data-needs-perm'));
        });
        document.querySelectorAll('[data-guest-only]').forEach(function (el) {
            if (session.loggedIn) { el.remove(); }
        });
    }

    /* ---------- formatting, used by every list ---------- */
    function cap(s) { return (s || '').charAt(0).toUpperCase() + (s || '').slice(1); }

    function monthYear(iso) {
        var d = new Date(String(iso || '').replace(' ', 'T'));
        return isNaN(d) ? '-' : d.toLocaleDateString('en-GB', { month: 'short', year: 'numeric' });
    }

    function dateTime(iso) {
        var d = new Date(String(iso || '').replace(' ', 'T'));
        return isNaN(d) ? '-' : d.toLocaleDateString('en-GB', {
            day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit'
        });
    }

    window.Fmt = { cap: cap, monthYear: monthYear, dateTime: dateTime };

    /* ---------- query string helper ---------- */
    function query(name) {
        return new URLSearchParams(location.search).get(name) || '';
    }

    window.UI = {
        esc: esc, flash: flash, toast: toast, alertHtml: alertHtml,
        setFieldError: setFieldError, clearFieldErrors: clearFieldErrors,
        showFieldErrors: showFieldErrors, busy: busy, formData: formData,
        wirePasswordToggles: wirePasswordToggles, wireLogout: wireLogout,
        renderGuestHeader: renderGuestHeader, query: query
    };

    document.addEventListener('DOMContentLoaded', function () {
        wirePasswordToggles();
        wireSidebar();
        wireLogout();

        if (document.querySelector('[data-account-box]')) {
            ZUS.session().then(renderGuestHeader);
        }
    });
})();
