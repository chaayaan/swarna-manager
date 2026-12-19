<?php
/** administrator/sales.php — ready-made sales of every shop: filter by shop, payment status, date; search. */
require __DIR__ . '/_init.php';
$admin = require_admin();

$status = (string)($_GET['status'] ?? '');
$shopId = (int)($_GET['shop'] ?? 0);
$from   = (string)($_GET['from'] ?? '');
$to     = (string)($_GET['to'] ?? '');
$q      = trim((string)($_GET['q'] ?? ''));
$page   = page_no();
$per    = ADMIN_PER_PAGE;

$isDate = fn(string $d) => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
$where  = ['1'];
$params = [];
if (in_array($status, ['due', 'partial', 'paid'], true)) { $where[] = 'o.status = ?'; $params[] = $status; }
elseif ($status === 'unpaid') { $where[] = 'o.total_amount > o.paid_amount'; }
else $status = '';
if ($shopId > 0) { $where[] = 'o.shop_id = ?'; $params[] = $shopId; }
if ($isDate($from)) { $where[] = 'o.sale_date >= ?'; $params[] = $from; } else $from = '';
if ($isDate($to)) { $where[] = 'o.sale_date <= ?'; $params[] = $to; } else $to = '';
if ($q !== '') {
    $where[] = '(o.customer_name LIKE ? OR o.phone LIKE ? OR o.id = ? OR s.shop_name LIKE ?
                 OR EXISTS (SELECT 1 FROM sale_items x WHERE x.sale_id = o.id AND x.ornament_name LIKE ?))';
    array_push($params, "%$q%", "%$q%", (int)ltrim($q, '#'), "%$q%", "%$q%");
}
$whereSql = implode(' AND ', $where);
$from_sql = 'FROM ready_made_sales o JOIN shops s ON s.id = o.shop_id';

$sum = $db->execute_query(
    "SELECT COUNT(*) AS cnt,
            COALESCE(SUM(o.total_amount),0) AS total,
            COALESCE(SUM(o.paid_amount),0) AS paid,
            COALESCE(SUM(o.total_amount - o.paid_amount),0) AS due
     $from_sql WHERE $whereSql",
    $params
)->fetch_assoc();
$pages = max(1, (int)ceil($sum['cnt'] / $per));
$offset = ($page - 1) * $per;
$sales = $db->execute_query(
    "SELECT o.*, s.shop_name,
            (SELECT COALESCE(SUM(x.quantity),0) FROM sale_items x WHERE x.sale_id = o.id) AS item_count,
            (SELECT COALESCE(SUM(x.weight),0) FROM sale_items x WHERE x.sale_id = o.id) AS total_weight,
            (SELECT GROUP_CONCAT(x.ornament_name ORDER BY x.id SEPARATOR ', ') FROM sale_items x WHERE x.sale_id = o.id) AS item_names
     $from_sql WHERE $whereSql ORDER BY o.sale_date DESC, o.id DESC LIMIT $per OFFSET $offset",
    $params
)->fetch_all(MYSQLI_ASSOC);

$link = fn(array $over) => 'sales.php?' . http_build_query(array_filter(
    array_merge(['status' => $status, 'shop' => $shopId ?: '', 'from' => $from, 'to' => $to, 'q' => $q], $over),
    fn($v) => $v !== '' && $v !== null
));

$pageTitle = 'Sales';
$activeTab = 'sales';
require '_header.php';
?>
<div class="admin-stats">
    <div class="stat"><div class="ic ic-blue"><i class="bi bi-bag-check"></i></div><div class="v"><?= number_format((int)$sum['cnt']) ?></div><div class="l">Sales</div></div>
    <div class="stat"><div class="ic ic-red"><i class="bi bi-cash-stack"></i></div><div class="v"><?= money($sum['total']) ?></div><div class="l">Sales value</div></div>
    <div class="stat"><div class="ic ic-green"><i class="bi bi-check2-circle"></i></div><div class="v text-success"><?= money($sum['paid']) ?></div><div class="l">Collected</div></div>
    <a class="stat" href="<?= e($link(['status' => 'unpaid', 'p' => 1])) ?>"><div class="ic ic-amber"><i class="bi bi-hourglass-split"></i></div><div class="v text-danger"><?= money($sum['due']) ?></div><div class="l">Due</div></a>
</div>

<form class="filters" method="get">
    <input type="hidden" name="status" value="<?= e($status) ?>">
    <div class="search"><i class="bi bi-search"></i><input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Search customer, phone, ornament, shop or #id"></div>
    <?= select_filter('shop', shop_options(), $shopId ?: '', 'All shops') ?>
    <div class="grid-2">
        <input class="input" type="date" name="from" value="<?= e($from) ?>" onchange="this.form.submit()" aria-label="From date" style="height:44px;font-size:14px;background:#fff">
        <input class="input" type="date" name="to" value="<?= e($to) ?>" onchange="this.form.submit()" aria-label="To date" style="height:44px;font-size:14px;background:#fff">
    </div>
</form>
<div class="chips">
    <?php foreach (['' => 'All', 'unpaid' => 'Has due', 'paid' => 'Paid', 'partial' => 'Partial', 'due' => 'Not paid'] as $k => $label): ?>
        <a class="chip <?= $status === $k ? 'active' : '' ?>" href="<?= e($link(['status' => $k, 'p' => 1])) ?>"><?= $label ?></a>
    <?php endforeach; ?>
</div>

<?php if (!$sales): ?>
    <div class="empty"><i class="bi bi-bag"></i><b>No sales found</b>Nothing matches these filters.</div>
<?php else: ?>
    <div class="table-card desk-only">
        <div class="table-scroll">
            <table class="data">
                <thead><tr><th>#</th><th>Date</th><th>Shop</th><th>Customer</th><th>Items</th><th>Weight</th><th class="num">Total</th><th class="num">Paid</th><th class="num">Due</th><th>Payment</th></tr></thead>
                <tbody>
                <?php foreach ($sales as $o): $due = calc_due($o['total_amount'], $o['paid_amount']); ?>
                    <tr data-href="sale.php?id=<?= $o['id'] ?>">
                        <td><a class="fw text-primary" href="sale.php?id=<?= $o['id'] ?>">#<?= $o['id'] ?></a></td>
                        <td style="white-space:nowrap"><?= e(dt($o['sale_date'], 'd M Y')) ?></td>
                        <td><?= e($o['shop_name']) ?></td>
                        <td><?= e($o['customer_name'] ?: 'Walk-in customer') ?><span class="sub"><?= e($o['phone']) ?></span></td>
                        <td style="max-width:220px"><?= e($o['item_names']) ?><span class="sub"><?= (int)$o['item_count'] ?> pcs</span></td>
                        <td style="white-space:nowrap"><?= e(format_weight($o['total_weight'], false)) ?><span class="sub"><?= number_format((float)$o['total_weight'], 3) ?> g</span></td>
                        <td class="num fw"><?= money($o['total_amount']) ?></td>
                        <td class="num text-success"><?= money($o['paid_amount']) ?></td>
                        <td class="num <?= $due > 0 ? 'text-danger fw' : '' ?>"><?= money($due) ?></td>
                        <td><span class="badge b-<?= e($o['status']) ?>"><?= e($o['status']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="mob-only">
        <?php foreach ($sales as $o): $due = calc_due($o['total_amount'], $o['paid_amount']); ?>
            <a class="item-card" href="sale.php?id=<?= $o['id'] ?>">
                <div class="top">
                    <span class="id">#<?= $o['id'] ?> · <?= e(dt($o['sale_date'], 'd M Y')) ?> · <?= e($o['shop_name']) ?></span>
                    <span class="badge b-<?= e($o['status']) ?>"><?= e($o['status']) ?></span>
                </div>
                <h3><?= e($o['customer_name'] ?: 'Walk-in customer') ?></h3>
                <div class="meta"><i class="bi bi-gem"></i> <?= e($o['item_names']) ?></div>
                <div class="money-row">
                    <div><small>Total</small><b><?= money($o['total_amount']) ?></b></div>
                    <div><small>Paid</small><b class="text-success"><?= money($o['paid_amount']) ?></b></div>
                    <div style="text-align:right"><small>Due</small><b class="<?= $due > 0 ? 'text-danger' : '' ?>"><?= money($due) ?></b></div>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?= pager($page, $pages, $link) ?>
<?php require '_footer.php'; ?>
