<?php
/**
 * POST api/logout.php   -  FR-01 AC-5.
 * Revokes the server-side session row, clears $_SESSION and expires the
 * cookie, so the protected pages are unreachable until the next login.
 */
require __DIR__ . '/_boot.php';

require_post();
api_csrf_guard();

logout_current_user();
session_boot();                 // fresh anonymous session

if (!wants_json()) {
    redirect('login.html?reason=logged_out');
}
json_ok(['next' => 'login.html?reason=logged_out']);
