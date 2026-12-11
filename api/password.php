<?php
/**
 * POST api/password.php - change own password.
 * On success every other session of this account is revoked.
 */
require __DIR__ . '/_boot.php';
require_perm('profile.edit');
require_post();
api_csrf_guard();

$result = change_password(
    (int) current_user_id(),
    (string) ($_POST['current_password'] ?? ''),
    (string) ($_POST['password'] ?? ''),
    (string) ($_POST['password_confirm'] ?? '')
);

if (!$result['ok']) {
    json_fail(reset($result['errors']) ?: 'Password could not be changed.', $result['errors'], 422);
}

json_ok(['message' => 'Password changed. Other devices signed in to this account were signed out.']);
