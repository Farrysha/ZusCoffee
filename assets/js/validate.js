/* =====================================================================
   validate.js - the form rules, mirrored from includes/validate.php.

   Project requirement 3:
     i.   Full name - alphabet only
     ii.  Email
     iii. Password - 6-8 characters, >= 1 uppercase, >= 1 number,
          >= 1 special character, no spaces, hidden input

   IMPORTANT: this file is for instant feedback only. The PHP copy runs on
   every request and is the one that decides, because JavaScript can be
   switched off and the endpoint can be called with curl.
   ===================================================================== */
window.Rules = (function () {
    'use strict';

    var SPECIALS = "!@#$%^&*()-_=+[]{};:,.?";
    var NAME_RE  = /^[A-Za-z]+(?:[ '\-][A-Za-z]+)*$/;
    var EMAIL_RE = /^[^\s@]+@[^\s@]+\.[A-Za-z]{2,}$/;

    var password = {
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

    function passwordUnmet(value) {
        return Object.keys(password).filter(function (rule) {
            return !password[rule](value);
        });
    }

    function checkName(value) {
        var v = (value || '').trim();
        if (!v)               { return 'Full name is required.'; }
        if (v.length < 3)     { return 'Full name is too short.'; }
        if (!NAME_RE.test(v)) { return 'Letters only, no numbers or symbols.'; }
        return '';
    }

    function checkEmail(value) {
        var v = (value || '').trim();
        if (!v)                { return 'Email address is required.'; }
        if (!EMAIL_RE.test(v)) { return 'Enter a valid email, for example name@example.com.'; }
        return '';
    }

    function checkPassword(value) {
        if (!value)                       { return 'Password is required.'; }
        if (passwordUnmet(value).length)  { return 'Password does not meet all five rules yet.'; }
        return '';
    }

    function checkPhone(value) {
        var v = (value || '').trim();
        if (!v) { return ''; }
        return /^\+?[0-9]{8,15}$/.test(v) ? '' : 'Use 8-15 digits, optionally starting with +.';
    }

    /* Live checklist under a password field - the ticks the marker sees. */
    function wireChecklist(inputId, listId) {
        var input = document.getElementById(inputId || 'password');
        var list  = document.getElementById(listId || 'password-rules');
        if (!input || !list) { return; }

        function paint() {
            var value = input.value;
            var allPass = true;
            list.querySelectorAll('[data-rule]').forEach(function (li) {
                var rule = li.getAttribute('data-rule');
                var pass = password[rule] ? password[rule](value) : true;
                li.classList.toggle('pass', pass && value.length > 0);
                li.classList.toggle('fail', !pass && value.length > 0);
                if (!pass) { allPass = false; }
            });
            if (window.UI) {
                UI.setFieldError(input.id, value.length > 0 && !allPass ? '' : '');
            }
        }
        input.addEventListener('input', paint);
        input.addEventListener('blur', paint);
        paint();
    }

    /* Validate a whole form on the client. Returns a {field: message} map. */
    function checkRegistration(values) {
        var errors = {};
        var m;
        if ((m = checkName(values.full_name)))  { errors.full_name = m; }
        if ((m = checkEmail(values.email)))     { errors.email = m; }
        if ((m = checkPhone(values.phone)))     { errors.phone = m; }
        if ((m = checkPassword(values.password))) { errors.password = m; }
        if (values.password !== values.password_confirm) {
            errors.password_confirm = 'Passwords do not match.';
        }
        if (!values.agree_terms) {
            errors.agree_terms = 'Please accept the terms to create an account.';
        }
        return errors;
    }

    document.addEventListener('DOMContentLoaded', function () { wireChecklist(); });

    return {
        password: password, passwordUnmet: passwordUnmet,
        checkName: checkName, checkEmail: checkEmail,
        checkPassword: checkPassword, checkPhone: checkPhone,
        checkRegistration: checkRegistration, wireChecklist: wireChecklist
    };
})();
