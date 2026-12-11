<?php
/**
 * GET api/members.php?q=&role=&sort=&page=
 * Read actions on registered member accounts (requirement 5.ii).
 *
 * The keyword travels as a bound parameter; ORDER BY comes from a whitelist
 * and LIMIT/OFFSET from integers cast here - never from raw input.
 */
require __DIR__ . '/_boot.php';
require_perm('member.view');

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
    "SELECT u.id, u.full_name, u.email, u.role, u.status, u.last_login_at,
            u.created_at, o.name AS outlet_name
       FROM users u
  LEFT JOIN outlets o ON o.id = u.outlet_id
       $whereSql
   ORDER BY $orderBy
      LIMIT $perPage OFFSET $offset",
    $params
)->fetchAll();

$members = array_map(static fn(array $r): array => [
    'id'        => (int) $r['id'],
    'name'      => $r['full_name'],
    'email'     => $r['email'],
    'initials'  => mb_strtoupper(mb_substr((string) $r['full_name'], 0, 2)),
    'role'      => $r['role'],
    'roleShort' => role_label_short((string) $r['role']),
    'status'    => $r['status'],
    'outlet'    => $r['outlet_name'],
    'lastLogin' => $r['last_login_at'],
    'createdAt' => $r['created_at'],
    'canSuspend'=> $r['role'] !== 'admin' && can('member.suspend'),
], $rows);

json_ok([
    'members' => $members,
    'total'   => $total,
    'page'    => $page,
    'pages'   => max(1, (int) ceil($total / $perPage)),
]);
