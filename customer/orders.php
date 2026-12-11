<?php
/**
 * PLACEHOLDER owned by the FR-07 task owner, laid out like SRS
 * Figure 4.1.2.7 so the real order cards can drop straight in.
 *
 * The rule this module enforces: 'order.view_own' is a customer permission,
 * and the query MUST be filtered by current_user_id() - FR-07 AC-2 requires
 * that a customer cannot read another customer's orders.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_perm('order.view_own');

$filters = ['all' => 'All orders', 'preparing' => 'Preparing', 'ready' => 'Ready', 'completed' => 'Completed'];
$active  = array_key_exists((string) ($_GET['status'] ?? ''), $filters) ? (string) $_GET['status'] : 'all';

$pageTitle  = 'My orders';
$navCurrent = 'orders';
require __DIR__ . '/../partials/app_header.php';
?>
<header class="page__head">
  <p class="breadcrumb">Account <span>/</span> Orders</p>
  <h1 class="display">Your coffee memories.</h1>
  <p class="muted">Track your next sip or bring back an old favourite.</p>
</header>

<ul class="pills">
  <?php foreach ($filters as $key => $label): ?>
    <li>
      <a class="pill" href="orders.php?status=<?= e($key) ?>"
         <?= $active === $key ? 'aria-current="true"' : '' ?>><?= e($label) ?></a>
    </li>
  <?php endforeach; ?>
</ul>

<?= alert_box('info', 'Order history is implemented by the FR-07 task owner. The card below shows the markup and the access rule to follow.') ?>

<article class="record" aria-label="Example order card">
  <div class="record__top">
    <div>
      <p class="record__id u-m0">#ZUS261117001</p>
      <p class="small muted u-m0">17 Nov 2026 &middot; 9:24 AM</p>
    </div>
    <span class="badge badge--ok">Ready for pickup</span>
  </div>
  <div class="record__body">
    <span class="record__thumb"><img src="<?= e(BASE_URL) ?>/assets/img/iced-latte.svg" alt="" width="72" height="72"></span>
    <div class="record__meta">
      <h3>Iced Americano + Matcha Latte</h3>
      <p class="small muted u-m0">RM 31.80 &middot; 2 items &middot; ZUS Coffee UNIMAS</p>
    </div>
    <a class="btn btn--primary btn--pill" href="orders.php">Track order <?= icon('arrow-right', 'btn__arrow', 18) ?></a>
  </div>
</article>

<section class="card">
  <h2>Contract for the FR-07 task owner</h2>
  <pre><code>require_perm('order.view_own');

$orders = db_run(
    'SELECT * FROM orders WHERE user_id = :uid ORDER BY created_at DESC',
    [':uid' =&gt; current_user_id()]        // FR-07 AC-2
)-&gt;fetchAll();

// single-order page: role is not enough, check ownership
require_owner_or_perm((int) $order['user_id'], 'order.view_all');</code></pre>
</section>
<?php require __DIR__ . '/../partials/app_footer.php'; ?>
