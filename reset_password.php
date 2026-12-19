<?php
/** Forgot password step 3: choose a new password. Logs out every phone (API tokens). */
require 'config.php';
require 'otp_helper.php';

if (!empty($_SESSION['uid'])) redirect('dashboard.php');

$email = (string)($_SESSION['otp_reset_email'] ?? '');
$token = (string)($_SESSION['reset_token'] ?? '');
if ($email === '' || $token === '') redirect('forgot_password.php');

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pass    = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm'] ?? '');
    if (strlen($pass) < 6) $errors[] = 'Password must be at least 6 characters.';
    if ($pass !== $confirm) $errors[] = 'Passwords do not match.';

    if (!$errors) {
        $r = otp_reset_password($email, $token, $pass);
        unset($_SESSION['reset_token']);
        if ($r['ok']) {
            unset($_SESSION['otp_reset_email'], $_SESSION['login_fails']);
            flash('Password changed. Please log in with your new password.');
            redirect('login.php');
        }
        flash($r['message'], 'error');
        redirect('forgot_password.php');
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#F2675A">
    <title>New password · <?= e(APP_NAME) ?></title>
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
        <div class="auth-logo"><i class="bi bi-shield-lock"></i></div>
        <h1>Set a new password</h1>
        <p><?= e($email) ?></p>
    </div>
    <div class="auth-card">
        <?php if ($errors): ?>
            <div class="alert alert-error"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>
        <form method="post">
            <?= csrf_field() ?>
            <div class="field">
                <label>New password <span class="req">*</span></label>
                <div class="pw-wrap">
                    <input type="password" name="password" required minlength="6" autofocus autocomplete="new-password">
                    <button type="button" class="icon-btn" data-toggle-pw><i class="bi bi-eye"></i></button>
                </div>
            </div>
            <div class="field">
                <label>Confirm new password <span class="req">*</span></label>
                <input type="password" name="confirm" required minlength="6" autocomplete="new-password">
            </div>
            <p class="otp-hint">You'll be logged out on every phone after the change.</p>
            <button class="btn" type="submit"><i class="bi bi-check2-circle"></i> Save new password</button>
        </form>
        <div class="auth-foot"><a href="login.php">Cancel</a></div>
    </div>
</div>
</body>
</html>
