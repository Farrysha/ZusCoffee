<?php
/**
 * Profile and password page (requirement 4.i "edit profile detail").
 *
 * Any signed-in account may edit its own details, so the page picks the
 * chrome that matches the role: customers get the storefront header, staff
 * and administrators get the workspace shell.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_perm('profile.edit');

$userId = (int) current_user_id();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_guard();
    $action = $_POST['action'] ?? '';

    if ($action === 'profile') {
        $name  = clean($_POST['full_name'] ?? '', 100);
        $phone = clean($_POST['phone'] ?? '', 20);

        if ($msg = validate_full_name($name)) { $errors['full_name'] = $msg; }
        if ($msg = validate_phone($phone))    { $errors['phone']     = $msg; }

        if ($errors === []) {
            db_run('UPDATE users SET full_name = :n, phone = :p WHERE id = :id', [
                ':n' => $name, ':p' => $phone !== '' ? $phone : null, ':id' => $userId,
            ]);
            $_SESSION['full_name'] = $name;
            log_auth_event($userId, 'profile_updated');
            flash_set('success', 'Your profile has been updated.');
            redirect('customer/profile.php');
        }
    }

    if ($action === 'password') {
        $result = change_password(
            $userId,
            (string) ($_POST['current_password'] ?? ''),
            (string) ($_POST['password'] ?? ''),
            (string) ($_POST['password_confirm'] ?? '')
        );
        if ($result['ok']) {
            flash_set('success', 'Password changed. Any other device signed in to this account has been signed out.');
            redirect('customer/profile.php');
        }
        $errors = $result['errors'];
    }
}

$user         = find_user($userId);
$useWorkspace = has_role('staff', 'admin');

$pageTitle    = 'Profile and password';
$navCurrent   = 'profile';
$workbarTitle = 'My account';
require __DIR__ . '/../partials/' . ($useWorkspace ? 'admin_header.php' : 'app_header.php');
?>

<header class="<?= $useWorkspace ? 'worksheet__head' : 'page__head' ?>">
  <div>
    <p class="breadcrumb">Account <span>/</span> Profile</p>
    <h1 class="display">Your details.</h1>
    <p class="muted">Update how we address you, and change the password you sign in with.</p>
  </div>
</header>

<div class="cols cols--2-1">
  <section class="card">
    <div class="card__head">
      <div><h2>Profile</h2><p class="muted">Name and phone are editable; the sign-in email is fixed in the prototype.</p></div>
    </div>

    <form method="post" action="profile.php" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="profile">

      <div class="field">
        <label for="full_name">Full name</label>
        <div class="input-shell<?= isset($errors['full_name']) ? ' input-shell--invalid' : '' ?>">
          <span class="input-shell__icon"><?= icon('user', '', 18) ?></span>
          <input type="text" id="full_name" name="full_name" maxlength="100" required
                 value="<?= e($user['full_name']) ?>">
        </div>
        <span class="field-error" data-error-for="full_name"><?= e($errors['full_name'] ?? '') ?></span>
      </div>

      <div class="field">
        <label for="email">Email address</label>
        <div class="input-shell input-shell--readonly">
          <span class="input-shell__icon"><?= icon('mail', '', 18) ?></span>
          <input type="email" id="email" value="<?= e($user['email']) ?>" disabled>
        </div>
        <span class="hint">The sign-in email cannot be changed here.</span>
      </div>

      <div class="field">
        <label for="phone">Phone number</label>
        <div class="input-shell<?= isset($errors['phone']) ? ' input-shell--invalid' : '' ?>">
          <span class="input-shell__icon"><?= icon('user', '', 18) ?></span>
          <input type="tel" id="phone" name="phone" maxlength="20" value="<?= e($user['phone'] ?? '') ?>">
        </div>
        <span class="field-error" data-error-for="phone"><?= e($errors['phone'] ?? '') ?></span>
      </div>

      <button type="submit" class="btn btn--primary">Save details</button>
    </form>
  </section>

  <section class="card">
    <div class="card__head">
      <div><h2>Change password</h2><p class="muted">Same five rules as registration.</p></div>
    </div>

    <?php if (isset($errors['current']) || isset($errors['password'])): ?>
      <?= alert_box('error', $errors['current'] ?? $errors['password']) ?>
    <?php endif; ?>

    <form method="post" action="profile.php" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="password">

      <div class="field">
        <label for="current_password">Current password</label>
        <div class="input-shell">
          <span class="input-shell__icon"><?= icon('lock', '', 18) ?></span>
          <input type="password" id="current_password" name="current_password" required autocomplete="current-password">
          <button type="button" class="icon-btn" data-toggle-password="current_password" aria-pressed="false" aria-label="Show password">
            <span data-eye="show"><?= icon('eye', '', 18) ?></span>
            <span data-eye="hide" hidden><?= icon('eye-off', '', 18) ?></span>
          </button>
        </div>
      </div>

      <div class="field">
        <label for="password">New password</label>
        <div class="input-shell">
          <span class="input-shell__icon"><?= icon('lock', '', 18) ?></span>
          <input type="password" id="password" name="password" required
                 minlength="<?= (int) PWD_MIN_LEN ?>" maxlength="<?= (int) PWD_MAX_LEN ?>"
                 autocomplete="new-password">
          <button type="button" class="icon-btn" data-toggle-password="password" aria-pressed="false" aria-label="Show password">
            <span data-eye="show"><?= icon('eye', '', 18) ?></span>
            <span data-eye="hide" hidden><?= icon('eye-off', '', 18) ?></span>
          </button>
        </div>
        <ul class="rules" id="password-rules" aria-live="polite">
          <?php foreach (password_rule_labels() as $rule => $label): ?>
            <li data-rule="<?= e($rule) ?>"><?= e(ucfirst($label)) ?></li>
          <?php endforeach; ?>
        </ul>
      </div>

      <div class="field">
        <label for="password_confirm">Confirm new password</label>
        <div class="input-shell">
          <span class="input-shell__icon"><?= icon('lock', '', 18) ?></span>
          <input type="password" id="password_confirm" name="password_confirm" required autocomplete="new-password">
          <button type="button" class="icon-btn" data-toggle-password="password_confirm" aria-pressed="false" aria-label="Show password">
            <span data-eye="show"><?= icon('eye', '', 18) ?></span>
            <span data-eye="hide" hidden><?= icon('eye-off', '', 18) ?></span>
          </button>
        </div>
      </div>

      <button type="submit" class="btn btn--primary">Change password</button>
      <p class="small muted u-mt-07">
        Changing the password signs out every other device on this account.
      </p>
    </form>
  </section>
</div>

<?php require __DIR__ . '/../partials/' . ($useWorkspace ? 'admin_footer.php' : 'app_footer.php'); ?>
