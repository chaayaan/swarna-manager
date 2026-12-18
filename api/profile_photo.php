<?php
/**
 * api/profile_photo.php
 *   POST   (multipart/form-data, file field "photo": JPG/PNG/WEBP, max 3 MB) → replace the photo
 *   DELETE → remove the photo
 */
require __DIR__ . '/core/bootstrap.php';
$method = allow('POST', 'DELETE');
$user = require_user();
$uid  = (int)$user['id'];

if ($method === 'DELETE') {
    delete_upload($user['profile_image'] ?? null);
    $db->execute_query('UPDATE users SET profile_image = NULL WHERE id = ?', [$uid]);
    respond(['user' => user_out(fetch_user($uid))], 'Profile photo removed.');
}

$errors = [];
$path = save_image('photo', 'uploads/profile', 'u' . $uid . '_', 3 * 1024 * 1024, 'Photo', $errors);
if ($errors) fail_validation($errors);
if (!$path) fail_validation(['Choose a photo first.']);

delete_upload($user['profile_image'] ?? null);
$db->execute_query('UPDATE users SET profile_image = ? WHERE id = ?', [$path, $uid]);
respond(['user' => user_out(fetch_user($uid))], 'Profile photo updated.');
