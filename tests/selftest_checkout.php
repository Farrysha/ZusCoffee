<?php
/**
 * Self-test for FR-06 simulated checkout (no database).
 *
 *   php tests/selftest_checkout.php
 *
 * Owner: Member 5 - Darrel Deo Jaip (106946)
 */
declare(strict_types=1);

$configFile = is_file(__DIR__ . '/../config/config.php')
    ? __DIR__ . '/../config/config.php'
    : __DIR__ . '/../config/config.sample.php';
require_once $configFile;
require_once __DIR__ . '/../includes/checkout.php';

$pass = 0;
$fail = 0;
function check(string $label, bool $ok): void
{
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? '  ok    ' : '  FAIL  ') . $label . "\n";
}
function group(string $t): void { echo "\n$t\n" . str_repeat('-', strlen($t)) . "\n"; }

$now = new DateTimeImmutable('2026-12-14 19:00:00', new DateTimeZone('Asia/Kuching'));

/* ================= card ================= */
group('FR-06 demo card (C-01) — number is checked, never stored');

check('success PAN passes Luhn', checkout_luhn_ok(CHECKOUT_PAN_SUCCESS));
check('decline PAN passes Luhn', checkout_luhn_ok(CHECKOUT_PAN_DECLINE));
check('off-by-one PAN fails Luhn', !checkout_luhn_ok('4242424242424241'));
check('empty PAN fails Luhn', !checkout_luhn_ok(''));
check('digits strip spaces', checkout_digits('4242 4242 4242 4242') === CHECKOUT_PAN_SUCCESS);

$okCard = [
    'card_name' => 'Darrel Deo',
    'card_number' => '4242 4242 4242 4242',
    'card_expiry' => '12/30',
    'card_cvc' => '123',
];
$paid = checkout_validate_card($okCard, $now);
check('success card decision is paid', $paid['ok'] && $paid['decision'] === 'paid');
check('only last 4 is kept', $paid['last4'] === '4242');

$declined = checkout_validate_card(['card_name' => 'Darrel Deo', 'card_number' => '4000000000000002', 'card_expiry' => '12/30', 'card_cvc' => '123'], $now);
check('decline card is a failed payment', $declined['ok'] && $declined['decision'] === 'failed' && $declined['last4'] === null);

$random = checkout_validate_card(['card_name' => 'Darrel Deo', 'card_number' => '4111111111111111', 'card_expiry' => '12/30', 'card_cvc' => '123'], $now);
check('other Luhn card is refused', !$random['ok'] && isset($random['errors']['card_number']) && $random['decision'] === null);

$past = checkout_validate_card(['card_name' => 'Darrel Deo', 'card_number' => CHECKOUT_PAN_SUCCESS, 'card_expiry' => '11/26', 'card_cvc' => '123'], $now);
check('expired card is a field error', !$past['ok'] && isset($past['errors']['card_expiry']));

$badCvc = checkout_validate_card(['card_name' => 'Darrel Deo', 'card_number' => CHECKOUT_PAN_SUCCESS, 'card_expiry' => '12/30', 'card_cvc' => '12'], $now);
check('short CVC rejected', !$badCvc['ok'] && isset($badCvc['errors']['card_cvc']));

$badName = checkout_validate_card(['card_name' => 'Darrel1', 'card_number' => CHECKOUT_PAN_SUCCESS, 'card_expiry' => '12/30', 'card_cvc' => '123'], $now);
check('digits in the name rejected', !$badName['ok'] && isset($badName['errors']['card_name']));

check('current month still valid', checkout_expiry_error('12/26', $now) === null);
check('bad expiry shape', checkout_expiry_error('13/30', $now) !== null);

$cards = checkout_demo_cards();
check('demo success spaced', $cards['success'] === '4242 4242 4242 4242');
check('demo decline spaced', $cards['decline'] === '4000 0000 0000 0002');

/* ================= duplicate clicks (NFR-03) ================= */
group('NFR-03 one token, one order');

check('second pay returns the order', checkout_on_replay('paid', 'pay') === 'return_paid');
check('cancel after pay does not void it', checkout_on_replay('paid', 'cancel') === 'return_paid');
check('second decline keeps the cart', checkout_on_replay('failed', 'pay') === 'return_kept');
check('second cancel keeps the cart', checkout_on_replay('cancelled', 'cancel') === 'return_kept');
check('open token may pay', checkout_on_replay('open', 'pay') === 'pay');
check('open token may cancel', checkout_on_replay('open', 'cancel') === 'cancel');
check('unknown action rejected', checkout_on_replay('open', 'refund') === 'reject');
check('expired token is not paid again', checkout_on_replay('expired', 'pay') === 'return_kept');

check('decline keeps cart', checkout_keeps_cart('failed'));
check('cancel keeps cart', checkout_keeps_cart('cancelled'));
check('expiry keeps cart', checkout_keeps_cart('expired'));
check('success does not keep cart', !checkout_keeps_cart('paid'));

check('fresh success names the order',
    str_contains(checkout_outcome_message('paid', false, 'ZUS261214001'), 'ZUS261214001'));
check('replay does not claim a new order',
    str_contains(checkout_outcome_message('paid', true, 'ZUS261214001'), 'second order was not created'));
check('decline copy says the cart stays',
    str_contains(checkout_outcome_message('failed', false, null), 'not been cleared'));

/* ================= order code and total ================= */
group('Order id and total');

check('first order of the day', checkout_order_code('261214', 1) === 'ZUS261214001');
check('sequence past 999 grows a digit', checkout_order_code('261214', 1000) === 'ZUS2612141000');
$threw = false;
try { checkout_order_code('26121', 1); } catch (InvalidArgumentException $e) { $threw = true; }
check('short date refused', $threw);
$threw = false;
try { checkout_order_code('261214', 0); } catch (InvalidArgumentException $e) { $threw = true; }
check('zero sequence refused', $threw);

check('total is subtotal plus fee', checkout_total_cents(1590, 380) === 1970);
$fee = delivery_fee_cents(5.0, 4000);
check('RM40 subtotal still free delivery', $fee['free'] && $fee['feeCents'] === 0);
check('free delivery total has no fee', checkout_total_cents(4000, $fee['feeCents']) === 4000);

check('Kuching timestamp formats', checkout_format_when('2026-12-14 19:05:00') === '14 Dec 2026, 7:05 PM');

/* ================= reprice selections ================= */
group('Cart lines become a customize_quote selection');

$groups = [
    'temperature' => ['selection' => 'single'],
    'addons'      => ['selection' => 'multi'],
];
$sel = checkout_selections_from_lines([
    ['group' => 'temperature', 'code' => 'iced'],
    ['group' => 'addons', 'code' => 'caramel'],
    ['group' => 'addons', 'code' => 'whipped'],
    ['group' => 'milk', 'code' => 'oat'],
    'nope',
], $groups);
check('single group stays a string', ($sel['temperature'] ?? null) === 'iced');
check('multi group is a list', ($sel['addons'] ?? null) === ['caramel', 'whipped']);
check('unknown group dropped', !isset($sel['milk']));

echo "\n" . $pass . " passed, " . $fail . " failed\n";
exit($fail === 0 ? 0 : 1);
