<?php
declare(strict_types=1);

/**
 * GET api/customer-orders.php
 *
 * Returns the logged-in customer's order history.
 * FR-07: Customer order history.
 */

require_once __DIR__ . '/_boot.php';

require_perm('order.view_own');

$userId = current_user_id();

if ($userId === null) {
    http_response_code(401);
    echo json_encode([
        'ok' => false,
        'message' => 'Please log in to view your orders.',
    ]);
    exit;
}

try {
    $rows = db_run(
        'SELECT
            o.id,
            o.order_code,
            o.status,
            o.fulfilment_mode,
            o.outlet_name,
            o.created_at,
            o.total,
            oi.id AS item_id,
            oi.product_name,
            oi.quantity,
            oi.unit_price,
            oi.line_total,
            oi.options_summary,
            oi.barista_note,
            oi.image
         FROM orders o
         LEFT JOIN order_items oi ON oi.order_id = o.id
         WHERE o.user_id = :uid
         ORDER BY o.created_at DESC, o.id DESC, oi.id ASC',
        [':uid' => $userId]
    )->fetchAll(PDO::FETCH_ASSOC);

    $orders = [];

    foreach ($rows as $row) {
        $orderId = (int) $row['id'];

        if (!isset($orders[$orderId])) {
            $orders[$orderId] = [
                'code' => $row['order_code'],
                'status' => $row['status'],
                'placedAt' => $row['created_at'],
                'mode' => $row['fulfilment_mode'],
                'modeLabel' => $row['fulfilment_mode'] === 'delivery'
                    ? 'Delivery'
                    : 'Pickup',
                'outletName' => $row['outlet_name'],
                'total' => number_format((float) $row['total'], 2, '.', ''),
                'items' => [],
            ];
        }

        if ($row['item_id'] !== null) {
            $orders[$orderId]['items'][] = [
                'name' => $row['product_name'],
                'quantity' => (int) $row['quantity'],
                'unitPrice' => $row['unit_price'],
                'lineTotal' => $row['line_total'],
                'summary' => $row['options_summary'],
                'note' => $row['barista_note'],
                'image' => $row['image'],
            ];
        }
    }

    echo json_encode([
        'ok' => true,
        'orders' => array_values($orders),
    ], JSON_UNESCAPED_SLASHES);

} catch (Throwable $e) {
    error_log('Customer orders API error: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'ok' => false,
        'message' => 'Unable to load your orders at the moment.',
    ]);
}
