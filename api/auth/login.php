<?php
/** POST api/auth/login.php — email + password → token. Too many wrong passwords → 429 for LOGIN_WINDOW_MIN minutes. */
require __DIR__ . '/../core/bootstrap.php';
allow('POST');

$email = strtolower(in_str('email'));
$pass  = in_raw('password');
$ip    = (string)($_SERVER['REMOTE_ADDR'] ?? '');

if ($email === '' || $pass === '') fail_validation(['Enter your email and password.']);

$db->execute_query('DELETE FROM api_login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
$fails = $db->execute_query(
    'SELECT SUM(email = ?) AS by_email, SUM(ip = ?) AS by_ip FROM api_login_attempts
     WHERE attempted_at > NOW() - INTERVAL ? MINUTE AND (email = ? OR ip = ?)',
    [$email, $ip, LOGIN_WINDOW_MIN, $email, $ip]
)->fetch_assoc();
if ((int)$fails['by_email'] >= LOGIN_MAX_FAILS || (int)$fails['by_ip'] >= LOGIN_MAX_IP) {
    log_login($db, $email, 'blocked', null, 'too_many_attempts', 'api');
    header('Retry-After: ' . LOGIN_WINDOW_MIN * 60);
    fail('Too many wrong attempts. Please try again in ' . LOGIN_WINDOW_MIN . ' minutes.', 429, [], 'TOO_MANY_ATTEMPTS');
}

$user = $db->execute_query('SELECT id, password FROM users WHERE email = ?', [$email])->fetch_assoc();
if (!$user || !password_verify($pass, $user['password'])) {
    log_login($db, $email, 'failed', $user ? (int)$user['id'] : null, $user ? 'wrong_password' : 'unknown_email', 'api');
    $db->execute_query('INSERT INTO api_login_attempts (email, ip) VALUES (?, ?)', [mb_substr($email, 0, 150), $ip]);
    fail('Wrong email or password.', 401, [], 'INVALID_CREDENTIALS');
}

$uid = (int)$user['id'];
if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
    $db->execute_query('UPDATE users SET password = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $uid]);
}
$db->execute_query('DELETE FROM api_login_attempts WHERE email = ?', [$email]);
log_login($db, $email, 'success', $uid, null, 'api');

$shop = get_shop($uid);
respond(
    issue_token($uid, in_str('device_name')) + ['user' => user_out(fetch_user($uid)), 'shop' => shop_out($shop), 'has_shop' => $shop !== null],
    'Logged in.'
);
