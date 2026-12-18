<?php
/** sale_update.php — edit sale items (stock adjusted), payments, print invoice (locked once fully paid) */
require 'config.php';
require 'weight_helper.php';
$user = require_login();
$shop = require_shop((int)$user['id']);
$sid  = (int)$shop['id'];
$uid  = (int)$user['id'];
$id   = (int)($_GET['id'] ?? 0);

$sale = $db->execute_query('SELECT * FROM ready_made_sales WHERE id = ? AND shop_id = ?', [$id, $sid])->fetch_assoc();
if (!$sale) {
    flash('Sale not found.', 'error');
    redirect('sale_list.php');
}
$items = $db->execute_query('SELECT * FROM sale_items WHERE sale_id = ? ORDER BY id', [$id])->fetch_all(MYSQLI_ASSOC);

// Fully paid sales are locked
$editLocked = (float)$sale['total_amount'] > 0 && calc_due($sale['total_amount'], $sale['paid_amount']) <= 0;

// qty of each stock item already inside this sale (they count as available while editing)
$oldQty = [];
foreach ($items as $it) $oldQty[$it['sales_item_id']] = ($oldQty[$it['sales_item_id']] ?? 0) + (int)$it['quantity'];

$stock = $db->execute_query(
    'SELECT id, ornament_name, karat, weight, total_quantity - sale_qty AS available
     FROM sales_items_stock WHERE shop_id = ? ORDER BY ornament_name',
    [$sid]
)->fetch_all(MYSQLI_ASSOC);
$stock = array_values(array_filter(array_map(function ($s) use ($oldQty) {
    $s['available'] = (int)$s['available'] + ($oldQty[$s['id']] ?? 0);
    return $s;
}, $stock), fn($s) => $s['available'] > 0));

/** One sale line. $i = index or "__i__" for the JS template. */
$renderRow = function (string|int $i, array $r = []) use ($stock): string {
    $opts = '<option value="" data-weight="0">Select item…</option>';
    foreach ($stock as $s) {
        $sel = (int)($r['sales_item_id'] ?? 0) === (int)$s['id'] ? ' selected' : '';
        $opts .= '<option value="' . $s['id'] . '" data-weight="' . e($s['weight']) . '" data-karat="' . e($s['karat']) . '" data-available="' . (int)$s['available'] . '"' . $sel . '>'
            . e($s['ornament_name']) . ' · ' . e($s['karat']) . ' · ' . e(format_weight($s['weight'], false)) . ' · ' . (int)$s['available'] . ' avail.</option>';
    }
    return '<div class="item-row" data-row>
        <div class="item-row-head"><span class="no">1</span><span class="karat" data-row-out="karat">—</span>
            <span class="line-total">' . CURRENCY . ' <span data-row-out="total">0.00</span></span>
            <button type="button" class="icon-btn" data-remove-row title="Remove"><i class="bi bi-x-lg"></i></button></div>
        <div class="item-fields sale">
            <div class="field f-full f-stock"><label>Stock item</label><select data-f="stock" name="items[' . $i . '][sales_item_id]">' . $opts . '</select></div>
            <div class="field"><label>Qty</label>
                <input type="number" data-f="qty" name="items[' . $i . '][quantity]" inputmode="numeric" min="1" value="' . e($r['quantity'] ?? '1') . '"></div>
            <div class="field"><label>Price / vori</label>
                <input type="number" data-f="ppv" name="items[' . $i . '][price_per_vori]" inputmode="decimal" step="0.01" min="0" value="' . e($r['price_per_vori'] ?? '') . '"></div>
            <div class="field"><label>Making charge</label>
                <input type="number" data-f="making" name="items[' . $i . '][making_charge]" inputmode="decimal" step="0.01" min="0" value="' . e($r['making_charge'] ?? '0') . '"></div>
            <div class="field"><label>Weight</label><div class="readonly-box" data-row-out="weight">—</div></div>
        </div>
    </div>';
};

/** Recalculate paid_amount + status from payments. */
$syncPaid = function () use ($db, $id): void {
    $paid = (float)$db->execute_query('SELECT COALESCE(SUM(amount),0) FROM sales_payments WHERE sales_id = ?', [$id])->fetch_column();
    $total = (float)$db->execute_query('SELECT total_amount FROM ready_made_sales WHERE id = ?', [$id])->fetch_column();
    $db->execute_query('UPDATE ready_made_sales SET paid_amount = ?, status = ? WHERE id = ?', [$paid, payment_status($total, $paid), $id]);
};

$self = "sale_update.php?id=$id";
$errors = [];
$rows = $items ?: [[]];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ----- Update sale + items -----
    if ($action === 'update' && $editLocked) {
        flash('This sale is fully paid and locked.', 'error');
        redirect($self);
    }
    if ($action === 'update') {
        $name     = post_str('customer_name');
        $phone    = post_str('phone');
        $discount = post_num('discount');
        $date     = post_str('sale_date');
        $note     = post_str('note');
        if (!DateTime::createFromFormat('Y-m-d', $date)) $errors[] = 'Invalid date.';
        if ($phone !== '' && !preg_match('/^\+?[0-9]{10,15}$/', $phone)) $errors[] = 'Enter a valid phone number.';

        $rows = [];
        foreach ((array)($_POST['items'] ?? []) as $r) {
            if (!is_array($r) || empty($r['sales_item_id'])) continue;
            $rows[] = [
                'sales_item_id'  => (int)$r['sales_item_id'],
                'quantity'       => max(1, (int)($r['quantity'] ?? 1)),
                'price_per_vori' => max(0, round((float)($r['price_per_vori'] ?? 0), 2)),
                'making_charge'  => max(0, round((float)($r['making_charge'] ?? 0), 2)),
            ];
        }
        if (!$rows) { $errors[] = 'A sale needs at least one item.'; $rows = [[]]; }
        foreach ($rows as $n => $r) {
            if (($r['price_per_vori'] ?? 1) <= 0) $errors[] = 'Item ' . ($n + 1) . ': enter price per vori.';
        }

        if (!$errors) {
            $db->begin_transaction();
            try {
                $need = [];
                foreach ($rows as $r) $need[$r['sales_item_id']] = ($need[$r['sales_item_id']] ?? 0) + $r['quantity'];

                // lock every stock row involved, then give back the old quantities
                $allIds = array_unique(array_merge(array_keys($need), array_keys($oldQty)));
                $locked = [];
                foreach ($allIds as $stockId) {
                    $it = $db->execute_query('SELECT * FROM sales_items_stock WHERE id = ? AND shop_id = ? FOR UPDATE', [$stockId, $sid])->fetch_assoc();
                    if ($it) $locked[$stockId] = $it;
                }
                foreach ($oldQty as $stockId => $q) {
                    $db->execute_query('UPDATE sales_items_stock SET sale_qty = GREATEST(0, CAST(sale_qty AS SIGNED) - ?) WHERE id = ?', [$q, $stockId]);
                }
                foreach ($need as $stockId => $q) {
                    if (!isset($locked[$stockId])) { $errors[] = 'A selected item was not found.'; continue; }
                    $avail = (int)$locked[$stockId]['total_quantity'] - (int)$locked[$stockId]['sale_qty'] + ($oldQty[$stockId] ?? 0);
                    if ($q > $avail) $errors[] = "{$locked[$stockId]['ornament_name']}: only $avail piece(s) available.";
                }

                $subtotal = 0.0;
                $makingSum = 0.0;
                if (!$errors) {
                    foreach ($rows as &$r) {
                        $it = $locked[$r['sales_item_id']];
                        $r['ornament_name'] = $it['ornament_name'];
                        $r['karat']      = $it['karat'];
                        $r['weight']     = round((float)$it['weight'] * $r['quantity'], 5);
                        $r['gold_price'] = calc_subtotal($r['weight'], $r['price_per_vori']);
                        $r['line_total'] = round($r['gold_price'] + $r['making_charge'], 2);
                        $subtotal  += $r['gold_price'];
                        $makingSum += $r['making_charge'];
                    }
                    unset($r);
                }
                $total = calc_total($subtotal, $makingSum, $discount);
                if (!$errors && $total < (float)$sale['paid_amount']) {
                    $errors[] = 'Total (' . money($total) . ') cannot be less than already paid (' . money($sale['paid_amount']) . ').';
                }

                if ($errors) {
                    $db->rollback();
                } else {
                    $db->execute_query('DELETE FROM sale_items WHERE sale_id = ?', [$id]);
                    foreach ($rows as $r) {
                        $db->execute_query(
                            'INSERT INTO sale_items (user_id, shop_id, sale_id, sales_item_id, ornament_name, karat, quantity, weight,
                                                     price_per_vori, gold_price, making_charge, line_total)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                            [$uid, $sid, $id, $r['sales_item_id'], $r['ornament_name'], $r['karat'], $r['quantity'], $r['weight'],
                             $r['price_per_vori'], $r['gold_price'], $r['making_charge'], $r['line_total']]
                        );
                    }
                    foreach ($need as $stockId => $q) {
                        $db->execute_query('UPDATE sales_items_stock SET sale_qty = sale_qty + ? WHERE id = ?', [$q, $stockId]);
                    }
                    $db->execute_query(
                        'UPDATE ready_made_sales SET customer_name = ?, phone = ?, subtotal = ?, making_charge = ?, discount = ?,
                                total_amount = ?, status = ?, sale_date = ?, note = ? WHERE id = ? AND shop_id = ?',
                        [$name ?: null, $phone ?: null, $subtotal, $makingSum, $discount, $total,
                         payment_status($total, $sale['paid_amount']), $date, $note ?: null, $id, $sid]
                    );
                    $db->commit();
                    flash('Sale updated.');
                    redirect($self);
                }
            } catch (Throwable $ex) {
                $db->rollback();
                error_log($ex->getMessage());
                $errors[] = 'Could not update the sale. Please try again.';
            }
        }
    }

    // ----- Add payment -----
    if ($action === 'add_payment') {
        $amount = post_num('amount');
        $method = post_str('method');
        $date   = post_str('pay_date') ?: date('Y-m-d');
        $due    = calc_due($sale['total_amount'], $sale['paid_amount']);
        if (!in_array($method, PAY_METHODS, true)) $method = 'Cash';
        if (!DateTime::createFromFormat('Y-m-d', $date)) $date = date('Y-m-d');

        if ($amount <= 0) $errors[] = 'Enter a payment amount.';
        elseif ($amount > $due) $errors[] = 'Payment cannot be more than the due (' . money($due) . ').';

        if (!$errors) {
            $db->execute_query(
                'INSERT INTO sales_payments (user_id, sales_id, amount, pay_date, method) VALUES (?, ?, ?, ?, ?)',
                [$uid, $id, $amount, $date, $method]
            );
            $syncPaid();
            flash('Payment of ' . money($amount) . ' received.');
            redirect($self);
        }
    }

}

$payments = $db->execute_query('SELECT * FROM sales_payments WHERE sales_id = ? ORDER BY pay_date DESC, id DESC', [$id])->fetch_all(MYSQLI_ASSOC);
$due      = calc_due($sale['total_amount'], $sale['paid_amount']);
$percent  = (float)$sale['total_amount'] > 0 ? min(100, round($sale['paid_amount'] / $sale['total_amount'] * 100)) : 0;
$totalWeight = array_sum(array_column($items, 'weight'));
$isUpdatePost = ($_POST['action'] ?? '') === 'update';
$v = fn(string $k) => $isUpdatePost ? old($k) : (string)($sale[$k] ?? '');

$pageTitle = 'Sale #' . $id;
$activeTab = 'sales';
$backUrl   = 'sale_list.php';
$appbarAction = '<button type="button" class="icon-btn primary" onclick="window.print()" title="Print invoice"><i class="bi bi-printer"></i></button>';
require 'navbar.php';
?>
<?php if ($errors): ?>
    <div class="alert alert-error"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div class="detail-layout">
    <form method="post" data-calc data-paid="<?= e($sale['paid_amount']) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update">
        <?php if ($editLocked): ?>
            <div class="lock-note"><i class="bi bi-lock-fill"></i> This sale is fully paid and locked.</div>
        <?php endif; ?>
        <fieldset class="plain" <?= $editLocked ? 'disabled' : '' ?>>

        <div class="card" data-items data-next="<?= count($rows) ?>">
            <div class="items-head">
                <div class="form-section"><i class="bi bi-gem"></i> Items</div>
                <span class="muted small"><span data-out="count">0</span> item(s)</span>
            </div>
            <div data-items-list>
                <?php foreach (array_values($rows) as $i => $r) echo $renderRow($i, $r); ?>
            </div>
        </div>

        <div class="card">
            <div class="form-section"><i class="bi bi-person"></i> Customer &amp; details</div>
            <div class="grid-desk-2">
                <div class="field">
                    <label>Customer name</label>
                    <input type="text" name="customer_name" value="<?= e($v('customer_name')) ?>">
                </div>
                <div class="field">
                    <label>Phone</label>
                    <input type="tel" name="phone" inputmode="tel" value="<?= e($v('phone')) ?>">
                </div>
                <div class="field">
                    <label>Sale date</label>
                    <input type="date" name="sale_date" value="<?= e($v('sale_date')) ?>">
                </div>
                <div class="field">
                    <label>Discount</label>
                    <input type="number" name="discount" inputmode="decimal" step="0.01" min="0" value="<?= e($v('discount')) ?>">
                </div>
            </div>
            <div class="field">
                <label>Note</label>
                <input type="text" name="note" value="<?= e($v('note')) ?>">
            </div>
            <div class="calc">
                <div class="r"><span>Total weight</span><b data-out="weight_text">—</b></div>
                <div class="r"><span>Gold price</span><b><?= CURRENCY ?> <span data-out="subtotal">0.00</span></b></div>
                <div class="r"><span>+ Making</span><b><?= CURRENCY ?> <span data-out="making">0.00</span></b></div>
                <div class="r"><span>− Discount</span><b><?= CURRENCY ?> <span data-out="discount">0.00</span></b></div>
                <div class="r total"><span>New total</span><b><?= CURRENCY ?> <span data-out="total">0.00</span></b></div>
                <div class="r"><span>Paid</span><b class="text-success"><?= CURRENCY ?> <span data-out="paid">0.00</span></b></div>
                <div class="r"><span>Due</span><b class="text-danger"><?= CURRENCY ?> <span data-out="due">0.00</span></b></div>
            </div>
            <?php if (!$editLocked): ?>
                <button class="btn" type="submit"><i class="bi bi-check2"></i> Save changes</button>
            <?php endif; ?>
        </div>
        </fieldset>
    </form>

    <aside>
        <div class="card">
            <div class="row-between">
                <div>
                    <div class="muted small"><?= e(date('d M Y', strtotime($sale['sale_date']))) ?></div>
                    <h3 style="font-size:17px"><?= e($sale['customer_name'] ?: 'Walk-in customer') ?></h3>
                    <div class="muted small"><?= array_sum($oldQty) ?> pcs · <?= e(format_weight($totalWeight)) ?></div>
                </div>
                <span class="badge b-<?= e($sale['status']) ?>"><?= e($sale['status']) ?></span>
            </div>
            <div class="progress"><span style="width:<?= $percent ?>%"></span></div>
            <div class="row-between small">
                <span class="muted">Paid <b class="text-success"><?= money($sale['paid_amount']) ?></b></span>
                <span class="muted">of <b style="color:var(--text)"><?= money($sale['total_amount']) ?></b></span>
            </div>
            <div class="row-between mt">
                <div>
                    <div class="muted small">Due amount</div>
                    <div style="font-size:22px;font-weight:700" class="<?= $due > 0 ? 'text-danger' : 'text-success' ?>"><?= money($due) ?></div>
                </div>
                <div style="display:flex;gap:8px">
                    <?php if ($sale['phone']): ?>
                        <a href="tel:<?= e($sale['phone']) ?>" class="icon-btn primary" style="background:var(--primary-soft)"><i class="bi bi-telephone"></i></a>
                    <?php endif; ?>
                    <button type="button" onclick="window.print()" class="icon-btn primary" style="background:var(--primary-soft)" title="Print"><i class="bi bi-printer"></i></button>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-title">Payments <span class="muted small"><?= count($payments) ?> record(s)</span></div>
            <?php if ($payments): ?>
                <div class="timeline">
                    <?php foreach ($payments as $p): ?>
                        <div class="tl-item">
                            <b><?= money($p['amount']) ?></b>
                            <div class="muted small"><?= e($p['method']) ?> · <?= e(date('d M Y', strtotime($p['pay_date']))) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="muted small" style="margin-bottom:12px">No payments yet.</p>
            <?php endif; ?>

            <?php if ($due > 0): ?>
                <form method="post" style="border-top:1px dashed var(--border);padding-top:14px"
                      data-confirm-submit="Receive a payment of <?= e(CURRENCY) ?> {amount:money} by {method}?"
                      data-confirm-extra-when="amount:<?= e(number_format($due, 2, '.', '')) ?>"
                      data-confirm-extra="This clears the full due. The sale will be locked after this payment.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add_payment">
                    <div class="grid-2">
                        <div class="field">
                            <label>Amount</label>
                            <input type="number" name="amount" inputmode="decimal" step="0.01" min="0.01" max="<?= $due ?>" value="<?= $due ?>" required>
                        </div>
                        <div class="field">
                            <label>Method</label>
                            <select name="method"><?php foreach (PAY_METHODS as $m): ?><option><?= $m ?></option><?php endforeach; ?></select>
                        </div>
                    </div>
                    <div class="field">
                        <label>Date</label>
                        <input type="date" name="pay_date" value="<?= date('Y-m-d') ?>">
                    </div>
                    <button class="btn" type="submit"><i class="bi bi-plus-circle"></i> Add payment</button>
                </form>
            <?php else: ?>
                <div class="badge b-paid" style="font-size:12px;padding:6px 12px"><i class="bi bi-check-circle"></i> Fully paid</div>
            <?php endif; ?>
        </div>
    </aside>
</div>

<!-- ===== Printable memo ===== -->
<?php
$memo = [
    'title'    => 'INVOICE',
    'no'       => 'INV-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT),
    'date'     => date('d M Y', strtotime($sale['sale_date'])),
    'status'   => payment_status($sale['total_amount'], $sale['paid_amount']),
    'extra'    => [],
    'customer' => ['name' => $sale['customer_name'], 'phone' => $sale['phone']],
    'show_qty' => true,
    'items'    => array_map(fn($it) => [
        'name' => $it['ornament_name'], 'karat' => $it['karat'], 'qty' => $it['quantity'], 'weight' => $it['weight'],
        'ppv' => $it['price_per_vori'], 'making' => $it['making_charge'], 'total' => $it['line_total'],
    ], $items),
    'subtotal' => $sale['subtotal'], 'making' => $sale['making_charge'], 'discount' => $sale['discount'],
    'total'    => $sale['total_amount'], 'paid' => $sale['paid_amount'], 'due' => $due,
    'payments' => array_map(fn($p) => [date('d M Y', strtotime($p['pay_date'])), $p['amount'], $p['method']], array_reverse($payments)),
    'note'     => $sale['note'],
];
require 'invoice_print.php';
?>
</main></div></div></body></html>
