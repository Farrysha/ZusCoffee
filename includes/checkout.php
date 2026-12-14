<?php
/**
 * FR-06  Dummy checkout and simulated payment  (MF-04, EI-01, C-01, NFR-03)
 * Owner: Member 5 - Darrel Deo Jaip (106946)
 *
 * What this does
 *   - Re-prices the customer's cart with customize_quote() and
 *     delivery_fee_cents() so the browser total is never trusted.
 *   - Simulates a card payment. The only accepted numbers are the two
 *     demo cards. The full card number and the CVC are never stored.
 *   - A successful payment writes ONE row in `orders` (status Pending),
 *     copies the lines into `order_items`, and then empties the cart.
 *   - A declined or cancelled payment writes nothing to `orders` and
 *     does not touch cart_items / cart_fulfilment.
 *   - The same checkout token cannot create a second order. Rapid
 *     repeat clicks replay the first result (NFR-03). The token row is
 *     locked with SELECT ... FOR UPDATE, and orders.idempotency_token
 *     is UNIQUE as a second lock.
 *
 * Install: import database/schema_fr06.sql after the team's schema
 * and schema_fr03_fr04.sql.
 *
 * Member 6 reads `orders` + `order_items`. New orders start as Pending.
 * outlet_queue_count() in includes/fulfilment.php already counts
 * Pending and Preparing.
 */
declare(strict_types=1);

require_once __DIR__ . '/validate.php';
require_once __DIR__ . '/customize.php';
require_once __DIR__ . '/fulfilment.php';
require_once __DIR__ . '/cart_store.php';

/** Stripe-style demo numbers. Success clears the cart; decline does not. */
const CHECKOUT_PAN_SUCCESS = '4242424242424242';
const CHECKOUT_PAN_DECLINE = '4000000000000002';

/**
 * A refusal the customer can fix (bad card, empty cart, closed outlet).
 * Throwing this rolls the checkout transaction back, so the token stays open.
 */
class CheckoutReject extends RuntimeException
{
    /** @var array<string,string> */
    public array $fields;

    public int $httpStatus;

    /** @param array<string,string> $fields */
    public function __construct(string $message, array $fields = [], int $httpStatus = 422)
    {
        parent::__construct($message);
        $this->fields = $fields;
        $this->httpStatus = $httpStatus;
    }
}

/* ------------------------------------------------------------------ *
 * Pure rules (tests/selftest_checkout.php runs these with no database)
 * ------------------------------------------------------------------ */

function checkout_digits(string $raw): string
{
    return preg_replace('/\D+/', '', $raw) ?? '';
}

/** Luhn check digit. Used so a random 16-digit string is not "a card". */
function checkout_luhn_ok(string $digits): bool
{
    if ($digits === '' || !preg_match('/^\d+$/', $digits)) {
        return false;
    }
    $sum = 0;
    $alt = false;
    for ($i = strlen($digits) - 1; $i >= 0; $i--) {
        $n = (int) $digits[$i];
        if ($alt) {
            $n *= 2;
            if ($n > 9) {
                $n -= 9;
            }
        }
        $sum += $n;
        $alt = !$alt;
    }
    return $sum % 10 === 0;
}

/**
 * @return array{success:string,decline:string}
 */
function checkout_demo_cards(): array
{
    return [
        'success' => trim(chunk_split(CHECKOUT_PAN_SUCCESS, 4, ' ')),
        'decline' => trim(chunk_split(CHECKOUT_PAN_DECLINE, 4, ' ')),
    ];
}

/** @return string|null error message */
function checkout_expiry_error(string $raw, DateTimeImmutable $now): ?string
{
    if (!preg_match('/^(0[1-9]|1[0-2])\s*\/\s*(\d{2}|\d{4})$/', trim($raw), $m)) {
        return 'Enter an expiry as MM/YY.';
    }
    $month = (int) $m[1];
    $year  = (int) $m[2];
    if ($year < 100) {
        $year += 2000;
    }
    $exp = $year * 12 + $month;
    $cur = (int) $now->format('Y') * 12 + (int) $now->format('n');
    if ($exp < $cur) {
        return 'This card has expired.';
    }
    return null;
}

/**
 * Validate the simulated card. Field errors do not consume the token.
 * A decline demo card is valid input whose decision is "failed".
 *
 * @param array{card_name?:string,card_number?:string,card_expiry?:string,card_cvc?:string} $in
 * @return array{ok:bool,errors:array<string,string>,decision:?string,last4:?string}
 */
function checkout_validate_card(array $in, DateTimeImmutable $now): array
{
    $errors = [];

    if (($e = validate_full_name((string) ($in['card_name'] ?? ''))) !== null) {
        $errors['card_name'] = $e;
    }

    $pan = checkout_digits((string) ($in['card_number'] ?? ''));
    if (strlen($pan) !== 16) {
        $errors['card_number'] = 'Enter the 16-digit demo card number.';
    } elseif (!checkout_luhn_ok($pan)) {
        $errors['card_number'] = 'That card number failed the check digit.';
    } elseif ($pan !== CHECKOUT_PAN_SUCCESS && $pan !== CHECKOUT_PAN_DECLINE) {
        $errors['card_number'] = 'This prototype only accepts the two demo cards shown on the form.';
    }

    if (($e = checkout_expiry_error((string) ($in['card_expiry'] ?? ''), $now)) !== null) {
        $errors['card_expiry'] = $e;
    }

    $cvc = (string) ($in['card_cvc'] ?? '');
    if (!preg_match('/^\d{3}$/', $cvc)) {
        $errors['card_cvc'] = 'Enter the 3-digit security code.';
    }

    if ($errors) {
        return ['ok' => false, 'errors' => $errors, 'decision' => null, 'last4' => null];
    }
    if ($pan === CHECKOUT_PAN_DECLINE) {
        return ['ok' => true, 'errors' => [], 'decision' => 'failed', 'last4' => null];
    }
    return ['ok' => true, 'errors' => [], 'decision' => 'paid', 'last4' => substr($pan, -4)];
}

/**
 * What a second click on the same token is allowed to do.
 *   return_paid  the order already exists — hand that order back
 *   return_kept  decline / cancel / expiry already recorded — cart stays
 *   pay|cancel   token is still open
 *   reject       anything else
 */
function checkout_on_replay(string $storedOutcome, string $action): string
{
    if ($storedOutcome === 'paid') {
        return 'return_paid';
    }
    if (in_array($storedOutcome, ['failed', 'cancelled', 'expired'], true)) {
        return 'return_kept';
    }
    if ($storedOutcome !== 'open') {
        return 'reject';
    }
    if ($action === 'cancel') {
        return 'cancel';
    }
    if ($action === 'pay') {
        return 'pay';
    }
    return 'reject';
}

/** Failed, cancelled and expired payments must not empty the cart. */
function checkout_keeps_cart(string $outcome): bool
{
    return $outcome === 'failed' || $outcome === 'cancelled' || $outcome === 'expired';
}

function checkout_outcome_message(string $outcome, bool $duplicate, ?string $code): string
{
    if ($outcome === 'paid') {
        return $duplicate
            ? 'This payment was already recorded, so a second order was not created.'
            : 'Payment simulated. Order ' . (string) $code . ' is confirmed. No real charge was made.';
    }
    if ($outcome === 'cancelled') {
        return $duplicate
            ? 'This payment was already cancelled. Your cart was not cleared.'
            : 'Payment cancelled. Your cart has not been cleared.';
    }
    if ($outcome === 'failed') {
        return $duplicate
            ? 'This payment was already declined. Your cart was not cleared.'
            : 'Payment was declined. Your cart has not been cleared.';
    }
    if ($outcome === 'expired') {
        return 'This checkout expired. Reload the page and try again. Your cart was not cleared.';
    }
    return 'Reload the page and try again.';
}

function checkout_total_cents(int $subtotalCents, int $feeCents): int
{
    if ($subtotalCents < 0 || $feeCents < 0) {
        throw new InvalidArgumentException('Totals cannot be negative.');
    }
    return $subtotalCents + $feeCents;
}

/** ZUS + yymmdd + daily sequence. 1 -> ZUS261214001, 1000 -> ZUS2612141000. */
function checkout_order_code(string $ymd, int $seq): string
{
    if (!preg_match('/^\d{6}$/', $ymd) || $seq < 1 || $seq > 9999) {
        throw new InvalidArgumentException('Order number is out of range.');
    }
    $width = $seq > 999 ? 4 : 3;
    return 'ZUS' . $ymd . str_pad((string) $seq, $width, '0', STR_PAD_LEFT);
}

function checkout_format_when(string $stored): string
{
    $d = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $stored, new DateTimeZone(FULFIL_TZ));
    return $d ? $d->format('j M Y, g:i A') : $stored;
}

/**
 * Rebuild the option map customize_quote() expects from the cart's
 * stored lines. Single groups stay a string; multi groups become a list.
 *
 * @param array<int,mixed> $options
 * @param array<string,array> $groups
 * @return array<string,mixed>
 */
function checkout_selections_from_lines(array $options, array $groups): array
{
    $sel = [];
    foreach ($options as $line) {
        if (!is_array($line) || !isset($line['group'], $line['code'])) {
            continue;
        }
        $group = (string) $line['group'];
        $code  = (string) $line['code'];
        if (!isset($groups[$group])) {
            continue;
        }
        if (($groups[$group]['selection'] ?? '') === 'multi') {
            $sel[$group][] = $code;
        } else {
            $sel[$group] = $code;
        }
    }
    return $sel;
}

/* ------------------------------------------------------------------ *
 * Quote: server-side price, then the saved outlet is checked again
 * ------------------------------------------------------------------ */

/**
 * @return array{
 *   ok:bool, reason:?string, message:string, items:array, lines:array,
 *   errors:array, subtotal_cents:int, fee_cents:int, total_cents:int,
 *   price_changed:bool, publicFulfilment:?array, fulfilment:?array
 * }
 */
function checkout_build_quote(): array
{
    $empty = [
        'ok' => false, 'reason' => 'empty', 'message' => '',
        'items' => [], 'lines' => [], 'errors' => [],
        'subtotal_cents' => 0, 'fee_cents' => 0, 'total_cents' => 0,
        'price_changed' => false, 'publicFulfilment' => null, 'fulfilment' => null,
    ];

    $cart = cart_snapshot();
    if ((int) $cart['count'] < 1 || !$cart['items']) {
        $empty['message'] = 'Your cart is empty. Add a drink before checking out.';
        return $empty;
    }

    $items   = [];
    $lines   = [];
    $subtotal = 0;
    $changed = false;

    foreach ($cart['items'] as $item) {
        if (!is_array($item)) {
            continue;
        }
        $name = (string) ($item['name'] ?? 'Item');
        $cat  = catalogue_load((int) ($item['product_id'] ?? 0));
        if ($cat === null) {
            $empty['reason']  = 'unavailable';
            $empty['message'] = $name . ' is no longer on the menu, so this cart cannot be paid.';
            $empty['items']   = $items;
            return $empty;
        }

        $selections = checkout_selections_from_lines(
            is_array($item['options'] ?? null) ? $item['options'] : [],
            $cat['groups']
        );
        $quoted = customize_quote(
            $cat,
            $selections,
            $item['quantity'] ?? 0,
            (string) ($item['note'] ?? '')
        );
        if (!$quoted['ok']) {
            $empty['reason']  = 'invalid';
            $empty['message'] = $name . ' needs to be customised again before payment.';
            $empty['errors']  = $quoted['errors'];
            $empty['items']   = $items;
            return $empty;
        }

        $fresh   = $quoted['item'];
        $shifted = (int) $fresh['unit_cents'] !== (int) ($item['unit_cents'] ?? 0);
        if ($shifted) {
            $changed = true;
        }
        $subtotal += (int) $fresh['line_cents'];

        $items[] = [
            'name'         => $fresh['name'],
            'quantity'     => (int) $fresh['quantity'],
            'unitPrice'    => $fresh['unit_price'],
            'lineTotal'    => $fresh['line_total'],
            'summary'      => $fresh['summary'],
            'note'         => $fresh['note'],
            'image'        => safe_image_name($fresh['image']),
            'priceChanged' => $shifted,
        ];
        $lines[] = [
            'product_id'    => (int) $fresh['product_id'],
            'name'          => $fresh['name'],
            'quantity'      => (int) $fresh['quantity'],
            'unit_price'    => $fresh['unit_price'],
            'line_total'    => $fresh['line_total'],
            'summary'       => mb_substr($fresh['summary'], 0, 255),
            'options_json'  => json_encode($fresh['options'], JSON_UNESCAPED_UNICODE) ?: '[]',
            'note'          => $fresh['note'] !== '' ? $fresh['note'] : null,
            'image'         => safe_image_name($fresh['image']),
        ];
    }

    $empty['items']          = $items;
    $empty['lines']          = $lines;
    $empty['subtotal_cents'] = $subtotal;
    $empty['price_changed']  = $changed;

    if (!is_array($cart['fulfilment'] ?? null)) {
        $empty['reason']  = 'fulfilment';
        $empty['message'] = 'Choose pickup or delivery before paying.';
        return $empty;
    }

    $saved = $cart['fulfilment'];
    $check = fulfilment_validate([
        'mode'            => (string) ($saved['mode'] ?? ''),
        'outlet_id'       => (string) ($saved['outlet_id'] ?? ''),
        'zone_id'         => ($saved['zone_id'] ?? null) !== null ? (string) $saved['zone_id'] : '',
        'recipient_name'  => (string) ($saved['recipient_name'] ?? ''),
        'recipient_phone' => (string) ($saved['recipient_phone'] ?? ''),
        'address_line'    => (string) ($saved['address_line'] ?? ''),
        'postcode'        => (string) ($saved['postcode'] ?? ''),
    ], fulfil_now(), $subtotal);

    if (!$check['ok']) {
        $empty['reason']  = 'fulfilment';
        $empty['message'] = (string) (reset($check['errors']) ?: 'Check your outlet and address before paying.');
        $empty['errors']  = $check['errors'];
        return $empty;
    }

    $data = $check['data'];
    $fee  = (int) $data['fee_cents'];
    if (money_cents((string) ($saved['delivery_fee'] ?? '0')) !== $fee) {
        $changed = true;
    }

    return [
        'ok'               => true,
        'reason'           => null,
        'message'          => $changed
            ? 'Prices were recalculated from the menu. The total below is the one that will be paid.'
            : '',
        'items'            => $items,
        'lines'            => $lines,
        'errors'           => [],
        'subtotal_cents'   => $subtotal,
        'fee_cents'        => $fee,
        'total_cents'      => checkout_total_cents($subtotal, $fee),
        'price_changed'    => $changed,
        'publicFulfilment' => checkout_public_fulfilment($data),
        'fulfilment'       => $data,
    ];
}

/** @param array<string,mixed> $data fulfilment_validate() data */
function checkout_public_fulfilment(array $data): array
{
    $delivery = ($data['mode'] ?? '') === 'delivery';
    return [
        'mode'          => $data['mode'],
        'modeLabel'     => $delivery ? 'Delivery' : 'Pickup',
        'outletName'    => $data['outlet_name'],
        'outletAddress' => $data['outlet_address'],
        'area'          => $data['area'],
        'addressLine'   => $data['address_line'],
        'postcode'      => $data['postcode'],
        'recipientName' => $data['recipient_name'],
        'fee'           => cents_rm((int) $data['fee_cents']),
        'freeDelivery'  => (bool) $data['free_delivery'],
        'prepMinutes'   => (int) $data['prep_minutes'],
        'etaMinutes'    => (int) $data['eta_minutes'],
    ];
}

/** @param array<string,mixed> $quote */
function checkout_public_quote(array $quote, ?string $token): array
{
    return [
        'payable'      => (bool) $quote['ok'],
        'reason'       => $quote['reason'],
        'message'      => $quote['message'],
        'token'        => $quote['ok'] ? $token : null,
        'items'        => $quote['items'],
        'fulfilment'   => $quote['publicFulfilment'],
        'subtotal'     => cents_rm((int) $quote['subtotal_cents']),
        'deliveryFee'  => cents_rm((int) $quote['fee_cents']),
        'total'        => cents_rm((int) $quote['total_cents']),
        'priceChanged' => (bool) $quote['price_changed'],
        'demoCards'    => checkout_demo_cards(),
    ];
}

/* ------------------------------------------------------------------ *
 * Tokens, order numbers, and the payment itself
 * ------------------------------------------------------------------ */

function checkout_issue_token(int $userId): string
{
    $token   = bin2hex(random_bytes(32));
    $expires = fulfil_now()->modify('+2 hours')->format('Y-m-d H:i:s');
    db_run(
        "DELETE FROM checkout_tokens WHERE user_id = :uid AND outcome = 'open'",
        [':uid' => $userId]
    );
    db_run(
        'INSERT INTO checkout_tokens (token, user_id, outcome, expires_at)
         VALUES (:t, :uid, \'open\', :exp)',
        [':t' => $token, ':uid' => $userId, ':exp' => $expires]
    );
    return $token;
}

function checkout_next_seq(string $date): int
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        throw new InvalidArgumentException('Bad order date.');
    }
    if (DB_DRIVER === 'pgsql') {
        $n = (int) db_run(
            'INSERT INTO order_daily_seq (seq_date, last_no) VALUES (:d, 1)
             ON CONFLICT (seq_date) DO UPDATE SET last_no = order_daily_seq.last_no + 1
             RETURNING last_no',
            [':d' => $date]
        )->fetchColumn();
    } else {
        db_run(
            'INSERT INTO order_daily_seq (seq_date, last_no) VALUES (:d, 1)
             ON DUPLICATE KEY UPDATE last_no = last_no + 1',
            [':d' => $date]
        );
        $n = (int) db_run(
            'SELECT last_no FROM order_daily_seq WHERE seq_date = :d',
            [':d' => $date]
        )->fetchColumn();
    }
    if ($n < 1) {
        throw new RuntimeException('Could not allocate an order number.');
    }
    return $n;
}

/**
 * @param array{card_name?:string,card_number?:string,card_expiry?:string,card_cvc?:string} $card
 * @return array{type:string,clearCart:bool,body:array}
 */
function checkout_submit(string $action, string $token, array $card): array
{
    if (!in_array($action, ['pay', 'cancel'], true)) {
        throw new CheckoutReject('Choose pay or cancel.', [], 422);
    }
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        throw new CheckoutReject('This checkout session is not valid. Reload the page.', [], 422);
    }
    $uid = current_user_id();
    if ($uid === null) {
        throw new CheckoutReject('Please log in as a customer to pay.', [], 401);
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $result = checkout_locked($uid, $action, $token, $card);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    if (!empty($result['clearCart'])) {
        $_SESSION['cart'] = ['version' => 1, 'items' => [], 'fulfilment' => null];
    }
    return $result;
}

/**
 * Runs inside the open transaction. Locks this customer, then the token,
 * so two clicks cannot both insert.
 *
 * @param array{card_name?:string,card_number?:string,card_expiry?:string,card_cvc?:string} $card
 * @return array{type:string,clearCart:bool,body:array}
 */
function checkout_locked(int $uid, string $action, string $token, array $card): array
{
    db_run('SELECT id FROM users WHERE id = :uid FOR UPDATE', [':uid' => $uid])->fetch();

    $row = db_run(
        'SELECT token, outcome, order_id, expires_at
           FROM checkout_tokens
          WHERE token = :t AND user_id = :uid
          FOR UPDATE',
        [':t' => $token, ':uid' => $uid]
    )->fetch();

    if (!$row) {
        throw new CheckoutReject('This checkout session expired. Reload the page and try again.', [], 409);
    }

    $outcome = (string) $row['outcome'];
    if ($outcome === 'open' && (string) $row['expires_at'] < fulfil_now()->format('Y-m-d H:i:s')) {
        db_run(
            "UPDATE checkout_tokens SET outcome = 'expired', detail = :d WHERE token = :t",
            [':d' => 'Checkout token expired.', ':t' => $token]
        );
        return checkout_result('expired', false, null, false);
    }

    $replay = checkout_on_replay($outcome, $action);
    if ($replay === 'return_paid') {
        $order = checkout_load_owned((int) $row['order_id'], $uid);
        if ($order === null) {
            throw new CheckoutReject('The original order could not be read. Open My orders.', [], 409);
        }
        return checkout_result('paid', true, $order, false);
    }
    if ($replay === 'return_kept') {
        return checkout_result($outcome, true, null, false);
    }
    if ($replay !== 'pay' && $replay !== 'cancel') {
        throw new CheckoutReject('This checkout could not be repeated. Reload the page.', [], 409);
    }

    // Hold the cart rows so a second tab pays this cart only once.
    db_run('SELECT id FROM cart_items WHERE user_id = :uid FOR UPDATE', [':uid' => $uid]);
    db_run('SELECT user_id FROM cart_fulfilment WHERE user_id = :uid FOR UPDATE', [':uid' => $uid]);

    if ($replay === 'cancel') {
        db_run(
            "UPDATE checkout_tokens SET outcome = 'cancelled', detail = :d WHERE token = :t",
            [':d' => 'Customer cancelled before payment.', ':t' => $token]
        );
        return checkout_result('cancelled', false, null, false);
    }

    $quote = checkout_build_quote();
    if (!$quote['ok']) {
        throw new CheckoutReject($quote['message'], $quote['errors'], 409);
    }

    $cardResult = checkout_validate_card($card, fulfil_now());
    if (!$cardResult['ok']) {
        throw new CheckoutReject(
            'Check the card details. Nothing was charged and your cart is unchanged.',
            $cardResult['errors'],
            422
        );
    }
    if ($cardResult['decision'] === 'failed') {
        db_run(
            "UPDATE checkout_tokens SET outcome = 'failed', detail = :d WHERE token = :t",
            [':d' => 'Simulated card was declined.', ':t' => $token]
        );
        return checkout_result('failed', false, null, false);
    }

    $last4 = (string) $cardResult['last4'];
    if (!preg_match('/^\d{4}$/', $last4)) {
        throw new RuntimeException('Refusing to store a payment without a 4-digit reference.');
    }
    $order = checkout_insert_order($uid, $quote, $token, $last4);
    return checkout_result('paid', false, $order, true);
}

/**
 * @param array<string,mixed>|null $order
 * @return array{type:string,clearCart:bool,body:array}
 */
function checkout_result(string $outcome, bool $duplicate, ?array $order, bool $clearCart): array
{
    $code = is_array($order) ? (string) ($order['code'] ?? '') : null;
    return [
        'type'      => 'done',
        'clearCart' => $clearCart,
        'body'      => [
            'outcome'   => $outcome,
            'duplicate' => $duplicate,
            'cartKept'  => checkout_keeps_cart($outcome),
            'message'   => checkout_outcome_message($outcome, $duplicate, $code !== '' ? $code : null),
            'order'     => $order,
        ],
    ];
}

/** @param array<string,mixed> $quote */
function checkout_insert_order(int $uid, array $quote, string $token, string $last4): array
{
    $now     = fulfil_now();
    $seq     = checkout_next_seq($now->format('Y-m-d'));
    $code    = checkout_order_code($now->format('ymd'), $seq);
    $f       = $quote['fulfilment'];
    $created = $now->format('Y-m-d H:i:s');

    db_run(
        'INSERT INTO orders
            (order_code, user_id, outlet_id, status, fulfilment_mode, outlet_name, outlet_address,
             recipient_name, recipient_phone, address_line, postcode, area_name,
             subtotal, delivery_fee, total, payment_last4, prep_minutes, eta_minutes,
             idempotency_token, created_at)
         VALUES
            (:code, :uid, :oid, \'Pending\', :mode, :oname, :oaddr,
             :rname, :rphone, :addr, :pc, :area,
             :sub, :fee, :total, :last4, :prep, :eta,
             :token, :created)',
        [
            ':code'    => $code,
            ':uid'     => $uid,
            ':oid'     => (int) $f['outlet_id'],
            ':mode'    => $f['mode'],
            ':oname'   => mb_substr((string) $f['outlet_name'], 0, 100),
            ':oaddr'   => mb_substr((string) $f['outlet_address'], 0, 200),
            ':rname'   => $f['recipient_name'],
            ':rphone'  => $f['recipient_phone'],
            ':addr'    => $f['address_line'],
            ':pc'      => $f['postcode'],
            ':area'    => $f['area'] !== null ? mb_substr((string) $f['area'], 0, 80) : null,
            ':sub'     => cents_rm((int) $quote['subtotal_cents']),
            ':fee'     => cents_rm((int) $quote['fee_cents']),
            ':total'   => cents_rm((int) $quote['total_cents']),
            ':last4'   => $last4,
            ':prep'    => (int) $f['prep_minutes'],
            ':eta'     => (int) $f['eta_minutes'],
            ':token'   => $token,
            ':created' => $created,
        ]
    );
    $orderId = db_last_id('orders_id_seq');

    foreach ($quote['lines'] as $line) {
        db_run(
            'INSERT INTO order_items
                (order_id, product_id, product_name, quantity, unit_price, line_total,
                 options_summary, options_json, barista_note, image)
             VALUES
                (:oid, :pid, :name, :qty, :up, :lt, :sum, :json, :note, :img)',
            [
                ':oid'  => $orderId,
                ':pid'  => (int) $line['product_id'],
                ':name' => mb_substr((string) $line['name'], 0, 100),
                ':qty'  => (int) $line['quantity'],
                ':up'   => $line['unit_price'],
                ':lt'   => $line['line_total'],
                ':sum'  => $line['summary'],
                ':json' => $line['options_json'],
                ':note' => $line['note'],
                ':img'  => $line['image'],
            ]
        );
    }

    db_run('DELETE FROM cart_items WHERE user_id = :uid', [':uid' => $uid]);
    db_run('DELETE FROM cart_fulfilment WHERE user_id = :uid', [':uid' => $uid]);
    db_run(
        "UPDATE checkout_tokens
            SET outcome = 'paid', order_id = :oid, detail = :d
          WHERE token = :t",
        [':oid' => $orderId, ':d' => 'Simulated payment accepted.', ':t' => $token]
    );

    $order = checkout_load_owned($orderId, $uid);
    if ($order === null) {
        throw new RuntimeException('Order was written but could not be read back.');
    }
    return $order;
}

function checkout_load_by_code(string $code, int $uid): ?array
{
    if (!preg_match('/^ZUS\d{9,10}$/', $code)) {
        return null;
    }
    $id = db_run(
        'SELECT id FROM orders WHERE order_code = :c AND user_id = :uid',
        [':c' => $code, ':uid' => $uid]
    )->fetchColumn();
    if (!$id) {
        return null;
    }
    return checkout_load_owned((int) $id, $uid);
}

function checkout_load_owned(int $orderId, int $uid): ?array
{
    if ($orderId < 1) {
        return null;
    }
    $order = db_run(
        'SELECT order_code, status, fulfilment_mode, outlet_name, outlet_address,
                recipient_name, address_line, postcode, area_name,
                subtotal, delivery_fee, total, payment_last4, prep_minutes, eta_minutes, created_at
           FROM orders
          WHERE id = :id AND user_id = :uid',
        [':id' => $orderId, ':uid' => $uid]
    )->fetch();
    if (!$order) {
        return null;
    }
    $items = db_run(
        'SELECT product_name, quantity, unit_price, line_total, options_summary, barista_note, image
           FROM order_items
          WHERE order_id = :id
       ORDER BY id',
        [':id' => $orderId]
    )->fetchAll();
    return checkout_present_order($order, $items);
}

/** @param array<string,mixed> $order @param array<int,array<string,mixed>> $items */
function checkout_present_order(array $order, array $items): array
{
    $delivery = $order['fulfilment_mode'] === 'delivery';
    $address  = null;
    if ($delivery && $order['address_line']) {
        $address = (string) $order['address_line'] . ', ' . (string) $order['postcode']
            . ($order['area_name'] ? ' · ' . $order['area_name'] : '');
    }

    $lines = [];
    foreach ($items as $item) {
        $lines[] = [
            'name'      => $item['product_name'],
            'quantity'  => (int) $item['quantity'],
            'unitPrice' => cents_rm(money_cents($item['unit_price'])),
            'lineTotal' => cents_rm(money_cents($item['line_total'])),
            'summary'   => $item['options_summary'],
            'note'      => (string) ($item['barista_note'] ?? ''),
            'image'     => safe_image_name($item['image'] ?? ''),
        ];
    }

    return [
        'code'           => $order['order_code'],
        'status'         => $order['status'],
        'placedAt'       => checkout_format_when((string) $order['created_at']),
        'mode'           => $order['fulfilment_mode'],
        'modeLabel'      => $delivery ? 'Delivery' : 'Pickup',
        'outletName'     => $order['outlet_name'],
        'outletAddress'  => $order['outlet_address'],
        'recipientName'  => $order['recipient_name'],
        'address'        => $address,
        'subtotal'       => cents_rm(money_cents($order['subtotal'])),
        'deliveryFee'    => cents_rm(money_cents($order['delivery_fee'])),
        'total'          => cents_rm(money_cents($order['total'])),
        'paymentLast4'   => $order['payment_last4'],
        'prepMinutes'    => (int) $order['prep_minutes'],
        'etaMinutes'     => (int) $order['eta_minutes'],
        'items'          => $lines,
    ];
}
