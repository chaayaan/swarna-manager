<?php
/**
 * login_log.php — record login attempts and logouts in `login_logs`.
 * Shared by the web pages (via config.php), the mobile API (via api/core/bootstrap.php) and the admin panel.
 * Logging never breaks a login: if the table is missing or the insert fails, the error goes to the PHP log only.
 */

const LOGIN_STATUSES = ['success', 'failed', 'blocked', 'logout'];
const LOGIN_CHANNELS = ['web', 'api', 'admin'];

/**
 * @param string      $status  success | failed | blocked | logout
 * @param string|null $reason  wrong_password, unknown_email, too_many_attempts, not_admin, registered ...
 * @param string      $channel web | api | admin
 */
function log_login(mysqli $db, string $email, string $status, ?int $userId = null, ?string $reason = null, string $channel = 'web'): void
{
    if (!in_array($status, LOGIN_STATUSES, true) || !in_array($channel, LOGIN_CHANNELS, true)) return;
    try {
        $db->execute_query(
            'INSERT INTO login_logs (user_id, email, status, reason, channel, ip, user_agent) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $userId ?: null,
                mb_substr(strtolower(trim($email)), 0, 150),
                $status,
                $reason !== null ? mb_substr($reason, 0, 50) : null,
                $channel,
                substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
                mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255) ?: null,
            ]
        );
    } catch (Throwable $e) {
        error_log('[login_log] ' . $e->getMessage());
    }
}
