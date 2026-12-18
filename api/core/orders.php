<?php
/** api/core/orders.php — order helpers shared by orders.php, order_status.php and order_payments.php */
declare(strict_types=1);

/**
 * Validate + price the ornament rows (same rules as order_create.php / order_update.php).
 * Each row: {ornament_name, karat, weight_gram | weight{vori,ana,roti,point} | vori/ana/roti/point, price_per_vori, making_charge}
 * Returns [rows, subtotal (sum of gold price), making (sum of making charge)].
 */
function order_parse_items(mixed $raw, array &$errors): array
{
    $rows = [];
    $subtotal = 0.0;
    $makingSum = 0.0;
    foreach (is_array($raw) ? $raw : [] as $r) {
        if (!is_array($r)) continue;
        $item = [
            'ornament_name'  => str_of($r['ornament_name'] ?? ''),
            'karat'          => pick(str_of($r['karat'] ?? ''), KARATS, '22K'),
            'weight'         => weight_of($r),
            'price_per_vori' => num_of($r['price_per_vori'] ?? 0),
            'making_charge'  => num_of($r['making_charge'] ?? 0),
        ];
        if ($item['ornament_name'] === '' && $item['weight'] <= 0) continue; // blank row
        $n = count($rows) + 1;
        if ($item['ornament_name'] === '') $errors[] = "Item $n: ornament name is required.";
        if (mb_strlen($item['ornament_name']) > 150) $errors[] = "Item $n: ornament name is too long.";
        if ($item['weight'] <= 0) $errors[] = "Item $n: enter the weight.";
        if ($item['price_per_vori'] <= 0) $errors[] = "Item $n: enter price per vori.";
        $item['gold_price'] = calc_subtotal($item['weight'], $item['price_per_vori']);
        $item['line_total'] = round($item['gold_price'] + $item['making_charge'], 2);
        $subtotal  += $item['gold_price'];
        $makingSum += $item['making_charge'];
        $rows[] = $item;
    }
    return [$rows, round($subtotal, 2), round($makingSum, 2)];
}

function order_insert_items(int $uid, int $sid, int $orderId, array $rows): void
{
    global $db;
    foreach ($rows as $it) {
        $db->execute_query(
            'INSERT INTO order_items (user_id, shop_id, order_id, ornament_name, karat, weight, price_per_vori, gold_price, making_charge, line_total)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$uid, $sid, $orderId, $it['ornament_name'], $it['karat'], $it['weight'], $it['price_per_vori'],
             $it['gold_price'], $it['making_charge'], $it['line_total']]
        );
    }
}

function order_find(int $id, int $sid, bool $forUpdate = false): ?array
{
    global $db;
    return $db->execute_query(
        'SELECT * FROM orders WHERE id = ? AND shop_id = ?' . ($forUpdate ? ' FOR UPDATE' : ''),
        [$id, $sid]
    )->fetch_assoc() ?: null;
}

function order_item_out(array $i): array
{
    return [
        'id'             => (int)$i['id'],
        'ornament_name'  => $i['ornament_name'],
        'karat'          => $i['karat'],
        'weight'         => weight_out($i['weight']),
        'price_per_vori' => money_val($i['price_per_vori']),
        'gold_price'     => money_val($i['gold_price']),
        'making_charge'  => money_val($i['making_charge']),
        'line_total'     => money_val($i['line_total']),
    ];
}

/** Order header (+ items and payments when given). */
function order_out(array $o, ?array $items = null, ?array $payments = null): array
{
    $total = (float)$o['total_amount'];
    $paid  = (float)$o['paid_amount'];
    $out = [
        'id'             => (int)$o['id'],
        'customer_id'    => int_or_null($o['customer_id']),
        'customer_name'  => $o['customer_name'],
        'phone'          => $o['phone'],
        'address'        => $o['address'],
        'subtotal'       => money_val($o['subtotal']),
        'making_charge'  => money_val($o['making_charge']),
        'discount'       => money_val($o['discount']),
        'total_amount'   => money_val($total),
        'paid_amount'    => money_val($paid),
        'due'            => calc_due($total, $paid),
        'paid_percent'   => $total > 0 ? (int)min(100, round($paid / $total * 100)) : 0,
        'payment_status' => payment_status($total, $paid),
        'status'         => $o['status'],
        'delivery_date'  => $o['delivery_date'],
        'note'           => $o['note'],
        'is_locked'      => is_fully_paid($o),              // fully paid → items / amounts can't be edited
        'status_locked'  => $o['status'] === 'delivered',   // delivered → status can't change
        'created_at'     => $o['created_at'],
        'updated_at'     => $o['updated_at'],
    ];
    if (array_key_exists('item_count', $o)) {
        $out['item_count']   = (int)$o['item_count'];
        $out['total_weight'] = weight_out($o['total_weight']);
        $out['item_names']   = $o['item_names'];
    }
    if ($items !== null) {
        $out['item_count']   = count($items);
        $out['total_weight'] = weight_out(array_sum(array_column($items, 'weight')));
        $out['item_names']   = implode(', ', array_column($items, 'ornament_name'));
        $out['items']        = array_map('order_item_out', $items);
    }
    if ($payments !== null) {
        $out['payments'] = array_map('payment_out', $payments);
    }
    return $out;
}

/** Full order (items + payments) and the shop, for the detail screen and the printed memo. */
function order_detail(int $id, array $shop): array
{
    global $db;
    $o = order_find($id, (int)$shop['id']) ?? not_found('Order');
    $items    = $db->execute_query('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$id])->fetch_all(MYSQLI_ASSOC);
    $payments = $db->execute_query('SELECT * FROM order_payments WHERE order_id = ? ORDER BY pay_date DESC, id DESC', [$id])->fetch_all(MYSQLI_ASSOC);
    return ['order' => order_out($o, $items, $payments), 'shop' => shop_out($shop)];
}
