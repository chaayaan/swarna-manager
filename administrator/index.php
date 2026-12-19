<?php
/** administrator/index.php — admin dashboard: totals across every shop, today's logins, newest users, recent business, system details. */
require __DIR__ . '/_init.php';
$admin = require_admin();

$val = fn(string $sql) => $db->query($sql)->fetch_column();
$row = fn(string $sql) => $db->query($sql)->fetch_assoc();
$all = fn(string $sql) => $db->query($sql)->fetch_all(MYSQLI_ASSOC);
$monthStart = "DATE_FORMAT(CURDATE(), '%Y-%m-01')";

// ---- people ----
$people = $row(
    "SELECT COUNT(*) AS users, SUM(created_at >= $monthStart) AS new_month, SUM(role = 'admin') AS admins,
            (SELECT COUNT(*) FROM shops) AS shops
     FROM users"
);
$activeWeek = (int)$val("SELECT COUNT(DISTINCT user_id) FROM login_logs WHERE status = 'success' AND created_at > NOW() - INTERVAL 7 DAY");
$logins = $row(
    "SELECT SUM(status = 'success') AS ok, SUM(status IN ('failed','blocked')) AS bad
     FROM login_logs WHERE created_at >= CURDATE()"
);

// ---- business (all shops) ----
$orders = $row(
    "SELECT COUNT(*) AS cnt, SUM(status IN ('pending','processing','ready')) AS open,
            COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN total_amount END),0) AS total,
            COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN total_amount - paid_amount END),0) AS due,
            COALESCE(SUM(CASE WHEN status <> 'cancelled' AND created_at >= $monthStart THEN total_amount END),0) AS month
     FROM orders"
);
$sales = $row(
    "SELECT COUNT(*) AS cnt, COALESCE(SUM(total_amount),0) AS total, COALESCE(SUM(total_amount - paid_amount),0) AS due,
            COALESCE(SUM(CASE WHEN sale_date >= $monthStart THEN total_amount END),0) AS month
     FROM ready_made_sales"
);
$collectedMonth = (float)$val(
    "SELECT (SELECT COALESCE(SUM(amount),0) FROM order_payments WHERE pay_date >= $monthStart)
          + (SELECT COALESCE(SUM(amount),0) FROM sales_payments WHERE pay_date >= $monthStart)"
);
$expenseMonth = (float)$val("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date >= $monthStart");
$stock = $row('SELECT COUNT(*) AS items, COALESCE(SUM(GREATEST(total_quantity - sale_qty, 0)),0) AS pcs FROM sales_items_stock');
$customers = (int)$val('SELECT COUNT(*) FROM customers');

// ---- lists ----
$newUsers = $all(
    "SELECT u.id, u.name, u.email, u.profile_image, u.created_at, s.shop_name
     FROM users u LEFT JOIN shops s ON s.user_id = u.id ORDER BY u.id DESC LIMIT 5"
);
$recentLogins = $all(
    "SELECT l.user_id, l.email, l.status, l.channel, l.ip, l.created_at, u.name
     FROM login_logs l LEFT JOIN users u ON u.id = l.user_id ORDER BY l.id DESC LIMIT 8"
);
$topShops = $all(
    "SELECT s.user_id, s.shop_name,
            (SELECT COALESCE(SUM(r.total_amount),0) FROM ready_made_sales r WHERE r.shop_id = s.id AND r.sale_date >= $monthStart)
          + (SELECT COALESCE(SUM(o.total_amount),0) FROM orders o WHERE o.shop_id = s.id AND o.status <> 'cancelled' AND o.created_at >= $monthStart) AS business
     FROM shops s ORDER BY business DESC, s.id LIMIT 5"
);
$recent = $all(
    "(SELECT 'order' AS kind, o.id, o.created_at AS at, o.customer_name AS who, o.total_amount AS amount, o.status, s.shop_name
      FROM orders o JOIN shops s ON s.id = o.shop_id ORDER BY o.id DESC LIMIT 6)
     UNION ALL
     (SELECT 'sale', r.id, r.created_at, COALESCE(r.customer_name, 'Walk-in customer'), r.total_amount, r.status, s.shop_name
      FROM ready_made_sales r JOIN shops s ON s.id = r.shop_id ORDER BY r.id DESC LIMIT 6)
     ORDER BY at DESC LIMIT 8"
);

// ---- system details ----
$dbInfo = $row(
    "SELECT VERSION() AS version, COALESCE(SUM(data_length + index_length),0) AS bytes, COUNT(*) AS tables
     FROM information_schema.tables WHERE table_schema = DATABASE()"
);
$uploads = ['files' => 0, 'bytes' => 0];
$dir = realpath(__DIR__ . '/../uploads');
if ($dir) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
        if ($f->isFile() && !in_array($f->getFilename(), ['.htaccess', 'index.html'], true)) {
            $uploads['files']++;
            $uploads['bytes'] += $f->getSize();
        }
    }
}
$docs = (int)$val('SELECT COUNT(*) FROM user_documents WHERE deleted_at IS NULL');
$tokens = (int)$val('SELECT COUNT(*) FROM api_tokens WHERE expires_at > NOW()');
$firstLog = $val('SELECT MIN(created_at) FROM login_logs');

$totalDue = (float)$orders['due'] + (float)$sales['due'];

$pageTitle = 'Dashboard';
$activeTab = 'home';
require '_header.php';
?>
<p class="muted" style="margin:0 2px 14px">Welcome back, <b style="color:var(--text)"><?= e($admin['name']) ?></b> · <?= e(date('l, d F Y')) ?></p>

<div class="admin-stats">
    <a class="stat" href="users.php"><div class="ic ic-blue"><i class="bi bi-people"></i></div><div class="v"><?= (int)$people['users'] ?></div><div class="l">Users · <?= (int)$people['new_month'] ?> new this month</div></a>
    <a class="stat" href="shops.php"><div class="ic ic-amber"><i class="bi bi-shop"></i></div><div class="v"><?= (int)$people['shops'] ?></div><div class="l">Shops · <?= $activeWeek ?> users active in 7 days</div></a>
    <a class="stat" href="login_logs.php"><div class="ic ic-green"><i class="bi bi-box-arrow-in-right"></i></div><div class="v"><?= (int)$logins['ok'] ?></div><div class="l">Logins today</div></a>
    <a class="stat" href="login_logs.php?status=failed"><div class="ic ic-red"><i class="bi bi-shield-exclamation"></i></div><div class="v <?= $logins['bad'] ? 'text-danger' : '' ?>"><?= (int)$logins['bad'] ?></div><div class="l">Failed / blocked logins today</div></a>
</div>

<div class="section-title">This month · all shops</div>
<div class="admin-stats">
    <a class="stat" href="sales.php?from=<?= date('Y-m-01') ?>"><div class="ic ic-green"><i class="bi bi-bag-check"></i></div><div class="v"><?= money($sales['month']) ?></div><div class="l">Sales</div></a>
    <a class="stat" href="orders.php?from=<?= date('Y-m-01') ?>"><div class="ic ic-red"><i class="bi bi-receipt"></i></div><div class="v"><?= money($orders['month']) ?></div><div class="l">New orders</div></a>
    <div class="stat"><div class="ic ic-blue"><i class="bi bi-cash-coin"></i></div><div class="v text-success"><?= money($collectedMonth) ?></div><div class="l">Payments collected</div></div>
    <a class="stat" href="expenses.php"><div class="ic ic-amber"><i class="bi bi-wallet2"></i></div><div class="v"><?= money($expenseMonth) ?></div><div class="l">Expenses</div></a>
</div>

<div class="section-title">All time</div>
<div class="admin-stats">
    <a class="stat" href="orders.php"><div class="ic ic-red"><i class="bi bi-receipt"></i></div><div class="v"><?= money($orders['total']) ?></div><div class="l"><?= (int)$orders['cnt'] ?> orders · <?= (int)$orders['open'] ?> open</div></a>
    <a class="stat" href="sales.php"><div class="ic ic-green"><i class="bi bi-bag-check"></i></div><div class="v"><?= money($sales['total']) ?></div><div class="l"><?= (int)$sales['cnt'] ?> sales</div></a>
    <a class="stat" href="customers.php?due=1"><div class="ic ic-amber"><i class="bi bi-hourglass-split"></i></div><div class="v text-danger"><?= money($totalDue) ?></div><div class="l">Due to collect · <?= $customers ?> customers</div></a>
    <a class="stat" href="stock.php?avail=in"><div class="ic ic-blue"><i class="bi bi-gem"></i></div><div class="v"><?= number_format((int)$stock['pcs']) ?> pcs</div><div class="l">In stock · <?= (int)$stock['items'] ?> items</div></a>
</div>

<div class="grid-desk-2">
    <div>
        <div class="card">
            <div class="card-title">Recent orders &amp; sales <a href="orders.php">All orders</a></div>
            <?php if (!$recent): ?>
                <p class="muted small">Nothing yet.</p>
            <?php else: ?>
                <div class="line-items">
                    <?php foreach ($recent as $r): $isOrder = $r['kind'] === 'order'; ?>
                        <a class="li-row" style="align-items:center" href="<?= $isOrder ? 'order' : 'sale' ?>.php?id=<?= (int)$r['id'] ?>">
                            <div class="li-icon <?= $isOrder ? 'ic-red' : 'ic-green' ?>" style="width:36px;height:36px;font-size:16px"><i class="bi <?= $isOrder ? 'bi-receipt' : 'bi-bag-check' ?>"></i></div>
                            <div class="grow"><b><?= $isOrder ? 'Order' : 'Sale' ?> #<?= (int)$r['id'] ?> · <?= e($r['who']) ?></b><span class="muted small"><?= e($r['shop_name']) ?> · <?= e(ago($r['at'])) ?></span></div>
                            <div style="text-align:right;flex-shrink:0"><b class="small"><?= money($r['amount']) ?></b><br><span class="badge b-<?= e($r['status']) ?>"><?= e($r['status']) ?></span></div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="card">
            <div class="card-title">Top shops this month <a href="shops.php?sort=sales">All shops</a></div>
            <?php $max = max(1, ...array_map(fn($s) => (float)$s['business'], $topShops ?: [['business' => 1]])); ?>
            <?php foreach ($topShops as $s): ?>
                <a href="user.php?id=<?= (int)$s['user_id'] ?>" style="display:block;margin-bottom:12px">
                    <div class="row-between small"><span class="fw"><?= e($s['shop_name']) ?></span><b><?= money($s['business']) ?></b></div>
                    <div class="progress" style="margin:6px 0 0"><span style="width:<?= round((float)$s['business'] / $max * 100) ?>%"></span></div>
                </a>
            <?php endforeach; ?>
            <?php if (!$topShops): ?><p class="muted small">No shops yet.</p><?php endif; ?>
        </div>
    </div>

    <div>
        <div class="card">
            <div class="card-title">Latest logins <a href="login_logs.php">Login log</a></div>
            <?php if (!$recentLogins): ?>
                <p class="muted small">No logins recorded yet.</p>
            <?php else: ?>
                <div class="line-items">
                    <?php foreach ($recentLogins as $l): ?>
                        <div class="li-row" style="align-items:center">
                            <div class="grow">
                                <b><?= $l['user_id'] ? '<a href="user.php?id=' . (int)$l['user_id'] . '">' . e($l['name']) . '</a>' : e($l['email']) ?></b>
                                <span class="muted small"><?= e($l['ip']) ?> · <?= e(ago($l['created_at'])) ?></span>
                            </div>
                            <span class="badge b-ch"><?= e($l['channel']) ?></span>
                            <span class="badge b-<?= e($l['status']) ?>"><?= e($l['status']) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="card">
            <div class="card-title">Newest users <a href="users.php">All users</a></div>
            <div class="line-items">
                <?php foreach ($newUsers as $u): ?>
                    <a class="li-row" style="align-items:center" href="user.php?id=<?= (int)$u['id'] ?>">
                        <?= admin_avatar($u, 'avatar', 'background:var(--primary-soft)') ?>
                        <div class="grow"><b><?= e($u['name']) ?></b><span class="muted small"><?= e($u['shop_name'] ?: 'No shop yet') ?> · <?= e($u['email']) ?></span></div>
                        <span class="muted small" style="flex-shrink:0"><?= e(ago($u['created_at'])) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-title">System</div>
            <div class="kv"><span>Application</span><b><?= e(APP_NAME) ?></b></div>
            <div class="kv"><span>PHP</span><b><?= e(PHP_VERSION) ?></b></div>
            <div class="kv"><span>Database</span><b><?= e($dbInfo['version']) ?> · <?= e(DB_NAME) ?></b></div>
            <div class="kv"><span>Database size</span><b><?= e(human_size((int)$dbInfo['bytes'])) ?> · <?= (int)$dbInfo['tables'] ?> tables</b></div>
            <div class="kv"><span>Uploaded files</span><b><?= number_format($uploads['files']) ?> files · <?= e(human_size($uploads['bytes'])) ?></b></div>
            <div class="kv"><span>Documents stored</span><b><?= number_format($docs) ?></b></div>
            <div class="kv"><span>Mobile app sessions</span><b><?= number_format($tokens) ?> active</b></div>
            <div class="kv"><span>Admins</span><b><?= (int)$people['admins'] ?></b></div>
            <div class="kv"><span>Login log since</span><b><?= e($firstLog ? dt($firstLog, 'd M Y') : '—') ?></b></div>
            <div class="kv"><span>Server time</span><b><?= e(date('d M Y, h:i A')) ?> (<?= e(date_default_timezone_get()) ?>)</b></div>
        </div>
    </div>
</div>
<?php require '_footer.php'; ?>
