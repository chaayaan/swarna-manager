<?php
/** POST api/auth/verify_reset_otp.php — {email, otp} → {reset_token, expires_in}. Use the token in auth/reset_password.php. */
require __DIR__ . '/../core/bootstrap.php';
require __DIR__ . '/../core/otp.php';
allow('POST');

$r = otp_verify_reset(in_email(), in_str('otp'));
if (!$r['ok']) otp_fail($r);

respond(['reset_token' => $r['reset_token'], 'expires_in' => $r['expires_in']], 'Code verified. Choose a new password.');
