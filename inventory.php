<?php
require_once __DIR__ . '/inc_header.php';
echo thanhTabNghiepVu('kho');

$pdo = db();
$tenantId = currentTenantId();
$branchesStmt = $pdo->prepare('SELECT * FROM branches WHERE tenant_id = ? ORDER BY name');
$branchesStmt->execute([$tenantId]);
$branches = $branchesStmt->fetchAll();
// Thu ngan (CASHIER) chi duoc xem ton kho chi nhanh cua minh, khong duoc xem/loc sang chi
// nhanh khac qua tham so branch_id tren URL - tranh lo du lieu ton kho toan chuoi cho nhan
// vien cap thap nhat. ADMIN/MANAGER van xem duoc toan bo hoac loc theo tung chi nhanh.
$branchId = hasRole('ADMIN', 'MANAGER') ? (int) ($_GET['branch_id'] ?? 0) : effectiveBranchId($currentUser);
if ($branchId && !in_array($branchId, array_map('intval', array_column($branches, 'id')), true)) {
    $branchId = 0;
}
$cnSuaTon = chiNhanhDuocSuaTon($currentUser);
$q = trim($_GET['q'] ?? '');
$lowOnly = isset($_GET['low_only']);

$sql = 'SELECT i.*, p.name AS product_name, COALESCE(v.sku, p.sku) AS sku, v.name AS variant_name, b.name AS branch_name,
               (i.variant_id IS NULL AND i.quantity > 0 AND EXISTS (SELECT 1 FROM product_variants pv WHERE pv.product_id = i.product_id AND pv.is_active = 1)) AS chua_chia,
               (i.quantity * COALESCE(v.cost_price, p.cost_price)) AS stock_value
        FROM inventory i
        JOIN products p ON p.id = i.product_id
        LEFT JOIN product_variants v ON v.id = i.variant_id
        JOIN branches b ON b.id = i.branch_id';
// Luon gioi han trong dung cac chi nhanh cua tenant hien tai, ke ca khi xem "Tat ca chi
// nhanh" (branchId=0) - khong duoc lo ton kho cua tenant khac.
$where = ['b.tenant_id = ?'];
$params = [$tenantId];
if ($branchId) {
    $where[] = 'i.branch_id = ?';
    $params[] = $branchId;
}
if ($q !== '') {
    $where[] = '(p.name LIKE ? OR p.sku LIKE ? OR v.name LIKE ? OR v.sku LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($lowOnly) {
    $where[] = 'i.min_stock > 0 AND i.quantity <= i.min_stock';
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$countStmt = $pdo->prepare('SELECT COUNT(*) FROM inventory i JOIN products p ON p.id = i.product_id LEFT JOIN product_variants v ON v.id = i.variant_id JOIN branches b ON b.id = i.branch_id' . $whereSql);
$countStmt->execute($params);
$totalInventory = (int) $countStmt->fetchColumn();

$page = trangHienTai();
$pageSize = 200;
$offset = ($page - 1) * $pageSize;
$sql .= $whereSql . ' ORDER BY i.updated_at DESC LIMIT ' . $pageSize . ' OFFSET ' . $offset;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$inventories = $stmt->fetchAll();
?>

<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:24px;">
  <h1 style="font-size:24px;font-weight:600;margin:0;">Quản lý kho</h1>
  <?php if (hasRole('ADMIN', 'MANAGER')): ?>
    <a href="inventory_import.php" class="btn btn-secondary">Nhập tồn kho từ file</a>
  <?php endif; ?>
</div>

<?php if (!empty($_GET['err'])): ?><div class="alert alert-error"><?= e($_GET['err']) ?></div><?php endif; ?>
<form style="margin-bottom:16px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
  <input type="text" name="q" class="input" style="max-width:260px;" placeholder="Tìm theo tên sản phẩm hoặc SKU..." value="<?= e($q) ?>">
  <?php if (hasRole('ADMIN', 'MANAGER')): ?>
  <select name="branch_id" class="input" style="max-width:240px;">
    <option value="">Tất cả chi nhánh</option>
    <?php foreach ($branches as $b): ?>
      <option value="<?= (int) $b['id'] ?>" <?= $branchId === (int) $b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <?php endif; ?>
  <label style="font-weight:400;font-size:13px;"><input type="checkbox" name="low_only" value="1" <?= $lowOnly ? 'checked' : '' ?>> Chỉ hiện dưới định mức</label>
  <button type="submit" class="btn btn-secondary">Lọc</button>
</form>

<div class="card" style="padding:0;overflow-x:auto;">
  <table class="xep-dt">
    <thead>
      <tr><th>SKU</th><th>Sản phẩm</th><th>Chi nhánh</th><th class="text-right">Tồn kho</th><th class="text-right">Định mức</th><?php if (hasRole('ADMIN', 'MANAGER')): ?><th class="text-right">Giá trị tồn</th><?php endif; ?><th>Trạng thái</th></tr>
    </thead>
    <tbody>
      <?php if (!$inventories): ?>
        <tr><td colspan="7" class="text-center muted" style="padding:32px;">Chưa có dữ liệu tồn kho.</td></tr>
      <?php endif; ?>
      <?php foreach ($inventories as $inv): $isLow = (float) $inv['min_stock'] > 0 && (float) $inv['quantity'] <= (float) $inv['min_stock']; ?>
        <tr>
          <td class="muted" style="font-family:monospace;font-size:12px;"><?= e($inv['sku']) ?></td>
          <td class="xep-ten"><a href="product_form.php?id=<?= (int) $inv['product_id'] ?>"><?= e($inv['product_name']) ?><?php if ($inv['variant_name']): ?> <span class="muted">(<?= e($inv['variant_name']) ?>)</span><?php endif; ?></a><?php if ($inv['chua_chia']): ?> <a href="product_form.php?id=<?= (int) $inv['product_id'] ?>#bien-the" class="badge badge-red" title="Hàng này bán theo biến thể, số tồn chưa chia thì chưa bán được">Chưa chia biến thể</a><?php endif; ?></td>
          <td><?= e($inv['branch_name']) ?></td>
          <td class="text-right" style="font-weight:600;">
            <?php if (hasRole('ADMIN', 'MANAGER') && (!$cnSuaTon || (int) $inv['branch_id'] === $cnSuaTon)): ?>
              <form method="post" action="inventory_save.php" style="display:inline-flex;gap:4px;align-items:center;justify-content:flex-end;" onsubmit="return confirm('Đặt lại số tồn của mặt hàng này? Nếu hàng đã có mua bán, phần chênh lệch được ghi thành phiếu kiểm hàng.')">
                <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="product_id" value="<?= (int) $inv['product_id'] ?>">
                <input type="hidden" name="variant_id" value="<?= (int) $inv['variant_id'] ?>">
                <input type="hidden" name="branch_id" value="<?= (int) $inv['branch_id'] ?>">
                <input type="hidden" name="min_stock" value="<?= (int) $inv['min_stock'] ?>">
                <input type="hidden" name="max_stock" value="<?= e((string) $inv['max_stock']) ?>">
                <input type="hidden" name="storage_location" value="<?= e((string) $inv['storage_location']) ?>">
                <input type="hidden" name="redirect" value="inventory.php<?= !empty($_SERVER['QUERY_STRING']) ? '?' . e($_SERVER['QUERY_STRING']) : '' ?>">
                <input type="number" name="quantity" step="0.001" value="<?= e(fmtQty($inv['quantity'])) ?>" style="width:80px;text-align:right;padding:3px 6px;border:1px solid #cbd5e1;border-radius:4px;font-size:13px;">
                <button type="submit" class="btn btn-secondary" style="padding:3px 8px;font-size:12px;">Lưu</button>
              </form>
            <?php else: ?>
              <?= fmtQty($inv['quantity']) ?>
            <?php endif; ?>
          </td>
          <td class="text-right muted"><?= (int) $inv['min_stock'] ?></td>
          <?php if (hasRole('ADMIN', 'MANAGER')): ?><td class="text-right"><?= money($inv['stock_value']) ?></td><?php endif; ?>
          <td>
            <?php if ($isLow): ?>
              <span class="badge badge-red">Dưới định mức</span>
            <?php else: ?>
              <span class="badge badge-green">Bình thường</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php veKhoiPhanTrang($totalInventory, $page, $pageSize); ?>

<?php require_once __DIR__ . '/inc_footer.php'; ?>
