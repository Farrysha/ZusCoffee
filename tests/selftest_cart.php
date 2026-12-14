<?php
/**
 * Self-test for FR-05 (cart quantity rules, totals, checkout blockers).
 * No database needed:   php tests/selftest_cart.php
 * Owner: Member 4 - Amirul Asyraf bin Abdullah Yusup (103295)
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/cart_manage.php';

$pass = 0; $fail = 0;
function check(string $label, bool $ok): void
{
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? '  ok    ' : '  FAIL  ') . $label . "\n";
}
function group(string $t): void { echo "\n$t\n" . str_repeat('-', strlen($t)) . "\n"; }

/* ================= quantity rules (FR-05 AC-2, NFR-05) ================= */
group('Quantity validation');
foreach (['1' => 1, '2' => 2, '10' => 10, ' 3 ' => 3, '007' => 7] as $in => $want) {
    $r = cart_parse_quantity($in);
    check("'$in' accepted as $want", $r['ok'] && $r['qty'] === $want && !$r['remove']);
}
check('int 4 accepted',                     cart_parse_quantity(4)['qty'] === 4);
check('"0" removes the item',               cart_parse_quantity('0')['ok'] && cart_parse_quantity('0')['remove']);
check('"000" removes the item',             cart_parse_quantity('000')['remove']);
foreach (['-1', '-5', '-1.5'] as $in) {
    $r = cart_parse_quantity($in);
    check("'$in' rejected: negative",       !$r['ok'] && str_contains($r['error'], 'negative'));
}
foreach (['1.5', '2.0', '0.5', '.5', '1,5'] as $in) {
    $r = cart_parse_quantity($in);
    check("'$in' rejected: fraction",       !$r['ok'] && str_contains($r['error'], 'whole number'));
}
foreach (['abc', '2abc', '1e3', '+2', '1 2', '<b>', "1'; DROP TABLE cart_items;--"] as $in) {
    $r = cart_parse_quantity($in);
    check("'$in' rejected: not a number",   !$r['ok'] && str_contains($r['error'], 'must be a number'));
}
check('"11" rejected (max 10)',             !cart_parse_quantity('11')['ok']);
check('huge number rejected, no overflow',  !cart_parse_quantity('99999999999999999999')['ok']);
check('empty rejected',                     !cart_parse_quantity('')['ok']);
check('whitespace only rejected',           !cart_parse_quantity('   ')['ok']);
check('null rejected',                      !cart_parse_quantity(null)['ok']);
check('array rejected',                     !cart_parse_quantity(['1'])['ok']);

/* ================= totals ================= */
group('Subtotal, delivery fee and total (integer sen)');
$line = static fn(int $qty, int $unit, bool $ok = true): array =>
    ['available' => $ok, 'quantity' => $qty, 'unit_cents' => $unit, 'line_cents' => $qty * $unit, 'name' => 'Drink'];
$pickup   = ['mode' => 'pickup',   'distance_km' => null];
$delivery = ['mode' => 'delivery', 'distance_km' => 4.6];

$t = cart_totals([$line(2, 1590), $line(1, 790)], $pickup);
check('2 x 15.90 + 1 x 7.90 = RM 39.70',     $t['subtotalCents'] === 3970 && $t['count'] === 3);
check('pickup has no fee',                    $t['feeCents'] === 0 && $t['totalCents'] === 3970);

$t = cart_totals([$line(1, 1190)], $delivery);
check('delivery 4.6 km adds RM 4.60',         $t['feeCents'] === 460 && $t['totalCents'] === 1650);
$t = cart_totals([$line(4, 1000)], $delivery);
check('RM 40.00 subtotal -> free delivery',   $t['feeCents'] === 0 && $t['free'] && $t['totalCents'] === 4000);
$t = cart_totals([$line(1, 3990)], $delivery);
check('RM 39.90 -> still charged, RM 0.10 to go', $t['feeCents'] === 460 && $t['toFreeCents'] === 10);
$t = cart_totals([$line(1, 1190)], ['mode' => 'delivery', 'distance_km' => 10.5]);
check('area beyond 10 km flagged out of range', !$t['inRange']);
$t = cart_totals([], $delivery);
check('empty cart: no fee, total 0',          $t['totalCents'] === 0 && $t['feeCents'] === 0);
$t = cart_totals([$line(1, 1000), $line(2, 500, false)], $pickup);
check('unavailable lines are not charged',    $t['subtotalCents'] === 1000 && $t['count'] === 1);
$t = cart_totals([$line(3, 1190)], null);
check('no fulfilment yet: subtotal only',     $t['subtotalCents'] === 3570 && $t['feeCents'] === 0);
check('0.1 + 0.2 style sums stay exact',      cart_totals([$line(3, 10)], null)['totalCents'] === 30);

/* ================= checkout blockers ================= */
group('Checkout blockers (FR-04 AC-3, FR-02 AC-2)');
$items = [$line(1, 1190)];
$tt = cart_totals($items, $pickup);
check('valid cart + outlet -> no blockers',   cart_blockers($items, $pickup, $tt) === []);

$tt = cart_totals([], $pickup);
check('empty cart is blocked',                count(cart_blockers([], $pickup, $tt)) === 1);

$tt = cart_totals($items, null);
check('no outlet / mode is blocked',          str_contains(cart_blockers($items, null, $tt)[0], 'pickup or delivery'));

$gone = [$line(1, 1190), ['name' => 'Old Latte'] + $line(1, 900, false)];
$tt = cart_totals($gone, $pickup);
check('unavailable item named and blocked',   str_contains(cart_blockers($gone, $pickup, $tt)[0], 'Old Latte'));

$far = ['mode' => 'delivery', 'distance_km' => 12.0];
$tt = cart_totals($items, $far);
check('out-of-range delivery is blocked',     str_contains(implode(' ', cart_blockers($items, $far, $tt)), 'delivery range'));

/* ================= re-pricing helper ================= */
group('Rebuilding a quote from a saved line');
$cat = [
    'product' => ['id' => 1, 'name' => 'CEO Latte', 'category' => 'coffee', 'description' => '', 'baseCents' => 1190, 'image' => 'iced-latte.svg'],
    'groups'  => [
        'size'   => ['code' => 'size',   'label' => 'Cup Size', 'selection' => 'single', 'required' => true, 'max' => 1,
                     'options' => ['regular' => ['code' => 'regular', 'label' => 'Regular', 'deltaCents' => 0, 'default' => true],
                                   'large'   => ['code' => 'large',   'label' => 'Large',   'deltaCents' => 200, 'default' => false]]],
        'addons' => ['code' => 'addons', 'label' => 'Add-ons', 'selection' => 'multi', 'required' => false, 'max' => 2,
                     'options' => ['caramel' => ['code' => 'caramel', 'label' => 'Caramel', 'deltaCents' => 100, 'default' => false],
                                   'whipped' => ['code' => 'whipped', 'label' => 'Whipped', 'deltaCents' => 150, 'default' => false]]],
    ],
    'rules' => [],
];
$saved = [
    ['group' => 'size',   'code' => 'large'],
    ['group' => 'addons', 'code' => 'caramel'],
    ['group' => 'addons', 'code' => 'whipped'],
    ['group' => 'ghost',  'code' => 'x'],            // group no longer on the product
];
$sel = cart_selections_from_options($saved, $cat);
check('single group -> string',               $sel['size'] === 'large');
check('multi group -> list',                  $sel['addons'] === ['caramel', 'whipped']);
check('unknown group dropped',                !isset($sel['ghost']));
$q = customize_quote($cat, $sel, 2, '');
check('round-trip prices to RM 16.40 each',   $q['ok'] && $q['item']['unit_cents'] === 1640);
check('x2 line = RM 32.80',                   $q['item']['line_total'] === '32.80');
$cat['groups']['size']['options'] = ['regular' => $cat['groups']['size']['options']['regular']];
check('a deleted option makes the line unavailable', !customize_quote($cat, cart_selections_from_options($saved, $cat), 1, '')['ok']);

echo "\n" . str_repeat('=', 40) . "\n";
echo "$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
