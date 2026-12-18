<?php
/**
 * config.php — DB connection, session, auth guard, CSRF, flash and mail.
 * Every page includes this file first.
 */
declare(strict_types=1);

// ================= DATABASE =================
const DB_HOST = 'localhost';
const DB_USER = 'root';
const DB_PASS = '';
const DB_NAME = 'jewellery_db';

// ================= APP =================
const APP_NAME   = 'Swarna Manager';
const CURRENCY   = '৳';
const PAY_METHODS    = ['Cash', 'bKash', 'Nagad', 'Rocket', 'Card', 'Bank'];
const ORDER_STATUSES = ['pending', 'processing', 'ready', 'delivered', 'cancelled'];

const KARATS         = ['22K', '21K', '18K', 'Traditional', '24K'];

// ================= MAIL (SMTP) — for email OTP later; not used yet =================
const SMTP_HOST = 'smtp.gmail.com';
const SMTP_PORT = 465;
const SMTP_USER = '';
const SMTP_PASS = '';

date_default_timezone_set('Asia/Dhaka');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $db->set_charset('utf8mb4');
    $db->query("SET time_zone = '+06:00'");
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    exit('Database connection failed. Check config.php and import database.sql.');
}

session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'use_strict_mode' => true,
]);

// ================= SMALL CORE FUNCTIONS =================
function e(mixed $v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function post_str(string $key): string
{
    return trim((string)($_POST[$key] ?? ''));
}

function post_num(string $key): float
{
    return max(0, round((float)($_POST[$key] ?? 0), 2));
}

/** Old input after a failed submit. */
function old(string $key, mixed $default = ''): string
{
    return (string)($_POST[$key] ?? $default);
}

function money(float|string|null $v): string
{
    return CURRENCY . ' ' . number_format((float)$v, 2);
}

function flash(string $msg, string $type = 'success'): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function show_flash(): string
{
    $out = '';
    foreach ($_SESSION['flash'] ?? [] as $f) {
        $icon = match ($f['type']) {
            'error' => 'bi-x-circle-fill',
            'info'  => 'bi-info-circle-fill',
            default => 'bi-check-circle-fill',
        };
        $out .= '<div class="toast toast-' . e($f['type']) . '"><i class="bi ' . $icon . '"></i><span>' . e($f['msg']) . '</span></div>';
    }
    unset($_SESSION['flash']);
    return $out ? '<div class="toast-wrap">' . $out . '</div>' : '';
}

// ---------- CSRF (checked automatically on every POST) ----------
function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals(csrf_token(), (string)($_POST['csrf'] ?? ''))) {
        flash('Session expired or file too large. Please try again.', 'error');
        redirect($_SERVER['REQUEST_URI'] ?? 'index.php');
    }
}

// ---------- Auth guard ----------
function require_login(): array
{
    global $db;
    if (empty($_SESSION['uid'])) {
        redirect('login.php');
    }
    $user = $db->execute_query(
        'SELECT id, name, email, phone, address, profile_image, role, created_at FROM users WHERE id = ?',
        [$_SESSION['uid']]
    )->fetch_assoc();
    if (!$user) {
        session_unset();
        redirect('login.php');
    }
    return $user;
}

function get_shop(int $userId): ?array
{
    global $db;
    return $db->execute_query('SELECT * FROM shops WHERE user_id = ?', [$userId])->fetch_assoc() ?: null;
}

function require_shop(int $userId): array
{
    $shop = get_shop($userId);
    if (!$shop) {
        flash('Please set up your shop first.', 'info');
        redirect('shop.php');
    }
    return $shop;
}

// ---------- Minimal SMTP mailer (no library needed) ----------
function send_mail(string $to, string $subject, string $html): bool
{
    if (SMTP_USER === '' || SMTP_PASS === '') {
        return false;
    }
    $remote = (SMTP_PORT === 465 ? 'ssl://' : 'tcp://') . SMTP_HOST . ':' . SMTP_PORT;
    $fp = @stream_socket_client($remote, $errno, $errstr, 15);
    if (!$fp) {
        error_log("SMTP connect failed: $errstr");
        return false;
    }
    stream_set_timeout($fp, 15);

    $read = function () use ($fp): string {
        $data = '';
        while (($line = fgets($fp, 515)) !== false) {
            $data .= $line;
            if (isset($line[3]) && $line[3] === ' ') break;
        }
        return $data;
    };
    $cmd = function (string $command, int $expect) use ($fp, $read): bool {
        if ($command !== '') fwrite($fp, $command . "\r\n");
        $reply = $read();
        if ((int)substr($reply, 0, 3) !== $expect) {
            error_log("SMTP error on '$command': $reply");
            return false;
        }
        return true;
    };

    try {
        if (!$cmd('', 220) || !$cmd('EHLO localhost', 250)) return false;
        if (SMTP_PORT === 587) {
            if (!$cmd('STARTTLS', 220)) return false;
            stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if (!$cmd('EHLO localhost', 250)) return false;
        }
        if (!$cmd('AUTH LOGIN', 334) || !$cmd(base64_encode(SMTP_USER), 334) || !$cmd(base64_encode(SMTP_PASS), 235)) return false;
        if (!$cmd('MAIL FROM:<' . SMTP_USER . '>', 250) || !$cmd('RCPT TO:<' . $to . '>', 250) || !$cmd('DATA', 354)) return false;

        $headers = [
            'From: =?UTF-8?B?' . base64_encode(APP_NAME) . '?= <' . SMTP_USER . '>',
            'To: <' . $to . '>',
            'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
            'Date: ' . date('r'),
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        fwrite($fp, implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($html)) . "\r\n.\r\n");
        if (!$cmd('', 250)) return false;
        $cmd('QUIT', 221);
        return true;
    } finally {
        fclose($fp);
    }
}

// ================= PROFILE IMAGE & DOCUMENTS =================
const DOC_TRASH_DAYS = 7;                 // soft-deleted documents are purged after this many days
const DOC_MAX_BYTES  = 10 * 1024 * 1024;  // 10 MB per document
const DOC_TYPES = [                       // detected MIME => stored extension
    'application/pdf' => 'pdf',
    'image/jpeg'      => 'jpg',
    'image/png'       => 'png',
    'image/webp'      => 'webp',
    'application/msword' => 'doc',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
];

/** Round avatar: the profile photo if there is one, else the first letter of the name. */
function avatar_html(array $u, string $class = 'avatar', string $style = ''): string
{
    $st = $style !== '' ? ' style="' . e($style) . '"' : '';
    $img = (string)($u['profile_image'] ?? '');
    if ($img !== '' && str_starts_with($img, 'uploads/profile/') && is_file(__DIR__ . '/' . $img)) {
        return '<div class="' . e($class) . ' has-img"' . $st . '><img src="' . e($img) . '" alt=""></div>';
    }
    return '<div class="' . e($class) . '"' . $st . '>' . e(mb_strtoupper(mb_substr((string)($u['name'] ?? '?'), 0, 1))) . '</div>';
}

/** Delete a file we stored under uploads/ (never anything outside it). */
function delete_upload(?string $path): void
{
    if ($path && str_starts_with($path, 'uploads/') && !str_contains($path, '..') && is_file(__DIR__ . '/' . $path)) {
        unlink(__DIR__ . '/' . $path);
    }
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

function human_size(int $bytes): string
{
    if ($bytes >= 1048576) return round($bytes / 1048576, 1) . ' MB';
    if ($bytes >= 1024) return round($bytes / 1024) . ' KB';
    return $bytes . ' B';
}

/** Public URL of the shop logo, or null when there is none / the file is missing. */
function shop_logo_url(?array $shop): ?string
{
    $p = (string)($shop['shop_logo'] ?? '');
    return ($p !== '' && str_starts_with($p, 'uploads/shop/') && !str_contains($p, '..') && is_file(__DIR__ . '/' . $p)) ? $p : null;
}
