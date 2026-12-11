<?php
/**
 * FR-01  Account Registration and Login.
 *
 * Acceptance criteria covered here:
 *   AC-1  valid unique details create a customer account
 *   AC-2  invalid email / duplicate email / empty fields -> validation
 *         errors and no account row
 *   AC-3  valid login creates an authenticated session; invalid credentials
 *         show an error and create no session
 *   AC-4  unauthorised access is blocked        -> includes/rbac.php
 *   AC-5  logout terminates the session         -> includes/session.php
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/validate.php';
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/mailer.php';

/** Cost 12 bcrypt: hashes are ~250 ms on shared hosting, slow for attackers. */
const PWD_HASH_ALGO    = PASSWORD_BCRYPT;
const PWD_HASH_OPTIONS = ['cost' => 12];

/**
 * A bcrypt hash of a random string. Verified against when the e-mail is
 * unknown, so a wrong e-mail and a wrong password take the same time -
 * otherwise response timing would reveal which e-mails are registered.
 */
function dummy_hash(): string
{
    static $hash = null;
    return $hash ??= password_hash(bin2hex(random_bytes(16)), PWD_HASH_ALGO, PWD_HASH_OPTIONS);
}

/* ================================================================== *
 * Registration
 * ================================================================== */

/**
 * @return array{ok: bool, errors: array<string,string>, values: array, user_id?: int, mail_sent?: bool}
 */
function register_customer(array $input): array
{
    [$errors, $values] = validate_registration($input);
    if ($errors !== []) {
        return ['ok' => false, 'errors' => $errors, 'values' => $values];
    }

    $password = (string) $input['password'];

    // Friendly duplicate check first ...
    if (email_exists($values['email'])) {
        $errors['email'] = 'This email address is already registered. Try logging in instead.';
        return ['ok' => false, 'errors' => $errors, 'values' => $values];
    }

    $needsVerify = (bool) REQUIRE_EMAIL_VERIFICATION;
    $token       = $needsVerify ? random_token() : null;

    try {
        db_run(
            'INSERT INTO users
                (full_name, email, phone, password_hash, role, status,
                 verify_token, verify_expires_at, email_verified_at)
             VALUES
                (:name, :email, :phone, :hash, :role, :status,
                 :token, :expires, :verified)',
            [
                ':name'     => $values['full_name'],
                ':email'    => $values['email'],
                ':phone'    => $values['phone'] !== '' ? $values['phone'] : null,
                ':hash'     => password_hash($password, PWD_HASH_ALGO, PWD_HASH_OPTIONS),
                ':role'     => 'customer',
                ':status'   => $needsVerify ? 'pending' : 'active',
                ':token'    => $token,
                ':expires'  => $needsVerify
                    ? date('Y-m-d H:i:s', time() + VERIFY_TOKEN_TTL_HOURS * 3600)
                    : null,
                ':verified' => $needsVerify ? null : date('Y-m-d H:i:s'),
            ]
        );
    } catch (PDOException $e) {
        // ... and the UNIQUE index is the real guarantee, for the case where
        // two people submit the same e-mail at the same moment.
        if (is_duplicate_key($e)) {
            $errors['email'] = 'This email address is already registered. Try logging in instead.';
            return ['ok' => false, 'errors' => $errors, 'values' => $values];
        }
        error_log('[ZUS] registration insert failed: ' . $e->getMessage());
        $errors['form'] = 'We could not create your account just now. Please try again.';
        return ['ok' => false, 'errors' => $errors, 'values' => $values];
    }

    $userId = db_last_id('users_id_seq');
    log_auth_event($userId, 'register', 'customer ' . $values['email']);

    $verifyUrl = $token !== null
        ? BASE_URL . '/verify.php?token=' . urlencode($token)
        : null;
    $mailSent = mail_welcome($values['email'], $values['full_name'], $verifyUrl);

    return [
        'ok'        => true,
        'errors'    => [],
        'values'    => $values,
        'user_id'   => $userId,
        'mail_sent' => $mailSent,
    ];
}

function email_exists(string $email): bool
{
    return (bool) db_run(
        'SELECT 1 FROM users WHERE email = :email LIMIT 1',
        [':email' => mb_strtolower($email)]
    )->fetchColumn();
}

function is_duplicate_key(PDOException $e): bool
{
    return $e->getCode() === '23000'      // MySQL integrity constraint
        || $e->getCode() === '23505';     // PostgreSQL unique_violation
}

/** Used by tools/create_account.php to add staff and admin accounts. */
function create_privileged_account(
    string $fullName,
    string $email,
    string $password,
    string $role,
    ?int $outletId = null
): array {
    if (!in_array($role, ['staff', 'admin'], true)) {
        return ['ok' => false, 'errors' => ['role' => 'Role must be staff or admin.']];
    }
    $errors = [];
    if ($msg = validate_full_name($fullName)) {
        $errors['full_name'] = $msg;
    }
    if ($msg = validate_email($email)) {
        $errors['email'] = $msg;
    }
    if ($pwd = validate_password($password)) {
        $errors['password'] = implode(' ', $pwd);
    }
    if ($role === 'staff' && $outletId === null) {
        $errors['outlet_id'] = 'An outlet must be selected for a staff account.';
    }
    if ($errors !== []) {
        return ['ok' => false, 'errors' => $errors];
    }
    if (email_exists($email)) {
        return ['ok' => false, 'errors' => ['email' => 'That email is already registered.']];
    }

    db_run(
        'INSERT INTO users
            (full_name, email, password_hash, role, status, outlet_id, email_verified_at)
         VALUES (:name, :email, :hash, :role, :status, :outlet, NOW())',
        [
            ':name'   => $fullName,
            ':email'  => mb_strtolower($email),
            ':hash'   => password_hash($password, PWD_HASH_ALGO, PWD_HASH_OPTIONS),
            ':role'   => $role,
            ':status' => 'active',
            ':outlet' => $role === 'staff' ? $outletId : null,
        ]
    );
    $id = db_last_id('users_id_seq');
    log_auth_event($id, 'create_privileged', $role . ' ' . $email);
    return ['ok' => true, 'errors' => [], 'user_id' => $id];
}

/* ================================================================== *
 * E-mail verification
 * ================================================================== */

function verify_email_token(string $token): array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return ['ok' => false, 'message' => 'That verification link is not valid.'];
    }
    $user = db_run(
        'SELECT id, full_name, status, verify_expires_at
           FROM users WHERE verify_token = :t LIMIT 1',
        [':t' => $token]
    )->fetch();

    if (!$user) {
        return ['ok' => false, 'message' => 'That verification link is not valid or has already been used.'];
    }
    if ($user['verify_expires_at'] !== null && strtotime((string) $user['verify_expires_at']) < time()) {
        return ['ok' => false, 'message' => 'That verification link has expired. Please register again or contact support.'];
    }

    db_run(
        "UPDATE users
            SET status = 'active', email_verified_at = NOW(),
                verify_token = NULL, verify_expires_at = NULL
          WHERE id = :id",
        [':id' => (int) $user['id']]
    );
    log_auth_event((int) $user['id'], 'email_verified');
    return ['ok' => true, 'message' => 'Thank you, your email is verified. You can log in now.'];
}

/* ================================================================== *
 * Login  (FR-01 AC-3)
 * ================================================================== */

/**
 * @param string[] $allowedRoles roles accepted by this portal
 *                 (customer login page vs staff/admin login page)
 * @return array{ok: bool, error?: string, role?: string, locked_for?: int}
 */
function attempt_login(string $emailInput, string $password, array $allowedRoles): array
{
    $email = mb_strtolower(clean($emailInput, 190));

    // --- throttling -------------------------------------------------
    $lock = login_lock_seconds($email);
    if ($lock > 0) {
        log_auth_event(null, 'login_locked', $email);
        return [
            'ok'         => false,
            'error'      => 'Too many failed attempts. Please wait '
                            . (int) ceil($lock / 60) . ' minute(s) before trying again.',
            'locked_for' => $lock,
        ];
    }

    $user = db_run(
        'SELECT id, full_name, email, password_hash, role, status, outlet_id
           FROM users WHERE email = :email LIMIT 1',
        [':email' => $email]
    )->fetch() ?: null;

    // --- password check ---------------------------------------------
    $hash  = $user['password_hash'] ?? dummy_hash();
    $match = password_verify($password, $hash);

    if (!$user || !$match) {
        record_login_attempt($email, false);
        log_auth_event($user['id'] ?? null, 'login_fail', $email);
        maybe_notify_lockout($user, $email);
        // One generic message for both cases: never reveal whether the
        // e-mail exists (NFR-05 "without exposing sensitive information").
        return ['ok' => false, 'error' => 'Invalid email or password.'];
    }

    // --- account state ----------------------------------------------
    if ($user['status'] === 'pending') {
        record_login_attempt($email, false);
        return ['ok' => false, 'error' => 'Please verify your email address before logging in. Check your inbox for our message.'];
    }
    if ($user['status'] === 'suspended') {
        record_login_attempt($email, false);
        log_auth_event((int) $user['id'], 'login_suspended');
        return ['ok' => false, 'error' => 'This account has been suspended. Please contact the administrator.'];
    }

    // --- portal check: a customer cannot sign in through the staff portal
    if (!in_array($user['role'], $allowedRoles, true)) {
        record_login_attempt($email, false);
        log_auth_event((int) $user['id'], 'login_wrong_portal', $user['role']);
        return ['ok' => false, 'error' => 'This account cannot sign in from this page.'];
    }

    // --- success ----------------------------------------------------
    if (password_needs_rehash($hash, PWD_HASH_ALGO, PWD_HASH_OPTIONS)) {
        db_run('UPDATE users SET password_hash = :h WHERE id = :id', [
            ':h'  => password_hash($password, PWD_HASH_ALGO, PWD_HASH_OPTIONS),
            ':id' => (int) $user['id'],
        ]);
    }

    record_login_attempt($email, true);
    session_start_for_user($user);
    log_auth_event((int) $user['id'], 'login_ok', $user['role']);

    return ['ok' => true, 'role' => (string) $user['role']];
}

function record_login_attempt(string $email, bool $success): void
{
    try {
        db_run(
            'INSERT INTO login_attempts (email, ip_address, success)
             VALUES (:email, :ip, :ok)',
            [':email' => $email, ':ip' => client_ip(), ':ok' => $success ? 1 : 0]
        );
        if ($success) {
            // A good login clears the counter for that e-mail.
            db_run(
                'DELETE FROM login_attempts WHERE email = :email AND success = 0',
                [':email' => $email]
            );
        }
    } catch (Throwable $e) {
        error_log('[ZUS] attempt log failed: ' . $e->getMessage());
    }
}

/** Seconds remaining on the lock-out, 0 when not locked. */
function login_lock_seconds(string $email): int
{
    $window = db_minutes_ago(LOGIN_WINDOW_MIN);
    $row = db_run(
        "SELECT COUNT(*) AS fails, MAX(attempted_at) AS last_try
           FROM login_attempts
          WHERE success = 0 AND attempted_at > $window
            AND (email = :email OR ip_address = :ip)",
        [':email' => $email, ':ip' => client_ip()]
    )->fetch();

    if ((int) ($row['fails'] ?? 0) < LOGIN_MAX_FAILS) {
        return 0;
    }
    $unlockAt = strtotime((string) $row['last_try']) + LOGIN_LOCK_MIN * 60;
    return max(0, $unlockAt - time());
}

/** One courtesy e-mail when a real account has just hit the limit. */
function maybe_notify_lockout(?array $user, string $email): void
{
    if (!$user) {
        return;
    }
    $fails = (int) db_run(
        'SELECT COUNT(*) FROM login_attempts
          WHERE email = :email AND success = 0 AND attempted_at > ' . db_minutes_ago(LOGIN_WINDOW_MIN),
        [':email' => $email]
    )->fetchColumn();

    if ($fails === LOGIN_MAX_FAILS) {
        mail_lockout_notice($email, (string) $user['full_name'], LOGIN_LOCK_MIN);
    }
}

/* ================================================================== *
 * Logout  (FR-01 AC-5)
 * ================================================================== */

function logout_current_user(): void
{
    $id = current_user_id();
    session_terminate('logout');
    if ($id !== null) {
        log_auth_event($id, 'logout');
    }
}

/* ================================================================== *
 * Profile helpers used by the dashboards
 * ================================================================== */

function find_user(int $id): ?array
{
    $row = db_run(
        'SELECT u.id, u.full_name, u.email, u.phone, u.role, u.status,
                u.outlet_id, u.last_login_at, u.created_at, o.name AS outlet_name
           FROM users u
      LEFT JOIN outlets o ON o.id = u.outlet_id
          WHERE u.id = :id LIMIT 1',
        [':id' => $id]
    )->fetch();
    return $row ?: null;
}

function change_password(int $userId, string $current, string $new, string $confirm): array
{
    $errors = validate_password($new, $confirm);
    $hash = (string) db_run('SELECT password_hash FROM users WHERE id = :id', [':id' => $userId])
        ->fetchColumn();

    if ($hash === '' || !password_verify($current, $hash)) {
        return ['ok' => false, 'errors' => ['current' => 'Your current password is incorrect.']];
    }
    if (password_verify($new, $hash)) {
        $errors[] = 'Choose a password you have not used before.';
    }
    if ($errors !== []) {
        return ['ok' => false, 'errors' => ['password' => implode(' ', $errors)]];
    }

    db_run('UPDATE users SET password_hash = :h WHERE id = :id', [
        ':h'  => password_hash($new, PWD_HASH_ALGO, PWD_HASH_OPTIONS),
        ':id' => $userId,
    ]);
    // Any other device holding a session must sign in again.
    session_revoke_all_for_user($userId, session_hash());
    log_auth_event($userId, 'password_changed');
    return ['ok' => true, 'errors' => []];
}
