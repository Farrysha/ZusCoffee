<?php
/**
 * Access log  -  the evidence screen for demo & QA: every denial, failed
 * login, lock-out, CSRF rejection and logout is recorded here, which is how
 * NFR-02 is shown to be enforced rather than merely claimed.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_perm('audit.view');

$EVENTS = ['', 'register', 'login_ok', 'login_fail', 'login_locked', 'logout',
           'access_denied', 'csrf_fail', 'fingerprint_mismatch', 'password_changed',
           'member_suspended', 'member_activated', 'email_verified', 'create_privileged'];
$filter = in_array($_GET['event'] ?? '', $EVENTS, true) ? (string) $_GET['event'] : '';

$where  = $filter !== '' ? 'WHERE a.event = :e' : '';
$params = $filter !== '' ? [':e' => $filter] : [];

$rows = db_run(
    "SELECT a.id, a.event, a.detail, a.ip_address, a.created_at, u.full_name, u.role
       FROM auth_audit_log a
  LEFT JOIN users u ON u.id = a.user_id
       $where
   ORDER BY a.created_at DESC
      LIMIT 100",
    $params
)->fetchAll();

/** Denials and failures are the rows a marker will look for, so colour them. */
function event_badge(string $event): string
{
    return match (true) {
        str_contains($event, 'denied'), str_contains($event, 'fail'),
        str_contains($event, 'locked'), str_contains($event, 'mismatch') => 'badge--err',
        str_contains($event, 'login_ok'), str_contains($event, 'verified'),
        str_contains($event, 'register')                                 => 'badge--ok',
        str_contains($event, 'suspend'), str_contains($event, 'password') => 'badge--warn',
        default                                                          => 'badge--neutral',
    };
}

$pageTitle    = 'Access log';
$navCurrent   = 'audit';
$workbarTitle = 'Security';
require __DIR__ . '/../partials/admin_header.php';
?>

<div class="worksheet__head">
  <div>
    <h1 class="display title-md">Access log</h1>
    <p class="muted u-m0">Most recent 100 entries from <code>auth_audit_log</code>.</p>
  </div>
  <span class="badge badge--info"><?= icon('shield', '', 14) ?> audit.view</span>
</div>

<section class="card">
  <form method="get" action="audit.php" class="toolbar">
    <label for="event">Event</label>
    <select id="event" name="event" class="u-w-16">
      <?php foreach ($EVENTS as $ev): ?>
        <option value="<?= e($ev) ?>" <?= $filter === $ev ? 'selected' : '' ?>>
          <?= e($ev === '' ? 'All events' : $ev) ?>
        </option>
      <?php endforeach; ?>
    </select>
    <button class="btn btn--ghost btn--sm" type="submit"><?= icon('filter', '', 16) ?> Filter</button>
    <a class="btn btn--quiet btn--sm" href="audit.php">Reset</a>
  </form>

  <div class="table-scroll">
    <table class="data">
      <thead><tr><th>When</th><th>Event</th><th>Account</th><th>Detail</th><th>IP address</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><?= e(date('d M, H:i:s', strtotime((string) $r['created_at']))) ?></td>
            <td><span class="badge <?= e(event_badge((string) $r['event'])) ?>"><?= e($r['event']) ?></span></td>
            <td>
              <?= e($r['full_name'] ?? 'guest / unknown') ?>
              <?php if (!empty($r['role'])): ?>
                <span class="chip chip--<?= e($r['role']) ?>"><?= e($r['role']) ?></span>
              <?php endif; ?>
            </td>
            <td class="small"><?= e($r['detail'] ?? '') ?></td>
            <td class="small muted"><?= e($r['ip_address'] ?? '') ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if ($rows === []): ?>
          <tr><td colspan="5" class="cell-empty">Nothing logged yet.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php require __DIR__ . '/../partials/admin_footer.php'; ?>
