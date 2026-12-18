<?php
require 'config.php';
$user = require_login();
$uid  = (int)$user['id'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'profile') {
        $name    = post_str('name');
        $phone   = post_str('phone');
        $address = post_str('address');
        if ($name === '') $errors[] = 'Name is required.';
        if ($phone !== '' && !preg_match('/^\+?[0-9]{10,15}$/', $phone)) $errors[] = 'Enter a valid phone number.';
        if (!$errors) {
            $db->execute_query('UPDATE users SET name = ?, phone = ?, address = ? WHERE id = ?', [$name, $phone ?: null, $address ?: null, $uid]);
            flash('Profile updated.');
            redirect('profile.php');
        }
    }

    // ----- Profile photo -----
    if ($action === 'photo') {
        $f = $_FILES['photo'] ?? null;
        if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) $errors[] = 'Choose a photo first.';
        elseif ($f['error'] !== UPLOAD_ERR_OK) $errors[] = 'Photo upload failed.';
        elseif ($f['size'] > 3 * 1024 * 1024) $errors[] = 'Photo must be under 3 MB.';
        else {
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
            $ext = match ($mime) { 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', default => null };
            if (!$ext || !getimagesize($f['tmp_name'])) $errors[] = 'Only JPG, PNG or WEBP images are allowed.';
        }
        if (!$errors) {
            if (!is_dir(__DIR__ . '/uploads/profile')) mkdir(__DIR__ . '/uploads/profile', 0755, true);
            $path = 'uploads/profile/u' . $uid . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
            if (move_uploaded_file($f['tmp_name'], __DIR__ . '/' . $path)) {
                delete_upload($user['profile_image'] ?? null);
                $db->execute_query('UPDATE users SET profile_image = ? WHERE id = ?', [$path, $uid]);
                flash('Profile photo updated.');
                redirect('profile.php');
            }
            $errors[] = 'Could not save the photo.';
        }
    }

    if ($action === 'remove_photo') {
        delete_upload($user['profile_image'] ?? null);
        $db->execute_query('UPDATE users SET profile_image = NULL WHERE id = ?', [$uid]);
        flash('Profile photo removed.');
        redirect('profile.php');
    }

    if ($action === 'password') {
        $current = (string)($_POST['current'] ?? '');
        $new     = (string)($_POST['new'] ?? '');
        $confirm = (string)($_POST['confirm'] ?? '');
        $hash = $db->execute_query('SELECT password FROM users WHERE id = ?', [$uid])->fetch_column();
        if (!password_verify($current, $hash)) $errors[] = 'Current password is wrong.';
        if (strlen($new) < 6) $errors[] = 'New password must be at least 6 characters.';
        if ($new !== $confirm) $errors[] = 'New passwords do not match.';
        if (!$errors) {
            $db->execute_query('UPDATE users SET password = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $uid]);
            session_regenerate_id(true);
            flash('Password changed.');
            redirect('profile.php');
        }
    }
}

$pageTitle = 'Profile';
$activeTab = 'profile';
$backUrl   = 'more.php';
require 'navbar.php';
?>
<div class="profile-head">
    <form method="post" enctype="multipart/form-data" class="avatar-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="photo">
        <label class="avatar-edit" title="Change photo">
            <?= avatar_html($user, 'avatar lg') ?>
            <span class="avatar-cam"><i class="bi bi-camera-fill"></i></span>
            <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" hidden onchange="this.form.submit()">
        </label>
    </form>
    <?php if (!empty($user['profile_image'])): ?>
        <form method="post" style="margin:-4px 0 6px">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="remove_photo">
            <button type="submit" class="link-btn small" data-confirm="Remove your profile photo?">Remove photo</button>
        </form>
    <?php endif; ?>
    <h2><?= e($user['name']) ?></h2>
    <p class="muted small"><?= e($user['email']) ?></p>
    <span class="badge <?= $user['role'] === 'admin' ? 'b-admin' : 'b-ready' ?>" style="margin-top:6px"><?= e($user['role']) ?></span>
</div>

<?php if ($errors): ?>
    <div class="alert alert-error"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<form method="post" class="card narrow">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="profile">
    <div class="form-section"><i class="bi bi-person"></i> Personal info</div>
    <div class="field">
        <label>Full name</label>
        <input type="text" name="name" value="<?= e($user['name']) ?>" required>
    </div>
    <div class="field">
        <label>Email <small class="muted">(cannot be changed)</small></label>
        <input type="email" value="<?= e($user['email']) ?>" readonly>
    </div>
    <div class="field">
        <label>Phone</label>
        <input type="tel" name="phone" inputmode="tel" value="<?= e($user['phone']) ?>">
    </div>
    <div class="field">
        <label>Address</label>
        <textarea name="address" rows="2"><?= e($user['address']) ?></textarea>
    </div>
    <button class="btn" type="submit"><i class="bi bi-check2"></i> Save profile</button>
</form>

<a href="documents.php" class="card narrow" style="display:flex;align-items:center;gap:14px">
    <div class="li-icon ic-blue"><i class="bi bi-folder2-open"></i></div>
    <div style="flex:1;min-width:0">
        <b>My documents</b>
        <div class="muted small">Licences, certificates and other important files</div>
    </div>
    <i class="bi bi-chevron-right muted"></i>
</a>

<form method="post" class="card narrow">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="password">
    <div class="form-section"><i class="bi bi-lock"></i> Change password</div>
    <div class="field">
        <label>Current password</label>
        <input type="password" name="current" required autocomplete="current-password">
    </div>
    <div class="grid-2">
        <div class="field">
            <label>New password</label>
            <input type="password" name="new" required minlength="6" autocomplete="new-password">
        </div>
        <div class="field">
            <label>Confirm</label>
            <input type="password" name="confirm" required minlength="6" autocomplete="new-password">
        </div>
    </div>
    <button class="btn btn-outline" type="submit">Update password</button>
</form>

<p class="muted small" style="text-align:center">Member since <?= e(date('d M Y', strtotime($user['created_at']))) ?></p>
</main></div></div></body></html>
