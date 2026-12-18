<?php
/** expense_list.php — monthly list of expenses */
require 'config.php';
$user = require_login();
$shop = require_shop((int)$user['id']);
$sid  = (int)$shop['id'];

$month = (string)($_GET['m'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = date('Y-m');
$start = $month . '-01';
$end   = date('Y-m-t', strtotime($start));
$q     = trim((string)($_GET['q'] ?? ''));

$expenses = $db->execute_query(
    'SELECT * FROM expenses WHERE shop_id = ? AND expense_date BETWEEN ? AND ? AND expense_details LIKE ?
     ORDER BY expense_date DESC, id DESC',
    [$sid, $start, $end, "%$q%"]
)->fetch_all(MYSQLI_ASSOC);

$total = array_sum(array_column($expenses, 'amount'));
$byDay = [];
foreach ($expenses as $x) $byDay[$x['expense_date']][] = $x;

$prev = date('Y-m', strtotime("$start -1 month"));
$next = date('Y-m', strtotime("$start +1 month"));

$pageTitle = 'Expenses';
$activeTab = 'expenses';
$backUrl   = 'more.php';
$appbarAction = '<a href="expense_create.php" class="btn btn-sm desk-only"><i class="bi bi-plus-lg"></i> Add expense</a><a href="expense_create.php" class="icon-btn primary mob-only" aria-label="Add"><i class="bi bi-plus-circle"></i></a>';
require 'navbar.php';
?>
<div class="narrow">
<div class="card" style="background:linear-gradient(145deg,#FF8A7A,#F2675A);color:#fff">
    <div class="row-between">
        <a href="?m=<?= $prev ?>" class="icon-btn" style="color:#fff;background:rgba(255,255,255,.18)"><i class="bi bi-chevron-left"></i></a>
        <div style="text-align:center">
            <div class="small" style="opacity:.9"><?= date('F Y', strtotime($start)) ?></div>
            <div style="font-size:26px;font-weight:700"><?= money($total) ?></div>
            <div class="small" style="opacity:.9"><?= count($expenses) ?> expense(s)</div>
        </div>
        <?php if ($next <= date('Y-m')): ?>
            <a href="?m=<?= $next ?>" class="icon-btn" style="color:#fff;background:rgba(255,255,255,.18)"><i class="bi bi-chevron-right"></i></a>
        <?php else: ?><span class="icon-btn ghost"></span><?php endif; ?>
    </div>
</div>

<form class="search" method="get">
    <input type="hidden" name="m" value="<?= e($month) ?>">
    <i class="bi bi-search"></i>
    <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Search expenses">
</form>

<?php if (!$expenses): ?>
    <div class="empty"><i class="bi bi-wallet2"></i><b>No expenses this month</b>Tap + to add one.</div>
<?php endif; ?>

<?php foreach ($byDay as $day => $items): ?>
    <div class="section-title">
        <?= e(date('D, d M', strtotime($day))) ?>
        <span class="muted small"><?= money(array_sum(array_column($items, 'amount'))) ?></span>
    </div>
    <div class="list">
        <?php foreach ($items as $x): ?>
            <a class="list-item" href="expense_update.php?id=<?= $x['id'] ?>">
                <div class="li-icon ic-blue"><i class="bi bi-wallet2"></i></div>
                <div class="grow"><div class="title"><?= e($x['expense_details']) ?></div></div>
                <div class="end"><b class="text-danger">− <?= money($x['amount']) ?></b></div>
            </a>
        <?php endforeach; ?>
    </div>
<?php endforeach; ?>

</div>
<a href="expense_create.php" class="fab" aria-label="Add expense"><i class="bi bi-plus-lg"></i></a>
</main></div></div></body></html>
