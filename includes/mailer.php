<?php
/**
 * Minimal SMTP client - "able to send system notification to email" (rubric,
 * Security row) and requirement 4.v.
 *
 * Written against the raw SMTP protocol on purpose: no Composer, no
 * PHPMailer, so nothing extra has to be uploaded to the free host and the
 * group can state honestly that no mail framework is used. Works with a
 * Gmail account that has 2FA plus a 16-character App Password.
 *
 * If SMTP is unavailable (several free hosts block outbound 465/587) the
 * message is appended to storage/mail.log and the caller still succeeds -
 * registration must never fail because of mail delivery.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

function send_mail(string $toEmail, string $toName, string $subject, string $htmlBody): bool
{
    if (!MAIL_ENABLED) {
        mail_log('DISABLED', $toEmail, $subject);
        return false;
    }

    $headers = [
        'From: ' . mail_encode_name(MAIL_FROM_NAME) . ' <' . MAIL_FROM . '>',
        'To: ' . mail_encode_name($toName) . ' <' . $toEmail . '>',
        'Subject: ' . mail_encode_name($subject),
        'Date: ' . date('r'),
        'Message-ID: <' . bin2hex(random_bytes(8)) . '@zus-g03>',
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ];

    try {
        smtp_send($toEmail, implode("\r\n", $headers) . "\r\n\r\n" . $htmlBody);
        mail_log('SENT', $toEmail, $subject);
        return true;
    } catch (Throwable $e) {
        error_log('[ZUS] SMTP failed: ' . $e->getMessage());
        mail_log('FAILED (' . $e->getMessage() . ')', $toEmail, $subject, $htmlBody);
        // Fallback: some hosts only provide the local mail() transport.
        $sent = @mail($toEmail, $subject, $htmlBody, implode("\r\n", array_slice($headers, 0, 1)));
        return (bool) $sent;
    }
}

/** RFC 2047 encoding so names and subjects survive non-ASCII characters. */
function mail_encode_name(string $text): string
{
    return preg_match('/[\x80-\xFF]/', $text)
        ? '=?UTF-8?B?' . base64_encode($text) . '?='
        : $text;
}

function mail_log(string $status, string $to, string $subject, string $body = ''): void
{
    $dir = dirname(MAIL_LOG_FILE);
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    $line = sprintf("[%s] %s to=%s subject=%s\n", date('c'), $status, $to, $subject);
    if ($body !== '' && APP_ENV === 'development') {
        $line .= $body . "\n---\n";
    }
    @file_put_contents(MAIL_LOG_FILE, $line, FILE_APPEND | LOCK_EX);
}

/* ------------------------------------------------------------------ */

function smtp_send(string $recipient, string $message): void
{
    $host = SMTP_SECURE === 'ssl' ? 'ssl://' . SMTP_HOST : SMTP_HOST;

    $context = stream_context_create([
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true],
    ]);

    $socket = @stream_socket_client(
        $host . ':' . SMTP_PORT,
        $errNo,
        $errStr,
        15,
        STREAM_CLIENT_CONNECT,
        $context
    );
    if (!$socket) {
        throw new RuntimeException('connect: ' . $errStr . ' (' . $errNo . ')');
    }
    stream_set_timeout($socket, 15);

    smtp_expect($socket, 220);
    smtp_cmd($socket, 'EHLO ' . (gethostname() ?: 'localhost'), 250);

    if (SMTP_SECURE === 'tls') {
        smtp_cmd($socket, 'STARTTLS', 220);
        if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            throw new RuntimeException('STARTTLS negotiation failed');
        }
        smtp_cmd($socket, 'EHLO ' . (gethostname() ?: 'localhost'), 250);
    }

    smtp_cmd($socket, 'AUTH LOGIN', 334);
    smtp_cmd($socket, base64_encode(SMTP_USER), 334);
    smtp_cmd($socket, base64_encode(SMTP_PASS), 235);

    smtp_cmd($socket, 'MAIL FROM:<' . MAIL_FROM . '>', 250);
    smtp_cmd($socket, 'RCPT TO:<' . $recipient . '>', [250, 251]);
    smtp_cmd($socket, 'DATA', 354);

    // Dot-stuffing: a line that is just "." would end the message early.
    $body = preg_replace('/^\./m', '..', str_replace(["\r\n", "\n"], "\r\n", $message));
    fwrite($socket, $body . "\r\n.\r\n");
    smtp_expect($socket, 250);

    smtp_cmd($socket, 'QUIT', [221, 250]);
    fclose($socket);
}

function smtp_cmd($socket, string $command, int|array $expect): string
{
    fwrite($socket, $command . "\r\n");
    return smtp_expect($socket, $expect);
}

function smtp_expect($socket, int|array $expect): string
{
    $expect   = is_array($expect) ? $expect : [$expect];
    $response = '';
    while (($line = fgets($socket, 515)) !== false) {
        $response .= $line;
        if (strlen($line) < 4 || $line[3] !== '-') {
            break;                       // last line of a multi-line reply
        }
    }
    $code = (int) substr($response, 0, 3);
    if (!in_array($code, $expect, true)) {
        throw new RuntimeException('expected ' . implode('/', $expect)
            . ', got: ' . trim($response));
    }
    return $response;
}

/* ------------------------------------------------------------------ *
 * Message templates
 * ------------------------------------------------------------------ */

function mail_layout(string $heading, string $innerHtml): string
{
    return '<!DOCTYPE html><html lang="en"><body style="margin:0;padding:24px;'
        . 'background:#f4f1ec;font-family:Arial,Helvetica,sans-serif;color:#1f2430">'
        . '<table role="presentation" width="100%" style="max-width:560px;margin:auto;'
        . 'background:#fff;border-radius:12px;overflow:hidden">'
        . '<tr><td style="background:#0b4d8f;padding:20px 24px;color:#fff;'
        . 'font-size:18px;font-weight:bold">' . htmlspecialchars(APP_NAME) . '</td></tr>'
        . '<tr><td style="padding:24px"><h2 style="margin:0 0 12px;font-size:20px">'
        . $heading . '</h2>' . $innerHtml . '</td></tr>'
        . '<tr><td style="padding:16px 24px;background:#faf7f2;font-size:12px;color:#6b7280">'
        . 'This is an automated message from an academic prototype '
        . '(TMF3973 Group G03, UNIMAS). No real purchase or payment is processed.'
        . '</td></tr></table></body></html>';
}

/** Sent on successful registration (requirement 4.v / FR-01). */
function mail_welcome(string $email, string $name, ?string $verifyUrl): bool
{
    $inner = '<p>Hi ' . htmlspecialchars($name) . ',</p>'
        . '<p>Your ' . htmlspecialchars(APP_NAME) . ' member account has been created with '
        . 'the email <strong>' . htmlspecialchars($email) . '</strong>.</p>';

    if ($verifyUrl !== null) {
        $inner .= '<p>Please confirm your email address to activate the account:</p>'
            . '<p><a href="' . htmlspecialchars($verifyUrl) . '" '
            . 'style="display:inline-block;padding:12px 20px;background:#0b4d8f;color:#fff;'
            . 'text-decoration:none;border-radius:8px">Verify my email</a></p>'
            . '<p style="font-size:12px;color:#6b7280">The link expires in '
            . (int) VERIFY_TOKEN_TTL_HOURS . ' hours.</p>';
    } else {
        $inner .= '<p>You can now log in and start ordering.</p>';
    }
    $inner .= '<p>If you did not create this account, you can ignore this email.</p>';

    return send_mail($email, $name, 'Welcome to ' . APP_NAME, mail_layout('Account created', $inner));
}

/** Sent when an account is locked after repeated failed logins. */
function mail_lockout_notice(string $email, string $name, int $minutes): bool
{
    $inner = '<p>Hi ' . htmlspecialchars($name) . ',</p>'
        . '<p>We blocked sign-in attempts to your account after several incorrect '
        . 'passwords. You can try again in about ' . $minutes . ' minutes.</p>'
        . '<p>If this was not you, change your password once you are back in.</p>';
    return send_mail($email, $name, 'Sign-in temporarily blocked',
        mail_layout('Unusual sign-in activity', $inner));
}

/** Sent when an administrator creates a staff or admin account. */
function mail_staff_invite(string $email, string $name, string $role, string $tempPassword): bool
{
    $inner = '<p>Hi ' . htmlspecialchars($name) . ',</p>'
        . '<p>An account has been created for you with the role <strong>'
        . htmlspecialchars($role) . '</strong>.</p>'
        . '<p>Temporary password: <code style="background:#f4f1ec;padding:4px 8px;'
        . 'border-radius:4px">' . htmlspecialchars($tempPassword) . '</code></p>'
        . '<p>Please sign in at <a href="' . htmlspecialchars(BASE_URL)
        . '/login.html?portal=staff">the staff portal</a> and change it.</p>';
    return send_mail($email, $name, 'Your ' . APP_NAME . ' staff account',
        mail_layout('Staff account created', $inner));
}
