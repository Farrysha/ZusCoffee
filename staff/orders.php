<?php
/**
 * Outlet Staff order queue  -  FR-09 AC-3: staff may view orders and update
 * statuses, nothing else. Administrators reach the same page and see every
 * outlet. Layout follows SRS Figure 4.1.3.2 (workspace shell).
 *
 * The orders table belongs to the FR-06 / FR-09 task owner; until it exists
 * this page proves the access boundary and shows the query to use.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_perm('orderqueue.view');

$isAdmin  = can('order.view_all');
$outletId = $_SESSION['outlet_id'] ?? null;
$user     = find_user(current_user_id());

if (!$isAdmin && $outletId === null) {
    flash_set('error', 'Your account is not linked to an outlet yet. Ask the administrator to assign one.');
}

$orders     = [];
$tableReady = false;
try {
    $sql    = 'SELECT id, user_id, outlet_id, status, total, created_at FROM orders';
    $params = [];
    if (!$isAdmin) {
        if ($outletId === null) {
            throw new RuntimeException('staff without outlet');
        }
        $sql .= ' WHERE outlet_id = :oid';
        $params[':oid'] = $outletId;
    }
    $sql .= ' ORDER BY created_at DESC';
    $orders     = db_run($sql, $params)->fetchAll();
    $tableReady = true;
} catch (Throwable $e) {
    $tableReady = false;
}

$statusBadge = [
    'Pending'   => 'badge--warn',
    'Preparing' => 'badge--info',
    'Ready'     => 'badge--ok',
    'Completed' => 'badge--neutral',
];

$pageTitle    = 'Order queue';
$navCurrent   = 'orders';
$workbarTitle = $isAdmin ? 'Orders - all outlets' : 'Orders - ' . ($user['outlet_name'] ?? 'unassigned');
require __DIR__ . '/../partials/admin_header.php';
?>

<div class="worksheet__head">
  <div>
    <h1 class="display title-md">Order queue</h1>
    <p class="muted u-m0">
      <?= $isAdmin
          ? 'Administrator view: incoming orders from every outlet.'
          : 'Outlet: <strong>' . e($user['outlet_name'] ?? 'unassigned') . '</strong>. You can view these orders and update their status.' ?>
    </p>
  </div>
  <span class="chip chip--<?= e(current_role()) ?>"><?= e(role_label(current_role())) ?></span>
</div>

<ul class="pills">
  <li><a class="pill" href="orders.php" aria-current="true">All</a></li>
  <li><a class="pill" href="orders.php?status=Pending">Pending</a></li>
  <li><a class="pill" href="orders.php?status=Preparing">Preparing</a></li>
  <li><a class="pill" href="orders.php?status=Ready">Ready</a></li>
  <li><a class="pill" href="orders.php?status=Completed">Completed</a></li>
</ul>

<?php if (!$tableReady): ?>
  <?= alert_box('info', 'The orders table is not in the database yet (FR-06 / FR-09 task owner). The guard on this page is already live: a Registered Customer who opens this URL gets 403.') ?>

  <div class="cols cols--2-1">
    <section class="card">
      <h2>Contract for the FR-09 task owner</h2>
      <pre><code>require_perm('orderqueue.view');        // page guard
require_perm('order.update_status');    // before an UPDATE

// staff stay inside their own outlet
if (!can('order.view_all')) {
    $sql .= ' WHERE outlet_id = :oid';
    $params[':oid'] = $_SESSION['outlet_id'];
}

// whitelist the status - never trust $_POST
$allowed = ['Pending','Preparing','Ready','Completed'];
if (!in_array($status, $allowed, true)) { /* reject */ }</code></pre>
    </section>

    <section class="card">
      <h2>Status vocabulary</h2>
      <p class="muted">FR-09 AC-2 fixes these four values; the badges are already styled.</p>
      <div class="actions">
        <?php foreach ($statusBadge as $label => $cls): ?>
          <span class="badge <?= e($cls) ?>"><?= e($label) ?></span>
        <?php endforeach; ?>
      </div>
      <p class="small muted u-mt-1">
        Every status change should be written to <code>auth_audit_log</code> or
        an order history table so the customer's tracking view stays truthful
        (FR-09 AC-4).
      </p>
    </section>
  </div>
<?php else: ?>
  <section class="card">
    <div class="table-scroll">
      <table class="data">
        <thead>
          <tr><th>Order</th><th>Customer</th><th>Outlet</th><th>Status</th><th>Total</th><th>Placed</th><th>Action</th></tr>
        </thead>
        <tbody>
          <?php foreach ($orders as $o): ?>
            <tr>
              <td><strong>#<?= (int) $o['id'] ?></strong></td>
              <td><?= (int) $o['user_id'] ?></td>
              <td><?= (int) $o['outlet_id'] ?></td>
              <td><span class="badge <?= e($statusBadge[$o['status']] ?? 'badge--neutral') ?>"><?= e((string) $o['status']) ?></span></td>
              <td>RM <?= e(number_format((float) $o['total'], 2)) ?></td>
              <td><?= e((string) $o['created_at']) ?></td>
              <td><a class="btn btn--ghost btn--sm" href="orders.php?id=<?= (int) $o['id'] ?>">View</a></td>
            </tr>
          <?php endforeach; ?>
          <?php if ($orders === []): ?>
            <tr><td colspan="7" class="cell-empty">No orders in the queue.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
<?php endif; ?>

<?php require __DIR__ . '/../partials/admin_footer.php'; ?>
