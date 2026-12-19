<?php
/** administrator/users.php — every account: shop, role, last login, business counts. */
require __DIR__ . '/_init.php';
$admin = require_admin();

$role  = (string)($_GET['role'] ?? '');
$q     = trim((string)($_GET['q'] ?? ''));
$page  = page_no();
$per   = ADMIN_PER_PAGE;

$where = ['1'];
$params = [];
if ($role === 'admin' || $role === 'user') { $where[] = 'u.role = ?'; $params[] = $role; }
elseif ($role === 'noshop') { $where[] = 's.id IS NULL'; }
else $role = '';
if ($q !== '') {
    $where[] = '(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR s.shop_name LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
$whereSql = implode(' AND ', $where);

$total = (int)$db->execute_query("SELECT COUNT(*) FROM users u LEFT JOIN shops s ON s.user_id = u.id WHERE $whereSql", $params)->fetch_column();
$pages = max(1, (int)ceil($total / $per));
$offset = ($page - 1) * $per;
$users = $db->execute_query(
    "SELECT u.id, u.name, u.email, u.phone, u.profile_image, u.role, u.created_at,
            s.id AS shop_id, s.shop_name,
            (SELECT MAX(created_at) FROM login_logs l WHERE l.user_id = u.id AND l.status = 'success') AS last_login,
            (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id) AS orders,
            (SELECT COUNT(*) FROM ready_made_sales r WHERE r.user_id = u.id) AS sales,
            (SELECT COUNT(*) FROM customers c WHERE c.user_id = u.id) AS customers
     FROM users u LEFT JOIN shops s ON s.user_id = u.id
     WHERE $whereSql ORDER BY u.id DESC LIMIT $per OFFSET $offset",
    $params
)->fetch_all(MYSQLI_ASSOC);

$counts = $db->query(
    "SELECT COUNT(*) AS total, SUM(u.role = 'admin') AS admins, SUM(s.id IS NULL) AS noshop,
            SUM(u.created_at >= NOW() - INTERVAL 30 DAY) AS new30
     FROM users u LEFT JOIN shops s ON s.user_id = u.id"
)->fetch_assoc();

$link = fn(array $over) => 'users.php?' . http_build_query(array_filter(array_merge(['role' => $role, 'q' => $q], $over), fn($v) => $v !== '' && $v !== null));

$pageTitle = 'Users';
$activeTab = 'users';
require '_header.php';
?>
<div class="admin-stats">
    <div class="stat"><div class="ic ic-blue"><i class="bi bi-people"></i></div><div class="v"><?= (int)$counts['total'] ?></div><div class="l">Accounts</div></div>
    <div class="stat"><div class="ic ic-green"><i class="bi bi-person-plus"></i></div><div class="v"><?= (int)$counts['new30'] ?></div><div class="l">Joined in last 30 days</div></div>
    <a class="stat" href="<?= e($link(['role' => 'noshop', 'p' => 1])) ?>"><div class="ic ic-amber"><i class="bi bi-shop-window"></i></div><div class="v"><?= (int)$counts['noshop'] ?></div><div class="l">Without a shop</div></a>
    <a class="stat" href="<?= e($link(['role' => 'admin', 'p' => 1])) ?>"><div class="ic ic-red"><i class="bi bi-shield-check"></i></div><div class="v"><?= (int)$counts['admins'] ?></div><div class="l">Admins</div></a>
</div>

<form class="filters two" method="get">
    <input type="hidden" name="role" value="<?= e($role) ?>">
    <div class="search"><i class="bi bi-search"></i><input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, email, phone or shop"></div>
    <div class="chips">
        <?php foreach (['' => 'All', 'user' => 'Users', 'admin' => 'Admins', 'noshop' => 'No shop'] as $k => $label): ?>
            <a class="chip <?= $role === $k ? 'active' : '' ?>" href="<?= e($link(['role' => $k, 'p' => 1])) ?>"><?= $label ?></a>
        <?php endforeach; ?>
    </div>
</form>

<?php if (!$users): ?>
    <div class="empty"><i class="bi bi-people"></i><b>No users found</b>Try another search.</div>
<?php else: ?>
    <div class="table-card desk-only">
        <div class="table-scroll">
            <table class="data">
                <thead><tr><th>User</th><th>Phone</th><th>Shop</th><th>Role</th><th class="num">Orders</th><th class="num">Sales</th><th class="num">Customers</th><th>Last login</th><th>Joined</th></tr></thead>
                <tbody>
                <?php foreach ($users as $u): ?>
                    <tr data-href="user.php?id=<?= $u['id'] ?>">
                        <td><div class="cell-flex"><?= admin_avatar($u, 'avatar', 'background:var(--primary-soft)') ?><div class="grow"><a class="fw" href="user.php?id=<?= $u['id'] ?>"><?= e($u['name']) ?></a><span class="sub"><?= e($u['email']) ?></span></div></div></td>
                        <td><?= e($u['phone'] ?: '—') ?></td>
                        <td><?= $u['shop_name'] ? e($u['shop_name']) : '<span class="muted">No shop yet</span>' ?></td>
                        <td><span class="badge <?= $u['role'] === 'admin' ? 'b-admin' : 'b-user' ?>"><?= e($u['role']) ?></span></td>
                        <td class="num"><?= (int)$u['orders'] ?></td>
                        <td class="num"><?= (int)$u['sales'] ?></td>
                        <td class="num"><?= (int)$u['customers'] ?></td>
                        <td title="<?= e(dt($u['last_login'])) ?>"><?= e(ago($u['last_login'])) ?></td>
                        <td><?= e(dt($u['created_at'], 'd M Y')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="list mob-only">
        <?php foreach ($users as $u): ?>
            <a class="list-item" href="user.php?id=<?= $u['id'] ?>">
                <?= admin_avatar($u, 'avatar', 'background:var(--primary-soft)') ?>
                <div class="grow">
                    <div class="title"><?= e($u['name']) ?> <?php if ($u['role'] === 'admin'): ?><span class="badge b-admin">admin</span><?php endif; ?></div>
                    <div class="sub"><?= e($u['shop_name'] ?: 'No shop yet') ?> · <?= e($u['email']) ?></div>
                    <div class="sub">Last login <?= e(ago($u['last_login'])) ?></div>
                </div>
                <i class="bi bi-chevron-right chev"></i>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?= pager($page, $pages, $link) ?>
<?php require '_footer.php'; ?>
