<?php
/**
 * Outlet Staff order queue - FR-09 AC-3.
 * Administrators reach the same page and see every outlet.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_perm('orderqueue.view');

$me       = find_user(current_user_id());
$isAdmin  = can('order.view_all');
$outlet   = $me['outlet_name'] ?? null;

if (!$isAdmin && $outlet === null) {
    flash_set('error', 'Your account is not linked to an outlet yet. Ask the administrator to assign one.');
}

render_page('staff-orders.html', [
    'title'    => 'Order queue',
    'layout'   => 'workspace',
    'nav'      => 'orders',
    'workbar'  => $isAdmin ? 'Orders - all outlets' : 'Orders - ' . ($outlet ?? 'unassigned'),
    'subtitle' => $isAdmin
        ? 'Administrator view: incoming orders from every outlet.'
        : 'Outlet: ' . ($outlet ?? 'unassigned') . '. You can view these orders and update their status.',
]);
