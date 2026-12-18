<?php
/**
 * api/sale_payments.php
 *   GET  ?sale_id=5 → payments of the sale
 *   POST            → receive a payment {sale_id, amount*, pay_method, pay_date (YYYY-MM-DD, default today)}
 *                     Cannot be more than the due. Returns the updated sale.
 */
require __DIR__ . '/core/bootstrap.php';
require __DIR__ . '/core/sales.php';
$method = allow('GET', 'POST');
$user = require_user();
$shop = require_shop((int)$user['id']);
$sid  = (int)$shop['id'];
$uid  = (int)$user['id'];
$id   = req_id('sale_id') ?: req_id();

if ($method === 'GET') {
    sale_find($id, $sid) ?? not_found('Sale');
    $rows = $db->execute_query('SELECT * FROM sales_payments WHERE sales_id = ? ORDER BY pay_date DESC, id DESC', [$id])->fetch_all(MYSQLI_ASSOC);
    respond(['payments' => array_map('payment_out', $rows), 'total' => round(array_sum(array_column($rows, 'amount')), 2)]);
}

$amount    = in_num('amount');
$payMethod = pick(in_str('pay_method') ?: in_str('method'), PAY_METHODS, 'Cash');
$date      = in_str('pay_date') ?: date('Y-m-d');
if (!valid_date($date)) $date = date('Y-m-d');

$db->begin_transaction();
try {
    $sale = sale_find($id, $sid, true) ?? not_found('Sale');
    $due  = calc_due($sale['total_amount'], $sale['paid_amount']);
    if ($amount <= 0) fail_validation(['Enter a payment amount.']);
    if ($amount > $due) fail_validation(['Payment cannot be more than the due (' . CURRENCY . ' ' . number_format($due, 2) . ').']);

    $db->execute_query(
        'INSERT INTO sales_payments (user_id, sales_id, amount, pay_date, method) VALUES (?, ?, ?, ?, ?)',
        [$uid, $id, $amount, $date, $payMethod]
    );
    sync_sale_paid($id);
    $db->commit();
} catch (Throwable $ex) {
    $db->rollback();
    throw $ex;
}
respond(sale_detail($id, $shop), 'Payment of ' . CURRENCY . ' ' . number_format($amount, 2) . ' received.', 201);
