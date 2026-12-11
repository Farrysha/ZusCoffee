<?php
/**
 * Workspace shell for Outlet Staff and Administrator, rebuilt from SRS
 * Figure 4.1.3.2 (Admin Dashboard): navy sidebar, white top bar with search
 * and account chip, content area on cream.
 *
 * One shell serves both roles. Every sidebar entry is wrapped in a can()
 * test, so an outlet staff account simply does not see the administrator
 * sections - and require_perm() on each page is what actually enforces it.
 *
 * Page sets: $pageTitle, $navCurrent, $workbarTitle.
 */
require_once __DIR__ . '/icons.php';

$pageTitle    ??= APP_NAME;
$navCurrent   ??= '';
$workbarTitle ??= 'Workspace';
$role          = current_role();
$me            = current_user();

function side_link(string $href, string $label, string $iconName, string $current, string $key, ?int $count = null): string
{
    return '<a href="' . e(BASE_URL) . '/' . $href . '"'
        . ($current === $key ? ' aria-current="page"' : '') . '>'
        . icon($iconName, '', 19) . '<span>' . e($label) . '</span>'
        . ($count !== null ? '<span class="count">' . (int) $count . '</span>' : '')
        . '</a>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#111A3F">
<meta name="robots" content="noindex">
<title><?= e($pageTitle) ?> &middot; <?= e(APP_NAME) ?></title>
<link rel="icon" href="<?= e(BASE_URL) ?>/assets/img/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/zus.css">
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>

<div class="workspace" id="workspace">

  <aside class="sidebar" aria-label="Workspace navigation">
    <div class="sidebar__brand">
      <?= brand_mark('light', false, $role === 'admin' ? 'ADMIN PANEL' : 'OUTLET STAFF') ?>
    </div>

    <p class="sidebar__section u-m0">Workspace</p>
    <nav class="sidebar__nav">
      <?php if (can('member.view')): ?>
        <?= side_link('admin/dashboard.php', 'Dashboard', 'grid', $navCurrent, 'dashboard') ?>
      <?php endif; ?>
      <?php if (can('orderqueue.view')): ?>
        <?= side_link('staff/orders.php', 'Orders', 'bag', $navCurrent, 'orders') ?>
      <?php endif; ?>
      <?php if (can('product.manage')): ?>
        <?= side_link('admin/products.php', 'Products', 'box', $navCurrent, 'products') ?>
      <?php endif; ?>
      <?php if (can('member.view')): ?>
        <?= side_link('admin/members.php', 'Customers', 'users', $navCurrent, 'members') ?>
      <?php endif; ?>
      <?php if (can('report.view')): ?>
        <?= side_link('admin/reports.php', 'Reports', 'chart', $navCurrent, 'reports') ?>
      <?php endif; ?>
    </nav>

    <div class="sidebar__rule"></div>

    <p class="sidebar__section u-m0">Security</p>
    <nav class="sidebar__nav">
      <?php if (can('audit.view')): ?>
        <?= side_link('admin/audit.php', 'Access log', 'shield', $navCurrent, 'audit') ?>
      <?php endif; ?>
      <?= side_link('customer/profile.php', 'My password', 'settings', $navCurrent, 'profile') ?>
      <?= side_link('index.php', 'Back to store', 'store', $navCurrent, 'store') ?>
    </nav>

    <div class="sidebar__help">
      <strong>Signed in as</strong>
      <span><?= e($me['full_name'] ?? '') ?></span><br>
      <span class="chip chip--<?= e($role) ?> u-mt-035"><?= e(role_label($role)) ?></span>
      <form method="post" action="<?= e(BASE_URL) ?>/logout.php" class="u-mt-07">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn--ghost btn--sm btn--block"><?= icon('logout', '', 16) ?> Log out</button>
      </form>
    </div>
  </aside>

  <div class="workspace__main">
    <header class="workbar">
      <button type="button" class="icon-btn sidebar-toggle" data-sidebar-toggle
              aria-controls="workspace" aria-expanded="false" aria-label="Show navigation">
        <?= icon('menu', '', 22) ?>
      </button>
      <span class="workbar__title"><?= e($workbarTitle) ?></span>

      <div class="workbar__tools">
        <span class="search-pill">
          <?= icon('search', '', 18) ?>
          <label class="skip-link" for="wq">Search</label>
          <input type="search" id="wq" placeholder="Search orders, members..." maxlength="60">
        </span>
        <span class="icon-btn" aria-hidden="true"><?= icon('bell', '', 20) ?></span>
        <span class="user-menu">
          <span class="avatar"><?= e(strtoupper(mb_substr($me['full_name'] ?? 'U', 0, 2))) ?></span>
          <span>
            <span class="user-menu__name"><?= e($me['full_name'] ?? '') ?></span><br>
            <span class="user-menu__role"><?= e(role_label($role)) ?></span>
          </span>
        </span>
      </div>
    </header>

    <main id="main" class="worksheet">
      <?php foreach (flash_take() as $f): ?>
        <?= alert_box($f['type'], $f['message']) ?>
      <?php endforeach; ?>
