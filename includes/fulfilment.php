<?php
/**
 * MF-03 Outlet & Fulfilment Selection  (FR-04, EI-03)
 * Owner: Member 3 - Nurirzam Zeana Binti Muhammad Zamri (102885)
 *
 *   outlet_status()          open / closing soon / closed, from the hours in
 *                            outlet_details and the current Kuching time
 *   outlet_prep()            live preparation time: base + peak hour + queue
 *   delivery_fee_cents()     distance-based fee, free above a cart subtotal
 *   validate_*()             delivery address, Sarawak postcode, MY mobile
 *   fulfilment_validate()    the full server-side check before saving
 *
 * Time zone (Q&A): the free host's server clock may be UTC or US time. An
 * outlet in Kuching opens at 8:00 AM Kuching time, so every time here is
 * created explicitly in Asia/Kuching (UTC+8) instead of trusting the
 * server's default time zone.
 */
declare(strict_types=1);

const FULFIL_TZ                 = 'Asia/Kuching';
const FULFIL_CLOSING_SOON_MIN   = 30;     // "Closing soon" badge
const DELIVERY_BASE_CENTS       = 300;    // RM3.00 covers the first 3 km
const DELIVERY_BASE_KM          = 3;
const DELIVERY_PER_KM_CENTS     = 80;     // RM0.80 for every started km after that
const DELIVERY_MAX_KM           = 10.0;   // beyond this the outlet does not deliver
const FREE_DELIVERY_MIN_CENTS   = 4000;   // free delivery from RM40.00 subtotal
const PEAK_EXTRA_MIN            = 4;      // breakfast, lunch and after-work rush
const QUEUE_MIN_PER_ORDER       = 2;      // each open order ahead adds ~2 minutes
const QUEUE_EXTRA_CAP_MIN       = 20;

function fulfil_now(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone(FULFIL_TZ));
}

/** "22:00:00" -> "10:00 PM" */
function fmt_clock(string $time): string
{
    $d = DateTimeImmutable::createFromFormat('H:i:s', strlen($time) === 5 ? $time . ':00' : $time,
        new DateTimeZone(FULFIL_TZ));
    return $d ? $d->format('g:i A') : $time;
}

/* ------------------------------------------------------------------ *
 * Opening hours
 * ------------------------------------------------------------------ */

/**
 * @param array $o  row with opens_at, closes_at, is_24h
 * @return array{code:string,label:string,detail:string,isOpen:bool,minutesToClose:?int}
 */
function outlet_status(array $o, DateTimeImmutable $now): array
{
    if ((int) $o['is_24h'] === 1) {
        return ['code' => 'open', 'label' => 'Open 24 hours', 'detail' => 'Always open',
                'isOpen' => true, 'minutesToClose' => null];
    }

    [$oh, $om] = array_map('intval', explode(':', (string) $o['opens_at']));
    [$ch, $cm] = array_map('intval', explode(':', (string) $o['closes_at']));

    $open  = $now->setTime($oh, $om);
    $close = $now->setTime($ch, $cm);
    if ($close <= $open) {
        $close = $close->modify('+1 day');          // closes after midnight
    }

    // Two windows can contain "now": today's, and yesterday's when it runs
    // past midnight (e.g. 8 AM - 12 AM checked at 12:10 AM).
    $windows = [[$open->modify('-1 day'), $close->modify('-1 day')], [$open, $close]];
    foreach ($windows as [$from, $to]) {
        if ($now >= $from && $now < $to) {
            $left = intdiv($to->getTimestamp() - $now->getTimestamp(), 60);
            $soon = $left <= FULFIL_CLOSING_SOON_MIN;
            return [
                'code'           => $soon ? 'closing_soon' : 'open',
                'label'          => $soon ? 'Closing soon' : 'Open now',
                'detail'         => 'Closes ' . $to->format('g:i A'),
                'isOpen'         => true,
                'minutesToClose' => $left,
            ];
        }
    }

    $next = $now < $open ? $open : $open->modify('+1 day');
    return [
        'code'           => 'closed',
        'label'          => 'Closed',
        'detail'         => 'Opens ' . $next->format('g:i A') . ($next->format('Ymd') === $now->format('Ymd') ? '' : ' tomorrow'),
        'isOpen'         => false,
        'minutesToClose' => null,
    ];
}

/* ------------------------------------------------------------------ *
 * Live preparation time
 * ------------------------------------------------------------------ */

/** 7:00-9:30, 12:00-14:00, 17:00-19:00 Kuching time. */
function is_peak_hour(DateTimeImmutable $now): bool
{
    $m = (int) $now->format('G') * 60 + (int) $now->format('i');
    return ($m >= 420 && $m < 570) || ($m >= 720 && $m < 840) || ($m >= 1020 && $m < 1140);
}

/**
 * Orders still being made at this outlet. Reads the FR-06/FR-09 `orders`
 * table when it exists; until a teammate creates it, the query fails and
 * the queue simply counts as 0, so this module works on its own.
 */
function outlet_queue_count(int $outletId): int
{
    try {
        return (int) db_run(
            "SELECT COUNT(*) FROM orders
              WHERE outlet_id = :oid AND status IN ('Pending', 'Preparing')",
            [':oid' => $outletId]
        )->fetchColumn();
    } catch (PDOException $e) {
        return 0;                                  // table not created yet
    }
}

/** @return array{minutes:int,busy:string,label:string} */
function outlet_prep(int $baseMinutes, bool $peak, int $queue): array
{
    $extra   = ($peak ? PEAK_EXTRA_MIN : 0) + min($queue * QUEUE_MIN_PER_ORDER, QUEUE_EXTRA_CAP_MIN);
    $minutes = $baseMinutes + $extra;
    $busy    = $extra === 0 ? 'quiet' : ($extra <= 8 ? 'moderate' : 'busy');
    return [
        'minutes' => $minutes,
        'busy'    => $busy,
        'label'   => ['quiet' => 'Quiet', 'moderate' => 'Moderate', 'busy' => 'Busy'][$busy],
    ];
}

/* ------------------------------------------------------------------ *
 * Reading outlets  (prepared statements throughout)
 * ------------------------------------------------------------------ */

function outlets_load(?int $onlyId = null): array
{
    $sql = 'SELECT o.id, o.name, o.city, d.address, d.phone, d.opens_at, d.closes_at,
                   d.is_24h, d.base_prep_min, d.accepts_delivery
              FROM outlets o
              JOIN outlet_details d ON d.outlet_id = o.id
             WHERE o.is_active = 1';
    $params = [];
    if ($onlyId !== null) {
        $sql .= ' AND o.id = :id';
        $params[':id'] = $onlyId;
    }
    $sql .= ' ORDER BY o.city, o.name';
    return db_run($sql, $params)->fetchAll();
}

/** One outlet as the browser sees it, with its live status. */
function outlet_public(array $o, DateTimeImmutable $now, bool $withQueue = true): array
{
    $status = outlet_status($o, $now);
    $prep   = outlet_prep((int) $o['base_prep_min'], is_peak_hour($now),
                          $withQueue ? outlet_queue_count((int) $o['id']) : 0);
    return [
        'id'              => (int) $o['id'],
        'name'            => $o['name'],
        'city'            => $o['city'],
        'address'         => $o['address'],
        'phone'           => $o['phone'],
        'hours'           => (int) $o['is_24h'] === 1
                               ? 'Open 24 hours'
                               : fmt_clock((string) $o['opens_at']) . ' - ' . fmt_clock((string) $o['closes_at']),
        'acceptsDelivery' => (bool) $o['accepts_delivery'],
        'status'          => $status,
        'prep'            => $prep,
    ];
}

function zones_for_outlet(int $outletId): array
{
    $rows = db_run(
        'SELECT id, area_name, postcode, distance_km
           FROM delivery_zones
          WHERE outlet_id = :oid
       ORDER BY distance_km',
        [':oid' => $outletId]
    )->fetchAll();

    return array_map(static fn(array $r): array => [
        'id'         => (int) $r['id'],
        'area'       => $r['area_name'],
        'postcode'   => $r['postcode'],
        'distanceKm' => (float) $r['distance_km'],
    ], $rows);
}

/* ------------------------------------------------------------------ *
 * Delivery fee  (same formula is mirrored in assets/js/fulfilment.js for
 * the instant preview; this one is the one that is saved)
 * ------------------------------------------------------------------ */

/**
 * @return array{inRange:bool,feeCents:int,fee:string,baseCents:int,distanceCents:int,free:bool,toFreeCents:int}
 */
function delivery_fee_cents(float $km, int $subtotalCents = 0): array
{
    if ($km <= 0 || $km > DELIVERY_MAX_KM) {
        return ['inRange' => false, 'feeCents' => 0, 'fee' => '0.00', 'baseCents' => 0,
                'distanceCents' => 0, 'free' => false, 'toFreeCents' => 0];
    }
    $extraKm       = max(0, (int) ceil($km - DELIVERY_BASE_KM));
    $distanceCents = $extraKm * DELIVERY_PER_KM_CENTS;
    $fee           = DELIVERY_BASE_CENTS + $distanceCents;
    $free          = $subtotalCents >= FREE_DELIVERY_MIN_CENTS;

    return [
        'inRange'       => true,
        'feeCents'      => $free ? 0 : $fee,
        'fee'           => cents_rm($free ? 0 : $fee),
        'baseCents'     => DELIVERY_BASE_CENTS,
        'distanceCents' => $distanceCents,
        'free'          => $free,
        'toFreeCents'   => max(0, FREE_DELIVERY_MIN_CENTS - $subtotalCents),
    ];
}

/** Prep + ride (about 3 min per km in town) + 5 min hand-over. */
function delivery_eta_minutes(int $prepMinutes, float $km): int
{
    return $prepMinutes + (int) ceil($km * 3) + 5;
}

/* ------------------------------------------------------------------ *
 * Field rules (EI-03 delivery address input)
 * ------------------------------------------------------------------ */

/** Sarawak postcodes run 93000-98999. Five digits, nothing else. */
function validate_postcode_sarawak(string $pc): ?string
{
    if ($pc === '') {
        return 'Postcode is required.';
    }
    if (!preg_match('/^\d{5}$/', $pc)) {
        return 'Postcode must be exactly 5 digits.';
    }
    $n = (int) $pc;
    if ($n < 93000 || $n > 98999) {
        return 'We only deliver within Sarawak (postcodes 93000-98999).';
    }
    return null;
}

/** Spaces and dashes are allowed while typing; stored as 0123456789. */
function normalise_my_mobile(string $phone): string
{
    $digits = preg_replace('/[\s\-]/', '', $phone) ?? '';
    if (str_starts_with($digits, '+60')) {
        $digits = '0' . substr($digits, 3);
    } elseif (str_starts_with($digits, '60')) {
        $digits = '0' . substr($digits, 2);
    }
    return $digits;
}

/** Malaysian mobile: 01X followed by 7-8 digits (010-019, 011 has 8). */
function validate_my_mobile(string $phone): ?string
{
    if ($phone === '') {
        return 'Phone number is required so the rider can reach you.';
    }
    if (!preg_match('/^01\d{8,9}$/', normalise_my_mobile($phone))) {
        return 'Enter a Malaysian mobile number, for example 012-345 6789.';
    }
    return null;
}

/**
 * House / unit number + street. 10-150 characters; letters, digits, spaces
 * and , . # / - ' ( ) & only; must contain a number so the rider can find
 * the door.
 */
function validate_address_line(string $a): ?string
{
    if ($a === '') {
        return 'Delivery address is required.';
    }
    if (mb_strlen($a) < 10 || mb_strlen($a) > 150) {
        return 'Address must be between 10 and 150 characters.';
    }
    if (!preg_match("/^[\\p{L}\\p{N} ,.#\\/'()&-]+$/u", $a)) {
        return 'Address may use letters, numbers, spaces and , . # / - \' ( ) & only.';
    }
    if (!preg_match('/\d/', $a)) {
        return 'Include your house, lot or unit number.';
    }
    return null;
}

/* ------------------------------------------------------------------ *
 * Full server-side validation before saving the selection
 * ------------------------------------------------------------------ */

/**
 * @param array $in  raw POST fields (already clean()-ed by the endpoint)
 * @return array{ok:bool,errors:array<string,string>,data?:array}
 */
function fulfilment_validate(array $in, DateTimeImmutable $now, int $subtotalCents): array
{
    $errors = [];

    // Whitelist: anything other than these two words is refused.
    $mode = in_array($in['mode'] ?? '', ['pickup', 'delivery'], true) ? $in['mode'] : null;
    if ($mode === null) {
        $errors['mode'] = 'Choose pickup or delivery.';
    }

    $outletId = filter_var($in['outlet_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $outlet   = $outletId ? (outlets_load((int) $outletId)[0] ?? null) : null;
    if (!$outlet) {
        $errors['outlet_id'] = 'Choose an outlet from the list.';
        return ['ok' => false, 'errors' => $errors];
    }

    $pub = outlet_public($outlet, $now);
    if (!$pub['status']['isOpen']) {
        $errors['outlet_id'] = $outlet['name'] . ' is closed right now (' . $pub['status']['detail'] . ').';
    }

    $data = [
        'mode'            => $mode,
        'outlet_id'       => $pub['id'],
        'outlet_name'     => $pub['name'],
        'outlet_address'  => $pub['address'],
        'zone_id'         => null,
        'area'            => null,
        'recipient_name'  => null,
        'recipient_phone' => null,
        'address_line'    => null,
        'postcode'        => null,
        'distance_km'     => null,
        'delivery_fee'    => '0.00',
        'fee_cents'       => 0,
        'free_delivery'   => false,
        'prep_minutes'    => $pub['prep']['minutes'],
        'eta_minutes'     => $pub['prep']['minutes'],
    ];

    if ($mode === 'delivery') {
        if (!$pub['acceptsDelivery']) {
            $errors['outlet_id'] = $outlet['name'] . ' is pickup only. Choose another outlet or switch to pickup.';
        }

        $name  = (string) ($in['recipient_name'] ?? '');
        $phone = (string) ($in['recipient_phone'] ?? '');
        $addr  = (string) ($in['address_line'] ?? '');
        $pc    = (string) ($in['postcode'] ?? '');

        if (($e = validate_full_name($name)) !== null)         { $errors['recipient_name']  = $e; }
        if (($e = validate_my_mobile($phone)) !== null)        { $errors['recipient_phone'] = $e; }
        if (($e = validate_address_line($addr)) !== null)      { $errors['address_line']    = $e; }
        if (($e = validate_postcode_sarawak($pc)) !== null)    { $errors['postcode']        = $e; }

        // The zone must belong to THIS outlet and match the postcode typed,
        // so the distance (and therefore the fee) cannot be picked freely.
        $zoneId = filter_var($in['zone_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $zone   = null;
        if ($zoneId) {
            $zone = db_run(
                'SELECT id, area_name, postcode, distance_km
                   FROM delivery_zones
                  WHERE id = :zid AND outlet_id = :oid',
                [':zid' => $zoneId, ':oid' => $pub['id']]
            )->fetch() ?: null;
        }
        if (!$zone) {
            $errors['zone_id'] = 'Choose your area from the list for this outlet.';
        } elseif (!isset($errors['postcode']) && $zone['postcode'] !== $pc) {
            $errors['postcode'] = 'Postcode does not match ' . $zone['area_name'] . ' (' . $zone['postcode'] . ').';
        }

        if ($zone) {
            $km  = (float) $zone['distance_km'];
            $fee = delivery_fee_cents($km, $subtotalCents);
            if (!$fee['inRange']) {
                $errors['zone_id'] = 'This area is outside the ' . DELIVERY_MAX_KM . ' km delivery radius.';
            }
            $data = array_merge($data, [
                'zone_id'         => (int) $zone['id'],
                'area'            => $zone['area_name'],
                'recipient_name'  => $name,
                'recipient_phone' => normalise_my_mobile($phone),
                'address_line'    => $addr,
                'postcode'        => $pc,
                'distance_km'     => $km,
                'delivery_fee'    => $fee['fee'],
                'fee_cents'       => $fee['feeCents'],
                'free_delivery'   => $fee['free'],
                'eta_minutes'     => delivery_eta_minutes($pub['prep']['minutes'], $km),
            ]);
        }
    }

    return $errors
        ? ['ok' => false, 'errors' => $errors]
        : ['ok' => true, 'errors' => [], 'data' => $data];
}
