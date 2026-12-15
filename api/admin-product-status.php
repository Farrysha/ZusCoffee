<?php
/**
 * POST api/admin-product-status.php   body: id, is_active (1 or 0)
 * FR-08: switch a product on or off the menu without deleting it.
 */
require __DIR__ . '/_boot.php';
require_perm('product.manage');
require_post();
api_csrf_guard();

$id     = (int) ($_POST['id'] ?? 0);
$active = (string) ($_POST['is_active'] ?? '') === '1' ? 1 : 0;

$found = db_run('SELECT id FROM products WHERE id = :id', [':id' => $id])->fetchColumn();
if ($id < 1 || !$found) {
    json_fail('That product no longer exists.', [], 404);
}

db_run('UPDATE products SET is_active = :a WHERE id = :id', [':a' => $active, ':id' => $id]);
log_auth_event(current_user_id(), $active ? 'product_activated' : 'product_deactivated', 'product ' . $id);

json_ok(['message' => $active ? 'Product is now on the menu.' : 'Product removed from the menu.']);
