<?php
/**
 * api/documents.php — the user's important files: licences etc. (same as documents.php)
 *   GET  ?view=active|trash  → list (trash items show when they will be purged)
 *   POST                     → upload (multipart/form-data): document_name*, expiry_date (YYYY-MM-DD), file "file"*
 *                              PDF, JPG, PNG, WEBP, DOC, DOCX — max 10 MB
 *   DELETE ?id=5             → move to trash (purged for good after DOC_TRASH_DAYS days)
 * Restore: document_restore.php · Open / download the file: document_file.php?id=5 (needs the token too)
 */
require __DIR__ . '/core/bootstrap.php';
$method = allow('GET', 'POST', 'DELETE');
$user = require_user();
$uid  = (int)$user['id'];

purge_trashed_documents();

$out = function (array $d): array {
    $exp  = $d['expiry_date'];
    $days = $exp ? (int)(new DateTime('today'))->diff(new DateTime($exp))->format('%r%a') : null;
    return [
        'id'             => (int)$d['id'],
        'document_name'  => $d['document_name'],
        'original_name'  => $d['original_name'],
        'mime_type'      => $d['mime_type'],
        'file_type'      => DOC_TYPES[$d['mime_type']] ?? pathinfo($d['document_path'], PATHINFO_EXTENSION),
        'is_image'       => str_starts_with((string)$d['mime_type'], 'image/'),
        'file_size'      => (int)$d['file_size'],
        'file_size_text' => human_size((int)$d['file_size']),
        'expiry_date'    => $exp,
        'days_to_expiry' => $days,               // negative = expired
        'is_expired'     => $days !== null && $days < 0,
        'deleted_at'     => $d['deleted_at'],
        'purge_at'       => $d['purge_at'] ?? null,
        'file_url'       => api_url('document_file.php?id=' . $d['id']),
        'download_url'   => api_url('document_file.php?id=' . $d['id'] . '&download=1'),
        'created_at'     => $d['created_at'],
    ];
};

if ($method === 'GET') {
    $view = q_str('view') === 'trash' ? 'trash' : 'active';
    $docs = $db->execute_query(
        'SELECT *, deleted_at + INTERVAL ? DAY AS purge_at FROM user_documents
         WHERE user_id = ? AND deleted_at IS ' . ($view === 'trash' ? 'NOT NULL ORDER BY deleted_at DESC' : 'NULL ORDER BY created_at DESC'),
        [DOC_TRASH_DAYS, $uid]
    )->fetch_all(MYSQLI_ASSOC);
    $trash = (int)$db->execute_query('SELECT COUNT(*) FROM user_documents WHERE user_id = ? AND deleted_at IS NOT NULL', [$uid])->fetch_column();
    respond(['view' => $view, 'trash_count' => $trash, 'trash_days' => DOC_TRASH_DAYS, 'items' => array_map($out, $docs)]);
}

if ($method === 'DELETE') {
    $id = req_id();
    $db->execute_query('UPDATE user_documents SET deleted_at = NOW() WHERE id = ? AND user_id = ? AND deleted_at IS NULL', [$id, $uid]);
    if ($db->affected_rows < 1) not_found('Document');
    respond(null, 'Moved to trash. It will be deleted permanently after ' . DOC_TRASH_DAYS . ' days.');
}

// ----- Upload -----
$name   = in_str('document_name');
$expiry = in_str('expiry_date');
$f      = $_FILES['file'] ?? null;
$ext    = null;
$mime   = null;

$errors = [];
if ($name === '') $errors[] = 'Document name is required.';
if (mb_strlen($name) > 150) $errors[] = 'Document name is too long.';
if ($expiry !== '' && !valid_date($expiry)) $errors[] = 'Invalid expiry date.';
if (!is_array($f) || !isset($f['error']) || is_array($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) $errors[] = 'Choose a file to upload (multipart field "file").';
elseif ($f['error'] !== UPLOAD_ERR_OK) $errors[] = 'File upload failed.';
elseif ($f['size'] > DOC_MAX_BYTES) $errors[] = 'File must be under ' . human_size(DOC_MAX_BYTES) . '.';
else {
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext  = DOC_TYPES[$mime] ?? null;
    if (!$ext) $errors[] = 'Allowed files: PDF, JPG, PNG, WEBP, DOC, DOCX.';
}
if ($errors) fail_validation($errors);

if (!is_dir(APP_ROOT . '/uploads/documents')) mkdir(APP_ROOT . '/uploads/documents', 0755, true);
$path = 'uploads/documents/u' . $uid . '_' . bin2hex(random_bytes(12)) . '.' . $ext;
if (!move_uploaded_file($f['tmp_name'], APP_ROOT . '/' . $path)) fail('Could not save the file.', 500, [], 'UPLOAD_FAILED');

$db->execute_query(
    'INSERT INTO user_documents (user_id, document_name, document_path, original_name, mime_type, file_size, expiry_date)
     VALUES (?, ?, ?, ?, ?, ?, ?)',
    [$uid, $name, $path, mb_substr(basename((string)$f['name']), 0, 255), $mime, (int)$f['size'], $expiry ?: null]
);
$doc = $db->execute_query('SELECT *, NULL AS purge_at FROM user_documents WHERE id = ?', [$db->insert_id])->fetch_assoc();
respond(['document' => $out($doc)], 'Document "' . $name . '" uploaded.', 201);
