<?php
require_once __DIR__ . '/inc_header.php';
echo thanhTabNghiepVu('don');

$pdo = db();
$created = $_GET['created'] ?? null;

$returnsSql = 'SELECT r.*, o.code AS order_code, c.name AS customer_name
     FROM order_returns r
     JOIN orders o ON o.id = r.order_id
     JOIN branches b ON b.id = o.branch_id
     LEFT JOIN customers c ON c.id = r.customer_id
     WHERE b.tenant_id = ?';
$returnsParams = [currentTenantId()];
// Thu ngan (CASHIER) chi thay don tra hang cua chi nhanh minh.
if (!hasRole('ADMIN', 'MANAGER')) {
    $returnsSql .= ' AND o.branch_id = ?';
    $returnsParams[] = effectiveBranchId($currentUser);
}
$returnsSql .= ' ORDER BY r.created_at DESC LIMIT 100';
$returnsStmt = $pdo->prepare($returnsSql);
$returnsStmt->execute($returnsParams);
$returns = $returnsStmt->fetchAll();
?>

<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:24px;">
  <h1 style="font-size:24px;font-weight:600;">Danh sách đơn trả hàng</h1>
  <a href="order_return_form.php" class="btn">+ Tạo đơn trả hàng</a>
</div>

<?php if ($created): ?>
  <?php
    $vuaTao = current(array_filter($returns, static fn($r) => $r['code'] === $created)) ?: null;
    $daChi = 0.0;
    if ($vuaTao) {
        $st = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM cashbook_entries WHERE order_id = ? AND type = 'PAYMENT' AND reason = ?");
        $st->execute([$vuaTao['order_id'], 'Hoàn tiền đơn trả hàng ' . $created]);
        $daChi = (float) $st->fetchColumn();
    }
    $truThieu = $vuaTao ? (float) $vuaTao['refund_amount'] - $daChi : 0.0;
  ?>
  <div class="alert alert-success">Đã tạo đơn trả hàng <?= e($created) ?>.<?= $daChi > 0 ? ' Trả lại khách ' . money($daChi) . ' (sổ quỹ đã ghi phiếu chi).' : '' ?><?= $truThieu >= 1 ? ' Trừ ' . money($truThieu) . ' vào số khách còn thiếu, không phải trả lại tiền.' : '' ?></div>
<?php endif; ?>

<div class="card" style="padding:0;overflow-x:auto;">
  <table class="xep-dt" data-ten="0">
    <thead>
      <tr><th>Mã đơn trả</th><th>Đơn gốc</th><th>Khách hàng</th><th>Lý do</th><th>Ngày</th><th class="text-right">Hoàn tiền</th></tr>
    </thead>
    <tbody>
      <?php if (!$returns): ?>
        <tr><td colspan="6" class="text-center muted" style="padding:32px;">Chưa có đơn trả hàng nào.</td></tr>
      <?php endif; ?>
      <?php foreach ($returns as $r): ?>
        <tr>
          <td style="font-family:monospace;"><?= e($r['code']) ?></td>
          <td><a href="order_view.php?id=<?= (int) $r['order_id'] ?>" style="font-family:monospace;"><?= e($r['order_code']) ?></a></td>
          <td><?= e($r['customer_name'] ?: 'Khách lẻ') ?></td>
          <td><?= e($r['reason'] ?: '—') ?></td>
          <td class="muted"><?= date('d/m/Y H:i', strtotime($r['created_at'])) ?></td>
          <td class="text-right" style="font-weight:600;color:#dc2626;"><?= money($r['refund_amount']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php require_once __DIR__ . '/inc_footer.php'; ?>
