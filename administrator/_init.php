<?php
/**
 * administrator/_init.php — included first by every admin page.
 * Loads the app config (DB, session, CSRF, flash) and adds the admin guard + small helpers.
 * Only users with role = 'admin' get in (make the first one with: php administrator/make_admin.php you@example.com).
 */
require __DIR__ . '/../config.php';
require __DIR__ . '/../weight_helper.php';

const ADMIN_PER_PAGE = 25;

/** Logged-in admin, or redirect to the admin login. */
function require_admin(): array
{
    global $db;
    if (empty($_SESSION['uid'])) redirect('login.php');
    $u = $db->execute_query(
        'SELECT id, name, email, phone, profile_image, role, created_at FROM users WHERE id = ?',
        [$_SESSION['uid']]
    )->fetch_assoc();
    if (!$u) {
        session_unset();
        redirect('login.php');
    }
    if ($u['role'] !== 'admin') {
        flash('This area is for administrators only.', 'error');
        redirect('login.php');
    }
    return $u;
}

/** Path of an uploaded file as seen from this folder. */
function up(?string $path): ?string
{
    return $path ? '../' . $path : null;
}

/** avatar_html() for admin pages (uploads live one folder up). */
function admin_avatar(array $u, string $class = 'avatar', string $style = ''): string
{
    return str_replace('src="uploads/', 'src="../uploads/', avatar_html($u, $class, $style));
}

function dt(?string $d, string $fmt = 'd M Y, h:i A'): string
{
    return $d ? date($fmt, strtotime($d)) : '—';
}

/** "3 min ago", "2 days ago" … */
function ago(?string $d): string
{
    if (!$d) return 'never';
    $s = time() - strtotime($d);
    return match (true) {
        $s < 60     => 'just now',
        $s < 3600   => floor($s / 60) . ' min ago',
        $s < 86400  => floor($s / 3600) . ' h ago',
        $s < 604800 => floor($s / 86400) . ' days ago',
        default     => date('d M Y', strtotime($d)),
    };
}

/** Current page number from ?p= */
function page_no(): int
{
    return max(1, (int)($_GET['p'] ?? 1));
}

/** Prev / next pager. $link builds a URL from overrides, e.g. $link(['p' => 2]). */
function pager(int $page, int $pages, callable $link): string
{
    if ($pages <= 1) return '';
    $prev = $page > 1 ? '<a class="btn btn-sm btn-light" href="' . e($link(['p' => $page - 1])) . '"><i class="bi bi-chevron-left"></i> Prev</a>' : '<span></span>';
    $next = $page < $pages ? '<a class="btn btn-sm btn-light" href="' . e($link(['p' => $page + 1])) . '">Next <i class="bi bi-chevron-right"></i></a>' : '<span></span>';
    return '<div class="pager">' . $prev . '<span class="muted small">Page ' . $page . ' / ' . $pages . '</span>' . $next . '</div>';
}

/** All shops for filter dropdowns: [id => "Shop name (owner)"]. */
function shop_options(): array
{
    global $db;
    $out = [];
    foreach ($db->query('SELECT s.id, s.shop_name, u.name FROM shops s JOIN users u ON u.id = s.user_id ORDER BY s.shop_name')->fetch_all(MYSQLI_ASSOC) as $s) {
        $out[(int)$s['id']] = $s['shop_name'] . ' (' . $s['name'] . ')';
    }
    return $out;
}

/** <select> that submits its form on change. */
function select_filter(string $name, array $options, string|int $current, string $allLabel): string
{
    $h = '<select name="' . e($name) . '" class="input" onchange="this.form.submit()"><option value="">' . e($allLabel) . '</option>';
    foreach ($options as $v => $label) {
        $h .= '<option value="' . e($v) . '"' . ((string)$v === (string)$current ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return $h . '</select>';
}
