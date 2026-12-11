<?php
/**
 * Customer-facing chrome, rebuilt from SRS Figure 4.1.2.7:
 * logo, text navigation, search pill, cart and account icons.
 *
 * Navigation is rendered from the permission matrix, so a guest, a customer,
 * a staff member and an administrator each see only the links they may use -
 * and the server still re-checks on the target page (NFR-02).
 */
require_once __DIR__ . '/icons.php';

$pageTitle ??= APP_NAME;
$navCurrent ??= '';
$role = current_role();

function nav_link(string $href, string $label, string $current, string $key): string
{
    return '<a href="' . e(BASE_URL) . '/' . $href . '"'
        . ($current === $key ? ' aria-current="page"' : '') . '>' . e($label) . '</a>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#FAF5EE">
<meta name="description" content="ZUS Coffee e-commerce prototype - TMF3973 Group G03, UNIMAS.">
<title><?= e($pageTitle) ?> &middot; <?= e(APP_NAME) ?></title>
<link rel="icon" href="<?= e(BASE_URL) ?>/assets/img/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/zus.css">
</head>
<body class="app">
<a class="skip-link" href="#main">Skip to content</a>

<header class="topnav">
  <div class="topnav__inner">
    <?= brand_mark('light') ?>

    <nav class="topnav__links" aria-label="Main navigation">
      <?= nav_link('index.php', 'Home', $navCurrent, 'home') ?>
      <?php if (can('catalog.view')): ?>
        <?= nav_link('menu.php', 'Menu', $navCurrent, 'menu') ?>
      <?php endif; ?>
      <?php if (can('order.view_own')): ?>
        <?= nav_link('customer/orders.php', 'My orders', $navCurrent, 'orders') ?>
      <?php endif; ?>
      <?php if (can('orderqueue.view')): ?>
        <?= nav_link('staff/orders.php', 'Order queue', $navCurrent, 'queue') ?>
      <?php endif; ?>
      <?php if (can('member.view')): ?>
        <?= nav_link('admin/dashboard.php', 'Admin', $navCurrent, 'admin') ?>
      <?php endif; ?>
    </nav>

    <div class="topnav__tools">
      <form class="search-pill" role="search" method="get" action="<?= e(BASE_URL) ?>/menu.php">
        <?= icon('search', '', 18) ?>
        <label class="skip-link" for="q">Search drinks</label>
        <input type="search" id="q" name="q" placeholder="Search your favourite drink..." maxlength="60">
      </form>

      <?php if (can('cart.manage')): ?>
        <a class="icon-btn" href="<?= e(BASE_URL) ?>/menu.php" aria-label="Shopping cart"><?= icon('cart', '', 22) ?></a>
      <?php endif; ?>

      <?php if (is_logged_in()): ?>
        <div class="user-menu">
          <span class="avatar" aria-hidden="true"><?= e(strtoupper(mb_substr(current_user()['full_name'], 0, 2))) ?></span>
          <span>
            <span class="user-menu__name"><?= e(current_user()['full_name']) ?></span><br>
            <span class="chip chip--<?= e($role) ?>"><?= e(role_label($role)) ?></span>
          </span>
          <!-- POST + CSRF: another site cannot sign our users out -->
          <form method="post" action="<?= e(BASE_URL) ?>/logout.php" class="u-m0">
            <?= csrf_field() ?>
            <button type="submit" class="icon-btn" aria-label="Log out" title="Log out"><?= icon('logout', '', 20) ?></button>
          </form>
        </div>
      <?php else: ?>
        <span class="chip chip--guest">Guest</span>
        <a class="btn btn--ghost btn--sm" href="<?= e(BASE_URL) ?>/login.php">Log in</a>
        <a class="btn btn--primary btn--sm" href="<?= e(BASE_URL) ?>/register.php">Register</a>
      <?php endif; ?>
    </div>
  </div>
</header>

<main id="main" class="page">
  <?php foreach (flash_take() as $f): ?>
    <?= alert_box($f['type'], $f['message']) ?>
  <?php endforeach; ?>
