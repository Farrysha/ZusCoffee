<?php
/**
 * GET api/admin-report.php?period=daily|weekly|monthly
 * Requirement 5.iv: transaction summary with daily / weekly / monthly filters.
 * Feeds the chart and the printable report on admin/reports.php (5.v).
 *
 * period   window                  one bar per
 * daily    last 30 days            day
 * weekly   last 12 weeks           week (Monday start)
 * monthly  last 12 months          calendar month
 *
 * Every order in `orders` is a paid dummy transaction, so all of them count.
 * The GROUP BY expression comes from the fixed map below, never from input.
 */
declare(strict_types=1);

require __DIR__ . '/_boot.php';
require_perm('report.view');

$period = (string) ($_GET['period'] ?? 'daily');
if (!in_array($period, ['daily', 'weekly', 'monthly'], true)) {
    $period = 'daily';
}

$today   = new DateTimeImmutable('today');
$buckets = [];   // key => ['label' => ..., 'orders' => 0, 'revenue' => 0.0]

if ($period === 'daily') {
    $groupBy = "DATE_FORMAT(created_at, '%Y-%m-%d')";
    for ($i = 29; $i >= 0; $i--) {
        $d = $today->modify("-$i day");
        $buckets[$d->format('Y-m-d')] = ['label' => $d->format('j M'), 'orders' => 0, 'revenue' => 0.0];
    }
} elseif ($period === 'weekly') {
    $groupBy = "DATE_FORMAT(DATE_SUB(created_at, INTERVAL WEEKDAY(created_at) DAY), '%Y-%m-%d')";
    $monday  = $today->modify('monday this week');
    for ($i = 11; $i >= 0; $i--) {
        $d = $monday->modify("-$i week");
        $buckets[$d->format('Y-m-d')] = ['label' => 'Wk ' . $d->format('j M'), 'orders' => 0, 'revenue' => 0.0];
    }
} else {
    $groupBy = "DATE_FORMAT(created_at, '%Y-%m')";
    $first   = $today->modify('first day of this month');
    for ($i = 11; $i >= 0; $i--) {
        $d = $first->modify("-$i month");
        $buckets[$d->format('Y-m')] = ['label' => $d->format('M Y'), 'orders' => 0, 'revenue' => 0.0];
    }
}

// window starts at the first bucket
$firstKey = array_key_first($buckets);
$start    = (strlen($firstKey) === 7 ? $firstKey . '-01' : $firstKey) . ' 00:00:00';

// ---- bars: orders and revenue per bucket -----------------------------
$rows = db_run(
    "SELECT $groupBy AS bucket, COUNT(*) AS orders, COALESCE(SUM(total), 0) AS revenue
       FROM orders
      WHERE created_at >= :start
   GROUP BY bucket",
    [':start' => $start]
)->fetchAll();

foreach ($rows as $r) {
    if (isset($buckets[$r['bucket']])) {
        $buckets[$r['bucket']]['orders']  = (int) $r['orders'];
        $buckets[$r['bucket']]['revenue'] = round((float) $r['revenue'], 2);
    }
}

$series = array_values($buckets);
$ordersTotal  = array_sum(array_column($series, 'orders'));
$revenueTotal = round(array_sum(array_column($series, 'revenue')), 2);

// ---- items sold and top products -------------------------------------
$itemsSold = (int) db_run(
    'SELECT COALESCE(SUM(oi.quantity), 0)
       FROM order_items oi JOIN orders o ON o.id = oi.order_id
      WHERE o.created_at >= :start',
    [':start' => $start]
)->fetchColumn();

$top = db_run(
    'SELECT oi.product_name AS name, SUM(oi.quantity) AS qty, SUM(oi.line_total) AS revenue
       FROM order_items oi JOIN orders o ON o.id = oi.order_id
      WHERE o.created_at >= :start
   GROUP BY oi.product_name
   ORDER BY qty DESC, revenue DESC
      LIMIT 5',
    [':start' => $start]
)->fetchAll();

// ---- latest transactions (most recent 50 in the window) --------------
$tx = db_run(
    'SELECT o.order_code, u.full_name AS customer, o.outlet_name, o.status, o.total, o.created_at
       FROM orders o JOIN users u ON u.id = o.user_id
      WHERE o.created_at >= :start
   ORDER BY o.created_at DESC
      LIMIT 50',
    [':start' => $start]
)->fetchAll();

json_ok([
    'period'  => $period,
    'from'    => substr($start, 0, 10),
    'summary' => [
        'orders'    => $ordersTotal,
        'revenue'   => number_format($revenueTotal, 2, '.', ''),
        'average'   => $ordersTotal > 0 ? number_format($revenueTotal / $ordersTotal, 2, '.', '') : '0.00',
        'itemsSold' => $itemsSold,
    ],
    'series'  => $series,
    'top'     => array_map(static fn(array $r): array => [
        'name'    => $r['name'],
        'qty'     => (int) $r['qty'],
        'revenue' => number_format((float) $r['revenue'], 2, '.', ''),
    ], $top),
    'transactions' => array_map(static fn(array $r): array => [
        'code'     => $r['order_code'],
        'customer' => $r['customer'],
        'outlet'   => $r['outlet_name'],
        'status'   => $r['status'],
        'total'    => number_format((float) $r['total'], 2, '.', ''),
        'at'       => $r['created_at'],
    ], $tx),
]);
