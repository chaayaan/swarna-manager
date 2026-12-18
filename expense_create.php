<?php
/** expense_create.php — add a shop expense */
require 'config.php';
$user = require_login();
$shop = require_shop((int)$user['id']);
$sid  = (int)$shop['id'];
$errors = [];

$quick = ['Staff salary', 'Shop rent', 'Electricity bill', 'Tea & snacks', 'Transport', 'Polish / repair', 'Packaging'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $details = post_str('expense_details');
    $amount  = post_num('amount');
    $date    = post_str('expense_date') ?: date('Y-m-d');

    if ($details === '') $errors[] = 'Write what the expense was for.';
    if ($amount <= 0) $errors[] = 'Enter an amount.';
    if (!DateTime::createFromFormat('Y-m-d', $date)) $errors[] = 'Invalid date.';

    if (!$errors) {
        $db->execute_query(
            'INSERT INTO expenses (user_id, shop_id, expense_details, amount, expense_date) VALUES (?, ?, ?, ?, ?)',
            [(int)$user['id'], $sid, $details, $amount, $date]
        );
        flash('Expense of ' . money($amount) . ' saved.');
        redirect(isset($_POST['add_another']) ? 'expense_create.php' : 'expense_list.php');
    }
}

$pageTitle = 'Add Expense';
$activeTab = 'expenses';
$backUrl   = 'expense_list.php';
require 'navbar.php';
?>
<?php if ($errors): ?>
    <div class="alert alert-error"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<form method="post" class="card narrow">
    <?= csrf_field() ?>
    <div class="field">
        <label>Amount (<?= CURRENCY ?>) <span class="req">*</span></label>
        <input type="number" name="amount" inputmode="decimal" step="0.01" min="0.01" value="<?= e(old('amount')) ?>"
               style="font-size:24px;font-weight:700;height:60px" placeholder="0.00" required autofocus>
    </div>
    <div class="field">
        <label>Details <span class="req">*</span></label>
        <input type="text" name="expense_details" id="exp-details" value="<?= e(old('expense_details')) ?>" placeholder="What was it for?" required>
    </div>
    <div class="chips" style="margin-top:-4px">
        <?php foreach ($quick as $qx): ?>
            <button type="button" class="chip" style="font-family:inherit;cursor:pointer"
                    onclick="document.getElementById('exp-details').value=this.textContent"><?= e($qx) ?></button>
        <?php endforeach; ?>
    </div>
    <div class="field">
        <label>Date</label>
        <input type="date" name="expense_date" value="<?= e(old('expense_date', date('Y-m-d'))) ?>" max="<?= date('Y-m-d') ?>">
    </div>
    <div class="btn-row">
        <button class="btn btn-outline" type="submit" name="add_another" value="1">Save &amp; add</button>
        <button class="btn" type="submit"><i class="bi bi-check2"></i> Save</button>
    </div>
</form>
</main></div></div></body></html>
