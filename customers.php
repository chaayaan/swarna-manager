<?php
/** customers.php — list, add, edit, delete customers (one page) */
require 'config.php';
$user = require_login();
$shop = require_shop((int)$user['id']);
$sid  = (int)$shop['id'];
$uid  = (int)$user['id'];
$errors = [];

$editId = (int)($_GET['edit'] ?? 0);
$edit = $editId
    ? $db->execute_query('SELECT * FROM customers WHERE id = ? AND shop_id = ?', [$editId, $sid])->fetch_assoc()
    : null;
$showForm = isset($_GET['new']) || $edit;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $id = (int)$_POST['id'];
        $db->execute_query('DELETE FROM customers WHERE id = ? AND shop_id = ?', [$id, $sid]);
        flash('Customer deleted. Their orders and sales are kept.');
        redirect('customers.php');
    }

    if ($action === 'save') {
        $id      = (int)($_POST['id'] ?? 0);
        $name    = post_str('customer_name');
        $phone   = post_str('phone');
        $address = post_str('address');
        $nid     = post_str('nid');
        $email   = post_str('email');

        if ($name === '') $errors[] = 'Customer name is required.';
        if ($phone !== '' && !preg_match('/^\+?[0-9]{10,15}$/', $phone)) $errors[] = 'Enter a valid phone number.';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email.';

        if (!$errors) {
            $vals = [$name, $phone ?: null, $address ?: null, $nid ?: null, $email ?: null];
            if ($id) {
                $db->execute_query(
                    'UPDATE customers SET customer_name = ?, phone = ?, address = ?, nid = ?, email = ? WHERE id = ? AND shop_id = ?',
                    [...$vals, $id, $sid]
                );
                flash('Customer updated.');
            } else {
                $db->execute_query(
                    'INSERT INTO customers (customer_name, phone, address, nid, email, user_id, shop_id) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [...$vals, $uid, $sid]
                );
                flash('Customer added.');
            }
            redirect('customers.php');
        }
        $showForm = true;
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$like = '%' . $q . '%';
$customers = $db->execute_query(
    'SELECT c.*,
            (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id) AS order_count,
            (SELECT COALESCE(SUM(o.total_amount - o.paid_amount),0) FROM orders o WHERE o.customer_id = c.id AND o.status <> \'cancelled\')
          + (SELECT COALESCE(SUM(s.total_amount - s.paid_amount),0) FROM ready_made_sales s WHERE s.customer_id = c.id) AS due
     FROM customers c
     WHERE c.shop_id = ? AND (c.customer_name LIKE ? OR c.phone LIKE ? OR c.nid LIKE ?)
     ORDER BY c.customer_name LIMIT 200',
    [$sid, $like, $like, $like]
)->fetch_all(MYSQLI_ASSOC);

$f = fn(string $k) => $_SERVER['REQUEST_METHOD'] === 'POST' ? old($k) : (string)($edit[$k] ?? '');

$pageTitle = $showForm ? ($edit ? 'Edit customer' : 'New customer') : 'Customers';
$activeTab = 'customers';
$backUrl   = $showForm ? 'customers.php' : 'more.php';
$appbarAction = $showForm ? '' : '<a href="customers.php?new=1" class="btn btn-sm desk-only"><i class="bi bi-person-plus"></i> Add customer</a><a href="customers.php?new=1" class="icon-btn primary mob-only" aria-label="Add"><i class="bi bi-person-plus"></i></a>';
require 'navbar.php';
?>

<?php if ($showForm): ?>
    <?php if ($errors): ?>
        <div class="alert alert-error"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>
    <form method="post" class="card narrow">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
        <div class="field">
            <label>Name <span class="req">*</span></label>
            <input type="text" name="customer_name" value="<?= e($f('customer_name')) ?>" required>
        </div>
        <div class="grid-2">
            <div class="field">
                <label>Phone</label>
                <input type="tel" name="phone" inputmode="tel" value="<?= e($f('phone')) ?>">
            </div>
            <div class="field">
                <label>NID</label>
                <input type="text" name="nid" inputmode="numeric" value="<?= e($f('nid')) ?>">
            </div>
        </div>
        <div class="field">
            <label>Email</label>
            <input type="email" name="email" inputmode="email" value="<?= e($f('email')) ?>">
        </div>
        <div class="field">
            <label>Address</label>
            <textarea name="address" rows="2"><?= e($f('address')) ?></textarea>
        </div>
        <button class="btn" type="submit"><i class="bi bi-check2"></i> <?= $edit ? 'Save changes' : 'Add customer' ?></button>
    </form>
    <?php if ($edit): ?>
        <form method="post" class="narrow">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
            <button class="btn btn-danger" type="submit" data-confirm="Delete this customer?"><i class="bi bi-trash"></i> Delete customer</button>
        </form>
    <?php endif; ?>

<?php else: ?>
    <form class="search" method="get">
        <i class="bi bi-search"></i>
        <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, phone or NID">
    </form>

    <?php if (!$customers): ?>
        <div class="empty"><i class="bi bi-people"></i><b>No customers found</b>Customers are also added automatically from orders and sales.</div>
    <?php else: ?>
        <div class="table-card desk-only">
            <table class="data">
                <thead><tr><th>Name</th><th>Phone</th><th>NID</th><th>Email</th><th>Address</th><th class="num">Orders</th><th class="num">Due</th></tr></thead>
                <tbody>
                <?php foreach ($customers as $c): ?>
                    <tr data-href="customers.php?edit=<?= $c['id'] ?>">
                        <td class="fw"><?= e($c['customer_name']) ?></td>
                        <td><?= e($c['phone'] ?: '—') ?></td>
                        <td><?= e($c['nid'] ?: '—') ?></td>
                        <td><?= e($c['email'] ?: '—') ?></td>
                        <td><?= e($c['address'] ?: '—') ?></td>
                        <td class="num"><?= (int)$c['order_count'] ?></td>
                        <td class="num <?= (float)$c['due'] > 0 ? 'text-danger fw' : '' ?>"><?= money($c['due']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="list mob-only">
            <?php foreach ($customers as $c): ?>
                <a class="list-item" href="customers.php?edit=<?= $c['id'] ?>">
                    <div class="avatar" style="background:var(--primary-soft)"><?= e(mb_strtoupper(mb_substr($c['customer_name'], 0, 1))) ?></div>
                    <div class="grow">
                        <div class="title"><?= e($c['customer_name']) ?></div>
                        <div class="sub"><?= e($c['phone'] ?: 'No phone') ?> · <?= (int)$c['order_count'] ?> orders</div>
                    </div>
                    <div class="end">
                        <?php if ((float)$c['due'] > 0): ?>
                            <b class="text-danger"><?= money($c['due']) ?></b><small class="muted">due</small>
                        <?php else: ?>
                            <i class="bi bi-chevron-right chev"></i>
                        <?php endif; ?>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <a href="customers.php?new=1" class="fab" aria-label="Add customer"><i class="bi bi-plus-lg"></i></a>
<?php endif; ?>
</main></div></div></body></html>
