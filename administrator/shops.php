<?php
/** administrator/shops.php — every shop with owner and business totals. Click a shop → the owner's detail page. */
require __DIR__ . '/_init.php';
$admin = require_admin();

$q    = trim((string)($_GET['q'] ?? ''));
$sort = (string)($_GET['sort'] ?? 'new');
$page = page_no();
$per  = ADMIN_PER_PAGE;

$sorts = [
    'new'      => ['Newest', 'id DESC'],
    'sales'    => ['Top sales', 'sales_total DESC'],
    'orders'   => ['Top orders', 'orders_total DESC'],
    'due'      => ['Most due', 'due_total DESC'],
    'active'   => ['Last active', 'last_login IS NULL, last_login DESC'],
];
if (!isset($sorts[$sort])) $sort = 'new';

$where = '1';
$params = [];
if ($q !== '') {
    $where = '(s.shop_name LIKE ? OR s.shop_address LIKE ? OR s.contact_phone LIKE ? OR u.name LIKE ? OR u.email LIKE ?)';
    $params = ["%$q%", "%$q%", "%$q%", "%$q%", "%$q%"];
}

$total = (int)$db->execute_query("SELECT COUNT(*) FROM shops s JOIN users u ON u.id = s.user_id WHERE $where", $params)->fetch_column();
$pages = max(1, (int)ceil($total / $per));
$offset = ($page - 1) * $per;
$shops = $db->execute_query(
    "SELECT * FROM (
        SELECT s.id, s.user_id, s.shop_name, s.shop_logo, s.shop_address, s.contact_phone, s.created_at,
               u.name AS owner, u.email AS owner_email,
               (SELECT COUNT(*) FROM orders o WHERE o.shop_id = s.id) AS orders,
               (SELECT COALESCE(SUM(o.total_amount),0) FROM orders o WHERE o.shop_id = s.id AND o.status <> 'cancelled') AS orders_total,
               (SELECT COUNT(*) FROM ready_made_sales r WHERE r.shop_id = s.id) AS sales,
               (SELECT COALESCE(SUM(r.total_amount),0) FROM ready_made_sales r WHERE r.shop_id = s.id) AS sales_total,
               (SELECT COALESCE(SUM(o.total_amount - o.paid_amount),0) FROM orders o WHERE o.shop_id = s.id AND o.status <> 'cancelled')
             + (SELECT COALESCE(SUM(r.total_amount - r.paid_amount),0) FROM ready_made_sales r WHERE r.shop_id = s.id) AS due_total,
               (SELECT COUNT(*) FROM customers c WHERE c.shop_id = s.id) AS customers,
               (SELECT MAX(l.created_at) FROM login_logs l WHERE l.user_id = s.user_id AND l.status = 'success') AS last_login
        FROM shops s JOIN users u ON u.id = s.user_id WHERE $where
     ) x ORDER BY {$sorts[$sort][1]} LIMIT $per OFFSET $offset",
    $params
)->fetch_all(MYSQLI_ASSOC);

$link = fn(array $over) => 'shops.php?' . http_build_query(array_filter(array_merge(['q' => $q, 'sort' => $sort], $over), fn($v) => $v !== '' && $v !== null));

$pageTitle = 'Shops';
$activeTab = 'shops';
require '_header.php';
?>
<form class="filters two" method="get">
    <input type="hidden" name="sort" value="<?= e($sort) ?>">
    <div class="search"><i class="bi bi-search"></i><input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Search shop, address, phone or owner"></div>
    <div class="chips">
        <?php foreach ($sorts as $k => [$label]): ?>
            <a class="chip <?= $sort === $k ? 'active' : '' ?>" href="<?= e($link(['sort' => $k, 'p' => 1])) ?>"><?= $label ?></a>
        <?php endforeach; ?>
    </div>
</form>

<p class="muted small" style="margin:0 2px 10px"><?= number_format($total) ?> shop(s)</p>

<?php if (!$shops): ?>
    <div class="empty"><i class="bi bi-shop"></i><b>No shops found</b>Users create their shop after registering.</div>
<?php else: ?>
    <div class="table-card desk-only">
        <div class="table-scroll">
            <table class="data">
                <thead><tr><th>Shop</th><th>Owner</th><th class="num">Orders</th><th class="num">Sales</th><th class="num">Due</th><th class="num">Customers</th><th>Last active</th><th>Created</th></tr></thead>
                <tbody>
                <?php foreach ($shops as $s): $logo = shop_logo_url($s); ?>
                    <tr data-href="user.php?id=<?= (int)$s['user_id'] ?>">
                        <td>
                            <div class="cell-flex">
                                <?php if ($logo): ?><img class="mini-logo" src="<?= e(up($logo)) ?>" alt=""><?php else: ?><span class="mini-logo"><i class="bi bi-shop"></i></span><?php endif; ?>
                                <div class="grow"><a class="fw" href="user.php?id=<?= (int)$s['user_id'] ?>"><?= e($s['shop_name']) ?></a><span class="sub"><?= e($s['shop_address'] ?: ($s['contact_phone'] ?: '')) ?></span></div>
                            </div>
                        </td>
                        <td><?= e($s['owner']) ?><span class="sub"><?= e($s['owner_email']) ?></span></td>
                        <td class="num"><?= money($s['orders_total']) ?><span class="sub"><?= (int)$s['orders'] ?> order(s)</span></td>
                        <td class="num"><?= money($s['sales_total']) ?><span class="sub"><?= (int)$s['sales'] ?> sale(s)</span></td>
                        <td class="num <?= $s['due_total'] > 0 ? 'text-danger fw' : '' ?>"><?= money($s['due_total']) ?></td>
                        <td class="num"><?= (int)$s['customers'] ?></td>
                        <td title="<?= e(dt($s['last_login'])) ?>"><?= e(ago($s['last_login'])) ?></td>
                        <td><?= e(dt($s['created_at'], 'd M Y')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="mob-only">
        <?php foreach ($shops as $s): $logo = shop_logo_url($s); ?>
            <a class="item-card" href="user.php?id=<?= (int)$s['user_id'] ?>">
                <div class="cell-flex">
                    <?php if ($logo): ?><img class="mini-logo" src="<?= e(up($logo)) ?>" alt=""><?php else: ?><span class="mini-logo"><i class="bi bi-shop"></i></span><?php endif; ?>
                    <div class="grow"><h3><?= e($s['shop_name']) ?></h3><div class="meta"><?= e($s['owner']) ?> · active <?= e(ago($s['last_login'])) ?></div></div>
                </div>
                <div class="money-row">
                    <div><small>Orders</small><b><?= money($s['orders_total']) ?></b></div>
                    <div><small>Sales</small><b><?= money($s['sales_total']) ?></b></div>
                    <div style="text-align:right"><small>Due</small><b class="<?= $s['due_total'] > 0 ? 'text-danger' : '' ?>"><?= money($s['due_total']) ?></b></div>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?= pager($page, $pages, $link) ?>
<?php require '_footer.php'; ?>
