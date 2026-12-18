<?php
/**
 * POST api/auth/reset_password.php — {email, reset_token, password, confirm} → password changed.
 * Every device is logged out; the app should go to the login screen.
 */
require __DIR__ . '/../core/bootstrap.php';
require __DIR__ . '/../core/otp.php';
allow('POST');

$email   = in_email();
$pass    = in_raw('password');
$confirm = has_in('confirm') ? in_raw('confirm') : in_raw('password_confirmation');

$errors = [];
if (strlen($pass) < 6) $errors[] = 'Password must be at least 6 characters.';
if ($pass !== $confirm) $errors[] = 'Passwords do not match.';
if ($errors) fail_validation($errors);

$r = otp_reset_password($email, in_str('reset_token'), $pass);
if (!$r['ok']) otp_fail($r);

respond(null, 'Password changed. Please log in with your new password.');
