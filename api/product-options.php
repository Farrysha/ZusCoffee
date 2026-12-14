<?php
/**
 * GET api/product-options.php?id=1   FR-03 / MF-02
 *   -> one product + its option groups, price deltas and conflict rules
 * GET api/product-options.php        -> light product list (demo picker)
 *
 * Public: permission product.customize is in PERMS_PUBLIC, so guests may
 * preview options (SRS: browsing is open, ordering needs an account).
 *
 * Owner: Member 3 - Nurirzam Zeana Binti Muhammad Zamri (102885)
 */
require __DIR__ . '/_order_boot.php';

order_api_require('product.customize', 'You cannot view item options.');

try {
    if (!isset($_GET['id'])) {
        json_ok(['products' => catalogue_list()]);
    }

    // Validate BEFORE the query: only a positive whole number gets through.
    // "1 OR 1=1", "1;DROP TABLE" or "abc" all become false here - and even
    // if they did not, the value is bound as a parameter, never pasted
    // into the SQL text.
    $id = filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        json_fail('Invalid product id.', [], 400);
    }

    $cat = catalogue_load($id);
    if ($cat === null) {
        json_fail('This item is not on the menu.', [], 404);
    }

    json_ok(catalogue_public($cat) + [
        // 'database' customer, 'login' guest (view only), 'blocked' staff/admin
        'cartMode' => cart_mode(),
    ]);
} catch (PDOException $e) {
    order_api_error($e);
}
