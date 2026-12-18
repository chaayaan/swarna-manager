<?php
require 'config.php';
$user = require_login();
$shop = get_shop((int)$user['id']);

$menu = [
    'Shop' => [
        ['profile.php', 'bi-person', 'ic-red', 'Profile', 'Name, photo, password'],
        ['documents.php', 'bi-folder2-open', 'ic-blue', 'My documents', 'Licences & important files'],
        ['shop.php', 'bi-shop', 'ic-amber', 'My Shop', $shop['shop_name'] ?? 'Set up your shop'],
        ['customers.php', 'bi-people', 'ic-blue', 'Customers', 'Customer list & details'],
    ],
    'Business' => [
        ['order_list.php', 'bi-receipt', 'ic-red', 'Orders', 'Custom-made orders'],
        ['sale_list.php', 'bi-bag-check', 'ic-green', 'Sales', 'Ready-made sales history'],
        ['stock.php', 'bi-gem', 'ic-amber', 'Stock', 'Ready-made items'],
        ['expense_list.php', 'bi-wallet2', 'ic-blue', 'Expenses', 'Daily shop costs'],
    ],
];

$pageTitle = 'More';
$activeTab = 'more';
require 'navbar.php';
?>
<a href="profile.php" class="card" style="display:flex;align-items:center;gap:14px">
    <?= avatar_html($user, "avatar", "background:var(--primary-soft);width:52px;height:52px;font-size:20px") ?>
    <div style="flex:1;min-width:0">
        <b><?= e($user['name']) ?></b>
        <div class="muted small"><?= e($user['email']) ?></div>
    </div>
    <?php if ($user['role'] === 'admin'): ?><span class="badge b-admin">Admin</span><?php endif; ?>
    <i class="bi bi-chevron-right chev muted"></i>
</a>

<?php foreach ($menu as $section => $items): ?>
    <div class="section-title"><?= e($section) ?></div>
    <div class="list">
        <?php foreach ($items as [$href, $icon, $color, $title, $sub]): ?>
            <a href="<?= $href ?>" class="list-item">
                <div class="li-icon <?= $color ?>"><i class="bi <?= $icon ?>"></i></div>
                <div class="grow">
                    <div class="title"><?= e($title) ?></div>
                    <div class="sub"><?= e($sub) ?></div>
                </div>
                <i class="bi bi-chevron-right chev"></i>
            </a>
        <?php endforeach; ?>
    </div>
<?php endforeach; ?>

<div class="list">
    <a href="logout.php" class="list-item" data-confirm="Log out from this device?">
        <div class="li-icon" style="background:var(--danger-soft);color:var(--danger)"><i class="bi bi-box-arrow-right"></i></div>
        <div class="grow"><div class="title text-danger">Sign out</div></div>
    </a>
</div>
<p class="muted small" style="text-align:center"><?= e(APP_NAME) ?> · v1.0</p>
</main></div></div></body></html>
