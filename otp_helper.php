<?php
/**
 * otp_helper.php — email OTP for registration and forgot-password.
 * Shared by the web pages and the mobile API, so both follow exactly the same rules.
 *
 * - The code is generated HERE on the server (random_int), emailed, and stored only as a password_hash().
 *   It is never sent to the browser / app, so it can't be read from the console or the network tab.
 * - Registration: the account is created only after the code is verified. Until then the form data
 *   (name, phone, hashed password) waits in email_otps.payload.
 * - Forgot password: verifying the code gives a one-time reset token (valid RESET_TOKEN_TTL_MIN);
 *   the token + new password changes the password and logs out every device.
 *
 * Every function returns an array:
 *   ['ok' => true, ...data]
 *   ['ok' => false, 'code' => 'OTP_COOLDOWN', 'message' => '…', 'http' => 429, 'retry_after' => 42]
 *
 * Needs a global mysqli $db (config.php or api/core/bootstrap.php).
 */
declare(strict_types=1);

require_once __DIR__ . '/mailer.php';

// ================= RULES =================
const OTP_LENGTH          = 6;
const OTP_TTL_MIN         = 10;   // a code is valid this long
const OTP_RESEND_SEC      = 60;   // wait between two codes for the same email + purpose
const OTP_MAX_PER_HOUR    = 5;    // codes per email + purpose per hour
const OTP_MAX_IP_PER_HOUR = 20;   // codes per IP address per hour (all emails together)
const OTP_MAX_ATTEMPTS    = 5;    // wrong guesses before the code stops working
const RESET_TOKEN_TTL_MIN = 15;   // time to choose a new password after the code is verified
const OTP_PURPOSES        = ['register', 'reset'];

function otp_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function otp_email(string $email): string
{
    return strtolower(trim($email));
}

function otp_err(string $code, string $message, int $http, int $retryAfter = 0): array
{
    return ['ok' => false, 'code' => $code, 'message' => $message, 'http' => $http, 'retry_after' => $retryAfter];
}

function otp_wait_text(int $sec): string
{
    return $sec < 90 ? "$sec seconds" : (int)ceil($sec / 60) . ' minutes';
}

/** Remove rows older than a day (they are no longer needed for the hourly limits). */
function otp_cleanup(): void
{
    global $db;
    $db->execute_query('DELETE FROM email_otps WHERE created_at < NOW() - INTERVAL 1 DAY');
}

// ================= RATE LIMIT =================
/** Seconds until another code may be sent to this email for this purpose (0 = now). */
function otp_resend_wait(string $email, string $purpose): int
{
    global $db;
    $age = $db->execute_query(
        'SELECT TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) FROM email_otps WHERE email = ? AND purpose = ?',
        [otp_email($email), $purpose]
    )->fetch_column();
    return $age === null ? 0 : max(0, OTP_RESEND_SEC - (int)$age);
}

/** null when a new code may be sent, else the error. */
function otp_rate_check(string $email, string $purpose): ?array
{
    global $db;

    $wait = otp_resend_wait($email, $purpose);
    if ($wait > 0) {
        return otp_err('OTP_COOLDOWN', 'Please wait ' . otp_wait_text($wait) . ' before asking for a new code.', 429, $wait);
    }

    $limits = [
        ['email = ? AND purpose = ?', [$email, $purpose], OTP_MAX_PER_HOUR],
        ['ip = ?', [otp_ip()], OTP_MAX_IP_PER_HOUR],
    ];
    foreach ($limits as [$where, $args, $max]) {
        $r = $db->execute_query(
            "SELECT COUNT(*) AS n, TIMESTAMPDIFF(SECOND, NOW(), MIN(created_at) + INTERVAL 1 HOUR) AS left_sec
             FROM email_otps WHERE $where AND created_at > NOW() - INTERVAL 1 HOUR",
            $args
        )->fetch_assoc();
        if ((int)$r['n'] >= $max) {
            $retry = max(60, (int)$r['left_sec'] + 1);
            return otp_err('OTP_LIMIT', 'Too many codes requested. Please try again in ' . otp_wait_text($retry) . '.', 429, $retry);
        }
    }
    return null;
}

// ================= ISSUE =================
/**
 * Create a new code, make older ones for this email + purpose useless, and email it.
 * $send = false records a "ghost" code that is never emailed (unknown email on forgot-password),
 * so the response and the rate limits look exactly the same whether or not the account exists.
 */
function otp_issue(string $email, string $purpose, string $name, ?array $payload = null, bool $send = true): array
{
    global $db;
    $email = otp_email($email);
    otp_cleanup();

    if ($err = otp_rate_check($email, $purpose)) return $err;

    $code = str_pad((string)random_int(0, 10 ** OTP_LENGTH - 1), OTP_LENGTH, '0', STR_PAD_LEFT);
    $hash = password_hash($send ? $code : bin2hex(random_bytes(16)), PASSWORD_DEFAULT);

    $db->execute_query('UPDATE email_otps SET used_at = NOW() WHERE email = ? AND purpose = ? AND used_at IS NULL', [$email, $purpose]);
    $db->execute_query(
        'INSERT INTO email_otps (email, purpose, otp_hash, payload, ip, expires_at)
         VALUES (?, ?, ?, ?, ?, NOW() + INTERVAL ? MINUTE)',
        [$email, $purpose, $hash, $payload ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null, otp_ip(), OTP_TTL_MIN]
    );
    $id = (int)$db->insert_id;

    if ($send && !send_otp_email($email, $name, $code, $purpose, OTP_TTL_MIN)) {
        $db->execute_query('UPDATE email_otps SET used_at = NOW() WHERE id = ?', [$id]);
        return otp_err('MAIL_FAILED', "We couldn't send the email right now. Please try again in a minute.", 503, OTP_RESEND_SEC);
    }

    return ['ok' => true, 'email' => $email, 'expires_in' => OTP_TTL_MIN * 60, 'resend_in' => OTP_RESEND_SEC, 'otp_length' => OTP_LENGTH];
}

// ================= VERIFY =================
/** Check the code against the latest live one. On success returns ['ok'=>true, 'id'=>…, 'payload'=>array|null]. */
function otp_verify(string $email, string $purpose, string $code): array
{
    global $db;
    $email = otp_email($email);
    $code  = preg_replace('/\D/', '', $code);
    if (strlen($code) !== OTP_LENGTH) {
        return otp_err('VALIDATION', 'Enter the ' . OTP_LENGTH . '-digit code from the email.', 422);
    }

    $row = $db->execute_query(
        'SELECT id, otp_hash, payload, attempts, expires_at > NOW() AS live FROM email_otps
         WHERE email = ? AND purpose = ? AND used_at IS NULL AND verified_at IS NULL
         ORDER BY id DESC LIMIT 1',
        [$email, $purpose]
    )->fetch_assoc();

    $expired = otp_err('OTP_EXPIRED', 'This code has expired or is no longer valid. Please request a new one.', 410);
    if (!$row) return $expired;

    $id = (int)$row['id'];
    if (!(int)$row['live']) {
        $db->execute_query('UPDATE email_otps SET used_at = NOW() WHERE id = ?', [$id]);
        return $expired;
    }

    // Count the attempt first (atomic), so parallel guesses can't get past the limit.
    $db->execute_query(
        'UPDATE email_otps SET attempts = attempts + 1 WHERE id = ? AND attempts < ? AND used_at IS NULL',
        [$id, OTP_MAX_ATTEMPTS]
    );
    $locked = otp_err('OTP_LOCKED', 'Too many wrong codes. Please request a new one.', 429);
    if ($db->affected_rows !== 1) return $locked;

    if (!password_verify($code, $row['otp_hash'])) {
        $left = OTP_MAX_ATTEMPTS - (int)$row['attempts'] - 1;
        if ($left <= 0) {
            $db->execute_query('UPDATE email_otps SET used_at = NOW() WHERE id = ?', [$id]);
            return $locked;
        }
        return otp_err('OTP_WRONG', 'Incorrect code. ' . $left . ($left === 1 ? ' attempt' : ' attempts') . ' left.', 422);
    }

    return ['ok' => true, 'id' => $id, 'payload' => $row['payload'] ? json_decode($row['payload'], true) : null];
}

// ================= REGISTRATION =================
/** Step 1: form is valid → keep the data with a new code and email it. */
function otp_start_register(string $name, string $email, string $phone, string $password): array
{
    global $db;
    $payload = ['name' => $name, 'phone' => $phone, 'password' => password_hash($password, PASSWORD_DEFAULT)];
    $r = otp_issue($email, 'register', $name, $payload);
    if (!$r['ok'] && $r['code'] === 'OTP_COOLDOWN') {
        // A code was just sent: keep it, but use the form as submitted now (e.g. a corrected password).
        $db->execute_query(
            "UPDATE email_otps SET payload = ? WHERE email = ? AND purpose = 'register' AND used_at IS NULL",
            [json_encode($payload, JSON_UNESCAPED_UNICODE), otp_email($email)]
        );
    }
    return $r;
}

/** Resend: reuse the form data of the latest registration attempt for this email. */
function otp_resend_register(string $email): array
{
    global $db;
    $email = otp_email($email);
    if ($db->execute_query('SELECT 1 FROM users WHERE email = ?', [$email])->fetch_row()) {
        return otp_err('EMAIL_TAKEN', 'This email is already registered. Please log in.', 409);
    }
    $payload = $db->execute_query(
        "SELECT payload FROM email_otps WHERE email = ? AND purpose = 'register' AND payload IS NOT NULL ORDER BY id DESC LIMIT 1",
        [$email]
    )->fetch_column();
    $data = $payload ? json_decode((string)$payload, true) : null;
    if (!is_array($data)) {
        return otp_err('OTP_NOT_FOUND', 'Your sign-up has expired. Please register again.', 404);
    }
    return otp_issue($email, 'register', (string)$data['name'], $data);
}

/** Step 2: right code → create the account. Returns ['ok'=>true, 'user_id'=>…, 'name'=>…]. */
function otp_complete_register(string $email, string $code): array
{
    global $db;
    $email = otp_email($email);
    $v = otp_verify($email, 'register', $code);
    if (!$v['ok']) return $v;

    $db->execute_query('UPDATE email_otps SET used_at = NOW(), verified_at = NOW() WHERE id = ? AND used_at IS NULL', [$v['id']]);
    if ($db->affected_rows !== 1) return otp_err('OTP_EXPIRED', 'This code was already used. Please request a new one.', 410);

    $p = $v['payload'];
    if (!is_array($p) || empty($p['name']) || empty($p['password'])) {
        return otp_err('OTP_NOT_FOUND', 'Your sign-up has expired. Please register again.', 404);
    }
    try {
        $db->execute_query(
            'INSERT INTO users (name, email, phone, password) VALUES (?, ?, ?, ?)',
            [$p['name'], $email, ($p['phone'] ?? '') !== '' ? $p['phone'] : null, $p['password']]
        );
    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() === 1062) return otp_err('EMAIL_TAKEN', 'This email is already registered. Please log in.', 409);
        throw $e;
    }
    $uid = (int)$db->insert_id;
    $db->execute_query("DELETE FROM email_otps WHERE email = ? AND purpose = 'register'", [$email]);   // drop the stored form data
    return ['ok' => true, 'user_id' => $uid, 'name' => $p['name']];
}

// ================= FORGOT PASSWORD =================
/** Step 1: always answers the same way, whether or not the email has an account. */
function otp_start_reset(string $email): array
{
    global $db;
    $email = otp_email($email);
    $user  = $db->execute_query('SELECT name FROM users WHERE email = ?', [$email])->fetch_assoc();
    return otp_issue($email, 'reset', (string)($user['name'] ?? ''), null, $user !== null);
}

/** Step 2: right code → one-time reset token. Returns ['ok'=>true, 'reset_token'=>…, 'expires_in'=>…]. */
function otp_verify_reset(string $email, string $code): array
{
    global $db;
    $email = otp_email($email);
    $v = otp_verify($email, 'reset', $code);
    if (!$v['ok']) return $v;

    $token = bin2hex(random_bytes(32));
    $db->execute_query(
        'UPDATE email_otps SET verified_at = NOW(), reset_token_hash = ?, reset_expires_at = NOW() + INTERVAL ? MINUTE
         WHERE id = ? AND used_at IS NULL AND verified_at IS NULL',
        [hash('sha256', $token), RESET_TOKEN_TTL_MIN, $v['id']]
    );
    if ($db->affected_rows !== 1) return otp_err('OTP_EXPIRED', 'This code was already used. Please request a new one.', 410);

    return ['ok' => true, 'reset_token' => $token, 'expires_in' => RESET_TOKEN_TTL_MIN * 60];
}

/** Step 3: token + new password → password changed, every device logged out. Returns ['ok'=>true, 'user_id'=>…]. */
function otp_reset_password(string $email, string $resetToken, string $password): array
{
    global $db;
    $email = otp_email($email);
    $gone  = otp_err('RESET_EXPIRED', 'Your reset session has expired. Please request a new code.', 410);
    if (!preg_match('/^[a-f0-9]{64}$/', strtolower($resetToken))) return $gone;

    $row = $db->execute_query(
        "SELECT o.id, u.id AS user_id FROM email_otps o JOIN users u ON u.email = o.email
         WHERE o.email = ? AND o.purpose = 'reset' AND o.reset_token_hash = ?
           AND o.used_at IS NULL AND o.reset_expires_at > NOW()",
        [$email, hash('sha256', strtolower($resetToken))]
    )->fetch_assoc();
    if (!$row) return $gone;

    $db->execute_query('UPDATE email_otps SET used_at = NOW() WHERE id = ? AND used_at IS NULL', [$row['id']]);
    if ($db->affected_rows !== 1) return $gone;

    $uid = (int)$row['user_id'];
    $db->execute_query('UPDATE users SET password = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $uid]);
    $db->execute_query('DELETE FROM api_tokens WHERE user_id = ?', [$uid]);          // log out every phone
    $db->execute_query('DELETE FROM api_login_attempts WHERE email = ?', [$email]);  // and lift the login lock
    return ['ok' => true, 'user_id' => $uid];
}
