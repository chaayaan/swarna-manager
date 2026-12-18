<?php
/**
 * POST api/auth/forgot_password.php — {email} → a reset code is emailed.
 * Same answer whether or not the email has an account (so nobody can probe for accounts).
 */
require __DIR__ . '/../core/bootstrap.php';
require __DIR__ . '/../core/otp.php';
allow('POST');

$r = otp_start_reset(in_email());
if (!$r['ok']) otp_fail($r);

respond(otp_sent_out($r, 'reset'), 'If an account exists for this email, a code is on its way.');
