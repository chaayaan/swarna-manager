<?php
/** administrator/index.php — admin dashboard */
require __DIR__ . '/_init.php';
$admin = require_admin();

$pageTitle = 'Dashboard';
$activeTab = 'home';
require '_header.php';
?>
<div class="card">
    <div class="card-title">Welcome, <?= e($admin['name']) ?></div>
    <p class="muted">Use the menu to see users, shops and the login log.</p>
</div>
<?php require '_footer.php'; ?>
