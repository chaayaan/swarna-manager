<?php
/**
 * otp_form.php — shared "enter the code" screen for verify_otp.php and verify_reset_otp.php.
 * Expects $otpView = [title, sub, email, error, wait (seconds until resend), purpose, action, back_url, back_text].
 * The page only ever shows the email address — the code exists only on the server and in the user's inbox.
 */
if (!isset($otpView)) exit;
$v = $otpView;
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#F2675A">
    <title><?= e($v['title']) ?> · <?= e(APP_NAME) ?></title>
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
        <div class="auth-logo"><i class="bi <?= $v['purpose'] === 'reset' ? 'bi-key' : 'bi-envelope-check' ?>"></i></div>
        <h1><?= e($v['title']) ?></h1>
        <p><?= e($v['sub']) ?></p>
    </div>
    <div class="auth-card">
        <p class="otp-sent">We sent a <?= OTP_LENGTH ?>-digit code to<br><b><?= e($v['email']) ?></b></p>
        <?php if ($v['error']): ?><div class="alert alert-error"><?= e($v['error']) ?></div><?php endif; ?>

        <form method="post" action="<?= e($v['action']) ?>" id="otpForm" autocomplete="off">
            <?= csrf_field() ?>
            <div class="field">
                <label>Verification code</label>
                <input type="text" name="otp" class="otp-input" maxlength="<?= OTP_LENGTH ?>" required autofocus
                       inputmode="numeric" pattern="[0-9]*" autocomplete="one-time-code" placeholder="••••••">
            </div>
            <p class="otp-hint">The code expires in <?= OTP_TTL_MIN ?> minutes. Check your spam folder if you can't find it.</p>
            <button class="btn" type="submit" id="otpBtn"><i class="bi bi-shield-check"></i> Verify</button>
        </form>

        <form method="post" action="resend_otp.php" class="otp-resend">
            <?= csrf_field() ?>
            <input type="hidden" name="purpose" value="<?= e($v['purpose']) ?>">
            <span>Didn't get it?</span>
            <button type="submit" class="link-btn" id="resendBtn" data-wait="<?= (int)$v['wait'] ?>">Resend code</button>
        </form>

        <div class="auth-foot"><a href="<?= e($v['back_url']) ?>"><?= e($v['back_text']) ?></a></div>
    </div>
</div>
<script>
    // Digits only; submit by itself once all digits are typed.
    const otp = document.querySelector('.otp-input'), form = document.getElementById('otpForm');
    otp.addEventListener('input', () => {
        otp.value = otp.value.replace(/\D/g, '');
        if (otp.value.length === <?= OTP_LENGTH ?>) form.requestSubmit();
    });
    form.addEventListener('submit', () => {
        const b = document.getElementById('otpBtn');
        b.disabled = true; b.innerHTML = '<i class="bi bi-hourglass-split"></i> Checking…';
    });

    // Resend cooldown — display only, the server enforces it too.
    const rb = document.getElementById('resendBtn');
    let wait = parseInt(rb.dataset.wait, 10) || 0;
    const tick = () => {
        rb.disabled = wait > 0;
        rb.textContent = wait > 0 ? 'Resend in ' + wait + 's' : 'Resend code';
        if (wait-- > 0) setTimeout(tick, 1000);
    };
    tick();
</script>
</body>
</html>
