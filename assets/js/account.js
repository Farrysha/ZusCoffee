/* =====================================================================
   account.js - customer pages (dashboard, orders, profile).
   Content arrives from api/account.php and api/session.php, so the HTML
   files stay static and readable.
   ===================================================================== */
(function () {
    'use strict';

    function fillAccount() {
        var page = document.querySelector('[data-page="account"]');
        if (!page) { return; }

        ZUS.get('api/account.php').then(function (data) {
            if (!data.ok) { return; }
            var a = data.account;

            set('[data-field="firstName"]', (a.fullName || '').split(' ')[0]);
            set('[data-field="fullName"]', a.fullName);
            set('[data-field="email"]', a.email);
            set('[data-field="phone"]', a.phone || 'Not added');
            set('[data-field="status"]', cap(a.status));
            set('[data-field="memberSince"]', monthYear(a.createdAt));
            set('[data-field="lastLogin"]', a.lastLogin ? dateTime(a.lastLogin) : 'This is your first visit');

            var chip = document.querySelector('[data-field="roleChip"]');
            if (chip) {
                chip.className = 'chip chip--' + a.role;
                chip.textContent = a.roleLabel;
            }

            // profile form, when this page has one
            setValue('full_name', a.fullName);
            setValue('phone', a.phone || '');
            setValue('email', a.email);
        });

        // permission list, straight from the matrix
        ZUS.session().then(function (session) {
            var list = document.querySelector('[data-permissions]');
            if (!list || !session.permissions) { return; }
            list.innerHTML = session.permissions.map(function (p) {
                return '<li>' + UI.esc(p) + '</li>';
            }).join('');
        });
    }

    /* Idle countdown. The browser only displays it - includes/session.php
       is what actually ends the session. */
    function countdown() {
        var box = document.getElementById('session-countdown');
        if (!box) { return; }
        var left = parseInt(box.getAttribute('data-remaining'), 10);
        if (isNaN(left)) { return; }

        function paint() {
            if (left <= 0) {
                box.textContent = 'expired';
                ZUS.go('login.html?reason=timeout');
                return;
            }
            var m = Math.floor(left / 60), s = left % 60;
            box.textContent = m + 'm ' + (s < 10 ? '0' : '') + s + 's';
            left -= 1;
        }
        paint();
        setInterval(paint, 1000);
    }

    /* Profile and password forms */
    function wireProfileForms() {
        var profile = document.getElementById('profile-form');
        if (profile) {
            profile.addEventListener('submit', function (event) {
                event.preventDefault();
                UI.clearFieldErrors(profile);
                var values = UI.formData(profile);

                var errors = {};
                var m;
                if ((m = Rules.checkName(values.full_name))) { errors.full_name = m; }
                if ((m = Rules.checkPhone(values.phone)))    { errors.phone = m; }
                if (Object.keys(errors).length) { UI.showFieldErrors(errors); return; }

                UI.busy(profile, true, 'Saving…');
                ZUS.post('api/account.php', values).then(function (data) {
                    UI.busy(profile, false);
                    if (data.ok) {
                        UI.toast('success', data.message);
                        document.querySelectorAll('.user-menu__name').forEach(function (el) {
                            el.textContent = data.account.fullName;
                        });
                        return;
                    }
                    UI.showFieldErrors(data.fields || {});
                    UI.flash('error', data.error || 'Could not save your details.');
                });
            });
        }

        var password = document.getElementById('password-form');
        if (password) {
            Rules.wireChecklist('password', 'password-rules');
            password.addEventListener('submit', function (event) {
                event.preventDefault();
                UI.clearFieldErrors(password);
                var values = UI.formData(password);

                var pwdError = Rules.checkPassword(values.password);
                if (pwdError) { UI.setFieldError('password', pwdError); return; }
                if (values.password !== values.password_confirm) {
                    UI.setFieldError('password_confirm', 'Passwords do not match.');
                    return;
                }

                UI.busy(password, true, 'Changing…');
                ZUS.post('api/password.php', values).then(function (data) {
                    UI.busy(password, false);
                    if (data.ok) {
                        password.reset();
                        UI.flash('success', data.message);
                        return;
                    }
                    UI.showFieldErrors(data.fields || {});
                    UI.flash('error', data.error || 'Could not change the password.');
                });
            });
        }
    }

    /* Order history filter pills - FR-07 owner replaces the data source */
    function wireOrderFilters() {
        document.querySelectorAll('[data-order-filter]').forEach(function (pill) {
            pill.addEventListener('click', function (event) {
                event.preventDefault();
                document.querySelectorAll('[data-order-filter]').forEach(function (p) {
                    p.removeAttribute('aria-current');
                });
                pill.setAttribute('aria-current', 'true');
                var want = pill.getAttribute('data-order-filter');
                document.querySelectorAll('[data-order-status]').forEach(function (card) {
                    card.hidden = want !== 'all' && card.getAttribute('data-order-status') !== want;
                });
            });
        });
    }

    /* ---------- small helpers ---------- */
    function set(selector, text) {
        document.querySelectorAll(selector).forEach(function (el) { el.textContent = text; });
    }
    function setValue(id, value) {
        var el = document.getElementById(id);
        if (el && 'value' in el) { el.value = value; }
    }
    var cap = Fmt.cap, monthYear = Fmt.monthYear, dateTime = Fmt.dateTime;

    document.addEventListener('DOMContentLoaded', function () {
        fillAccount();
        countdown();
        wireProfileForms();
        wireOrderFilters();
    });
})();
