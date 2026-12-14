<?php
/**
 * Session handling for MF-01 / FR-01 AC-3 and AC-5, and NFR-02.
 *
 * Design notes
 * ------------
 * - The PHP session id lives in an HttpOnly, SameSite=Lax cookie, so it is
 *   not readable by JavaScript and is not sent on cross-site POSTs.
 * - Every login rotates the id (session_regenerate_id) which defeats
 *   session fixation; the id is also rotated periodically afterwards.
 * - A matching row in user_sessions is the server's own record of the
 *   session. Logout and timeout revoke that row, so a stolen cookie or a
 *   "back button" replay cannot resurrect the session: every protected page
 *   re-checks the row, not just the cookie.
 * - A fingerprint (user agent hash + IP) is bound at login. A mismatch
 *   destroys the session.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/security.php';

function session_boot(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');   // refuse a session id we never issued
    ini_set('session.use_only_cookies', '1');  // never accept ?PHPSESSID=
    ini_set('session.cookie_httponly', '1');
    // PHP 8.4 rejects session.sid_length and session.sid_bits_per_character.
    // Leaving them unset keeps the warning text out of the JSON response,
    // which was blocking the session cookie and every registration.
    ini_set('session.gc_maxlifetime', (string) SESSION_ABS_MAX);

    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0,                 // browser-session cookie
        'path'     => '/',
        'domain'   => '',
        'secure'   => is_https(),        // HTTPS-only once the prototype is hosted
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    send_security_headers();
    enforce_session_rules();
}

/** Idle timeout, absolute timeout, fingerprint check, periodic id rotation. */
function enforce_session_rules(): void
{
    if (empty($_SESSION['user_id'])) {
        return;                                   // guest - nothing to enforce
    }

    $now = time();

    if ($now - (int) ($_SESSION['last_activity'] ?? $now) > SESSION_IDLE_MAX) {
        session_terminate('timeout');
        redirect('login.html?reason=timeout');
    }
    if ($now - (int) ($_SESSION['login_time'] ?? $now) > SESSION_ABS_MAX) {
        session_terminate('timeout');
        redirect('login.html?reason=expired');
    }
    if (!hash_equals((string) ($_SESSION['ua_hash'] ?? ''), user_agent_hash())
        || !hash_equals((string) ($_SESSION['ip'] ?? ''), client_ip())) {
        log_auth_event((int) $_SESSION['user_id'], 'fingerprint_mismatch');
        session_terminate('fingerprint');
        redirect('login.html?reason=security');
    }

    // The server-side row is the source of truth (admin force-logout, logout
    // in another tab, database reset during the demo).
    if (!session_row_is_live()) {
        session_terminate('revoked');
        redirect('login.html?reason=revoked');
    }

    $_SESSION['last_activity'] = $now;
    touch_session_row();

    if ($now - (int) ($_SESSION['last_regen'] ?? 0) > SESSION_REGEN_EVERY) {
        rotate_session_id();
    }
}

function session_hash(): string
{
    return hash('sha256', session_id());
}

function session_row_is_live(): bool
{
    $row = db_run(
        'SELECT 1 FROM user_sessions
          WHERE session_hash = :h AND user_id = :uid AND revoked_at IS NULL
          LIMIT 1',
        [':h' => session_hash(), ':uid' => (int) $_SESSION['user_id']]
    )->fetchColumn();
    return $row !== false;
}

function touch_session_row(): void
{
    db_run(
        'UPDATE user_sessions SET last_seen_at = NOW() WHERE session_hash = :h',
        [':h' => session_hash()]
    );
}

/** Rotate the PHP session id and keep the user_sessions row in step. */
function rotate_session_id(): void
{
    $old = session_hash();
    session_regenerate_id(true);
    $_SESSION['last_regen'] = time();
    db_run(
        'UPDATE user_sessions SET session_hash = :new, last_seen_at = NOW()
          WHERE session_hash = :old',
        [':new' => session_hash(), ':old' => $old]
    );
}

/** Called by auth.php after the password has been verified. */
function session_start_for_user(array $user): void
{
    session_regenerate_id(true);               // anti session fixation

    $_SESSION = [
        'user_id'       => (int) $user['id'],
        'full_name'     => $user['full_name'],
        'email'         => $user['email'],
        'role'          => $user['role'],
        'outlet_id'     => $user['outlet_id'] !== null ? (int) $user['outlet_id'] : null,
        'login_time'    => time(),
        'last_activity' => time(),
        'last_regen'    => time(),
        'ua_hash'       => user_agent_hash(),
        'ip'            => client_ip(),
        'csrf_token'    => bin2hex(random_bytes(32)),
    ];

    db_run(
        'INSERT INTO user_sessions (user_id, session_hash, ip_address, user_agent_hash)
         VALUES (:uid, :h, :ip, :ua)',
        [
            ':uid' => (int) $user['id'],
            ':h'   => session_hash(),
            ':ip'  => client_ip(),
            ':ua'  => user_agent_hash(),
        ]
    );
    db_run('UPDATE users SET last_login_at = NOW() WHERE id = :id',
        [':id' => (int) $user['id']]);
}

/**
 * Revoke the server-side row, empty $_SESSION, delete the cookie.
 * FR-01 AC-5: after this, protected pages are unreachable until re-login.
 */
function session_terminate(string $reason = 'logout'): void
{
    if (!empty($_SESSION['user_id'])) {
        try {
            db_run(
                'UPDATE user_sessions
                    SET revoked_at = NOW(), revoke_reason = :r
                  WHERE session_hash = :h AND revoked_at IS NULL',
                [':r' => $reason, ':h' => session_hash()]
            );
        } catch (Throwable $e) {
            error_log('[ZUS] session revoke failed: ' . $e->getMessage());
        }
    }

    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $p['path'],
            'domain'   => $p['domain'],
            'secure'   => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => 'Lax',
        ]);
    }
    session_destroy();
}

/** Revoke every other session of this user (used after a password change). */
function session_revoke_all_for_user(int $userId, ?string $exceptHash = null): void
{
    $sql = 'UPDATE user_sessions SET revoked_at = NOW(), revoke_reason = :r
             WHERE user_id = :uid AND revoked_at IS NULL';
    $params = [':r' => 'admin', ':uid' => $userId];
    if ($exceptHash !== null) {
        $sql .= ' AND session_hash <> :keep';
        $params[':keep'] = $exceptHash;
    }
    db_run($sql, $params);
}

/* ---------------- read-only accessors ---------------- */

function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

function current_user(): ?array
{
    return is_logged_in() ? $_SESSION : null;
}

function current_user_id(): ?int
{
    return is_logged_in() ? (int) $_SESSION['user_id'] : null;
}

/** 'guest' when nobody is logged in - guest is a role, not an account. */
function current_role(): string
{
    return is_logged_in() ? (string) $_SESSION['role'] : 'guest';
}

function session_remaining_idle(): int
{
    if (!is_logged_in()) {
        return 0;
    }
    return max(0, SESSION_IDLE_MAX - (time() - (int) $_SESSION['last_activity']));
}
