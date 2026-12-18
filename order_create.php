<?php
/** order_create.php — create a custom order with multiple ornaments (+ optional advance) */
require 'config.php';
require 'weight_helper.php';
$user = require_login();
$shop = require_shop((int)$user['id']);
$sid  = (int)$shop['id'];
$uid  = (int)$user['id'];
$errors = [];

$customers = $db->execute_query(
    'SELECT id, customer_name, phone, address FROM customers WHERE shop_id = ? ORDER BY customer_name',
    [$sid]
)->fetch_all(MYSQLI_ASSOC);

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

$rows = [[]];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $customerId = (int)($_POST['customer_id'] ?? 0);
    $saveCust = !empty($_POST['save_customer']);
    $name     = post_str('customer_name');
    $phone    = post_str('phone');
    $address  = post_str('address');
    $discount = post_num('discount');
    $paid     = post_num('paid_amount');
    $method   = post_str('pay_method');
    $status   = post_str('status');
    $delivery = post_str('delivery_date');
    $note     = post_str('note');

    if (!in_array($status, ORDER_STATUSES, true)) $status = 'pending';
    if (!in_array($method, PAY_METHODS, true)) $method = 'Cash';
    if ($delivery !== '' && !DateTime::createFromFormat('Y-m-d', $delivery)) $delivery = '';
    if ($status === 'delivered') $delivery = date('Y-m-d'); // delivered now → store today's date
    if ($name === '') $errors[] = 'Customer name is required.';
    if ($phone !== '' && !preg_match('/^\+?[0-9]{10,15}$/', $phone)) $errors[] = 'Enter a valid phone number.';

    // ----- items -----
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
        if ($item['ornament_name'] === '' && $item['weight'] <= 0) continue; // blank row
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
    if (!$rows) { $errors[] = 'Add at least one ornament.'; $rows = [[]]; }

    $total = calc_total($subtotal, $makingSum, $discount);
    if ($paid > $total) $errors[] = 'Advance cannot be more than the total (' . money($total) . ').';

    if ($customerId && !$db->execute_query('SELECT 1 FROM customers WHERE id = ? AND shop_id = ?', [$customerId, $sid])->fetch_row()) {
        $customerId = 0;
    }

    if (!$errors) {
        $db->begin_transaction();
        try {
            if (!$customerId && $saveCust) {
                $db->execute_query(
                    'INSERT INTO customers (user_id, shop_id, customer_name, phone, address) VALUES (?, ?, ?, ?, ?)',
                    [$uid, $sid, $name, $phone ?: null, $address ?: null]
                );
                $customerId = (int)$db->insert_id;
            }
            $db->execute_query(
                'INSERT INTO orders (user_id, shop_id, customer_id, customer_name, address, phone, subtotal, making_charge,
                                     discount, total_amount, paid_amount, status, delivery_date, note)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$uid, $sid, $customerId ?: null, $name, $address ?: null, $phone ?: null, $subtotal, $makingSum,
                 $discount, $total, $paid, $status, $delivery ?: null, $note ?: null]
            );
            $orderId = (int)$db->insert_id;
            foreach ($rows as $it) {
                $db->execute_query(
                    'INSERT INTO order_items (user_id, shop_id, order_id, ornament_name, karat, weight, price_per_vori, gold_price, making_charge, line_total)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$uid, $sid, $orderId, $it['ornament_name'], $it['karat'], $it['weight'], $it['price_per_vori'],
                     $it['gold_price'], $it['making_charge'], $it['line_total']]
                );
            }
            if ($paid > 0) {
                $db->execute_query(
                    'INSERT INTO order_payments (order_id, amount, pay_date, pay_method) VALUES (?, ?, CURDATE(), ?)',
                    [$orderId, $paid, $method]
                );
            }
            $db->commit();
            flash("Order #$orderId created.");
            redirect("order_update.php?id=$orderId");
        } catch (Throwable $ex) {
            $db->rollback();
            error_log($ex->getMessage());
            $errors[] = 'Could not save the order. Please try again.';
        }
    }
}

$pageTitle = 'New Order';
$activeTab = 'order_new';
$backUrl   = 'order_list.php';
require 'navbar.php';
?>
<?php if ($errors): ?>
    <div class="alert alert-error"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<form method="post" data-calc class="form-layout">
    <?= csrf_field() ?>
    <div>
        <div class="card">
            <div class="form-section"><i class="bi bi-person"></i> Customer</div>
            <div class="grid-desk-2">
                <div class="field">
                    <label>Select customer</label>
                    <select name="customer_id" data-customer-select>
                        <option value="0" data-customer_name="" data-phone="" data-address="">+ New customer</option>
                        <?php foreach ($customers as $c): ?>
                            <option value="<?= $c['id'] ?>" <?= (int)old('customer_id') === (int)$c['id'] ? 'selected' : '' ?>
                                    data-customer_name="<?= e($c['customer_name']) ?>" data-phone="<?= e($c['phone']) ?>" data-address="<?= e($c['address']) ?>">
                                <?= e($c['customer_name']) ?><?= $c['phone'] ? ' · ' . e($c['phone']) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Name <span class="req">*</span></label>
                    <input type="text" name="customer_name" value="<?= e(old('customer_name')) ?>" required>
                </div>
                <div class="field">
                    <label>Phone</label>
                    <input type="tel" name="phone" inputmode="tel" value="<?= e(old('phone')) ?>">
                </div>
                <div class="field">
                    <label>Address</label>
                    <input type="text" name="address" value="<?= e(old('address')) ?>">
                </div>
            </div>
            <label class="save-customer" data-save-customer>
                <input type="checkbox" name="save_customer" value="1" <?= old('save_customer') ? 'checked' : '' ?>>
                Save to customer list
            </label>
        </div>

        <div class="card" data-items data-next="<?= count($rows) ?>">
            <div class="items-head">
                <div class="form-section"><i class="bi bi-gem"></i> Ornaments</div>
                <span class="muted small"><span data-out="count">0</span> item(s)</span>
            </div>
            <div data-items-list>
                <?php foreach ($rows as $i => $r) echo $renderRow($i, $r); ?>
            </div>
            <template><?= $renderRow('__i__') ?></template>
            <button type="button" class="btn-add-row" data-add-row><i class="bi bi-plus-circle"></i> Add another ornament</button>
        </div>

        <div class="card">
            <div class="form-section"><i class="bi bi-info-circle"></i> Order details</div>
            <div class="grid-desk-2">
                <div class="field">
                    <label>Status</label>
                    <select name="status">
                        <?php foreach (ORDER_STATUSES as $st): ?>
                            <option value="<?= $st ?>" <?= old('status', 'pending') === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Delivery date</label>
                    <input type="date" name="delivery_date" value="<?= e(old('delivery_date')) ?>">
                </div>
            </div>
            <div class="field">
                <label>Note</label>
                <input type="text" name="note" value="<?= e(old('note')) ?>" placeholder="Design, size, anything to remember">
            </div>
        </div>
    </div>

    <aside class="summary-panel">
        <div class="card">
            <div class="form-section"><i class="bi bi-cash-coin"></i> Payment</div>
            <div class="field">
                <label>Discount</label>
                <input type="number" name="discount" inputmode="decimal" step="0.01" min="0" value="<?= e(old('discount', '0')) ?>">
            </div>
            <div class="grid-2">
                <div class="field">
                    <label>Advance</label>
                    <input type="number" name="paid_amount" inputmode="decimal" step="0.01" min="0" value="<?= e(old('paid_amount', '0')) ?>">
                </div>
                <div class="field">
                    <label>Method</label>
                    <select name="pay_method">
                        <?php foreach (PAY_METHODS as $m): ?><option <?= old('pay_method') === $m ? 'selected' : '' ?>><?= $m ?></option><?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="calc">
                <div class="r"><span>Total weight</span><b data-out="weight_text">—</b></div>
                <div class="r"><span>Gold price</span><b><?= CURRENCY ?> <span data-out="subtotal">0.00</span></b></div>
                <div class="r"><span>+ Making charge</span><b><?= CURRENCY ?> <span data-out="making">0.00</span></b></div>
                <div class="r"><span>− Discount</span><b><?= CURRENCY ?> <span data-out="discount">0.00</span></b></div>
                <div class="r total"><span>Total</span><b><?= CURRENCY ?> <span data-out="total">0.00</span></b></div>
                <div class="r"><span>Advance</span><b class="text-success"><?= CURRENCY ?> <span data-out="paid">0.00</span></b></div>
                <div class="r"><span>Due</span><b class="text-danger"><?= CURRENCY ?> <span data-out="due">0.00</span></b></div>
            </div>
            <button class="btn" type="submit"><i class="bi bi-check2-circle"></i> Create order</button>
        </div>
    </aside>
</form>
</main></div></div></body></html>
