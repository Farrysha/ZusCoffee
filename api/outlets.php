<?php
/**
 * GET api/outlets.php                    FR-04 / MF-03
 *   -> every active outlet with hours, live status and live prep time
 * GET api/outlets.php?zones=3
 *   -> delivery areas (postcode + distance) served by outlet 3
 *
 * Public (outlet.select is in PERMS_PUBLIC). Read-only, so no CSRF token.
 * fulfilment.js calls this every 60 s, which is what makes the
 * "Open / Closing soon / Closed" badge and the prep time live.
 *
 * Owner: Member 3 - Nurirzam Zeana Binti Muhammad Zamri (102885)
 */
require __DIR__ . '/_order_boot.php';

order_api_require('outlet.select', 'You cannot view outlets.');

try {
    if (isset($_GET['zones'])) {
        $oid = filter_var($_GET['zones'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($oid === false) {
            json_fail('Invalid outlet.', [], 400);
        }
        json_ok(['outletId' => $oid, 'zones' => zones_for_outlet($oid)]);
    }

    $now = fulfil_now();
    $outlets = array_map(
        static fn(array $o): array => outlet_public($o, $now),
        outlets_load()
    );

    json_ok([
        'now'      => $now->format('g:i A'),
        'peak'     => is_peak_hour($now),
        'outlets'  => $outlets,
        // the same constants the server uses, so the page's instant preview
        // and the saved fee always agree
        'delivery' => [
            'baseFee'     => cents_rm(DELIVERY_BASE_CENTS),
            'baseKm'      => DELIVERY_BASE_KM,
            'perKm'       => cents_rm(DELIVERY_PER_KM_CENTS),
            'maxKm'       => DELIVERY_MAX_KM,
            'freeFrom'    => cents_rm(FREE_DELIVERY_MIN_CENTS),
        ],
    ]);
} catch (PDOException $e) {
    order_api_error($e);
}
