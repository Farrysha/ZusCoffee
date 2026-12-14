<?php
declare(strict_types=1);

/**
 * POST api/staff-order-status.php
 * FR-09: Update order status.
 */

require_once __DIR__ . '/_boot.php';

require_perm('order.update_status');
require_post();
api_csrf_guard();

$me = current_user();

if ($me === null) {
    json_fail('Please log in first.', [], 401);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    json_fail('Invalid request.', [], 400);
}

$orderId = filter_var($input['orderId'] ?? null, FILTER_VALIDATE_INT);
$newStatus = $input['status'] ?? '';

$allowedStatuses = ['Pending', 'Preparing', 'Ready', 'Completed'];

if (!$orderId || !in_array($newStatus, $allowedStatuses, true)) {
    json_fail('Invalid order or status.', [], 422);
}

$isAdmin = can('order.view_all');
$outletId = $me['outlet_id'] ?? null;

try {
    $sql = 'SELECT id, status, outlet_id FROM orders WHERE id = :id';
    $params = [':id' => $orderId];

    if (!$isAdmin) {
        if ($outletId === null) {
            json_fail('Your account is not assigned to an outlet.', [], 403);
        }

        $sql .= ' AND outlet_id = :outlet_id';
        $params[':outlet_id'] = $outletId;
    }

    $order = db_run($sql, $params)->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        json_fail('Order not found or access denied.', [], 404);
    }

    $currentStatus = $order['status'];

    $transitions = [
        'Pending' => ['Preparing'],
        'Preparing' => ['Ready'],
        'Ready' => ['Completed'],
        'Completed' => [],
    ];

    if (!in_array($newStatus, $transitions[$currentStatus] ?? [], true)) {
        json_fail('This status transition is not allowed.', [], 422);
    }

    db_run(
        'UPDATE orders SET status = :status WHERE id = :id',
        [
            ':status' => $newStatus,
            ':id' => $orderId,
        ]
    );

    json_ok([
        'message' => 'Order status updated successfully.',
        'orderId' => $orderId,
        'status' => $newStatus,
    ]);

} catch (Throwable $e) {
    error_log('Staff order status API error: ' . $e->getMessage());
    json_fail('Unable to update order status.', [], 500);
}
