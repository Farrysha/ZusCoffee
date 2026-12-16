<?php
/**
 * GET api/admin-products.php?q=&category=&status=&page=
 * Admin product list (FR-08, requirement 5.iii).
 *
 * Named admin-products.php on purpose: CONTRIBUTING.md reserves
 * api/products.php for the public menu (FR-02). Unlike the public menu,
 * this list also shows switched-off products so an admin can bring them back.
 *
 * Table: `products` from database/schema_fr03_fr04.sql (Member 3).
 */
require __DIR__ . '/_boot.php';
require_once __DIR__ . '/../includes/product_images.php';
require_perm('product.manage');

$q        = clean($_GET['q'] ?? '', 80);
$category = in_array($_GET['category'] ?? '', ['coffee', 'non-coffee', 'food'], true)
          ? (string) $_GET['category'] : '';
$status   = in_array($_GET['status'] ?? '', ['active', 'inactive'], true)
          ? (string) $_GET['status'] : '';

$perPage = 15;
$page    = max(1, (int) ($_GET['page'] ?? 1));
$offset  = ($page - 1) * $perPage;

$where  = [];
$params = [];
if ($q !== '') {
    $where[] = 'name LIKE :kw';
    $params[':kw'] = '%' . $q . '%';
}
if ($category !== '') {
    $where[] = 'category = :cat';
    $params[':cat'] = $category;
}
if ($status !== '') {
    $where[] = 'is_active = :act';
    $params[':act'] = $status === 'active' ? 1 : 0;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$total = (int) db_run("SELECT COUNT(*) FROM products $whereSql", $params)->fetchColumn();
$rows  = db_run(
    "SELECT id, name, category, description, base_price, image, is_active
       FROM products
       $whereSql
   ORDER BY id DESC
      LIMIT $perPage OFFSET $offset",
    $params
)->fetchAll();

$products = array_map(static fn(array $r): array => [
    'id'          => (int) $r['id'],
    'name'        => $r['name'],
    'category'    => $r['category'],
    'description' => $r['description'],
    'basePrice'   => number_format((float) $r['base_price'], 2, '.', ''),
    'image'       => $r['image'],
    'active'      => (int) $r['is_active'] === 1,
], $rows);

json_ok([
    'products' => $products,
    'total'    => $total,
    'page'     => $page,
    'pages'    => max(1, (int) ceil($total / $perPage)),
    'images'   => product_image_choices(),
]);
