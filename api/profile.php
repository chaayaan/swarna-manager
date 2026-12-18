<?php
/**
 * api/profile.php — same as profile.php (details part)
 *   GET          → user, shop, document count
 *   POST | PUT   → update name, phone, address (keys you leave out stay unchanged)
 */
require __DIR__ . '/core/bootstrap.php';
$method = allow('GET', 'POST', 'PUT', 'PATCH');
$user = require_user();
$uid  = (int)$user['id'];

if ($method !== 'GET') {
    $name    = in_or('name', $user['name']);
    $phone   = in_or('phone', $user['phone']);
    $address = in_or('address', $user['address']);

    $errors = [];
    if ($name === '') $errors[] = 'Name is required.';
    if (mb_strlen($name) > 100) $errors[] = 'Name is too long.';
    if (!valid_phone($phone)) $errors[] = 'Enter a valid phone number.';
    if (mb_strlen($address) > 255) $errors[] = 'Address is too long.';
    if ($errors) fail_validation($errors);

    $db->execute_query('UPDATE users SET name = ?, phone = ?, address = ? WHERE id = ?', [$name, $phone ?: null, $address ?: null, $uid]);
    $user = fetch_user($uid);
}

$shop = get_shop($uid);
respond([
    'user'      => user_out($user),
    'shop'      => shop_out($shop),
    'has_shop'  => $shop !== null,
    'documents' => (int)$db->execute_query('SELECT COUNT(*) FROM user_documents WHERE user_id = ? AND deleted_at IS NULL', [$uid])->fetch_column(),
], $method === 'GET' ? '' : 'Profile updated.');
