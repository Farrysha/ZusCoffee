<?php
/**
 * Read actions on registered member accounts (requirement 5.ii), plus the
 * suspend / reactivate control that makes NFR-02 demonstrable.
 *
 * Search and paging are parameterised: the keyword is a bound value, while
 * ORDER BY and LIMIT come from a whitelist and from integers cast in PHP -
 * never from raw input.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_perm('member.view');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_guard();
    require_perm('member.suspend');

    $targetId = (int) ($_POST['user_id'] ?? 0);
    $action   = (string) ($_POST['action'] ?? '');
    $target   = find_user($targetId);

    if (!$target) {
        flash_set('error', 'That account no longer exists.');
    } elseif ($targetId === current_user_id()) {
        flash_set('error', 'You cannot suspend your own account.');
    } elseif ($target['role'] === 'admin') {
        flash_set('error', 'Administrator accounts cannot be suspended from this page.');
    } elseif ($action === 'suspend') {
        db_run("UPDATE users SET status = 'suspended' WHERE id = :id", [':id' => $targetId]);
        session_revoke_all_for_user($targetId);          // signed out immediately
        log_auth_event(current_user_id(), 'member_suspended', 'user ' . $targetId);
        flash_set('success', 'Account suspended and all of its sessions ended.');
    } elseif ($action === 'activate') {
        db_run("UPDATE users SET status = 'active' WHERE id = :id", [':id' => $targetId]);
        log_auth_event(current_user_id(), 'member_activated', 'user ' . $targetId);
        flash_set('success', 'Account reactivated.');
    }
    redirect('admin/members.php');
}

$q        = clean($_GET['q'] ?? '', 80);
$roleFilt = in_array($_GET['role'] ?? '', ['customer', 'staff', 'admin'], true) ? (string) $_GET['role'] : '';
$sortKey  = (string) ($_GET['sort'] ?? 'newest');

$SORTS = [
    'newest' => 'u.created_at DESC',
    'oldest' => 'u.created_at ASC',
    'name'   => 'u.full_name ASC',
    'last'   => 'u.last_login_at DESC',
];
$orderBy = $SORTS[$sortKey] ?? $SORTS['newest'];

$perPage = 15;
$page    = max(1, (int) ($_GET['page'] ?? 1));
$offset  = ($page - 1) * $perPage;

$where  = [];
$params = [];
if ($q !== '') {
    $where[] = '(u.full_name LIKE :kw OR u.email LIKE :kw)';
    $params[':kw'] = '%' . $q . '%';
}
if ($roleFilt !== '') {
    $where[] = 'u.role = :role';
    $params[':role'] = $roleFilt;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$total = (int) db_run("SELECT COUNT(*) FROM users u $whereSql", $params)->fetchColumn();
$rows  = db_run(
    "SELECT u.id, u.full_name, u.email, u.phone, u.role, u.status,
            u.last_login_at, u.created_at, o.name AS outlet_name
       FROM users u
  LEFT JOIN outlets o ON o.id = u.outlet_id
       $whereSql
   ORDER BY $orderBy
      LIMIT $perPage OFFSET $offset",
    $params
)->fetchAll();
$pages = max(1, (int) ceil($total / $perPage));

$qs = fn(array $over = []): string => 'members.php?' . http_build_query(array_merge(
    ['q' => $q, 'role' => $roleFilt, 'sort' => $sortKey, 'page' => $page], $over
));

$pageTitle    = 'Registered members';
$navCurrent   = 'members';
$workbarTitle = 'Customers';
require __DIR__ . '/../partials/admin_header.php';
?>

<div class="worksheet__head">
  <div>
    <h1 class="display title-md">Registered members</h1>
    <p class="muted u-m0"><?= $total ?> account(s) found. Read-only, plus suspend and reactivate.</p>
  </div>
  <span class="badge badge--info"><?= icon('shield', '', 14) ?> member.view</span>
</div>

<ul class="pills">
  <li><a class="pill" href="members.php" <?= $roleFilt === '' ? 'aria-current="true"' : '' ?>>All roles</a></li>
  <?php foreach (['customer', 'staff', 'admin'] as $r): ?>
    <li>
      <a class="pill" href="<?= e($qs(['role' => $r, 'page' => 1])) ?>"
         <?= $roleFilt === $r ? 'aria-current="true"' : '' ?>><?= e(role_label($r)) ?></a>
    </li>
  <?php endforeach; ?>
</ul>

<section class="card">
  <form method="get" action="members.php" class="toolbar">
    <span class="search-pill u-grow-14">
      <?= icon('search', '', 18) ?>
      <label class="skip-link" for="q">Search members</label>
      <input type="search" id="q" name="q" value="<?= e($q) ?>" maxlength="80"
             placeholder="Search name or email" class="u-grow">
    </span>

    <input type="hidden" name="role" value="<?= e($roleFilt) ?>">

    <label for="sort">Sort</label>
    <select id="sort" name="sort" class="u-w-10">
      <?php foreach (['newest' => 'Newest first', 'oldest' => 'Oldest first', 'name' => 'Name A-Z', 'last' => 'Last login'] as $k => $label): ?>
        <option value="<?= e($k) ?>" <?= $sortKey === $k ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>

    <button type="submit" class="btn btn--ghost btn--sm"><?= icon('filter', '', 16) ?> Apply</button>
    <a class="btn btn--quiet btn--sm" href="members.php">Reset</a>
  </form>

  <div class="table-scroll">
    <table class="data">
      <thead>
        <tr>
          <th>#</th><th>Member</th><th>Role</th><th>Status</th>
          <th>Outlet</th><th>Last login</th><th>Joined</th><th>Action</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><?= (int) $r['id'] ?></td>
            <td>
              <div class="inline-ident">
                <span class="avatar" aria-hidden="true"><?= e(strtoupper(mb_substr($r['full_name'], 0, 2))) ?></span>
                <span>
                  <strong><?= e($r['full_name']) ?></strong><br>
                  <span class="small muted"><?= e($r['email']) ?></span>
                </span>
              </div>
            </td>
            <td><span class="chip chip--<?= e($r['role']) ?>"><?= e(role_label_short($r['role'])) ?></span></td>
            <td>
              <span class="badge badge--<?= $r['status'] === 'active' ? 'ok' : ($r['status'] === 'pending' ? 'warn' : 'err') ?>">
                <?= e(ucfirst($r['status'])) ?>
              </span>
            </td>
            <td><?= e($r['outlet_name'] ?? '-') ?></td>
            <td><?= e($r['last_login_at'] ? date('d M Y, H:i', strtotime((string) $r['last_login_at'])) : 'never') ?></td>
            <td><?= e(date('d M Y', strtotime((string) $r['created_at']))) ?></td>
            <td>
              <?php if ($r['role'] !== 'admin' && can('member.suspend')): ?>
                <form method="post" action="members.php" class="u-m0">
                  <?= csrf_field() ?>
                  <input type="hidden" name="user_id" value="<?= (int) $r['id'] ?>">
                  <?php if ($r['status'] === 'suspended'): ?>
                    <input type="hidden" name="action" value="activate">
                    <button class="btn btn--ghost btn--sm" type="submit">Reactivate</button>
                  <?php else: ?>
                    <input type="hidden" name="action" value="suspend">
                    <button class="btn btn--danger-soft btn--sm" type="submit">Suspend</button>
                  <?php endif; ?>
                </form>
              <?php else: ?>
                <span class="muted">&mdash;</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if ($rows === []): ?>
          <tr><td colspan="8" class="cell-empty">No accounts match this filter.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($pages > 1): ?>
    <nav class="pagination" aria-label="Pagination">
      <?php if ($page > 1): ?>
        <a class="btn btn--ghost btn--sm" href="<?= e($qs(['page' => $page - 1])) ?>">
          <?= icon('arrow-left', '', 16) ?> Previous
        </a>
      <?php endif; ?>
      <span class="muted">Page <?= $page ?> of <?= $pages ?></span>
      <?php if ($page < $pages): ?>
        <a class="btn btn--ghost btn--sm" href="<?= e($qs(['page' => $page + 1])) ?>">
          Next <?= icon('arrow-right', '', 16) ?>
        </a>
      <?php endif; ?>
    </nav>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/../partials/admin_footer.php'; ?>
