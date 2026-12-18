<?php
require 'config.php';
require 'weight_helper.php';
$user = require_login();
$shop = require_shop((int)$user['id']);
$sid  = (int)$shop['id'];

$one = fn(string $sql, ?array $p = null) => (float)$db->execute_query($sql, $p ?? [$sid])->fetch_column();

$todaySales   = $one('SELECT COALESCE(SUM(total_amount),0) FROM ready_made_sales WHERE shop_id = ? AND sale_date = CURDATE()');
$monthSales   = $one("SELECT COALESCE(SUM(total_amount),0) FROM ready_made_sales WHERE shop_id = ? AND sale_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')");
$monthOrders  = $one("SELECT COALESCE(SUM(total_amount),0) FROM orders WHERE shop_id = ? AND status <> 'cancelled' AND created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')");
$monthExpense = $one("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE shop_id = ? AND expense_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')");
$orderDue     = $one("SELECT COALESCE(SUM(total_amount - paid_amount),0) FROM orders WHERE shop_id = ? AND status <> 'cancelled'");
$saleDue      = $one('SELECT COALESCE(SUM(total_amount - paid_amount),0) FROM ready_made_sales WHERE shop_id = ?');
$monthCollect = $one(
    "SELECT (SELECT COALESCE(SUM(p.amount),0) FROM order_payments p JOIN orders o ON o.id = p.order_id
             WHERE o.shop_id = ? AND p.pay_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01'))
          + (SELECT COALESCE(SUM(p.amount),0) FROM sales_payments p JOIN ready_made_sales s ON s.id = p.sales_id
             WHERE s.shop_id = ? AND p.pay_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01'))",
    [$sid, $sid]
);
$activeOrders = (int)$one("SELECT COUNT(*) FROM orders WHERE shop_id = ? AND status IN ('pending','processing','ready')");
$stockPieces  = (int)$one('SELECT COALESCE(SUM(total_quantity - sale_qty),0) FROM sales_items_stock WHERE shop_id = ?');
$totalDue     = $orderDue + $saleDue;

$recentOrders = $db->execute_query(
    "SELECT o.id, o.customer_name, o.total_amount, o.status, o.created_at,
            (SELECT GROUP_CONCAT(x.ornament_name SEPARATOR ', ') FROM order_items x WHERE x.order_id = o.id) AS item_names
     FROM orders o WHERE o.shop_id = ? ORDER BY o.id DESC LIMIT 5",
    [$sid]
)->fetch_all(MYSQLI_ASSOC);
$recentSales = $db->execute_query(
    "SELECT s.id, s.customer_name, s.total_amount, s.status, s.sale_date,
            (SELECT GROUP_CONCAT(x.ornament_name SEPARATOR ', ') FROM sale_items x WHERE x.sale_id = s.id) AS item_names,
            (SELECT COALESCE(SUM(x.quantity),0) FROM sale_items x WHERE x.sale_id = s.id) AS pcs
     FROM ready_made_sales s WHERE s.shop_id = ? ORDER BY s.id DESC LIMIT 5",
    [$sid]
)->fetch_all(MYSQLI_ASSOC);

$hour = (int)date('G');
$greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');

$pageTitle  = 'Home';
$activeTab  = 'home';
$hideAppbar = true;
require 'navbar.php';
?>
</main>
<div class="hero">
    <div class="hero-top">
        <a href="profile.php" class="hello">
            <?= avatar_html($user) ?>
            <div><small><?= $greet ?>,</small><b><?= e($user['name']) ?></b></div>
        </a>
        <a href="shop.php" class="icon-btn" aria-label="Shop"><i class="bi bi-shop"></i></a>
    </div>
    <p style="margin-top:14px;font-size:13px;opacity:.9"><i class="bi bi-geo-alt"></i> <?= e($shop['shop_name']) ?></p>
</div>

<div class="hero-card">
    <div class="row-between" style="margin-top:0">
        <div>
            <div class="label">Total due to collect</div>
            <div class="amount"><?= money($totalDue) ?></div>
        </div>
        <div class="li-icon ic-red"><i class="bi bi-cash-coin"></i></div>
    </div>
    <div class="row-between">
        <a href="order_list.php?f=due" class="due-pill"><small>Order due</small><b><?= money($orderDue) ?></b></a>
        <a href="sale_list.php?f=due" class="due-pill solid"><small>Sale due</small><b><?= money($saleDue) ?></b></a>
    </div>
</div>

<main class="content" style="padding-top:18px">
    <div class="card">
        <div class="quick">
            <a href="order_create.php"><span><i class="bi bi-receipt"></i></span>New Order</a>
            <a href="sale_create.php"><span><i class="bi bi-bag-plus"></i></span>New Sale</a>
            <a href="stock.php?new=1"><span><i class="bi bi-gem"></i></span>Add Stock</a>
            <a href="expense_create.php"><span><i class="bi bi-wallet2"></i></span>Expense</a>
        </div>
    </div>

    <div class="section-title">This month <span class="muted small"><?= date('F Y') ?></span></div>
    <div class="stats" style="margin-top:0">
        <div class="stat"><div class="ic ic-green"><i class="bi bi-graph-up-arrow"></i></div><div class="v"><?= money($monthSales) ?></div><div class="l">Sales · today <?= money($todaySales) ?></div></div>
        <div class="stat"><div class="ic ic-red"><i class="bi bi-receipt"></i></div><div class="v"><?= money($monthOrders) ?></div><div class="l">Orders value</div></div>
        <div class="stat"><div class="ic ic-blue"><i class="bi bi-cash-stack"></i></div><div class="v"><?= money($monthCollect) ?></div><div class="l">Collected</div></div>
        <div class="stat"><div class="ic ic-amber"><i class="bi bi-wallet2"></i></div><div class="v"><?= money($monthExpense) ?></div><div class="l">Expenses</div></div>
        <div class="stat"><div class="ic ic-red"><i class="bi bi-hourglass-split"></i></div><div class="v"><?= $activeOrders ?></div><div class="l">Active orders</div></div>
        <div class="stat"><div class="ic ic-green"><i class="bi bi-gem"></i></div><div class="v"><?= $stockPieces ?></div><div class="l">Pieces in stock</div></div>
    </div>

    <div class="grid-desk-2">
    <div>
    <div class="section-title">Recent orders <a href="order_list.php">View all</a></div>
    <?php if (!$recentOrders): ?>
        <div class="card empty" style="padding:28px"><i class="bi bi-receipt"></i><b>No orders yet</b><a class="text-primary" href="order_create.php">Create your first order</a></div>
    <?php else: ?>
        <div class="list">
            <?php foreach ($recentOrders as $o): ?>
                <a class="list-item" href="order_update.php?id=<?= $o['id'] ?>">
                    <div class="li-icon ic-red"><i class="bi bi-receipt"></i></div>
                    <div class="grow">
                        <div class="title"><?= e($o['customer_name']) ?></div>
                        <div class="sub">#<?= $o['id'] ?> · <?= e($o['item_names']) ?></div>
                    </div>
                    <div class="end"><b><?= money($o['total_amount']) ?></b><span class="badge b-<?= e($o['status']) ?>"><?= e($o['status']) ?></span></div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    </div>
    <div>
    <div class="section-title">Recent sales <a href="sale_list.php">View all</a></div>
    <?php if (!$recentSales): ?>
        <div class="card empty" style="padding:28px"><i class="bi bi-bag"></i><b>No sales yet</b><a class="text-primary" href="sale_create.php">Make a sale</a></div>
    <?php else: ?>
        <div class="list">
            <?php foreach ($recentSales as $s): ?>
                <a class="list-item" href="sale_update.php?id=<?= $s['id'] ?>">
                    <div class="li-icon ic-green"><i class="bi bi-bag-check"></i></div>
                    <div class="grow">
                        <div class="title"><?= e($s['customer_name'] ?: 'Walk-in') ?></div>
                        <div class="sub">#<?= $s['id'] ?> · <?= (int)$s['pcs'] ?> pcs · <?= e($s['item_names']) ?></div>
                    </div>
                    <div class="end"><b><?= money($s['total_amount']) ?></b><span class="badge b-<?= e($s['status']) ?>"><?= e($s['status']) ?></span></div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    </div>
    </div>
</main></div></div></body></html>
