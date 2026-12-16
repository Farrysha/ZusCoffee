<?php
/**
 * POST api/admin-product-save.php   (FR-08: add a product, or edit one)
 * body: id (empty = new), name, category, description, base_price, image, is_active
 *
 * Every rule is checked here on the server; the browser checks are only for
 * quick feedback. Values reach SQL only as bound parameters.
 */
require __DIR__ . '/_boot.php';
require_once __DIR__ . '/../includes/product_images.php';
require_perm('product.manage');
require_post();
api_csrf_guard();

$id          = (int) ($_POST['id'] ?? 0);
$name        = clean($_POST['name'] ?? '', 100);
$category    = (string) ($_POST['category'] ?? '');
$description = clean($_POST['description'] ?? '', 500);
$priceRaw    = trim((string) ($_POST['base_price'] ?? ''));
$image       = (string) ($_POST['image'] ?? '');
$isActive    = (string) ($_POST['is_active'] ?? '1') === '1' ? 1 : 0;

$fields = [];

if (!preg_match("/^[\\p{L}\\p{N} &'().,\\-]{2,100}$/u", $name)) {
    $fields['name'] = 'Use 2-100 letters, numbers or . , & ( ) \' - only.';
}
if (!in_array($category, ['coffee', 'non-coffee', 'food'], true)) {
    $fields['category'] = 'Choose a category.';
}
if (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $priceRaw) || (float) $priceRaw <= 0) {
    $fields['base_price'] = 'Enter a price from 0.01 to 999.99.';
}
if (!in_array($image, product_image_choices(), true)) {
    $image = 'logo-monogram.svg';   // safe default, same as customize.php
}
if ($fields) {
    json_fail('Please correct the highlighted fields.', $fields, 422);
}

$price = number_format((float) $priceRaw, 2, '.', '');

try {
    if ($id > 0) {
        $exists = db_run('SELECT id FROM products WHERE id = :id', [':id' => $id])->fetchColumn();
        if (!$exists) {
            json_fail('That product no longer exists.', [], 404);
        }
        db_run(
            'UPDATE products
                SET name = :n, category = :c, description = :d,
                    base_price = :p, image = :i, is_active = :a
              WHERE id = :id',
            [':n' => $name, ':c' => $category, ':d' => $description,
             ':p' => $price, ':i' => $image, ':a' => $isActive, ':id' => $id]
        );
        log_auth_event(current_user_id(), 'product_updated', 'product ' . $id);
        $message = 'Product updated.';
    } else {
        db_run(
            'INSERT INTO products (name, category, description, base_price, image, is_active)
             VALUES (:n, :c, :d, :p, :i, :a)',
            [':n' => $name, ':c' => $category, ':d' => $description,
             ':p' => $price, ':i' => $image, ':a' => $isActive]
        );
        $id = (int) db()->lastInsertId();
        log_auth_event(current_user_id(), 'product_created', 'product ' . $id);
        $message = 'Product added.';
    }
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {   // UNIQUE(name)
        json_fail('Please correct the highlighted fields.',
                  ['name' => 'A product with this name already exists.'], 422);
    }
    error_log('admin-product-save: ' . $e->getMessage());
    json_fail('Could not save the product. Please try again.', [], 500);
}

json_ok(['message' => $message, 'id' => $id]);
