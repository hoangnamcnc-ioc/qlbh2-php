<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
require_once __DIR__ . '/inc_nhat_ky.php';
requireRole('ADMIN', 'MANAGER');

$pdo = db();
$logsStmt = $pdo->prepare(
    "SELECT * FROM activity_logs
     WHERE tenant_id = ? AND (action LIKE 'EXPORT_%' OR action LIKE 'IMPORT_%')
     ORDER BY id DESC LIMIT 200"
);
$logsStmt->execute([currentTenantId()]);
$logs = $logsStmt->fetchAll();
$chiTiet = docChiTietNhatKy($pdo, currentTenantId(), $logs);

require_once __DIR__ . '/inc_header.php';
?>

<a href="settings.php" class="muted" style="font-size:14px;">← Cấu hình</a>
<h1 style="font-size:24px;font-weight:600;margin:8px 0 8px;">Xuất / nhập file</h1>
<p class="muted" style="margin:0 0 16px;font-size:13px;">
  Ai đã xuất hoặc nhập file nào: sản phẩm, tồn kho, khách hàng, đơn hàng, báo cáo, sổ kế toán, tờ khai. Nút xuất, nhập file nằm ngay ở trang của từng loại số liệu.
</p>

<div class="card" style="padding:0;overflow-x:auto;">
  <table class="xep-dt">
    <thead><tr><th>Thời gian</th><th>Người thực hiện</th><th>Thao tác</th><th>Chi tiết</th></tr></thead>
    <tbody>
      <?php if (!$logs): ?><tr><td colspan="4" class="text-center muted" style="padding:24px;">Chưa có lịch sử xuất/nhập file nào.</td></tr><?php endif; ?>
      <?php foreach ($logs as $l): ?>
        <tr>
          <td class="muted"><?= date('d/m/Y H:i:s', strtotime($l['created_at'])) ?></td>
          <td><?= e($l['user_name'] ?: 'Hệ thống') ?></td>
          <td><span class="badge badge-gray"><?= e(tenThaoTac($l['action'])) ?></span></td>
          <td class="muted" style="font-size:13px;overflow-wrap:anywhere;"><?= e($chiTiet[$l['id']] ?: '—') ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php require_once __DIR__ . '/inc_footer.php'; ?>
