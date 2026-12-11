<?php
/**
 * One-time seeding tool for staff and administrator accounts.
 *
 * Those roles are deliberately NOT creatable from register.php - privilege
 * escalation through a hidden form field is one of the first things a marker
 * will try. This page is reachable only with the SETUP_KEY from config.php,
 * and only an administrator may use it once one exists.
 *
 *   http://localhost/zus/tools/create_account.php?key=YOUR_SETUP_KEY
 *
 * DELETE THE WHOLE tools/ FOLDER BEFORE THE FINAL SUBMISSION.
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
    // Bootstrap is over: from now on only a signed-in admin may add accounts.
    require_role('admin');
}

$outlets = db_run('SELECT id, name FROM outlets WHERE is_active = 1 ORDER BY name')->fetchAll();
$errors  = [];
$done    = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_guard();

    $role     = (string) ($_POST['role'] ?? '');
    $outletId = ($_POST['outlet_id'] ?? '') !== '' ? (int) $_POST['outlet_id'] : null;
    $password = (string) ($_POST['password'] ?? '');

    $result = create_privileged_account(
        clean($_POST['full_name'] ?? '', 100),
        mb_strtolower(clean($_POST['email'] ?? '', 190)),
        $password,
        $role,
        $outletId
    );

    if ($result['ok']) {
        if (!empty($_POST['notify'])) {
            mail_staff_invite(
                mb_strtolower(clean($_POST['email'] ?? '', 190)),
                clean($_POST['full_name'] ?? '', 100),
                $role,
                $password
            );
        }
        $done = 'Account created (' . $role . ', id ' . $result['user_id'] . ').';
    } else {
        $errors = $result['errors'];
    }
}

$panel = [
    'kicker'   => 'Setup tool',
    'title'    => 'Issue an<br>authorised account.',
    'lead'     => 'Staff and administrator accounts are never created from the public registration form.',
    'features' => [
        ['icon' => 'shield', 'title' => 'Key protected', 'text' => 'The page 404s without the setup key in config.php.'],
        ['icon' => 'users',  'title' => 'Admin only',    'text' => 'Once one administrator exists, only an administrator may add more.'],
        ['icon' => 'box',    'title' => 'Remove it',     'text' => 'Delete the tools/ folder before the final submission.'],
    ],
    'foot'     => 'TMF3973 Group G03 prototype.',
];
$crumb = ['label' => 'ADMIN / SETUP', 'link' => ['href' => BASE_URL . '/index.php', 'text' => 'Back to store']];

$pageTitle = 'Create staff / admin account';
require __DIR__ . '/../partials/auth_header.php';
?>
<p class="pill-badge">Setup tool</p>
<h1>Create an authorised account</h1>
<p class="muted">Delete the <code>tools/</code> folder before submitting the prototype.</p>

<?php if ($done): ?><?= alert_box('success', $done) ?><?php endif; ?>

<section>
  <form method="post" action="create_account.php" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="key" value="<?= e($key) ?>">

    <div class="field">
      <label for="full_name">Full name</label>
      <div class="input-shell">
        <span class="input-shell__icon"><?= icon('user', '', 18) ?></span>
        <input type="text" id="full_name" name="full_name" required
               maxlength="100" value="<?= e($_POST['full_name'] ?? '') ?>">
      </div>
      <span class="field-error"><?= e($errors['full_name'] ?? '') ?></span>
    </div>

    <div class="field">
      <label for="email">Email</label>
      <div class="input-shell">
        <span class="input-shell__icon"><?= icon('mail', '', 18) ?></span>
        <input type="email" id="email" name="email" required
               maxlength="190" value="<?= e($_POST['email'] ?? '') ?>">
      </div>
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
        <span class="input-shell__icon"><?= icon('lock', '', 18) ?></span>
        <input type="password" id="password" name="password" required
               minlength="<?= (int) PWD_MIN_LEN ?>" maxlength="<?= (int) PWD_MAX_LEN ?>">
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
      <span class="field-error"><?= e($errors['password'] ?? '') ?></span>
    </div>

    <label class="check u-mb-1">
      <input type="checkbox" id="notify" name="notify" value="1">
      <span>Email the temporary password to this person</span>
    </label>

    <button type="submit" class="btn btn--primary btn--block">Create account</button>
  </form>
</section>
<?php require __DIR__ . '/../partials/auth_footer.php'; ?>
