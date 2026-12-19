<?php
/**
 * administrator/make_admin.php — command line only: give (or take away) admin rights.
 *   php administrator/make_admin.php you@example.com          → make admin
 *   php administrator/make_admin.php you@example.com --remove → back to a normal user
 * Use it once to create the first admin; after that admins can change roles from the Users page.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$_SERVER['REQUEST_METHOD'] = 'GET';
require __DIR__ . '/../config.php';

$email = strtolower(trim((string)($argv[1] ?? '')));
if ($email === '') {
    fwrite(STDERR, "Usage: php administrator/make_admin.php email [--remove]\n");
    exit(1);
}
$role = in_array('--remove', $argv, true) ? 'user' : 'admin';
$user = $db->execute_query('SELECT id, name FROM users WHERE email = ?', [$email])->fetch_assoc();
if (!$user) {
    fwrite(STDERR, "No user with email $email\n");
    exit(1);
}
$db->execute_query('UPDATE users SET role = ? WHERE id = ?', [$role, $user['id']]);
echo "{$user['name']} <$email> is now: $role\n";
