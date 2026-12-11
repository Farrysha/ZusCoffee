<?php
/**
 * Registered Customer dashboard.
 *
 * The whole page is three lines: bootstrap, guard, render. The markup lives
 * in templates/customer-dashboard.html and the data arrives in the browser
 * from api/account.php.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('customer');

render_page('customer-dashboard.html', [
    'title'  => 'My account',
    'layout' => 'app',
]);
