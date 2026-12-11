<?php
/**
 * Test-only shim: tests/selftest.php needs the permission matrix in
 * includes/rbac.php but not a live session, so the two session helpers that
 * rbac.php calls are declared here first. Nothing in the application
 * includes this file - includes/bootstrap.php always loads the real
 * includes/session.php.
 */
declare(strict_types=1);

if (!function_exists('is_logged_in')) {
    function is_logged_in(): bool { return false; }
    function current_user_id(): ?int { return null; }
    function current_role(): string { return 'guest'; }
}
require_once __DIR__ . '/rbac.php';
