<?php
/** Transaction summary, chart and report (requirements 5.iv and 5.v). */
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_perm('report.view');

render_page('admin-reports.html', [
    'title'   => 'Reports',
    'layout'  => 'workspace',
    'nav'     => 'reports',
    'workbar' => 'Transaction report',
]);
