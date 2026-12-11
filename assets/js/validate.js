/* =====================================================================
   Client-side form behaviour for the account module.
   Rubric: Interactivity & Navigation (LU4) - HTML DOM form validation,
   content changing without a page refresh. No library is used here.

   IMPORTANT: this file is a convenience only. includes/validate.php runs
   the same rules on the server and is the authority, because JavaScript
   can be disabled or the POST can be replayed with curl.
   ===================================================================== */
(function () {
    'use strict';

    var SPECIALS = "!@#$%^&*()-_=+[]{};:,.?";

    var RULES = {
        length:    function (v) { return v.length >= 6 && v.length <= 8; },
        uppercase: function (v) { return /[A-Z]/.test(v); },
        numeric:   function (v) { return /[0-9]/.test(v); },
        special:   function (v) {
            for (var i = 0; i < v.length; i++) {
                if (SPECIALS.indexOf(v.charAt(i)) !== -1) { return true; }
            }
            return false;
        },
        nospace:   function (v) { return v.length > 0 && !/\s/.test(v); }
    };

    var NAME_RE  = /^[A-Za-z]+(?:[ '\-][A-Za-z]+)*$/;
    var EMAIL_RE = /^[^\s@]+@[^\s@]+\.[A-Za-z]{2,}$/;

    /* ---------- show / hide password (requirement 3.iii: hidden by default) ---------- */
    function wirePasswordToggles() {
        var toggles = document.querySelectorAll('[data-toggle-password]');
        Array.prototype.forEach.call(toggles, function (btn) {
            btn.addEventListener('click', function () {
                var input = document.getElementById(btn.getAttribute('data-toggle-password'));
                if (!input) { return; }
                var reveal = input.type === 'password';
                input.type = reveal ? 'text' : 'password';
                btn.setAttribute('aria-pressed', reveal ? 'true' : 'false');
                btn.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');

                var show = btn.querySelector('[data-eye="show"]');
                var hide = btn.querySelector('[data-eye="hide"]');
                if (show && hide) {
                    show.hidden = reveal;
                    hide.hidden = !reveal;
                } else {
                    btn.textContent = reveal ? 'Hide' : 'Show';   // text fallback
                }
                input.focus();
            });
        });
    }

    /* ---------- mark the input shell when a field is invalid ---------- */
    function markShell(input, invalid) {
        var shell = input.closest ? input.closest('.input-shell') : null;
        if (shell) { shell.classList.toggle('input-shell--invalid', !!invalid); }
    }

    /* ---------- workspace sidebar drawer (staff / admin, small screens) ---------- */
    function wireSidebar() {
        var btn = document.querySelector('[data-sidebar-toggle]');
        var shell = document.getElementById('workspace');
        if (!btn || !shell) { return; }

        function setOpen(open) {
            shell.classList.toggle('is-open', open);
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        btn.addEventListener('click', function () {
            setOpen(!shell.classList.contains('is-open'));
        });
        shell.addEventListener('click', function (event) {
            // tapping the dimmed backdrop (the shell itself) closes the drawer
            if (event.target === shell) { setOpen(false); }
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') { setOpen(false); }
        });
    }

    /* ---------- live checklist under the password field ---------- */
    function wirePasswordChecklist() {
        var input = document.getElementById('password');
        var list  = document.getElementById('password-rules');
        if (!input || !list) { return; }

        function paint() {
            var value = input.value;
            var allPass = true;
            Array.prototype.forEach.call(list.querySelectorAll('[data-rule]'), function (li) {
                var rule = li.getAttribute('data-rule');
                var pass = RULES[rule] ? RULES[rule](value) : true;
                li.classList.toggle('pass', pass && value.length > 0);
                li.classList.toggle('fail', !pass && value.length > 0);
                if (!pass) { allPass = false; }
            });
            input.setAttribute('aria-invalid', (value.length > 0 && !allPass) ? 'true' : 'false');
            markShell(input, value.length > 0 && !allPass);
        }

        input.addEventListener('input', paint);
        input.addEventListener('blur', paint);
        paint();
    }

    /* ---------- inline field messages ---------- */
    function setError(input, message) {
        var slot = document.querySelector('[data-error-for="' + input.id + '"]');
        if (slot) { slot.textContent = message || ''; }
        input.setAttribute('aria-invalid', message ? 'true' : 'false');
        markShell(input, message);
        return !message;
    }

    function checkName(input) {
        var v = input.value.trim();
        if (!v)                 { return setError(input, 'Full name is required.'); }
        if (v.length < 3)       { return setError(input, 'Full name is too short.'); }
        if (!NAME_RE.test(v))   { return setError(input, 'Letters only, no numbers or symbols.'); }
        return setError(input, '');
    }

    function checkEmail(input) {
        var v = input.value.trim();
        if (!v)                 { return setError(input, 'Email address is required.'); }
        if (!EMAIL_RE.test(v))  { return setError(input, 'Enter a valid email, e.g. name@example.com.'); }
        return setError(input, '');
    }

    function checkPassword(input) {
        var v = input.value, unmet = [];
        Object.keys(RULES).forEach(function (r) { if (!RULES[r](v)) { unmet.push(r); } });
        if (!v)            { return setError(input, 'Password is required.'); }
        if (unmet.length)  { return setError(input, 'Password does not meet all five rules yet.'); }
        return setError(input, '');
    }

    function checkConfirm(input, passwordInput) {
        if (input.value !== passwordInput.value) {
            return setError(input, 'Passwords do not match.');
        }
        return setError(input, '');
    }

    /* ---------- registration form ---------- */
    function wireRegistrationForm() {
        var form = document.getElementById('register-form');
        if (!form) { return; }

        var name    = document.getElementById('full_name');
        var email   = document.getElementById('email');
        var pwd     = document.getElementById('password');
        var confirm = document.getElementById('password_confirm');

        [[name, checkName], [email, checkEmail], [pwd, checkPassword]].forEach(function (pair) {
            if (pair[0]) { pair[0].addEventListener('blur', function () { pair[1](pair[0]); }); }
        });
        if (confirm && pwd) {
            confirm.addEventListener('input', function () { checkConfirm(confirm, pwd); });
        }

        form.addEventListener('submit', function (event) {
            var ok = true;
            if (name)    { ok = checkName(name) && ok; }
            if (email)   { ok = checkEmail(email) && ok; }
            if (pwd)     { ok = checkPassword(pwd) && ok; }
            if (confirm && pwd) { ok = checkConfirm(confirm, pwd) && ok; }

            var terms = document.getElementById('agree_terms');
            if (terms && !terms.checked) {
                var slot = document.querySelector('[data-error-for="agree_terms"]');
                if (slot) { slot.textContent = 'Please accept the terms.'; }
                terms.focus();
                ok = false;
            }

            if (!ok) {
                event.preventDefault();
                var firstBad = form.querySelector('[aria-invalid="true"]');
                if (firstBad) { firstBad.focus(); }
                return;
            }
            lockSubmit(form);
        });
    }

    /* ---------- login form ---------- */
    function wireLoginForm() {
        var form = document.getElementById('login-form');
        if (!form) { return; }
        var email = document.getElementById('email');
        form.addEventListener('submit', function (event) {
            if (email && !checkEmail(email)) {
                event.preventDefault();
                email.focus();
                return;
            }
            lockSubmit(form);
        });
    }

    /* Stop a double submit creating two accounts / two requests. */
    function lockSubmit(form) {
        var btn = form.querySelector('button[type="submit"]');
        if (!btn) { return; }
        btn.disabled = true;
        btn.dataset.originalText = btn.textContent;
        btn.textContent = 'Please wait…';
        window.setTimeout(function () {       // re-enable if the POST fails
            btn.disabled = false;
            btn.textContent = btn.dataset.originalText;
        }, 8000);
    }

    /* ---------- idle-session countdown (sessions are also enforced server-side) ---------- */
    function wireSessionCountdown() {
        var box = document.getElementById('session-countdown');
        if (!box) { return; }
        var remaining = parseInt(box.getAttribute('data-remaining'), 10);
        if (isNaN(remaining)) { return; }

        window.setInterval(function () {
            remaining -= 1;
            if (remaining <= 0) {
                box.textContent = 'Session expired - reloading…';
                window.location.reload();
                return;
            }
            var m = Math.floor(remaining / 60), s = remaining % 60;
            box.textContent = m + 'm ' + (s < 10 ? '0' : '') + s + 's';
        }, 1000);
    }

    document.addEventListener('DOMContentLoaded', function () {
        wirePasswordToggles();
        wireSidebar();
        wirePasswordChecklist();
        wireRegistrationForm();
        wireLoginForm();
        wireSessionCountdown();
    });
})();
