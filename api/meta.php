<?php
/** GET api/meta.php — fixed lists and constants for building the app's forms (no login needed). */
require __DIR__ . '/core/bootstrap.php';
require_once APP_ROOT . '/otp_helper.php';
allow('GET');

respond([
    'app_name'       => APP_NAME,
    'currency'       => CURRENCY,
    'karats'         => KARATS,
    'pay_methods'    => PAY_METHODS,
    'order_statuses' => ORDER_STATUSES,
    'sale_statuses'  => SALE_STATUSES,
    'filters' => [
        'orders' => array_merge(['all', 'due'], ORDER_STATUSES),
        'sales'  => ['all', 'today', 'due', 'partial', 'paid'],
        'stock'  => ['all', 'in', 'out'],
        'documents' => ['active', 'trash'],
    ],
    'expense_quick'  => EXPENSE_QUICK,
    'weight' => [
        'gram_per_vori'  => GRAM_PER_VORI,
        'ana_per_vori'   => ANA_PER_VORI,
        'roti_per_ana'   => ROTI_PER_ANA,
        'point_per_roti' => POINT_PER_ROTI,
        'point_per_vori' => POINT_PER_VORI,
        'gram_per_point' => GRAM_PER_POINT,
        'max'            => ['vori' => 999, 'ana' => 15, 'roti' => 5, 'point' => 9],
        'formula'        => 'gold_price = gram / 11.664 x price_per_vori;  line_total = gold_price + making_charge;  total = sum(gold_price) + sum(making_charge) - discount',
    ],
    'uploads' => [
        'image_types'        => array_keys(IMAGE_TYPES),
        'profile_photo_max'  => 3 * 1024 * 1024,
        'shop_logo_max'      => 2 * 1024 * 1024,
        'stock_image_max'    => 3 * 1024 * 1024,
        'document_types'     => array_keys(DOC_TYPES),
        'document_max'       => DOC_MAX_BYTES,
        'document_trash_days'=> DOC_TRASH_DAYS,
    ],
    'token_ttl_days' => TOKEN_TTL_DAYS,
    'otp' => [
        'length'             => OTP_LENGTH,
        'ttl_seconds'        => OTP_TTL_MIN * 60,
        'resend_seconds'     => OTP_RESEND_SEC,
        'max_per_hour'       => OTP_MAX_PER_HOUR,
        'max_attempts'       => OTP_MAX_ATTEMPTS,
        'reset_token_seconds'=> RESET_TOKEN_TTL_MIN * 60,
    ],
]);
