<?php
/**
 * GET  api/checkout.php
 *      Cart re-priced on the server, plus a one-time pay token.
 * GET  api/checkout.php?order=ZUS261214001
 *      That customer's own confirmation. Someone else's code is a 404.
 * POST api/checkout.php
 *      action=pay|cancel, token, and (for pay) the demo card fields.
 *
 * FR-06 / C-01 / NFR-03. Owner: Member 5 - Darrel Deo Jaip (106946)
 *
 * A declined or cancelled payment answers ok:true with cartKept:true and
 * does not delete the cart. A second POST of a token that already paid
 * returns the original order and does not insert another one.
 */
declare(strict_types=1);

require __DIR__ . '/_order_boot.php';
require_once __DIR__ . '/../includes/checkout.php';

function checkout_api_customer(): void
{
    if (can('checkout.submit') && current_user_id() !== null) {
        return;
    }
    log_auth_event(current_user_id(), 'access_denied', 'checkout as ' . current_role());
    if (!is_logged_in()) {
        json_fail('Please log in or register as a customer to check out.', [], 401);
    }
    json_fail('Staff and administrator accounts cannot check out. Log in as a customer.', [], 403);
}

function checkout_storage_error(Throwable $e): never
{
    error_log('[ZUS checkout] ' . get_class($e) . ': ' . $e->getMessage());
    $state = $e instanceof PDOException ? (string) ($e->errorInfo[0] ?? $e->getCode()) : (string) $e->getCode();
    if ($state === '42S02' || $state === '42P01') {
        json_fail(
            'A required table is missing. Import schema_mysql.sql, schema_fr03_fr04.sql and schema_fr06.sql, then reload.',
            [],
            503
        );
    }
    json_fail('Something went wrong on our side. Please try again.', [], 500);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    checkout_api_customer();
    $uid  = (int) current_user_id();
    $code = clean($_GET['order'] ?? '', 16);
    try {
        if ($code !== '') {
            if (!preg_match('/^ZUS\d{9,10}$/', $code)) {
                json_fail('That order number does not look right.', [], 422);
            }
            $order = checkout_load_by_code($code, $uid);
            if ($order === null) {
                json_fail('No order with that number was found on your account.', [], 404);
            }
            json_ok(['order' => $order]);
        }
        $quote = checkout_build_quote();
        $token = $quote['ok'] ? checkout_issue_token($uid) : null;
        json_ok(checkout_public_quote($quote, $token));
    } catch (Throwable $e) {
        checkout_storage_error($e);
    }
}

if ($method === 'POST') {
    api_csrf_guard();
    checkout_api_customer();

    $card = [
        'card_name'   => clean($_POST['card_name'] ?? '', 100),
        'card_number' => clean($_POST['card_number'] ?? '', 24),
        'card_expiry' => clean($_POST['card_expiry'] ?? '', 9),
        'card_cvc'    => clean($_POST['card_cvc'] ?? '', 4),
    ];

    try {
        $result = checkout_submit(
            clean($_POST['action'] ?? '', 10),
            strtolower(clean($_POST['token'] ?? '', 64)),
            $card
        );
    } catch (CheckoutReject $e) {
        json_fail($e->getMessage(), $e->fields, $e->httpStatus);
    } catch (Throwable $e) {
        checkout_storage_error($e);
    }

    json_ok($result['body']);
}

json_fail('This endpoint only accepts GET or POST.', [], 405);
