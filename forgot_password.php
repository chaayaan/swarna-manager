<?php
/** Forgot password step 1: email → a reset code is sent (same answer whether or not the account exists). */
require 'config.php';
require 'otp_helper.php';

if (!empty($_SESSION['uid'])) redirect('dashboard.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(post_str('email'));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email.';
    } else {
        $r = otp_start_reset($email);
        if ($r['ok'] || $r['code'] === 'OTP_COOLDOWN') {
            unset($_SESSION['reset_token']);
            $_SESSION['otp_reset_email'] = $email;
            flash($r['ok'] ? 'If an account exists for this email, a code is on its way.' : $r['message'], $r['ok'] ? 'success' : 'info');
            redirect('verify_reset_otp.php');
        }
        $error = $r['message'];
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#F2675A">
    <title>Forgot password · <?= e(APP_NAME) ?></title>
    <link rel="icon" href="favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32.png">
    <link rel="icon" type="image/png" sizes="192x192" href="assets/icon-192.png">
    <link rel="apple-touch-icon" href="assets/apple-touch-icon.png">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="style.css">
    <script src="app.js" defer></script>
</head>
<body>
<div class="auth">
    <?= show_flash() ?>
    <div class="auth-top">
        <div class="auth-logo"><i class="bi bi-key"></i></div>
        <h1>Forgot password?</h1>
        <p>We'll email you a <?= OTP_LENGTH ?>-digit code to reset it</p>
    </div>
    <div class="auth-card">
        <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
        <form method="post">
            <?= csrf_field() ?>
            <div class="field">
                <label>Email</label>
                <input type="email" name="email" value="<?= e(old('email', $_SESSION['otp_reset_email'] ?? '')) ?>" required autofocus autocomplete="email" inputmode="email">
            </div>
            <button class="btn" type="submit"><i class="bi bi-send"></i> Send reset code</button>
        </form>
        <div class="auth-foot">Remembered it? <a href="login.php">Back to log in</a></div>
    </div>
</div>
</body>
</html>
