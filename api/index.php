<?php
/** GET api/ — health check + list of endpoints. Full docs: api/README.md */
require __DIR__ . '/core/bootstrap.php';
allow('GET');
respond([
    'name'    => APP_NAME . ' API',
    'version' => '1.0',
    'auth'    => 'Authorization: Bearer <token>  (from auth/login.php or auth/register_verify.php)',
    'endpoints' => [
        'auth/register.php', 'auth/register_verify.php', 'auth/resend_otp.php',
        'auth/forgot_password.php', 'auth/verify_reset_otp.php', 'auth/reset_password.php', 'auth/login.php', 'auth/logout.php', 'auth/me.php', 'meta.php', 'dashboard.php',
        'profile.php', 'profile_photo.php', 'profile_password.php', 'shop.php', 'customers.php',
        'orders.php', 'order_status.php', 'order_payments.php', 'sales.php', 'sale_payments.php',
        'stock.php', 'expenses.php', 'documents.php', 'document_restore.php', 'document_file.php',
    ],
], 'API is running.');
