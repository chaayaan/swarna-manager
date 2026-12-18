<?php
/** POST api/document_restore.php — {id}: take a document out of the trash. */
require __DIR__ . '/core/bootstrap.php';
allow('POST');
$user = require_user();

$db->execute_query(
    'UPDATE user_documents SET deleted_at = NULL WHERE id = ? AND user_id = ? AND deleted_at IS NOT NULL',
    [req_id(), (int)$user['id']]
);
if ($db->affected_rows < 1) not_found('Document in trash');
respond(null, 'Document restored.');
