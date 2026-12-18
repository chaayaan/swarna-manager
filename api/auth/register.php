<?php
/** POST api/auth/register.php — direct registration (same rules as register.php); returns a token. */
require __DIR__ . '/../core/bootstrap.php';
allow('POST');

$name    = in_str('name');
$email   = strtolower(in_str('email'));
$phone   = in_str('phone');
$pass    = in_raw('password');
$confirm = has_in('confirm') ? in_raw('confirm') : in_raw('password_confirmation');

$errors = [];
if ($name === '') $errors[] = 'Name is required.';
if (mb_strlen($name) > 100) $errors[] = 'Name is too long.';
if ($email === '' || !valid_email($email)) $errors[] = 'Enter a valid email.';
if (!valid_phone($phone)) $errors[] = 'Enter a valid phone number.';
if (strlen($pass) < 6) $errors[] = 'Password must be at least 6 characters.';
if ($pass !== $confirm) $errors[] = 'Passwords do not match.';

if (!$errors && $db->execute_query('SELECT 1 FROM users WHERE email = ?', [$email])->fetch_row()) {
    fail('This email is already registered. Please log in.', 409, [], 'EMAIL_TAKEN');
}
if ($errors) fail_validation($errors);

$db->execute_query(
    'INSERT INTO users (name, email, phone, password) VALUES (?, ?, ?, ?)',
    [$name, $email, $phone ?: null, password_hash($pass, PASSWORD_DEFAULT)]
);
$uid = (int)$db->insert_id;

respond(
    issue_token($uid, in_str('device_name')) + ['user' => user_out(fetch_user($uid)), 'shop' => null, 'has_shop' => false],
    "Welcome, $name! Now set up your shop.",
    201
);
