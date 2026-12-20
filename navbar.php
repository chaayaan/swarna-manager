<?php
/**
 * navbar.php — app shell for PC (sidebar) and mobile (bottom tab bar).
 * Set before including:  $pageTitle, $activeTab (home|orders|sale|stock|more|customers|expenses|shop|profile)
 * optional: $backUrl, $appbarAction (html), $hideAppbar (bool)
 * Close the page with:   </main></div></div></body></html>
 */
$pageTitle    ??= APP_NAME;
$activeTab    ??= '';
$backUrl      ??= null;
$appbarAction ??= '';
$hideAppbar   ??= false;
$navUser = $user ?? null;
$navShop = isset($user['id']) ? get_shop((int)$user['id']) : null;

$tabs = [
    'home'   => ['dashboard.php', 'bi-house-door', 'bi-house-door-fill', 'Home'],
    'orders' => ['order_list.php', 'bi-receipt', 'bi-receipt-cutoff', 'Orders'],
    'sale'   => ['sale_create.php', 'bi-plus-lg', 'bi-plus-lg', 'Sell'],
    'stock'  => ['stock.php', 'bi-gem', 'bi-gem', 'Stock'],
    'more'   => ['more.php', 'bi-grid', 'bi-grid-fill', 'More'],
];

$sideMenu = [
    'Main' => [
        'home'      => ['dashboard.php', 'bi-speedometer2', 'Dashboard'],
    ],
    'Orders' => [
        'order_new' => ['order_create.php', 'bi-plus-square', 'New order'],
        'orders'    => ['order_list.php', 'bi-receipt', 'All orders'],
    ],
    'Sales' => [
        'sale'      => ['sale_create.php', 'bi-bag-plus', 'New sale'],
        'sales'     => ['sale_list.php', 'bi-bag-check', 'Sales history'],
        'stock'     => ['stock.php', 'bi-gem', 'Stock'],
    ],
    'Manage' => [
        'customers' => ['customers.php', 'bi-people', 'Customers'],
        'expenses'  => ['expense_list.php', 'bi-wallet2', 'Expenses'],
        'shop'      => ['shop.php', 'bi-shop', 'My shop'],
        'profile'   => ['profile.php', 'bi-person', 'Profile'],
    ],
];
// map sidebar keys to mobile tabs
$mobileTab = match ($activeTab) {
    'order_new' => 'orders',
    'sales' => 'sale',
    'customers', 'expenses', 'shop', 'profile' => 'more',
    default => $activeTab,
};
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#F2675A">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <title><?= e($pageTitle) ?> · <?= e(APP_NAME) ?></title>
    <link rel="icon" href="favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32.png">
    <link rel="icon" type="image/png" sizes="192x192" href="assets/icon-192.png">
    <link rel="apple-touch-icon" href="assets/apple-touch-icon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="style.css?v=<?= @filemtime(__DIR__ . '/style.css') ?>">
    <script src="app.js?v=<?= @filemtime(__DIR__ . '/app.js') ?>" defer></script>
</head>
<body>
<div class="app">

<!-- ===== PC sidebar ===== -->
<aside class="sidebar">
    <a href="dashboard.php" class="brand">
        <span class="brand-logo"><img src="assets/logo.png" alt="" width="32" height="32"></span>
        <span><b><?= e(APP_NAME) ?></b><small><?= e($navShop['shop_name'] ?? 'Jewellery shop') ?></small></span>
    </a>
    <nav class="side-nav">
        <?php foreach ($sideMenu as $group => $links): ?>
            <div class="side-group"><?= e($group) ?></div>
            <?php foreach ($links as $key => [$href, $icon, $label]): ?>
                <a href="<?= $href ?>" class="<?= $activeTab === $key ? 'active' : '' ?>"><i class="bi <?= $icon ?>"></i><?= e($label) ?></a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>
    <?php if ($navUser): ?>
        <div class="side-user">
            <?= avatar_html($navUser) ?>
            <div class="grow"><b><?= e($navUser['name']) ?></b><small><?= e($navUser['email']) ?></small></div>
            <a href="logout.php" class="icon-btn" title="Sign out" data-confirm="Log out?"><i class="bi bi-box-arrow-right"></i></a>
        </div>
    <?php endif; ?>
</aside>

<div class="main-col">
<?php if (!$hideAppbar): ?>
    <header class="appbar">
        <?php if ($backUrl): ?>
            <a href="<?= e($backUrl) ?>" class="icon-btn back" aria-label="Back"><i class="bi bi-chevron-left"></i></a>
        <?php else: ?>
            <span class="icon-btn ghost back"></span>
        <?php endif; ?>
        <h1><?= e($pageTitle) ?></h1>
        <div class="appbar-action"><?= $appbarAction ?: '<span class="icon-btn ghost"></span>' ?></div>
    </header>
<?php endif; ?>

<?= show_flash() ?>

<!-- ===== Mobile bottom tab bar ===== -->
<nav class="bottom-nav">
    <?php foreach ($tabs as $key => [$href, $icon, $iconActive, $label]): ?>
        <?php if ($key === 'sale'): ?>
            <a href="<?= $href ?>" class="nav-center <?= $mobileTab === $key ? 'active' : '' ?>" aria-label="New sale">
                <span><i class="bi <?= $icon ?>"></i></span><small><?= $label ?></small>
            </a>
        <?php else: ?>
            <a href="<?= $href ?>" class="<?= $mobileTab === $key ? 'active' : '' ?>">
                <i class="bi <?= $mobileTab === $key ? $iconActive : $icon ?>"></i><small><?= $label ?></small>
            </a>
        <?php endif; ?>
    <?php endforeach; ?>
</nav>

<main class="content<?= $hideAppbar ? ' flush' : '' ?>">
