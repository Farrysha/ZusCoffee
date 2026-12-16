<?php
/** Product catalogue list (FR-08, requirement 5.iii). */
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_perm('product.manage');

render_page('admin-products.html', [
    'title'   => 'Products',
    'layout'  => 'workspace',
    'nav'     => 'products',
    'workbar' => 'Catalogue',
]);
