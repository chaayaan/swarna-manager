<?php
/** POST api/profile_password.php — {current, new, confirm}. Logs out every other device. */
require __DIR__ . '/core/bootstrap.php';
allow('POST', 'PUT');
$user = require_user();
$uid  = (int)$user['id'];

$current = in_raw('current');
$new     = in_raw('new');
$confirm = in_raw('confirm');

$errors = [];
$hash = (string)$db->execute_query('SELECT password FROM users WHERE id = ?', [$uid])->fetch_column();
if (!password_verify($current, $hash)) $errors[] = 'Current password is wrong.';
if (strlen($new) < 6) $errors[] = 'New password must be at least 6 characters.';
if ($new !== $confirm) $errors[] = 'New passwords do not match.';
if ($errors) fail_validation($errors);

$db->execute_query('UPDATE users SET password = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $uid]);
$db->execute_query('DELETE FROM api_tokens WHERE user_id = ? AND id <> ?', [$uid, API_TOKEN_ID]);
respond(null, 'Password changed. Other devices have been logged out.');
