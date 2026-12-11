<?php
/**
 * Login  -  FR-01 AC-3, and the two interfaces in the SRS:
 *   login.php               Figure 4.1.2.1  Account Registration and Log In
 *   login.php?portal=staff  Figure 4.1.3.1  Admin Login
 *
 * One code path, two presentations. The portal key is matched against a
 * fixed whitelist and decides which roles the portal accepts, so a customer
 * account cannot sign in through the staff door and vice versa.
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

if (is_logged_in()) {
    redirect(role_home(current_role()));
}

const PORTALS = [
    'customer' => [
        'crumb'  => 'ACCOUNT',
        'badge'  => 'Customer account',
        'title'  => 'Welcome back',
        'intro'  => 'Log in for your favourites and a little more rewarding.',
        'button' => 'Log in',
        'roles'  => ['customer'],
    ],
    'staff' => [
        'crumb'  => 'ADMIN',
        'badge'  => 'Staff &amp; admin access',
        'title'  => 'Workspace login',
        'intro'  => 'Sign in to your store management workspace.',
        'button' => 'Log in to dashboard',
        'roles'  => ['staff', 'admin'],
    ],
];
$portalKey = array_key_exists((string) ($_GET['portal'] ?? ''), PORTALS)
    ? (string) $_GET['portal']
    : 'customer';
$portal = PORTALS[$portalKey];

$next  = safe_redirect_target($_GET['next'] ?? ($_POST['next'] ?? null), '');
$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_guard();
    $email  = clean($_POST['email'] ?? '', 190);
    $result = attempt_login($email, (string) ($_POST['password'] ?? ''), $portal['roles']);

    if ($result['ok']) {
        flash_set('success', 'Welcome back, ' . current_user()['full_name'] . '.');
        redirect($next !== '' ? ltrim($next, '/') : role_home($result['role']));
    }
    $error = $result['error'];
}

$notice = match ($_GET['reason'] ?? '') {
    'timeout'        => ['warning', 'You were signed out after a period of inactivity.'],
    'expired'        => ['warning', 'Your session reached its maximum length. Please sign in again.'],
    'security'       => ['error',   'Your session was ended as a security precaution. Please sign in again.'],
    'revoked'        => ['warning', 'Your session is no longer valid. Please sign in again.'],
    'login_required' => ['info',    'Please sign in to continue to that page.'],
    'logged_out'     => ['success', 'You have been signed out.'],
    default          => null,
};
if (isset($_GET['registered']) && $notice === null) {
    $notice = ['info', 'Your account is ready. Sign in with your new password.'];
}

/* ---------- the navy panel differs per portal ---------- */
$panel = $portalKey === 'staff'
    ? [
        'kicker'   => 'Admin workspace',
        'title'    => 'Good coffee.<br>Great control.',
        'lead'     => 'One place to manage your products, orders and everyday operations.',
        'features' => [
            ['icon' => 'box',   'title' => 'Products, kept in order', 'text' => 'Manage the menu and monitor stock levels.'],
            ['icon' => 'bag',   'title' => 'Every order, in view',    'text' => 'Track orders from the queue to completion.'],
            ['icon' => 'chart', 'title' => 'A clearer picture',       'text' => 'Stay informed with sales and store insights.'],
        ],
        'foot'     => 'Authorised team members only.',
      ]
    : [
        'kicker'     => 'Your daily dose of good',
        'title'      => 'Good Coffee.<br>Good Vibes.',
        'lead'       => 'Your favourites, your rewards, and your next great coffee.',
        'art'        => 'iced-latte.svg',
        'caption'    => 'A little more rewarding, every day.',
        'captionSub' => 'Save your favourites. Order with ease. Earn rewards.',
        'foot'       => 'A necessity. Not a luxury.',
      ];

$crumb = [
    'label' => $portal['crumb'],
    'link'  => $portalKey === 'staff'
        ? ['href' => BASE_URL . '/index.php',  'text' => 'Back to store']
        : ['href' => BASE_URL . '/menu.php',   'text' => 'Continue shopping'],
];

$pageTitle = $portalKey === 'staff' ? 'Workspace login' : 'Member log in';
require __DIR__ . '/partials/auth_header.php';
?>

<p class="pill-badge">
  <?= $portalKey === 'staff' ? icon('shield', '', 14) : '' ?>
  <?= $portal['badge'] /* fixed template text */ ?>
</p>

<h1><?= e($portal['title']) ?></h1>
<p class="muted"><?= e($portal['intro']) ?></p>

<?php if ($notice !== null): ?>
  <?= alert_box($notice[0], $notice[1]) ?>
<?php endif; ?>

<?php if ($error !== ''): ?>
  <!-- One message for a wrong e-mail and a wrong password: anything more
       specific would let an attacker enumerate registered accounts. -->
  <?= alert_box('error', $error) ?>
<?php endif; ?>

<form id="login-form" method="post" action="login.php?portal=<?= e($portalKey) ?>" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="next" value="<?= e($next) ?>">

  <div class="field">
    <label for="email"><?= $portalKey === 'staff' ? 'Work email address' : 'Email address' ?></label>
    <div class="input-shell<?= $error !== '' ? ' input-shell--invalid' : '' ?>">
      <span class="input-shell__icon"><?= icon('mail', '', 18) ?></span>
      <input type="email" id="email" name="email" required autocomplete="username"
             placeholder="<?= $portalKey === 'staff' ? 'Enter your work email' : 'Enter your email address' ?>"
             value="<?= e($email) ?>">
    </div>
    <span class="field-error" data-error-for="email"></span>
  </div>

  <div class="field">
    <label for="password">Password</label>
    <div class="input-shell">
      <span class="input-shell__icon"><?= icon('lock', '', 18) ?></span>
      <!-- type=password keeps the characters hidden (requirement 3.iii) -->
      <input type="password" id="password" name="password" required
             autocomplete="current-password" placeholder="Enter your password">
      <button type="button" class="icon-btn" data-toggle-password="password"
              aria-pressed="false" aria-label="Show password">
        <span data-eye="show"><?= icon('eye', '', 18) ?></span>
        <span data-eye="hide" hidden><?= icon('eye-off', '', 18) ?></span>
      </button>
    </div>
    <span class="field-error" data-error-for="password"></span>
  </div>

  <div class="field-row u-mb-12">
    <?php if ($portalKey === 'customer'): ?>
      <label class="check">
        <input type="checkbox" name="remember" value="1">
        <span>Remember me</span>
      </label>
    <?php else: ?><span></span><?php endif; ?>
    <a class="small" href="<?= e(BASE_URL) ?>/login.php?portal=<?= e($portalKey) ?>&amp;reason=forgot">Forgot password?</a>
  </div>

  <button type="submit" class="btn btn--primary btn--block">
    <?= e($portal['button']) ?> <?= icon('arrow-right', 'btn__arrow', 18) ?>
  </button>
</form>

<?php if ($portalKey === 'customer'): ?>
  <div class="callout callout--cream">
    <div>
      <strong>New to <?= e(APP_NAME_SHORT) ?>?</strong>
      <p>Your next favourite starts here.</p>
    </div>
    <a class="btn btn--quiet btn--sm" href="register.php">Create account <?= icon('arrow-right', 'btn__arrow', 16) ?></a>
  </div>

  <div class="auth-divider">Here for work?</div>
  <p class="center small">
    <a href="login.php?portal=staff">Staff &amp; admin login <?= icon('arrow-right', '', 14) ?></a>
  </p>
<?php else: ?>
  <div class="callout callout--blue">
    <span class="callout__icon"><?= icon('shield', '', 22) ?></span>
    <div class="u-grow-12">
      <strong>For authorised team members only</strong>
      <p>Use the account provided by your administrator. After
         <?= (int) LOGIN_MAX_FAILS ?> failed attempts, sign-in pauses for
         <?= (int) LOGIN_LOCK_MIN ?> minutes.</p>
    </div>
  </div>

  <p class="center small u-mt-12">
    Looking for your coffee? <a href="login.php">Customer login <?= icon('arrow-right', '', 14) ?></a>
  </p>
<?php endif; ?>

<?php require __DIR__ . '/partials/auth_footer.php'; ?>
