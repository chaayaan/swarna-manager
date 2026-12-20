<?php
/** administrator/login.php — admin sign-in. Only role = 'admin' gets in; every attempt is written to login_logs (channel "admin"). */
require __DIR__ . '/_init.php';

const ADMIN_MAX_FAILS  = 5;   // failed admin logins per IP ...
const ADMIN_WINDOW_MIN = 15;  // ... within this many minutes → blocked

$current = null;
if (!empty($_SESSION['uid'])) {
    $current = $db->execute_query('SELECT name, email, role FROM users WHERE id = ?', [$_SESSION['uid']])->fetch_assoc();
    if ($current && $current['role'] === 'admin') redirect('index.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(post_str('email'));
    $pass  = (string)($_POST['password'] ?? '');
    $ip    = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);

    $fails = (int)$db->execute_query(
        "SELECT COUNT(*) FROM login_logs WHERE channel = 'admin' AND status = 'failed' AND ip = ? AND created_at > NOW() - INTERVAL ? MINUTE",
        [$ip, ADMIN_WINDOW_MIN]
    )->fetch_column();

    if ($fails >= ADMIN_MAX_FAILS) {
        log_login($db, $email, 'blocked', null, 'too_many_attempts', 'admin');
        $error = 'Too many failed attempts. Try again in ' . ADMIN_WINDOW_MIN . ' minutes.';
    } else {
        $user = $email === '' ? null : $db->execute_query('SELECT id, password, role FROM users WHERE email = ?', [$email])->fetch_assoc();
        if (!$user || !password_verify($pass, $user['password'])) {
            log_login($db, $email, 'failed', $user ? (int)$user['id'] : null, $user ? 'wrong_password' : 'unknown_email', 'admin');
            $error = 'Wrong email or password.';
        } elseif ($user['role'] !== 'admin') {
            log_login($db, $email, 'failed', (int)$user['id'], 'not_admin', 'admin');
            $error = 'This account is not an administrator.';
        } else {
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)$user['id'];
            $_SESSION['role'] = 'admin';
            log_login($db, $email, 'success', (int)$user['id'], null, 'admin');
            redirect('index.php');
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#F2675A">
    <meta name="robots" content="noindex, nofollow">
    <title>Admin login · <?= e(APP_NAME) ?></title>
    <link rel="icon" href="../favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="../assets/favicon-32.png">
    <link rel="icon" type="image/png" sizes="192x192" href="../assets/icon-192.png">
    <link rel="apple-touch-icon" href="../assets/apple-touch-icon.png">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
    <link rel="stylesheet" href="admin.css?v=<?= @filemtime(__DIR__ . '/admin.css') ?>">
    <script src="../app.js?v=<?= @filemtime(__DIR__ . '/../app.js') ?>" defer></script>
</head>
<body>
<div class="auth">
    <?= show_flash() ?>
    <div class="auth-top">
        <div class="auth-logo"><img src="../assets/logo.png" alt="<?= e(APP_NAME) ?>"></div>
        <h1>Admin panel</h1>
        <p><?= e(APP_NAME) ?> · administrators only</p>
    </div>
    <div class="auth-card">
        <?php if ($current): ?>
            <div class="lock-note"><i class="bi bi-info-circle"></i> Signed in as <?= e($current['email']) ?>, which is not an admin account.</div>
        <?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
        <form method="post" autocomplete="on">
            <?= csrf_field() ?>
            <div class="field">
                <label>Email</label>
                <input type="email" name="email" value="<?= e(old('email')) ?>" required autofocus autocomplete="username">
            </div>
            <div class="field">
                <label>Password</label>
                <div class="pw-wrap">
                    <input type="password" name="password" required autocomplete="current-password">
                    <button type="button" class="icon-btn" data-toggle-pw aria-label="Show password"><i class="bi bi-eye"></i></button>
                </div>
            </div>
            <button class="btn" type="submit"><i class="bi bi-shield-lock"></i> Log in</button>
        </form>
        <div class="auth-foot"><a href="../login.php">Back to the shop app</a></div>
    </div>
</div>
</body>
</html>
