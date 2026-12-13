<?php
/**
 * POST api/cart-add.php     FR-03 hand-off to FR-05 (Member 4)
 *
 * Body (application/x-www-form-urlencoded, sent by assets/js/customize.js):
 *   product_id   1
 *   quantity     2
 *   selections   {"temperature":"iced","size":"large","addons":["caramel"]}
 *   note         "less ice please"
 *
 * The browser does NOT send a price. The price is rebuilt from MySQL in
 * customize_quote(), so editing the total in DevTools changes nothing.
 *
 * Who may call it (includes/rbac.php):
 *   customer  cart.manage   -> saved to cart_items (+ session mirror)
 *   guest                   -> 401 JSON "please log in" (SRS: view only)
 *   staff / admin           -> 403 JSON
 *   Every refusal is written to auth_audit_log.
 *
 * Owner: Member 3 - Nurirzam Zeana Binti Muhammad Zamri (102885)
 */
require __DIR__ . '/_order_boot.php';

require_post();          // state changes only on POST (no CSRF-able GET link)
api_csrf_guard();        // X-CSRF-Token header must match the session token

// SRS: guests may VIEW only. Guest -> 401 "log in", staff/admin -> 403.
cart_require_customer('cart.add');

// 1. Read + clean raw input. clean() strips control characters and caps
//    the length before any rule sees the value.
$productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$quantity  = clean($_POST['quantity'] ?? '1', 3);
$note      = clean($_POST['note'] ?? '', CUSTOMIZE_NOTE_MAX + 20);   // +20 so "too long" is reported, not silently cut
$rawSel    = (string) ($_POST['selections'] ?? '{}');

if ($productId === false) {
    json_fail('Choose an item first.', ['product_id' => 'Invalid product.'], 422);
}

// 2. Decode the selections JSON defensively: size cap, depth cap, and
//    JSON_THROW_ON_ERROR so broken JSON is an error, not a silent null.
if (strlen($rawSel) > 1000) {
    json_fail('Too many options were sent.', [], 422);
}
try {
    $selections = json_decode($rawSel, true, 4, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    json_fail('The options could not be read. Reload the page and try again.', [], 422);
}

try {
    // 3. Load the product from MySQL (prepared statement inside).
    $cat = catalogue_load($productId);
    if ($cat === null) {
        json_fail('This item is no longer on the menu.', [], 404);
    }

    // 4. Server-side validation + authoritative price.
    $quote = customize_quote($cat, $selections, $quantity, $note);
    if (!$quote['ok']) {
        json_fail('Please check the highlighted options.', $quote['errors'], 422);
    }

    // 5. Hand-off to the cart (DB for customers, session for guests).
    $saved = cart_add_item($quote['item']);
    $cart  = cart_snapshot();

    json_ok([
        'message'  => $saved['capped']
            ? 'Added. This drink is capped at ' . CUSTOMIZE_QTY_MAX . ' per order.'
            : 'Added to your cart.',
        'item'     => $quote['item'],
        'lineQty'  => $saved['quantity'],
        'storedIn' => $saved['source'],            // always "database"
        'cart'     => ['count' => $cart['count'], 'subtotal' => $cart['subtotal']],
    ]);
} catch (LengthException $e) {
    json_fail($e->getMessage(), [], 409);
} catch (Throwable $e) {
    order_api_error($e);
}
