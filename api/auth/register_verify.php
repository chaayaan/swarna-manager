<?php
/** POST api/auth/register_verify.php — registration step 2: email + code → account created, logged in (token). */
require __DIR__ . '/../core/bootstrap.php';
require __DIR__ . '/../core/otp.php';
allow('POST');

$email = in_email();
$r = otp_complete_register($email, in_str('otp'));
if (!$r['ok']) otp_fail($r);
log_login($db, $email, 'success', (int)$r['user_id'], 'registered', 'api');

respond(
    issue_token($r['user_id'], in_str('device_name')) + ['user' => user_out(fetch_user($r['user_id'])), 'shop' => null, 'has_shop' => false],
    "Email verified. Welcome, {$r['name']}! Now set up your shop.",
    201
);
