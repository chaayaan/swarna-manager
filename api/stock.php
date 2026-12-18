<?php
/**
 * api/stock.php — ready-made stock (same as stock.php)
 *   GET                          → list   ?f=all|in|out  &q=  + totals (pieces and gram in stock)
 *   GET  ?available=1            → items you can sell now (for the sale form); add &for_sale=ID while editing that sale
 *   GET  ?id=5                   → one item
 *   POST                         → create  {ornament_name*, karat, weight_gram | weight{vori,ana,roti,point}, total_quantity*}
 *   POST ?id=5  (or PUT ?id=5)   → update  {ornament_name, karat, weight…, total_quantity, add_qty, remove_image}
 *                                  keys you leave out stay unchanged; total can't go below sold quantity.
 *   Image: send multipart/form-data with the file field "image" (JPG/PNG/WEBP, max 3 MB). PUT can't carry files — use POST.
 *   DELETE ?id=5                 → delete (refused when the item already has sales — lower the quantity instead)
 */
require __DIR__ . '/core/bootstrap.php';
$method = allow('GET', 'POST', 'PUT', 'PATCH', 'DELETE');
$user = require_user();
$shop = require_shop((int)$user['id']);
$sid  = (int)$shop['id'];
$uid  = (int)$user['id'];
$id   = req_id();

$out = fn(array $s): array => [
    'id'             => (int)$s['id'],
    'ornament_name'  => $s['ornament_name'],
    'karat'          => $s['karat'],
    'weight'         => weight_out($s['weight']),                 // per piece
    'image_url'      => file_url($s['img_path']),
    'total_quantity' => (int)$s['total_quantity'],
    'sale_qty'       => (int)$s['sale_qty'],
    'available'      => (int)($s['available'] ?? max(0, (int)$s['total_quantity'] - (int)$s['sale_qty'])),
    'in_stock'       => (int)$s['total_quantity'] > (int)$s['sale_qty'],
    'created_at'     => $s['created_at'],
    'updated_at'     => $s['updated_at'],
];
$find = fn(int $id): ?array => $db->execute_query('SELECT * FROM sales_items_stock WHERE id = ? AND shop_id = ?', [$id, $sid])->fetch_assoc() ?: null;

// ================= READ =================
if ($method === 'GET') {
    if ($id) respond(['item' => $out($find($id) ?? not_found('Stock item'))]);

    if (q_bool('available')) {
        // pieces already inside the sale being edited count as available for that sale
        $oldQty = [];
        if ($forSale = q_int('for_sale')) {
            $rows = $db->execute_query(
                'SELECT sales_item_id, SUM(quantity) AS q FROM sale_items WHERE sale_id = ? AND shop_id = ? GROUP BY sales_item_id',
                [$forSale, $sid]
            )->fetch_all(MYSQLI_ASSOC);
            foreach ($rows as $r) $oldQty[(int)$r['sales_item_id']] = (int)$r['q'];
        }
        $rows = $db->execute_query('SELECT * FROM sales_items_stock WHERE shop_id = ? ORDER BY ornament_name', [$sid])->fetch_all(MYSQLI_ASSOC);
        $list = [];
        foreach ($rows as $s) {
            $s['available'] = (int)$s['total_quantity'] - (int)$s['sale_qty'] + ($oldQty[(int)$s['id']] ?? 0);
            if ($s['available'] > 0) $list[] = $out($s);
        }
        respond(['items' => $list]);
    }

    $filter = q_str('f') ?: 'all';
    $having = match ($filter) {
        'in'  => 'AND total_quantity > sale_qty',
        'out' => 'AND total_quantity <= sale_qty',
        default => '',
    };
    $rows = $db->execute_query(
        "SELECT * FROM sales_items_stock WHERE shop_id = ? AND ornament_name LIKE ? $having ORDER BY (total_quantity > sale_qty) DESC, id DESC",
        [$sid, '%' . q_str('q') . '%']
    )->fetch_all(MYSQLI_ASSOC);
    $totals = $db->execute_query(
        'SELECT COALESCE(SUM(total_quantity - sale_qty),0) AS pcs, COALESCE(SUM((total_quantity - sale_qty) * weight),0) AS gram
         FROM sales_items_stock WHERE shop_id = ?',
        [$sid]
    )->fetch_assoc();
    respond([
        'filter' => $filter,
        'totals' => ['pieces' => (int)$totals['pcs'], 'weight' => weight_out($totals['gram'])],
        'items'  => array_map($out, $rows),
    ]);
}

// ================= DELETE =================
if ($method === 'DELETE') {
    $item = $find($id) ?? not_found('Stock item');
    if ($db->execute_query('SELECT COUNT(*) FROM sale_items WHERE sales_item_id = ?', [$id])->fetch_column()) {
        fail('This item has sales. Set quantity instead of deleting.', 409, [], 'HAS_SALES');
    }
    $db->execute_query('DELETE FROM sales_items_stock WHERE id = ? AND shop_id = ?', [$id, $sid]);
    delete_upload($item['img_path']);
    respond(null, 'Stock item deleted.');
}

// ================= CREATE / UPDATE =================
$item = ($method !== 'POST' || $id) ? ($find($id) ?? not_found('Stock item')) : null;
$in   = input();

$name  = in_or('ornament_name', $item['ornament_name'] ?? '');
$karat = pick(in_or('karat', $item['karat'] ?? '22K'), KARATS, '22K');
$gram  = has_weight($in) ? weight_of($in) : (float)($item['weight'] ?? 0);
$qty   = has_in('total_quantity') ? max(0, in_int('total_quantity')) : (int)($item['total_quantity'] ?? 0);
$addQty = max(0, in_int('add_qty'));

$errors = [];
if ($name === '') $errors[] = 'Ornament name is required.';
if (mb_strlen($name) > 150) $errors[] = 'Ornament name is too long.';
if ($gram <= 0) $errors[] = 'Enter weight per piece.';
if ($item) {
    $qty += $addQty;
    if ($qty < (int)$item['sale_qty']) $errors[] = "Total quantity cannot be less than sold quantity ({$item['sale_qty']}).";
} elseif ($qty < 1) {
    $errors[] = 'Quantity must be at least 1.';
}
if ($errors) fail_validation($errors);

$img = save_image('image', 'uploads', 'stock_', 3 * 1024 * 1024, 'Image', $errors);
if ($errors) fail_validation($errors);

if ($item) {
    $imgPath = $item['img_path'];
    if ($img || in_bool('remove_image')) {
        delete_upload($imgPath);
        $imgPath = $img;
    }
    $db->execute_query(
        'UPDATE sales_items_stock SET ornament_name = ?, karat = ?, weight = ?, total_quantity = ?, img_path = ? WHERE id = ? AND shop_id = ?',
        [$name, $karat, $gram, $qty, $imgPath, $item['id'], $sid]
    );
    respond(['item' => $out($find((int)$item['id']))], 'Stock updated.');
}
$db->execute_query(
    'INSERT INTO sales_items_stock (user_id, shop_id, ornament_name, karat, weight, img_path, total_quantity) VALUES (?, ?, ?, ?, ?, ?, ?)',
    [$uid, $sid, $name, $karat, $gram, $img, $qty]
);
respond(['item' => $out($find((int)$db->insert_id))], 'Item added to stock.', 201);
