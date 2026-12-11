<?php
/** GET api/stats.php - the figures on the administrator dashboard. */
require __DIR__ . '/_boot.php';
require_perm('member.view');

$totals = ['customer' => 0, 'staff' => 0, 'admin' => 0, 'pending' => 0, 'suspended' => 0];
foreach (db_run('SELECT role, status, COUNT(*) AS total FROM users GROUP BY role, status')->fetchAll() as $row) {
    $totals[$row['role']] = ($totals[$row['role']] ?? 0) + (int) $row['total'];
    if ($row['status'] === 'pending')   { $totals['pending']   += (int) $row['total']; }
    if ($row['status'] === 'suspended') { $totals['suspended'] += (int) $row['total']; }
}

json_ok([
    'totals'         => $totals,
    'newThisWeek'    => (int) db_run("SELECT COUNT(*) FROM users WHERE role = 'customer' AND created_at > " . db_minutes_ago(10080))->fetchColumn(),
    'activeSessions' => (int) db_run('SELECT COUNT(*) FROM user_sessions WHERE revoked_at IS NULL AND last_seen_at > ' . db_minutes_ago(30))->fetchColumn(),
    'failedLogins'   => (int) db_run('SELECT COUNT(*) FROM login_attempts WHERE success = 0 AND attempted_at > ' . db_minutes_ago(1440))->fetchColumn(),
    'recent'         => array_map(static fn(array $r): array => [
        'name'      => $r['full_name'],
        'email'     => $r['email'],
        'role'      => $r['role'],
        'roleShort' => role_label_short((string) $r['role']),
        'status'    => $r['status'],
        'createdAt' => $r['created_at'],
    ], db_run('SELECT full_name, email, role, status, created_at FROM users ORDER BY created_at DESC LIMIT 5')->fetchAll()),
    'activity'       => array_map(static fn(array $r): array => [
        'event' => $r['event'],
        'total' => (int) $r['total'],
    ], db_run('SELECT event, COUNT(*) AS total FROM auth_audit_log WHERE created_at > ' . db_minutes_ago(10080) . ' GROUP BY event ORDER BY total DESC LIMIT 6')->fetchAll()),
]);
