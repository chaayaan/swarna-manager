<?php
/**
 * api/orders.php — custom orders with many ornaments (same as order_create / order_list / order_update)
 *   GET          → list   ?f=all|due|pending|processing|ready|delivered|cancelled  &q= (name, phone, #id, ornament)  &p= &per=
 *   GET  ?id=5   → one order with items + payments (+ shop, for the memo)
 *   POST         → create (JSON):
 *                  {customer_id, save_customer, customer_name*, phone, address, discount, paid_amount (advance), pay_method,
 *                   status, delivery_date, note, items*: [{ornament_name, karat, weight_gram | weight{vori,ana,roti,point},
 *                   price_per_vori, making_charge}]}
 *   PUT  ?id=5   → update customer details, discount, delivery date, note and items (items replace all; leave
 *                  "items" out to keep them). Refused (409 LOCKED) when fully paid. Status: use order_status.php.
 */
require __DIR__ . '/core/bootstrap.php';
require __DIR__ . '/core/orders.php';
$method = allow('GET', 'POST', 'PUT', 'PATCH');
$user = require_user();
$shop = require_shop((int)$user['id']);
$sid  = (int)$shop['id'];
$uid  = (int)$user['id'];
$id   = req_id();

// ================= READ =================
if ($method === 'GET') {
    if ($id) respond(order_detail($id, $shop));

    $filter = q_str('f') ?: 'all';
    $q      = q_str('q');
    [$page, $per, $offset] = page_args();

    $where  = ['o.shop_id = ?'];
    $params = [$sid];
    if (in_array($filter, ORDER_STATUSES, true)) {
        $where[] = 'o.status = ?';
        $params[] = $filter;
    } elseif ($filter === 'due') {
        $where[] = "o.status <> 'cancelled' AND o.total_amount > o.paid_amount";
    }
    if ($q !== '') {
        $where[] = '(o.customer_name LIKE ? OR o.phone LIKE ? OR o.id = ?
                     OR EXISTS (SELECT 1 FROM order_items x WHERE x.order_id = o.id AND x.ornament_name LIKE ?))';
        array_push($params, "%$q%", "%$q%", (int)ltrim($q, '#'), "%$q%");
    }
    $whereSql = implode(' AND ', $where);

    $sum = $db->execute_query(
        "SELECT COUNT(*) AS cnt, COALESCE(SUM(o.total_amount),0) AS total, COALESCE(SUM(o.total_amount - o.paid_amount),0) AS due
         FROM orders o WHERE $whereSql",
        $params
    )->fetch_assoc();
    $rows = $db->execute_query(
        "SELECT o.*,
                (SELECT COUNT(*) FROM order_items x WHERE x.order_id = o.id) AS item_count,
                (SELECT COALESCE(SUM(x.weight),0) FROM order_items x WHERE x.order_id = o.id) AS total_weight,
                (SELECT GROUP_CONCAT(x.ornament_name ORDER BY x.id SEPARATOR ', ') FROM order_items x WHERE x.order_id = o.id) AS item_names
         FROM orders o WHERE $whereSql ORDER BY o.id DESC LIMIT $per OFFSET $offset",
        $params
    )->fetch_all(MYSQLI_ASSOC);

    respond([
        'filter'     => $filter,
        'q'          => $q,
        'summary'    => ['count' => (int)$sum['cnt'], 'total' => money_val($sum['total']), 'due' => money_val($sum['due'])],
        'items'      => array_map(fn($o) => order_out($o), $rows),
        'pagination' => pagination((int)$sum['cnt'], $page, $per),
    ]);
}

// ================= CREATE =================
if ($method === 'POST' && !$id) {
    $customerId = in_int('customer_id');
    $saveCust = in_bool('save_customer');
    $name     = in_str('customer_name');
    $phone    = in_str('phone');
    $address  = in_str('address');
    $discount = in_num('discount');
    $paid     = in_num('paid_amount');
    $payMethod = pick(in_str('pay_method'), PAY_METHODS, 'Cash');
    $status   = pick(in_str('status'), ORDER_STATUSES, 'pending');
    $delivery = in_str('delivery_date');
    $note     = in_str('note');

    $errors = [];
    if ($delivery !== '' && !valid_date($delivery)) $delivery = '';
    if ($status === 'delivered') $delivery = date('Y-m-d'); // delivered now → store today's date
    if ($name === '') $errors[] = 'Customer name is required.';
    if (!valid_phone($phone)) $errors[] = 'Enter a valid phone number.';
    if (mb_strlen($note) > 255) $errors[] = 'Note is too long.';

    [$rows, $subtotal, $makingSum] = order_parse_items(input()['items'] ?? [], $errors);
    if (!$rows) $errors[] = 'Add at least one ornament.';

    $total = calc_total($subtotal, $makingSum, $discount);
    if ($paid > $total) $errors[] = 'Advance cannot be more than the total (' . CURRENCY . ' ' . number_format($total, 2) . ').';
    if ($errors) fail_validation($errors);

    if ($customerId && !$db->execute_query('SELECT 1 FROM customers WHERE id = ? AND shop_id = ?', [$customerId, $sid])->fetch_row()) {
        $customerId = 0;
    }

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
        order_insert_items($uid, $sid, $orderId, $rows);
        if ($paid > 0) {
            $db->execute_query(
                'INSERT INTO order_payments (order_id, amount, pay_date, pay_method) VALUES (?, ?, CURDATE(), ?)',
                [$orderId, $paid, $payMethod]
            );
        }
        $db->commit();
    } catch (Throwable $ex) {
        $db->rollback();
        throw $ex;
    }
    respond(order_detail($orderId, $shop), "Order #$orderId created.", 201);
}

// ================= UPDATE =================
$db->begin_transaction();
try {
    $order = order_find($id, $sid, true) ?? not_found('Order');
    if (is_fully_paid($order)) {
        fail('This order is fully paid and locked. Only the status can be changed.', 409, [], 'LOCKED');
    }
    $statusLocked = $order['status'] === 'delivered';

    $name     = in_or('customer_name', $order['customer_name']);
    $phone    = in_or('phone', $order['phone']);
    $address  = in_or('address', $order['address']);
    $discount = in_num_or('discount', $order['discount']);
    $delivery = in_or('delivery_date', $order['delivery_date']);
    $note     = in_or('note', $order['note']);

    $errors = [];
    if ($delivery !== '' && !valid_date($delivery)) $delivery = '';
    if ($statusLocked) $delivery = (string)$order['delivery_date']; // delivered date is fixed
    if ($name === '') $errors[] = 'Customer name is required.';
    if (!valid_phone($phone)) $errors[] = 'Enter a valid phone number.';
    if (mb_strlen($note) > 255) $errors[] = 'Note is too long.';

    $rawItems = has_in('items')
        ? input()['items']
        : array_map(fn($i) => ['weight_gram' => $i['weight']] + $i,
            $db->execute_query('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$id])->fetch_all(MYSQLI_ASSOC));
    [$rows, $subtotal, $makingSum] = order_parse_items($rawItems, $errors);
    if (!$rows) $errors[] = 'An order needs at least one ornament.';

    $total = calc_total($subtotal, $makingSum, $discount);
    if ($total < (float)$order['paid_amount']) {
        $errors[] = 'Total (' . CURRENCY . ' ' . number_format($total, 2) . ') cannot be less than already paid ('
                  . CURRENCY . ' ' . number_format((float)$order['paid_amount'], 2) . ').';
    }
    if ($errors) {
        $db->rollback();
        fail_validation($errors);
    }

    $db->execute_query(
        'UPDATE orders SET customer_name = ?, phone = ?, address = ?, subtotal = ?, making_charge = ?, discount = ?,
                total_amount = ?, delivery_date = ?, note = ?
         WHERE id = ? AND shop_id = ?',
        [$name, $phone ?: null, $address ?: null, $subtotal, $makingSum, $discount, $total,
         $delivery ?: null, $note ?: null, $id, $sid]
    );
    $db->execute_query('DELETE FROM order_items WHERE order_id = ?', [$id]);
    order_insert_items($uid, $sid, $id, $rows);
    $db->commit();
} catch (Throwable $ex) {
    $db->rollback();
    throw $ex;
}
respond(order_detail($id, $shop), 'Order updated.');
