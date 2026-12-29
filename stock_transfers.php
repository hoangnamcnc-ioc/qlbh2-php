<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
$currentUser = requireRole('ADMIN', 'MANAGER');
require_once __DIR__ . '/inc_header.php';

$pdo = db();
$tenantId = currentTenantId();

// MANAGER chỉ xem được phiếu chuyển hàng có liên quan đến chi nhánh mình (là nơi chuyển đi
// hoặc nơi nhận) — tránh lộ việc điều chuyển hàng giữa 2 chi nhánh khác không liên quan.
// ADMIN xem được mọi phiếu chuyển của tenant mình (không phải toàn hệ thống).
if (hasRole('ADMIN')) {
    $where = ' WHERE fb.tenant_id = ?';
    $params = [$tenantId];
} else {
    $where = ' WHERE (t.from_branch_id = ? OR t.to_branch_id = ?) AND fb.tenant_id = ?';
    $branchId = effectiveBranchId($currentUser);
    $params = [$branchId, $branchId, $tenantId];
}

$transfersStmt = $pdo->prepare(
    "SELECT t.*, fb.name AS from_branch_name, tb.name AS to_branch_name, u.name AS created_by_name
     FROM stock_transfers t
     JOIN branches fb ON fb.id = t.from_branch_id
     JOIN branches tb ON tb.id = t.to_branch_id
     JOIN users u ON u.id = t.created_by_id
     $where
     ORDER BY t.created_at DESC LIMIT 100"
);
$transfersStmt->execute($params);
$transfers = $transfersStmt->fetchAll();
?>

<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:24px;">
  <h1 style="font-size:24px;font-weight:600;">Danh sách phiếu chuyển hàng</h1>
  <a href="stock_transfer_form.php" class="btn">+ Tạo phiếu chuyển hàng</a>
</div>

<div class="card" style="padding:0;overflow-x:auto;">
  <table class="xep-dt" data-ten="0">
    <thead><tr><th>Mã phiếu</th><th>Từ</th><th>Đến</th><th>Người tạo</th><th>Ngày</th><th>Trạng thái</th></tr></thead>
    <tbody>
      <?php if (!$transfers): ?>
        <tr><td colspan="6" class="text-center muted" style="padding:32px;">Chưa có phiếu chuyển hàng nào.</td></tr>
      <?php endif; ?>
      <?php $statusLabels = ['IN_TRANSIT' => ['Đang vận chuyển', 'badge-gray'], 'COMPLETED' => ['Đã nhận hàng', 'badge-green'], 'CANCELLED' => ['Đã hủy', 'badge-red']]; ?>
      <?php foreach ($transfers as $t): ?>
        <?php [$statusText, $statusClass] = $statusLabels[$t['status']] ?? ['—', 'badge-gray']; ?>
        <tr>
          <td><a href="stock_transfer_view.php?id=<?= (int) $t['id'] ?>" style="font-family:monospace;"><?= e($t['code']) ?></a></td>
          <td><?= e($t['from_branch_name']) ?></td>
          <td><?= e($t['to_branch_name']) ?></td>
          <td><?= e($t['created_by_name']) ?></td>
          <td class="muted"><?= date('d/m/Y H:i', strtotime($t['created_at'])) ?></td>
          <td><span class="badge <?= $statusClass ?>"><?= e($statusText) ?></span></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php require_once __DIR__ . '/inc_footer.php'; ?>
