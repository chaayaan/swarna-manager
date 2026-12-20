<?php
require 'config.php';

if (!empty($_SESSION['uid'])) redirect('dashboard.php');

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name    = post_str('name');
    $email   = strtolower(post_str('email'));
    $phone   = post_str('phone');
    $pass    = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm'] ?? '');

    if ($name === '') $errors[] = 'Name is required.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email.';
    if ($phone !== '' && !preg_match('/^\+?[0-9]{10,15}$/', $phone)) $errors[] = 'Enter a valid phone number.';
    if (strlen($pass) < 6) $errors[] = 'Password must be at least 6 characters.';
    if ($pass !== $confirm) $errors[] = 'Passwords do not match.';

    if (!$errors && $db->execute_query('SELECT 1 FROM users WHERE email = ?', [$email])->fetch_row()) {
        $errors[] = 'This email is already registered. Please log in.';
    }

    // The account is created only after the email code is verified (verify_otp.php).
    if (!$errors) {
        require 'otp_helper.php';
        $r = otp_start_register($name, $email, $phone, $pass);
        if ($r['ok'] || $r['code'] === 'OTP_COOLDOWN') {
            $_SESSION['otp_reg_email'] = $email;
            if (!$r['ok']) flash($r['message'], 'info');
            redirect('verify_otp.php');
        }
        $errors[] = $r['message'];
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#F2675A">
    <title>Create account · <?= e(APP_NAME) ?></title>
    <link rel="icon" href="favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32.png">
    <link rel="icon" type="image/png" sizes="192x192" href="assets/icon-192.png">
    <link rel="apple-touch-icon" href="assets/apple-touch-icon.png">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="style.css?v=<?= @filemtime(__DIR__ . '/style.css') ?>">
    <script src="app.js?v=<?= @filemtime(__DIR__ . '/app.js') ?>" defer></script>
</head>
<body>
<div class="auth">
    <?= show_flash() ?>
    <div class="auth-top">
        <div class="auth-logo"><img src="assets/logo.png" alt="<?= e(APP_NAME) ?>"></div>
        <h1>Create account</h1>
        <p>Manage your jewellery shop from your phone</p>
    </div>
    <div class="auth-card">
        <?php if ($errors): ?>
            <div class="alert alert-error"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>
        <form method="post" autocomplete="on">
            <?= csrf_field() ?>
            <div class="field">
                <label>Full name <span class="req">*</span></label>
                <input type="text" name="name" value="<?= e(old('name')) ?>" required autocomplete="name">
            </div>
            <div class="field">
                <label>Email <span class="req">*</span></label>
                <input type="email" name="email" value="<?= e(old('email')) ?>" required autocomplete="email" inputmode="email">
            </div>
            <div class="field">
                <label>Phone</label>
                <input type="tel" name="phone" value="<?= e(old('phone')) ?>" autocomplete="tel" inputmode="tel" placeholder="01XXXXXXXXX">
            </div>
            <div class="field">
                <label>Password <span class="req">*</span></label>
                <div class="pw-wrap">
                    <input type="password" name="password" required minlength="6" autocomplete="new-password">
                    <button type="button" class="icon-btn" data-toggle-pw><i class="bi bi-eye"></i></button>
                </div>
            </div>
            <div class="field">
                <label>Confirm password <span class="req">*</span></label>
                <input type="password" name="confirm" required minlength="6" autocomplete="new-password">
            </div>
            <button class="btn" type="submit"><i class="bi bi-envelope-check"></i> Continue — verify email</button>
        </form>
        <div class="auth-foot">Already have an account? <a href="login.php">Log in</a></div>
    </div>
</div>
</body>
</html>
