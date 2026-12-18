<?php
/**
 * POST api/auth/register.php — registration step 1: check the form, email a 6-digit code.
 * No account and no token yet: send the code to auth/register_verify.php to finish.
 */
require __DIR__ . '/../core/bootstrap.php';
require __DIR__ . '/../core/otp.php';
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

$r = otp_start_register($name, $email, $phone, $pass);
if (!$r['ok']) otp_fail($r);

respond(otp_sent_out($r, 'register'), "We sent a {$r['otp_length']}-digit code to $email.");
