<?php
/**
 * GET api/document_file.php?id=5[&download=1] — the file itself (Authorization: Bearer … is required).
 * PDFs and images are sent inline; Word files, or download=1, as an attachment.
 * The uploads/documents folder is not web-accessible, so this is the only way to get the file.
 */
require __DIR__ . '/core/bootstrap.php';
allow('GET');
$user = require_user();

$doc = $db->execute_query(
    'SELECT * FROM user_documents WHERE id = ? AND user_id = ?',
    [req_id(), (int)$user['id']]
)->fetch_assoc();

$file = $doc ? APP_ROOT . '/' . $doc['document_path'] : '';
if (!$doc || !str_starts_with($doc['document_path'], 'uploads/documents/') || str_contains($doc['document_path'], '..') || !is_file($file)) {
    not_found('Document');
}

$ext   = pathinfo($doc['document_path'], PATHINFO_EXTENSION);
$utf8  = (trim(preg_replace('/[^\p{L}\p{N}\- _]+/u', '', $doc['document_name'])) ?: 'document') . '.' . $ext;
$ascii = (trim(preg_replace('/[^A-Za-z0-9\- _]+/', '', $doc['document_name'])) ?: 'document') . '.' . $ext;
$inline = !q_bool('download') && ($doc['mime_type'] === 'application/pdf' || str_starts_with((string)$doc['mime_type'], 'image/'));

header_remove('Content-Type');
header('Content-Type: ' . ($doc['mime_type'] ?: 'application/octet-stream'));
header('Content-Length: ' . filesize($file));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($utf8));
header('Cache-Control: private, no-store');
readfile($file);
