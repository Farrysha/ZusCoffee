<?php
/**
 * Cart hand-off store  -  Member 3 (FR-03/FR-04) -> Member 4 (FR-05 Cart)
 * Owner: Member 3 - Nurirzam Zeana Binti Muhammad Zamri (102885)
 *
 * WHO MAY SAVE (SRS: a guest may browse only)
 *   Registered Customer (permission cart.manage)
 *       MySQL  cart_items       one row per customised drink
 *       MySQL  cart_fulfilment  one row per customer
 *       and a mirror in $_SESSION['cart'] so a page can read it without a query
 *   Guest (not logged in)
 *       VIEW ONLY: may open the pages, try the options and see the live
 *       price and outlet status, but nothing is saved. The endpoints answer
 *       401 "Please log in" and the page shows a "Log in to order" button.
 *   Outlet Staff / Administrator
 *       VIEW ONLY as well, answered 403 (staff is not a customer, FR-09 AC-3)
 *
 * THE CONTRACT MEMBER 4 CAN RELY ON  -  call cart_snapshot():
 *
 *   [
 *     'source'     => 'database' | 'none',
 *     'count'      => 3,                       // total cups
 *     'subtotal'   => '37.70',  'subtotal_cents' => 3770,
 *     'items'      => [
 *        [
 *          'id'         => 12,                   // cart_items.id
 *          'item_hash'  => 'sha256...',          // stable key of this exact drink
 *          'product_id' => 1,
 *          'name'       => 'CEO Latte',
 *          'image'      => 'iced-latte.svg',
 *          'quantity'   => 2,
 *          'unit_price' => '15.90', 'unit_cents' => 1590,
 *          'line_total' => '31.80', 'line_cents' => 3180,
 *          'options'    => [ ['group'=>'size','groupLabel'=>'Cup Size',
 *                             'code'=>'large','label'=>'Large','delta'=>'2.00'], ... ],
 *          'summary'    => 'Iced, Large, Extra Shot, Less Sugar, Oat Milk',
 *          'note'       => 'Less ice please',
 *        ], ...
 *     ],
 *     'fulfilment' => null | [
 *          'mode' => 'pickup'|'delivery', 'outlet_id' => 3, 'outlet_name' => '...',
 *          'zone_id', 'area', 'recipient_name', 'recipient_phone',
 *          'address_line', 'postcode', 'distance_km',
 *          'delivery_fee' => '3.80', 'prep_minutes' => 12, 'eta_minutes' => 39,
 *     ],
 *   ]
 *
 * Prices in the cart were computed on the server (includes/customize.php).
 * At checkout, FR-06 should still re-price with customize_quote() and
 * recompute the fee with delivery_fee_cents(), because menu prices or the
 * cart subtotal may have changed since the item was added.
 */
declare(strict_types=1);

require_once __DIR__ . '/customize.php';

const CART_MAX_LINES = 20;     // distinct drinks per cart

function cart_session_init(): void
{
    if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
        $_SESSION['cart'] = ['version' => 1, 'items' => [], 'fulfilment' => null];
    }
}

/** 'database' for a logged-in customer; null for everyone else (view only). */
function cart_target(): ?string
{
    return (can('cart.manage') && current_user_id() !== null) ? 'database' : null;
}

/**
 * What the page should do with its order button:
 *   'database' customer -> button works
 *   'login'    guest    -> button becomes "Log in to order"
 *   'blocked'  staff / admin -> button disabled
 */
function cart_mode(): string
{
    if (cart_target() !== null) {
        return 'database';
    }
    return is_logged_in() ? 'blocked' : 'login';
}

/**
 * Endpoint guard for anything that saves. Guest -> 401 (log in first),
 * staff/admin -> 403. Both are written to the team's audit log.
 */
function cart_require_customer(string $action): void
{
    if (cart_target() !== null) {
        return;
    }
    log_auth_event(current_user_id(), 'access_denied', $action . ' as ' . current_role());
    if (!is_logged_in()) {
        json_fail('Please log in or register as a customer to order.', [], 401);
    }
    json_fail('Staff and administrator accounts cannot order. Log in as a customer.', [], 403);
}

/* ------------------------------------------------------------------ *
 * Items
 * ------------------------------------------------------------------ */

/**
 * Add one priced item (from customize_quote()) to the customer's cart.
 * Same drink + same options +
 * same note = same item_hash, so the quantity grows instead of duplicating.
 *
 * @return array{quantity:int,source:string,capped:bool}
 */
function cart_add_item(array $item): array
{
    cart_session_init();
    if (cart_target() === null) {
        throw new RuntimeException('Only a logged-in customer can hold a cart.');
    }

    $uid = (int) current_user_id();
    $pdo = db();
    $pdo->beginTransaction();                   // read-then-write as one unit
    try {
        // FOR UPDATE locks this row so two fast clicks cannot both read
        // quantity=1 and both write 2.
        $row = db_run(
            'SELECT id, quantity FROM cart_items
              WHERE user_id = :uid AND item_hash = :h FOR UPDATE',
            [':uid' => $uid, ':h' => $item['item_hash']]
        )->fetch();

        if ($row) {
            $wanted = (int) $row['quantity'] + $item['quantity'];
            $qty    = min($wanted, CUSTOMIZE_QTY_MAX);
            db_run(
                'UPDATE cart_items
                    SET quantity = :q, unit_price = :up, line_total = :lt
                  WHERE id = :id AND user_id = :uid',
                [
                    ':q'   => $qty,
                    ':up'  => $item['unit_price'],          // refresh to today's price
                    ':lt'  => cents_rm($item['unit_cents'] * $qty),
                    ':id'  => (int) $row['id'],
                    ':uid' => $uid,                          // ownership in the WHERE too
                ]
            );
        } else {
            $lines = (int) db_run('SELECT COUNT(*) FROM cart_items WHERE user_id = :uid',
                [':uid' => $uid])->fetchColumn();
            if ($lines >= CART_MAX_LINES) {
                throw new LengthException('Your cart already has ' . CART_MAX_LINES . ' different items.');
            }
            $wanted = $qty = $item['quantity'];
            db_run(
                'INSERT INTO cart_items
                    (user_id, product_id, product_name, quantity, unit_price, line_total,
                     options_json, options_summary, barista_note, item_hash)
                 VALUES (:uid, :pid, :name, :q, :up, :lt, :opts, :sum, :note, :h)',
                [
                    ':uid'  => $uid,
                    ':pid'  => $item['product_id'],
                    ':name' => $item['name'],
                    ':q'    => $qty,
                    ':up'   => $item['unit_price'],
                    ':lt'   => $item['line_total'],
                    ':opts' => json_encode($item['options'], JSON_UNESCAPED_UNICODE),
                    ':sum'  => mb_substr($item['summary'], 0, 255),
                    ':note' => $item['note'] !== '' ? $item['note'] : null,
                    ':h'    => $item['item_hash'],
                ]
            );
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    cart_snapshot();                             // refresh the session mirror
    return ['quantity' => $qty, 'source' => 'database', 'capped' => $wanted > $qty];
}

/** The exact array stored per item in $_SESSION['cart']['items']. */
function cart_session_item(array $item, int $qty, ?int $id = null): array
{
    return [
        'id'         => $id,
        'item_hash'  => $item['item_hash'],
        'product_id' => (int) $item['product_id'],
        'name'       => $item['name'],
        'image'      => $item['image'] ?? 'logo-monogram.svg',
        'quantity'   => $qty,
        'unit_price' => cents_rm((int) $item['unit_cents']),
        'unit_cents' => (int) $item['unit_cents'],
        'line_total' => cents_rm((int) $item['unit_cents'] * $qty),
        'line_cents' => (int) $item['unit_cents'] * $qty,
        'options'    => $item['options'],
        'summary'    => $item['summary'],
        'note'       => (string) ($item['note'] ?? ''),
    ];
}

/* ------------------------------------------------------------------ *
 * Fulfilment
 * ------------------------------------------------------------------ */

/** Save the validated selection from fulfilment_validate(). */
function cart_save_fulfilment(array $f): string
{
    cart_session_init();
    $target = cart_target();
    if ($target === null) {
        throw new RuntimeException('Only a logged-in customer can place orders.');
    }

    $keep = array_intersect_key($f, array_flip([
        'mode', 'outlet_id', 'outlet_name', 'outlet_address', 'zone_id', 'area',
        'recipient_name', 'recipient_phone', 'address_line', 'postcode',
        'distance_km', 'delivery_fee', 'prep_minutes', 'eta_minutes',
    ]));
    $_SESSION['cart']['fulfilment'] = $keep + ['saved_at' => date(DATE_ATOM)];

    if ($target === 'database') {
        // One row per customer: delete-then-insert keeps it portable
        // (no MySQL-only ON DUPLICATE KEY) and both run in one transaction.
        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_run('DELETE FROM cart_fulfilment WHERE user_id = :uid', [':uid' => current_user_id()]);
            db_run(
                'INSERT INTO cart_fulfilment
                    (user_id, mode, outlet_id, zone_id, recipient_name, recipient_phone,
                     address_line, postcode, distance_km, delivery_fee, prep_minutes, eta_minutes)
                 VALUES (:uid, :mode, :oid, :zid, :rn, :rp, :addr, :pc, :km, :fee, :prep, :eta)',
                [
                    ':uid'  => current_user_id(),
                    ':mode' => $f['mode'],
                    ':oid'  => $f['outlet_id'],
                    ':zid'  => $f['zone_id'],
                    ':rn'   => $f['recipient_name'],
                    ':rp'   => $f['recipient_phone'],
                    ':addr' => $f['address_line'],
                    ':pc'   => $f['postcode'],
                    ':km'   => $f['distance_km'],
                    ':fee'  => $f['delivery_fee'],
                    ':prep' => $f['prep_minutes'],
                    ':eta'  => $f['eta_minutes'],
                ]
            );
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
    return $target;
}

/* ------------------------------------------------------------------ *
 * Reading - the one function the cart page needs
 * ------------------------------------------------------------------ */

function cart_snapshot(): array
{
    cart_session_init();
    $target = cart_target();

    if ($target === 'database') {
        $uid  = (int) current_user_id();
        $rows = db_run(
            'SELECT id, product_id, product_name, quantity, unit_price, options_json,
                    options_summary, barista_note, item_hash
               FROM cart_items
              WHERE user_id = :uid
           ORDER BY created_at, id',
            [':uid' => $uid]
        )->fetchAll();

        $items = [];
        foreach ($rows as $r) {
            $opts = json_decode((string) $r['options_json'], true) ?: [];
            $hot  = in_array('hot', array_column($opts, 'code'), true);
            $iced = in_array('iced', array_column($opts, 'code'), true);
            $items[$r['item_hash']] = cart_session_item([
                'item_hash'  => $r['item_hash'],
                'product_id' => $r['product_id'],
                'name'       => $r['product_name'],
                'image'      => $hot ? 'hot-latte.svg' : ($iced ? 'iced-latte.svg' : 'logo-monogram.svg'),
                'unit_cents' => money_cents($r['unit_price']),
                'options'    => $opts,
                'summary'    => $r['options_summary'],
                'note'       => (string) $r['barista_note'],
            ], (int) $r['quantity'], (int) $r['id']);
        }
        $_SESSION['cart']['items'] = $items;     // keep the mirror in step

        $f = db_run(
            'SELECT cf.mode, cf.outlet_id, o.name AS outlet_name, d.address AS outlet_address,
                    cf.zone_id, z.area_name AS area, cf.recipient_name, cf.recipient_phone,
                    cf.address_line, cf.postcode, cf.distance_km, cf.delivery_fee,
                    cf.prep_minutes, cf.eta_minutes
               FROM cart_fulfilment cf
               JOIN outlets o              ON o.id = cf.outlet_id
          LEFT JOIN outlet_details d       ON d.outlet_id = cf.outlet_id
          LEFT JOIN delivery_zones z       ON z.id = cf.zone_id
              WHERE cf.user_id = :uid',
            [':uid' => $uid]
        )->fetch();
        $_SESSION['cart']['fulfilment'] = $f ?: null;
    }

    $items    = array_values($_SESSION['cart']['items']);
    $count    = array_sum(array_column($items, 'quantity'));
    $subtotal = array_sum(array_column($items, 'line_cents'));

    $f = $_SESSION['cart']['fulfilment'];
    if (is_array($f)) {
        $f['outlet_id']    = (int) $f['outlet_id'];
        $f['zone_id']      = $f['zone_id'] !== null ? (int) $f['zone_id'] : null;
        $f['distance_km']  = $f['distance_km'] !== null ? (float) $f['distance_km'] : null;
        $f['delivery_fee'] = cents_rm(money_cents($f['delivery_fee'] ?? 0));
        $f['prep_minutes'] = (int) $f['prep_minutes'];
        $f['eta_minutes']  = (int) $f['eta_minutes'];
    }

    return [
        'source'         => $target ?? 'none',
        'count'          => (int) $count,
        'subtotal'       => cents_rm((int) $subtotal),
        'subtotal_cents' => (int) $subtotal,
        'items'          => $items,
        'fulfilment'     => is_array($f) ? $f : null,
    ];
}
