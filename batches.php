<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
requireRole('ADMIN', 'MANAGER');

$pdo = db();
$tenantId = currentTenantId();
$error = null;
$branchesStmt = $pdo->prepare('SELECT * FROM branches WHERE tenant_id = ? ORDER BY name');
$branchesStmt->execute([$tenantId]);
$branches = $branchesStmt->fetchAll();
// Hang co bien the thi chon tung bien the: moi bien the co lo rieng.
$productsStmt = $pdo->prepare(
    "SELECT p.id AS k, p.sku, p.name FROM products p WHERE p.tenant_id = ? AND p.is_active = 1 AND p.product_type = 'PRODUCT'
       AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.is_active = 1)
     UNION ALL
     SELECT CONCAT(p.id, ':', v.id), v.sku, CONCAT(p.name, ' - ', v.name) FROM product_variants v JOIN products p ON p.id = v.product_id
     WHERE p.tenant_id = ? AND v.is_active = 1 AND p.is_active = 1 AND p.product_type = 'PRODUCT' ORDER BY name"
);
$productsStmt->execute([$tenantId, $tenantId]);
$products = $productsStmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $action = $_POST['action'] ?? 'create';

    if ($action === 'warn_days') {
        setSetting('expiry_warn_days', (string) max(1, min(365, (int) ($_POST['expiry_warn_days'] ?? 30))));
        logActivity('EXPIRY_WARN_DAYS_UPDATE');
        redirect('batches.php?saved=1');
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        // Xoa lo hang qua JOIN kiem tra chi nhanh thuoc dung tenant - tranh xoa nham lo
        // hang cua tenant khac neu doan duoc id.
        $st = $pdo->prepare('SELECT b.product_id, b.lot_number, b.quantity FROM product_batches b JOIN branches br ON br.id = b.branch_id WHERE b.id = ? AND br.tenant_id = ?');
        $st->execute([$id, $tenantId]);
        if ($lo = $st->fetch()) {
            $pdo->prepare('DELETE FROM product_batches WHERE id = ?')->execute([$id]);
            logActivity('BATCH_DELETE', "product_id={$lo['product_id']} lot={$lo['lot_number']} qty=" . fmtQty($lo['quantity']));
        }
        redirect('batches.php');
    } else {
        [$productId, $variantId] = array_pad(array_map('intval', explode(':', (string) ($_POST['product_id'] ?? ''))), 2, 0);
        $branchId = (int) ($_POST['branch_id'] ?? 0);
        $lotNumber = post('lot_number');
        $expiryDate = post('expiry_date') ?: null;
        $quantity = postQty('quantity');

        if (!$productId || !$branchId || $lotNumber === '' || $quantity <= 0) {
            $error = 'Vui lòng chọn sản phẩm, chi nhánh, nhập số lô và số lượng lớn hơn 0';
        } else {
            // Xac nhan san pham + chi nhanh chon thuc su thuoc tenant hien tai truoc khi ghi -
            // tranh gan lo hang vao product_id/branch_id cua tenant khac qua request thu cong.
            $ownProduct = $pdo->prepare('SELECT id FROM products WHERE id = ? AND tenant_id = ?');
            $ownProduct->execute([$productId, $tenantId]);
            $bienThe = $pdo->prepare('SELECT id FROM product_variants WHERE product_id = ? AND is_active = 1');
            $bienThe->execute([$productId]);
            $bienThe = array_map('intval', $bienThe->fetchAll(PDO::FETCH_COLUMN));
            $ownBranch = $pdo->prepare('SELECT id FROM branches WHERE id = ? AND tenant_id = ?');
            $ownBranch->execute([$branchId, $tenantId]);

            if (!$ownProduct->fetch() || !$ownBranch->fetch()) {
                $error = 'Sản phẩm hoặc chi nhánh không hợp lệ';
            } elseif ($bienThe ? !in_array($variantId, $bienThe, true) : $variantId !== 0) {
                $error = 'Vui lòng chọn đúng biến thể của sản phẩm';
            } else {
                $pdo->prepare('INSERT INTO product_batches (product_id, variant_id, branch_id, lot_number, expiry_date, quantity) VALUES (?,?,?,?,?,?)')
                    ->execute([$productId, $variantId ?: null, $branchId, $lotNumber, $expiryDate, $quantity]);
                logActivity('BATCH_CREATE', "product_id=$productId" . ($variantId ? " variant_id=$variantId" : '') . " lot=$lotNumber qty=" . fmtQty($quantity));
                redirect('batches.php');
            }
        }
    }
}

$warnDays = expiryWarnDays();
$filter = $_GET['f'] ?? '';
$batchesStmt = $pdo->prepare(
    "SELECT b.*, CONCAT_WS(' - ', p.name, v.name) AS product_name, COALESCE(v.sku, p.sku) AS sku, br.name AS branch_name,
            b.variant_id IS NULL AND EXISTS (SELECT 1 FROM product_variants x WHERE x.product_id = b.product_id AND x.is_active = 1) AS thieu_bien_the
     FROM product_batches b
     JOIN products p ON p.id = b.product_id
     LEFT JOIN product_variants v ON v.id = b.variant_id
     JOIN branches br ON br.id = b.branch_id
     WHERE b.quantity > 0 AND br.tenant_id = ?" .
    ($filter === 'het' ? ' AND b.expiry_date < CURDATE()' : '') .
    ($filter === 'can' ? ' AND b.expiry_date >= CURDATE() AND b.expiry_date <= DATE_ADD(CURDATE(), INTERVAL ' . (int) $warnDays . ' DAY)' : '') .
    " ORDER BY (b.expiry_date IS NULL), b.expiry_date"
);
$batchesStmt->execute([$tenantId]);
$batches = $batchesStmt->fetchAll();
$cntHet = (int) $pdo->query("SELECT COUNT(*) FROM product_batches b JOIN branches br ON br.id = b.branch_id WHERE b.quantity > 0 AND b.expiry_date < CURDATE() AND br.tenant_id = " . (int) $tenantId)->fetchColumn();
$cntCan = (int) $pdo->query("SELECT COUNT(*) FROM product_batches b JOIN branches br ON br.id = b.branch_id WHERE b.quantity > 0 AND b.expiry_date >= CURDATE() AND b.expiry_date <= DATE_ADD(CURDATE(), INTERVAL " . (int) $warnDays . " DAY) AND br.tenant_id = " . (int) $tenantId)->fetchColumn();

require_once __DIR__ . '/inc_header.php';
?>

<?= thanhTabNghiepVu('kho') ?>
<a href="settings.php" class="muted" style="font-size:14px;">← Cấu hình</a>
<h1 style="font-size:24px;font-weight:600;margin:8px 0 8px;">Lô hàng & Hạn sử dụng</h1>
<p class="muted" style="margin:0 0 16px;font-size:13px;">
  Theo dõi lô hàng theo hạn sử dụng cho từng sản phẩm/chi nhánh (sổ phụ, không thay thế tồn kho
  chính). Khi bán hàng, hệ thống tự động trừ vào lô có hạn sử dụng gần nhất trước
  (FEFO — First Expired, First Out) nếu sản phẩm có khai báo lô; sản phẩm không khai báo lô vẫn bán
  bình thường theo tồn kho như cũ.
</p>

<?php if (isset($_GET['saved'])): ?><div class="alert alert-success">Đã lưu</div><?php endif; ?>
<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:12px;">
  <a class="btn <?= $filter === '' ? '' : 'btn-secondary' ?>" href="batches.php">Tất cả</a>
  <a class="btn <?= $filter === 'can' ? '' : 'btn-secondary' ?>" href="batches.php?f=can">Sắp hết hạn (<?= $cntCan ?>)</a>
  <a class="btn <?= $filter === 'het' ? '' : 'btn-secondary' ?>" href="batches.php?f=het" style="<?= $cntHet ? 'border-color:#dc2626;' : '' ?>">Đã hết hạn (<?= $cntHet ?>)</a>
  <a class="btn btn-secondary" href="xuat_huy.php">🗑️ Xuất hủy hàng</a>
  <form method="post" style="display:flex;gap:6px;align-items:center;margin-left:auto;">
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
    <input type="hidden" name="action" value="warn_days">
    <label style="font-size:13px;">Cảnh báo trước</label>
    <input class="input" type="number" min="1" max="365" name="expiry_warn_days" value="<?= (int) $warnDays ?>" style="width:80px;">
    <span style="font-size:13px;">ngày</span>
    <button class="btn btn-secondary" type="submit">Lưu</button>
  </form>
</div>

<div class="card" style="max-width:640px;margin-bottom:24px;">
  <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
    <input type="hidden" name="action" value="create">
    <div class="grid-2">
      <div class="field">
        <label>Sản phẩm *</label>
        <select class="input" name="product_id" required>
          <option value="">— Chọn sản phẩm —</option>
          <?php foreach ($products as $p): ?>
            <option value="<?= e($p['k']) ?>"><?= e($p['name']) ?> (<?= e($p['sku']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Chi nhánh *</label>
        <select class="input" name="branch_id" required>
          <?php foreach ($branches as $b): ?>
            <option value="<?= (int) $b['id'] ?>"><?= e($b['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="grid-2">
      <div class="field"><label>Số lô *</label><input class="input" name="lot_number" required placeholder="vd: LOT20260901"></div>
      <div class="field"><label>Hạn sử dụng</label><input class="input" type="date" name="expiry_date"></div>
    </div>
    <div class="field"><label>Số lượng *</label><input class="input" type="number" min="0.001" step="0.001" name="quantity" required></div>
    <button type="submit" class="btn">Thêm lô hàng</button>
  </form>
</div>

<div class="card" style="padding:0;overflow-x:auto;">
  <table class="xep-dt" data-ten="0">
    <thead><tr><th>Sản phẩm</th><th>Chi nhánh</th><th>Số lô</th><th>Hạn sử dụng</th><th class="text-right">Số lượng còn</th><th></th></tr></thead>
    <tbody>
      <?php if (!$batches): ?><tr><td colspan="6" class="text-center muted" style="padding:24px;">Chưa có lô hàng nào.</td></tr><?php endif; ?>
      <?php foreach ($batches as $b): ?>
        <?php
          $expiringSoon = $b['expiry_date'] && strtotime($b['expiry_date']) <= strtotime('+' . $warnDays . ' days');
          $expired = $b['expiry_date'] && strtotime($b['expiry_date']) < strtotime('today');
        ?>
        <tr>
          <td><?= e($b['product_name']) ?> <span class="muted" style="font-family:monospace;font-size:12px;">(<?= e($b['sku']) ?>)</span><?php if ($b['thieu_bien_the']): ?><div class="muted" style="font-size:12px;">Lô chưa ghi biến thể nên không tự trừ khi bán. Hãy xóa rồi thêm lại đúng biến thể.</div><?php endif; ?></td>
          <td class="muted"><?= e($b['branch_name']) ?></td>
          <td style="font-family:monospace;"><?= e($b['lot_number']) ?></td>
          <td>
            <?php if ($b['expiry_date']): ?>
              <?= date('d/m/Y', strtotime($b['expiry_date'])) ?>
              <?php if ($expired): ?><span class="badge badge-red">Đã hết hạn</span>
              <?php elseif ($expiringSoon): ?><span class="badge badge-red">Sắp hết hạn</span><?php endif; ?>
            <?php else: ?><span class="muted">—</span><?php endif; ?>
          </td>
          <td class="text-right"><?= fmtQty($b['quantity']) ?></td>
          <td class="text-right" style="white-space:nowrap;">
            <?php if ($expired || $expiringSoon): ?>
              <a class="btn btn-secondary" style="padding:4px 10px;font-size:12px;" href="xuat_huy.php?batch_id=<?= (int) $b['id'] ?>"><?= $expired ? 'Xuất hủy' : 'Xả/hủy' ?></a>
              <?php if (!$expired): ?><a class="btn btn-secondary" style="padding:4px 10px;font-size:12px;" href="product_form.php?id=<?= (int) $b['product_id'] ?>" title="Mở sản phẩm để giảm giá bán xả hàng (gợi ý giảm 30%)">Giảm giá</a><?php endif; ?>
            <?php endif; ?>
            <form method="post" style="display:inline;" onsubmit="return confirm('Xóa lô hàng này?');">
              <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
              <button type="submit" class="btn btn-danger" style="padding:4px 10px;font-size:12px;">Xóa</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php require_once __DIR__ . '/inc_footer.php'; ?>
