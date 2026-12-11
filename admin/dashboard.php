<?php
/** Administrator dashboard. Figures come from api/stats.php. */
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('admin');

render_page('admin-dashboard.html', [
    'title'   => 'Admin dashboard',
    'layout'  => 'workspace',
    'nav'     => 'dashboard',
    'workbar' => 'Admin Product Management System',
]);
