<?php
/** expense_update.php — edit or delete an expense */
require 'config.php';
$user = require_login();
$shop = require_shop((int)$user['id']);
$sid  = (int)$shop['id'];
$id   = (int)($_GET['id'] ?? 0);

$exp = $db->execute_query('SELECT * FROM expenses WHERE id = ? AND shop_id = ?', [$id, $sid])->fetch_assoc();
if (!$exp) {
    flash('Expense not found.', 'error');
    redirect('expense_list.php');
}
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['action'] ?? '') === 'delete') {
        $db->execute_query('DELETE FROM expenses WHERE id = ? AND shop_id = ?', [$id, $sid]);
        flash('Expense deleted.');
        redirect('expense_list.php?m=' . substr($exp['expense_date'], 0, 7));
    }

    $details = post_str('expense_details');
    $amount  = post_num('amount');
    $date    = post_str('expense_date');

    if ($details === '') $errors[] = 'Details are required.';
    if ($amount <= 0) $errors[] = 'Enter an amount.';
    if (!DateTime::createFromFormat('Y-m-d', $date)) $errors[] = 'Invalid date.';

    if (!$errors) {
        $db->execute_query(
            'UPDATE expenses SET expense_details = ?, amount = ?, expense_date = ? WHERE id = ? AND shop_id = ?',
            [$details, $amount, $date, $id, $sid]
        );
        flash('Expense updated.');
        redirect('expense_list.php?m=' . substr($date, 0, 7));
    }
}

$v = fn(string $k) => $_SERVER['REQUEST_METHOD'] === 'POST' ? old($k) : (string)$exp[$k];

$pageTitle = 'Edit Expense';
$activeTab = 'expenses';
$backUrl   = 'expense_list.php';
require 'navbar.php';
?>
<?php if ($errors): ?>
    <div class="alert alert-error"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<form method="post" class="card narrow">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="update">
    <div class="field">
        <label>Amount (<?= CURRENCY ?>)</label>
        <input type="number" name="amount" inputmode="decimal" step="0.01" min="0.01" value="<?= e($v('amount')) ?>"
               style="font-size:24px;font-weight:700;height:60px" required>
    </div>
    <div class="field">
        <label>Details</label>
        <input type="text" name="expense_details" value="<?= e($v('expense_details')) ?>" required>
    </div>
    <div class="field">
        <label>Date</label>
        <input type="date" name="expense_date" value="<?= e($v('expense_date')) ?>" required>
    </div>
    <button class="btn" type="submit"><i class="bi bi-check2"></i> Save changes</button>
    <p class="muted small mt" style="text-align:center">Added <?= e(date('d M Y, h:i A', strtotime($exp['created_at']))) ?></p>
</form>

<form method="post" class="narrow">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="delete">
    <button class="btn btn-danger" type="submit" data-confirm="Delete this expense?"><i class="bi bi-trash"></i> Delete expense</button>
</form>
</main></div></div></body></html>
