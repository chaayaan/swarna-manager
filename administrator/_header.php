<?php
/**
 * administrator/_header.php — admin shell: PC sidebar, top bar, mobile tab strip.
 * Set before including:  $admin (from require_admin()), $pageTitle, $activeTab
 * optional: $backUrl, $appbarAction (html)
 * Close the page with:   require '_footer.php';
 */
if (!isset($admin)) { http_response_code(404); exit; }
$pageTitle    ??= 'Admin';
$activeTab    ??= '';
$backUrl      ??= null;
$appbarAction ??= '';

$adminMenu = [
    'Overview' => [
        'home'   => ['index.php', 'bi-speedometer2', 'Dashboard'],
        'logins' => ['login_logs.php', 'bi-shield-lock', 'Login log'],
    ],
    'People' => [
        'users' => ['users.php', 'bi-people', 'Users'],
        'shops' => ['shops.php', 'bi-shop', 'Shops'],
        'customers' => ['customers.php', 'bi-person-lines-fill', 'Customers'],
    ],
    'Business' => [
        'orders' => ['orders.php', 'bi-receipt', 'Orders'],
        'sales'  => ['sales.php', 'bi-bag-check', 'Sales'],
        'stock'  => ['stock.php', 'bi-gem', 'Stock'],
        'expenses' => ['expenses.php', 'bi-wallet2', 'Expenses'],
    ],
];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#F2675A">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($pageTitle) ?> · Admin · <?= e(APP_NAME) ?></title>
    <link rel="icon" href="../favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="../assets/favicon-32.png">
    <link rel="icon" type="image/png" sizes="192x192" href="../assets/icon-192.png">
    <link rel="apple-touch-icon" href="../assets/apple-touch-icon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
    <link rel="stylesheet" href="admin.css?v=<?= @filemtime(__DIR__ . '/admin.css') ?>">
    <script src="../app.js?v=<?= @filemtime(__DIR__ . '/../app.js') ?>" defer></script>
</head>
<body class="admin">
<div class="app">

<!-- ===== PC sidebar ===== -->
<aside class="sidebar">
    <a href="index.php" class="brand">
        <span class="brand-logo"><img src="../assets/logo.png" alt="" width="32" height="32"></span>
        <span><b><?= e(APP_NAME) ?></b><small>Administrator</small></span>
    </a>
    <nav class="side-nav">
        <?php foreach ($adminMenu as $group => $links): ?>
            <div class="side-group"><?= e($group) ?></div>
            <?php foreach ($links as $key => [$href, $icon, $label]): ?>
                <a href="<?= $href ?>" class="<?= $activeTab === $key ? 'active' : '' ?>"><i class="bi <?= $icon ?>"></i><?= e($label) ?></a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>
    <div class="side-user">
        <?= admin_avatar($admin) ?>
        <div class="grow"><b><?= e($admin['name']) ?></b><small><?= e($admin['email']) ?></small></div>
        <a href="logout.php" class="icon-btn" title="Sign out" data-confirm="Log out of the admin panel?"><i class="bi bi-box-arrow-right"></i></a>
    </div>
</aside>

<div class="main-col">
    <header class="appbar">
        <?php if ($backUrl): ?>
            <a href="<?= e($backUrl) ?>" class="icon-btn back" aria-label="Back"><i class="bi bi-chevron-left"></i></a>
        <?php else: ?>
            <span class="brand-logo mob-only admin-mob-logo"><img src="../assets/logo.png" alt="" width="28" height="28"></span>
        <?php endif; ?>
        <h1><?= e($pageTitle) ?></h1>
        <div class="appbar-action">
            <?= $appbarAction ?>
            <a href="logout.php" class="icon-btn mob-only" aria-label="Sign out" data-confirm="Log out of the admin panel?"><i class="bi bi-box-arrow-right"></i></a>
        </div>
    </header>

    <!-- ===== Mobile tab strip ===== -->
    <nav class="admin-tabs mob-only">
        <?php foreach ($adminMenu as $links): ?>
            <?php foreach ($links as $key => [$href, $icon, $label]): ?>
                <a href="<?= $href ?>" class="chip <?= $activeTab === $key ? 'active' : '' ?>"><i class="bi <?= $icon ?>"></i> <?= e($label) ?></a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>

<?= show_flash() ?>

<main class="content">
