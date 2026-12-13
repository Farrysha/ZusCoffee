<?php
/**
 * Shared bootstrap for the FR-03 / FR-04 endpoints (Member 3).
 * Pulls in the team's api/_boot.php (config, PDO, hardened session, RBAC,
 * JSON helpers, security headers) and then this module's own logic.
 */
declare(strict_types=1);

require __DIR__ . '/_boot.php';
require_once __DIR__ . '/../includes/customize.php';
require_once __DIR__ . '/../includes/fulfilment.php';
require_once __DIR__ . '/../includes/cart_store.php';

/**
 * Permission guard that answers in JSON.
 * The team's require_perm() renders the HTML 403 page, which is right for a
 * page but not for fetch(); this keeps the same matrix (can()) and the same
 * audit trail, and returns {"ok":false} with HTTP 403 instead.
 */
function order_api_require(string $permission, string $message): void
{
    if (!can($permission)) {
        log_auth_event(current_user_id(), 'access_denied',
            'perm ' . $permission . ' on ' . ($_SERVER['REQUEST_URI'] ?? ''));
        json_fail($message, [], 403);
    }
}

/** Generic 500 that never leaks SQL, paths or stack traces (NFR-05). */
function order_api_error(Throwable $e): never
{
    error_log('[ZUS order] ' . get_class($e) . ': ' . $e->getMessage());
    json_fail('Something went wrong on our side. Please try again.', [], 500);
}
