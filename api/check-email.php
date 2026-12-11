<?php
/**
 * GET api/check-email.php?email=...
 * Live "is this address already registered" check for the registration form.
 * It only ever answers about the address the visitor just typed, which is the
 * same thing the form would tell them on submit.
 */
require __DIR__ . '/_boot.php';

$email = mb_strtolower(clean($_GET['email'] ?? '', 190));

if ($email === '' || validate_email($email) !== null) {
    json_ok(['valid' => false, 'taken' => false]);
}
json_ok(['valid' => true, 'taken' => email_exists($email)]);
