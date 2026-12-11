<?php
/**
 * Administrator dashboard - account & access slice of requirement 5,
 * laid out like SRS Figure 4.1.3.2.
 *
 * The figures are live counts from the database. Sales, products and the
 * revenue chart belong to the FR-08 and reporting task owners; their cards
 * drop into the same grid.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('admin');

$counts = db_run('SELECT role, status, COUNT(*) AS total FROM users GROUP BY role, status')->fetchAll();
$totals = ['customer' => 0, 'staff' => 0, 'admin' => 0, 'pending' => 0, 'suspended' => 0];
foreach ($counts as $row) {
    $totals[$row['role']] = ($totals[$row['role']] ?? 0) + (int) $row['total'];
    if ($row['status'] === 'pending')   { $totals['pending']   += (int) $row['total']; }
    if ($row['status'] === 'suspended') { $totals['suspended'] += (int) $row['total']; }
}

$activeSessions = (int) db_run(
    'SELECT COUNT(*) FROM user_sessions WHERE revoked_at IS NULL AND last_seen_at > ' . db_minutes_ago(30)
)->fetchColumn();

$failedLogins = (int) db_run(
    'SELECT COUNT(*) FROM login_attempts WHERE success = 0 AND attempted_at > ' . db_minutes_ago(1440)
)->fetchColumn();

$newThisWeek = (int) db_run(
    "SELECT COUNT(*) FROM users WHERE role = 'customer' AND created_at > " . db_minutes_ago(10080)
)->fetchColumn();

$recent = db_run(
    'SELECT id, full_name, email, role, status, created_at
       FROM users ORDER BY created_at DESC LIMIT 5'
)->fetchAll();

$events = db_run(
    'SELECT event, COUNT(*) AS total FROM auth_audit_log
      WHERE created_at > ' . db_minutes_ago(10080) . '
      GROUP BY event ORDER BY total DESC LIMIT 6'
)->fetchAll();

$pageTitle    = 'Admin dashboard';
$navCurrent   = 'dashboard';
$workbarTitle = 'Admin Product Management System';
require __DIR__ . '/../partials/admin_header.php';
?>

<div class="worksheet__head">
  <div>
    <h1 class="display title-lg">Dashboard</h1>
    <p class="muted u-m0">Welcome back. Here is the account and access picture for your store.</p>
  </div>
  <div class="actions">
    <span class="btn btn--ghost btn--sm"><?= icon('clock', '', 16) ?> Last 30 days</span>
    <a class="btn btn--primary btn--sm" href="<?= e(BASE_URL) ?>/admin/members.php">
      <?= icon('users', '', 16) ?> Manage members
    </a>
  </div>
</div>

<div class="stats">
  <div class="stat">
    <div class="stat__top">
      <span class="stat__label">Registered customers</span>
      <span class="stat__icon"><?= icon('users', '', 20) ?></span>
    </div>
    <p class="stat__value"><?= (int) $totals['customer'] ?></p>
    <p class="stat__foot"><?= $newThisWeek ?> joined in the last 7 days</p>
  </div>

  <div class="stat">
    <div class="stat__top">
      <span class="stat__label">Staff accounts</span>
      <span class="stat__icon stat__icon--ok"><?= icon('shield', '', 20) ?></span>
    </div>
    <p class="stat__value"><?= (int) $totals['staff'] ?></p>
    <p class="stat__foot"><?= (int) $totals['admin'] ?> administrator account(s)</p>
  </div>

  <div class="stat">
    <div class="stat__top">
      <span class="stat__label">Active sessions</span>
      <span class="stat__icon"><?= icon('clock', '', 20) ?></span>
    </div>
    <p class="stat__value"><?= $activeSessions ?></p>
    <p class="stat__foot">Seen in the last 30 minutes</p>
  </div>

  <div class="stat">
    <div class="stat__top">
      <span class="stat__label">Failed logins (24 h)</span>
      <span class="stat__icon <?= $failedLogins > 10 ? 'stat__icon--warn' : '' ?>"><?= icon('alert', '', 20) ?></span>
    </div>
    <p class="stat__value"><?= $failedLogins ?></p>
    <p class="stat__foot">
      <?= $failedLogins > 10 ? 'Worth a look in the access log' : 'Nothing unusual' ?>
    </p>
  </div>
</div>

<div class="cols cols--2-1">
  <section class="card">
    <div class="card__head">
      <div>
        <h2>Recent registrations</h2>
        <p class="muted">Latest accounts created on the prototype.</p>
      </div>
      <a class="btn btn--quiet btn--sm" href="<?= e(BASE_URL) ?>/admin/members.php">
        View all <?= icon('arrow-right', 'btn__arrow', 16) ?>
      </a>
    </div>

    <div class="table-scroll">
      <table class="data">
        <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Joined</th></tr></thead>
        <tbody>
          <?php foreach ($recent as $r): ?>
            <tr>
              <td><strong><?= e($r['full_name']) ?></strong></td>
              <td><?= e($r['email']) ?></td>
              <td><span class="chip chip--<?= e($r['role']) ?>"><?= e(role_label_short($r['role'])) ?></span></td>
              <td>
                <span class="badge badge--<?= $r['status'] === 'active' ? 'ok' : ($r['status'] === 'pending' ? 'warn' : 'err') ?>">
                  <?= e(ucfirst($r['status'])) ?>
                </span>
              </td>
              <td><?= e(date('d M, H:i', strtotime((string) $r['created_at']))) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if ($recent === []): ?>
            <tr><td colspan="5" class="cell-empty">No accounts yet.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="card">
    <div class="card__head">
      <div>
        <h2>Access activity</h2>
        <p class="muted">Last 7 days, from the audit log.</p>
      </div>
    </div>

    <?php
    $max = max(1, (int) ($events[0]['total'] ?? 1));
    foreach ($events as $ev): ?>
      <div class="u-mb-08">
        <div class="field-row u-mb-025">
          <span class="small"><code><?= e($ev['event']) ?></code></span>
          <strong class="small"><?= (int) $ev['total'] ?></strong>
        </div>
        <!-- <progress> instead of a styled div: the value would otherwise
             need an inline style attribute, which our CSP forbids -->
        <progress class="bar<?= str_contains($ev['event'], 'fail') || str_contains($ev['event'], 'denied') ? ' bar--err' : '' ?>"
                  max="<?= $max ?>" value="<?= (int) $ev['total'] ?>">
          <?= (int) round(((int) $ev['total'] / $max) * 100) ?>%
        </progress>
      </div>
    <?php endforeach; ?>
    <?php if ($events === []): ?>
      <p class="muted small">Nothing logged in the last week.</p>
    <?php endif; ?>

    <a class="btn btn--ghost btn--sm btn--block" href="<?= e(BASE_URL) ?>/admin/audit.php" class="u-mt-06">
      Open the access log <?= icon('arrow-right', 'btn__arrow', 16) ?>
    </a>
  </section>
</div>

<section class="card u-mt">
  <div class="card__head">
    <div>
      <h2>Reserved for the other task owners</h2>
      <p class="muted">
        Product CRUD (FR-08), the transaction summary with daily / weekly /
        monthly filters and the chart plus PDF report (requirement 5.iii-5.v)
        drop into this grid. Each page needs one guard line.
      </p>
    </div>
  </div>
  <pre><code>require_perm('product.manage');   // admin/products.php
require_perm('report.view');      // admin/reports.php</code></pre>
</section>

<?php require __DIR__ . '/../partials/admin_footer.php'; ?>
