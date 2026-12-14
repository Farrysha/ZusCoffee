<?php
declare(strict_types=1);

/**
 * GET api/staff-orders.php
 * FR-09: Staff order queue.
 *
 * Staff: sees orders from their assigned outlet.
 * Admin: sees orders from all outlets.
 */

require_once __DIR__ . '/_boot.php';

require_perm('orderqueue.view');

$me = current_user();

if ($me === null) {
    json_fail('Please log in first.', [], 401);
}

$isAdmin = can('order.view_all');
$outletId = $me['outlet_id'] ?? null;

if (!$isAdmin && $outletId === null) {
    json_fail('Your account is not assigned to an outlet.', [], 403);
}

try {
    $sql = '
        SELECT
            o.id,
            o.order_code,
            o.status,
            o.fulfilment_mode,
            o.outlet_name,
            o.created_at,
            o.total,
            u.full_name AS customer_name,
            oi.id AS item_id,
            oi.product_name,
            oi.quantity,
            oi.options_summary,
            oi.barista_note
        FROM orders o
        INNER JOIN users u ON u.id = o.user_id
        LEFT JOIN order_items oi ON oi.order_id = o.id
    ';

    $params = [];

    if (!$isAdmin) {
        $sql .= ' WHERE o.outlet_id = :outlet_id';
        $params[':outlet_id'] = $outletId;
    }

    $sql .= '
        ORDER BY
            FIELD(o.status, "Pending", "Preparing", "Ready", "Completed"),
            o.created_at ASC,
            o.id ASC,
            oi.id ASC
    ';

    $rows = db_run($sql, $params)->fetchAll(PDO::FETCH_ASSOC);

    $orders = [];

    foreach ($rows as $row) {
        $orderId = (int) $row['id'];

        if (!isset($orders[$orderId])) {
            $orders[$orderId] = [
                'id' => $orderId,
                'code' => $row['order_code'],
                'status' => $row['status'],
                'placedAt' => $row['created_at'],
                'mode' => $row['fulfilment_mode'],
                'modeLabel' => $row['fulfilment_mode'] === 'delivery'
                    ? 'Delivery'
                    : 'Pickup',
                'outletName' => $row['outlet_name'],
                'customerName' => $row['customer_name'],
                'total' => number_format((float) $row['total'], 2, '.', ''),
                'items' => [],
            ];
        }

        if ($row['item_id'] !== null) {
            $orders[$orderId]['items'][] = [
                'name' => $row['product_name'],
                'quantity' => (int) $row['quantity'],
                'summary' => $row['options_summary'],
                'note' => $row['barista_note'],
            ];
        }
    }

    json_ok([
        'orders' => array_values($orders),
    ]);

} catch (Throwable $e) {
    error_log('Staff orders API error: ' . $e->getMessage());
    json_fail('Unable to load the order queue.', [], 500);
}
