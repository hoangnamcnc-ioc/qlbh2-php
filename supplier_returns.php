<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
requireRole('ADMIN', 'MANAGER');
require_once __DIR__ . '/inc_header.php';
echo thanhTabNghiepVu('nhap');

$pdo = db();
$returnsStmt = $pdo->prepare(
    "SELECT sr.*, s.name AS supplier_name, s.debt AS supplier_debt, u.name AS created_by_name, r.code AS receipt_code
     FROM supplier_returns sr
     LEFT JOIN stock_receipts r ON r.id = sr.receipt_id
     JOIN branches b ON b.id = sr.branch_id
     JOIN suppliers s ON s.id = sr.supplier_id
     JOIN users u ON u.id = sr.created_by_id
     WHERE b.tenant_id = ?
     ORDER BY sr.created_at DESC LIMIT 100"
);
$returnsStmt->execute([currentTenantId()]);
$returns = $returnsStmt->fetchAll();
?>

<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
  <h1 style="font-size:24px;font-weight:600;">Trả hàng nhà cung cấp</h1>
  <a href="supplier_return_form.php" class="btn">+ Tạo trả hàng NCC</a>
</div>

<?php if (isset($_GET['created'])): ?>
  <?php $vuaTao = current(array_filter($returns, static fn($r) => $r['code'] === $_GET['created'])) ?: null; ?>
  <div class="alert alert-success">Đã tạo trả hàng NCC <?= e($_GET['created']) ?><?= $vuaTao ? ', giá trị ' . money($vuaTao['refund_amount']) : '' ?>.<?php if ($vuaTao && (float) $vuaTao['supplier_debt'] < 0): ?>
    <?= e($vuaTao['supplier_name']) ?> còn phải trả lại cửa hàng <?= money(-(float) $vuaTao['supplier_debt']) ?>: tự trừ vào lần nhập sau, hoặc <a href="supplier_view.php?id=<?= (int) $vuaTao['supplier_id'] ?>#nhan-lai">ghi nhận khi nhận được tiền</a>.<?php endif; ?></div>
<?php endif; ?>

<div class="card" style="padding:0;overflow-x:auto;">
  <table class="xep-dt" data-ten="0">
    <thead><tr><th>Mã trả hàng</th><th>Nhà cung cấp</th><th>Phiếu nhập gốc</th><th>Lý do</th><th>Người tạo</th><th>Ngày</th><th class="text-right">Giá trị hoàn</th></tr></thead>
    <tbody>
      <?php if (!$returns): ?>
        <tr><td colspan="7" class="text-center muted" style="padding:32px;">Chưa có trả hàng nhà cung cấp nào.</td></tr>
      <?php endif; ?>
      <?php foreach ($returns as $r): ?>
        <tr>
          <td style="font-family:monospace;"><?= e($r['code']) ?></td>
          <td><?= e($r['supplier_name']) ?></td>
          <td>
            <?php if ($r['receipt_id']): ?>
              <a href="stock_receipt_view.php?id=<?= (int) $r['receipt_id'] ?>" style="font-family:monospace;"><?= e($r['receipt_code'] ?? '#' . $r['receipt_id']) ?></a>
            <?php else: ?><span class="muted">—</span><?php endif; ?>
          </td>
          <td class="muted"><?= e($r['reason'] ?: '—') ?></td>
          <td class="muted"><?= e($r['created_by_name']) ?></td>
          <td class="muted"><?= date('d/m/Y H:i', strtotime($r['created_at'])) ?></td>
          <td class="text-right" style="font-weight:600;color:#dc2626;"><?= money($r['refund_amount']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php require_once __DIR__ . '/inc_footer.php'; ?>
