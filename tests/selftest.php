<?php
/**
 * Self-test for the account/access module.
 *
 * Run it from the project root:   php tests/selftest.php
 *
 * It checks the pure logic that the acceptance criteria rest on - the
 * password policy, the name/email rules, the permission matrix and the
 * traversal / open-redirect guards - without needing a database. Useful as
 * evidence during demo & QA, and as a regression check after any edit.
 */
declare(strict_types=1);

// The test only needs the constants, so it falls back to the sample file -
// that way it runs straight after unzipping, before config.php is created.
$configFile = is_file(__DIR__ . '/../config/config.php')
    ? __DIR__ . '/../config/config.php'
    : __DIR__ . '/../config/config.sample.php';
require_once $configFile;
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/validate.php';

// rbac.php pulls in session.php -> only the matrix is needed, so stub the
// two session functions it calls before loading it.
require_once __DIR__ . '/../includes/rbac_matrix_stub.php';

$pass = 0;
$fail = 0;

function check(string $label, bool $condition): void
{
    global $pass, $fail;
    if ($condition) {
        $pass++;
        echo "  ok    $label\n";
    } else {
        $fail++;
        echo "  FAIL  $label\n";
    }
}

function group(string $title): void
{
    echo "\n$title\n" . str_repeat('-', strlen($title)) . "\n";
}

/* ================= requirement 3.i  full name ================= */
group('Full name - alphabet only (requirement 3.i)');
check('"Farrysha Qashryna" accepted',        validate_full_name('Farrysha Qashryna') === null);
check('"Abdullah Al-Rashid" accepted',       validate_full_name('Abdullah Al-Rashid') === null);
check('"D\'Cruz Anthony" accepted',          validate_full_name("D'Cruz Anthony") === null);
check('"ailin najwa" accepted (lowercase)',  validate_full_name('ailin najwa') === null);
check('"Ahmad123" rejected (digits)',        validate_full_name('Ahmad123') !== null);
check('"<script>x</script>" rejected',       validate_full_name('<script>x</script>') !== null);
check('"" rejected (empty field)',           validate_full_name('') !== null);
check('"Jo" rejected (too short)',           validate_full_name('Jo') !== null);

/* ================= requirement 3.ii  email ================= */
group('Email (requirement 3.ii)');
check('valid address accepted',   validate_email('farrysha@siswa.unimas.my') === null);
check('missing @ rejected',       validate_email('farryshaunimas.my') !== null);
check('missing domain rejected',  validate_email('farrysha@') !== null);
check('empty rejected',           validate_email('') !== null);

/* ================= requirement 3.iii  password ================= */
group('Password policy: 6-8 chars, 1 uppercase, 1 number, 1 special, no space');
$cases = [
    'Zus@123'   => true,   // 7 chars, upper, number, special
    'A1b@cd'    => true,   // 6 chars - lower bound
    'Ab3@efgh'  => true,   // 8 chars - upper bound
    'Ab3@efghi' => false,  // 9 chars - too long
    'Ab3@e'     => false,  // 5 chars - too short
    'zus@123'   => false,  // no uppercase
    'Zus@abc'   => false,  // no number
    'Zus1234'   => false,  // no special character
    'Zu s@12'   => false,  // contains a space
    ''          => false,  // empty
];
foreach ($cases as $pwd => $shouldPass) {
    $errors = validate_password($pwd);
    check(
        sprintf('%-12s %s', "'" . $pwd . "'", $shouldPass ? 'accepted' : 'rejected'),
        ($errors === []) === $shouldPass
    );
}
check('confirmation mismatch rejected', validate_password('Zus@123', 'Zus@124') !== []);
check('confirmation match accepted',    validate_password('Zus@123', 'Zus@123') === []);

/* ================= NFR-02  permission matrix ================= */
group('Role-based access control (NFR-02, FR-01 AC-4)');
check('guest    may browse the catalogue',       can('catalog.view', 'guest'));
check('guest    may NOT manage a cart',         !can('cart.manage', 'guest'));
check('guest    may NOT check out',             !can('checkout.submit', 'guest'));
check('guest    may NOT read member accounts',  !can('member.view', 'guest'));
check('customer may manage a cart',              can('cart.manage', 'customer'));
check('customer may check out',                  can('checkout.submit', 'customer'));
check('customer may read own orders',            can('order.view_own', 'customer'));
check('customer may NOT read all orders',       !can('order.view_all', 'customer'));
check('customer may NOT open the order queue',  !can('orderqueue.view', 'customer'));
check('customer may NOT manage products',       !can('product.manage', 'customer'));
check('staff    may open the order queue',       can('orderqueue.view', 'staff'));
check('staff    may update order status',        can('order.update_status', 'staff'));
check('staff    may NOT manage products',       !can('product.manage', 'staff'));
check('staff    may NOT read member accounts',  !can('member.view', 'staff'));
check('staff    may NOT check out as customer', !can('checkout.submit', 'staff'));
check('admin    may read member accounts',       can('member.view', 'admin'));
check('admin    may manage products',            can('product.manage', 'admin'));
check('admin    may read all orders',            can('order.view_all', 'admin'));
check('admin    may view reports',               can('report.view', 'admin'));
check('admin    may NOT check out as customer', !can('checkout.submit', 'admin'));
check('unknown role gets public permissions only',
    can('catalog.view', 'wizard') && !can('member.view', 'wizard'));

/* ================= requirement 7  injection defences ================= */
group('Output escaping and path guards (requirement 7)');
check('e() escapes a script tag',
    e('<script>alert(1)</script>') === '&lt;script&gt;alert(1)&lt;/script&gt;');
check('e() escapes quotes in attributes', e('" onmouseover="x') === '&quot; onmouseover=&quot;x');
check('clean() strips NUL bytes', !str_contains(clean("ab\0cd"), "\0"));
check('clean() trims and caps length', clean('   abcdef  ', 3) === 'abc');

check('redirect target "/cart.php" allowed',
    safe_redirect_target('/cart.php', '/index.php') === '/cart.php');
check('redirect to another host blocked',
    safe_redirect_target('//evil.example.com', '/index.php') === '/index.php');
check('redirect with absolute URL blocked',
    safe_redirect_target('https://evil.example.com', '/index.php') === '/index.php');
check('redirect with traversal blocked',
    safe_redirect_target('/../../etc/passwd', '/index.php') === '/index.php');
check('redirect with CRLF injection blocked',
    safe_redirect_target("/ok\r\nSet-Cookie: a=b", '/index.php') === '/index.php');

$base = sys_get_temp_dir() . '/zus_selftest';
@mkdir($base);
file_put_contents($base . '/receipt.pdf', 'x');
check('safe_path() resolves a file inside the base dir',
    safe_path($base, 'receipt.pdf') !== null);
check('safe_path() blocks ../../etc/passwd',
    safe_path($base, '../../etc/passwd') === null);
check('safe_path() blocks an absolute path',
    safe_path($base, '/etc/passwd') === null);
@unlink($base . '/receipt.pdf');
@rmdir($base);

$views = ['menu' => 'views/menu.php', 'cart' => 'views/cart.php'];
check('safe_view() returns the whitelisted view',
    safe_view('cart', $views, 'menu') === 'views/cart.php');
check('safe_view() falls back for an unknown key',
    safe_view('../../config/config', $views, 'menu') === 'views/menu.php');

/* ================= summary ================= */
echo "\n" . str_repeat('=', 52) . "\n";
printf("%d passed, %d failed\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
