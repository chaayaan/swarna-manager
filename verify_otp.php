<?php
/** Registration step 2: enter the emailed code → the account is created and logged in. */
require 'config.php';
require 'otp_helper.php';

if (!empty($_SESSION['uid'])) redirect('dashboard.php');

$email = (string)($_SESSION['otp_reg_email'] ?? '');
if ($email === '') redirect('register.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $r = otp_complete_register($email, post_str('otp'));
    if ($r['ok']) {
        unset($_SESSION['otp_reg_email']);
        session_regenerate_id(true);
        $_SESSION['uid'] = $r['user_id'];
        log_login($db, $email, 'success', (int)$r['user_id'], 'registered');
        flash('Email verified. Welcome, ' . $r['name'] . '! Now set up your shop.');
        redirect('shop.php');
    }
    if ($r['code'] === 'EMAIL_TAKEN' || $r['code'] === 'OTP_NOT_FOUND') {
        unset($_SESSION['otp_reg_email']);
        flash($r['message'], 'error');
        redirect($r['code'] === 'EMAIL_TAKEN' ? 'login.php' : 'register.php');
    }
    $error = $r['message'];
}

$otpView = [
    'title'     => 'Verify your email',
    'sub'       => 'One last step to create your account',
    'email'     => $email,
    'error'     => $error,
    'wait'      => otp_resend_wait($email, 'register'),
    'purpose'   => 'register',
    'action'    => 'verify_otp.php',
    'back_url'  => 'register.php',
    'back_text' => 'Wrong email? Register again',
];
require 'otp_form.php';
