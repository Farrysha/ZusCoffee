<?php
/**
 * Profile and password. Any signed-in account may edit its own details, so
 * the page picks the chrome that matches the role: customers get the
 * storefront header, staff and administrators the workspace shell.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_perm('profile.edit');

render_page('customer-profile.html', [
    'title'   => 'Profile and password',
    'layout'  => has_role('staff', 'admin') ? 'workspace' : 'app',
    'nav'     => 'profile',
    'workbar' => 'My account',
]);
