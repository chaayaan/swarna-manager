<?php
/**
 * POST api/auth/resend_otp.php — {email, purpose: "register" | "reset"} → a fresh code (older codes stop working).
 * Rate limited: 60 s between codes, 5 per hour per email, 20 per hour per IP → 429 with retry_after.
 */
require __DIR__ . '/../core/bootstrap.php';
require __DIR__ . '/../core/otp.php';
allow('POST');

$email   = in_email();
$purpose = in_str('purpose');
if (!in_array($purpose, OTP_PURPOSES, true)) fail_validation(['purpose must be "register" or "reset".']);

$r = $purpose === 'reset' ? otp_start_reset($email) : otp_resend_register($email);
if (!$r['ok']) otp_fail($r);

respond(otp_sent_out($r, $purpose), 'A new code has been sent to your email.');
