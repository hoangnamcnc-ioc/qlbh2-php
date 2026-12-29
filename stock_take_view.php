<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
$currentUser = requireRole('ADMIN', 'MANAGER');

$pdo = db();
$id = (int) ($_GET['id'] ?? 0);

// Loc theo tenant ngay tu SELECT - phieu kiem hang cua tenant khac coi nhu "khong ton tai",
// khong chi dua vao check MANAGER ben duoi (ADMIN truoc day bypass hoan toan check chi nhanh).
$stmt = $pdo->prepare(
    'SELECT t.*, b.name AS branch_name, u.name AS created_by_name
     FROM stock_takes t JOIN branches b ON b.id = t.branch_id JOIN users u ON u.id = t.created_by_id
     WHERE t.id = ? AND b.tenant_id = ?'
);
$stmt->execute([$id, currentTenantId()]);
$take = $stmt->fetch();
if (!$take) redirect('stock_takes.php');

// MANAGER chỉ được xem phiếu kiểm hàng của chi nhánh mình.
if (!hasRole('ADMIN') && (int) $take['branch_id'] !== effectiveBranchId($currentUser)) {
    http_response_code(403);
    require_once __DIR__ . '/inc_header.php';
    echo '<div class="alert alert-error">Bạn không có quyền xem phiếu kiểm hàng của chi nhánh khác.</div>';
    require_once __DIR__ . '/inc_footer.php';
    exit;
}

$items = $pdo->prepare(
    'SELECT i.*, p.name AS product_name, v.name AS variant_name
     FROM stock_take_items i
     JOIN products p ON p.id = i.product_id
     LEFT JOIN product_variants v ON v.id = i.variant_id
     WHERE i.take_id = ?'
);
$items->execute([$id]);
$items = $items->fetchAll();

require_once __DIR__ . '/inc_header.php';
?>

<a href="stock_takes.php" class="muted" style="font-size:14px;">← Danh sách phiếu kiểm hàng</a>
<div style="display:flex;align-items:center;justify-content:space-between;">
  <h1 style="font-size:24px;font-weight:600;font-family:monospace;margin:8px 0 4px;"><?= e($take['code']) ?></h1>
  <?php if ($take['status'] === 'DRAFT'): ?>
    <form method="post" action="stock_take_balance.php" onsubmit="return confirm('Cân bằng kho theo số liệu đã kiểm? Tồn kho hệ thống sẽ được cập nhật ngay.');">
      <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
      <input type="hidden" name="take_id" value="<?= (int) $take['id'] ?>">
      <button type="submit" class="btn">Cân bằng kho</button>
    </form>
  <?php endif; ?>
</div>
<p class="muted" style="margin:0 0 8px;"><?= date('d/m/Y H:i', strtotime($take['created_at'])) ?> · <?= e($take['branch_name']) ?> · Tạo bởi <?= e($take['created_by_name']) ?></p>
<p style="margin:0 0 24px;">
  <?php if ($take['status'] === 'BALANCED'): ?>
    <span class="badge badge-green">Đã cân bằng</span>
    <span class="muted" style="font-size:13px;"> — lúc <?= date('d/m/Y H:i', strtotime($take['balanced_at'])) ?></span>
  <?php else: ?>
    <span class="badge badge-gray">Chưa cân bằng (nháp)</span>
  <?php endif; ?>
</p>

<?php if ($take['note']): ?><p class="muted">Ghi chú: <?= e($take['note']) ?></p><?php endif; ?>

<div class="card" style="padding:0;overflow-x:auto;">
  <table class="bang-gon">
    <thead><tr><th>Sản phẩm</th><th class="text-right">Tồn hệ thống</th><th class="text-right">SL thực tế</th><th class="text-right">Chênh lệch</th></tr></thead>
    <tbody>
      <?php foreach ($items as $it): $diff = round((float) $it['counted_qty'] - (float) $it['system_qty'], 3); ?>
        <tr>
          <td><?= e($it['product_name']) ?><?php if ($it['variant_name']): ?> <span class="muted">(<?= e($it['variant_name']) ?>)</span><?php endif; ?></td>
          <td class="text-right muted"><?= fmtQty($it['system_qty']) ?></td>
          <td class="text-right"><?= fmtQty($it['counted_qty']) ?></td>
          <td class="text-right" style="font-weight:600;<?= $diff == 0 ? '' : ($diff > 0 ? 'color:#059669;' : 'color:#dc2626;') ?>">
            <?= $diff > 0 ? '+' : '' ?><?= fmtQty($diff) ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php require_once __DIR__ . '/inc_footer.php'; ?>
