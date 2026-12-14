<?php
/**
 * Self-test for FR-03 (customisation + price) and FR-04 (outlet hours,
 * prep time, delivery fee, address rules). No database needed.
 *
 *   php tests/selftest_order.php
 *
 * Owner: Member 3 - Nurirzam Zeana Binti Muhammad Zamri (102885)
 */
declare(strict_types=1);

$configFile = is_file(__DIR__ . '/../config/config.php')
    ? __DIR__ . '/../config/config.php'
    : __DIR__ . '/../config/config.sample.php';
require_once $configFile;
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/validate.php';
require_once __DIR__ . '/../includes/rbac_matrix_stub.php';
require_once __DIR__ . '/../includes/customize.php';
require_once __DIR__ . '/../includes/fulfilment.php';

$pass = 0;
$fail = 0;
function check(string $label, bool $ok): void
{
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? '  ok    ' : '  FAIL  ') . $label . "\n";
}
function group(string $t): void { echo "\n$t\n" . str_repeat('-', strlen($t)) . "\n"; }

/* An in-memory catalogue shaped exactly like catalogue_load() returns. */
function opt(string $code, string $label, int $delta, bool $def = false): array
{
    return ['code' => $code, 'label' => $label, 'deltaCents' => $delta, 'default' => $def];
}
$cat = [
    'product' => ['id' => 1, 'name' => 'CEO Latte', 'category' => 'coffee',
                  'description' => '', 'baseCents' => 1190, 'image' => 'iced-latte.svg'],
    'groups' => [
        'temperature' => ['code' => 'temperature', 'label' => 'Temperature', 'selection' => 'single', 'required' => true, 'max' => 1,
            'options' => ['iced' => opt('iced', 'Iced', 0, true), 'hot' => opt('hot', 'Hot', 0)]],
        'size' => ['code' => 'size', 'label' => 'Cup Size', 'selection' => 'single', 'required' => true, 'max' => 1,
            'options' => ['regular' => opt('regular', 'Regular', 0, true), 'large' => opt('large', 'Large', 200)]],
        'espresso' => ['code' => 'espresso', 'label' => 'Espresso Shot', 'selection' => 'single', 'required' => true, 'max' => 1,
            'options' => ['standard' => opt('standard', 'Standard', 0, true), 'extra' => opt('extra', 'Extra Shot', 200)]],
        'sugar' => ['code' => 'sugar', 'label' => 'Sugar Level', 'selection' => 'single', 'required' => true, 'max' => 1,
            'options' => ['normal' => opt('normal', 'Normal', 0, true), 'less' => opt('less', 'Less Sugar', 0),
                          'half' => opt('half', 'Half Sugar', 0), 'none' => opt('none', 'No Sugar', 0)]],
        'milk' => ['code' => 'milk', 'label' => 'Milk Type', 'selection' => 'single', 'required' => true, 'max' => 1,
            'options' => ['fresh' => opt('fresh', 'Fresh Milk', 0, true), 'oat' => opt('oat', 'Oat Milk', 200),
                          'soy' => opt('soy', 'Soy Milk', 150)]],
        'addons' => ['code' => 'addons', 'label' => 'Add-ons', 'selection' => 'multi', 'required' => false, 'max' => 2,
            'options' => ['whipped' => opt('whipped', 'Whipped Cream', 150), 'caramel' => opt('caramel', 'Caramel Drizzle', 100),
                          'gula_melaka' => opt('gula_melaka', 'Gula Melaka', 150)]],
    ],
    'rules' => [
        ['when' => 'temperature:hot', 'blocks' => 'addons:whipped',     'reason' => 'iced only'],
        ['when' => 'sugar:none',      'blocks' => 'addons:caramel',     'reason' => 'sugar syrup'],
        ['when' => 'sugar:none',      'blocks' => 'addons:gula_melaka', 'reason' => 'palm sugar'],
    ],
];
$base = ['temperature' => 'iced', 'size' => 'regular', 'espresso' => 'standard', 'sugar' => 'normal', 'milk' => 'fresh'];

/* ================= FR-03 price ================= */
group('FR-03 live price - server side (MF-02)');
$q = customize_quote($cat, $base, 1, '');
check('defaults = base price RM 11.90',               $q['ok'] && $q['item']['unit_price'] === '11.90');
$q = customize_quote($cat, ['size' => 'large', 'espresso' => 'extra', 'milk' => 'oat', 'addons' => ['caramel']] + $base, 2, '');
check('Large+Extra+Oat+Caramel = RM 18.90 each',     $q['ok'] && $q['item']['unit_price'] === '18.90');
check('x2 = RM 37.80 (integer sen, no float drift)',  $q['ok'] && $q['item']['line_total'] === '37.80');
check('summary lists the chosen labels',              $q['ok'] && str_contains($q['item']['summary'], 'Oat Milk'));
check('item_hash is 64 hex chars',                    $q['ok'] && (bool) preg_match('/^[a-f0-9]{64}$/', $q['item']['item_hash']));
$a = customize_quote($cat, $base, 1, 'less ice');
$b = customize_quote($cat, $base, 3, 'less ice');
$c = customize_quote($cat, $base, 1, 'more ice');
check('same drink+note -> same hash (merges in cart)', $a['item']['item_hash'] === $b['item']['item_hash']);
check('different note -> different line',              $a['item']['item_hash'] !== $c['item']['item_hash']);
$h = customize_quote($cat, ['temperature' => 'hot'] + $base, 1, '');
check('Hot drink switches the art to hot-latte.svg',   $h['item']['image'] === 'hot-latte.svg');

/* ================= FR-03 tampering ================= */
group('FR-03 validation and tampering (LU7 & LU8)');
check('unknown option code rejected',      !customize_quote($cat, ['size' => 'venti'] + $base, 1, '')['ok']);
check('unknown group rejected',            !customize_quote($cat, $base + ['syrup' => 'vanilla'], 1, '')['ok']);
check('missing required group rejected',   !customize_quote($cat, array_diff_key($base, ['milk' => 1]), 1, '')['ok']);
check('array where single expected',       !customize_quote($cat, ['size' => ['large']] + $base, 1, '')['ok']);
check('3 add-ons (max 2) rejected',        !customize_quote($cat, $base + ['addons' => ['whipped', 'caramel', 'gula_melaka']], 1, '')['ok']);
check('duplicate add-on counted once',      customize_quote($cat, $base + ['addons' => ['caramel', 'caramel']], 1, '')['item']['unit_price'] === '12.90');
check('Hot + Whipped Cream rejected (rule)', !customize_quote($cat, ['temperature' => 'hot'] + $base + ['addons' => ['whipped']], 1, '')['ok']);
check('No Sugar + Gula Melaka rejected',   !customize_quote($cat, ['sugar' => 'none'] + $base + ['addons' => ['gula_melaka']], 1, '')['ok']);
check('quantity 0 rejected',               !customize_quote($cat, $base, 0, '')['ok']);
check('quantity 11 rejected',              !customize_quote($cat, $base, 11, '')['ok']);
check('quantity "2abc" rejected',          !customize_quote($cat, $base, '2abc', '')['ok']);
check('quantity "1.5" rejected',           !customize_quote($cat, $base, '1.5', '')['ok']);
check('selections not an array -> required errors', !customize_quote($cat, 'DROP TABLE', 1, '')['ok']);

group('Special barista note');
check('"Less ice please" accepted',        validate_barista_note('Less ice please') === null);
check('Malay "kurang manis, tq!" accepted', validate_barista_note('kurang manis, tq!') === null);
check('Mandarin note accepted',            validate_barista_note('少冰 谢谢') === null);
check('<script> rejected',                 validate_barista_note('<script>alert(1)</script>') !== null);
check('quote + semicolon rejected',        validate_barista_note('"; DROP TABLE cart_items; --') !== null);
check('121 characters rejected',           validate_barista_note(str_repeat('a', 121)) !== null);
check('image name traversal blocked',      safe_image_name('../../config/config.php') === 'logo-monogram.svg');

/* ================= FR-04 hours ================= */
group('FR-04 opening hours in Asia/Kuching');
$tz = new DateTimeZone('Asia/Kuching');
$at = static fn(string $t): DateTimeImmutable => new DateTimeImmutable('2026-12-14 ' . $t, $tz);
$day = ['opens_at' => '08:00:00', 'closes_at' => '22:00:00', 'is_24h' => 0];
$late = ['opens_at' => '08:00:00', 'closes_at' => '00:00:00', 'is_24h' => 0];
check('07:59 closed, opens 8:00 AM',       outlet_status($day, $at('07:59'))['code'] === 'closed'
                                           && str_contains(outlet_status($day, $at('07:59'))['detail'], '8:00 AM'));
check('08:00 open',                         outlet_status($day, $at('08:00'))['code'] === 'open');
check('21:40 closing soon (20 min)',        outlet_status($day, $at('21:40'))['code'] === 'closing_soon');
check('22:00 closed, opens tomorrow',       str_contains(outlet_status($day, $at('22:00'))['detail'], 'tomorrow'));
check('midnight-closing outlet open 23:50', outlet_status($late, $at('23:50'))['isOpen']);
check('midnight-closing outlet closed 00:10', !outlet_status($late, $at('00:10'))['isOpen']);
check('24h outlet open at 03:00',           outlet_status(['opens_at' => '00:00:00', 'closes_at' => '00:00:00', 'is_24h' => 1], $at('03:00'))['isOpen']);

group('FR-04 live prep time');
check('quiet: 8 min base stays 8',          outlet_prep(8, false, 0)['minutes'] === 8 && outlet_prep(8, false, 0)['busy'] === 'quiet');
check('peak hour adds 4',                   outlet_prep(8, true, 0)['minutes'] === 12);
check('3 orders queued add 6',              outlet_prep(8, false, 3)['minutes'] === 14);
check('queue extra capped at 20',           outlet_prep(8, false, 50)['minutes'] === 28 && outlet_prep(8, false, 50)['busy'] === 'busy');
check('8:15 AM is peak, 3 PM is not',       is_peak_hour($at('08:15')) && !is_peak_hour($at('15:00')));

/* ================= FR-04 fee ================= */
group('FR-04 delivery fee (EI-03)');
check('2.1 km = RM 3.00',                   delivery_fee_cents(2.1)['fee'] === '3.00');
check('3.0 km = RM 3.00',                   delivery_fee_cents(3.0)['fee'] === '3.00');
check('4.6 km = RM 4.60 (2 started km)',    delivery_fee_cents(4.6)['fee'] === '4.60');
check('9.4 km = RM 8.60',                   delivery_fee_cents(9.4)['fee'] === '8.60');
check('10.5 km out of range',               !delivery_fee_cents(10.5)['inRange']);
check('RM 40 subtotal -> free',             delivery_fee_cents(4.6, 4000)['fee'] === '0.00' && delivery_fee_cents(4.6, 4000)['free']);
check('RM 39.90 subtotal -> still paid',    delivery_fee_cents(4.6, 3990)['fee'] === '4.60');
check('ETA = prep + ride + 5',              delivery_eta_minutes(10, 4.6) === 29);

group('FR-04 address rules');
check('93350 accepted',                     validate_postcode_sarawak('93350') === null);
check('50450 (KL) rejected',                validate_postcode_sarawak('50450') !== null);
check('9335 rejected',                      validate_postcode_sarawak('9335') !== null);
check('"93350\' OR 1=1" rejected',          validate_postcode_sarawak("93350' OR 1=1") !== null);
check('012-345 6789 accepted',              validate_my_mobile('012-345 6789') === null);
check('+6011-2345 6789 accepted',           validate_my_mobile('+6011-2345 6789') === null);
check('+60 normalised to 0',                normalise_my_mobile('+60123456789') === '0123456789');
check('0821234567 (landline) rejected',     validate_my_mobile('0821234567') !== null);
check('address with unit number accepted',  validate_address_line('No. 12, Lorong Tabuan Jaya 3') === null);
check('address without a number rejected',  validate_address_line('Jalan Song somewhere') !== null);
check('address with <b> rejected',          validate_address_line('No 1 <b>Jalan</b> Song') !== null);

echo "\n" . str_repeat('=', 40) . "\n";
echo "$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
