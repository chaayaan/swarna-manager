<?php
/**
 * resend_otp.php — POST only (CSRF checked by config.php). Sends a fresh code for the flow in progress.
 * purpose=register → verify_otp.php, purpose=reset → verify_reset_otp.php.
 * Rate limits (60 s cooldown, 5 codes/hour per email, 20/hour per IP) are enforced in otp_helper.php.
 */
require 'config.php';
require 'otp_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('login.php');

$purpose = post_str('purpose') === 'reset' ? 'reset' : 'register';
$email   = (string)($_SESSION[$purpose === 'reset' ? 'otp_reset_email' : 'otp_reg_email'] ?? '');
$back    = $purpose === 'reset' ? 'verify_reset_otp.php' : 'verify_otp.php';

if ($email === '') redirect($purpose === 'reset' ? 'forgot_password.php' : 'register.php');

$r = $purpose === 'reset' ? otp_start_reset($email) : otp_resend_register($email);

if ($r['ok']) {
    flash('A new code has been sent to your email.');
} elseif ($r['code'] === 'EMAIL_TAKEN' || $r['code'] === 'OTP_NOT_FOUND') {
    unset($_SESSION['otp_reg_email']);
    flash($r['message'], 'error');
    redirect($r['code'] === 'EMAIL_TAKEN' ? 'login.php' : 'register.php');
} else {
    flash($r['message'], 'error');
}
redirect($back);
