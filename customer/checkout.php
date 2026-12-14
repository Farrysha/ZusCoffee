<?php
/**
 * Simulated checkout. checkout.submit is a customer-only permission
 * (includes/rbac.php), so guests are sent to login and staff/admin get 403.
 *
 * FR-06. Owner: Member 5 - Darrel Deo Jaip (106946)
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_perm('checkout.submit');

render_page('customer-checkout.html', [
    'title'  => 'Checkout',
    'layout' => 'app',
    'nav'    => 'checkout',
]);
