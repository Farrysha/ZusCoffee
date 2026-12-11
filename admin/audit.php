<?php
/** Access log - evidence that NFR-02 is enforced, not just claimed. */
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_perm('audit.view');

render_page('admin-audit.html', [
    'title'   => 'Access log',
    'layout'  => 'workspace',
    'nav'     => 'audit',
    'workbar' => 'Security',
]);
