<?php
/** administrator/login_logs.php — every login attempt and logout: filter by status, channel, user, IP; search email. */
require __DIR__ . '/_init.php';
$admin = require_admin();

$status  = (string)($_GET['status'] ?? '');
$channel = (string)($_GET['channel'] ?? '');
$uid     = (int)($_GET['user'] ?? 0);
$ip      = trim((string)($_GET['ip'] ?? ''));
$q       = trim((string)($_GET['q'] ?? ''));
$page    = page_no();
$per     = ADMIN_PER_PAGE * 2;

$where = ['1'];
$params = [];
if (in_array($status, LOGIN_STATUSES, true)) { $where[] = 'l.status = ?'; $params[] = $status; } else $status = '';
if (in_array($channel, LOGIN_CHANNELS, true)) { $where[] = 'l.channel = ?'; $params[] = $channel; } else $channel = '';
if ($uid > 0) { $where[] = 'l.user_id = ?'; $params[] = $uid; }
if ($ip !== '') { $where[] = 'l.ip = ?'; $params[] = $ip; }
if ($q !== '') { $where[] = '(l.email LIKE ? OR u.name LIKE ? OR l.ip LIKE ?)'; array_push($params, "%$q%", "%$q%", "%$q%"); }
$whereSql = implode(' AND ', $where);

$total = (int)$db->execute_query("SELECT COUNT(*) FROM login_logs l LEFT JOIN users u ON u.id = l.user_id WHERE $whereSql", $params)->fetch_column();
$pages = max(1, (int)ceil($total / $per));
$offset = ($page - 1) * $per;
$rows = $db->execute_query(
    "SELECT l.*, u.name AS user_name FROM login_logs l LEFT JOIN users u ON u.id = l.user_id
     WHERE $whereSql ORDER BY l.id DESC LIMIT $per OFFSET $offset",
    $params
)->fetch_all(MYSQLI_ASSOC);

$today = $db->query(
    "SELECT SUM(status = 'success') AS ok, SUM(status = 'failed') AS bad, SUM(status = 'blocked') AS blocked,
            COUNT(DISTINCT CASE WHEN status = 'success' THEN user_id END) AS people
     FROM login_logs WHERE created_at >= CURDATE()"
)->fetch_assoc();

// IPs with the most failed attempts in the last 24 h
$suspects = $db->query(
    "SELECT ip, COUNT(*) AS fails, COUNT(DISTINCT email) AS emails, MAX(created_at) AS last_at
     FROM login_logs WHERE status IN ('failed','blocked') AND created_at > NOW() - INTERVAL 1 DAY
     GROUP BY ip HAVING fails >= 3 ORDER BY fails DESC LIMIT 5"
)->fetch_all(MYSQLI_ASSOC);

$filterUser = $uid > 0 ? $db->execute_query('SELECT name, email FROM users WHERE id = ?', [$uid])->fetch_assoc() : null;

$link = fn(array $over) => 'login_logs.php?' . http_build_query(array_filter(
    array_merge(['status' => $status, 'channel' => $channel, 'user' => $uid ?: '', 'ip' => $ip, 'q' => $q], $over),
    fn($v) => $v !== '' && $v !== null
));
$reasons = [
    'wrong_password' => 'Wrong password', 'unknown_email' => 'No such account', 'too_many_attempts' => 'Too many attempts',
    'not_admin' => 'Not an admin', 'registered' => 'New registration', 'all_devices' => 'All devices',
];

$pageTitle = 'Login log';
$activeTab = 'logins';
require '_header.php';
?>
<div class="admin-stats">
    <div class="stat"><div class="ic ic-green"><i class="bi bi-box-arrow-in-right"></i></div><div class="v"><?= (int)$today['ok'] ?></div><div class="l">Successful logins today</div></div>
    <div class="stat"><div class="ic ic-blue"><i class="bi bi-people"></i></div><div class="v"><?= (int)$today['people'] ?></div><div class="l">Users logged in today</div></div>
    <a class="stat" href="<?= e($link(['status' => 'failed', 'p' => 1])) ?>"><div class="ic ic-red"><i class="bi bi-x-octagon"></i></div><div class="v text-danger"><?= (int)$today['bad'] ?></div><div class="l">Failed today</div></a>
    <a class="stat" href="<?= e($link(['status' => 'blocked', 'p' => 1])) ?>"><div class="ic ic-amber"><i class="bi bi-slash-circle"></i></div><div class="v"><?= (int)$today['blocked'] ?></div><div class="l">Blocked today</div></a>
</div>

<?php if ($suspects): ?>
    <div class="card">
        <div class="card-title"><span><i class="bi bi-exclamation-triangle text-warn"></i> Most failed attempts (last 24 h)</span></div>
        <?php foreach ($suspects as $s): ?>
            <a class="kv" href="<?= e($link(['ip' => $s['ip'], 'status' => '', 'p' => 1])) ?>">
                <span><b class="fw" style="color:var(--text)"><?= e($s['ip']) ?></b> · <?= (int)$s['emails'] ?> email(s)</span>
                <b class="text-danger"><?= (int)$s['fails'] ?> failed · <?= e(ago($s['last_at'])) ?></b>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<form class="filters" method="get">
    <?php if ($uid): ?><input type="hidden" name="user" value="<?= $uid ?>"><?php endif; ?>
    <?php if ($ip !== ''): ?><input type="hidden" name="ip" value="<?= e($ip) ?>"><?php endif; ?>
    <input type="hidden" name="status" value="<?= e($status) ?>">
    <div class="search"><i class="bi bi-search"></i><input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Search email, name or IP"></div>
    <?= select_filter('channel', ['web' => 'Web app', 'api' => 'Mobile app (API)', 'admin' => 'Admin panel'], $channel, 'All channels') ?>
    <div class="chips">
        <?php foreach (['' => 'All', 'success' => 'Success', 'failed' => 'Failed', 'blocked' => 'Blocked', 'logout' => 'Logout'] as $k => $label): ?>
            <a class="chip <?= $status === $k ? 'active' : '' ?>" href="<?= e($link(['status' => $k, 'p' => 1])) ?>"><?= $label ?></a>
        <?php endforeach; ?>
    </div>
</form>

<?php if ($filterUser || $ip !== ''): ?>
    <div class="lock-note">
        <i class="bi bi-funnel"></i>
        <span class="grow">Showing <?= $filterUser ? 'user <b>' . e($filterUser['name']) . '</b> (' . e($filterUser['email']) . ')' : '' ?><?= $filterUser && $ip !== '' ? ' and ' : '' ?><?= $ip !== '' ? 'IP <b>' . e($ip) . '</b>' : '' ?></span>
        <a class="btn btn-sm btn-white" href="<?= e($link(['user' => '', 'ip' => '', 'p' => 1])) ?>">Clear</a>
    </div>
<?php endif; ?>

<p class="muted small" style="margin:0 2px 10px"><?= number_format($total) ?> record(s)</p>

<?php if (!$rows): ?>
    <div class="empty"><i class="bi bi-shield-check"></i><b>No login records</b>Nothing matches these filters.</div>
<?php else: ?>
    <div class="table-card desk-only">
        <div class="table-scroll">
            <table class="data">
                <thead><tr><th>Time</th><th>User / email</th><th>Status</th><th>Reason</th><th>Channel</th><th>IP</th><th>Device</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td style="white-space:nowrap"><?= e(dt($r['created_at'], 'd M Y')) ?><span class="sub"><?= e(dt($r['created_at'], 'h:i:s A')) ?></span></td>
                        <td>
                            <?php if ($r['user_id']): ?>
                                <a class="fw text-primary" href="user.php?id=<?= (int)$r['user_id'] ?>"><?= e($r['user_name']) ?></a>
                            <?php else: ?>
                                <span class="muted">Unknown</span>
                            <?php endif; ?>
                            <span class="sub"><?= e($r['email']) ?></span>
                        </td>
                        <td><span class="badge b-<?= e($r['status']) ?>"><?= e($r['status']) ?></span></td>
                        <td class="small"><?= e($reasons[$r['reason']] ?? ($r['reason'] ?? '—')) ?></td>
                        <td><span class="badge b-ch"><?= e($r['channel']) ?></span></td>
                        <td><a href="<?= e($link(['ip' => $r['ip'], 'p' => 1])) ?>"><?= e($r['ip']) ?></a></td>
                        <td class="small muted"><div class="ua" title="<?= e($r['user_agent']) ?>"><?= e($r['user_agent'] ?? '—') ?></div></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="list mob-only">
        <?php foreach ($rows as $r): ?>
            <div class="list-item">
                <div class="grow">
                    <div class="title"><?= e($r['user_name'] ?? $r['email']) ?></div>
                    <div class="sub"><?= e($r['email']) ?> · <?= e($r['ip']) ?></div>
                    <div class="sub"><?= e(dt($r['created_at'])) ?> · <?= e($reasons[$r['reason']] ?? ($r['reason'] ?? '')) ?></div>
                </div>
                <div class="end">
                    <span class="badge b-<?= e($r['status']) ?>"><?= e($r['status']) ?></span>
                    <div class="small muted" style="margin-top:4px;text-transform:uppercase;font-size:10px"><?= e($r['channel']) ?></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?= pager($page, $pages, $link) ?>
<?php require '_footer.php'; ?>
