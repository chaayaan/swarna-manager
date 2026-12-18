<?php
/** order_update.php — edit order + ornaments, status, payments, print invoice (locked once fully paid) */
require 'config.php';
require 'weight_helper.php';
$user = require_login();
$shop = require_shop((int)$user['id']);
$sid  = (int)$shop['id'];
$uid  = (int)$user['id'];
$id   = (int)($_GET['id'] ?? 0);

$order = $db->execute_query('SELECT * FROM orders WHERE id = ? AND shop_id = ?', [$id, $sid])->fetch_assoc();
if (!$order) {
    flash('Order not found.', 'error');
    redirect('order_list.php');
}
$items = $db->execute_query('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$id])->fetch_all(MYSQLI_ASSOC);

// Fully paid orders are locked (only status can change); delivered orders lock the status too.
$editLocked   = (float)$order['total_amount'] > 0 && calc_due($order['total_amount'], $order['paid_amount']) <= 0;
$statusLocked = $order['status'] === 'delivered';

$syncPaid = function () use ($db, $id): void {
    $db->execute_query(
        'UPDATE orders SET paid_amount = (SELECT COALESCE(SUM(amount),0) FROM order_payments WHERE order_id = ?) WHERE id = ?',
        [$id, $id]
    );
};

/** One editable ornament row. $i = index or "__i__" for the JS template. */
$renderRow = function (string|int $i, array $r = []): string {
    $karatOpts = '';
    foreach (KARATS as $k) {
        $karatOpts .= '<option' . (($r['karat'] ?? '22K') === $k ? ' selected' : '') . '>' . $k . '</option>';
    }
    return '<div class="item-row" data-row>
        <div class="item-row-head"><span class="no">1</span><b class="small">Ornament</b>
            <span class="line-total">' . CURRENCY . ' <span data-row-out="total">0.00</span></span>
            <button type="button" class="icon-btn" data-remove-row title="Remove"><i class="bi bi-x-lg"></i></button></div>
        <div class="item-fields">
            <div class="field f-full"><label>Ornament name</label>
                <input type="text" name="items[' . $i . '][ornament_name]" value="' . e($r['ornament_name'] ?? '') . '" placeholder="e.g. Necklace"></div>
            <div class="field"><label>Karat</label><select name="items[' . $i . '][karat]">' . $karatOpts . '</select></div>
            <div class="f-full f-weight">' . weight_input_html("items[$i][w", (float)($r['weight'] ?? 0), 'Weight', ']') . '</div>
            <div class="field"><label>Price / vori</label>
                <input type="number" data-f="ppv" name="items[' . $i . '][price_per_vori]" inputmode="decimal" step="0.01" min="0" value="' . e($r['price_per_vori'] ?? '') . '"></div>
            <div class="field"><label>Making charge</label>
                <input type="number" data-f="making" name="items[' . $i . '][making_charge]" inputmode="decimal" step="0.01" min="0" value="' . e($r['making_charge'] ?? '0') . '"></div>
        </div>
    </div>';
};

$errors = [];
$self = "order_update.php?id=$id";
$rows = $items ?: [[]];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ----- Update order + items -----
    if ($action === 'update' && $editLocked) {
        flash('This order is fully paid and locked. Only the status can be changed.', 'error');
        redirect($self);
    }
    if ($action === 'update') {
        $name     = post_str('customer_name');
        $phone    = post_str('phone');
        $address  = post_str('address');
        $discount = post_num('discount');
        $status   = $order['status']; // status is changed only from the status card
        $delivery = post_str('delivery_date');
        $note     = post_str('note');

        if ($delivery !== '' && !DateTime::createFromFormat('Y-m-d', $delivery)) $delivery = '';
        if ($statusLocked) $delivery = (string)$order['delivery_date']; // delivered date is fixed
        if ($name === '') $errors[] = 'Customer name is required.';
        if ($phone !== '' && !preg_match('/^\+?[0-9]{10,15}$/', $phone)) $errors[] = 'Enter a valid phone number.';

        $rows = [];
        $subtotal = 0.0;
        $makingSum = 0.0;
        foreach ((array)($_POST['items'] ?? []) as $r) {
            if (!is_array($r)) continue;
            $item = [
                'ornament_name'  => trim((string)($r['ornament_name'] ?? '')),
                'karat'          => in_array($r['karat'] ?? '', KARATS, true) ? $r['karat'] : '22K',
                'weight'         => weight_from_input($r, 'w'),
                'price_per_vori' => max(0, round((float)($r['price_per_vori'] ?? 0), 2)),
                'making_charge'  => max(0, round((float)($r['making_charge'] ?? 0), 2)),
            ];
            if ($item['ornament_name'] === '' && $item['weight'] <= 0) continue;
            $n = count($rows) + 1;
            if ($item['ornament_name'] === '') $errors[] = "Item $n: ornament name is required.";
            if ($item['weight'] <= 0) $errors[] = "Item $n: enter the weight.";
            if ($item['price_per_vori'] <= 0) $errors[] = "Item $n: enter price per vori.";
            $item['gold_price'] = calc_subtotal($item['weight'], $item['price_per_vori']);
            $item['line_total'] = round($item['gold_price'] + $item['making_charge'], 2);
            $subtotal  += $item['gold_price'];
            $makingSum += $item['making_charge'];
            $rows[] = $item;
        }
        if (!$rows) { $errors[] = 'An order needs at least one ornament.'; $rows = [[]]; }

        $total = calc_total($subtotal, $makingSum, $discount);
        if ($total < (float)$order['paid_amount']) {
            $errors[] = 'Total (' . money($total) . ') cannot be less than already paid (' . money($order['paid_amount']) . ').';
        }

        if (!$errors) {
            $db->begin_transaction();
            try {
                $db->execute_query(
                    'UPDATE orders SET customer_name = ?, phone = ?, address = ?, subtotal = ?, making_charge = ?, discount = ?,
                            total_amount = ?, status = ?, delivery_date = ?, note = ?
                     WHERE id = ? AND shop_id = ?',
                    [$name, $phone ?: null, $address ?: null, $subtotal, $makingSum, $discount, $total, $status,
                     $delivery ?: null, $note ?: null, $id, $sid]
                );
                // replace items
                $db->execute_query('DELETE FROM order_items WHERE order_id = ?', [$id]);
                foreach ($rows as $it) {
                    $db->execute_query(
                        'INSERT INTO order_items (user_id, shop_id, order_id, ornament_name, karat, weight, price_per_vori, gold_price, making_charge, line_total)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        [$uid, $sid, $id, $it['ornament_name'], $it['karat'], $it['weight'], $it['price_per_vori'],
                         $it['gold_price'], $it['making_charge'], $it['line_total']]
                    );
                }
                $db->commit();
                flash('Order updated.');
                redirect($self);
            } catch (Throwable $ex) {
                $db->rollback();
                error_log($ex->getMessage());
                $errors[] = 'Could not update the order.';
            }
        }
    }

    // ----- Status change (confirmed in the UI) -----
    if ($action === 'status') {
        $status = post_str('status');
        if ($statusLocked) {
            flash('This order is delivered. Its status can no longer be changed.', 'error');
        } elseif (in_array($status, ORDER_STATUSES, true) && $status !== $order['status']) {
            if ($status === 'delivered') {
                // record the actual delivery date
                $db->execute_query('UPDATE orders SET status = ?, delivery_date = ? WHERE id = ? AND shop_id = ?', [$status, date('Y-m-d'), $id, $sid]);
                flash('Order marked as delivered on ' . date('d M Y') . '.');
            } else {
                $db->execute_query('UPDATE orders SET status = ? WHERE id = ? AND shop_id = ?', [$status, $id, $sid]);
                flash('Status changed to ' . ucfirst($status) . '.');
            }
        }
        redirect($self);
    }

    // ----- Add payment -----
    if ($action === 'add_payment') {
        $amount = post_num('amount');
        $method = post_str('pay_method');
        $date   = post_str('pay_date') ?: date('Y-m-d');
        $due    = calc_due($order['total_amount'], $order['paid_amount']);
        if (!in_array($method, PAY_METHODS, true)) $method = 'Cash';
        if (!DateTime::createFromFormat('Y-m-d', $date)) $date = date('Y-m-d');

        if ($amount <= 0) $errors[] = 'Enter a payment amount.';
        elseif ($amount > $due) $errors[] = 'Payment cannot be more than the due (' . money($due) . ').';

        if (!$errors) {
            $db->execute_query('INSERT INTO order_payments (order_id, amount, pay_date, pay_method) VALUES (?, ?, ?, ?)', [$id, $amount, $date, $method]);
            $syncPaid();
            flash('Payment of ' . money($amount) . ' received.');
            redirect($self);
        }
    }

}

$payments = $db->execute_query('SELECT * FROM order_payments WHERE order_id = ? ORDER BY pay_date DESC, id DESC', [$id])->fetch_all(MYSQLI_ASSOC);
$due      = calc_due($order['total_amount'], $order['paid_amount']);
$percent  = (float)$order['total_amount'] > 0 ? min(100, round($order['paid_amount'] / $order['total_amount'] * 100)) : 0;
$totalWeight = array_sum(array_column($items, 'weight'));
$isUpdatePost = ($_POST['action'] ?? '') === 'update';
$v = fn(string $k) => $isUpdatePost ? old($k) : (string)($order[$k] ?? '');

$pageTitle = 'Order #' . $id;
$activeTab = 'orders';
$backUrl   = 'order_list.php';
$appbarAction = '<button type="button" class="icon-btn primary" onclick="window.print()" title="Print invoice"><i class="bi bi-printer"></i></button>';
require 'navbar.php';
?>
<?php if ($errors): ?>
    <div class="alert alert-error"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div class="detail-layout">
    <!-- ===== Edit form ===== -->
    <form method="post" data-calc data-paid="<?= e($order['paid_amount']) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update">
        <?php if ($editLocked): ?>
            <div class="lock-note"><i class="bi bi-lock-fill"></i> This order is fully paid and locked. Only the status can be changed<?= $statusLocked ? ' — and it is already delivered' : '' ?>.</div>
        <?php endif; ?>
        <fieldset class="plain" <?= $editLocked ? 'disabled' : '' ?>>

        <div class="card">
            <div class="form-section"><i class="bi bi-person"></i> Customer</div>
            <div class="grid-desk-2">
                <div class="field">
                    <label>Name <span class="req">*</span></label>
                    <input type="text" name="customer_name" value="<?= e($v('customer_name')) ?>" required>
                </div>
                <div class="field">
                    <label>Phone</label>
                    <input type="tel" name="phone" inputmode="tel" value="<?= e($v('phone')) ?>">
                </div>
            </div>
            <div class="field">
                <label>Address</label>
                <input type="text" name="address" value="<?= e($v('address')) ?>">
            </div>
        </div>

        <div class="card" data-items data-next="<?= count($rows) ?>">
            <div class="items-head">
                <div class="form-section"><i class="bi bi-gem"></i> Ornaments</div>
                <span class="muted small"><span data-out="count">0</span> item(s)</span>
            </div>
            <div data-items-list>
                <?php foreach (array_values($rows) as $i => $r) echo $renderRow($i, $r); ?>
            </div>
        </div>

        <div class="card">
            <div class="form-section"><i class="bi bi-info-circle"></i> Order details</div>
            <div class="grid-desk-2">
                <div class="field">
                    <label><?= $statusLocked ? 'Delivered on' : 'Delivery date' ?></label>
                    <input type="date" name="delivery_date" value="<?= e($statusLocked ? (string)$order['delivery_date'] : $v('delivery_date')) ?>" <?= $statusLocked ? 'readonly' : '' ?>>
                </div>
                <div class="field">
                    <label>Discount</label>
                    <input type="number" name="discount" inputmode="decimal" step="0.01" min="0" value="<?= e($v('discount')) ?>">
                </div>
                <div class="field">
                    <label>Note</label>
                    <input type="text" name="note" value="<?= e($v('note')) ?>">
                </div>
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

    <!-- ===== Side: summary, status, payments ===== -->
    <aside>
        <div class="card">
            <div class="row-between">
                <div>
                    <div class="muted small"><?= e(date('d M Y, h:i A', strtotime($order['created_at']))) ?></div>
                    <h3 style="font-size:17px"><?= e($order['customer_name']) ?></h3>
                    <div class="muted small"><?= count($items) ?> item(s) · <?= e(format_weight($totalWeight)) ?></div>
                </div>
                <span class="badge b-<?= e($order['status']) ?>"><?= e($order['status']) ?></span>
            </div>
            <div class="progress"><span style="width:<?= $percent ?>%"></span></div>
            <div class="row-between small">
                <span class="muted">Paid <b class="text-success"><?= money($order['paid_amount']) ?></b></span>
                <span class="muted">of <b style="color:var(--text)"><?= money($order['total_amount']) ?></b></span>
            </div>
            <div class="row-between mt">
                <div>
                    <div class="muted small">Due amount</div>
                    <div style="font-size:22px;font-weight:700" class="<?= $due > 0 ? 'text-danger' : 'text-success' ?>"><?= money($due) ?></div>
                </div>
                <div style="display:flex;gap:8px">
                    <?php if ($order['phone']): ?>
                        <a href="tel:<?= e($order['phone']) ?>" class="icon-btn primary" style="background:var(--primary-soft)"><i class="bi bi-telephone"></i></a>
                    <?php endif; ?>
                    <button type="button" onclick="window.print()" class="icon-btn primary" style="background:var(--primary-soft)" title="Print"><i class="bi bi-printer"></i></button>
                </div>
            </div>
            <?php if ($order['delivery_date']): ?>
                <div class="muted small mt"><i class="bi bi-calendar-event"></i> <?= $statusLocked ? 'Delivered on' : 'Delivery' ?>: <b style="color:var(--text)"><?= e(date('d M Y', strtotime($order['delivery_date']))) ?></b></div>
            <?php endif; ?>
        </div>

        <form method="post" class="card status-card" data-status-form
              data-confirm-submit="Change the order status to {status:cap}?"
              data-confirm-extra-when="status:delivered"
              data-confirm-extra="Once delivered, the status is locked and cannot be changed again.">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="status">
            <div class="card-title">Status
                <?php if ($statusLocked): ?><span class="muted small"><i class="bi bi-lock-fill"></i> Locked</span><?php endif; ?>
            </div>
            <fieldset class="plain chips" <?= $statusLocked ? 'disabled' : '' ?>>
                <?php foreach (ORDER_STATUSES as $st): ?>
                    <label class="chip chip-radio">
                        <input type="radio" name="status" value="<?= $st ?>" <?= $order['status'] === $st ? 'checked' : '' ?>>
                        <span><?= ucfirst($st) ?></span>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <?php if (!$statusLocked): ?>
                <button class="btn" type="submit" disabled><i class="bi bi-check2"></i> Save status</button>
            <?php endif; ?>
        </form>

        <div class="card">
            <div class="card-title">Payments <span class="muted small"><?= count($payments) ?> record(s)</span></div>
            <?php if ($payments): ?>
                <div class="timeline">
                    <?php foreach ($payments as $p): ?>
                        <div class="tl-item">
                            <b><?= money($p['amount']) ?></b>
                            <div class="muted small"><?= e($p['pay_method']) ?> · <?= e(date('d M Y', strtotime($p['pay_date']))) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="muted small" style="margin-bottom:12px">No payments yet.</p>
            <?php endif; ?>

            <?php if ($due > 0): ?>
                <form method="post" style="border-top:1px dashed var(--border);padding-top:14px"
                      data-confirm-submit="Receive a payment of <?= e(CURRENCY) ?> {amount:money} by {pay_method}?"
                      data-confirm-extra-when="amount:<?= e(number_format($due, 2, '.', '')) ?>"
                      data-confirm-extra="This clears the full due. The order will be locked after this payment.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add_payment">
                    <div class="grid-2">
                        <div class="field">
                            <label>Amount</label>
                            <input type="number" name="amount" inputmode="decimal" step="0.01" min="0.01" max="<?= $due ?>" value="<?= $due ?>" required>
                        </div>
                        <div class="field">
                            <label>Method</label>
                            <select name="pay_method"><?php foreach (PAY_METHODS as $m): ?><option><?= $m ?></option><?php endforeach; ?></select>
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
    'title'    => 'ORDER',
    'no'       => 'ORD-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT),
    'date'     => date('d M Y', strtotime($order['created_at'])),
    'status'   => payment_status($order['total_amount'], $order['paid_amount']),
    'extra'    => array_values(array_filter([
        ['Order status', ucfirst($order['status'])],
        $order['delivery_date'] ? [$order['status'] === 'delivered' ? 'Delivered on' : 'Delivery', date('d M Y', strtotime($order['delivery_date']))] : null,
    ])),
    'customer' => ['name' => $order['customer_name'], 'phone' => $order['phone'], 'address' => $order['address']],
    'show_qty' => false,
    'items'    => array_map(fn($it) => [
        'name' => $it['ornament_name'], 'karat' => $it['karat'], 'qty' => 1, 'weight' => $it['weight'],
        'ppv' => $it['price_per_vori'], 'making' => $it['making_charge'], 'total' => $it['line_total'],
    ], $items),
    'subtotal' => $order['subtotal'], 'making' => $order['making_charge'], 'discount' => $order['discount'],
    'total'    => $order['total_amount'], 'paid' => $order['paid_amount'], 'due' => $due,
    'payments' => array_map(fn($p) => [date('d M Y', strtotime($p['pay_date'])), $p['amount'], $p['pay_method']], array_reverse($payments)),
    'note'     => $order['note'],
];
require 'invoice_print.php';
?>
</main></div></div></body></html>
