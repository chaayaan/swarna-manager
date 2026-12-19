<?php
/** administrator/stock.php — ready-made stock of every shop: filter by shop, karat, availability; search. */
require __DIR__ . '/_init.php';
$admin = require_admin();

$avail  = (string)($_GET['avail'] ?? '');
$karat  = (string)($_GET['karat'] ?? '');
$shopId = (int)($_GET['shop'] ?? 0);
$q      = trim((string)($_GET['q'] ?? ''));
$page   = page_no();
$per    = ADMIN_PER_PAGE;

$where  = ['1'];
$params = [];
if ($avail === 'in') $where[] = 't.total_quantity > t.sale_qty';
elseif ($avail === 'out') $where[] = 't.total_quantity <= t.sale_qty';
else $avail = '';
if (in_array($karat, KARATS, true)) { $where[] = 't.karat = ?'; $params[] = $karat; } else $karat = '';
if ($shopId > 0) { $where[] = 't.shop_id = ?'; $params[] = $shopId; }
if ($q !== '') { $where[] = '(t.ornament_name LIKE ? OR s.shop_name LIKE ?)'; array_push($params, "%$q%", "%$q%"); }
$whereSql = implode(' AND ', $where);
$fromSql  = 'FROM sales_items_stock t JOIN shops s ON s.id = t.shop_id';

$sum = $db->execute_query(
    "SELECT COUNT(*) AS cnt,
            COALESCE(SUM(GREATEST(t.total_quantity - t.sale_qty, 0)),0) AS pcs,
            COALESCE(SUM(GREATEST(t.total_quantity - t.sale_qty, 0) * t.weight),0) AS grams,
            COALESCE(SUM(t.sale_qty),0) AS sold
     $fromSql WHERE $whereSql",
    $params
)->fetch_assoc();
$pages = max(1, (int)ceil($sum['cnt'] / $per));
$offset = ($page - 1) * $per;
$items = $db->execute_query(
    "SELECT t.*, s.shop_name, s.user_id AS owner_id $fromSql WHERE $whereSql ORDER BY t.id DESC LIMIT $per OFFSET $offset",
    $params
)->fetch_all(MYSQLI_ASSOC);

$link = fn(array $over) => 'stock.php?' . http_build_query(array_filter(
    array_merge(['avail' => $avail, 'karat' => $karat, 'shop' => $shopId ?: '', 'q' => $q], $over),
    fn($v) => $v !== '' && $v !== null
));
$img = fn(array $t) => ($t['img_path'] && str_starts_with($t['img_path'], 'uploads/') && is_file(__DIR__ . '/../' . $t['img_path'])) ? up($t['img_path']) : null;

$pageTitle = 'Stock';
$activeTab = 'stock';
require '_header.php';
?>
<div class="admin-stats">
    <div class="stat"><div class="ic ic-blue"><i class="bi bi-gem"></i></div><div class="v"><?= number_format((int)$sum['cnt']) ?></div><div class="l">Stock items</div></div>
    <div class="stat"><div class="ic ic-green"><i class="bi bi-box-seam"></i></div><div class="v"><?= number_format((int)$sum['pcs']) ?> pcs</div><div class="l">Pieces in stock</div></div>
    <div class="stat"><div class="ic ic-amber"><i class="bi bi-speedometer2"></i></div><div class="v"><?= e(format_weight($sum['grams'], false)) ?></div><div class="l"><?= number_format((float)$sum['grams'], 3) ?> g in stock</div></div>
    <div class="stat"><div class="ic ic-red"><i class="bi bi-bag-check"></i></div><div class="v"><?= number_format((int)$sum['sold']) ?> pcs</div><div class="l">Sold so far</div></div>
</div>

<form class="filters" method="get">
    <input type="hidden" name="avail" value="<?= e($avail) ?>">
    <div class="search"><i class="bi bi-search"></i><input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Search ornament or shop"></div>
    <?= select_filter('shop', shop_options(), $shopId ?: '', 'All shops') ?>
    <?= select_filter('karat', array_combine(KARATS, KARATS), $karat, 'All karats') ?>
</form>
<div class="chips">
    <?php foreach (['' => 'All', 'in' => 'In stock', 'out' => 'Sold out'] as $k => $label): ?>
        <a class="chip <?= $avail === $k ? 'active' : '' ?>" href="<?= e($link(['avail' => $k, 'p' => 1])) ?>"><?= $label ?></a>
    <?php endforeach; ?>
</div>

<?php if (!$items): ?>
    <div class="empty"><i class="bi bi-gem"></i><b>No stock found</b>Nothing matches these filters.</div>
<?php else: ?>
    <div class="table-card desk-only">
        <div class="table-scroll">
            <table class="data">
                <thead><tr><th>Ornament</th><th>Shop</th><th>Weight / pc</th><th class="num">Total</th><th class="num">Sold</th><th class="num">Left</th><th>Added</th></tr></thead>
                <tbody>
                <?php foreach ($items as $t): $left = max(0, (int)$t['total_quantity'] - (int)$t['sale_qty']); $src = $img($t); ?>
                    <tr>
                        <td>
                            <div class="cell-flex">
                                <?php if ($src): ?><img class="mini-logo" src="<?= e($src) ?>" alt=""><?php else: ?><span class="mini-logo"><i class="bi bi-gem"></i></span><?php endif; ?>
                                <div class="grow"><span class="fw"><?= e($t['ornament_name']) ?></span> <span class="karat"><?= e($t['karat']) ?></span></div>
                            </div>
                        </td>
                        <td><a href="user.php?id=<?= (int)$t['owner_id'] ?>"><?= e($t['shop_name']) ?></a></td>
                        <td style="white-space:nowrap"><?= e(format_weight($t['weight'], false)) ?><span class="sub"><?= number_format((float)$t['weight'], 3) ?> g</span></td>
                        <td class="num"><?= (int)$t['total_quantity'] ?></td>
                        <td class="num"><?= (int)$t['sale_qty'] ?></td>
                        <td class="num fw <?= $left === 0 ? 'text-danger' : 'text-success' ?>"><?= $left ?></td>
                        <td><?= e(dt($t['created_at'], 'd M Y')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="list mob-only">
        <?php foreach ($items as $t): $left = max(0, (int)$t['total_quantity'] - (int)$t['sale_qty']); $src = $img($t); ?>
            <div class="list-item">
                <?php if ($src): ?><img class="thumb" src="<?= e($src) ?>" alt=""><?php else: ?><span class="thumb"><i class="bi bi-gem"></i></span><?php endif; ?>
                <div class="grow">
                    <div class="title"><?= e($t['ornament_name']) ?> <span class="karat"><?= e($t['karat']) ?></span></div>
                    <div class="sub"><?= e($t['shop_name']) ?></div>
                    <div class="sub"><?= e(format_weight($t['weight'])) ?> / pc</div>
                </div>
                <div class="end"><b class="<?= $left === 0 ? 'text-danger' : 'text-success' ?>"><?= $left ?> left</b><span class="small muted"><?= (int)$t['sale_qty'] ?> sold</span></div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?= pager($page, $pages, $link) ?>
<?php require '_footer.php'; ?>
