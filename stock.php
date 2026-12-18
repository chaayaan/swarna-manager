<?php
/** stock.php — ready-made stock: list + create + update (one page) */
require 'config.php';
require 'weight_helper.php';
$user = require_login();
$shop = require_shop((int)$user['id']);
$sid  = (int)$shop['id'];
$uid  = (int)$user['id'];
$errors = [];

$editId = (int)($_GET['edit'] ?? 0);
$edit = $editId
    ? $db->execute_query('SELECT * FROM sales_items_stock WHERE id = ? AND shop_id = ?', [$editId, $sid])->fetch_assoc()
    : null;
$showForm = isset($_GET['new']) || $edit;
$gram = (float)($edit['weight'] ?? 0);

/** Save uploaded image, return relative path or null. Adds to $errors on failure. */
$saveImage = function () use (&$errors): ?string {
    $f = $_FILES['image'] ?? null;
    if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK) { $errors[] = 'Image upload failed.'; return null; }
    if ($f['size'] > 3 * 1024 * 1024) { $errors[] = 'Image must be under 3 MB.'; return null; }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = match ($mime) { 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', default => null };
    if (!$ext || !getimagesize($f['tmp_name'])) { $errors[] = 'Only JPG, PNG or WEBP images are allowed.'; return null; }
    if (!is_dir(__DIR__ . '/uploads')) mkdir(__DIR__ . '/uploads', 0755, true);
    $name = 'uploads/stock_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], __DIR__ . '/' . $name)) { $errors[] = 'Could not save image.'; return null; }
    return $name;
};
$removeImage = function (?string $path): void {
    if ($path && str_starts_with($path, 'uploads/') && is_file(__DIR__ . '/' . $path)) unlink(__DIR__ . '/' . $path);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $item = $id ? $db->execute_query('SELECT * FROM sales_items_stock WHERE id = ? AND shop_id = ?', [$id, $sid])->fetch_assoc() : null;

    if ($action === 'delete' && $item) {
        $hasSales = $db->execute_query('SELECT COUNT(*) FROM sale_items WHERE sales_item_id = ?', [$id])->fetch_column();
        if ($hasSales) {
            flash('This item has sales. Set quantity instead of deleting.', 'error');
            redirect("stock.php?edit=$id");
        }
        $db->execute_query('DELETE FROM sales_items_stock WHERE id = ? AND shop_id = ?', [$id, $sid]);
        $removeImage($item['img_path']);
        flash('Stock item deleted.');
        redirect('stock.php');
    }

    if ($action === 'save') {
        $name = post_str('ornament_name');
        $karat = in_array($_POST['karat'] ?? '', KARATS, true) ? $_POST['karat'] : '22K';
        $gram = weight_from_input($_POST, 'w');
        $qty  = max(0, (int)($_POST['total_quantity'] ?? 0));
        $addQty = max(0, (int)($_POST['add_qty'] ?? 0));

        if ($name === '') $errors[] = 'Ornament name is required.';
        if ($gram <= 0) $errors[] = 'Enter weight per piece.';
        if ($item) {
            $qty += $addQty;
            if ($qty < (int)$item['sale_qty']) $errors[] = "Total quantity cannot be less than sold quantity ({$item['sale_qty']}).";
        } elseif ($qty < 1) {
            $errors[] = 'Quantity must be at least 1.';
        }

        $img = $errors ? null : $saveImage();

        if (!$errors) {
            if ($item) {
                $db->execute_query(
                    'UPDATE sales_items_stock SET ornament_name = ?, karat = ?, weight = ?, total_quantity = ?, img_path = COALESCE(?, img_path)
                     WHERE id = ? AND shop_id = ?',
                    [$name, $karat, $gram, $qty, $img, $id, $sid]
                );
                if ($img) $removeImage($item['img_path']);
                flash('Stock updated.');
            } else {
                $db->execute_query(
                    'INSERT INTO sales_items_stock (user_id, shop_id, ornament_name, karat, weight, img_path, total_quantity) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$uid, $sid, $name, $karat, $gram, $img, $qty]
                );
                flash('Item added to stock.');
            }
            redirect('stock.php');
        }
        $showForm = true;
        $edit = $item;
    }
}

// ----- List -----
$filter = (string)($_GET['f'] ?? 'all');
$q = trim((string)($_GET['q'] ?? ''));
$having = match ($filter) {
    'in'  => 'AND total_quantity > sale_qty',
    'out' => 'AND total_quantity <= sale_qty',
    default => '',
};
$items = $db->execute_query(
    "SELECT * FROM sales_items_stock WHERE shop_id = ? AND ornament_name LIKE ? $having ORDER BY (total_quantity > sale_qty) DESC, id DESC",
    [$sid, "%$q%"]
)->fetch_all(MYSQLI_ASSOC);

$totals = $db->execute_query(
    'SELECT COALESCE(SUM(total_quantity - sale_qty),0) AS pcs, COALESCE(SUM((total_quantity - sale_qty) * weight),0) AS gram
     FROM sales_items_stock WHERE shop_id = ?',
    [$sid]
)->fetch_assoc();

$v = fn(string $k, $d = '') => $_SERVER['REQUEST_METHOD'] === 'POST' ? old($k, $d) : (string)($edit[$k] ?? $d);

$pageTitle = $showForm ? ($edit ? 'Update Stock' : 'Add Stock') : 'Stock';
$activeTab = 'stock';
$backUrl   = $showForm ? 'stock.php' : null;
$appbarAction = $showForm ? '' : '<a href="stock.php?new=1" class="btn btn-sm desk-only"><i class="bi bi-plus-lg"></i> Add stock</a><a href="stock.php?new=1" class="icon-btn primary mob-only" aria-label="Add"><i class="bi bi-plus-circle"></i></a>';
require 'navbar.php';
?>

<?php if ($showForm): ?>
    <?php if ($errors): ?>
        <div class="alert alert-error"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <?php if ($edit): ?>
        <div class="card stats" style="margin-top:0;grid-template-columns:repeat(3,1fr);text-align:center;gap:6px">
            <div><div class="muted small">Total</div><b><?= (int)$edit['total_quantity'] ?></b></div>
            <div><div class="muted small">Sold</div><b class="text-primary"><?= (int)$edit['sale_qty'] ?></b></div>
            <div><div class="muted small">Available</div><b class="text-success"><?= (int)$edit['total_quantity'] - (int)$edit['sale_qty'] ?></b></div>
        </div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" class="card narrow">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">

        <label class="upload field">
            <?php if (!empty($edit['img_path'])): ?>
                <img id="img-prev" src="<?= e($edit['img_path']) ?>" alt="">
            <?php else: ?>
                <img id="img-prev" hidden alt=""><span class="ph" id="img-ph"><i class="bi bi-camera"></i></span>
            <?php endif; ?>
            <div>
                <b class="small">Photo</b>
                <div class="muted small">Tap to take or choose a photo (max 3 MB)</div>
            </div>
            <input type="file" name="image" accept="image/*" capture="environment" data-preview="img-prev"
                   onchange="var p=document.getElementById('img-ph'); if(p) p.remove();">
        </label>

        <div class="grid-2">
            <div class="field">
                <label>Ornament name <span class="req">*</span></label>
                <input type="text" name="ornament_name" value="<?= e($v('ornament_name')) ?>" placeholder="e.g. Ring" required>
            </div>
            <div class="field">
                <label>Karat</label>
                <select name="karat">
                    <?php foreach (KARATS as $k): ?><option <?= $v('karat', '22K') === $k ? 'selected' : '' ?>><?= $k ?></option><?php endforeach; ?>
                </select>
            </div>
        </div>
        <?= weight_input_html('w', $gram, 'Weight per piece') ?>

        <?php if ($edit): ?>
            <div class="grid-2">
                <div class="field">
                    <label>Total quantity</label>
                    <input type="number" name="total_quantity" inputmode="numeric" min="<?= (int)$edit['sale_qty'] ?>" value="<?= e($v('total_quantity')) ?>">
                </div>
                <div class="field">
                    <label>+ Add new pieces</label>
                    <input type="number" name="add_qty" inputmode="numeric" min="0" value="0">
                </div>
            </div>
        <?php else: ?>
            <div class="field">
                <label>Quantity (pieces) <span class="req">*</span></label>
                <input type="number" name="total_quantity" inputmode="numeric" min="1" value="<?= e($v('total_quantity', '1')) ?>" required>
            </div>
        <?php endif; ?>

        <button class="btn" type="submit"><i class="bi bi-check2"></i> <?= $edit ? 'Update stock' : 'Add to stock' ?></button>
    </form>

    <?php if ($edit && (int)$edit['sale_qty'] === 0): ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
            <button class="btn btn-danger" type="submit" data-confirm="Delete this stock item?"><i class="bi bi-trash"></i> Delete item</button>
        </form>
    <?php elseif ($edit): ?>
        <a class="btn btn-light" href="sale_create.php?item=<?= (int)$edit['id'] ?>"><i class="bi bi-bag-plus"></i> Sell this item</a>
    <?php endif; ?>

<?php else: ?>
    <div class="stats" style="margin-top:0;margin-bottom:14px">
        <div class="stat"><div class="ic ic-red"><i class="bi bi-gem"></i></div><div class="v"><?= (int)$totals['pcs'] ?> pcs</div><div class="l">Available pieces</div></div>
        <div class="stat"><div class="ic ic-amber"><i class="bi bi-speedometer2"></i></div><div class="v" style="font-size:13px"><?= e(format_weight((float)$totals['gram'], false)) ?></div><div class="l"><?= number_format((float)$totals['gram'], 3) ?> gram in stock</div></div>
    </div>

    <form class="search" method="get">
        <input type="hidden" name="f" value="<?= e($filter) ?>">
        <i class="bi bi-search"></i>
        <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Search ornament">
    </form>
    <div class="chips">
        <?php foreach (['all' => 'All', 'in' => 'In stock', 'out' => 'Sold out'] as $k => $label): ?>
            <a class="chip <?= $filter === $k ? 'active' : '' ?>" href="?f=<?= $k ?>&q=<?= urlencode($q) ?>"><?= $label ?></a>
        <?php endforeach; ?>
    </div>

    <?php if (!$items): ?>
        <div class="empty"><i class="bi bi-gem"></i><b>No stock items</b>Tap + to add ready-made ornaments.</div>
    <?php else: ?>
        <div class="list stock-list">
            <?php foreach ($items as $it):
                $avail = (int)$it['total_quantity'] - (int)$it['sale_qty']; ?>
                <a class="list-item" href="stock.php?edit=<?= $it['id'] ?>">
                    <?php if ($it['img_path']): ?>
                        <img class="thumb" src="<?= e($it['img_path']) ?>" alt="" loading="lazy">
                    <?php else: ?>
                        <span class="thumb"><i class="bi bi-gem"></i></span>
                    <?php endif; ?>
                    <div class="grow">
                        <div class="title"><?= e($it['ornament_name']) ?> <span class="karat"><?= e($it['karat']) ?></span></div>
                        <div class="sub"><?= e(format_weight($it['weight'])) ?></div>
                        <div class="sub">Sold <?= (int)$it['sale_qty'] ?> of <?= (int)$it['total_quantity'] ?></div>
                    </div>
                    <div class="end">
                        <?php if ($avail > 0): ?>
                            <b class="text-success"><?= $avail ?></b><small class="muted">left</small>
                        <?php else: ?>
                            <span class="badge b-cancelled">Sold out</span>
                        <?php endif; ?>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <a href="stock.php?new=1" class="fab" aria-label="Add stock"><i class="bi bi-plus-lg"></i></a>
<?php endif; ?>
</main></div></div></body></html>
