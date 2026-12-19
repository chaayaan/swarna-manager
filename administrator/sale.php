<?php
/** administrator/sale.php?id= — read-only view of one ready-made sale: shop, customer, items, payments. */
require __DIR__ . '/_init.php';
$admin = require_admin();

$id = (int)($_GET['id'] ?? 0);
$s = $db->execute_query(
    'SELECT r.*, s.shop_name, s.user_id AS owner_id, u.name AS owner
     FROM ready_made_sales r JOIN shops s ON s.id = r.shop_id JOIN users u ON u.id = s.user_id WHERE r.id = ?',
    [$id]
)->fetch_assoc();
if (!$s) {
    flash('Sale not found.', 'error');
    redirect('sales.php');
}
$items    = $db->execute_query('SELECT * FROM sale_items WHERE sale_id = ? ORDER BY id', [$id])->fetch_all(MYSQLI_ASSOC);
$payments = $db->execute_query('SELECT * FROM sales_payments WHERE sales_id = ? ORDER BY pay_date, id', [$id])->fetch_all(MYSQLI_ASSOC);
$due = calc_due($s['total_amount'], $s['paid_amount']);
$weight = array_sum(array_map(fn($i) => (float)$i['weight'], $items));
$pcs = array_sum(array_map(fn($i) => (int)$i['quantity'], $items));

$pageTitle = 'Sale #' . $s['id'];
$activeTab = 'sales';
$backUrl   = 'sales.php';
require '_header.php';
?>
<div class="detail-layout">
    <div>
        <div class="card">
            <div class="card-title"><span>Items (<?= $pcs ?> pcs)</span><span class="badge b-<?= e($s['status']) ?>"><?= e($s['status']) ?></span></div>
            <div class="table-scroll">
                <table class="data">
                    <thead><tr><th>Ornament</th><th class="num">Qty</th><th>Weight</th><th class="num">Price / vori</th><th class="num">Gold</th><th class="num">Making</th><th class="num">Total</th></tr></thead>
                    <tbody>
                    <?php foreach ($items as $i): ?>
                        <tr>
                            <td><?= e($i['ornament_name']) ?> <span class="karat"><?= e($i['karat']) ?></span></td>
                            <td class="num"><?= (int)$i['quantity'] ?></td>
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
                            <div class="muted small"><?= e($p['method']) ?> · recorded <?= e(dt($p['created_at'])) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <aside>
        <div class="card">
            <div class="calc" style="margin:0 0 14px">
                <div class="r"><span>Gold price</span><b><?= money($s['subtotal']) ?></b></div>
                <div class="r"><span>Making charge</span><b><?= money($s['making_charge']) ?></b></div>
                <div class="r"><span>Discount</span><b>− <?= money($s['discount']) ?></b></div>
                <div class="r total"><span>Total</span><b><?= money($s['total_amount']) ?></b></div>
                <div class="r"><span>Paid</span><b class="text-success"><?= money($s['paid_amount']) ?></b></div>
                <div class="r"><span>Due</span><b class="<?= $due > 0 ? 'text-danger' : '' ?>"><?= money($due) ?></b></div>
            </div>
            <div class="kv"><span>Shop</span><b><a class="text-primary" href="user.php?id=<?= (int)$s['owner_id'] ?>"><?= e($s['shop_name']) ?></a></b></div>
            <div class="kv"><span>Owner</span><b><?= e($s['owner']) ?></b></div>
            <div class="kv"><span>Customer</span><b><?= e($s['customer_name'] ?: 'Walk-in customer') ?></b></div>
            <div class="kv"><span>Phone</span><b><?= e($s['phone'] ?: '—') ?></b></div>
            <div class="kv"><span>Total weight</span><b><?= e(format_weight($weight)) ?></b></div>
            <div class="kv"><span>Sale date</span><b><?= e(dt($s['sale_date'], 'd M Y')) ?></b></div>
            <div class="kv"><span>Recorded</span><b><?= e(dt($s['created_at'])) ?></b></div>
            <div class="kv"><span>Last update</span><b><?= e(dt($s['updated_at'])) ?></b></div>
            <?php if ($s['note']): ?><div class="kv"><span>Note</span><b><?= e($s['note']) ?></b></div><?php endif; ?>
        </div>
    </aside>
</div>
<?php require '_footer.php'; ?>
