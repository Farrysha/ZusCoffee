<?php
/**
 * POST api/admin-product-delete.php   body: id
 * FR-08: permanently delete a product.
 *
 * Safe for history: order_items keeps its own copy of the product name and
 * price (no foreign key), so past orders are unchanged. Cart lines and
 * customization options for this product are removed by ON DELETE CASCADE.
 * To hide a product but keep it, use admin-product-status.php instead.
 */
require __DIR__ . '/_boot.php';
require_perm('product.manage');
require_post();
api_csrf_guard();

$id = (int) ($_POST['id'] ?? 0);

$found = db_run('SELECT id FROM products WHERE id = :id', [':id' => $id])->fetchColumn();
if ($id < 1 || !$found) {
    json_fail('That product no longer exists.', [], 404);
}

db_run('DELETE FROM products WHERE id = :id', [':id' => $id]);
log_auth_event(current_user_id(), 'product_deleted', 'product ' . $id);

json_ok(['message' => 'Product deleted.']);
