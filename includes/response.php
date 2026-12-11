<?php
/**
 * JSON helpers for the api/ endpoints.
 *
 * The front end is plain HTML + JavaScript; it talks to these endpoints with
 * fetch() and never sees SQL, password hashes or session internals. Every
 * endpoint still runs the same guards as a normal page: session_boot(),
 * require_perm() and the CSRF check.
 */
declare(strict_types=1);

require_once __DIR__ . '/security.php';

/** True when the caller is our JavaScript rather than a plain form post. */
function wants_json(): bool
{
    return str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
        || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
}

function json_out(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_ok(array $data = []): never
{
    json_out(['ok' => true] + $data);
}

/**
 * @param array<string,string> $fields per-field messages for the form
 */
function json_fail(string $message, array $fields = [], int $status = 400): never
{
    json_out(['ok' => false, 'error' => $message, 'fields' => $fields], $status);
}

/** Only POST may change state. */
function require_post(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_fail('This endpoint only accepts POST.', [], 405);
    }
}

/**
 * CSRF for the API.
 *
 * The JavaScript path sends the token in an X-CSRF-Token header (the token
 * comes from api/session.php). The no-JavaScript fallback - a plain <form>
 * post from a static .html page, which cannot carry a PHP-generated token -
 * is accepted only when the browser says the request came from our own
 * origin. Both paths are backed by the SameSite=Lax session cookie.
 */
function api_csrf_guard(): void
{
    $header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if ($header !== '' && !empty($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $header)) {
        return;
    }
    if (csrf_check()) {            // hidden field, for PHP-rendered forms
        return;
    }
    if (!wants_json() && origin_is_ours()) {
        return;                    // no-JS form fallback
    }

    log_auth_event(null, 'csrf_fail', $_SERVER['REQUEST_URI'] ?? '');
    json_fail('Your session expired. Reload the page and try again.', [], 419);
}

/** Compare the Origin (or Referer) header against BASE_URL. */
function origin_is_ours(): bool
{
    $base = parse_url(BASE_URL, PHP_URL_HOST);
    $sent = $_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '';
    if ($sent === '' || $base === null) {
        return false;
    }
    return parse_url($sent, PHP_URL_HOST) === $base;
}

/**
 * Answer a non-JSON form post by bouncing back to the page with a message,
 * so the prototype still works with JavaScript switched off.
 */
function form_fallback_redirect(string $page, array $query): never
{
    redirect($page . (str_contains($page, '?') ? '&' : '?') . http_build_query($query));
}

/** The payload every page needs: who you are and what you may do. */
function session_payload(): array
{
    $role = current_role();
    $user = null;

    if (is_logged_in()) {
        $me = current_user();
        $user = [
            'id'        => (int) $me['user_id'],
            'name'      => $me['full_name'],
            'email'     => $me['email'],
            'role'      => $role,
            'roleLabel' => role_label($role),
            'roleShort' => role_label_short($role),
            'outletId'  => $me['outlet_id'],
            'initials'  => mb_strtoupper(mb_substr((string) $me['full_name'], 0, 2)),
            'idleLeft'  => session_remaining_idle(),
        ];
    }

    return [
        'loggedIn'    => is_logged_in(),
        'role'        => $role,
        'roleLabel'   => role_label($role),
        'user'        => $user,
        'permissions' => permissions_for($role),
        'home'        => role_home($role),
        'csrfToken'   => csrf_token(),
        'baseUrl'     => BASE_URL,
        'idleMax'     => SESSION_IDLE_MAX,
    ];
}
