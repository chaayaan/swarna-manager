<?php
/** shop.php — one page to create / view / update the user's single shop (incl. logo + memo details) */
require 'config.php';
$user = require_login();
$uid  = (int)$user['id'];
$shop = get_shop($uid);
$isNew = $shop === null;
$errors = [];

/** Save the uploaded logo, return its path (null = none uploaded). Adds to $errors on failure. */
$saveLogo = function () use (&$errors, $uid): ?string {
    $f = $_FILES['shop_logo'] ?? null;
    if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK) { $errors[] = 'Logo upload failed.'; return null; }
    if ($f['size'] > 2 * 1024 * 1024) { $errors[] = 'Logo must be under 2 MB.'; return null; }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = match ($mime) { 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', default => null };
    if (!$ext || !getimagesize($f['tmp_name'])) { $errors[] = 'Logo must be a JPG, PNG or WEBP image.'; return null; }
    if (!is_dir(__DIR__ . '/uploads/shop')) mkdir(__DIR__ . '/uploads/shop', 0755, true);
    $path = 'uploads/shop/logo_u' . $uid . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], __DIR__ . '/' . $path)) { $errors[] = 'Could not save the logo.'; return null; }
    return $path;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name     = post_str('shop_name');
    $tagline  = post_str('shop_tagline');
    $address  = post_str('shop_address');
    $cEmail   = post_str('contact_email');
    $cPhone   = post_str('contact_phone');
    $cWa      = post_str('contact_whatsapp');
    $website  = post_str('shop_website');
    $terms    = trim(str_replace("\r\n", "\n", (string)($_POST['invoice_terms'] ?? '')));
    $dropLogo = !empty($_POST['remove_logo']);

    if ($name === '') $errors[] = 'Shop name is required.';
    if (mb_strlen($tagline) > 150) $errors[] = 'Tagline is too long (max 150 characters).';
    if ($cEmail !== '' && !filter_var($cEmail, FILTER_VALIDATE_EMAIL)) $errors[] = 'Shop email is not valid.';
    foreach (['Phone' => $cPhone, 'WhatsApp' => $cWa] as $label => $num) {
        if ($num !== '' && !preg_match('/^\+?[0-9]{10,15}$/', $num)) $errors[] = "$label number is not valid.";
    }
    if ($website !== '' && !preg_match('~^(https?://)?[\w.-]+\.[a-z]{2,}(/\S*)?$~i', $website)) $errors[] = 'Website is not valid.';
    if (mb_strlen($terms) > 2000) $errors[] = 'Terms are too long (max 2000 characters).';

    $newLogo = $errors ? null : $saveLogo();

    if (!$errors) {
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
            flash('Shop created. You are ready to go!');
            redirect('dashboard.php');
        }
        $db->execute_query(
            'UPDATE shops SET shop_name = ?, shop_logo = ?, shop_tagline = ?, shop_address = ?, contact_email = ?, contact_phone = ?,
                    contact_whatsapp = ?, shop_website = ?, invoice_terms = ?, updated_by = ?
             WHERE id = ? AND user_id = ?',
            [...$vals, $uid, $shop['id'], $uid]
        );
        flash('Shop updated.');
        redirect('shop.php');
    } elseif ($newLogo) {
        delete_upload($newLogo);
    }
}

$v = fn(string $k) => $_SERVER['REQUEST_METHOD'] === 'POST' ? old($k) : (string)($shop[$k] ?? '');
$logoUrl = shop_logo_url($shop);

$pageTitle = $isNew ? 'Set up your shop' : 'My Shop';
$activeTab = 'shop';
$backUrl   = $isNew ? null : 'more.php';
require 'navbar.php';
?>
<?php if ($isNew): ?>
    <div class="card" style="background:linear-gradient(145deg,#FF8A7A,#F2675A);color:#fff">
        <div style="font-size:30px"><i class="bi bi-shop"></i></div>
        <h3 style="font-size:17px;margin-top:6px">Welcome, <?= e($user['name']) ?>!</h3>
        <p class="small" style="opacity:.9;margin-top:4px">Add your shop details to start taking orders, sales and expenses.</p>
    </div>
<?php else: ?>
    <div class="card row-between">
        <div style="display:flex;gap:12px;align-items:center">
            <?php if ($logoUrl): ?>
                <img src="<?= e($logoUrl) ?>" alt="" class="shop-logo-sm">
            <?php else: ?>
                <div class="li-icon ic-red"><i class="bi bi-shop"></i></div>
            <?php endif; ?>
            <div>
                <b><?= e($shop['shop_name']) ?></b>
                <div class="muted small">Since <?= e(date('d M Y', strtotime($shop['created_at']))) ?></div>
            </div>
        </div>
        <?php if ($shop['contact_whatsapp']): ?>
            <a class="icon-btn primary" href="https://wa.me/<?= e(preg_replace('/\D/', '', $shop['contact_whatsapp'])) ?>" target="_blank"><i class="bi bi-whatsapp"></i></a>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($errors): ?>
    <div class="alert alert-error"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="card narrow">
    <?= csrf_field() ?>
    <div class="form-section"><i class="bi bi-shop-window"></i> Shop info</div>

    <label class="upload field">
        <?php if ($logoUrl): ?>
            <img id="logo-prev" src="<?= e($logoUrl) ?>" alt="" style="object-fit:contain">
        <?php else: ?>
            <img id="logo-prev" hidden alt="" style="object-fit:contain"><span class="ph"><i class="bi bi-image"></i></span>
        <?php endif; ?>
        <div>
            <b class="small">Shop logo</b>
            <div class="muted small">Shown on printed memos · JPG, PNG or WEBP, max 2 MB. A square PNG with a transparent background looks best.</div>
        </div>
        <input type="file" name="shop_logo" accept="image/jpeg,image/png,image/webp" data-preview="logo-prev">
    </label>
    <?php if ($logoUrl): ?>
        <label class="save-customer" style="margin-top:-6px;margin-bottom:12px">
            <input type="checkbox" name="remove_logo" value="1"> Remove current logo
        </label>
    <?php endif; ?>

    <div class="field">
        <label>Shop name <span class="req">*</span></label>
        <input type="text" name="shop_name" value="<?= e($v('shop_name')) ?>" required placeholder="e.g. Rahman Jewellers">
    </div>
    <div class="field">
        <label>Tagline <small class="muted">(optional, printed above the name)</small></label>
        <input type="text" name="shop_tagline" maxlength="150" value="<?= e($v('shop_tagline')) ?>" placeholder="e.g. Trusted since 1995">
    </div>
    <div class="field">
        <label>Shop address</label>
        <textarea name="shop_address" rows="2" placeholder="Market, road, city"><?= e($v('shop_address')) ?></textarea>
    </div>

    <div class="form-section"><i class="bi bi-telephone"></i> Contact</div>
    <div class="field">
        <label>Email</label>
        <input type="email" name="contact_email" inputmode="email" value="<?= e($v('contact_email')) ?>">
    </div>
    <div class="grid-2">
        <div class="field">
            <label>Phone</label>
            <input type="tel" name="contact_phone" inputmode="tel" value="<?= e($v('contact_phone')) ?>">
        </div>
        <div class="field">
            <label>WhatsApp</label>
            <input type="tel" name="contact_whatsapp" inputmode="tel" value="<?= e($v('contact_whatsapp')) ?>">
        </div>
    </div>
    <div class="field">
        <label>Website</label>
        <input type="text" name="shop_website" inputmode="url" value="<?= e($v('shop_website')) ?>" placeholder="e.g. www.yourshop.com">
    </div>

    <div class="form-section"><i class="bi bi-printer"></i> Printed memo</div>
    <div class="field">
        <label>Terms &amp; conditions <small class="muted">(one per line)</small></label>
        <textarea name="invoice_terms" rows="5" placeholder="Returns accepted within 7 days with the original memo.&#10;Special orders are not returnable."><?= e($v('invoice_terms')) ?></textarea>
    </div>
    <button class="btn" type="submit"><i class="bi bi-check2"></i> <?= $isNew ? 'Create shop' : 'Save changes' ?></button>
</form>

<?php if (!$isNew && $shop['updated_at']): ?>
    <p class="muted small" style="text-align:center">Last updated <?= e(date('d M Y, h:i A', strtotime($shop['updated_at']))) ?></p>
<?php endif; ?>
</main></div></div></body></html>
