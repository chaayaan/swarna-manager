<?php
/** administrator/order.php?id= — read-only view of one order: shop, customer, items, payments. */
require __DIR__ . '/_init.php';
$admin = require_admin();

$id = (int)($_GET['id'] ?? 0);
$o = $db->execute_query(
    'SELECT o.*, s.shop_name, s.user_id AS owner_id, u.name AS owner
     FROM orders o JOIN shops s ON s.id = o.shop_id JOIN users u ON u.id = s.user_id WHERE o.id = ?',
    [$id]
)->fetch_assoc();
if (!$o) {
    flash('Order not found.', 'error');
    redirect('orders.php');
}
$items    = $db->execute_query('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$id])->fetch_all(MYSQLI_ASSOC);
$payments = $db->execute_query('SELECT * FROM order_payments WHERE order_id = ? ORDER BY pay_date, id', [$id])->fetch_all(MYSQLI_ASSOC);
$due = $o['status'] === 'cancelled' ? 0 : calc_due($o['total_amount'], $o['paid_amount']);
$weight = array_sum(array_map(fn($i) => (float)$i['weight'], $items));

$pageTitle = 'Order #' . $o['id'];
$activeTab = 'orders';
$backUrl   = 'orders.php';
require '_header.php';
?>
<div class="detail-layout">
    <div>
        <div class="card">
            <div class="card-title"><span>Ornaments (<?= count($items) ?>)</span><span class="badge b-<?= e($o['status']) ?>"><?= e($o['status']) ?></span></div>
            <div class="table-scroll">
                <table class="data">
                    <thead><tr><th>Ornament</th><th>Weight</th><th class="num">Price / vori</th><th class="num">Gold</th><th class="num">Making</th><th class="num">Total</th></tr></thead>
                    <tbody>
                    <?php foreach ($items as $i): ?>
                        <tr>
                            <td><?= e($i['ornament_name']) ?> <span class="karat"><?= e($i['karat']) ?></span></td>
                            <td style="white-space:nowrap"><?= e(format_weight($i['weight'], false)) ?><span class="sub"><?= number_format((float)$i['weight'], 3) ?> g</span></td>
                            <td class="num"><?= money($i['price_per_vori']) ?></td>
                            <td class="num"><?= money($i['gold_price']) ?></td>
                            <td class="num"><?= money($i['making_charge']) ?></td>
                            <td class="num fw"><?= money($i['line_total']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-title">Payments (<?= count($payments) ?>)</div>
            <?php if (!$payments): ?>
                <p class="muted small">No payments yet.</p>
            <?php else: ?>
                <div class="timeline">
                    <?php foreach ($payments as $p): ?>
                        <div class="tl-item">
                            <div class="row-between"><b><?= money($p['amount']) ?></b><span class="muted small"><?= e(dt($p['pay_date'], 'd M Y')) ?></span></div>
                            <div class="muted small"><?= e($p['pay_method']) ?> · recorded <?= e(dt($p['created_at'])) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <aside>
        <div class="card">
            <div class="calc" style="margin:0 0 14px">
                <div class="r"><span>Gold price</span><b><?= money($o['subtotal']) ?></b></div>
                <div class="r"><span>Making charge</span><b><?= money($o['making_charge']) ?></b></div>
                <div class="r"><span>Discount</span><b>− <?= money($o['discount']) ?></b></div>
                <div class="r total"><span>Total</span><b><?= money($o['total_amount']) ?></b></div>
                <div class="r"><span>Paid</span><b class="text-success"><?= money($o['paid_amount']) ?></b></div>
                <div class="r"><span>Due</span><b class="<?= $due > 0 ? 'text-danger' : '' ?>"><?= money($due) ?></b></div>
            </div>
            <div class="kv"><span>Shop</span><b><a class="text-primary" href="user.php?id=<?= (int)$o['owner_id'] ?>"><?= e($o['shop_name']) ?></a></b></div>
            <div class="kv"><span>Owner</span><b><?= e($o['owner']) ?></b></div>
            <div class="kv"><span>Customer</span><b><?= e($o['customer_name']) ?></b></div>
            <div class="kv"><span>Phone</span><b><?= e($o['phone'] ?: '—') ?></b></div>
            <div class="kv"><span>Address</span><b><?= e($o['address'] ?: '—') ?></b></div>
            <div class="kv"><span>Total weight</span><b><?= e(format_weight($weight)) ?></b></div>
            <div class="kv"><span>Delivery date</span><b><?= e($o['delivery_date'] ? dt($o['delivery_date'], 'd M Y') : '—') ?></b></div>
            <div class="kv"><span>Created</span><b><?= e(dt($o['created_at'])) ?></b></div>
            <div class="kv"><span>Last update</span><b><?= e(dt($o['updated_at'])) ?></b></div>
            <?php if ($o['note']): ?><div class="kv"><span>Note</span><b><?= e($o['note']) ?></b></div><?php endif; ?>
        </div>
    </aside>
</div>
<?php require '_footer.php'; ?>
