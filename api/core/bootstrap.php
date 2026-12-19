<?php
/**
 * api/core/bootstrap.php — included first by every API endpoint.
 *
 * JSON in / JSON out, Bearer-token auth (no PHP session, no CSRF — a mobile app sends a token instead of a cookie),
 * DB connection, input + validation helpers, upload helpers and output formatters.
 * Business rules mirror the web pages one-to-one; all weight / price maths comes from ../../weight_helper.php.
 *
 * Every response:   { "success": true,  "message": "...", "data": ... }
 *             or:   { "success": false, "message": "...", "code": "VALIDATION", "errors": ["..."] }
 */
declare(strict_types=1);

// ================= DATABASE (keep in sync with ../../config.php) =================
const DB_HOST = 'localhost';
const DB_USER = 'root';
const DB_PASS = '';
const DB_NAME = 'jewellery_db';

// ================= APP (same values as ../../config.php) =================
const APP_NAME       = 'Swarna Manager';
const CURRENCY       = '৳';
const PAY_METHODS    = ['Cash', 'bKash', 'Nagad', 'Rocket', 'Card', 'Bank'];
const ORDER_STATUSES = ['pending', 'processing', 'ready', 'delivered', 'cancelled'];
const SALE_STATUSES  = ['due', 'partial', 'paid'];
const KARATS         = ['22K', '21K', '18K', 'Traditional', '24K'];
const EXPENSE_QUICK  = ['Staff salary', 'Shop rent', 'Electricity bill', 'Tea & snacks', 'Transport', 'Polish / repair', 'Packaging'];

const DOC_TRASH_DAYS = 7;
const DOC_MAX_BYTES  = 10 * 1024 * 1024;
const DOC_TYPES = [
    'application/pdf' => 'pdf',
    'image/jpeg'      => 'jpg',
    'image/png'       => 'png',
    'image/webp'      => 'webp',
    'application/msword' => 'doc',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
];
const IMAGE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

// ================= API =================
const TOKEN_TTL_DAYS   = 90;   // a login stays valid this long on a device
const LOGIN_MAX_FAILS  = 5;    // wrong passwords per email ...
const LOGIN_MAX_IP     = 30;   // ... or per IP address ...
const LOGIN_WINDOW_MIN = 15;   // ... within this many minutes → HTTP 429
const PER_PAGE_DEFAULT = 20;
const PER_PAGE_MAX     = 100;

define('APP_ROOT', dirname(__DIR__, 2));
require APP_ROOT . '/weight_helper.php';
require APP_ROOT . '/login_log.php';

date_default_timezone_set('Asia/Dhaka');
ini_set('display_errors', '0');   // never mix PHP warnings into the JSON

// ---------- Headers + CORS (tokens travel in a header, never a cookie, so "*" is safe) ----------
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Authorization, Content-Type, Accept, X-Auth-Token');
header('Access-Control-Max-Age: 86400');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

set_exception_handler(function (Throwable $e): void {
    error_log('[api] ' . $e);
    fail('Server error. Please try again.', 500, [], 'SERVER_ERROR');
});

// A body bigger than post_max_size arrives as an empty $_POST / $_FILES — say so instead of "name is required".
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && !$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0
    && str_contains(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'multipart/form-data')) {
    fail('The upload is too large.', 413, [], 'TOO_LARGE');
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $db->set_charset('utf8mb4');
    $db->query("SET time_zone = '+06:00'");
} catch (mysqli_sql_exception $e) {
    error_log('[api] DB connect: ' . $e->getMessage());
    fail('Database connection failed.', 500, [], 'DB_ERROR');
}

// ================= RESPONSES =================
function json_body(array $out): string
{
    return json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE);
}

function respond(mixed $data = null, string $message = '', int $code = 200): never
{
    http_response_code($code);
    echo json_body(['success' => true, 'message' => $message, 'data' => $data]);
    exit;
}

function fail(string $message, int $code = 400, array $errors = [], ?string $errorCode = null, array $extra = []): never
{
    http_response_code($code);
    $out = ['success' => false, 'message' => $message];
    if ($errorCode !== null) $out['code'] = $errorCode;
    if ($errors) $out['errors'] = array_values($errors);
    $out += $extra;
    echo json_body($out);
    exit;
}

/** 422 with every validation message (the first one is also the "message"). */
function fail_validation(array $errors): never
{
    fail((string)reset($errors), 422, $errors, 'VALIDATION');
}

function not_found(string $what = 'Record'): never
{
    fail("$what not found.", 404, [], 'NOT_FOUND');
}

/** Allow only these HTTP methods; returns the method in upper case. */
function allow(string ...$methods): string
{
    $m = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (!in_array($m, $methods, true)) {
        header('Allow: ' . implode(', ', $methods));
        fail('Method not allowed.', 405, [], 'METHOD_NOT_ALLOWED');
    }
    return $m;
}

// ================= INPUT =================
/** Request body: JSON, multipart/form-data or x-www-form-urlencoded (also for PUT / PATCH / DELETE). */
function input(): array
{
    static $data = null;
    if ($data !== null) return $data;

    $type = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    $raw  = str_contains($type, 'multipart/form-data') ? '' : (string)file_get_contents('php://input');

    if (str_contains($type, 'application/json')) {
        $data = trim($raw) === '' ? [] : json_decode($raw, true);
        if (!is_array($data)) fail('Invalid JSON body.', 400, [], 'BAD_JSON');
    } elseif ($_POST) {
        $data = $_POST;
    } elseif ($raw !== '') {
        parse_str($raw, $data);
    } else {
        $data = [];
    }
    return $data;
}

function has_in(string $k): bool
{
    return array_key_exists($k, input());
}

function str_of(mixed $v): string
{
    return is_scalar($v) ? trim((string)$v) : '';
}

function in_str(string $k): string
{
    return str_of(input()[$k] ?? '');
}

/** Raw string (not trimmed) — for passwords. */
function in_raw(string $k): string
{
    $v = input()[$k] ?? '';
    return is_scalar($v) ? (string)$v : '';
}

/** Money / amount: never negative, 2 decimals (like post_num() in the web app). */
function num_of(mixed $v): float
{
    return is_numeric($v) ? max(0, round((float)$v, 2)) : 0.0;
}

function in_num(string $k): float
{
    return num_of(input()[$k] ?? 0);
}

function in_int(string $k): int
{
    $v = input()[$k] ?? 0;
    return is_numeric($v) ? (int)$v : 0;
}

function in_bool(string $k): bool
{
    return filter_var(input()[$k] ?? false, FILTER_VALIDATE_BOOLEAN);
}

/** For updates: the sent value, or the current one when the key was not sent at all. */
function in_or(string $k, mixed $current): string
{
    return has_in($k) ? in_str($k) : trim((string)($current ?? ''));
}

function in_num_or(string $k, mixed $current): float
{
    return has_in($k) ? in_num($k) : num_of($current);
}

function q_str(string $k): string
{
    return str_of($_GET[$k] ?? '');
}

function q_int(string $k): int
{
    return (int)($_GET[$k] ?? 0);
}

function q_bool(string $k): bool
{
    return filter_var($_GET[$k] ?? false, FILTER_VALIDATE_BOOLEAN);
}

/** Endpoint id: ?id=…  (or "id" in the body). */
function req_id(string $k = 'id'): int
{
    $id = q_int($k) ?: in_int($k);
    return max(0, $id);
}

/** [page, perPage, offset] from ?p=&per= */
function page_args(int $default = PER_PAGE_DEFAULT): array
{
    $page = max(1, q_int('p') ?: q_int('page'));
    $per  = q_int('per') ?: $default;
    $per  = max(1, min(PER_PAGE_MAX, $per));
    return [$page, $per, ($page - 1) * $per];
}

function pagination(int $total, int $page, int $per): array
{
    $pages = max(1, (int)ceil($total / $per));
    return ['page' => $page, 'per_page' => $per, 'total' => $total, 'pages' => $pages, 'has_more' => $page < $pages];
}

// ================= VALIDATION =================
function valid_phone(string $p): bool
{
    return $p === '' || (bool)preg_match('/^\+?[0-9]{10,15}$/', $p);
}

function valid_email(string $e): bool
{
    return $e === '' || filter_var($e, FILTER_VALIDATE_EMAIL) !== false;
}

function valid_date(string $d): bool
{
    $dt = DateTime::createFromFormat('!Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

function pick(string $v, array $allowed, string $default): string
{
    return in_array($v, $allowed, true) ? $v : $default;
}

/**
 * Weight in gram from an item / body. Send ONE of:
 *   "weight_gram": 11.664
 *   "weight": {"vori":1,"ana":0,"roti":0,"point":0}
 *   "vori":1, "ana":0, "roti":0, "point":0      (also w_vori, w_ana … like the web form)
 */
function weight_of(array $src): float
{
    if (isset($src['weight_gram']) && is_numeric($src['weight_gram'])) {
        return round(max(0, (float)$src['weight_gram']), 5);
    }
    if (isset($src['weight']) && is_array($src['weight'])) {
        $src = $src['weight'];
    }
    $part = function (string $k) use ($src): float {
        $v = $src[$k] ?? $src['w_' . $k] ?? 0;
        return is_numeric($v) ? (float)$v : 0.0;
    };
    return traditional_to_gram($part('vori'), $part('ana'), $part('roti'), $part('point'));
}

/** Did the body carry any weight field at all? */
function has_weight(array $src): bool
{
    foreach (['weight_gram', 'weight', 'vori', 'ana', 'roti', 'point', 'w_vori', 'w_ana', 'w_roti', 'w_point'] as $k) {
        if (array_key_exists($k, $src)) return true;
    }
    return false;
}

// ================= AUTH (Bearer token) =================
function bearer_token(): string
{
    $h = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if ($h === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) {
            if (strcasecmp((string)$k, 'Authorization') === 0) { $h = (string)$v; break; }
        }
    }
    if (preg_match('/^Bearer\s+([A-Fa-f0-9]{64})$/', trim($h), $m)) return strtolower($m[1]);

    $x = trim((string)($_SERVER['HTTP_X_AUTH_TOKEN'] ?? ''));   // fallback header for hosts that strip Authorization
    return preg_match('/^[A-Fa-f0-9]{64}$/', $x) ? strtolower($x) : '';
}

/** Create a token for a device. Only its SHA-256 hash is stored. */
function issue_token(int $uid, string $device): array
{
    global $db;
    $token   = bin2hex(random_bytes(32));
    $expires = date('Y-m-d H:i:s', time() + TOKEN_TTL_DAYS * 86400);
    $db->execute_query('DELETE FROM api_tokens WHERE user_id = ? AND expires_at < NOW()', [$uid]);
    $db->execute_query(
        'INSERT INTO api_tokens (user_id, token_hash, device_name, last_used_at, expires_at) VALUES (?, ?, ?, NOW(), ?)',
        [$uid, hash('sha256', $token), mb_substr($device !== '' ? $device : 'Mobile app', 0, 100), $expires]
    );
    return ['token' => $token, 'token_type' => 'Bearer', 'expires_at' => $expires];
}

/** The logged-in user (401 if the token is missing, wrong or expired). */
function require_user(): array
{
    global $db;
    $t = bearer_token();
    if ($t === '') fail('Please log in.', 401, [], 'UNAUTHENTICATED');

    $u = $db->execute_query(
        'SELECT t.id AS token_id, t.last_used_at,
                u.id, u.name, u.email, u.phone, u.address, u.profile_image, u.role, u.created_at
         FROM api_tokens t JOIN users u ON u.id = t.user_id
         WHERE t.token_hash = ? AND t.expires_at > NOW()',
        [hash('sha256', $t)]
    )->fetch_assoc();
    if (!$u) fail('Your session has expired. Please log in again.', 401, [], 'UNAUTHENTICATED');

    if (!$u['last_used_at'] || strtotime((string)$u['last_used_at']) < time() - 300) {
        $db->execute_query('UPDATE api_tokens SET last_used_at = NOW() WHERE id = ?', [$u['token_id']]);
    }
    define('API_TOKEN_ID', (int)$u['token_id']);
    unset($u['token_id'], $u['last_used_at']);
    return $u;
}

function fetch_user(int $uid): ?array
{
    global $db;
    return $db->execute_query(
        'SELECT id, name, email, phone, address, profile_image, role, created_at FROM users WHERE id = ?',
        [$uid]
    )->fetch_assoc() ?: null;
}

function get_shop(int $uid): ?array
{
    global $db;
    return $db->execute_query('SELECT * FROM shops WHERE user_id = ?', [$uid])->fetch_assoc() ?: null;
}

/** The user's shop; 409 SHOP_REQUIRED tells the app to open the shop set-up screen. */
function require_shop(int $uid): array
{
    return get_shop($uid) ?? fail('Please set up your shop first.', 409, [], 'SHOP_REQUIRED');
}

// ================= FILES =================
/** http(s)://host/jewellery_shop — the folder that holds /api */
function base_url(): string
{
    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $pos    = strpos($script, '/api/');
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . ($pos === false ? '' : substr($script, 0, $pos));
}

function api_url(string $endpoint): string
{
    return base_url() . '/api/' . $endpoint;
}

/** Public URL of a stored upload, or null if there is none / the file is missing. */
function file_url(?string $path, string $prefix = 'uploads/'): ?string
{
    $p = (string)($path ?? '');
    return ($p !== '' && str_starts_with($p, $prefix) && !str_contains($p, '..') && is_file(APP_ROOT . '/' . $p))
        ? base_url() . '/' . $p
        : null;
}

/** Delete a file we stored under uploads/ (never anything outside it). */
function delete_upload(?string $path): void
{
    if ($path && str_starts_with($path, 'uploads/') && !str_contains($path, '..') && is_file(APP_ROOT . '/' . $path)) {
        unlink(APP_ROOT . '/' . $path);
    }
}

/**
 * Save an uploaded JPG / PNG / WEBP from $_FILES[$field] (multipart/form-data).
 * Returns the relative path ("uploads/…"), or null when no file was sent or it failed (then $errors gets a message).
 */
function save_image(string $field, string $dir, string $prefix, int $maxBytes, string $label, array &$errors): ?string
{
    $f = $_FILES[$field] ?? null;
    if (!is_array($f) || !isset($f['error']) || is_array($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK) { $errors[] = "$label upload failed."; return null; }
    if ($f['size'] > $maxBytes) { $errors[] = "$label must be under " . human_size($maxBytes) . '.'; return null; }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext  = IMAGE_TYPES[$mime] ?? null;
    if (!$ext || !@getimagesize($f['tmp_name'])) { $errors[] = "$label must be a JPG, PNG or WEBP image."; return null; }

    if (!is_dir(APP_ROOT . '/' . $dir)) mkdir(APP_ROOT . '/' . $dir, 0755, true);
    $path = $dir . '/' . $prefix . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], APP_ROOT . '/' . $path)) { $errors[] = "Could not save the $label."; return null; }
    return $path;
}

function human_size(int $bytes): string
{
    if ($bytes >= 1048576) return round($bytes / 1048576, 1) . ' MB';
    if ($bytes >= 1024) return round($bytes / 1024) . ' KB';
    return $bytes . ' B';
}

/** Permanently remove documents that have been in the trash longer than DOC_TRASH_DAYS. */
function purge_trashed_documents(): void
{
    global $db;
    $old = $db->execute_query(
        'SELECT id, document_path FROM user_documents WHERE deleted_at IS NOT NULL AND deleted_at < NOW() - INTERVAL ? DAY',
        [DOC_TRASH_DAYS]
    )->fetch_all(MYSQLI_ASSOC);
    foreach ($old as $d) {
        delete_upload($d['document_path']);
        $db->execute_query('DELETE FROM user_documents WHERE id = ?', [$d['id']]);
    }
}

// ================= PAYMENTS (paid_amount is always recalculated from the payment tables) =================
function sync_order_paid(int $orderId): void
{
    global $db;
    $db->execute_query(
        'UPDATE orders SET paid_amount = (SELECT COALESCE(SUM(amount),0) FROM order_payments WHERE order_id = ?) WHERE id = ?',
        [$orderId, $orderId]
    );
}

function sync_sale_paid(int $saleId): void
{
    global $db;
    $paid  = (float)$db->execute_query('SELECT COALESCE(SUM(amount),0) FROM sales_payments WHERE sales_id = ?', [$saleId])->fetch_column();
    $total = (float)$db->execute_query('SELECT total_amount FROM ready_made_sales WHERE id = ?', [$saleId])->fetch_column();
    $db->execute_query('UPDATE ready_made_sales SET paid_amount = ?, status = ? WHERE id = ?', [$paid, payment_status($total, $paid), $saleId]);
}

/** Fully paid → locked (same rule as the web pages). */
function is_fully_paid(array $row): bool
{
    return (float)$row['total_amount'] > 0 && calc_due($row['total_amount'], $row['paid_amount']) <= 0;
}

// ================= OUTPUT FORMATTERS =================
function money_val(mixed $v): float
{
    return round((float)$v, 2);
}

function int_or_null(mixed $v): ?int
{
    return $v === null ? null : (int)$v;
}

function null_if_empty(mixed $v): mixed
{
    return $v === null || $v === '' ? null : $v;
}

/** {gram, vori, ana, roti, point, text} */
function weight_out(float|string|null $gram): array
{
    $g = (float)$gram;
    return ['gram' => round($g, 5)] + gram_to_traditional($g) + ['text' => format_weight($g, false)];
}

function user_out(array $u): array
{
    return [
        'id'                => (int)$u['id'],
        'name'              => $u['name'],
        'email'             => $u['email'],
        'phone'             => $u['phone'],
        'address'           => $u['address'],
        'role'              => $u['role'],
        'profile_image_url' => file_url($u['profile_image'] ?? null, 'uploads/profile/'),
        'created_at'        => $u['created_at'],
    ];
}

function shop_out(?array $s): ?array
{
    if (!$s) return null;
    $terms = (string)($s['invoice_terms'] ?? '');
    return [
        'id'               => (int)$s['id'],
        'shop_name'        => $s['shop_name'],
        'shop_logo_url'    => file_url($s['shop_logo'] ?? null, 'uploads/shop/'),
        'shop_tagline'     => $s['shop_tagline'],
        'shop_address'     => $s['shop_address'],
        'contact_email'    => $s['contact_email'],
        'contact_phone'    => $s['contact_phone'],
        'contact_whatsapp' => $s['contact_whatsapp'],
        'shop_website'     => $s['shop_website'],
        'invoice_terms'    => null_if_empty($terms),
        'invoice_terms_list' => array_values(array_filter(array_map('trim', explode("\n", $terms)))),
        'created_at'       => $s['created_at'],
        'updated_at'       => $s['updated_at'],
    ];
}

function payment_out(array $p): array
{
    return [
        'id'         => (int)$p['id'],
        'amount'     => money_val($p['amount']),
        'pay_date'   => $p['pay_date'],
        'pay_method' => $p['pay_method'] ?? $p['method'] ?? 'Cash',
        'created_at' => $p['created_at'],
    ];
}
