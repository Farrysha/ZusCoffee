<?php
/**
 * Shared page shell. $pageTitle and $pageClass may be set before including.
 * Every dynamic value is printed through e() - that is the project's XSS
 * defence (requirement 7.i): escaping happens at output, in one place.
 */
$pageTitle ??= APP_NAME;
$pageClass ??= '';
$role       = current_role();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="description" content="ZUS Coffee e-commerce prototype - TMF3973 Group G03, UNIMAS.">
<title><?= e($pageTitle) ?> &middot; <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/auth.css">
</head>
<body class="<?= e($pageClass) ?>">
<a class="skip-link" href="#main">Skip to content</a>

<header class="site-header">
  <div class="shell shell--header">
    <a class="brand" href="<?= e(BASE_URL) ?>/index.php">
      <span class="brand__mark" aria-hidden="true">Z</span>
      <span class="brand__text"><?= e(APP_NAME) ?></span>
    </a>

    <nav class="nav" aria-label="Main navigation">
      <a href="<?= e(BASE_URL) ?>/index.php">Home</a>

      <?php if (can('catalog.view')): ?>
        <a href="<?= e(BASE_URL) ?>/menu.php">Menu</a>
      <?php endif; ?>

      <?php if (can('order.view_own')): ?>
        <a href="<?= e(BASE_URL) ?>/customer/orders.php">My orders</a>
      <?php endif; ?>

      <?php if (can('orderqueue.view')): ?>
        <a href="<?= e(BASE_URL) ?>/staff/orders.php">Order queue</a>
      <?php endif; ?>

      <?php if (can('member.view')): ?>
        <a href="<?= e(BASE_URL) ?>/admin/dashboard.php">Admin</a>
      <?php endif; ?>
    </nav>

    <div class="account-box">
      <?php if (is_logged_in()): ?>
        <span class="account-box__who">
          <strong><?= e(current_user()['full_name']) ?></strong>
          <span class="chip chip--<?= e($role) ?>"><?= e(role_label($role)) ?></span>
        </span>
        <!-- Logout is a POST with a CSRF token, so a third-party page
             cannot sign the user out with an <img src="logout.php"> trick. -->
        <form class="inline-form" method="post" action="<?= e(BASE_URL) ?>/logout.php">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn--ghost btn--sm">Log out</button>
        </form>
      <?php else: ?>
        <span class="chip chip--guest">Guest User</span>
        <a class="btn btn--ghost btn--sm" href="<?= e(BASE_URL) ?>/login.php">Log in</a>
        <a class="btn btn--primary btn--sm" href="<?= e(BASE_URL) ?>/register.php">Register</a>
      <?php endif; ?>
    </div>
  </div>
</header>

<main id="main" class="shell">
<?= flash_render() ?>
