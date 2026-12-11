<?php
/**
 * One-time seeding tool for staff and administrator accounts.
 *
 * Those roles are deliberately NOT creatable from register.html - privilege
 * escalation through a hidden form field is the first thing a marker tries.
 * This page is reachable only with the SETUP_KEY from config.php, and once an
 * administrator exists only an administrator may use it.
 *
 *   http://localhost/zus/tools/create_account.php?key=YOUR_SETUP_KEY
 *
 * DELETE THE WHOLE tools/ FOLDER BEFORE THE FINAL SUBMISSION.
 *
 * It keeps its own markup (rather than a template) because it is a
 * throw-away tool that must still work after the folder is deleted.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

$key = (string) ($_GET['key'] ?? $_POST['key'] ?? '');
if (!hash_equals(SETUP_KEY, $key)) {
    http_response_code(404);
    exit('Not found.');
}

$adminExists = (bool) db_run("SELECT 1 FROM users WHERE role = 'admin' LIMIT 1")->fetchColumn();
if ($adminExists) {
    require_role('admin');          // bootstrap is over
}

$outlets = db_run('SELECT id, name FROM outlets WHERE is_active = 1 ORDER BY name')->fetchAll();
$errors  = [];
$done    = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_guard();

    $role     = (string) ($_POST['role'] ?? '');
    $outletId = ($_POST['outlet_id'] ?? '') !== '' ? (int) $_POST['outlet_id'] : null;
    $password = (string) ($_POST['password'] ?? '');
    $email    = mb_strtolower(clean($_POST['email'] ?? '', 190));
    $name     = clean($_POST['full_name'] ?? '', 100);

    $result = create_privileged_account($name, $email, $password, $role, $outletId);

    if ($result['ok']) {
        if (!empty($_POST['notify'])) {
            mail_staff_invite($email, $name, $role, $password);
        }
        $done = 'Account created (' . $role . ', id ' . $result['user_id'] . ').';
    } else {
        $errors = $result['errors'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Create staff or admin account &middot; <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/zus.css">
</head>
<body class="app">
<main class="page">
  <header class="page__head">
    <p class="kicker">Setup tool</p>
    <h1 class="display title-md">Create a staff or administrator account</h1>
  </header>

  <div class="alert alert--warning" role="alert">
    <span>Delete the <code>tools/</code> folder before submitting the prototype.</span>
  </div>

  <?php if ($done !== null): ?>
    <div class="alert alert--success" role="status"><span><?= e($done) ?></span></div>
  <?php endif; ?>

  <section class="card u-narrow">
    <form method="post" action="create_account.php" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="key" value="<?= e($key) ?>">

      <div class="field">
        <label for="full_name">Full name</label>
        <div class="input-shell"><input type="text" id="full_name" name="full_name" required
          maxlength="100" value="<?= e($_POST['full_name'] ?? '') ?>"></div>
        <span class="field-error"><?= e($errors['full_name'] ?? '') ?></span>
      </div>

      <div class="field">
        <label for="email">Email</label>
        <div class="input-shell"><input type="email" id="email" name="email" required
          maxlength="190" value="<?= e($_POST['email'] ?? '') ?>"></div>
        <span class="field-error"><?= e($errors['email'] ?? '') ?></span>
      </div>

      <div class="field">
        <label for="role">Role</label>
        <select id="role" name="role" required>
          <option value="admin">Administrator</option>
          <option value="staff">Outlet staff</option>
        </select>
        <span class="field-error"><?= e($errors['role'] ?? '') ?></span>
      </div>

      <div class="field">
        <label for="outlet_id">Outlet <span class="muted">(staff only)</span></label>
        <select id="outlet_id" name="outlet_id">
          <option value="">-- none --</option>
          <?php foreach ($outlets as $o): ?>
            <option value="<?= (int) $o['id'] ?>"><?= e($o['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <span class="field-error"><?= e($errors['outlet_id'] ?? '') ?></span>
      </div>

      <div class="field">
        <label for="password">Password</label>
        <div class="input-shell">
          <input type="password" id="password" name="password" required minlength="6" maxlength="8">
          <button type="button" class="icon-btn" data-toggle-password="password" aria-pressed="false">Show</button>
        </div>
        <ul class="rules" id="password-rules" aria-live="polite">
          <li data-rule="length">6-8 characters long</li>
          <li data-rule="uppercase">At least ONE uppercase letter</li>
          <li data-rule="numeric">At least ONE number</li>
          <li data-rule="special">At least ONE special character</li>
          <li data-rule="nospace">No spaces</li>
        </ul>
        <span class="field-error"><?= e($errors['password'] ?? '') ?></span>
      </div>

      <label class="check u-mb-1">
        <input type="checkbox" name="notify" value="1">
        <span>Email the temporary password to this person</span>
      </label>

      <button type="submit" class="btn btn--primary btn--block">Create account</button>
    </form>
  </section>
</main>

<script src="<?= e(BASE_URL) ?>/assets/js/api.js"></script>
<script src="<?= e(BASE_URL) ?>/assets/js/ui.js"></script>
<script src="<?= e(BASE_URL) ?>/assets/js/validate.js"></script>
</body>
</html>
