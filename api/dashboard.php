<?php
/** GET api/dashboard.php — home summary (same numbers as dashboard.php). */
require __DIR__ . '/core/bootstrap.php';
allow('GET');
$user = require_user();
$shop = require_shop((int)$user['id']);
$sid  = (int)$shop['id'];

$one = fn(string $sql, ?array $p = null) => (float)$db->execute_query($sql, $p ?? [$sid])->fetch_column();

$orderDue = $one("SELECT COALESCE(SUM(total_amount - paid_amount),0) FROM orders WHERE shop_id = ? AND status <> 'cancelled'");
$saleDue  = $one('SELECT COALESCE(SUM(total_amount - paid_amount),0) FROM ready_made_sales WHERE shop_id = ?');

$stats = [
    'today_sales'      => $one('SELECT COALESCE(SUM(total_amount),0) FROM ready_made_sales WHERE shop_id = ? AND sale_date = CURDATE()'),
    'month_sales'      => $one("SELECT COALESCE(SUM(total_amount),0) FROM ready_made_sales WHERE shop_id = ? AND sale_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"),
    'month_orders'     => $one("SELECT COALESCE(SUM(total_amount),0) FROM orders WHERE shop_id = ? AND status <> 'cancelled' AND created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"),
    'month_expense'    => $one("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE shop_id = ? AND expense_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"),
    'month_collection' => $one(
        "SELECT (SELECT COALESCE(SUM(p.amount),0) FROM order_payments p JOIN orders o ON o.id = p.order_id
                 WHERE o.shop_id = ? AND p.pay_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01'))
              + (SELECT COALESCE(SUM(p.amount),0) FROM sales_payments p JOIN ready_made_sales s ON s.id = p.sales_id
                 WHERE s.shop_id = ? AND p.pay_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01'))",
        [$sid, $sid]
    ),
    'order_due'        => round($orderDue, 2),
    'sale_due'         => round($saleDue, 2),
    'total_due'        => round($orderDue + $saleDue, 2),
    'active_orders'    => (int)$one("SELECT COUNT(*) FROM orders WHERE shop_id = ? AND status IN ('pending','processing','ready')"),
    'stock_pieces'     => (int)$one('SELECT COALESCE(SUM(total_quantity - sale_qty),0) FROM sales_items_stock WHERE shop_id = ?'),
];

$recentOrders = $db->execute_query(
    "SELECT o.id, o.customer_name, o.total_amount, o.paid_amount, o.status, o.created_at,
            (SELECT GROUP_CONCAT(x.ornament_name SEPARATOR ', ') FROM order_items x WHERE x.order_id = o.id) AS item_names
     FROM orders o WHERE o.shop_id = ? ORDER BY o.id DESC LIMIT 5",
    [$sid]
)->fetch_all(MYSQLI_ASSOC);
$recentSales = $db->execute_query(
    "SELECT s.id, s.customer_name, s.total_amount, s.paid_amount, s.status, s.sale_date,
            (SELECT GROUP_CONCAT(x.ornament_name SEPARATOR ', ') FROM sale_items x WHERE x.sale_id = s.id) AS item_names,
            (SELECT COALESCE(SUM(x.quantity),0) FROM sale_items x WHERE x.sale_id = s.id) AS pcs
     FROM ready_made_sales s WHERE s.shop_id = ? ORDER BY s.id DESC LIMIT 5",
    [$sid]
)->fetch_all(MYSQLI_ASSOC);

$fix = fn(array $r): array => array_merge($r, [
    'id'           => (int)$r['id'],
    'total_amount' => money_val($r['total_amount']),
    'paid_amount'  => money_val($r['paid_amount']),
    'due'          => calc_due($r['total_amount'], $r['paid_amount']),
] + (isset($r['pcs']) ? ['pcs' => (int)$r['pcs']] : []));

$hour = (int)date('G');
respond([
    'greeting'      => $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening'),
    'user'          => user_out($user),
    'shop'          => shop_out($shop),
    'stats'         => array_map(fn($v) => is_float($v) ? round($v, 2) : $v, $stats),
    'recent_orders' => array_map($fix, $recentOrders),
    'recent_sales'  => array_map($fix, $recentSales),
]);
