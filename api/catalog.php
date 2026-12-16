<?php
/**
 * GET api/catalog.php            FR-02 storefront catalogue
 * GET api/catalog.php?category=coffee&q=latte
 *
 * Public. Guests may browse; ordering still requires a customer account.
 * category is a whitelist. The search text is bound, never concatenated.
 *
 * Owner: Member 2 - storefront browsing (assigned follow-up).
 */
declare(strict_types=1);

require __DIR__ . '/_boot.php';
require_once __DIR__ . '/../includes/customize.php';

if (!can('catalog.view')) {
    json_fail('You cannot browse the menu.', [], 403);
}

$allowed = ['coffee', 'non-coffee', 'food'];
$category = clean($_GET['category'] ?? '', 20);
if ($category !== '' && !in_array($category, $allowed, true)) {
    json_fail('That category is not on the menu.', ['category' => 'Choose coffee, non-coffee, or food.'], 422);
}

$q = clean($_GET['q'] ?? '', 60);
$like = '';
if ($q !== '') {
    $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
    $like = '%' . $escaped . '%';
}

$sql = 'SELECT id, name, category, description, base_price, image, is_active
          FROM products
         WHERE 1 = 1';
$params = [];
if ($category !== '') {
    $sql .= ' AND category = :cat';
    $params[':cat'] = $category;
}
if ($like !== '') {
    $sql .= ' AND (name LIKE :q_name OR description LIKE :q_desc)';
    $params[':q_name'] = $like;
    $params[':q_desc'] = $like;
}
$sql .= " ORDER BY CASE category WHEN 'coffee' THEN 1 WHEN 'non-coffee' THEN 2 ELSE 3 END, name";

try {
    $rows = db_run($sql, $params)->fetchAll();
} catch (PDOException $e) {
    error_log('[ZUS catalog] ' . $e->getMessage());
    $state = (string) ($e->errorInfo[0] ?? $e->getCode());
    if ($state === '42S02' || $state === '42P01') {
        json_fail('The menu is not installed yet. Import database/schema_fr03_fr04.sql.', [], 503);
    }
    json_fail('The menu could not be loaded. Please try again.', [], 500);
}

$labels = [
    'coffee'     => 'Coffee',
    'non-coffee' => 'Non-coffee',
    'food'       => 'Food',
];

$products = [];
foreach ($rows as $row) {
    $active = (int) $row['is_active'] === 1;
    $products[] = [
        'id'           => (int) $row['id'],
        'name'         => $row['name'],
        'category'     => $row['category'],
        'categoryLabel'=> $labels[$row['category']] ?? $row['category'],
        'description'  => (string) ($row['description'] ?? ''),
        'basePrice'    => cents_rm(money_cents($row['base_price'])),
        'image'        => safe_image_name($row['image'] ?? ''),
        'available'    => $active,
        'availability' => $active ? 'Available' : 'Unavailable',
    ];
}

json_ok([
    'products' => $products,
    'count'    => count($products),
]);
