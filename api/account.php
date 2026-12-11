<?php
/**
 * GET  api/account.php           the signed-in user's own details
 * POST api/account.php           update own profile (name, phone)
 * Requirement 4.i "edit profile detail".
 */
require __DIR__ . '/_boot.php';
require_perm('profile.edit');

$userId = (int) current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    api_csrf_guard();

    $name   = clean($_POST['full_name'] ?? '', 100);
    $phone  = clean($_POST['phone'] ?? '', 20);
    $fields = [];

    if ($msg = validate_full_name($name)) { $fields['full_name'] = $msg; }
    if ($msg = validate_phone($phone))    { $fields['phone']     = $msg; }
    if ($fields !== []) {
        json_fail('Please correct the highlighted fields.', $fields, 422);
    }

    db_run('UPDATE users SET full_name = :n, phone = :p WHERE id = :id', [
        ':n' => $name, ':p' => $phone !== '' ? $phone : null, ':id' => $userId,
    ]);
    $_SESSION['full_name'] = $name;
    log_auth_event($userId, 'profile_updated');

    json_ok(['message' => 'Your profile has been updated.', 'account' => account_payload($userId)]);
}

json_ok(['account' => account_payload($userId)]);

function account_payload(int $id): array
{
    $u = find_user($id);
    return [
        'id'        => (int) $u['id'],
        'fullName'  => $u['full_name'],
        'email'     => $u['email'],
        'phone'     => $u['phone'],
        'role'      => $u['role'],
        'roleLabel' => role_label((string) $u['role']),
        'status'    => $u['status'],
        'outlet'    => $u['outlet_name'],
        'createdAt' => $u['created_at'],
        'lastLogin' => $u['last_login_at'],
    ];
}
