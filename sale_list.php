<?php
/** sale_list.php — ready-made sales history (table on PC, cards on mobile) */
require 'config.php';
require 'weight_helper.php';
$user = require_login();
$shop = require_shop((int)$user['id']);
$sid  = (int)$shop['id'];

$filter = (string)($_GET['f'] ?? 'all');
$q      = trim((string)($_GET['q'] ?? ''));
$from   = (string)($_GET['from'] ?? '');
$to     = (string)($_GET['to'] ?? '');
$page   = max(1, (int)($_GET['p'] ?? 1));
$per    = 20;

$where  = ['s.shop_id = ?'];
$params = [$sid];
match ($filter) {
    'due'     => $where[] = "s.status <> 'paid'",
    'paid'    => $where[] = "s.status = 'paid'",
    'partial' => $where[] = "s.status = 'partial'",
    'today'   => $where[] = 's.sale_date = CURDATE()',
    default   => null,
};
if ($q !== '') {
    $where[] = '(s.customer_name LIKE ? OR s.phone LIKE ? OR s.id = ?
                 OR EXISTS (SELECT 1 FROM sale_items x WHERE x.sale_id = s.id AND x.ornament_name LIKE ?))';
    array_push($params, "%$q%", "%$q%", (int)ltrim($q, '#'), "%$q%");
}
if (DateTime::createFromFormat('Y-m-d', $from)) { $where[] = 's.sale_date >= ?'; $params[] = $from; } else { $from = ''; }
if (DateTime::createFromFormat('Y-m-d', $to))   { $where[] = 's.sale_date <= ?'; $params[] = $to; }   else { $to = ''; }
$whereSql = implode(' AND ', $where);

$summary = $db->execute_query(
    "SELECT COUNT(*) cnt, COALESCE(SUM(s.total_amount),0) total, COALESCE(SUM(s.paid_amount),0) paid FROM ready_made_sales s WHERE $whereSql",
    $params
)->fetch_assoc();

$offset = ($page - 1) * $per;
$sales = $db->execute_query(
    "SELECT s.*,
            (SELECT COALESCE(SUM(x.quantity),0) FROM sale_items x WHERE x.sale_id = s.id) AS pcs,
            (SELECT COALESCE(SUM(x.weight),0) FROM sale_items x WHERE x.sale_id = s.id) AS total_weight,
            (SELECT GROUP_CONCAT(CONCAT(x.ornament_name, ' ×', x.quantity) ORDER BY x.id SEPARATOR ', ') FROM sale_items x WHERE x.sale_id = s.id) AS item_names
     FROM ready_made_sales s WHERE $whereSql ORDER BY s.sale_date DESC, s.id DESC LIMIT $per OFFSET $offset",
    $params
)->fetch_all(MYSQLI_ASSOC);
$pages = max(1, (int)ceil($summary['cnt'] / $per));

$link = fn(array $over) => 'sale_list.php?' . http_build_query(array_merge(['f' => $filter, 'q' => $q, 'from' => $from, 'to' => $to], $over));

$pageTitle = 'Sales';
$activeTab = 'sales';
$backUrl   = null;
$appbarAction = '<a href="sale_create.php" class="btn btn-sm desk-only"><i class="bi bi-plus-lg"></i> New sale</a>'
              . '<a href="sale_create.php" class="icon-btn primary mob-only" aria-label="New sale"><i class="bi bi-plus-circle"></i></a>';
require 'navbar.php';
?>
<div class="mini-stats">
    <div class="stat"><div class="l">Sales</div><div class="v"><?= (int)$summary['cnt'] ?></div></div>
    <div class="stat"><div class="l">Total</div><div class="v"><?= money($summary['total']) ?></div></div>
    <div class="stat"><div class="l">Due</div><div class="v text-danger"><?= money((float)$summary['total'] - (float)$summary['paid']) ?></div></div>
</div>

<div class="toolbar">
    <form class="search" method="get">
        <input type="hidden" name="f" value="<?= e($filter) ?>">
        <input type="hidden" name="from" value="<?= e($from) ?>">
        <input type="hidden" name="to" value="<?= e($to) ?>">
        <i class="bi bi-search"></i>
        <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Search customer, item or #id">
    </form>
    <div class="chips">
        <?php foreach (['all' => 'All', 'today' => 'Today', 'due' => 'Has due', 'paid' => 'Paid', 'partial' => 'Partial'] as $k => $label): ?>
            <a class="chip <?= $filter === $k ? 'active' : '' ?>" href="<?= e($link(['f' => $k, 'p' => 1])) ?>"><?= $label ?></a>
        <?php endforeach; ?>
    </div>
</div>

<details class="card" style="padding:12px 16px" <?= $from || $to ? 'open' : '' ?>>
    <summary class="small fw" style="cursor:pointer;color:var(--primary)"><i class="bi bi-calendar-range"></i> Date range</summary>
    <form method="get" class="mt">
        <input type="hidden" name="f" value="<?= e($filter) ?>">
        <input type="hidden" name="q" value="<?= e($q) ?>">
        <div class="grid-2">
            <div class="field"><label>From</label><input type="date" name="from" value="<?= e($from) ?>"></div>
            <div class="field"><label>To</label><input type="date" name="to" value="<?= e($to) ?>"></div>
        </div>
        <div class="btn-row">
            <a class="btn btn-sm btn-light" style="width:100%" href="<?= e($link(['from' => '', 'to' => '', 'p' => 1])) ?>">Clear</a>
            <button class="btn btn-sm" style="width:100%" type="submit">Apply</button>
        </div>
    </form>
</details>

<?php if (!$sales): ?>
    <div class="empty"><i class="bi bi-bag"></i><b>No sales found</b>Make a new sale to see it here.</div>
<?php else: ?>
    <div class="table-card desk-only">
        <div class="table-scroll">
            <table class="data">
                <thead><tr><th>#</th><th>Date</th><th>Customer</th><th>Items</th><th>Weight</th><th class="num">Total</th><th class="num">Paid</th><th class="num">Due</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($sales as $s): $due = calc_due($s['total_amount'], $s['paid_amount']); ?>
                    <tr data-href="sale_update.php?id=<?= $s['id'] ?>">
                        <td><a class="fw text-primary" href="sale_update.php?id=<?= $s['id'] ?>">#<?= $s['id'] ?></a></td>
                        <td><?= e(date('d M Y', strtotime($s['sale_date']))) ?></td>
                        <td><?= e($s['customer_name'] ?: 'Walk-in') ?><span class="sub"><?= e($s['phone']) ?></span></td>
                        <td style="max-width:240px"><?= e($s['item_names']) ?><span class="sub"><?= (int)$s['pcs'] ?> pcs</span></td>
                        <td><?= e(format_weight($s['total_weight'], false)) ?><span class="sub"><?= number_format((float)$s['total_weight'], 3) ?> g</span></td>
                        <td class="num fw"><?= money($s['total_amount']) ?></td>
                        <td class="num text-success"><?= money($s['paid_amount']) ?></td>
                        <td class="num <?= $due > 0 ? 'text-danger fw' : '' ?>"><?= money($due) ?></td>
                        <td><span class="badge b-<?= e($s['status']) ?>"><?= e($s['status']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="mob-only">
        <?php foreach ($sales as $s): $due = calc_due($s['total_amount'], $s['paid_amount']); ?>
            <a class="item-card" href="sale_update.php?id=<?= $s['id'] ?>">
                <div class="top">
                    <span class="id">#<?= $s['id'] ?> · <?= e(date('d M Y', strtotime($s['sale_date']))) ?></span>
                    <span class="badge b-<?= e($s['status']) ?>"><?= e($s['status']) ?></span>
                </div>
                <h3><?= e($s['customer_name'] ?: 'Walk-in customer') ?></h3>
                <div class="meta"><i class="bi bi-gem"></i> <?= e($s['item_names']) ?></div>
                <div class="meta"><i class="bi bi-speedometer2"></i> <?= e(format_weight($s['total_weight'])) ?></div>
                <div class="money-row">
                    <div><small>Total</small><b><?= money($s['total_amount']) ?></b></div>
                    <div><small>Paid</small><b class="text-success"><?= money($s['paid_amount']) ?></b></div>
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
<a href="sale_create.php" class="fab" aria-label="New sale"><i class="bi bi-plus-lg"></i></a>
</main></div></div></body></html>
