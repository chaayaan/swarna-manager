<?php
/**
 * mail_test.php — find out why emails are not sent. Shows every SMTP step and the server's reply.
 *
 * 1. In mail_config.php set:  const MAIL_TEST_KEY = 'some-long-secret';
 * 2. Open:  https://your-site/mail_test.php?key=some-long-secret&to=you@gmail.com
 * 3. When mail works, set MAIL_TEST_KEY back to '' (the page is then switched off).
 *
 * The password is never shown.
 */
declare(strict_types=1);
require __DIR__ . '/mailer.php';

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

if (MAIL_TEST_KEY === '' || !hash_equals(MAIL_TEST_KEY, (string)($_GET['key'] ?? ''))) {
    http_response_code(404);
    exit("Not found.\n");
}

$to = trim((string)($_GET['to'] ?? ''));
$yes = fn(bool $b) => $b ? 'yes' : 'NO';

echo "=== Swarna Manager mail test ===\n\n";
echo "PHP version       : " . PHP_VERSION . "\n";
echo "openssl extension : " . $yes(extension_loaded('openssl')) . "\n";
echo "mail_config.php   : " . (is_file(__DIR__ . '/mail_config.php') ? 'found' : 'MISSING (copy mail_config.example.php)') . "\n";
echo "SMTP_HOST         : " . SMTP_HOST . "\n";
echo "SMTP_PORT         : " . var_export(SMTP_PORT, true) . "\n";
echo "SMTP_USER         : " . (SMTP_USER === '' ? '(empty)' : SMTP_USER) . "\n";
echo "SMTP_PASS set     : " . (SMTP_PASS === '' ? 'NO (empty)' : 'yes, ' . strlen(SMTP_PASS) . ' characters') . "\n";
echo "MAIL_FROM         : " . (MAIL_FROM === '' ? '(same as SMTP_USER)' : MAIL_FROM) . "\n";
echo "MAIL_DEV_LOG      : " . var_export(MAIL_DEV_LOG, true) . (MAIL_DEV_LOG ? '   <-- must be false on the server' : '') . "\n";
echo "SMTP_VERIFY_SSL   : " . var_export(SMTP_VERIFY_SSL, true) . "\n";
$ip = gethostbyname(SMTP_HOST);
echo "DNS " . SMTP_HOST . " : " . ($ip === SMTP_HOST ? 'DOES NOT RESOLVE (wrong host name?)' : $ip) . "\n\n";

if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
    exit("Add &to=your@email.com to the URL to send a test email.\n");
}

$GLOBALS['smtp_trace'] = [];
$t  = microtime(true);
$ok = smtp_send($to, 'Test email — ' . MAIL_FROM_NAME, '<p>This is a test email from <b>' . htmlspecialchars(MAIL_FROM_NAME) . '</b>. Mail works!</p>');
$sec = round(microtime(true) - $t, 1);

echo "--- SMTP conversation ({$sec}s) ---\n";
echo implode("\n", $GLOBALS['smtp_trace']) . "\n\n";

$trace = implode("\n", $GLOBALS['smtp_trace']);
if ($ok && !MAIL_DEV_LOG) {
    echo "RESULT: SENT. Check the inbox (and Spam) of $to.\n";
    exit;
}
echo "RESULT: " . (MAIL_DEV_LOG ? 'NOT SENT (dev log mode)' : 'FAILED') . "\n\nWHAT TO DO:\n";

$hints = [];
if (MAIL_DEV_LOG) $hints[] = "Set MAIL_DEV_LOG = false in mail_config.php.";
if (SMTP_USER === '' || SMTP_PASS === '') $hints[] = "Fill SMTP_USER and SMTP_PASS in mail_config.php.";
if (!extension_loaded('openssl')) $hints[] = "Enable the openssl PHP extension (cPanel > Select PHP Version > Extensions).";
if (preg_match('/certificate|SSL operation failed|crypto|peer/i', $trace)) {
    $hints[] = "SSL certificate problem. Either use the server's own host name as SMTP_HOST (cPanel > Email Accounts > Connect Devices shows it, e.g. server123.hosting.com), or set const SMTP_VERIFY_SSL = false; in mail_config.php.";
}
if (preg_match('/connection failed: .*(timed out|refused|110|111|10060|10061)/i', $trace) || str_contains($trace, '(no reply')) {
    $hints[] = "Can't reach " . SMTP_HOST . ':' . (int)SMTP_PORT . ". The host may block outgoing SMTP. Use your cPanel mailbox (SMTP_HOST = mail.yourdomain.com or 'localhost'), or try SMTP_PORT = 587. Ask the host if outgoing SMTP is blocked.";
}
if (preg_match('/<< 535|<< 534|authentication failed|Username and Password not accepted/i', $trace)) {
    $hints[] = "Login rejected: SMTP_USER must be the FULL email address and SMTP_PASS its password. Gmail: use a 16-letter App Password (Google Account > Security > 2-Step Verification > App passwords), not your normal password. cPanel: reset the mailbox password in Email Accounts and paste it again.";
}
if (preg_match('/MAIL FROM.*\n<< 5\d\d/', $trace)) {
    $hints[] = "Sender rejected: leave MAIL_FROM = '' (uses SMTP_USER) or set it to the same mailbox you log in with.";
}
if (preg_match('/RCPT TO.*\n<< 5\d\d/', $trace)) {
    $hints[] = "Recipient rejected: the server refuses to send to $to. Check the address, or the mailbox's sending limits.";
}
if (!$hints) $hints[] = "Read the last '<<' line above: it is the mail server's reason.";
foreach ($hints as $i => $h) echo ($i + 1) . ". $h\n";
