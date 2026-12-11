<?php
/** Registered Customer dashboard - the MF-01 landing page after login. */
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('customer');

$user = find_user(current_user_id());

$pageTitle  = 'My account';
$navCurrent = '';
require __DIR__ . '/../partials/app_header.php';
?>
<header class="page__head">
  <p class="breadcrumb">Account <span>/</span> Overview</p>
  <h1 class="display">Hello, <?= e(explode(' ', (string) $user['full_name'])[0]) ?>.</h1>
  <p class="muted">Everything about your <?= e(APP_NAME_SHORT) ?> account in one place.</p>
</header>

<div class="stats">
  <div class="stat">
    <div class="stat__top">
      <span class="stat__label">Member since</span>
      <span class="stat__icon"><?= icon('user', '', 20) ?></span>
    </div>
    <p class="stat__value"><?= e(date('M Y', strtotime((string) $user['created_at']))) ?></p>
    <p class="stat__foot">Account status: <?= e(ucfirst((string) $user['status'])) ?></p>
  </div>

  <div class="stat">
    <div class="stat__top">
      <span class="stat__label">Last sign-in</span>
      <span class="stat__icon stat__icon--ok"><?= icon('check', '', 20) ?></span>
    </div>
    <p class="stat__value stat__value--sm">
      <?= e($user['last_login_at'] ? date('d M Y, H:i', strtotime((string) $user['last_login_at'])) : 'This is your first visit') ?>
    </p>
    <p class="stat__foot">From this device and network.</p>
  </div>

  <div class="stat">
    <div class="stat__top">
      <span class="stat__label">Session ends in</span>
      <span class="stat__icon"><?= icon('clock', '', 20) ?></span>
    </div>
    <?php $left = (int) session_remaining_idle(); ?>
    <p class="stat__value" id="session-countdown" data-remaining="<?= $left ?>">
      <?= (int) floor($left / 60) ?>m <?= str_pad((string) ($left % 60), 2, '0', STR_PAD_LEFT) ?>s
    </p>
    <p class="stat__foot">Idle timeout, counted down live and enforced on the server.</p>
  </div>
</div>

<div class="cols cols--2-1">
  <section class="card">
    <div class="card__head">
      <div>
        <h2>What you can do</h2>
        <p class="muted">Your member permissions, straight from the access-control matrix.</p>
      </div>
    </div>
    <div class="actions u-mb-1">
      <a class="btn btn--primary btn--pill" href="<?= e(BASE_URL) ?>/menu.php">Browse the menu <?= icon('arrow-right', 'btn__arrow', 18) ?></a>
      <a class="btn btn--ghost btn--pill" href="<?= e(BASE_URL) ?>/customer/orders.php">My orders</a>
      <a class="btn btn--ghost btn--pill" href="<?= e(BASE_URL) ?>/customer/profile.php">Profile &amp; password</a>
    </div>
    <ul class="perm-list">
      <?php foreach (permissions_for('customer') as $perm): ?>
        <li><?= e($perm) ?></li>
      <?php endforeach; ?>
    </ul>
  </section>

  <section class="card">
    <h2>Your details</h2>
    <table class="data data--compact">
      <tbody>
        <tr><th scope="row" class="th-plain">Name</th>
            <td><strong><?= e($user['full_name']) ?></strong></td></tr>
        <tr><th scope="row" class="th-plain">Email</th>
            <td><?= e($user['email']) ?></td></tr>
        <tr><th scope="row" class="th-plain">Phone</th>
            <td><?= e($user['phone'] ?? 'Not added') ?></td></tr>
        <tr><th scope="row" class="th-plain">Role</th>
            <td><span class="chip chip--customer">Registered Customer</span></td></tr>
      </tbody>
    </table>
    <p class="small muted u-mt-08">
      Cart, checkout and receipts are built by the FR-05 / FR-06 task owners and
      plug into this session.
    </p>
  </section>
</div>
<?php require __DIR__ . '/../partials/app_footer.php'; ?>
