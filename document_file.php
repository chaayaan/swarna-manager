<?php
/** document_file.php — serve one of the logged-in user's documents (the folder itself is not web-accessible). */
require 'config.php';
$user = require_login();

$doc = $db->execute_query(
    'SELECT * FROM user_documents WHERE id = ? AND user_id = ?',
    [(int)($_GET['id'] ?? 0), (int)$user['id']]
)->fetch_assoc();

$file = $doc ? __DIR__ . '/' . $doc['document_path'] : '';
if (!$doc || !str_starts_with($doc['document_path'], 'uploads/documents/') || str_contains($doc['document_path'], '..') || !is_file($file)) {
    http_response_code(404);
    exit('Document not found.');
}

// Download name: "<document name>.<ext>", safe for headers
$ext  = pathinfo($doc['document_path'], PATHINFO_EXTENSION);
$utf8  = (trim(preg_replace('/[^\p{L}\p{N}\- _]+/u', '', $doc['document_name'])) ?: 'document') . '.' . $ext;
$ascii = (trim(preg_replace('/[^A-Za-z0-9\- _]+/', '', $doc['document_name'])) ?: 'document') . '.' . $ext;

// PDFs and images open in the browser; Word files (and ?download=1) download.
$inline = empty($_GET['download']) && ($doc['mime_type'] === 'application/pdf' || str_starts_with((string)$doc['mime_type'], 'image/'));

session_write_close();
header('Content-Type: ' . ($doc['mime_type'] ?: 'application/octet-stream'));
header('Content-Length: ' . filesize($file));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($utf8));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($file);
