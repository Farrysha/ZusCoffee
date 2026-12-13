<?php
/**
 * api/fulfilment.php       FR-04 / MF-03 / EI-03
 *
 * GET   -> the saved selection + a small cart summary (count, subtotal),
 *          used by both product.html (outlet chip) and fulfilment.html
 * POST  -> validate and save Pickup/Delivery + outlet (+ address)
 *          fields: mode, outlet_id, zone_id, postcode, address_line,
 *                  recipient_name, recipient_phone
 *
 * The fee and ETA are NOT accepted from the browser; they are recomputed
 * here from the zone's distance in MySQL and the cart subtotal.
 *
 * Owner: Member 3 - Nurirzam Zeana Binti Muhammad Zamri (102885)
 */
require __DIR__ . '/_order_boot.php';

order_api_require('outlet.select', 'You cannot choose an outlet.');

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $cart = cart_snapshot();
        json_ok([
            'fulfilment' => $cart['fulfilment'],
            'cart'       => [
                'count'         => $cart['count'],
                'subtotal'      => $cart['subtotal'],
                'subtotalCents' => $cart['subtotal_cents'],
                'source'        => $cart['source'],
            ],
            'cartMode'   => cart_mode(),
        ]);
    }

    require_post();
    api_csrf_guard();

    // Guests may look at outlets and fees but not save (SRS: view only).
    cart_require_customer('fulfilment.save');

    // clean() every field first: trims, strips control chars, caps length.
    $input = [
        'mode'            => clean($_POST['mode'] ?? '', 10),
        'outlet_id'       => clean($_POST['outlet_id'] ?? '', 6),
        'zone_id'         => clean($_POST['zone_id'] ?? '', 6),
        'postcode'        => clean($_POST['postcode'] ?? '', 5),
        'address_line'    => clean($_POST['address_line'] ?? '', 170),
        'recipient_name'  => clean($_POST['recipient_name'] ?? '', 110),
        'recipient_phone' => clean($_POST['recipient_phone'] ?? '', 20),
    ];

    $cart   = cart_snapshot();
    $result = fulfilment_validate($input, fulfil_now(), $cart['subtotal_cents']);
    if (!$result['ok']) {
        json_fail('Please check the highlighted fields.', $result['errors'], 422);
    }

    $storedIn = cart_save_fulfilment($result['data']);

    json_ok([
        'message'    => $result['data']['mode'] === 'pickup'
            ? 'Pickup at ' . $result['data']['outlet_name'] . ' saved.'
            : 'Delivery to ' . $result['data']['area'] . ' saved.',
        'fulfilment' => cart_snapshot()['fulfilment'],
        'storedIn'   => $storedIn,
        'freeDelivery' => $result['data']['free_delivery'],
    ]);
} catch (Throwable $e) {
    order_api_error($e);
}
