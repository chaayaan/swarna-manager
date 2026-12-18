<?php
/**
 * POST api/order_status.php — {id, status}  (same as the status card on order_update.php)
 * Delivered orders can no longer change status; marking delivered stores today's date as the delivery date.
 */
require __DIR__ . '/core/bootstrap.php';
require __DIR__ . '/core/orders.php';
allow('POST', 'PUT', 'PATCH');
$user = require_user();
$shop = require_shop((int)$user['id']);
$sid  = (int)$shop['id'];
$id   = req_id() ?: in_int('order_id');

$order  = order_find($id, $sid) ?? not_found('Order');
$status = in_str('status');

if (!in_array($status, ORDER_STATUSES, true)) fail_validation(['Choose a valid status: ' . implode(', ', ORDER_STATUSES) . '.']);
if ($order['status'] === 'delivered') {
    fail('This order is delivered. Its status can no longer be changed.', 409, [], 'STATUS_LOCKED');
}
if ($status === $order['status']) respond(order_detail($id, $shop), 'Status is already ' . ucfirst($status) . '.');

if ($status === 'delivered') {
    $db->execute_query('UPDATE orders SET status = ?, delivery_date = CURDATE() WHERE id = ? AND shop_id = ?', [$status, $id, $sid]);
    $msg = 'Order marked as delivered on ' . date('d M Y') . '.';
} else {
    $db->execute_query('UPDATE orders SET status = ? WHERE id = ? AND shop_id = ?', [$status, $id, $sid]);
    $msg = 'Status changed to ' . ucfirst($status) . '.';
}
respond(order_detail($id, $shop), $msg);
