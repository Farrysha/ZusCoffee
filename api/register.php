<?php
/**
 * POST api/register.php   -  FR-01 AC-1 and AC-2.
 * The browser validates first for speed; these rules decide.
 */
require __DIR__ . '/_boot.php';

require_post();
api_csrf_guard();

if (is_logged_in()) {
    json_fail('You are already signed in.', [], 409);
}

$result = register_customer($_POST);

if (!$result['ok']) {
    if (!wants_json()) {
        form_fallback_redirect('register.html', ['error' => reset($result['errors']) ?: 'invalid']);
    }
    json_fail('Please correct the highlighted fields.', $result['errors'], 422);
}

$message = REQUIRE_EMAIL_VERIFICATION
    ? 'Account created. Check ' . $result['values']['email'] . ' for the verification link.'
    : 'Account created. You can log in now.';

if (!wants_json()) {
    form_fallback_redirect('login.html', ['registered' => 1]);
}

json_ok([
    'message'  => $message,
    'mailSent' => $result['mail_sent'],
    'next'     => 'login.html?registered=1',
]);
