/* =====================================================================
   api.js - the one place the front end talks to the server.

   Every page is plain HTML; the data arrives from the PHP endpoints in
   api/ as JSON. This module adds the two things every call needs:
     - the CSRF token, read from <meta name="csrf-token"> on a PHP-rendered
       page or from api/session.php on a static .html page;
     - credentials: 'same-origin', so the session cookie travels.
   ===================================================================== */
window.ZUS = (function () {
    'use strict';

    function meta(name, fallback) {
        var el = document.querySelector('meta[name="' + name + '"]');
        return (el && el.getAttribute('content')) || fallback;
    }

    // Works whether the page sits at the root or one folder down.
    var base = meta('base-url', location.pathname.indexOf('/customer/') > -1 ||
                                location.pathname.indexOf('/admin/') > -1 ||
                                location.pathname.indexOf('/staff/') > -1 ? '..' : '.');

    var state = { csrf: meta('csrf-token', ''), session: null };

    function url(path) {
        return base.replace(/\/$/, '') + '/' + path.replace(/^\//, '');
    }

    function request(path, options) {
        options = options || {};
        var headers = { 'Accept': 'application/json', 'X-Requested-With': 'fetch' };
        if (state.csrf) { headers['X-CSRF-Token'] = state.csrf; }

        var init = {
            method: options.method || 'GET',
            credentials: 'same-origin',
            headers: headers
        };

        if (options.body) {
            init.body = new URLSearchParams(options.body).toString();
            headers['Content-Type'] = 'application/x-www-form-urlencoded; charset=UTF-8';
        }

        return fetch(url(path), init).then(function (response) {
            return response.json().catch(function () {
                return { ok: false, error: 'The server returned an unexpected response.' };
            }).then(function (data) {
                // httpStatus, not status: an endpoint may legitimately
                // return a field called "status" in its payload.
                data.httpStatus = response.status;
                if (response.status === 401 || response.status === 403) {
                    data.denied = true;
                }
                return data;
            });
        }).catch(function () {
            return { ok: false, error: 'Could not reach the server. Check your connection.' };
        });
    }

    function get(path, params) {
        var qs = params ? '?' + new URLSearchParams(params).toString() : '';
        return request(path + qs, { method: 'GET' });
    }

    /**
     * POST always carries a CSRF token. A static .html page has no PHP to
     * print one into the markup, so the first POST fetches it from
     * api/session.php; if the token has since expired the call is retried
     * once with a fresh one.
     */
    function post(path, body) {
        return ensureToken().then(function () {
            return request(path, { method: 'POST', body: body || {} });
        }).then(function (data) {
            if (data.httpStatus === 419) {
                return session(true).then(function () {
                    return request(path, { method: 'POST', body: body || {} });
                });
            }
            return data;
        });
    }

    function ensureToken() {
        return state.csrf ? Promise.resolve() : session().then(function () {});
    }

    /** Loads (once) who the visitor is and what they may do. */
    function session(force) {
        if (state.session && !force) {
            return Promise.resolve(state.session);
        }
        return get('api/session.php').then(function (data) {
            if (data.ok) {
                state.session = data;
                state.csrf = data.csrfToken || state.csrf;
            }
            return data;
        });
    }

    function can(permission) {
        return !!(state.session && state.session.permissions &&
                  state.session.permissions.indexOf(permission) > -1);
    }

    function go(path) { location.href = url(path); }

    return {
        url: url, get: get, post: post, session: session, can: can, go: go,
        state: state
    };
})();
