<?php
/** administrator/user.php?id= — one user: profile, shop, business totals, activity timeline, login history, role change. */
require __DIR__ . '/_init.php';
$admin = require_admin();

$id = (int)($_GET['id'] ?? 0);
$u = $db->execute_query('SELECT id, name, email, phone, address, profile_image, role, created_at, updated_at FROM users WHERE id = ?', [$id])->fetch_assoc();
if (!$u) {
    flash('User not found.', 'error');
    redirect('users.php');
}

// ---- change role (never your own, so the panel always keeps at least one admin) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post_str('action') === 'role') {
    $newRole = post_str('role') === 'admin' ? 'admin' : 'user';
    if ($id === (int)$admin['id']) {
        flash('You cannot change your own role.', 'error');
    } else {
        $db->execute_query('UPDATE users SET role = ? WHERE id = ?', [$newRole, $id]);
        flash($u['name'] . ' is now ' . ($newRole === 'admin' ? 'an admin.' : 'a normal user.'));
    }
    redirect('user.php?id=' . $id);
}

$shop = get_shop($id);
$one = fn(string $sql) => $db->execute_query($sql, [$id])->fetch_assoc();

$ord = $one("SELECT COUNT(*) AS cnt, COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN total_amount END),0) AS total,
                    COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN total_amount - paid_amount END),0) AS due
             FROM orders WHERE user_id = ?");
$sal = $one('SELECT COUNT(*) AS cnt, COALESCE(SUM(total_amount),0) AS total, COALESCE(SUM(total_amount - paid_amount),0) AS due
             FROM ready_made_sales WHERE user_id = ?');
$misc = $db->execute_query(
    'SELECT (SELECT COUNT(*) FROM customers WHERE user_id = ?) AS customers,
            (SELECT COALESCE(SUM(total_quantity - sale_qty),0) FROM sales_items_stock WHERE user_id = ?) AS pieces,
            (SELECT COALESCE(SUM(amount),0) FROM expenses WHERE user_id = ?) AS expenses,
            (SELECT COUNT(*) FROM user_documents WHERE user_id = ? AND deleted_at IS NULL) AS docs',
    [$id, $id, $id, $id]
)->fetch_assoc();
$logins = $db->execute_query(
    "SELECT SUM(status = 'success') AS ok, SUM(status IN ('failed','blocked')) AS bad,
            MAX(CASE WHEN status = 'success' THEN created_at END) AS last_ok
     FROM login_logs WHERE user_id = ?",
    [$id]
)->fetch_assoc();

// ---- activity timeline: what this user created, newest first ----
$activity = $db->execute_query(
    "(SELECT 'order' AS kind, id AS ref, created_at, customer_name AS label, total_amount AS amount, status AS extra FROM orders WHERE user_id = ?)
     UNION ALL
     (SELECT 'sale', id, created_at, COALESCE(customer_name, 'Walk-in customer'), total_amount, status FROM ready_made_sales WHERE user_id = ?)
     UNION ALL
     (SELECT 'expense', id, created_at, expense_details, amount, NULL FROM expenses WHERE user_id = ?)
     UNION ALL
     (SELECT 'stock', id, created_at, ornament_name, NULL, CONCAT(total_quantity, ' pcs') FROM sales_items_stock WHERE user_id = ?)
     UNION ALL
     (SELECT 'customer', id, created_at, customer_name, NULL, phone FROM customers WHERE user_id = ?)
     ORDER BY created_at DESC LIMIT 25",
    [$id, $id, $id, $id, $id]
)->fetch_all(MYSQLI_ASSOC);

$recentLogins = $db->execute_query(
    'SELECT status, reason, channel, ip, user_agent, created_at FROM login_logs WHERE user_id = ? ORDER BY id DESC LIMIT 10',
    [$id]
)->fetch_all(MYSQLI_ASSOC);

$kinds = [
    'order'    => ['bi-receipt', 'ic-red', 'New order', 'order.php?id='],
    'sale'     => ['bi-bag-check', 'ic-green', 'New sale', 'sale.php?id='],
    'expense'  => ['bi-wallet2', 'ic-blue', 'Expense', null],
    'stock'    => ['bi-gem', 'ic-amber', 'Stock added', null],
    'customer' => ['bi-person-plus', 'ic-blue', 'Customer added', null],
];
$logo = shop_logo_url($shop);

$pageTitle = $u['name'];
$activeTab = 'users';
$backUrl   = 'users.php';
require '_header.php';
?>
<div class="detail-layout">
    <div>
        <div class="admin-stats">
            <div class="stat"><div class="ic ic-red"><i class="bi bi-receipt"></i></div><div class="v"><?= money($ord['total']) ?></div><div class="l"><?= (int)$ord['cnt'] ?> order(s) · due <?= money($ord['due']) ?></div></div>
            <div class="stat"><div class="ic ic-green"><i class="bi bi-bag-check"></i></div><div class="v"><?= money($sal['total']) ?></div><div class="l"><?= (int)$sal['cnt'] ?> sale(s) · due <?= money($sal['due']) ?></div></div>
            <div class="stat"><div class="ic ic-blue"><i class="bi bi-wallet2"></i></div><div class="v"><?= money($misc['expenses']) ?></div><div class="l">Expenses (all time)</div></div>
            <div class="stat"><div class="ic ic-amber"><i class="bi bi-gem"></i></div><div class="v"><?= (int)$misc['pieces'] ?> pcs</div><div class="l">In stock · <?= (int)$misc['customers'] ?> customers</div></div>
        </div>

        <div class="card">
            <div class="card-title">Recent activity</div>
            <?php if (!$activity): ?>
                <p class="muted small">No activity yet.</p>
            <?php else: ?>
                <div class="line-items">
                    <?php foreach ($activity as $a): [$icon, $color, $label, $href] = $kinds[$a['kind']]; ?>
                        <div class="li-row" style="align-items:center">
                            <div class="li-icon <?= $color ?>" style="width:36px;height:36px;font-size:16px"><i class="bi <?= $icon ?>"></i></div>
                            <div class="grow">
                                <b><?= $href ? '<a class="text-primary" href="' . $href . (int)$a['ref'] . '">' . e($label) . ' #' . (int)$a['ref'] . '</a>' : e($label) ?></b>
                                <span class="muted small"><?= e($a['label']) ?><?= $a['extra'] !== null && $a['extra'] !== '' ? ' · ' . e($a['extra']) : '' ?></span>
                            </div>
                            <div style="text-align:right;flex-shrink:0">
                                <?php if ($a['amount'] !== null): ?><b class="small"><?= money($a['amount']) ?></b><br><?php endif; ?>
                                <span class="muted small" title="<?= e(dt($a['created_at'])) ?>"><?= e(ago($a['created_at'])) ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="card">
            <div class="card-title">Login history <a href="login_logs.php?user=<?= $id ?>">See all</a></div>
            <?php if (!$recentLogins): ?>
                <p class="muted small">No logins recorded yet.</p>
            <?php else: ?>
                <div class="table-scroll">
                    <table class="data">
                        <thead><tr><th>Time</th><th>Status</th><th>Channel</th><th>IP</th><th class="desk-only">Device</th></tr></thead>
                        <tbody>
                        <?php foreach ($recentLogins as $l): ?>
                            <tr>
                                <td style="white-space:nowrap"><?= e(dt($l['created_at'])) ?></td>
                                <td><span class="badge b-<?= e($l['status']) ?>"><?= e($l['status']) ?></span></td>
                                <td><span class="badge b-ch"><?= e($l['channel']) ?></span></td>
                                <td><?= e($l['ip']) ?></td>
                                <td class="small muted desk-only"><div class="ua" title="<?= e($l['user_agent']) ?>"><?= e($l['user_agent'] ?? '—') ?></div></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <aside>
        <div class="card">
            <div class="profile-head">
                <?= admin_avatar($u, 'avatar lg') ?>
                <h2><?= e($u['name']) ?></h2>
                <div class="muted small"><?= e($u['email']) ?></div>
                <div style="margin-top:8px"><span class="badge <?= $u['role'] === 'admin' ? 'b-admin' : 'b-user' ?>"><?= e($u['role']) ?></span></div>
            </div>
            <div class="kv"><span>Phone</span><b><?= e($u['phone'] ?: '—') ?></b></div>
            <div class="kv"><span>Address</span><b><?= e($u['address'] ?: '—') ?></b></div>
            <div class="kv"><span>Joined</span><b><?= e(dt($u['created_at'])) ?></b></div>
            <div class="kv"><span>Last login</span><b><?= e($logins['last_ok'] ? dt($logins['last_ok']) : 'never') ?></b></div>
            <div class="kv"><span>Logins</span><b><?= (int)$logins['ok'] ?> ok · <span class="<?= $logins['bad'] ? 'text-danger' : '' ?>"><?= (int)$logins['bad'] ?> failed</span></b></div>
            <div class="kv"><span>Documents</span><b><?= (int)$misc['docs'] ?></b></div>

            <?php if ($id !== (int)$admin['id']): ?>
                <form method="post" class="mt" data-confirm-submit="<?= $u['role'] === 'admin' ? 'Remove admin rights from ' . e($u['name']) . '?' : 'Make ' . e($u['name']) . ' an admin? They will see every shop.' ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="role">
                    <input type="hidden" name="role" value="<?= $u['role'] === 'admin' ? 'user' : 'admin' ?>">
                    <button class="btn btn-sm <?= $u['role'] === 'admin' ? 'btn-danger' : 'btn-light' ?>" style="width:100%">
                        <i class="bi <?= $u['role'] === 'admin' ? 'bi-shield-x' : 'bi-shield-plus' ?>"></i>
                        <?= $u['role'] === 'admin' ? 'Remove admin rights' : 'Make admin' ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <div class="card">
            <div class="card-title">Shop</div>
            <?php if (!$shop): ?>
                <p class="muted small">This user has not set up a shop yet.</p>
            <?php else: ?>
                <div class="cell-flex" style="margin-bottom:10px">
                    <?php if ($logo): ?><img class="mini-logo" src="<?= e(up($logo)) ?>" alt=""><?php else: ?><span class="mini-logo"><i class="bi bi-shop"></i></span><?php endif; ?>
                    <div class="grow"><b><?= e($shop['shop_name']) ?></b><div class="muted small"><?= e($shop['shop_tagline'] ?? '') ?></div></div>
                </div>
                <div class="kv"><span>Address</span><b><?= e($shop['shop_address'] ?: '—') ?></b></div>
                <div class="kv"><span>Phone</span><b><?= e($shop['contact_phone'] ?: '—') ?></b></div>
                <div class="kv"><span>WhatsApp</span><b><?= e($shop['contact_whatsapp'] ?: '—') ?></b></div>
                <div class="kv"><span>Email</span><b><?= e($shop['contact_email'] ?: '—') ?></b></div>
                <div class="kv"><span>Website</span><b><?= e($shop['shop_website'] ?: '—') ?></b></div>
                <div class="kv"><span>Created</span><b><?= e(dt($shop['created_at'], 'd M Y')) ?></b></div>
            <?php endif; ?>
        </div>
    </aside>
</div>
<?php require '_footer.php'; ?>
