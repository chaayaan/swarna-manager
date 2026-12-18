<?php
/**
 * api/core/otp.php — email OTP for the API. All rules live in ../../otp_helper.php (shared with the web pages).
 * The code is generated, stored (hashed) and checked on the server only — no response ever contains it.
 */
require_once APP_ROOT . '/otp_helper.php';

/** Stop with the helper's error. 429 / 503 also get a Retry-After header and "retry_after" (seconds) in the body. */
function otp_fail(array $r): never
{
    $extra = [];
    if (($r['retry_after'] ?? 0) > 0) {
        header('Retry-After: ' . (int)$r['retry_after']);
        $extra['retry_after'] = (int)$r['retry_after'];
    }
    fail($r['message'], (int)$r['http'], [], $r['code'], $extra);
}

/** What the app needs to show the "enter code" screen. */
function otp_sent_out(array $r, string $purpose): array
{
    return [
        'email'      => $r['email'],
        'purpose'    => $purpose,
        'otp_length' => OTP_LENGTH,
        'expires_in' => $r['expires_in'],
        'resend_in'  => $r['resend_in'],
    ];
}

/** Email from the body (lower-case), or 422. */
function in_email(): string
{
    $email = strtolower(in_str('email'));
    if ($email === '' || !valid_email($email)) fail_validation(['Enter a valid email.']);
    return $email;
}
