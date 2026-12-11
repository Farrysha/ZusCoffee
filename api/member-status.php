<?php
/**
 * POST api/member-status.php   body: user_id, action=suspend|activate
 * Suspending revokes that member's live sessions straight away, which is the
 * clearest way to demonstrate NFR-02 during the QA session.
 */
require __DIR__ . '/_boot.php';
require_perm('member.suspend');
require_post();
api_csrf_guard();

$targetId = (int) ($_POST['user_id'] ?? 0);
$action   = (string) ($_POST['action'] ?? '');
$target   = find_user($targetId);

if (!$target) {
    json_fail('That account no longer exists.', [], 404);
}
if ($targetId === current_user_id()) {
    json_fail('You cannot suspend your own account.');
}
if ($target['role'] === 'admin') {
    json_fail('Administrator accounts cannot be suspended from this page.');
}

if ($action === 'suspend') {
    db_run("UPDATE users SET status = 'suspended' WHERE id = :id", [':id' => $targetId]);
    session_revoke_all_for_user($targetId);
    log_auth_event(current_user_id(), 'member_suspended', 'user ' . $targetId);
    json_ok(['status' => 'suspended', 'message' => 'Account suspended and its sessions ended.']);
}

if ($action === 'activate') {
    db_run("UPDATE users SET status = 'active' WHERE id = :id", [':id' => $targetId]);
    log_auth_event(current_user_id(), 'member_activated', 'user ' . $targetId);
    json_ok(['status' => 'active', 'message' => 'Account reactivated.']);
}

json_fail('Unknown action.');
