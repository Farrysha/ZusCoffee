<?php
/** Read actions on registered member accounts (requirement 5.ii). */
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_perm('member.view');

render_page('admin-members.html', [
    'title'   => 'Registered members',
    'layout'  => 'workspace',
    'nav'     => 'members',
    'workbar' => 'Customers',
]);
