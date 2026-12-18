<?php
// ============================================================
//  Swarna Manager — mailer.php
//  Raw SMTP sender (SSL port 465 or STARTTLS 587, no library needed)
//  Same layout as facultyreview/mailer.php.
//  Settings live in mail_config.php (git-ignored) — see mail_config.example.php
// ============================================================

if (is_file(__DIR__ . '/mail_config.php')) {
    require_once __DIR__ . '/mail_config.php';
}
defined('SMTP_HOST')      || define('SMTP_HOST', 'smtp.gmail.com');
defined('SMTP_PORT')      || define('SMTP_PORT', 465);
defined('SMTP_USER')      || define('SMTP_USER', '');
defined('SMTP_PASS')      || define('SMTP_PASS', '');
defined('MAIL_FROM')      || define('MAIL_FROM', '');
defined('MAIL_FROM_NAME') || define('MAIL_FROM_NAME', 'Swarna Manager');
defined('MAIL_DEV_LOG')   || define('MAIL_DEV_LOG', false);
defined('SMTP_VERIFY_SSL') || define('SMTP_VERIFY_SSL', true);  // false = accept the host's self-signed / mismatched certificate
defined('MAIL_TEST_KEY')  || define('MAIL_TEST_KEY', '');       // set it to use mail_test.php (empty = test page off)

// ---- Low-level SMTP helpers ----

/** mail_test.php sets $GLOBALS['smtp_trace'] = [] to get the whole SMTP conversation (credentials hidden). */
function smtp_trace(string $line): void
{
    if (isset($GLOBALS['smtp_trace']) && is_array($GLOBALS['smtp_trace'])) $GLOBALS['smtp_trace'][] = $line;
}

/** Send one command (or none, to read a reply) and check the reply code. $mask hides credentials. */
function smtp_cmd($socket, string $cmd, string $expect, bool $mask = false): bool
{
    if ($cmd !== '') {
        fwrite($socket, $cmd . "\r\n");
        smtp_trace('>> ' . ($mask ? '(hidden)' : $cmd));
    }
    $res = '';
    while (($line = fgets($socket, 515)) !== false) {
        $res .= $line;
        if (substr($line, 3, 1) === ' ') break;
    }
    smtp_trace('<< ' . ($res === '' ? '(no reply: timed out or connection closed)' : trim($res)));
    if (strncmp($res, $expect, 3) !== 0) {
        $shown = $mask ? '(credentials)' : ($cmd === '' ? '(reply)' : $cmd);
        error_log("Swarna mailer — SMTP error on {$shown}: " . ($res === '' ? 'no reply' : trim($res)));
        return false;
    }
    return true;
}

function smtp_send(string $to, string $subject, string $htmlBody): bool
{
    $from = MAIL_FROM !== '' ? MAIL_FROM : SMTP_USER;
    $port = (int)SMTP_PORT;   // works whether the config says 465 or '465'

    if (MAIL_DEV_LOG) {
        error_log("Swarna mailer — DEV LOG (not sent) to {$to}: {$subject}");
        smtp_trace('!! MAIL_DEV_LOG is true: nothing is sent. Set it to false on the server.');
        return true;
    }
    if (SMTP_USER === '' || SMTP_PASS === '') {
        error_log('Swarna mailer — SMTP is not configured (mail_config.php).');
        smtp_trace('!! SMTP_USER / SMTP_PASS are empty in mail_config.php');
        return false;
    }

    $ctx = stream_context_create(['ssl' => [
        'verify_peer'       => SMTP_VERIFY_SSL,
        'verify_peer_name'  => SMTP_VERIFY_SSL,
        'allow_self_signed' => !SMTP_VERIFY_SSL,
        'peer_name'         => SMTP_HOST,
    ]]);
    $remote = ($port === 465 ? 'ssl://' : 'tcp://') . SMTP_HOST . ':' . $port;
    smtp_trace("-- connecting to {$remote}");
    error_clear_last();
    $socket = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$socket) {
        $why = trim("$errstr ($errno)") . (($m = error_get_last()['message'] ?? '') !== '' ? ' | ' . $m : '');
        error_log("Swarna mailer — connection failed: $why");
        smtp_trace("!! connection failed: $why");
        return false;
    }
    stream_set_timeout($socket, 15);
    $helo = preg_replace('/[^A-Za-z0-9.-]/', '', (string)($_SERVER['SERVER_NAME'] ?? '')) ?: (gethostname() ?: 'localhost');

    try {
        if (!smtp_cmd($socket, '', '220')) return false;               // server greeting
        if (!smtp_cmd($socket, 'EHLO ' . $helo, '250')) return false;
        if ($port !== 465) {                                            // 587 / 25: upgrade to TLS
            if (!smtp_cmd($socket, 'STARTTLS', '220')) return false;
            error_clear_last();
            if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                $why = error_get_last()['message'] ?? 'TLS handshake failed';
                error_log("Swarna mailer — STARTTLS failed: $why");
                smtp_trace("!! STARTTLS failed: $why");
                return false;
            }
            if (!smtp_cmd($socket, 'EHLO ' . $helo, '250')) return false;
        }
        if (!smtp_cmd($socket, 'AUTH LOGIN', '334')) return false;
        if (!smtp_cmd($socket, base64_encode(SMTP_USER), '334', true)) return false;
        if (!smtp_cmd($socket, base64_encode(SMTP_PASS), '235', true)) return false;
        if (!smtp_cmd($socket, "MAIL FROM:<{$from}>", '250')) return false;
        if (!smtp_cmd($socket, "RCPT TO:<{$to}>", '250')) return false;
        if (!smtp_cmd($socket, 'DATA', '354')) return false;

        $headers  = 'From: =?UTF-8?B?' . base64_encode(MAIL_FROM_NAME) . "?= <{$from}>\r\n";
        $headers .= "To: <{$to}>\r\n";
        $headers .= 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\n";
        $headers .= 'Date: ' . date('r') . "\r\n";
        $headers .= "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
        $headers .= "Content-Transfer-Encoding: base64\r\n";
        $headers .= "X-Mailer: SwarnaManager/1.0\r\n";

        fwrite($socket, $headers . "\r\n" . chunk_split(base64_encode($htmlBody)) . "\r\n.\r\n");
        smtp_trace('>> (message)');
        if (!smtp_cmd($socket, '', '250')) return false;

        smtp_cmd($socket, 'QUIT', '221');
        return true;
    } finally {
        fclose($socket);
    }
}

// ============================================================
//  send_otp_email()
//  $purpose: 'register' (verify email) or 'reset' (forgot password)
//  Called by: otp_helper.php → otp_issue()
// ============================================================
function send_otp_email(string $toEmail, string $toName, string $otp, string $purpose, int $ttlMinutes): bool
{
    $app   = htmlspecialchars(MAIL_FROM_NAME, ENT_QUOTES, 'UTF-8');
    $name  = htmlspecialchars($toName !== '' ? $toName : 'there', ENT_QUOTES, 'UTF-8');
    $code  = htmlspecialchars($otp, ENT_QUOTES, 'UTF-8');
    $reset = $purpose === 'reset';

    $subject =($reset ? 'Password reset code' : 'Email verification code') . ' — ' . MAIL_FROM_NAME;
    $title   = $reset ? 'Reset your password' : 'Verify your email';
    $intro   = $reset
        ? 'use the code below to reset your ' . $app . ' password.'
        : 'use the code below to verify your email and activate your ' . $app . ' account.';
    $ignore  = $reset
        ? 'If you did not ask to reset your password, you can safely ignore this email — your password stays the same.'
        : 'If you did not create a ' . $app . ' account, you can safely ignore this email.';
    $icon    = $reset ? '&#128273;' : '&#128231;';

    $html = '<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>' . $title . '</title>
</head>
<body style="margin:0;padding:0;background:#F5F6FA;font-family:Arial,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#F5F6FA;padding:32px 16px;">
<tr><td align="center">
<table width="520" cellpadding="0" cellspacing="0" style="max-width:520px;width:100%;">

  <!-- HEADER -->
  <tr>
    <td style="background:linear-gradient(135deg,#FF8A7A,#F2675A 60%,#E04F42);background-color:#F2675A;border-radius:14px 14px 0 0;padding:24px 32px;">
      <div style="font-size:18px;font-weight:800;color:#ffffff;">&#128142; ' . $app . '</div>
      <div style="font-size:12px;color:#FFE4E0;margin-top:3px;">Jewellery Shop Manager &middot; ' . $title . '</div>
    </td>
  </tr>

  <!-- BODY -->
  <tr>
    <td style="background:#ffffff;padding:36px 32px;">

      <div style="width:60px;height:60px;background:#FDECEA;border-radius:50%;
                  text-align:center;line-height:60px;font-size:28px;
                  margin:0 auto 20px;">
        ' . $icon . '
      </div>

      <div style="font-size:20px;font-weight:700;color:#1F2430;text-align:center;margin-bottom:8px;">
        ' . $title . '
      </div>
      <div style="font-size:14px;color:#8A8F9C;text-align:center;margin-bottom:28px;line-height:1.6;">
        Hi <strong>' . $name . '</strong>,
        ' . $intro . '
      </div>

      <!-- OTP Box -->
      <div style="background:#FFF6F5;border:2px dashed #F2675A;border-radius:12px;
                  padding:28px;text-align:center;margin-bottom:28px;">
        <div style="font-size:11px;font-weight:700;text-transform:uppercase;
                    letter-spacing:.1em;color:#8A8F9C;margin-bottom:12px;">
          Your verification code
        </div>
        <div style="font-size:44px;font-weight:800;letter-spacing:.35em;
                    color:#E04F42;line-height:1;font-family:monospace;">
          ' . $code . '
        </div>
        <div style="font-size:12px;color:#8A8F9C;margin-top:12px;">
          &#9201; Expires in <strong>' . $ttlMinutes . ' minutes</strong>
        </div>
      </div>

      <div style="background:#FDF3E1;border-radius:8px;padding:12px 16px;
                  font-size:13px;color:#92400e;text-align:center;margin-bottom:20px;">
        &#9888; Never share this code with anyone. We will never ask for it.
      </div>

      <div style="font-size:13px;color:#8A8F9C;text-align:center;line-height:1.6;">
        ' . $ignore . '
      </div>

    </td>
  </tr>

  <!-- FOOTER -->
  <tr>
    <td style="background:#1F2430;border-radius:0 0 14px 14px;padding:16px 32px;">
      <table width="100%" cellpadding="0" cellspacing="0"><tr>
        <td style="font-size:11px;color:#8A8F9C;">
          Auto-sent by <strong style="color:#D1D5DB;">' . $app . '</strong> &mdash; do not reply.
        </td>
        <td align="right" style="font-size:11px;color:#6B7280;">
          ' . date('h:i A') . '
        </td>
      </tr></table>
    </td>
  </tr>

</table>
</td></tr>
</table>
</body>
</html>';

    if (MAIL_DEV_LOG) {   // local testing: the code goes to the server log only, never to the browser
        error_log("Swarna mailer — DEV LOG (not sent): {$purpose} code for {$toEmail} is {$otp}");
        return true;
    }

    $sent = smtp_send($toEmail, $subject, $html);
    if (!$sent) {
        error_log("Swarna mailer — failed to send {$purpose} OTP to {$toEmail}");
    }
    return $sent;
}
