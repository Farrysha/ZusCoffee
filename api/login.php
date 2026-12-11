<?php
/**
 * POST api/login.php   -  FR-01 AC-3.
 * Body: email, password, portal (customer|staff), next (optional)
 */
require __DIR__ . '/_boot.php';

require_post();
api_csrf_guard();

const PORTAL_ROLES = [
    'customer' => ['customer'],
    'staff'    => ['staff', 'admin'],
];
$portal = array_key_exists((string) ($_POST['portal'] ?? ''), PORTAL_ROLES)
    ? (string) $_POST['portal']
    : 'customer';

$result = attempt_login(
    (string) ($_POST['email'] ?? ''),
    (string) ($_POST['password'] ?? ''),
    PORTAL_ROLES[$portal]
);

if (!$result['ok']) {
    if (!wants_json()) {
        form_fallback_redirect('login.html', ['portal' => $portal, 'error' => $result['error']]);
    }
    json_fail($result['error'], [], 401);
}

$next = safe_redirect_target($_POST['next'] ?? null, '');
$dest = $next !== '' ? ltrim($next, '/') : role_home($result['role']);

if (!wants_json()) {
    redirect($dest);
}

json_ok(['next' => $dest, 'session' => session_payload()]);
