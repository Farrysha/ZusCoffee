<?php
/**
 * Landing page - the prototype's entry point (requirement 9: the site must
 * start at index.php). The storefront belongs to the FR-02 owner; this page
 * carries the account module and shows which role the visitor is in, which
 * makes the access-control story easy to demonstrate in the QA session.
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$role = current_role();

$pageTitle  = 'Home';
$navCurrent = 'home';
require __DIR__ . '/partials/app_header.php';
?>

<section class="card hero">
  <div>
    <p class="kicker">Your daily dose of good</p>
    <h1 class="display title-xl">
      Good Coffee. Good Vibes.
    </h1>
    <p class="u-measure">
      Browse the menu as a guest. Create a member account to build a cart,
      check out with our simulated payment and follow every order.
    </p>
    <div class="actions">
      <a class="btn btn--primary btn--pill" href="menu.php">Browse the menu <?= icon('arrow-right', 'btn__arrow', 18) ?></a>
      <?php if (!is_logged_in()): ?>
        <a class="btn btn--ghost btn--pill" href="register.php">Create an account</a>
        <a class="btn btn--quiet btn--pill" href="login.php">Log in</a>
      <?php else: ?>
        <a class="btn btn--ghost btn--pill" href="<?= e(role_home($role)) ?>">Go to my dashboard</a>
      <?php endif; ?>
    </div>
  </div>
</section>

<section class="card u-mt">
  <div class="card__head">
    <div>
      <h2>You are browsing as <span class="chip chip--<?= e($role) ?>"><?= e(role_label($role)) ?></span></h2>
      <p class="muted">
        Permissions this role holds in the access-control matrix
        (<code>includes/rbac.php</code>). Struck-through entries are refused,
        and the server re-checks every one of them on the target page.
      </p>
    </div>
  </div>
  <ul class="perm-list">
    <?php
    $all = [];
    foreach (['guest', 'customer', 'staff', 'admin'] as $r) {
        $all = array_merge($all, permissions_for($r));
    }
    $all = array_unique($all);
    sort($all);
    foreach ($all as $perm): ?>
      <li class="<?= can($perm) ? '' : 'denied' ?>"><?= e($perm) ?></li>
    <?php endforeach; ?>
  </ul>
</section>

<?php if (!is_logged_in()): ?>
<section class="card u-mt">
  <h2>Two doors into the prototype</h2>
  <div class="cols cols--2-1 u-mt-08">
    <div class="callout callout--cream">
      <div>
        <strong>Customers</strong>
        <p>Register, then log in to order.</p>
      </div>
      <a class="btn btn--ghost btn--sm" href="login.php">Member login</a>
    </div>
    <div class="callout callout--blue">
      <span class="callout__icon"><?= icon('shield', '', 22) ?></span>
      <div class="u-grow-8">
        <strong>Staff &amp; admin</strong>
        <p>Accounts are issued by the administrator.</p>
      </div>
      <a class="btn btn--ghost btn--sm" href="login.php?portal=staff">Workspace login</a>
    </div>
  </div>
</section>
<?php endif; ?>

<?php require __DIR__ . '/partials/app_footer.php'; ?>
