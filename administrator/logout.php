<?php
/** administrator/logout.php — end the session (logged as an admin logout). */
require __DIR__ . '/_init.php';

if (!empty($_SESSION['uid'])) {
    $u = $db->execute_query('SELECT id, email FROM users WHERE id = ?', [$_SESSION['uid']])->fetch_assoc();
    if ($u) log_login($db, $u['email'], 'logout', (int)$u['id'], null, 'admin');
}
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();
header('Location: login.php');
exit;
