<?php
/**
 * 403 page. Reached through deny() in includes/rbac.php, which has already
 * written the attempt to auth_audit_log, and served by Apache for a
 * forbidden path.
 */
declare(strict_types=1);
if (!function_exists('render_page')) {
    require_once __DIR__ . '/includes/bootstrap.php';
}
http_response_code(403);

render_page('403.html', [
    'title'  => 'Access denied',
    'layout' => has_role('staff', 'admin') ? 'workspace' : 'app',
]);
