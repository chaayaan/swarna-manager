<?php
/** sale_create.php — sell one or more ready-made items from stock */
require 'config.php';
require 'weight_helper.php';
$user = require_login();
$shop = require_shop((int)$user['id']);
$sid  = (int)$shop['id'];
$uid  = (int)$user['id'];
$errors = [];

$stock = $db->execute_query(
    'SELECT id, ornament_name, karat, weight, total_quantity - sale_qty AS available
     FROM sales_items_stock WHERE shop_id = ? AND total_quantity > sale_qty ORDER BY ornament_name',
    [$sid]
)->fetch_all(MYSQLI_ASSOC);

$customers = $db->execute_query(
    'SELECT id, customer_name, phone FROM customers WHERE shop_id = ? ORDER BY customer_name',
    [$sid]
)->fetch_all(MYSQLI_ASSOC);

/** One sale line. $i = index or "__i__" for the JS template. */
$renderRow = function (string|int $i, array $r = []) use ($stock): string {
    $opts = '<option value="" data-weight="0">Select item…</option>';
    foreach ($stock as $s) {
        $sel = (int)($r['sales_item_id'] ?? 0) === (int)$s['id'] ? ' selected' : '';
        $opts .= '<option value="' . $s['id'] . '" data-weight="' . e($s['weight']) . '" data-karat="' . e($s['karat']) . '" data-available="' . (int)$s['available'] . '"' . $sel . '>'
            . e($s['ornament_name']) . ' · ' . e($s['karat']) . ' · ' . e(format_weight($s['weight'], false)) . ' · ' . (int)$s['available'] . ' left</option>';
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

$rows = [['sales_item_id' => (int)($_GET['item'] ?? 0)]];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $customerId = (int)($_POST['customer_id'] ?? 0);
    $saveCust = !empty($_POST['save_customer']);
    $name     = post_str('customer_name');
    $phone    = post_str('phone');
    $discount = post_num('discount');
    $paid     = post_num('paid_amount');
    $method   = post_str('pay_method');
    $date     = post_str('sale_date') ?: date('Y-m-d');
    $note     = post_str('note');

    if (!in_array($method, PAY_METHODS, true)) $method = 'Cash';
    if (!DateTime::createFromFormat('Y-m-d', $date)) $date = date('Y-m-d');
    if ($phone !== '' && !preg_match('/^\+?[0-9]{10,15}$/', $phone)) $errors[] = 'Enter a valid phone number.';
    if ($customerId && !$db->execute_query('SELECT 1 FROM customers WHERE id = ? AND shop_id = ?', [$customerId, $sid])->fetch_row()) {
        $customerId = 0;
    }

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
    if (!$rows) { $errors[] = 'Add at least one item from stock.'; $rows = [[]]; }
    foreach ($rows as $n => $r) {
        if ($r['price_per_vori'] <= 0) $errors[] = 'Item ' . ($n + 1) . ': enter price per vori.';
    }

    if (!$errors) {
        $db->begin_transaction();
        try {
            // lock stock rows and check quantity (same item may appear in two lines)
            $need = [];
            foreach ($rows as $r) $need[$r['sales_item_id']] = ($need[$r['sales_item_id']] ?? 0) + $r['quantity'];
            $locked = [];
            foreach ($need as $stockId => $qty) {
                $it = $db->execute_query('SELECT * FROM sales_items_stock WHERE id = ? AND shop_id = ? FOR UPDATE', [$stockId, $sid])->fetch_assoc();
                if (!$it) { $errors[] = 'A selected item was not found.'; continue; }
                $avail = (int)$it['total_quantity'] - (int)$it['sale_qty'];
                if ($qty > $avail) $errors[] = "{$it['ornament_name']}: only $avail piece(s) available.";
                $locked[$stockId] = $it;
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
            if (!$errors && $paid > $total) $errors[] = 'Paid cannot be more than total (' . money($total) . ').';

            if ($errors) {
                $db->rollback();
            } else {
                if (!$customerId && $saveCust && $name !== '') {
                    $db->execute_query(
                        'INSERT INTO customers (user_id, shop_id, customer_name, phone) VALUES (?, ?, ?, ?)',
                        [$uid, $sid, $name, $phone ?: null]
                    );
                    $customerId = (int)$db->insert_id;
                }
                $db->execute_query(
                    'INSERT INTO ready_made_sales (user_id, shop_id, customer_id, customer_name, phone, subtotal, making_charge,
                                                   discount, total_amount, paid_amount, status, sale_date, note)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$uid, $sid, $customerId ?: null, $name ?: null, $phone ?: null, $subtotal, $makingSum,
                     $discount, $total, $paid, payment_status($total, $paid), $date, $note ?: null]
                );
                $saleId = (int)$db->insert_id;
                foreach ($rows as $r) {
                    $db->execute_query(
                        'INSERT INTO sale_items (user_id, shop_id, sale_id, sales_item_id, ornament_name, karat, quantity, weight,
                                                 price_per_vori, gold_price, making_charge, line_total)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        [$uid, $sid, $saleId, $r['sales_item_id'], $r['ornament_name'], $r['karat'], $r['quantity'], $r['weight'],
                         $r['price_per_vori'], $r['gold_price'], $r['making_charge'], $r['line_total']]
                    );
                }
                foreach ($need as $stockId => $qty) {
                    $db->execute_query('UPDATE sales_items_stock SET sale_qty = sale_qty + ? WHERE id = ?', [$qty, $stockId]);
                }
                if ($paid > 0) {
                    $db->execute_query(
                        'INSERT INTO sales_payments (user_id, sales_id, amount, pay_date, method) VALUES (?, ?, ?, ?, ?)',
                        [$uid, $saleId, $paid, $date, $method]
                    );
                }
                $db->commit();
                flash("Sale #$saleId saved.");
                redirect("sale_update.php?id=$saleId");
            }
        } catch (Throwable $ex) {
            $db->rollback();
            error_log($ex->getMessage());
            $errors[] = 'Could not save the sale. Please try again.';
        }
    }
}

$pageTitle = 'New Sale';
$activeTab = 'sale';
$backUrl   = 'sale_list.php';
$appbarAction = '<a href="sale_list.php" class="icon-btn primary" aria-label="Sales history" title="Sales history"><i class="bi bi-clock-history"></i></a>';
require 'navbar.php';
?>
<?php if ($errors): ?>
    <div class="alert alert-error"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<?php if (!$stock): ?>
    <div class="empty"><i class="bi bi-gem"></i><b>No items in stock</b>Add ready-made items before selling.<br><br>
        <a class="btn btn-sm" href="stock.php?new=1"><i class="bi bi-plus"></i> Add stock</a></div>
<?php else: ?>
<form method="post" data-calc class="form-layout">
    <?= csrf_field() ?>
    <div>
        <div class="card" data-items data-next="<?= count($rows) ?>">
            <div class="items-head">
                <div class="form-section"><i class="bi bi-gem"></i> Items</div>
                <span class="muted small"><span data-out="count">0</span> item(s)</span>
            </div>
            <div data-items-list>
                <?php foreach (array_values($rows) as $i => $r) echo $renderRow($i, $r); ?>
            </div>
            <template><?= $renderRow('__i__') ?></template>
            <button type="button" class="btn-add-row" data-add-row><i class="bi bi-plus-circle"></i> Add another item</button>
        </div>

        <div class="card">
            <div class="form-section"><i class="bi bi-person"></i> Customer <small class="muted" style="font-weight:400">(optional)</small></div>
            <div class="grid-desk-2">
                <div class="field">
                    <label>Select customer</label>
                    <select name="customer_id" data-customer-select>
                        <option value="0" data-customer_name="" data-phone="">Walk-in / new customer</option>
                        <?php foreach ($customers as $c): ?>
                            <option value="<?= $c['id'] ?>" <?= (int)old('customer_id') === (int)$c['id'] ? 'selected' : '' ?>
                                    data-customer_name="<?= e($c['customer_name']) ?>" data-phone="<?= e($c['phone']) ?>">
                                <?= e($c['customer_name']) ?><?= $c['phone'] ? ' · ' . e($c['phone']) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Sale date</label>
                    <input type="date" name="sale_date" value="<?= e(old('sale_date', date('Y-m-d'))) ?>">
                </div>
                <div class="field">
                    <label>Name</label>
                    <input type="text" name="customer_name" value="<?= e(old('customer_name')) ?>">
                </div>
                <div class="field">
                    <label>Phone</label>
                    <input type="tel" name="phone" inputmode="tel" value="<?= e(old('phone')) ?>">
                </div>
            </div>
            <label class="save-customer" data-save-customer>
                <input type="checkbox" name="save_customer" value="1" <?= old('save_customer') ? 'checked' : '' ?>>
                Save to customer list
            </label>
            <div class="field">
                <label>Note</label>
                <input type="text" name="note" value="<?= e(old('note')) ?>">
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
                    <label>Paid now</label>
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
                <div class="r"><span>Paid</span><b class="text-success"><?= CURRENCY ?> <span data-out="paid">0.00</span></b></div>
                <div class="r"><span>Due</span><b class="text-danger"><?= CURRENCY ?> <span data-out="due">0.00</span></b></div>
            </div>
            <button class="btn" type="submit"><i class="bi bi-bag-check"></i> Complete sale</button>
        </div>
    </aside>
</form>
<?php endif; ?>
</main></div></div></body></html>
