<?php
/**
 * invoice_print.php — printable memo shared by order_update.php and sale_update.php.
 * Include after building $memo:
 *   title, no, date, status (paid|partial|due), extra [[label, value]...],
 *   customer [name, phone, address], show_qty, items [[name, karat, qty, weight, ppv, making, total]...],
 *   subtotal, making, discount, total, paid, due, payments [[date, amount, method]...], note
 * Uses $shop from the page.
 */
$m       = $memo;
$logo    = shop_logo_url($shop);
$terms   = array_values(array_filter(array_map('trim', explode("\n", (string)($shop['invoice_terms'] ?? '')))));
$contact = array_values(array_filter([
    $shop['shop_address'] ?? '',
    $shop['contact_phone'] ?? '',
    $shop['contact_email'] ?? '',
    $shop['shop_website'] ?? '',
]));
$statusClass = ['paid' => 'm-paid', 'partial' => 'm-partial', 'due' => 'm-due'][$m['status']] ?? '';
$tk = fn($n) => CURRENCY . ' ' . number_format((float)$n, 2);
?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@400;500;600;700&display=swap">
<div class="invoice memo print-only">
    <!-- ===== Shop header ===== -->
    <header class="m-head">
        <?php if ($logo): ?>
            <img class="m-logo" src="<?= e($logo) ?>" alt="">
        <?php endif; ?>
        <div class="m-brand">
            <h1 class="m-name"><?= e($shop['shop_name']) ?></h1>
            <?php if (!empty($shop['shop_tagline'])): ?>
                <div class="m-tagline"><?= e($shop['shop_tagline']) ?></div>
            <?php endif; ?>
        </div>
    </header>

    <!-- ===== Customer · title · invoice info ===== -->
    <section class="m-info">
        <div class="m-cust">
            <div class="m-label">Customer information</div>
            <div class="m-row"><span>Name</span><b><?= e($m['customer']['name'] ?: 'Walk-in customer') ?></b></div>
            <div class="m-row"><span>Phone</span><b><?= e($m['customer']['phone'] ?: '—') ?></b></div>
            <?php if (array_key_exists('address', $m['customer'])): ?>
                <div class="m-row"><span>Address</span><b><?= e($m['customer']['address'] ?: '—') ?></b></div>
            <?php endif; ?>
        </div>
        <div class="m-title"><?= e($m['title']) ?></div>
        <div class="m-inv">
            <div class="m-label">Invoice information</div>
            <div class="m-kv"><span>Invoice No</span><b>#<?= e($m['no']) ?></b></div>
            <div class="m-kv"><span>Date</span><b><?= e($m['date']) ?></b></div>
            <?php foreach ($m['extra'] as [$k, $val]): ?>
                <div class="m-kv"><span><?= e($k) ?></span><b><?= e($val) ?></b></div>
            <?php endforeach; ?>
            <div class="m-kv"><span>Status</span><b class="<?= $statusClass ?>"><?= e(ucfirst($m['status'])) ?></b></div>
        </div>
    </section>

    <!-- ===== Items + summary ===== -->
    <section class="m-body">
        <div class="m-items">
            <table class="m-table">
                <thead>
                <tr>
                    <th class="l">Product description</th>
                    <?php if ($m['show_qty']): ?><th>Qty</th><?php endif; ?>
                    <th>Weight</th>
                    <th>Rate / Vori</th>
                    <th>Making charge</th>
                    <th>Total amount</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($m['items'] as $it): ?>
                    <tr>
                        <td class="l">
                            <b><?= e($it['name']) ?></b>
                            <span class="m-karat"><?= e($it['karat']) ?></span>
                        </td>
                        <?php if ($m['show_qty']): ?><td><?= (int)$it['qty'] ?></td><?php endif; ?>
                        <td><b><?= e(format_weight($it['weight'], false)) ?></b><small><?= number_format((float)$it['weight'], 3) ?> g</small></td>
                        <td><?= number_format((float)$it['ppv'], 2) ?></td>
                        <td><?= number_format((float)$it['making'], 2) ?></td>
                        <td><b><?= number_format((float)$it['total'], 2) ?></b></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if (!empty($m['note'])): ?>
                <p class="m-note"><b>Note:</b> <?= e($m['note']) ?></p>
            <?php endif; ?>
        </div>

        <table class="m-sum">
            <tr><th colspan="2" class="m-sum-head">Summary</th></tr>
            <tr><td>Gold price</td><td><?= $tk($m['subtotal']) ?></td></tr>
            <tr><td>Making charge</td><td><?= $tk($m['making']) ?></td></tr>
            <tr><td>Discount</td><td class="m-due">- <?= $tk($m['discount']) ?></td></tr>
            <tr class="m-total"><td>TOTAL</td><td><?= $tk($m['total']) ?></td></tr>
            <tr><th colspan="2" class="m-sub">Payment history</th></tr>
            <?php if ($m['payments']): ?>
                <?php foreach ($m['payments'] as [$pd, $pa, $pm]): ?>
                    <tr><td><?= e($pd) ?><small><?= e($pm) ?></small></td><td><?= $tk($pa) ?></td></tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="2" class="m-empty">No payments yet</td></tr>
            <?php endif; ?>
            <tr><th colspan="2" class="m-sub">Due summary</th></tr>
            <tr><td>Paid</td><td class="m-paid"><?= $tk($m['paid']) ?></td></tr>
            <tr><td>Due</td><td class="m-due"><?= $tk($m['due']) ?></td></tr>
        </table>
    </section>

    <!-- ===== Terms + signature ===== -->
    <section class="m-foot">
        <div class="m-terms">
            <?php if ($terms): ?>
                <h4>Terms &amp; Conditions</h4>
                <ul><?php foreach ($terms as $t): ?><li><?= e($t) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
        </div>
        <div class="m-sign">Seller Signature</div>
    </section>

    <footer class="m-bar">
        <?php if ($contact): ?><div class="m-contact"><?= implode('<i>·</i>', array_map('e', $contact)) ?></div><?php endif; ?>
        <div class="m-gen">This memo is computer generated.</div>
    </footer>
</div>
