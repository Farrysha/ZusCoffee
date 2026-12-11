/* =====================================================================
   auth.js - the login and registration screens.

   Both forms submit with fetch(), so the page never reloads: errors appear
   in place and a success goes straight to the right dashboard. Each form
   also keeps a normal action="api/..." so it still works with JavaScript
   switched off (the endpoint answers with a redirect instead of JSON).
   ===================================================================== */
(function () {
    'use strict';

    /* ---------------- login ---------------- */
    function wireLogin() {
        var form = document.getElementById('login-form');
        if (!form) { return; }

        var portal = UI.query('portal') === 'staff' ? 'staff' : 'customer';
        applyPortal(portal);

        var reason = UI.query('reason');
        var notices = {
            timeout:        ['warning', 'You were signed out after a period of inactivity.'],
            expired:        ['warning', 'Your session reached its maximum length. Please sign in again.'],
            security:       ['error',   'Your session was ended as a security precaution.'],
            revoked:        ['warning', 'Your session is no longer valid. Please sign in again.'],
            login_required: ['info',    'Please sign in to continue to that page.'],
            logged_out:     ['success', 'You have been signed out.'],
            forgot:         ['info',    'Password reset is not part of this prototype yet - ask the administrator.']
        };
        if (notices[reason]) { UI.flash(notices[reason][0], notices[reason][1]); }
        if (UI.query('registered')) { UI.flash('info', 'Your account is ready. Sign in with your new password.'); }
        if (UI.query('error')) { UI.flash('error', UI.query('error')); }

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            UI.clearFieldErrors(form);

            var values = UI.formData(form);
            var emailError = Rules.checkEmail(values.email);
            if (emailError) { UI.setFieldError('email', emailError); return; }
            if (!values.password) { UI.setFieldError('password', 'Password is required.'); return; }

            values.portal = form.dataset.portal || 'customer';
            values.next = UI.query('next') || '';

            UI.busy(form, true, 'Signing in…');
            ZUS.post('api/login.php', values).then(function (data) {
                UI.busy(form, false);
                if (data.ok) {
                    ZUS.go(data.next);
                    return;
                }
                UI.flash('error', data.error || 'Invalid email or password.');
                UI.setFieldError('email', ' ');
                UI.setFieldError('password', ' ');
            });
        });

        /* Switch between the customer and the staff interface without
           reloading the page (LU4: content changes in realtime).
           NOTE: the links use data-portal-switch, not data-portal - the form
           itself carries data-portal, and a selector that matched both would
           attach this preventDefault handler to the form. */
        document.querySelectorAll('[data-portal-switch]').forEach(function (link) {
            link.addEventListener('click', function (event) {
                event.preventDefault();
                var want = link.getAttribute('data-portal-switch');
                applyPortal(want);
                history.replaceState({}, '', want === 'staff' ? 'login.html?portal=staff' : 'login.html');
                document.getElementById('email').focus();
            });
        });
    }

    /** Swap the copy and the brand panel between the two login interfaces. */
    function applyPortal(portal) {
        var form = document.getElementById('login-form');
        if (!form) { return; }
        form.dataset.portal = portal;

        document.querySelectorAll('[data-when-portal]').forEach(function (el) {
            el.hidden = el.getAttribute('data-when-portal') !== portal;
        });
        document.title = (portal === 'staff' ? 'Workspace login' : 'Member log in') + ' · ZUS Coffee';
    }

    /* ---------------- registration ---------------- */
    function wireRegister() {
        var form = document.getElementById('register-form');
        if (!form) { return; }

        Rules.wireChecklist();
        UI.wirePasswordToggles(form);

        // live "is this email already used" check, without a page reload
        var email = document.getElementById('email');
        var timer;
        if (email) {
            email.addEventListener('input', function () {
                clearTimeout(timer);
                var value = email.value.trim();
                if (Rules.checkEmail(value)) { return; }
                timer = setTimeout(function () {
                    ZUS.get('api/check-email.php', { email: value }).then(function (data) {
                        if (data.ok && data.taken) {
                            UI.setFieldError('email', 'This email is already registered. Try logging in instead.');
                        } else {
                            UI.setFieldError('email', '');
                        }
                    });
                }, 400);
            });
        }

        ['full_name', 'phone'].forEach(function (id) {
            var input = document.getElementById(id);
            if (!input) { return; }
            input.addEventListener('blur', function () {
                var check = id === 'phone' ? Rules.checkPhone : Rules.checkName;
                UI.setFieldError(id, check(input.value));
            });
        });

        var confirm = document.getElementById('password_confirm');
        if (confirm) {
            confirm.addEventListener('input', function () {
                var pwd = document.getElementById('password').value;
                UI.setFieldError('password_confirm', confirm.value === pwd ? '' : 'Passwords do not match.');
            });
        }

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            UI.clearFieldErrors(form);

            var values = UI.formData(form);
            var errors = Rules.checkRegistration(values);
            if (Object.keys(errors).length) {
                UI.showFieldErrors(errors);
                return;
            }

            UI.busy(form, true, 'Creating your account…');
            ZUS.post('api/register.php', values).then(function (data) {
                UI.busy(form, false);
                if (data.ok) {
                    ZUS.go(data.next || 'login.html?registered=1');
                    return;
                }
                UI.showFieldErrors(data.fields || {});
                UI.flash('error', data.error || 'We could not create the account.');
            });
        });
    }

    /* ---------------- email verification ---------------- */
    function wireVerify() {
        var host = document.getElementById('verify-result');
        if (!host) { return; }
        ZUS.get('api/verify.php', { token: UI.query('token') }).then(function (data) {
            host.innerHTML = UI.alertHtml(data.ok ? 'success' : 'error', data.message || '');
            var title = document.getElementById('verify-title');
            if (title) { title.textContent = data.ok ? 'Your email is verified' : 'We could not verify that link'; }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        wireLogin();
        wireRegister();
        wireVerify();
    });
})();
