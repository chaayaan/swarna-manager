<?php
/** documents.php — the user's important files (licences etc.). Delete = soft delete, purged after DOC_TRASH_DAYS. */
require 'config.php';
$user = require_login();
$uid  = (int)$user['id'];
$errors = [];

purge_trashed_documents();

$view = ($_GET['view'] ?? '') === 'trash' ? 'trash' : 'active';
$self = 'documents.php' . ($view === 'trash' ? '?view=trash' : '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $docId  = (int)($_POST['id'] ?? 0);

    // ----- Upload -----
    if ($action === 'upload') {
        $name   = post_str('document_name');
        $expiry = post_str('expiry_date');
        $f      = $_FILES['file'] ?? null;
        $ext    = null;
        $mime   = null;

        if ($name === '') $errors[] = 'Document name is required.';
        if (mb_strlen($name) > 150) $errors[] = 'Document name is too long.';
        if ($expiry !== '' && !DateTime::createFromFormat('Y-m-d', $expiry)) $errors[] = 'Invalid expiry date.';
        if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) $errors[] = 'Choose a file to upload.';
        elseif ($f['error'] !== UPLOAD_ERR_OK) $errors[] = 'File upload failed.';
        elseif ($f['size'] > DOC_MAX_BYTES) $errors[] = 'File must be under ' . human_size(DOC_MAX_BYTES) . '.';
        else {
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
            $ext  = DOC_TYPES[$mime] ?? null;
            if (!$ext) $errors[] = 'Allowed files: PDF, JPG, PNG, WEBP, DOC, DOCX.';
        }

        if (!$errors) {
            if (!is_dir(__DIR__ . '/uploads/documents')) mkdir(__DIR__ . '/uploads/documents', 0755, true);
            $path = 'uploads/documents/u' . $uid . '_' . bin2hex(random_bytes(12)) . '.' . $ext;
            if (move_uploaded_file($f['tmp_name'], __DIR__ . '/' . $path)) {
                $db->execute_query(
                    'INSERT INTO user_documents (user_id, document_name, document_path, original_name, mime_type, file_size, expiry_date)
                     VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$uid, $name, $path, mb_substr(basename((string)$f['name']), 0, 255), $mime, (int)$f['size'], $expiry ?: null]
                );
                flash('Document "' . $name . '" uploaded.');
                redirect('documents.php');
            }
            $errors[] = 'Could not save the file.';
        }
    }

    // ----- Soft delete (move to trash) -----
    if ($action === 'delete') {
        $db->execute_query('UPDATE user_documents SET deleted_at = NOW() WHERE id = ? AND user_id = ? AND deleted_at IS NULL', [$docId, $uid]);
        flash('Moved to trash. It will be deleted permanently after ' . DOC_TRASH_DAYS . ' days.');
        redirect('documents.php');
    }

    // ----- Restore from trash -----
    if ($action === 'restore') {
        $db->execute_query('UPDATE user_documents SET deleted_at = NULL WHERE id = ? AND user_id = ? AND deleted_at IS NOT NULL', [$docId, $uid]);
        flash('Document restored.');
        redirect('documents.php?view=trash');
    }
}

$docs = $db->execute_query(
    'SELECT *, deleted_at + INTERVAL ? DAY AS purge_at FROM user_documents
     WHERE user_id = ? AND deleted_at IS ' . ($view === 'trash' ? 'NOT NULL ORDER BY deleted_at DESC' : 'NULL ORDER BY created_at DESC'),
    [DOC_TRASH_DAYS, $uid]
)->fetch_all(MYSQLI_ASSOC);
$trashCount = (int)$db->execute_query('SELECT COUNT(*) FROM user_documents WHERE user_id = ? AND deleted_at IS NOT NULL', [$uid])->fetch_column();

/** [icon class, colour class] for a file type */
$docIcon = fn(?string $mime): array => match (true) {
    $mime === 'application/pdf'              => ['bi-file-earmark-pdf', 'ic-red'],
    str_starts_with((string)$mime, 'image/') => ['bi-file-earmark-image', 'ic-green'],
    str_contains((string)$mime, 'word')      => ['bi-file-earmark-word', 'ic-blue'],
    default                                  => ['bi-file-earmark', 'ic-amber'],
};

$pageTitle = 'My documents';
$activeTab = 'profile';
$backUrl   = 'profile.php';
require 'navbar.php';
?>
<?php if ($errors): ?>
    <div class="alert alert-error"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div class="narrow">
    <div class="chips">
        <a href="documents.php" class="chip <?= $view === 'active' ? 'active' : '' ?>"><i class="bi bi-folder2"></i> Documents</a>
        <a href="documents.php?view=trash" class="chip <?= $view === 'trash' ? 'active' : '' ?>"><i class="bi bi-trash3"></i> Trash<?= $trashCount ? " ($trashCount)" : '' ?></a>
    </div>

    <?php if ($view === 'active'): ?>
        <form method="post" enctype="multipart/form-data" class="card">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="upload">
            <div class="form-section"><i class="bi bi-cloud-arrow-up"></i> Upload a document</div>
            <div class="grid-desk-2">
                <div class="field">
                    <label>Document name <span class="req">*</span></label>
                    <input type="text" name="document_name" maxlength="150" placeholder="e.g. Trade licence 2026" value="<?= e(old('document_name')) ?>" required>
                </div>
                <div class="field">
                    <label>Expiry date <small class="muted">(optional)</small></label>
                    <input type="date" name="expiry_date" value="<?= e(old('expiry_date')) ?>">
                </div>
            </div>
            <label class="upload field">
                <span class="ph"><i class="bi bi-paperclip"></i></span>
                <div style="min-width:0">
                    <b class="small" data-file-name>Choose file</b>
                    <div class="muted small">PDF, JPG, PNG, WEBP, DOC, DOCX · max <?= human_size(DOC_MAX_BYTES) ?></div>
                </div>
                <input type="file" name="file" required data-file-label
                       accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,application/pdf,image/jpeg,image/png,image/webp">
            </label>
            <button class="btn" type="submit"><i class="bi bi-upload"></i> Upload</button>
        </form>
    <?php else: ?>
        <div class="lock-note"><i class="bi bi-info-circle"></i> Documents in the trash are deleted permanently <?= DOC_TRASH_DAYS ?> days after you delete them. Restore one to keep it.</div>
    <?php endif; ?>

    <?php if (!$docs): ?>
        <div class="empty">
            <i class="bi <?= $view === 'trash' ? 'bi-trash3' : 'bi-folder2-open' ?>"></i>
            <b><?= $view === 'trash' ? 'Trash is empty' : 'No documents yet' ?></b>
            <?= $view === 'trash' ? 'Deleted documents appear here for ' . DOC_TRASH_DAYS . ' days.' : 'Upload your licences, certificates and other important files.' ?>
        </div>
    <?php else: ?>
        <div class="list">
            <?php foreach ($docs as $d):
                $fileUrl = 'document_file.php?id=' . (int)$d['id'];
                $expiry  = $d['expiry_date'] ? strtotime($d['expiry_date']) : null;
                $daysToExpiry = $expiry ? (int)floor(($expiry - strtotime('today')) / 86400) : null;
                [$icon, $color] = $docIcon($d['mime_type']);
            ?>
                <div class="list-item doc-item">
                    <?php if (str_starts_with((string)$d['mime_type'], 'image/')): ?>
                        <a href="<?= e($fileUrl) ?>" target="_blank" rel="noopener" class="doc-thumb" title="Open image">
                            <img src="<?= e($fileUrl) ?>" alt="<?= e($d['document_name']) ?>" loading="lazy"
                                 onerror="this.parentNode.classList.add('broken');this.remove()">
                            <i class="bi bi-file-earmark-image"></i>
                        </a>
                    <?php else: ?>
                        <a href="<?= e($fileUrl) ?>" target="_blank" rel="noopener" class="li-icon doc-type <?= $color ?>" title="<?= e(strtoupper(pathinfo($d['document_path'], PATHINFO_EXTENSION))) ?> file">
                            <i class="bi <?= $icon ?>"></i>
                            <span class="doc-ext"><?= e(strtoupper(pathinfo($d['document_path'], PATHINFO_EXTENSION))) ?></span>
                        </a>
                    <?php endif; ?>
                    <a href="<?= e($fileUrl) ?>" target="_blank" rel="noopener" class="grow">
                        <div class="title"><?= e($d['document_name']) ?></div>
                        <div class="sub">
                            <?= e(human_size((int)$d['file_size'])) ?> · <?= e(date('d M Y', strtotime($d['created_at']))) ?>
                            <?php if ($view === 'active' && $expiry): ?>
                                · <span class="<?= $daysToExpiry < 0 ? 'text-danger' : ($daysToExpiry <= 30 ? 'text-warn' : '') ?>">
                                    <?= $daysToExpiry < 0 ? 'Expired' : 'Expires' ?> <?= e(date('d M Y', $expiry)) ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ($view === 'trash'):
                            $left = max(0, (int)ceil((strtotime($d['purge_at']) - time()) / 86400)); ?>
                            <div class="sub text-danger">Deletes permanently in <?= $left ?> day<?= $left === 1 ? '' : 's' ?> (<?= e(date('d M Y', strtotime($d['purge_at']))) ?>)</div>
                        <?php endif; ?>
                    </a>
                    <div class="doc-actions">
                        <a href="<?= e($fileUrl) ?>&amp;download=1" class="icon-btn" title="Download"><i class="bi bi-download"></i></a>
                        <form method="post" style="margin:0">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                            <?php if ($view === 'active'): ?>
                                <input type="hidden" name="action" value="delete">
                                <button class="icon-btn doc-del" type="submit" title="Delete"
                                        data-confirm="Move &quot;<?= e($d['document_name']) ?>&quot; to trash? It will be deleted permanently after <?= DOC_TRASH_DAYS ?> days."><i class="bi bi-trash3"></i></button>
                            <?php else: ?>
                                <input type="hidden" name="action" value="restore">
                                <button class="icon-btn primary" type="submit" title="Restore"><i class="bi bi-arrow-counterclockwise"></i></button>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
</main></div></div></body></html>
