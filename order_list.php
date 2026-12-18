<?php
/** order_list.php — search & filter orders (table on PC, cards on mobile) */
require 'config.php';
require 'weight_helper.php';
$user = require_login();
$shop = require_shop((int)$user['id']);
$sid  = (int)$shop['id'];

$filter = (string)($_GET['f'] ?? 'all');
$q      = trim((string)($_GET['q'] ?? ''));
$page   = max(1, (int)($_GET['p'] ?? 1));
$per    = 20;

$where  = ['o.shop_id = ?'];
$params = [$sid];
if (in_array($filter, ORDER_STATUSES, true)) {
    $where[] = 'o.status = ?';
    $params[] = $filter;
} elseif ($filter === 'due') {
    $where[] = "o.status <> 'cancelled' AND o.total_amount > o.paid_amount";
}
if ($q !== '') {
    $where[] = '(o.customer_name LIKE ? OR o.phone LIKE ? OR o.id = ?
                 OR EXISTS (SELECT 1 FROM order_items x WHERE x.order_id = o.id AND x.ornament_name LIKE ?))';
    array_push($params, "%$q%", "%$q%", (int)ltrim($q, '#'), "%$q%");
}
$whereSql = implode(' AND ', $where);

$summary = $db->execute_query(
    "SELECT COUNT(*) AS cnt, COALESCE(SUM(o.total_amount),0) AS total, COALESCE(SUM(o.total_amount - o.paid_amount),0) AS due
     FROM orders o WHERE $whereSql",
    $params
)->fetch_assoc();

$offset = ($page - 1) * $per;
$orders = $db->execute_query(
    "SELECT o.*,
            (SELECT COUNT(*) FROM order_items x WHERE x.order_id = o.id) AS item_count,
            (SELECT COALESCE(SUM(x.weight),0) FROM order_items x WHERE x.order_id = o.id) AS total_weight,
            (SELECT GROUP_CONCAT(x.ornament_name ORDER BY x.id SEPARATOR ', ') FROM order_items x WHERE x.order_id = o.id) AS item_names
     FROM orders o WHERE $whereSql ORDER BY o.id DESC LIMIT $per OFFSET $offset",
    $params
)->fetch_all(MYSQLI_ASSOC);
$pages = max(1, (int)ceil($summary['cnt'] / $per));

$link = fn(array $over) => 'order_list.php?' . http_build_query(array_merge(['f' => $filter, 'q' => $q], $over));

$pageTitle = 'Orders';
$activeTab = 'orders';
$appbarAction = '<a href="order_create.php" class="btn btn-sm desk-only"><i class="bi bi-plus-lg"></i> New order</a>'
              . '<a href="order_create.php" class="icon-btn primary mob-only" aria-label="New order"><i class="bi bi-plus-circle"></i></a>';
require 'navbar.php';
?>
<div class="mini-stats">
    <div class="stat"><div class="l">Orders</div><div class="v"><?= (int)$summary['cnt'] ?></div></div>
    <div class="stat"><div class="l">Total value</div><div class="v"><?= money($summary['total']) ?></div></div>
    <div class="stat"><div class="l">Due</div><div class="v text-danger"><?= money($summary['due']) ?></div></div>
</div>

<div class="toolbar">
    <form class="search" method="get">
        <input type="hidden" name="f" value="<?= e($filter) ?>">
        <i class="bi bi-search"></i>
        <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, phone, ornament or #id">
    </form>
    <div class="chips">
        <?php foreach (['all' => 'All', 'due' => 'Due', 'pending' => 'Pending', 'processing' => 'Processing', 'ready' => 'Ready', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled'] as $k => $label): ?>
            <a class="chip <?= $filter === $k ? 'active' : '' ?>" href="<?= e($link(['f' => $k, 'p' => 1])) ?>"><?= $label ?></a>
        <?php endforeach; ?>
    </div>
</div>

<?php if (!$orders): ?>
    <div class="empty"><i class="bi bi-receipt"></i><b>No orders found</b>Create a new order to get started.</div>
<?php else: ?>
    <!-- PC table -->
    <div class="table-card desk-only">
        <div class="table-scroll">
            <table class="data">
                <thead><tr><th>#</th><th>Date</th><th>Customer</th><th>Ornaments</th><th>Weight</th><th class="num">Total</th><th class="num">Paid</th><th class="num">Due</th><th>Delivery</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($orders as $o): $due = calc_due($o['total_amount'], $o['paid_amount']); ?>
                    <tr data-href="order_update.php?id=<?= $o['id'] ?>">
                        <td><a class="fw text-primary" href="order_update.php?id=<?= $o['id'] ?>">#<?= $o['id'] ?></a></td>
                        <td><?= e(date('d M Y', strtotime($o['created_at']))) ?></td>
                        <td><?= e($o['customer_name']) ?><span class="sub"><?= e($o['phone']) ?></span></td>
                        <td style="max-width:220px"><?= e($o['item_names']) ?><span class="sub"><?= (int)$o['item_count'] ?> item(s)</span></td>
                        <td><?= e(format_weight($o['total_weight'], false)) ?><span class="sub"><?= number_format((float)$o['total_weight'], 3) ?> g</span></td>
                        <td class="num fw"><?= money($o['total_amount']) ?></td>
                        <td class="num text-success"><?= money($o['paid_amount']) ?></td>
                        <td class="num <?= $due > 0 ? 'text-danger fw' : '' ?>"><?= money($due) ?></td>
                        <td><?= $o['delivery_date'] ? e(date('d M', strtotime($o['delivery_date']))) : '—' ?></td>
                        <td><span class="badge b-<?= e($o['status']) ?>"><?= e($o['status']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Mobile cards -->
    <div class="mob-only">
        <?php foreach ($orders as $o): $due = calc_due($o['total_amount'], $o['paid_amount']); ?>
            <a class="item-card" href="order_update.php?id=<?= $o['id'] ?>">
                <div class="top">
                    <span class="id">#<?= $o['id'] ?> · <?= e(date('d M Y', strtotime($o['created_at']))) ?></span>
                    <span class="badge b-<?= e($o['status']) ?>"><?= e($o['status']) ?></span>
                </div>
                <h3><?= e($o['customer_name']) ?></h3>
                <div class="meta"><i class="bi bi-gem"></i> <?= e($o['item_names']) ?></div>
                <div class="meta"><i class="bi bi-speedometer2"></i> <?= (int)$o['item_count'] ?> item(s) · <?= e(format_weight($o['total_weight'])) ?></div>
                <div class="money-row">
                    <div><small>Total</small><b><?= money($o['total_amount']) ?></b></div>
                    <div><small>Paid</small><b class="text-success"><?= money($o['paid_amount']) ?></b></div>
                    <div style="text-align:right"><small>Due</small><b class="<?= $due > 0 ? 'text-danger' : '' ?>"><?= money($due) ?></b></div>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($pages > 1): ?>
    <div class="pager">
        <?php if ($page > 1): ?><a class="btn btn-sm btn-light" href="<?= e($link(['p' => $page - 1])) ?>"><i class="bi bi-chevron-left"></i> Prev</a><?php else: ?><span></span><?php endif; ?>
        <span class="muted small">Page <?= $page ?> / <?= $pages ?></span>
        <?php if ($page < $pages): ?><a class="btn btn-sm btn-light" href="<?= e($link(['p' => $page + 1])) ?>">Next <i class="bi bi-chevron-right"></i></a><?php else: ?><span></span><?php endif; ?>
    </div>
<?php endif; ?>

<a href="order_create.php" class="fab" aria-label="New order"><i class="bi bi-plus-lg"></i></a>
</main></div></div></body></html>
