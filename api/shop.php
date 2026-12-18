<?php
/**
 * api/shop.php — the user's single shop (same as shop.php)
 *   GET  → shop (data.shop = null when not created yet)
 *   POST → create the shop, or update it. JSON or multipart/form-data.
 *          Fields: shop_name*, shop_tagline, shop_address, contact_email, contact_phone, contact_whatsapp,
 *                  shop_website, invoice_terms (one term per line), remove_logo (bool), file "shop_logo" (multipart only).
 *          On update, keys you leave out stay unchanged.
 */
require __DIR__ . '/core/bootstrap.php';
$method = allow('GET', 'POST', 'PUT');
$user = require_user();
$uid  = (int)$user['id'];
$shop = get_shop($uid);

if ($method === 'GET') {
    respond(['shop' => shop_out($shop), 'has_shop' => $shop !== null]);
}

$isNew   = $shop === null;
$name    = in_or('shop_name', $shop['shop_name'] ?? '');
$tagline = in_or('shop_tagline', $shop['shop_tagline'] ?? '');
$address = in_or('shop_address', $shop['shop_address'] ?? '');
$cEmail  = in_or('contact_email', $shop['contact_email'] ?? '');
$cPhone  = in_or('contact_phone', $shop['contact_phone'] ?? '');
$cWa     = in_or('contact_whatsapp', $shop['contact_whatsapp'] ?? '');
$website = in_or('shop_website', $shop['shop_website'] ?? '');
$terms   = trim(str_replace("\r\n", "\n", in_or('invoice_terms', $shop['invoice_terms'] ?? '')));
$dropLogo = in_bool('remove_logo');

$errors = [];
if ($name === '') $errors[] = 'Shop name is required.';
if (mb_strlen($name) > 150) $errors[] = 'Shop name is too long.';
if (mb_strlen($tagline) > 150) $errors[] = 'Tagline is too long (max 150 characters).';
if (mb_strlen($address) > 255) $errors[] = 'Address is too long.';
if (!valid_email($cEmail)) $errors[] = 'Shop email is not valid.';
foreach (['Phone' => $cPhone, 'WhatsApp' => $cWa] as $label => $num) {
    if (!valid_phone($num)) $errors[] = "$label number is not valid.";
}
if ($website !== '' && !preg_match('~^(https?://)?[\w.-]+\.[a-z]{2,}(/\S*)?$~i', $website)) $errors[] = 'Website is not valid.';
if (mb_strlen($terms) > 2000) $errors[] = 'Terms are too long (max 2000 characters).';
if ($errors) fail_validation($errors);

$newLogo = save_image('shop_logo', 'uploads/shop', 'logo_u' . $uid . '_', 2 * 1024 * 1024, 'Logo', $errors);
if ($errors) fail_validation($errors);

$logo = $shop['shop_logo'] ?? null;
if ($newLogo || $dropLogo) {
    delete_upload($logo);
    $logo = $newLogo;
}
$vals = [$name, $logo, $tagline ?: null, $address ?: null, $cEmail ?: null, $cPhone ?: null, $cWa ?: null, $website ?: null, $terms ?: null];

if ($isNew) {
    $db->execute_query(
        'INSERT INTO shops (user_id, shop_name, shop_logo, shop_tagline, shop_address, contact_email, contact_phone,
                            contact_whatsapp, shop_website, invoice_terms, created_by, updated_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$uid, ...$vals, $uid, $uid]
    );
    respond(['shop' => shop_out(get_shop($uid)), 'has_shop' => true], 'Shop created. You are ready to go!', 201);
}

$db->execute_query(
    'UPDATE shops SET shop_name = ?, shop_logo = ?, shop_tagline = ?, shop_address = ?, contact_email = ?, contact_phone = ?,
            contact_whatsapp = ?, shop_website = ?, invoice_terms = ?, updated_by = ?
     WHERE id = ? AND user_id = ?',
    [...$vals, $uid, $shop['id'], $uid]
);
respond(['shop' => shop_out(get_shop($uid)), 'has_shop' => true], 'Shop updated.');
