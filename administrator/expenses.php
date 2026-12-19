<?php
/** administrator/expenses.php — expenses of every shop for a month (or all time), with per-shop totals. */
require __DIR__ . '/_init.php';
$admin = require_admin();

$month  = (string)($_GET['month'] ?? date('Y-m'));
$shopId = (int)($_GET['shop'] ?? 0);
$q      = trim((string)($_GET['q'] ?? ''));
$page   = page_no();
$per    = ADMIN_PER_PAGE;
if ($month !== 'all' && !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) $month = date('Y-m');

$where  = ['1'];
$params = [];
if ($month !== 'all') { $where[] = 'e.expense_date >= ? AND e.expense_date < ? + INTERVAL 1 MONTH'; array_push($params, "$month-01", "$month-01"); }
if ($shopId > 0) { $where[] = 'e.shop_id = ?'; $params[] = $shopId; }
if ($q !== '') { $where[] = '(e.expense_details LIKE ? OR s.shop_name LIKE ?)'; array_push($params, "%$q%", "%$q%"); }
$whereSql = implode(' AND ', $where);
$fromSql  = 'FROM expenses e JOIN shops s ON s.id = e.shop_id';

$sum = $db->execute_query("SELECT COUNT(*) AS cnt, COALESCE(SUM(e.amount),0) AS total, COUNT(DISTINCT e.shop_id) AS shops $fromSql WHERE $whereSql", $params)->fetch_assoc();
$pages = max(1, (int)ceil($sum['cnt'] / $per));
$offset = ($page - 1) * $per;
$rows = $db->execute_query(
    "SELECT e.*, s.shop_name, s.user_id AS owner_id $fromSql WHERE $whereSql ORDER BY e.expense_date DESC, e.id DESC LIMIT $per OFFSET $offset",
    $params
)->fetch_all(MYSQLI_ASSOC);
$byShop = $db->execute_query(
    "SELECT s.shop_name, s.user_id AS owner_id, COUNT(*) AS cnt, SUM(e.amount) AS total $fromSql WHERE $whereSql
     GROUP BY e.shop_id ORDER BY total DESC LIMIT 8",
    $params
)->fetch_all(MYSQLI_ASSOC);

// month chips: this month and the 5 before, plus "all time"
$months = [];
for ($i = 0; $i < 6; $i++) {
    $m = date('Y-m', strtotime("first day of -$i month"));
    $months[$m] = date('M Y', strtotime("$m-01"));
}
$months['all'] = 'All time';
if (!isset($months[$month])) $months = [$month => date('M Y', strtotime("$month-01"))] + $months;

$link = fn(array $over) => 'expenses.php?' . http_build_query(array_filter(
    array_merge(['month' => $month, 'shop' => $shopId ?: '', 'q' => $q], $over),
    fn($v) => $v !== '' && $v !== null
));

$pageTitle = 'Expenses';
$activeTab = 'expenses';
require '_header.php';
?>
<div class="chips">
    <?php foreach ($months as $k => $label): ?>
        <a class="chip <?= $month === $k ? 'active' : '' ?>" href="<?= e($link(['month' => $k, 'p' => 1])) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<div class="admin-stats">
    <div class="stat"><div class="ic ic-red"><i class="bi bi-wallet2"></i></div><div class="v"><?= money($sum['total']) ?></div><div class="l">Total spent · <?= e($months[$month]) ?></div></div>
    <div class="stat"><div class="ic ic-blue"><i class="bi bi-list-ul"></i></div><div class="v"><?= number_format((int)$sum['cnt']) ?></div><div class="l">Expense entries</div></div>
    <div class="stat"><div class="ic ic-amber"><i class="bi bi-shop"></i></div><div class="v"><?= (int)$sum['shops'] ?></div><div class="l">Shops with expenses</div></div>
    <div class="stat"><div class="ic ic-green"><i class="bi bi-calculator"></i></div><div class="v"><?= money($sum['shops'] ? $sum['total'] / $sum['shops'] : 0) ?></div><div class="l">Average per shop</div></div>
</div>

<form class="filters" method="get">
    <input type="hidden" name="month" value="<?= e($month) ?>">
    <div class="search"><i class="bi bi-search"></i><input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Search details or shop"></div>
    <?= select_filter('shop', shop_options(), $shopId ?: '', 'All shops') ?>
</form>

<div class="detail-layout">
    <div>
        <?php if (!$rows): ?>
            <div class="empty"><i class="bi bi-wallet2"></i><b>No expenses found</b>Nothing recorded for this period.</div>
        <?php else: ?>
            <div class="table-card">
                <div class="table-scroll">
                    <table class="data">
                        <thead><tr><th>Date</th><th>Details</th><th class="desk-only">Shop</th><th class="num">Amount</th></tr></thead>
                        <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td style="white-space:nowrap"><?= e(dt($r['expense_date'], 'd M Y')) ?></td>
                                <td><?= e($r['expense_details']) ?><span class="sub mob-only"><?= e($r['shop_name']) ?></span></td>
                                <td class="desk-only"><a href="user.php?id=<?= (int)$r['owner_id'] ?>"><?= e($r['shop_name']) ?></a></td>
                                <td class="num fw"><?= money($r['amount']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?= pager($page, $pages, $link) ?>
        <?php endif; ?>
    </div>

    <aside>
        <?php if ($byShop): ?>
            <div class="card">
                <div class="card-title">By shop</div>
                <?php foreach ($byShop as $b): $pct = $sum['total'] > 0 ? round($b['total'] / $sum['total'] * 100) : 0; ?>
                    <div style="margin-bottom:12px">
                        <div class="row-between small"><span class="fw"><?= e($b['shop_name']) ?></span><b><?= money($b['total']) ?></b></div>
                        <div class="progress" style="margin:6px 0 2px"><span style="width:<?= $pct ?>%"></span></div>
                        <div class="muted small"><?= (int)$b['cnt'] ?> entr<?= (int)$b['cnt'] === 1 ? 'y' : 'ies' ?> · <?= $pct ?>%</div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </aside>
</div>
<?php require '_footer.php'; ?>
