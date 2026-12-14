<?php
/**
 * Shopping cart page - FR-05 (SRS Figure 4.1.2.5).
 * Guard first: a guest is redirected to login and returned here afterwards
 * (FR-05 AC-3); staff and administrators get the 403 page.
 * The items and totals arrive from api/cart.php.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_perm('cart.manage');

render_page('customer-cart.html', [
    'title'  => 'Your cart',
    'layout' => 'app',
    'nav'    => 'cart',
]);
