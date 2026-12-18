<?php
/**
 * api/sales.php — ready-made sales with many stock items (same as sale_create / sale_list / sale_update)
 *   GET          → list   ?f=all|today|due|partial|paid  &q= (name, phone, #id, ornament)  &from=&to= (YYYY-MM-DD)  &p= &per=
 *   GET  ?id=5   → one sale with items + payments (+ shop, for the memo)
 *   POST         → create (JSON):
 *                  {customer_id, save_customer, customer_name, phone, discount, paid_amount, pay_method, sale_date, note,
 *                   items*: [{sales_item_id, quantity, price_per_vori, making_charge}]}
 *                  Stock is locked while saving, so two phones can't sell the same last piece.
 *   PUT  ?id=5   → update customer, discount, date, note and items (items replace all — stock is given back and
 *                  taken again; leave "items" out to keep them). Refused (409 LOCKED) when fully paid.
 * For the stock picker use stock.php?available=1 (and &for_sale=ID while editing a sale).
 */
require __DIR__ . '/core/bootstrap.php';
require __DIR__ . '/core/sales.php';
$method = allow('GET', 'POST', 'PUT', 'PATCH');
$user = require_user();
$shop = require_shop((int)$user['id']);
$sid  = (int)$shop['id'];
$uid  = (int)$user['id'];
$id   = req_id();

// ================= READ =================
if ($method === 'GET') {
    if ($id) respond(sale_detail($id, $shop));

    $filter = q_str('f') ?: 'all';
    $q      = q_str('q');
    $from   = q_str('from');
    $to     = q_str('to');
    [$page, $per, $offset] = page_args();

    $where  = ['s.shop_id = ?'];
    $params = [$sid];
    match ($filter) {
        'due'     => $where[] = "s.status <> 'paid'",
        'paid'    => $where[] = "s.status = 'paid'",
        'partial' => $where[] = "s.status = 'partial'",
        'today'   => $where[] = 's.sale_date = CURDATE()',
        default   => null,
    };
    if ($q !== '') {
        $where[] = '(s.customer_name LIKE ? OR s.phone LIKE ? OR s.id = ?
                     OR EXISTS (SELECT 1 FROM sale_items x WHERE x.sale_id = s.id AND x.ornament_name LIKE ?))';
        array_push($params, "%$q%", "%$q%", (int)ltrim($q, '#'), "%$q%");
    }
    if (valid_date($from)) { $where[] = 's.sale_date >= ?'; $params[] = $from; } else { $from = ''; }
    if (valid_date($to))   { $where[] = 's.sale_date <= ?'; $params[] = $to; }   else { $to = ''; }
    $whereSql = implode(' AND ', $where);

    $sum = $db->execute_query(
        "SELECT COUNT(*) cnt, COALESCE(SUM(s.total_amount),0) total, COALESCE(SUM(s.paid_amount),0) paid FROM ready_made_sales s WHERE $whereSql",
        $params
    )->fetch_assoc();
    $rows = $db->execute_query(
        "SELECT s.*,
                (SELECT COALESCE(SUM(x.quantity),0) FROM sale_items x WHERE x.sale_id = s.id) AS pcs,
                (SELECT COALESCE(SUM(x.weight),0) FROM sale_items x WHERE x.sale_id = s.id) AS total_weight,
                (SELECT GROUP_CONCAT(CONCAT(x.ornament_name, ' ×', x.quantity) ORDER BY x.id SEPARATOR ', ') FROM sale_items x WHERE x.sale_id = s.id) AS item_names
         FROM ready_made_sales s WHERE $whereSql ORDER BY s.sale_date DESC, s.id DESC LIMIT $per OFFSET $offset",
        $params
    )->fetch_all(MYSQLI_ASSOC);

    respond([
        'filter'     => $filter,
        'q'          => $q,
        'from'       => $from ?: null,
        'to'         => $to ?: null,
        'summary'    => [
            'count' => (int)$sum['cnt'],
            'total' => money_val($sum['total']),
            'paid'  => money_val($sum['paid']),
            'due'   => calc_due($sum['total'], $sum['paid']),
        ],
        'items'      => array_map(fn($s) => sale_out($s), $rows),
        'pagination' => pagination((int)$sum['cnt'], $page, $per),
    ]);
}

// ================= CREATE =================
if ($method === 'POST' && !$id) {
    $customerId = in_int('customer_id');
    $saveCust  = in_bool('save_customer');
    $name      = in_str('customer_name');
    $phone     = in_str('phone');
    $discount  = in_num('discount');
    $paid      = in_num('paid_amount');
    $payMethod = pick(in_str('pay_method') ?: in_str('method'), PAY_METHODS, 'Cash');
    $date      = in_str('sale_date') ?: date('Y-m-d');
    $note      = in_str('note');

    $errors = [];
    if (!valid_date($date)) $date = date('Y-m-d');
    if (!valid_phone($phone)) $errors[] = 'Enter a valid phone number.';
    if (mb_strlen($note) > 255) $errors[] = 'Note is too long.';
    $rows = sale_parse_rows(input()['items'] ?? [], $errors);
    if (!$rows) $errors[] = 'Add at least one item from stock.';
    if ($errors) fail_validation($errors);

    if ($customerId && !$db->execute_query('SELECT 1 FROM customers WHERE id = ? AND shop_id = ?', [$customerId, $sid])->fetch_row()) {
        $customerId = 0;
    }

    $db->begin_transaction();
    try {
        // lock stock rows and check quantity
        $need = sale_need($rows);
        $locked = [];
        foreach ($need as $stockId => $qty) {
            $it = $db->execute_query('SELECT * FROM sales_items_stock WHERE id = ? AND shop_id = ? FOR UPDATE', [$stockId, $sid])->fetch_assoc();
            if (!$it) { $errors[] = 'A selected item was not found.'; continue; }
            $avail = (int)$it['total_quantity'] - (int)$it['sale_qty'];
            if ($qty > $avail) $errors[] = "{$it['ornament_name']}: only $avail piece(s) available.";
            $locked[$stockId] = $it;
        }
        if (!$errors) {
            [$rows, $subtotal, $makingSum] = sale_price_rows($rows, $locked);
            $total = calc_total($subtotal, $makingSum, $discount);
            if ($paid > $total) $errors[] = 'Paid cannot be more than total (' . CURRENCY . ' ' . number_format($total, 2) . ').';
        }
        if ($errors) {
            $db->rollback();
            fail_validation($errors);
        }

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
        sale_insert_items($uid, $sid, $saleId, $rows);
        foreach ($need as $stockId => $qty) {
            $db->execute_query('UPDATE sales_items_stock SET sale_qty = sale_qty + ? WHERE id = ?', [$qty, $stockId]);
        }
        if ($paid > 0) {
            $db->execute_query(
                'INSERT INTO sales_payments (user_id, sales_id, amount, pay_date, method) VALUES (?, ?, ?, ?, ?)',
                [$uid, $saleId, $paid, $date, $payMethod]
            );
        }
        $db->commit();
    } catch (Throwable $ex) {
        $db->rollback();
        throw $ex;
    }
    respond(sale_detail($saleId, $shop), "Sale #$saleId saved.", 201);
}

// ================= UPDATE =================
$db->begin_transaction();
try {
    $sale = sale_find($id, $sid, true) ?? not_found('Sale');
    if (is_fully_paid($sale)) fail('This sale is fully paid and locked.', 409, [], 'LOCKED');

    $oldItems = $db->execute_query('SELECT * FROM sale_items WHERE sale_id = ? ORDER BY id', [$id])->fetch_all(MYSQLI_ASSOC);
    $oldQty = [];
    foreach ($oldItems as $it) $oldQty[$it['sales_item_id']] = ($oldQty[$it['sales_item_id']] ?? 0) + (int)$it['quantity'];

    $name     = in_or('customer_name', $sale['customer_name']);
    $phone    = in_or('phone', $sale['phone']);
    $discount = in_num_or('discount', $sale['discount']);
    $date     = in_or('sale_date', $sale['sale_date']);
    $note     = in_or('note', $sale['note']);

    $errors = [];
    if (!valid_date($date)) $errors[] = 'Invalid date.';
    if (!valid_phone($phone)) $errors[] = 'Enter a valid phone number.';
    if (mb_strlen($note) > 255) $errors[] = 'Note is too long.';
    $rows = sale_parse_rows(has_in('items') ? input()['items'] : $oldItems, $errors);
    if (!$rows) $errors[] = 'A sale needs at least one item.';

    if (!$errors) {
        // lock every stock row involved; the old quantities of this sale count as available
        $need = sale_need($rows);
        $locked = [];
        foreach (array_unique(array_merge(array_keys($need), array_keys($oldQty))) as $stockId) {
            $it = $db->execute_query('SELECT * FROM sales_items_stock WHERE id = ? AND shop_id = ? FOR UPDATE', [$stockId, $sid])->fetch_assoc();
            if ($it) $locked[$stockId] = $it;
        }
        foreach ($need as $stockId => $q) {
            if (!isset($locked[$stockId])) { $errors[] = 'A selected item was not found.'; continue; }
            $avail = (int)$locked[$stockId]['total_quantity'] - (int)$locked[$stockId]['sale_qty'] + ($oldQty[$stockId] ?? 0);
            if ($q > $avail) $errors[] = "{$locked[$stockId]['ornament_name']}: only $avail piece(s) available.";
        }
    }
    if (!$errors) {
        [$rows, $subtotal, $makingSum] = sale_price_rows($rows, $locked);
        $total = calc_total($subtotal, $makingSum, $discount);
        if ($total < (float)$sale['paid_amount']) {
            $errors[] = 'Total (' . CURRENCY . ' ' . number_format($total, 2) . ') cannot be less than already paid ('
                      . CURRENCY . ' ' . number_format((float)$sale['paid_amount'], 2) . ').';
        }
    }
    if ($errors) {
        $db->rollback();
        fail_validation($errors);
    }

    // give back the old quantities, then take the new ones
    foreach ($oldQty as $stockId => $q) {
        $db->execute_query('UPDATE sales_items_stock SET sale_qty = GREATEST(0, CAST(sale_qty AS SIGNED) - ?) WHERE id = ?', [$q, $stockId]);
    }
    $db->execute_query('DELETE FROM sale_items WHERE sale_id = ?', [$id]);
    sale_insert_items($uid, $sid, $id, $rows);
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
} catch (Throwable $ex) {
    $db->rollback();
    throw $ex;
}
respond(sale_detail($id, $shop), 'Sale updated.');
