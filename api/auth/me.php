<?php
/** GET api/auth/me.php — who am I + my shop. Call on app start to check the saved token. */
require __DIR__ . '/../core/bootstrap.php';
allow('GET');
$user = require_user();
$shop = get_shop((int)$user['id']);
respond(['user' => user_out($user), 'shop' => shop_out($shop), 'has_shop' => $shop !== null]);
