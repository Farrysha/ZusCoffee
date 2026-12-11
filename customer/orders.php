<?php
/**
 * Order history. 'order.view_own' is a customer permission, and the FR-07
 * task owner must filter the query by current_user_id() (FR-07 AC-2).
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_perm('order.view_own');

render_page('customer-orders.html', [
    'title'  => 'My orders',
    'layout' => 'app',
    'nav'    => 'orders',
]);
