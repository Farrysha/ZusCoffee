<?php
/**
 * PLACEHOLDER owned by the FR-02 / FR-03 task owner.
 * Kept so the navigation works end to end and so the guest boundary is
 * visible: browsing is public, 'cart.manage' is not (FR-05 AC-3).
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_perm('catalog.view');

$pageTitle  = 'Menu';
$navCurrent = 'menu';
require __DIR__ . '/partials/app_header.php';
?>
<header class="page__head">
  <p class="kicker">Menu</p>
  <h1 class="display">Find your next favourite.</h1>
  <p class="muted">Browsing is open to everyone. Ordering needs a member account.</p>
</header>

<ul class="pills">
  <li><a class="pill" href="menu.php" aria-current="true">All drinks</a></li>
  <li><a class="pill" href="menu.php?c=coffee">Coffee</a></li>
  <li><a class="pill" href="menu.php?c=non-coffee">Non-coffee</a></li>
  <li><a class="pill" href="menu.php?c=food">Food</a></li>
</ul>

<?php if (can('cart.manage')): ?>
  <?= alert_box('success', 'You are signed in as a member, so add-to-cart and checkout are available to you.') ?>
<?php else: ?>
  <div class="callout callout--cream u-mb">
    <div>
      <strong>Browsing as a guest</strong>
      <p>Register or log in to add items to a cart and check out.</p>
    </div>
    <span class="actions">
      <a class="btn btn--primary btn--sm" href="register.php">Create account</a>
      <a class="btn btn--ghost btn--sm" href="login.php">Log in</a>
    </span>
  </div>
<?php endif; ?>

<section class="card">
  <h2>Product catalogue</h2>
  <p class="muted u-m0">
    Implemented by the FR-02 / FR-03 task owner. This page only demonstrates
    the permission boundary that the account module provides.
  </p>
</section>
<?php require __DIR__ . '/partials/app_footer.php'; ?>
