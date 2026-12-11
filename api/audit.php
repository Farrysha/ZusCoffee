<?php
/** GET api/audit.php?event= - the access log (evidence for demo & QA). */
require __DIR__ . '/_boot.php';
require_perm('audit.view');

$EVENTS = ['register', 'login_ok', 'login_fail', 'login_locked', 'logout',
           'access_denied', 'csrf_fail', 'fingerprint_mismatch', 'password_changed',
           'member_suspended', 'member_activated', 'email_verified', 'create_privileged',
           'profile_updated'];
$filter = in_array($_GET['event'] ?? '', $EVENTS, true) ? (string) $_GET['event'] : '';

$where  = $filter !== '' ? 'WHERE a.event = :e' : '';
$params = $filter !== '' ? [':e' => $filter] : [];

$rows = db_run(
    "SELECT a.event, a.detail, a.ip_address, a.created_at, u.full_name, u.role
       FROM auth_audit_log a
  LEFT JOIN users u ON u.id = a.user_id
       $where
   ORDER BY a.created_at DESC
      LIMIT 100",
    $params
)->fetchAll();

json_ok([
    'events'  => $EVENTS,
    'entries' => array_map(static fn(array $r): array => [
        'event'  => $r['event'],
        'detail' => $r['detail'],
        'ip'     => $r['ip_address'],
        'at'     => $r['created_at'],
        'name'   => $r['full_name'],
        'role'   => $r['role'],
    ], $rows),
]);
