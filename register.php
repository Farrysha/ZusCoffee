<?php
/**
 * Member Registration  -  project requirement 3, FR-01 AC-1 and AC-2.
 * Same split shell as the login screen (SRS Figure 4.1.2.1), with the five
 * password rules shown as a live checklist instead of one blunt error.
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

if (is_logged_in()) {
    redirect(role_home(current_role()));
}

$errors = [];
$values = ['full_name' => '', 'email' => '', 'phone' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_guard();

    $result = register_customer($_POST);
    $errors = $result['errors'];
    $values = $result['values'];

    if ($result['ok']) {
        flash_set('success', REQUIRE_EMAIL_VERIFICATION
            ? 'Account created. We emailed a verification link to ' . $values['email'] . '.'
            : 'Account created. You can log in now.');
        if (!$result['mail_sent']) {
            flash_set('warning', 'We could not send the confirmation email right now. Your account is still created.');
        }
        redirect('login.php?registered=1');
    }
}

$panel = [
    'kicker'     => 'Join the club',
    'title'      => 'Good Coffee.<br>Better with you.',
    'lead'       => 'Create an account to save favourites, check out faster and follow every order.',
    'art'        => 'hot-latte.svg',
    'caption'    => 'A little more rewarding, every day.',
    'captionSub' => 'Members keep their cart, their receipts and their order history in one place.',
    'foot'       => 'A necessity. Not a luxury.',
];
$crumb = [
    'label' => 'ACCOUNT / REGISTER',
    'link'  => ['href' => BASE_URL . '/menu.php', 'text' => 'Continue shopping'],
];

$pageTitle = 'Create your account';
require __DIR__ . '/partials/auth_header.php';
?>

<p class="pill-badge">Customer account</p>
<h1>Create your account</h1>
<p class="muted">A member account is needed to place an order (A-04). Browsing the menu stays open to everyone.</p>

<?php if (!empty($errors['form'])): ?>
  <?= alert_box('error', $errors['form']) ?>
<?php elseif ($errors !== []): ?>
  <?= alert_box('error', 'Please correct the highlighted fields below.') ?>
<?php endif; ?>

<!-- novalidate: the page shows our own messages, not the browser defaults -->
<form id="register-form" method="post" action="register.php" novalidate autocomplete="on">
  <?= csrf_field() ?>

  <div class="field">
    <label for="full_name">Full name</label>
    <span class="hint">Letters only. Spaces, hyphens and apostrophes are allowed between words.</span>
    <div class="input-shell<?= isset($errors['full_name']) ? ' input-shell--invalid' : '' ?>">
      <span class="input-shell__icon"><?= icon('user', '', 18) ?></span>
      <input type="text" id="full_name" name="full_name" maxlength="100" required
             autocomplete="name" placeholder="Enter your full name"
             value="<?= e($values['full_name']) ?>">
    </div>
    <span class="field-error" data-error-for="full_name"><?= e($errors['full_name'] ?? '') ?></span>
  </div>

  <div class="field">
    <label for="email">Email address</label>
    <span class="hint">Used to sign in and to receive your order confirmations.</span>
    <div class="input-shell<?= isset($errors['email']) ? ' input-shell--invalid' : '' ?>">
      <span class="input-shell__icon"><?= icon('mail', '', 18) ?></span>
      <input type="email" id="email" name="email" maxlength="190" required
             autocomplete="email" placeholder="name@example.com"
             value="<?= e($values['email']) ?>">
    </div>
    <span class="field-error" data-error-for="email"><?= e($errors['email'] ?? '') ?></span>
  </div>

  <div class="field">
    <label for="phone">Phone number <span class="muted">(optional)</span></label>
    <div class="input-shell<?= isset($errors['phone']) ? ' input-shell--invalid' : '' ?>">
      <span class="input-shell__icon"><?= icon('user', '', 18) ?></span>
      <input type="tel" id="phone" name="phone" maxlength="20" autocomplete="tel"
             placeholder="0123456789" value="<?= e($values['phone']) ?>">
    </div>
    <span class="field-error" data-error-for="phone"><?= e($errors['phone'] ?? '') ?></span>
  </div>

  <div class="field">
    <label for="password">Password</label>
    <div class="input-shell<?= isset($errors['password']) ? ' input-shell--invalid' : '' ?>">
      <span class="input-shell__icon"><?= icon('lock', '', 18) ?></span>
      <input type="password" id="password" name="password" required
             minlength="<?= (int) PWD_MIN_LEN ?>" maxlength="<?= (int) PWD_MAX_LEN ?>"
             autocomplete="new-password" placeholder="Create a password">
      <button type="button" class="icon-btn" data-toggle-password="password"
              aria-pressed="false" aria-label="Show password">
        <span data-eye="show"><?= icon('eye', '', 18) ?></span>
        <span data-eye="hide" hidden><?= icon('eye-off', '', 18) ?></span>
      </button>
    </div>
    <ul class="rules" id="password-rules" aria-live="polite">
      <?php foreach (password_rule_labels() as $rule => $label): ?>
        <li data-rule="<?= e($rule) ?>"><?= e(ucfirst($label)) ?></li>
      <?php endforeach; ?>
    </ul>
    <span class="field-error" data-error-for="password"><?= e($errors['password'] ?? '') ?></span>
  </div>

  <div class="field">
    <label for="password_confirm">Confirm password</label>
    <div class="input-shell">
      <span class="input-shell__icon"><?= icon('lock', '', 18) ?></span>
      <input type="password" id="password_confirm" name="password_confirm" required
             minlength="<?= (int) PWD_MIN_LEN ?>" maxlength="<?= (int) PWD_MAX_LEN ?>"
             autocomplete="new-password" placeholder="Repeat your password">
      <button type="button" class="icon-btn" data-toggle-password="password_confirm"
              aria-pressed="false" aria-label="Show password">
        <span data-eye="show"><?= icon('eye', '', 18) ?></span>
        <span data-eye="hide" hidden><?= icon('eye-off', '', 18) ?></span>
      </button>
    </div>
    <span class="field-error" data-error-for="password_confirm"></span>
  </div>

  <label class="check u-mb-11">
    <input type="checkbox" id="agree_terms" name="agree_terms" value="1" required
           <?= !empty($_POST['agree_terms']) ? 'checked' : '' ?>>
    <span>I understand this is an academic prototype and that all payments are simulated.</span>
  </label>
  <span class="field-error" data-error-for="agree_terms"><?= e($errors['agree_terms'] ?? '') ?></span>

  <button type="submit" class="btn btn--primary btn--block">
    Create account <?= icon('arrow-right', 'btn__arrow', 18) ?>
  </button>
</form>

<div class="callout callout--cream">
  <div>
    <strong>Already a member?</strong>
    <p>Pick up where you left off.</p>
  </div>
  <a class="btn btn--quiet btn--sm" href="login.php">Log in <?= icon('arrow-right', 'btn__arrow', 16) ?></a>
</div>

<p class="center small u-mt-12">
  Outlet staff and administrator accounts are created by the administrator, not from this form.
</p>

<?php require __DIR__ . '/partials/auth_footer.php'; ?>
