<?php
/** Forgot password step 2: enter the emailed code → allowed to choose a new password (reset_password.php). */
require 'config.php';
require 'otp_helper.php';

if (!empty($_SESSION['uid'])) redirect('dashboard.php');

$email = (string)($_SESSION['otp_reset_email'] ?? '');
if ($email === '') redirect('forgot_password.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $r = otp_verify_reset($email, post_str('otp'));
    if ($r['ok']) {
        $_SESSION['reset_token'] = $r['reset_token'];   // server-side session only
        redirect('reset_password.php');
    }
    $error = $r['message'];
}

$otpView = [
    'title'     => 'Enter reset code',
    'sub'       => 'Check your email for the code',
    'email'     => $email,
    'error'     => $error,
    'wait'      => otp_resend_wait($email, 'reset'),
    'purpose'   => 'reset',
    'action'    => 'verify_reset_otp.php',
    'back_url'  => 'forgot_password.php',
    'back_text' => 'Use a different email',
];
require 'otp_form.php';
