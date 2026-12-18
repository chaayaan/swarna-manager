<?php
/**
 * api/customers.php — same as customers.php
 *   GET               → list   ?q= (name / phone / NID)  &p= &per=
 *   GET ?id=5         → one customer + their orders and sales
 *   POST              → create {customer_name*, phone, address, nid, email}
 *   PUT  ?id=5        → update (keys you leave out stay unchanged)
 *   DELETE ?id=5      → delete (their orders and sales are kept)
 */
require __DIR__ . '/core/bootstrap.php';
$method = allow('GET', 'POST', 'PUT', 'PATCH', 'DELETE');
$user = require_user();
$shop = require_shop((int)$user['id']);
$sid  = (int)$shop['id'];
$uid  = (int)$user['id'];
$id   = req_id();

$dueSql = "(SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id) AS order_count,
           (SELECT COUNT(*) FROM ready_made_sales s WHERE s.customer_id = c.id) AS sale_count,
           (SELECT COALESCE(SUM(o.total_amount - o.paid_amount),0) FROM orders o WHERE o.customer_id = c.id AND o.status <> 'cancelled')
         + (SELECT COALESCE(SUM(s.total_amount - s.paid_amount),0) FROM ready_made_sales s WHERE s.customer_id = c.id) AS due";

$out = fn(array $c): array => [
    'id'            => (int)$c['id'],
    'customer_name' => $c['customer_name'],
    'phone'         => $c['phone'],
    'address'       => $c['address'],
    'nid'           => $c['nid'],
    'email'         => $c['email'],
    'order_count'   => (int)($c['order_count'] ?? 0),
    'sale_count'    => (int)($c['sale_count'] ?? 0),
    'due'           => money_val($c['due'] ?? 0),
    'created_at'    => $c['created_at'],
    'updated_at'    => $c['updated_at'],
];
$find = fn(int $id): ?array => $db->execute_query(
    "SELECT c.*, $dueSql FROM customers c WHERE c.id = ? AND c.shop_id = ?",
    [$id, $sid]
)->fetch_assoc() ?: null;

// ----- Read -----
if ($method === 'GET') {
    if ($id) {
        $c = $find($id) ?? not_found('Customer');
        $orders = $db->execute_query(
            "SELECT o.id, o.total_amount, o.paid_amount, o.status, o.delivery_date, o.created_at,
                    (SELECT GROUP_CONCAT(x.ornament_name ORDER BY x.id SEPARATOR ', ') FROM order_items x WHERE x.order_id = o.id) AS item_names
             FROM orders o WHERE o.customer_id = ? AND o.shop_id = ? ORDER BY o.id DESC LIMIT 100",
            [$id, $sid]
        )->fetch_all(MYSQLI_ASSOC);
        $sales = $db->execute_query(
            "SELECT s.id, s.total_amount, s.paid_amount, s.status, s.sale_date, s.created_at,
                    (SELECT GROUP_CONCAT(CONCAT(x.ornament_name, ' ×', x.quantity) ORDER BY x.id SEPARATOR ', ') FROM sale_items x WHERE x.sale_id = s.id) AS item_names
             FROM ready_made_sales s WHERE s.customer_id = ? AND s.shop_id = ? ORDER BY s.sale_date DESC, s.id DESC LIMIT 100",
            [$id, $sid]
        )->fetch_all(MYSQLI_ASSOC);
        $money = fn(array $r): array => array_merge($r, [
            'id' => (int)$r['id'],
            'total_amount' => money_val($r['total_amount']),
            'paid_amount'  => money_val($r['paid_amount']),
            'due'          => calc_due($r['total_amount'], $r['paid_amount']),
        ]);
        respond(['customer' => $out($c), 'orders' => array_map($money, $orders), 'sales' => array_map($money, $sales)]);
    }

    [$page, $per, $offset] = page_args(50);
    $like = '%' . q_str('q') . '%';
    $where = 'c.shop_id = ? AND (c.customer_name LIKE ? OR c.phone LIKE ? OR c.nid LIKE ?)';
    $params = [$sid, $like, $like, $like];
    $total = (int)$db->execute_query("SELECT COUNT(*) FROM customers c WHERE $where", $params)->fetch_column();
    $rows = $db->execute_query(
        "SELECT c.*, $dueSql FROM customers c WHERE $where ORDER BY c.customer_name LIMIT $per OFFSET $offset",
        $params
    )->fetch_all(MYSQLI_ASSOC);
    respond(['items' => array_map($out, $rows), 'pagination' => pagination($total, $page, $per)]);
}

// ----- Delete -----
if ($method === 'DELETE') {
    $find($id) ?? not_found('Customer');
    $db->execute_query('DELETE FROM customers WHERE id = ? AND shop_id = ?', [$id, $sid]);
    respond(null, 'Customer deleted. Their orders and sales are kept.');
}

// ----- Create / update -----
$cur = null;
if ($method !== 'POST' || $id) {
    $cur = $find($id) ?? not_found('Customer');
}
$name    = in_or('customer_name', $cur['customer_name'] ?? '');
$phone   = in_or('phone', $cur['phone'] ?? '');
$address = in_or('address', $cur['address'] ?? '');
$nid     = in_or('nid', $cur['nid'] ?? '');
$email   = in_or('email', $cur['email'] ?? '');

$errors = [];
if ($name === '') $errors[] = 'Customer name is required.';
if (mb_strlen($name) > 150) $errors[] = 'Customer name is too long.';
if (!valid_phone($phone)) $errors[] = 'Enter a valid phone number.';
if (!valid_email($email)) $errors[] = 'Enter a valid email.';
if (mb_strlen($nid) > 30) $errors[] = 'NID is too long.';
if (mb_strlen($address) > 255) $errors[] = 'Address is too long.';
if ($errors) fail_validation($errors);

$vals = [$name, $phone ?: null, $address ?: null, $nid ?: null, $email ?: null];
if ($cur) {
    $db->execute_query(
        'UPDATE customers SET customer_name = ?, phone = ?, address = ?, nid = ?, email = ? WHERE id = ? AND shop_id = ?',
        [...$vals, $cur['id'], $sid]
    );
    respond(['customer' => $out($find((int)$cur['id']))], 'Customer updated.');
}
$db->execute_query(
    'INSERT INTO customers (customer_name, phone, address, nid, email, user_id, shop_id) VALUES (?, ?, ?, ?, ?, ?, ?)',
    [...$vals, $uid, $sid]
);
respond(['customer' => $out($find((int)$db->insert_id))], 'Customer added.', 201);
