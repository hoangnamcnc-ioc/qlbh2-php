<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
$currentUser = requireRole('ADMIN', 'MANAGER');

$pdo = db();
$id = (int) ($_GET['id'] ?? 0);

$stmt = $pdo->prepare(
    'SELECT t.*, fb.name AS from_branch_name, tb.name AS to_branch_name, u.name AS created_by_name
     FROM stock_transfers t
     JOIN branches fb ON fb.id = t.from_branch_id
     JOIN branches tb ON tb.id = t.to_branch_id
     JOIN users u ON u.id = t.created_by_id
     WHERE t.id = ? AND fb.tenant_id = ?'
);
$stmt->execute([$id, currentTenantId()]);
$transfer = $stmt->fetch();
if (!$transfer) redirect('stock_transfers.php');

// MANAGER chỉ được xem phiếu chuyển hàng liên quan đến chi nhánh mình (chuyển đi hoặc nhận).
$myBranchId = effectiveBranchId($currentUser);
$isInvolved = hasRole('ADMIN') || (int) $transfer['from_branch_id'] === $myBranchId || (int) $transfer['to_branch_id'] === $myBranchId;
if (!$isInvolved) {
    http_response_code(403);
    require_once __DIR__ . '/inc_header.php';
    echo '<div class="alert alert-error">Bạn không có quyền xem phiếu chuyển hàng này.</div>';
    require_once __DIR__ . '/inc_footer.php';
    exit;
}
$canReceive = hasRole('ADMIN') || (int) $transfer['to_branch_id'] === $myBranchId;
$canCancel = hasRole('ADMIN') || (int) $transfer['from_branch_id'] === $myBranchId || (int) $transfer['to_branch_id'] === $myBranchId;

$items = $pdo->prepare(
    'SELECT i.*, p.name AS product_name, v.name AS variant_name
     FROM stock_transfer_items i
     JOIN products p ON p.id = i.product_id
     LEFT JOIN product_variants v ON v.id = i.variant_id
     WHERE i.transfer_id = ?'
);
$items->execute([$id]);
$items = $items->fetchAll();
$loCua = [];
$lo = $pdo->prepare('SELECT tb.* FROM stock_transfer_batches tb JOIN stock_transfer_items i ON i.id = tb.transfer_item_id WHERE i.transfer_id = ? ORDER BY tb.id');
$lo->execute([$id]);
foreach ($lo->fetchAll() as $r) {
    $loCua[$r['transfer_item_id']][] = 'lô ' . $r['lot_number'] . ($r['expiry_date'] ? ', hạn ' . date('d/m/Y', strtotime($r['expiry_date'])) : '') . ': ' . fmtQty($r['quantity']);
}

require_once __DIR__ . '/inc_header.php';
?>

<?php
$statusLabels = ['IN_TRANSIT' => ['Đang vận chuyển', 'badge-gray'], 'COMPLETED' => ['Đã nhận hàng', 'badge-green'], 'CANCELLED' => ['Đã hủy', 'badge-red']];
[$statusText, $statusClass] = $statusLabels[$transfer['status']] ?? ['—', 'badge-gray'];
?>

<a href="stock_transfers.php" class="muted" style="font-size:14px;">← Danh sách phiếu chuyển hàng</a>
<div style="display:flex;align-items:center;justify-content:space-between;">
  <h1 style="font-size:24px;font-weight:600;font-family:monospace;margin:8px 0 4px;"><?= e($transfer['code']) ?></h1>
  <?php if ($transfer['status'] === 'IN_TRANSIT'): ?>
    <div style="display:flex;gap:8px;">
      <?php if ($canReceive): ?>
        <form method="post" action="stock_transfer_receive.php" onsubmit="return confirm('Xác nhận đã nhận đủ hàng tại chi nhánh nhận?');">
          <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
          <input type="hidden" name="transfer_id" value="<?= (int) $transfer['id'] ?>">
          <input type="hidden" name="action" value="receive">
          <button type="submit" class="btn">Xác nhận đã nhận hàng</button>
        </form>
      <?php endif; ?>
      <?php if ($canCancel): ?>
        <form method="post" action="stock_transfer_receive.php" onsubmit="return confirm('Hủy phiếu chuyển hàng này? Tồn kho sẽ hoàn về chi nhánh chuyển.');">
          <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
          <input type="hidden" name="transfer_id" value="<?= (int) $transfer['id'] ?>">
          <input type="hidden" name="action" value="cancel">
          <button type="submit" class="btn btn-danger">Hủy chuyển hàng</button>
        </form>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>
<p class="muted" style="margin:0 0 8px;">
  <?= date('d/m/Y H:i', strtotime($transfer['created_at'])) ?> ·
  <?= e($transfer['from_branch_name']) ?> → <?= e($transfer['to_branch_name']) ?> ·
  <?= e($transfer['created_by_name']) ?>
</p>
<p style="margin:0 0 24px;"><span class="badge <?= $statusClass ?>"><?= e($statusText) ?></span>
  <?php if ($transfer['status'] === 'COMPLETED' && $transfer['received_at']): ?>
    <span class="muted" style="font-size:13px;"> — nhận lúc <?= date('d/m/Y H:i', strtotime($transfer['received_at'])) ?></span>
  <?php endif; ?>
</p>

<?php if ($transfer['note']): ?><p class="muted">Ghi chú: <?= e($transfer['note']) ?></p><?php endif; ?>

<div class="card" style="padding:0;overflow-x:auto;">
  <table>
    <thead><tr><th>Sản phẩm</th><th class="text-right">Số lượng</th></tr></thead>
    <tbody>
      <?php foreach ($items as $it): ?>
        <tr>
          <td><?= e($it['product_name']) ?><?php if ($it['variant_name']): ?> <span class="muted">(<?= e($it['variant_name']) ?>)</span><?php endif; ?>
            <?php foreach ($loCua[$it['id']] ?? [] as $dong): ?><div class="muted" style="font-size:12px;"><?= e($dong) ?></div><?php endforeach; ?></td>
          <td class="text-right" style="font-weight:600;"><?= fmtQty($it['quantity']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php require_once __DIR__ . '/inc_footer.php'; ?>
