<?php
/**
 * api/expenses.php — same as expense_create / expense_list / expense_update
 *   GET  ?m=2026-12 &q=   → the month's expenses, total and a by-day grouping (default: this month)
 *   GET  ?id=5            → one expense
 *   POST                  → create {expense_details*, amount*, expense_date (YYYY-MM-DD, default today)}
 *   PUT  ?id=5            → update (keys you leave out stay unchanged)
 *   DELETE ?id=5          → delete
 */
require __DIR__ . '/core/bootstrap.php';
$method = allow('GET', 'POST', 'PUT', 'PATCH', 'DELETE');
$user = require_user();
$shop = require_shop((int)$user['id']);
$sid  = (int)$shop['id'];
$id   = req_id();

$out = fn(array $x): array => [
    'id'              => (int)$x['id'],
    'expense_details' => $x['expense_details'],
    'amount'          => money_val($x['amount']),
    'expense_date'    => $x['expense_date'],
    'created_at'      => $x['created_at'],
    'updated_at'      => $x['updated_at'],
];
$find = fn(int $id): ?array => $db->execute_query('SELECT * FROM expenses WHERE id = ? AND shop_id = ?', [$id, $sid])->fetch_assoc() ?: null;

if ($method === 'GET') {
    if ($id) respond(['expense' => $out($find($id) ?? not_found('Expense'))]);

    $month = q_str('m') ?: date('Y-m');
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) $month = date('Y-m');
    $start = $month . '-01';
    $end   = date('Y-m-t', strtotime($start));

    $rows = $db->execute_query(
        'SELECT * FROM expenses WHERE shop_id = ? AND expense_date BETWEEN ? AND ? AND expense_details LIKE ?
         ORDER BY expense_date DESC, id DESC',
        [$sid, $start, $end, '%' . q_str('q') . '%']
    )->fetch_all(MYSQLI_ASSOC);

    $days = [];
    foreach ($rows as $x) {
        $d = $x['expense_date'];
        $days[$d] ??= ['date' => $d, 'total' => 0.0, 'items' => []];
        $days[$d]['total'] = round($days[$d]['total'] + (float)$x['amount'], 2);
        $days[$d]['items'][] = $out($x);
    }
    respond([
        'month'      => $month,
        'month_name' => date('F Y', strtotime($start)),
        'prev'       => date('Y-m', strtotime("$start -1 month")),
        'next'       => date('Y-m', strtotime("$start +1 month")),
        'total'      => round(array_sum(array_column($rows, 'amount')), 2),
        'count'      => count($rows),
        'days'       => array_values($days),
        'items'      => array_map($out, $rows),
    ]);
}

if ($method === 'DELETE') {
    $find($id) ?? not_found('Expense');
    $db->execute_query('DELETE FROM expenses WHERE id = ? AND shop_id = ?', [$id, $sid]);
    respond(null, 'Expense deleted.');
}

$cur = ($method !== 'POST' || $id) ? ($find($id) ?? not_found('Expense')) : null;
$details = in_or('expense_details', $cur['expense_details'] ?? '');
$amount  = in_num_or('amount', $cur['amount'] ?? 0);
$date    = in_or('expense_date', $cur['expense_date'] ?? '') ?: date('Y-m-d');

$errors = [];
if ($details === '') $errors[] = 'Write what the expense was for.';
if (mb_strlen($details) > 255) $errors[] = 'Details are too long.';
if ($amount <= 0) $errors[] = 'Enter an amount.';
if (!valid_date($date)) $errors[] = 'Invalid date.';
if ($errors) fail_validation($errors);

if ($cur) {
    $db->execute_query(
        'UPDATE expenses SET expense_details = ?, amount = ?, expense_date = ? WHERE id = ? AND shop_id = ?',
        [$details, $amount, $date, $cur['id'], $sid]
    );
    respond(['expense' => $out($find((int)$cur['id']))], 'Expense updated.');
}
$db->execute_query(
    'INSERT INTO expenses (user_id, shop_id, expense_details, amount, expense_date) VALUES (?, ?, ?, ?, ?)',
    [(int)$user['id'], $sid, $details, $amount, $date]
);
respond(['expense' => $out($find((int)$db->insert_id))], 'Expense of ' . CURRENCY . ' ' . number_format($amount, 2) . ' saved.', 201);
