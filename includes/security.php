<?php
/**
 * Cross-cutting security helpers.
 *
 * Covers project requirement 7: XSS, directory traversal, file inclusion,
 * SQL injection (the last one lives in config/db.php + prepared statements).
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

/* ------------------------------------------------------------------ *
 * 1. XSS  -  escape on OUTPUT, never trust "cleaned" input
 * ------------------------------------------------------------------ */

/** Escape for HTML text / attribute context. Use on EVERY echoed value. */
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Escape a PHP value for safe embedding inside a <script> block. */
function e_json(mixed $value): string
{
    return json_encode(
        $value,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
    ) ?: 'null';
}

/** Trim + strip control characters + cap length. Used before validation. */
function clean(?string $value, int $maxLen = 255): string
{
    $value = (string) $value;
    $value = str_replace("\0", '', $value);
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
    return mb_substr(trim($value), 0, $maxLen);
}

/** Response headers that harden the browser side. */
function send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');                  // no clickjacking of the login form
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    header(
        "Content-Security-Policy: default-src 'self'; "
        . "script-src 'self'; style-src 'self'; img-src 'self' data:; "
        . "form-action 'self'; frame-ancestors 'none'; base-uri 'self'"
    );
    if (is_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
    header_remove('X-Powered-By');
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

/* ------------------------------------------------------------------ *
 * 2. CSRF  -  every state-changing POST carries a one-per-session token
 * ------------------------------------------------------------------ */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_check(): bool
{
    $sent = (string) ($_POST['csrf_token'] ?? '');
    return $sent !== ''
        && !empty($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $sent);
}

/** Abort the request when the token is missing or stale. */
function csrf_guard(): void
{
    if (!csrf_check()) {
        log_auth_event(null, 'csrf_fail', $_SERVER['REQUEST_URI'] ?? '');
        http_response_code(400);
        exit('Your form session expired. Please reload the page and try again.');
    }
}

/* ------------------------------------------------------------------ *
 * 3. Directory traversal & file inclusion
 * ------------------------------------------------------------------ */

/**
 * Whitelist router. The project never does  include($_GET['page'])  - that
 * is the classic Local File Inclusion hole. A requested key is only ever
 * looked up in this fixed map, so "../../config/config.php" or
 * "http://evil/x.txt" can never be reached.
 */
function safe_view(string $key, array $whitelist, string $fallback): string
{
    return $whitelist[$key] ?? $whitelist[$fallback];
}

/**
 * Last-resort check for any path that must stay inside a base directory.
 * Use it if a teammate adds file downloads (receipts, reports).
 */
function safe_path(string $baseDir, string $userPath): ?string
{
    $base = realpath($baseDir);
    if ($base === false) {
        return null;
    }
    $candidate = realpath($base . DIRECTORY_SEPARATOR . basename($userPath));
    if ($candidate === false || !str_starts_with($candidate, $base . DIRECTORY_SEPARATOR)) {
        return null;   // traversal attempt
    }
    return $candidate;
}

/* ------------------------------------------------------------------ *
 * 4. Redirects  -  no open redirect after login
 * ------------------------------------------------------------------ */

/** Accept only site-relative paths such as "/cart.php?id=3". */
function safe_redirect_target(?string $target, string $fallback): string
{
    $target = (string) $target;
    if ($target === ''
        || $target[0] !== '/'
        || str_starts_with($target, '//')
        || str_contains($target, '..')
        || str_contains($target, "\n")
        || str_contains($target, "\r")
        || preg_match('#^/?[a-z][a-z0-9+.\-]*:#i', $target)) {
        return $fallback;
    }
    return $target;
}

function redirect(string $path): never
{
    if (!preg_match('#^https?://#i', $path)) {
        $path = BASE_URL . '/' . ltrim($path, '/');
    }
    header('Location: ' . $path, true, 302);
    exit;
}

/* ------------------------------------------------------------------ *
 * 5. Misc
 * ------------------------------------------------------------------ */

function client_ip(): string
{
    // On shared hosting behind a proxy, prefer the left-most forwarded IP.
    $fwd = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
    if ($fwd !== '') {
        $first = trim(explode(',', $fwd)[0]);
        if (filter_var($first, FILTER_VALIDATE_IP)) {
            return $first;
        }
    }
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function user_agent_hash(): string
{
    return hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? 'unknown');
}

function random_token(): string
{
    return bin2hex(random_bytes(32));   // 64 hex chars, fits CHAR(64)
}

/** Append one row to auth_audit_log; never let logging break a request. */
function log_auth_event(?int $userId, string $event, string $detail = ''): void
{
    try {
        require_once __DIR__ . '/../config/db.php';
        db_run(
            'INSERT INTO auth_audit_log (user_id, event, detail, ip_address)
             VALUES (:uid, :event, :detail, :ip)',
            [
                ':uid'    => $userId,
                ':event'  => mb_substr($event, 0, 40),
                ':detail' => mb_substr($detail, 0, 255),
                ':ip'     => client_ip(),
            ]
        );
    } catch (Throwable $e) {
        error_log('[ZUS] audit log failed: ' . $e->getMessage());
    }
}
