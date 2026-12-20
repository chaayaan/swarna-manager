<?php
require 'config.php';

if (!empty($_SESSION['uid'])) redirect('dashboard.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(post_str('email'));
    $pass  = (string)($_POST['password'] ?? '');

    // Simple brute-force slow-down per session
    $_SESSION['login_fails'] ??= 0;
    if ($_SESSION['login_fails'] >= 5) sleep(2);

    $user = $db->execute_query('SELECT id, name, email, password, role FROM users WHERE email = ?', [$email])->fetch_assoc();

    if (!$user || !password_verify($pass, $user['password'])) {
        $_SESSION['login_fails']++;
        log_login($db, $email, 'failed', $user ? (int)$user['id'] : null, $user ? 'wrong_password' : 'unknown_email');
        $error = 'Wrong email or password.';
    } else {
        if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
            $db->execute_query('UPDATE users SET password = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $user['id']]);
        }
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$user['id'];
        $_SESSION['role'] = $user['role'];
        unset($_SESSION['login_fails']);
        log_login($db, $email, 'success', (int)$user['id']);
        redirect(get_shop((int)$user['id']) ? 'dashboard.php' : 'shop.php');
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#F2675A">
    <title>Log in · <?= e(APP_NAME) ?></title>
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
        <h1><?= e(APP_NAME) ?></h1>
        <p>Welcome back! Log in to your shop</p>
    </div>
    <div class="auth-card">
        <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
        <form method="post">
            <?= csrf_field() ?>
            <div class="field">
                <label>Email</label>
                <input type="email" name="email" value="<?= e(old('email')) ?>" required autocomplete="email" inputmode="email">
            </div>
            <div class="field">
                <label>Password</label>
                <div class="pw-wrap">
                    <input type="password" name="password" required autocomplete="current-password">
                    <button type="button" class="icon-btn" data-toggle-pw><i class="bi bi-eye"></i></button>
                </div>
            </div>
            <div class="auth-forgot"><a href="forgot_password.php">Forgot password?</a></div>
            <button class="btn" type="submit"><i class="bi bi-box-arrow-in-right"></i> Log in</button>
        </form>
        <div class="auth-foot">New here? <a href="register.php">Create an account</a></div>
    </div>
</div>
</body>
</html>
