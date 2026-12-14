<?php
/**
 * MF-04 Cart & Order Summary  (FR-05)
 * Owner: Member 4 - Shopping Cart
 *
 * Builds on Member 3's hand-off (includes/cart_store.php). Items are ADDED
 * by api/cart-add.php; this file lets the customer review, change quantity,
 * remove, and see subtotal / delivery fee / total.
 *
 *   cart_parse_quantity()   pure   FR-05 AC-2 validation rules
 *   cart_totals()           pure   subtotal + delivery fee + total, in sen
 *   cart_blockers()         pure   why checkout (FR-06) is not allowed yet
 *   cart_selections_from_options() pure  rebuild a quote request from a saved line
 *   cart_reprice()          DB     re-prices every line from today's menu
 *   cart_update_quantity() / cart_remove_item() / cart_clear()   DB writes
 *   cart_view()             DB     the one JSON shape the cart page renders
 *
 * Money is integer sen throughout (same as customize.php), so a total can
 * never drift by a sen.
 *
 * Every write is  WHERE id = :id AND user_id = :uid  so a customer can only
 * ever touch their own lines (object-level access, FR-07 AC-2 style).
 */
declare(strict_types=1);

require_once __DIR__ . '/customize.php';
require_once __DIR__ . '/fulfilment.php';
require_once __DIR__ . '/cart_store.php';

/* ------------------------------------------------------------------ *
 * Quantity validation  (FR-05 AC-2, NFR-05)
 * ------------------------------------------------------------------ */

/**
 * "Positive integer updates recalculate. Zero or removal removes the item.
 *  Negative, fractional and non-numeric quantities trigger validation
 *  feedback."
 *
 * @return array{ok:bool, qty:?int, remove:bool, error:?string}
 */
function cart_parse_quantity(mixed $raw): array
{
    $fail = static fn(string $msg): array =>
        ['ok' => false, 'qty' => null, 'remove' => false, 'error' => $msg];

    if (is_int($raw)) {
        $raw = (string) $raw;
    }
    if (!is_string($raw)) {
        return $fail('Enter a quantity.');
    }
    $s = trim($raw);
    if ($s === '') {
        return $fail('Enter a quantity.');
    }
    if (preg_match('/^-\d+(?:[.,]\d+)?$/', $s)) {
        return $fail('Quantity cannot be negative. Use Remove to take a drink out.');
    }
    if (preg_match('/^\d*[.,]\d+$/', $s)) {
        return $fail('Quantity must be a whole number, not a fraction.');
    }
    if (!preg_match('/^\d+$/', $s)) {
        return $fail('Quantity must be a number, for example 2.');
    }

    // Digits only from here. Guard against absurdly long input before (int).
    $trimmed = ltrim($s, '0');
    if ($trimmed === '') {
        return ['ok' => true, 'qty' => 0, 'remove' => true, 'error' => null];
    }
    if (strlen($trimmed) > 3 || (int) $trimmed > CUSTOMIZE_QTY_MAX) {
        return $fail('You can order at most ' . CUSTOMIZE_QTY_MAX . ' of one drink.');
    }
    return ['ok' => true, 'qty' => (int) $trimmed, 'remove' => false, 'error' => null];
}

/* ------------------------------------------------------------------ *
 * Totals and checkout readiness (pure)
 * ------------------------------------------------------------------ */

/**
 * @param array<int,array> $items  each with available, quantity, line_cents
 * @param ?array           $f      fulfilment from cart_snapshot()
 * @return array{subtotalCents:int,count:int,feeCents:int,free:bool,toFreeCents:int,inRange:bool,totalCents:int}
 */
function cart_totals(array $items, ?array $f): array
{
    $sub   = 0;
    $count = 0;
    foreach ($items as $i) {
        if (!empty($i['available'])) {          // unavailable lines are not charged
            $sub   += (int) $i['line_cents'];
            $count += (int) $i['quantity'];
        }
    }

    $fee = 0; $free = false; $toFree = 0; $inRange = true;
    if ($f !== null && ($f['mode'] ?? '') === 'delivery' && $sub > 0) {
        // The free-delivery rule depends on the subtotal, so the fee is
        // recomputed here every time and never read back from storage.
        $d       = delivery_fee_cents((float) ($f['distance_km'] ?? 0), $sub);
        $inRange = $d['inRange'];
        $fee     = $d['feeCents'];
        $free    = $d['free'];
        $toFree  = $d['toFreeCents'];
    }

    return [
        'subtotalCents' => $sub,
        'count'         => $count,
        'feeCents'      => $fee,
        'free'          => $free,
        'toFreeCents'   => $toFree,
        'inRange'       => $inRange,
        'totalCents'    => $sub + $fee,
    ];
}

/** Reasons the customer cannot go to checkout yet (FR-04 AC-3, FR-02 AC-2). */
function cart_blockers(array $items, ?array $f, array $totals): array
{
    $why = [];

    $gone = [];
    foreach ($items as $i) {
        if (empty($i['available'])) {
            $gone[] = (string) $i['name'];
        }
    }
    if ($gone) {
        $why[] = 'No longer available: ' . implode(', ', $gone) . '. Remove it to continue.';
    } elseif ($totals['count'] === 0) {
        $why[] = 'Your cart is empty. Add a drink to continue.';
    }

    if ($totals['count'] > 0) {
        if ($f === null) {
            $why[] = 'Choose pickup or delivery and an outlet before checkout.';
        } elseif (!$totals['inRange']) {
            $why[] = 'Your delivery area is outside the delivery range. Choose another outlet or pickup.';
        }
    }
    return $why;
}

/* ------------------------------------------------------------------ *
 * Re-pricing from today's menu
 * ------------------------------------------------------------------ */

/**
 * Turn the saved option lines ([{group, code}, ...]) back into the
 * {"group":"code","addons":["a","b"]} shape that customize_quote() reads.
 */
function cart_selections_from_options(array $options, array $cat): array
{
    $sel = [];
    foreach ($options as $o) {
        $g = (string) ($o['group'] ?? '');
        $c = (string) ($o['code'] ?? '');
        if ($g === '' || $c === '' || !isset($cat['groups'][$g])) {
            continue;
        }
        if ($cat['groups'][$g]['selection'] === 'multi') {
            $sel[$g][] = $c;
        } else {
            $sel[$g] = $c;
        }
    }
    return $sel;
}

/**
 * Re-price every line with customize_quote(), the same authority that priced
 * it when it was added. A menu price change or a deactivated product is
 * therefore visible in the cart, not first discovered at payment (FR-06).
 *
 * @param array<int,array> $items from cart_snapshot()['items']
 * @return array<int,array> same items plus: available, price_changed, previous_cents
 */
function cart_reprice(array $items): array
{
    $uid   = (int) current_user_id();
    $cache = [];
    $out   = [];

    foreach ($items as $item) {
        $pid = (int) $item['product_id'];
        if (!array_key_exists($pid, $cache)) {
            $cache[$pid] = catalogue_load($pid);        // null = off the menu
        }
        $cat = $cache[$pid];

        $item['available']      = false;
        $item['price_changed']  = false;
        $item['previous_cents'] = null;

        if ($cat !== null) {
            $quote = customize_quote(
                $cat,
                cart_selections_from_options($item['options'], $cat),
                $item['quantity'],
                (string) $item['note']
            );
            if ($quote['ok']) {
                $item['available'] = true;
                $newUnit = (int) $quote['item']['unit_cents'];
                if ($newUnit !== (int) $item['unit_cents']) {
                    $item['price_changed']  = true;
                    $item['previous_cents'] = (int) $item['unit_cents'];
                    $item['unit_cents']     = $newUnit;
                    $item['unit_price']     = cents_rm($newUnit);
                    $item['line_cents']     = $newUnit * (int) $item['quantity'];
                    $item['line_total']     = cents_rm($item['line_cents']);
                    db_run(
                        'UPDATE cart_items SET unit_price = :up, line_total = :lt
                          WHERE id = :id AND user_id = :uid',
                        [':up' => cents_rm($newUnit), ':lt' => $item['line_total'],
                         ':id' => (int) $item['id'], ':uid' => $uid]
                    );
                }
            }
        }
        $out[] = $item;
    }
    return $out;
}

/* ------------------------------------------------------------------ *
 * Writes (all scoped to the signed-in customer)
 * ------------------------------------------------------------------ */

function cart_item_owned(int $lineId): bool
{
    return (bool) db_run(
        'SELECT 1 FROM cart_items WHERE id = :id AND user_id = :uid',
        [':id' => $lineId, ':uid' => (int) current_user_id()]
    )->fetchColumn();
}

/** $qty is already validated to 1..CUSTOMIZE_QTY_MAX by cart_parse_quantity(). */
function cart_update_quantity(int $lineId, int $qty): void
{
    db_run(
        'UPDATE cart_items
            SET quantity = :q, line_total = unit_price * :q2
          WHERE id = :id AND user_id = :uid',
        [':q' => $qty, ':q2' => $qty, ':id' => $lineId, ':uid' => (int) current_user_id()]
    );
}

function cart_remove_item(int $lineId): void
{
    db_run(
        'DELETE FROM cart_items WHERE id = :id AND user_id = :uid',
        [':id' => $lineId, ':uid' => (int) current_user_id()]
    );
}

/** Empties the items but keeps the saved outlet / fulfilment choice. */
function cart_clear(): void
{
    db_run('DELETE FROM cart_items WHERE user_id = :uid', [':uid' => (int) current_user_id()]);
}

/* ------------------------------------------------------------------ *
 * The one function the cart page needs
 * ------------------------------------------------------------------ */

function cart_view(): array
{
    $snap   = cart_snapshot();
    $items  = cart_reprice($snap['items']);
    $f      = $snap['fulfilment'];
    $totals = cart_totals($items, $f);

    // Keep the stored fee in step with the subtotal so anything that reads
    // cart_fulfilment directly (FR-06 should still recompute) is not stale.
    if ($f !== null && $f['mode'] === 'delivery' && $totals['subtotalCents'] > 0
        && $totals['inRange'] && cents_rm($totals['feeCents']) !== $f['delivery_fee']) {
        db_run('UPDATE cart_fulfilment SET delivery_fee = :fee WHERE user_id = :uid',
            [':fee' => cents_rm($totals['feeCents']), ':uid' => (int) current_user_id()]);
        $f['delivery_fee'] = cents_rm($totals['feeCents']);
    }

    $blockers = cart_blockers($items, $f, $totals);

    return [
        'items' => array_map(static fn(array $i): array => [
            'id'           => (int) $i['id'],
            'productId'    => (int) $i['product_id'],
            'name'         => $i['name'],
            'image'        => $i['image'],
            'quantity'     => (int) $i['quantity'],
            'unitCents'    => (int) $i['unit_cents'],
            'unitPrice'    => cents_rm((int) $i['unit_cents']),
            'lineCents'    => (int) $i['line_cents'],
            'lineTotal'    => cents_rm((int) $i['line_cents']),
            'options'      => $i['options'],
            'summary'      => $i['summary'],
            'note'         => $i['note'],
            'available'    => $i['available'],
            'priceChanged' => $i['price_changed'],
            'previousCents'=> $i['previous_cents'],
        ], $items),
        'count'         => $totals['count'],
        'subtotalCents' => $totals['subtotalCents'],
        'subtotal'      => cents_rm($totals['subtotalCents']),
        'feeCents'      => $totals['feeCents'],
        'deliveryFee'   => cents_rm($totals['feeCents']),
        'freeDelivery'  => $totals['free'],
        'toFreeCents'   => $totals['toFreeCents'],
        'freeFromCents' => FREE_DELIVERY_MIN_CENTS,
        'totalCents'    => $totals['totalCents'],
        'total'         => cents_rm($totals['totalCents']),
        'fulfilment'    => $f === null ? null : [
            'mode'        => $f['mode'],
            'outletName'  => $f['outlet_name'] ?? '',
            'area'        => $f['area'] ?? null,
            'addressLine' => $f['address_line'] ?? null,
            'postcode'    => $f['postcode'] ?? null,
            'prepMinutes' => (int) $f['prep_minutes'],
            'etaMinutes'  => (int) $f['eta_minutes'],
        ],
        'canCheckout'   => $blockers === [],
        'blockers'      => $blockers,
        'limits'        => ['qtyMin' => CUSTOMIZE_QTY_MIN, 'qtyMax' => CUSTOMIZE_QTY_MAX],
    ];
}
