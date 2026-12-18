<?php
/** api/core/sales.php — ready-made sale helpers shared by sales.php and sale_payments.php */
declare(strict_types=1);

/**
 * Read the sale lines: [{sales_item_id, quantity, price_per_vori, making_charge}, ...]
 * Name, karat and weight always come from the stock row (weight = stock weight per piece × quantity).
 */
function sale_parse_rows(mixed $raw, array &$errors): array
{
    $rows = [];
    foreach (is_array($raw) ? $raw : [] as $r) {
        if (!is_array($r) || empty($r['sales_item_id'])) continue;
        $rows[] = [
            'sales_item_id'  => (int)$r['sales_item_id'],
            'quantity'       => max(1, (int)($r['quantity'] ?? 1)),
            'price_per_vori' => num_of($r['price_per_vori'] ?? 0),
            'making_charge'  => num_of($r['making_charge'] ?? 0),
        ];
    }
    foreach ($rows as $n => $r) {
        if ($r['price_per_vori'] <= 0) $errors[] = 'Item ' . ($n + 1) . ': enter price per vori.';
    }
    return $rows;
}

/** Fill name / karat / weight / prices from the locked stock rows. Returns [rows, subtotal, making]. */
function sale_price_rows(array $rows, array $locked): array
{
    $subtotal = 0.0;
    $makingSum = 0.0;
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
    return [$rows, round($subtotal, 2), round($makingSum, 2)];
}

function sale_insert_items(int $uid, int $sid, int $saleId, array $rows): void
{
    global $db;
    foreach ($rows as $r) {
        $db->execute_query(
            'INSERT INTO sale_items (user_id, shop_id, sale_id, sales_item_id, ornament_name, karat, quantity, weight,
                                     price_per_vori, gold_price, making_charge, line_total)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$uid, $sid, $saleId, $r['sales_item_id'], $r['ornament_name'], $r['karat'], $r['quantity'], $r['weight'],
             $r['price_per_vori'], $r['gold_price'], $r['making_charge'], $r['line_total']]
        );
    }
}

/** stock id => total quantity needed (the same item may appear in two lines) */
function sale_need(array $rows): array
{
    $need = [];
    foreach ($rows as $r) $need[$r['sales_item_id']] = ($need[$r['sales_item_id']] ?? 0) + $r['quantity'];
    return $need;
}

function sale_find(int $id, int $sid, bool $forUpdate = false): ?array
{
    global $db;
    return $db->execute_query(
        'SELECT * FROM ready_made_sales WHERE id = ? AND shop_id = ?' . ($forUpdate ? ' FOR UPDATE' : ''),
        [$id, $sid]
    )->fetch_assoc() ?: null;
}

function sale_item_out(array $i): array
{
    return [
        'id'             => (int)$i['id'],
        'sales_item_id'  => (int)$i['sales_item_id'],
        'ornament_name'  => $i['ornament_name'],
        'karat'          => $i['karat'],
        'quantity'       => (int)$i['quantity'],
        'weight'         => weight_out($i['weight']),
        'price_per_vori' => money_val($i['price_per_vori']),
        'gold_price'     => money_val($i['gold_price']),
        'making_charge'  => money_val($i['making_charge']),
        'line_total'     => money_val($i['line_total']),
        'image_url'      => file_url($i['img_path'] ?? null),
    ];
}

function sale_out(array $s, ?array $items = null, ?array $payments = null): array
{
    $total = (float)$s['total_amount'];
    $paid  = (float)$s['paid_amount'];
    $out = [
        'id'            => (int)$s['id'],
        'customer_id'   => int_or_null($s['customer_id']),
        'customer_name' => $s['customer_name'],
        'phone'         => $s['phone'],
        'subtotal'      => money_val($s['subtotal']),
        'making_charge' => money_val($s['making_charge']),
        'discount'      => money_val($s['discount']),
        'total_amount'  => money_val($total),
        'paid_amount'   => money_val($paid),
        'due'           => calc_due($total, $paid),
        'paid_percent'  => $total > 0 ? (int)min(100, round($paid / $total * 100)) : 0,
        'status'        => $s['status'],          // due | partial | paid
        'sale_date'     => $s['sale_date'],
        'note'          => $s['note'],
        'is_locked'     => is_fully_paid($s),     // fully paid → can't be edited
        'created_at'    => $s['created_at'],
        'updated_at'    => $s['updated_at'],
    ];
    if (array_key_exists('pcs', $s)) {
        $out['pcs']          = (int)$s['pcs'];
        $out['total_weight'] = weight_out($s['total_weight']);
        $out['item_names']   = $s['item_names'];
    }
    if ($items !== null) {
        $out['pcs']          = (int)array_sum(array_column($items, 'quantity'));
        $out['total_weight'] = weight_out(array_sum(array_column($items, 'weight')));
        $out['item_names']   = implode(', ', array_map(fn($i) => $i['ornament_name'] . ' ×' . $i['quantity'], $items));
        $out['items']        = array_map('sale_item_out', $items);
    }
    if ($payments !== null) {
        $out['payments'] = array_map('payment_out', $payments);
    }
    return $out;
}

function sale_items(int $saleId): array
{
    global $db;
    return $db->execute_query(
        'SELECT si.*, st.img_path FROM sale_items si LEFT JOIN sales_items_stock st ON st.id = si.sales_item_id
         WHERE si.sale_id = ? ORDER BY si.id',
        [$saleId]
    )->fetch_all(MYSQLI_ASSOC);
}

/** Full sale (items + payments) and the shop, for the detail screen and the printed memo. */
function sale_detail(int $id, array $shop): array
{
    global $db;
    $s = sale_find($id, (int)$shop['id']) ?? not_found('Sale');
    $payments = $db->execute_query('SELECT * FROM sales_payments WHERE sales_id = ? ORDER BY pay_date DESC, id DESC', [$id])->fetch_all(MYSQLI_ASSOC);
    return ['sale' => sale_out($s, sale_items($id), $payments), 'shop' => shop_out($shop)];
}
