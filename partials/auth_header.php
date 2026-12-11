<?php
/**
 * Split-screen authentication shell.
 * Rebuilt from SRS Figure 4.1.2.1 (Account Registration and Log In) and
 * Figure 4.1.3.1 (Admin Login): navy marketing panel on the left, form
 * column on the right, breadcrumb above and a thin footer below.
 *
 * The page sets these before including:
 *   $pageTitle   browser tab title
 *   $panel       ['kicker','title','lead','art'?,'caption'?,'features'?,'foot'?]
 *   $crumb       ['label' => 'ZUS COFFEE / ACCOUNT', 'link' => [...]]
 */
require_once __DIR__ . '/icons.php';

$pageTitle ??= APP_NAME;
$panel     ??= [];
$crumb     ??= ['label' => 'ACCOUNT'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#111A3F">
<meta name="description" content="Account access for the ZUS Coffee e-commerce prototype (TMF3973 Group G03).">
<title><?= e($pageTitle) ?> &middot; <?= e(APP_NAME) ?></title>
<link rel="icon" href="<?= e(BASE_URL) ?>/assets/img/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/zus.css">
</head>
<body class="auth-page">
<a class="skip-link" href="#auth-form">Skip to the form</a>

<div class="auth-grid">

  <!-- ============ left: brand panel ============ -->
  <aside class="auth-panel">
    <?= brand_mark('light', true) ?>

    <div>
      <p class="kicker auth-panel__kicker"><?= e($panel['kicker'] ?? '') ?></p>
      <h1 class="auth-panel__title"><?= $panel['title'] ?? '' /* trusted template markup */ ?></h1>
      <?php if (!empty($panel['lead'])): ?>
        <p class="auth-panel__lead"><?= e($panel['lead']) ?></p>
      <?php endif; ?>
    </div>

    <?php if (!empty($panel['features'])): ?>
      <div class="feature-list">
        <?php foreach ($panel['features'] as $f): ?>
          <div class="feature">
            <span class="feature__icon"><?= icon($f['icon'], '', 22) ?></span>
            <div>
              <h3><?= e($f['title']) ?></h3>
              <p><?= e($f['text']) ?></p>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if (!empty($panel['art'])): ?>
      <figure class="auth-panel__art u-mt-auto">
        <img src="<?= e(BASE_URL) ?>/assets/img/<?= e($panel['art']) ?>"
             alt="" width="480" height="320" loading="lazy" decoding="async">
      </figure>
      <?php if (!empty($panel['caption'])): ?>
        <p class="auth-panel__caption"><?= e($panel['caption']) ?></p>
      <?php endif; ?>
      <?php if (!empty($panel['captionSub'])): ?>
        <p class="small auth-panel__sub"><?= e($panel['captionSub']) ?></p>
      <?php endif; ?>
    <?php endif; ?>

    <p class="auth-panel__foot"><?= e($panel['foot'] ?? 'Academic prototype - payments are simulated.') ?></p>
  </aside>

  <!-- ============ right: form column ============ -->
  <main class="auth-main">
    <div class="auth-topbar">
      <p class="breadcrumb u-m0">
        <?= e(APP_NAME) ?> <span>/</span> <span><?= e($crumb['label']) ?></span>
      </p>
      <?php if (!empty($crumb['link'])): ?>
        <a class="btn btn--quiet btn--sm" href="<?= e($crumb['link']['href']) ?>">
          <?= icon('arrow-left', '', 16) ?> <?= e($crumb['link']['text']) ?>
        </a>
      <?php endif; ?>
    </div>

    <div class="auth-form-wrap" id="auth-form">
      <?php foreach (flash_take() as $f): ?>
        <?= alert_box($f['type'], $f['message']) ?>
      <?php endforeach; ?>
