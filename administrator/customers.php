<?php
/** administrator/customers.php — customers of every shop with their order / sale totals and due. */
require __DIR__ . '/_init.php';
$admin = require_admin();

$shopId = (int)($_GET['shop'] ?? 0);
$due    = !empty($_GET['due']);
$q      = trim((string)($_GET['q'] ?? ''));
$page   = page_no();
$per    = ADMIN_PER_PAGE;

$where  = ['1'];
$params = [];
if ($shopId > 0) { $where[] = 'c.shop_id = ?'; $params[] = $shopId; }
if ($q !== '') {
    $where[] = '(c.customer_name LIKE ? OR c.phone LIKE ? OR c.email LIKE ? OR c.nid LIKE ? OR s.shop_name LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%", "%$q%");
}
$whereSql = implode(' AND ', $where);
$having   = $due ? 'WHERE x.due > 0' : '';

$inner = "SELECT c.id, c.customer_name, c.phone, c.email, c.address, c.created_at, s.shop_name, s.user_id AS owner_id,
                 (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id) AS orders,
                 (SELECT COUNT(*) FROM ready_made_sales r WHERE r.customer_id = c.id) AS sales,
                 (SELECT COALESCE(SUM(o.total_amount),0) FROM orders o WHERE o.customer_id = c.id AND o.status <> 'cancelled')
               + (SELECT COALESCE(SUM(r.total_amount),0) FROM ready_made_sales r WHERE r.customer_id = c.id) AS spent,
                 (SELECT COALESCE(SUM(o.total_amount - o.paid_amount),0) FROM orders o WHERE o.customer_id = c.id AND o.status <> 'cancelled')
               + (SELECT COALESCE(SUM(r.total_amount - r.paid_amount),0) FROM ready_made_sales r WHERE r.customer_id = c.id) AS due
          FROM customers c JOIN shops s ON s.id = c.shop_id WHERE $whereSql";

$sum = $db->execute_query("SELECT COUNT(*) AS cnt, COALESCE(SUM(x.spent),0) AS spent, COALESCE(SUM(x.due),0) AS due,
                                  SUM(x.due > 0) AS with_due FROM ($inner) x $having", $params)->fetch_assoc();
$pages = max(1, (int)ceil($sum['cnt'] / $per));
$offset = ($page - 1) * $per;
$customers = $db->execute_query("SELECT * FROM ($inner) x $having ORDER BY x.id DESC LIMIT $per OFFSET $offset", $params)->fetch_all(MYSQLI_ASSOC);

$link = fn(array $over) => 'customers.php?' . http_build_query(array_filter(
    array_merge(['shop' => $shopId ?: '', 'due' => $due ? 1 : '', 'q' => $q], $over),
    fn($v) => $v !== '' && $v !== null
));

$pageTitle = 'Customers';
$activeTab = 'customers';
require '_header.php';
?>
<div class="admin-stats">
    <div class="stat"><div class="ic ic-blue"><i class="bi bi-person-lines-fill"></i></div><div class="v"><?= number_format((int)$sum['cnt']) ?></div><div class="l">Customers</div></div>
    <div class="stat"><div class="ic ic-green"><i class="bi bi-cash-stack"></i></div><div class="v"><?= money($sum['spent']) ?></div><div class="l">Bought in total</div></div>
    <a class="stat" href="<?= e($link(['due' => 1, 'p' => 1])) ?>"><div class="ic ic-amber"><i class="bi bi-person-exclamation"></i></div><div class="v"><?= (int)$sum['with_due'] ?></div><div class="l">Customers with due</div></a>
    <div class="stat"><div class="ic ic-red"><i class="bi bi-hourglass-split"></i></div><div class="v text-danger"><?= money($sum['due']) ?></div><div class="l">Due from customers</div></div>
</div>

<form class="filters" method="get">
    <?php if ($due): ?><input type="hidden" name="due" value="1"><?php endif; ?>
    <div class="search"><i class="bi bi-search"></i><input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, phone, email, NID or shop"></div>
    <?= select_filter('shop', shop_options(), $shopId ?: '', 'All shops') ?>
    <div class="chips">
        <a class="chip <?= !$due ? 'active' : '' ?>" href="<?= e($link(['due' => '', 'p' => 1])) ?>">All</a>
        <a class="chip <?= $due ? 'active' : '' ?>" href="<?= e($link(['due' => 1, 'p' => 1])) ?>">Has due</a>
    </div>
</form>

<?php if (!$customers): ?>
    <div class="empty"><i class="bi bi-people"></i><b>No customers found</b>Nothing matches these filters.</div>
<?php else: ?>
    <div class="table-card desk-only">
        <div class="table-scroll">
            <table class="data">
                <thead><tr><th>Customer</th><th>Shop</th><th>Address</th><th class="num">Orders</th><th class="num">Sales</th><th class="num">Bought</th><th class="num">Due</th><th>Added</th></tr></thead>
                <tbody>
                <?php foreach ($customers as $c): ?>
                    <tr>
                        <td><span class="fw"><?= e($c['customer_name']) ?></span><span class="sub"><?= e($c['phone'] ?: ($c['email'] ?: '—')) ?></span></td>
                        <td><a href="user.php?id=<?= (int)$c['owner_id'] ?>"><?= e($c['shop_name']) ?></a></td>
                        <td class="small" style="max-width:200px"><?= e($c['address'] ?: '—') ?></td>
                        <td class="num"><?= (int)$c['orders'] ?></td>
                        <td class="num"><?= (int)$c['sales'] ?></td>
                        <td class="num"><?= money($c['spent']) ?></td>
                        <td class="num <?= $c['due'] > 0 ? 'text-danger fw' : '' ?>"><?= money($c['due']) ?></td>
                        <td><?= e(dt($c['created_at'], 'd M Y')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="list mob-only">
        <?php foreach ($customers as $c): ?>
            <div class="list-item">
                <div class="grow">
                    <div class="title"><?= e($c['customer_name']) ?></div>
                    <div class="sub"><?= e($c['phone'] ?: '—') ?> · <?= e($c['shop_name']) ?></div>
                    <div class="sub"><?= (int)$c['orders'] ?> order(s) · <?= (int)$c['sales'] ?> sale(s)</div>
                </div>
                <div class="end"><b><?= money($c['spent']) ?></b><span class="small <?= $c['due'] > 0 ? 'text-danger' : 'muted' ?>">due <?= money($c['due']) ?></span></div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?= pager($page, $pages, $link) ?>
<?php require '_footer.php'; ?>
