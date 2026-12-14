<?php
/**
 * api/cart.php       FR-05 / MF-04  Shopping Cart & Order Summary
 *
 * GET   -> the whole cart: items, subtotal, delivery fee, total, checkout blockers
 * POST  action=update  id=<cart_items.id>  quantity=<raw text>
 *       action=remove  id=<cart_items.id>
 *       action=clear
 *
 * Every POST answers with the fresh cart, so the page redraws from the
 * server's numbers and never from its own arithmetic.
 *
 * Who may call it (same rule as cart-add.php):
 *   customer       -> allowed
 *   guest          -> 401 "please log in"   (FR-05 AC-3)
 *   staff / admin  -> 403
 *
 * Owner: Member 4 - Shopping Cart
 */
require __DIR__ . '/_order_boot.php';
require_once __DIR__ . '/../includes/cart_manage.php';

cart_require_customer($_SERVER['REQUEST_METHOD'] === 'POST' ? 'cart.change' : 'cart.view');

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        json_ok(['cart' => cart_view()]);
    }

    require_post();
    api_csrf_guard();

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'clear') {
        cart_clear();
        json_ok(['message' => 'Your cart is empty.', 'removed' => true, 'cart' => cart_view()]);
    }

    if ($action !== 'update' && $action !== 'remove') {
        json_fail('Unknown action.', [], 400);
    }

    // The line id must be a positive whole number AND belong to this customer.
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        json_fail('That cart item is not valid.', [], 422);
    }
    if (!cart_item_owned($id)) {
        json_fail('That item is no longer in your cart.', [], 404);
    }

    if ($action === 'remove') {
        cart_remove_item($id);
        json_ok(['message' => 'Item removed.', 'removed' => true, 'cart' => cart_view()]);
    }

    // action = update: validate the RAW text, server side is the one that counts
    $q = cart_parse_quantity($_POST['quantity'] ?? '');
    if (!$q['ok']) {
        json_fail($q['error'], ['quantity' => $q['error']], 422);
    }
    if ($q['remove']) {                       // "0" removes the line
        cart_remove_item($id);
        json_ok(['message' => 'Item removed.', 'removed' => true, 'cart' => cart_view()]);
    }

    cart_update_quantity($id, (int) $q['qty']);
    json_ok(['message' => 'Quantity updated.', 'removed' => false, 'cart' => cart_view()]);
} catch (Throwable $e) {
    order_api_error($e);
}
