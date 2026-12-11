<?php
/**
 * Logout  -  FR-01 AC-5.
 * Only a POST with a valid CSRF token signs the user out, so another site
 * cannot do it with an <img src="logout.php"> trick. A GET shows a confirm.
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_guard();
    logout_current_user();

    session_boot();                       // fresh anonymous session for the flash
    flash_set('success', 'You have been signed out.');
    redirect('login.php?reason=logged_out');
}

if (!is_logged_in()) {
    redirect('login.php');
}

$pageTitle = 'Log out';
require __DIR__ . '/partials/app_header.php';
?>
<section class="card u-narrow">
  <h1 class="display title-sm">Log out?</h1>
  <p>
    You are signed in as <strong><?= e(current_user()['full_name']) ?></strong>
    (<?= e(role_label(current_role())) ?>).
  </p>
  <form method="post" action="logout.php">
    <?= csrf_field() ?>
    <div class="actions">
      <button type="submit" class="btn btn--danger"><?= icon('logout', '', 18) ?> Yes, log me out</button>
      <a class="btn btn--ghost" href="<?= e(BASE_URL) ?>/<?= e(role_home(current_role())) ?>">Stay signed in</a>
    </div>
  </form>
</section>
<?php require __DIR__ . '/partials/app_footer.php'; ?>
