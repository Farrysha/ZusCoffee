<?php
/**
 * Server-side validation for the registration form.
 *
 * The same rules are mirrored in assets/js/validate.js for instant feedback,
 * but the browser copy is only a convenience - these functions are the ones
 * that decide, because client-side JavaScript can be switched off or bypassed.
 *
 * Rules come straight from the project requirement 3:
 *   i.   Full name  - alphabet (upper, lower or mixed)
 *   ii.  Email
 *   iii. Password   - 6-8 characters, >= 1 uppercase, >= 1 numeric,
 *                     >= 1 special character, no space, masked input
 */
declare(strict_types=1);

require_once __DIR__ . '/security.php';

const PWD_SPECIALS = '!@#$%^&*()-_=+[]{};:,.?';

/**
 * Letters only, with single spaces, hyphens or apostrophes between words so
 * that real Malaysian names still pass: "Nurul Ain", "Abdullah Al-Rashid",
 * "D'Cruz". Digits and other symbols are rejected.
 */
function validate_full_name(string $name): ?string
{
    if ($name === '') {
        return 'Full name is required.';
    }
    if (mb_strlen($name) < 3 || mb_strlen($name) > 100) {
        return 'Full name must be between 3 and 100 characters.';
    }
    if (!preg_match("/^[A-Za-z]+(?:[ '\-][A-Za-z]+)*$/", $name)) {
        return 'Full name may contain letters only (spaces, - and \' are allowed between words).';
    }
    return null;
}

function validate_email(string $email): ?string
{
    if ($email === '') {
        return 'Email address is required.';
    }
    if (mb_strlen($email) > 190) {
        return 'Email address is too long.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'Enter a valid email address, for example name@example.com.';
    }
    return null;
}

function validate_phone(string $phone): ?string
{
    if ($phone === '') {
        return null;                     // optional field
    }
    if (!preg_match('/^\+?[0-9]{8,15}$/', $phone)) {
        return 'Phone number may contain 8-15 digits, optionally starting with +.';
    }
    return null;
}

/**
 * Returns the password rules as  [rule key => bool passed],
 * so the page can render a live checklist instead of one blunt error.
 */
function password_rule_status(string $password): array
{
    return [
        'length'    => mb_strlen($password) >= PWD_MIN_LEN
                       && mb_strlen($password) <= PWD_MAX_LEN,
        'uppercase' => (bool) preg_match('/[A-Z]/', $password),
        'numeric'   => (bool) preg_match('/[0-9]/', $password),
        'special'   => (bool) preg_match('/[' . preg_quote(PWD_SPECIALS, '/') . ']/', $password),
        'nospace'   => !preg_match('/\s/', $password),
    ];
}

function password_rule_labels(): array
{
    return [
        'length'    => PWD_MIN_LEN . '-' . PWD_MAX_LEN . ' characters long',
        'uppercase' => 'at least ONE uppercase letter (A-Z)',
        'numeric'   => 'at least ONE number (0-9)',
        'special'   => 'at least ONE special character (' . PWD_SPECIALS . ')',
        'nospace'   => 'no spaces',
    ];
}

/** @return string[] list of human-readable errors (empty = valid) */
function validate_password(string $password, string $confirm = null): array
{
    $errors = [];
    $labels = password_rule_labels();
    foreach (password_rule_status($password) as $rule => $passed) {
        if (!$passed) {
            $errors[] = 'Password must have ' . $labels[$rule] . '.';
        }
    }
    if ($confirm !== null && $password !== $confirm) {
        $errors[] = 'Password and confirmation do not match.';
    }
    return $errors;
}

/**
 * Validate the whole registration form at once.
 * @return array{0: array<string,string>, 1: array<string,string>} [errors, cleanValues]
 */
function validate_registration(array $input): array
{
    $values = [
        'full_name' => clean($input['full_name'] ?? '', 100),
        'email'     => mb_strtolower(clean($input['email'] ?? '', 190)),
        'phone'     => clean($input['phone'] ?? '', 20),
    ];
    $password = (string) ($input['password'] ?? '');
    $confirm  = (string) ($input['password_confirm'] ?? '');

    $errors = [];
    if ($msg = validate_full_name($values['full_name'])) {
        $errors['full_name'] = $msg;
    }
    if ($msg = validate_email($values['email'])) {
        $errors['email'] = $msg;
    }
    if ($msg = validate_phone($values['phone'])) {
        $errors['phone'] = $msg;
    }
    if ($pwdErrors = validate_password($password, $confirm)) {
        $errors['password'] = implode(' ', $pwdErrors);
    }
    if (empty($input['agree_terms'])) {
        $errors['agree_terms'] = 'Please accept the terms to create an account.';
    }
    return [$errors, $values];
}
