<?php
/** POST api/auth/logout.php — revoke this device's token ({"all": true} = log out of every device). */
require __DIR__ . '/../core/bootstrap.php';
allow('POST');
$user = require_user();
log_login($db, (string)$user['email'], 'logout', (int)$user['id'], in_bool('all') ? 'all_devices' : null, 'api');

if (in_bool('all')) {
    $db->execute_query('DELETE FROM api_tokens WHERE user_id = ?', [$user['id']]);
    respond(null, 'Logged out of all devices.');
}
$db->execute_query('DELETE FROM api_tokens WHERE id = ?', [API_TOKEN_ID]);
respond(null, 'Logged out.');
