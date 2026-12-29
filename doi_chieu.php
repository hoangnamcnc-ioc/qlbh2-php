<?php
/**
 * Doi chieu so lieu: tu dong tim cho SO SACH KHONG KHOP nhau (cong no khach, tien thu tung don,
 * ton kho am, don huy chua hoan het tien, ca ban hang lech tien) de Quan ly xu ly som thay vi
 * den cuoi thang moi biet. Chi doc du lieu; rieng no khach lech chi tiet thi co nut ghi them mot dong dieu chinh cho khop ho so.
 */
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
require_once __DIR__ . '/inc_cong_no.php';
$currentUser = requireRole('ADMIN', 'MANAGER');

$pdo = db();
$tenantId = currentTenantId();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    khopLichSuCongNo($pdo, (int) ($_POST['customer_id'] ?? 0), (int) $currentUser['id']);
    redirect('doi_chieu.php');
}
canDoiNoKhach($pdo, $tenantId);

// 1) Cong no khach: customers.debt phai bang tong cac dong customer_debt_entries cua khach do.
$stmt = $pdo->prepare(
    'SELECT c.id, c.name, c.phone, c.debt,
            COALESCE((SELECT SUM(e.amount) FROM customer_debt_entries e WHERE e.customer_id = c.id), 0) AS so_chi_tiet
     FROM customers c WHERE c.tenant_id = ?
     HAVING ABS(c.debt - so_chi_tiet) > 0.5
     ORDER BY ABS(c.debt - so_chi_tiet) DESC LIMIT 100'
);
$stmt->execute([$tenantId]);
$debtMismatch = $stmt->fetchAll();

// Tien khach tra no truc tiep nam o phieu thu chung cua khach (khong gan don); phan tru vao tung don ghi o lich su cong no.
$thuNoVaoDon = "SELECT e.order_id, -e.amount AS tien FROM customer_debt_entries e JOIN customers cu ON cu.id = e.customer_id
                WHERE cu.tenant_id = ? AND e.order_id IS NOT NULL AND (e.note LIKE '" . THU_NO_TRUC_TIEP . "%' OR e.note LIKE '" . HUY_THU_NO_TRUC_TIEP . "%')";

// 2) Tien da thu cua don: orders.paid_amount phai bang cac phieu thu gan voi don do + phan thu no truc tiep da tru vao don.
$stmt = $pdo->prepare(
    "SELECT o.id, o.code, o.status, o.paid_amount,
            COALESCE(q.tien, 0) AS so_quy
     FROM orders o JOIN branches b ON b.id = o.branch_id
     LEFT JOIN (SELECT x.order_id, SUM(x.tien) AS tien FROM (
                SELECT ce.order_id, ce.amount AS tien FROM cashbook_entries ce JOIN branches cb ON cb.id = ce.branch_id
                WHERE cb.tenant_id = ? AND ce.type = 'RECEIPT' AND ce.order_id IS NOT NULL
                UNION ALL $thuNoVaoDon) x GROUP BY x.order_id) q ON q.order_id = o.id
     WHERE b.tenant_id = ? AND o.status NOT IN ('CANCELLED','DRAFT')
     HAVING ABS(o.paid_amount - so_quy) > 0.5
     ORDER BY o.id DESC LIMIT 100"
);
$stmt->execute([$tenantId, $tenantId, $tenantId]);
$paidMismatch = $stmt->fetchAll();

// 3) Don da huy nhung so quy van con tien (thu chua duoc hoan).
$stmt = $pdo->prepare(
    "SELECT o.id, o.code,
            COALESCE(q.tien, 0) AS so_quy
     FROM orders o JOIN branches b ON b.id = o.branch_id
     LEFT JOIN (SELECT x.order_id, SUM(x.tien) AS tien FROM (
                SELECT ce.order_id, IF(ce.type = 'RECEIPT', ce.amount, -ce.amount) AS tien FROM cashbook_entries ce JOIN branches cb ON cb.id = ce.branch_id
                WHERE cb.tenant_id = ? AND ce.order_id IS NOT NULL
                UNION ALL $thuNoVaoDon) x GROUP BY x.order_id) q ON q.order_id = o.id
     WHERE b.tenant_id = ? AND o.status = 'CANCELLED'
     HAVING ABS(so_quy) > 0.5
     ORDER BY o.id DESC LIMIT 100"
);
$stmt->execute([$tenantId, $tenantId, $tenantId]);
$cancelMismatch = $stmt->fetchAll();

// 3b) Don da hoan thanh con thieu tien nhung khong nam trong cong no cua ai: de quen khong thu.
$stmt = $pdo->prepare(
    "SELECT o.id, o.code, o.created_at, c.name AS customer_name, " . sqlConPhaiThu() . " AS con,
            COALESCE((SELECT SUM(e.amount) FROM customer_debt_entries e WHERE e.order_id = o.id), 0) AS da_ghi
     FROM orders o JOIN branches b ON b.id = o.branch_id LEFT JOIN customers c ON c.id = o.customer_id
     WHERE b.tenant_id = ? AND o.status = 'COMPLETED' AND o.payment_status <> 'PAID'
     HAVING con - da_ghi > 0.5 ORDER BY o.id DESC LIMIT 100"
);
$stmt->execute([$tenantId]);
$thieuGhiNo = $stmt->fetchAll();

// 4) Ton kho am.
$stmt = $pdo->prepare(
    'SELECT p.name, p.sku, b.name AS branch_name, i.quantity
     FROM inventory i JOIN branches b ON b.id = i.branch_id JOIN products p ON p.id = i.product_id
     WHERE b.tenant_id = ? AND i.quantity < 0 ORDER BY i.quantity LIMIT 100'
);
$stmt->execute([$tenantId]);
$negativeStock = $stmt->fetchAll();

// 5) Ca ban hang da dong nhung lech tien trong 30 ngay gan day.
$stmt = $pdo->prepare(
    "SELECT s.id, s.opened_at, s.closed_at, s.expected_cash, s.counted_cash, s.difference, b.name AS branch_name
     FROM pos_shifts s JOIN branches b ON b.id = s.branch_id
     WHERE b.tenant_id = ? AND s.status = 'CLOSED' AND ABS(s.difference) > 0.5 AND s.closed_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
     ORDER BY s.closed_at DESC LIMIT 100"
);
$stmt->execute([$tenantId]);
$shiftDiffs = $stmt->fetchAll();

$totalIssues = count($debtMismatch) + count($paidMismatch) + count($cancelMismatch) + count($thieuGhiNo) + count($negativeStock) + count($shiftDiffs);

require_once __DIR__ . '/inc_header.php';
?>

<?= thanhTabNghiepVu('kiemsoat') ?>
<h1 style="font-size:24px;font-weight:600;margin-bottom:4px;">Đối chiếu số liệu</h1>
<p class="muted" style="margin:0 0 16px;font-size:13px;max-width:760px;">
  Tự động tìm những chỗ sổ sách không khớp nhau. Đơn bán từ trước khi hệ thống ghi nhận sổ quỹ theo từng đơn
  có thể hiện lệch do lịch sử, hãy xử lý các dòng mới phát sinh trước.
</p>

<?php if ($totalIssues === 0): ?>
  <div class="alert alert-success">Không phát hiện chỗ nào lệch. Công nợ, tiền thu từng đơn, tồn kho và các ca bán hàng đều khớp.</div>
<?php else: ?>
  <div class="alert alert-error">Phát hiện <b><?= (int) $totalIssues ?></b> mục cần kiểm tra (xem các bảng bên dưới).</div>
<?php endif; ?>

<?php
$section = static function (string $title, string $hint, int $count): void {
    echo '<h2 style="font-size:16px;margin:24px 0 4px;">' . e($title) . ' <span class="muted" style="font-weight:400;">(' . $count . ')</span></h2>';
    echo '<p class="muted" style="margin:0 0 8px;font-size:12.5px;">' . e($hint) . '</p>';
};
?>

<?php $section('Công nợ khách không khớp chi tiết', 'Nợ ghi trên hồ sơ khách khác tổng các dòng lịch sử công nợ, thường do nợ mang từ phần mềm trước sang. Bấm "Ghi điều chỉnh" để thêm một dòng vào lịch sử cho khớp; số nợ trên hồ sơ giữ nguyên.', count($debtMismatch)); ?>
<?php if ($debtMismatch): ?>
<div class="card" style="padding:0;overflow-x:auto;"><table class="xep-dt">
  <thead><tr><th>Khách</th><th>SĐT</th><th class="text-right">Nợ trên hồ sơ</th><th class="text-right">Tổng chi tiết</th><th class="text-right">Lệch</th><th></th></tr></thead>
  <tbody><?php foreach ($debtMismatch as $r): ?>
    <tr>
      <td><a href="customer_view.php?id=<?= (int) $r['id'] ?>"><?= e($r['name']) ?></a></td>
      <td><?= e((string) $r['phone']) ?></td>
      <td class="text-right"><?= money($r['debt']) ?></td>
      <td class="text-right"><?= money($r['so_chi_tiet']) ?></td>
      <td class="text-right" style="color:#dc2626;"><?= money((float) $r['debt'] - (float) $r['so_chi_tiet']) ?></td>
      <td><form method="post"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="customer_id" value="<?= (int) $r['id'] ?>"><button type="submit" class="btn btn-secondary" style="padding:4px 10px;font-size:12px;white-space:nowrap;">Ghi điều chỉnh</button></form></td>
    </tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>

<?php $section('Tiền thu của đơn không khớp sổ quỹ', 'Số "đã thanh toán" trên đơn khác tổng các phiếu thu của đơn đó, kể cả phần thu nợ khách được trừ vào đơn (tiền hoàn do trả hàng không tính).', count($paidMismatch)); ?>
<?php if ($paidMismatch): ?>
<div class="card" style="padding:0;overflow-x:auto;"><table class="xep-dt">
  <thead><tr><th>Đơn</th><th>Trạng thái</th><th class="text-right">Đã thanh toán trên đơn</th><th class="text-right">Tổng phiếu thu</th></tr></thead>
  <tbody><?php foreach ($paidMismatch as $r): ?>
    <tr>
      <td><a href="order_view.php?id=<?= (int) $r['id'] ?>"><?= e($r['code']) ?></a></td>
      <td><?= e(TRANG_THAI_DON[$r['status']] ?? $r['status']) ?></td>
      <td class="text-right"><?= money($r['paid_amount']) ?></td>
      <td class="text-right"><?= money($r['so_quy']) ?></td>
    </tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>

<?php $section('Đơn đã hủy nhưng sổ quỹ còn tiền', 'Đơn hủy phải có phiếu chi hoàn đủ số đã thu.', count($cancelMismatch)); ?>
<?php if ($cancelMismatch): ?>
<div class="card" style="padding:0;overflow-x:auto;"><table class="xep-dt">
  <thead><tr><th>Đơn</th><th class="text-right">Còn trong sổ quỹ</th></tr></thead>
  <tbody><?php foreach ($cancelMismatch as $r): ?>
    <tr>
      <td><a href="order_view.php?id=<?= (int) $r['id'] ?>"><?= e($r['code']) ?></a></td>
      <td class="text-right" style="color:#dc2626;"><?= money($r['so_quy']) ?></td>
    </tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>

<?php $section('Đơn hoàn thành còn thiếu tiền nhưng không nằm trong công nợ', 'Hàng đã giao mà phần khách còn thiếu chưa ghi vào công nợ. Mở đơn để ghi nhận thu tiền hoặc bấm "Ghi vào công nợ khách".', count($thieuGhiNo)); ?>
<?php if ($thieuGhiNo): ?>
<div class="card" style="padding:0;overflow-x:auto;"><table class="xep-dt">
  <thead><tr><th>Đơn</th><th>Khách</th><th>Ngày</th><th class="text-right">Còn phải thu</th><th class="text-right">Đã ghi nợ</th></tr></thead>
  <tbody><?php foreach ($thieuGhiNo as $r): ?>
    <tr>
      <td><a href="order_view.php?id=<?= (int) $r['id'] ?>#thanh-toan"><?= e($r['code']) ?></a></td>
      <td><?= e($r['customer_name'] ?: 'Khách lẻ') ?></td>
      <td><?= e(date('d/m/Y', strtotime($r['created_at']))) ?></td>
      <td class="text-right" style="color:#dc2626;"><?= money($r['con']) ?></td>
      <td class="text-right"><?= money($r['da_ghi']) ?></td>
    </tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>

<?php $section('Tồn kho âm', 'Bán nhiều hơn số đã nhập — thường do chưa nhập hàng kịp hoặc bật "cho phép bán khi hết hàng".', count($negativeStock)); ?>
<?php if ($negativeStock): ?>
<div class="card" style="padding:0;overflow-x:auto;"><table class="xep-dt">
  <thead><tr><th>Sản phẩm</th><th>Mã</th><th>Chi nhánh</th><th class="text-right">Tồn</th></tr></thead>
  <tbody><?php foreach ($negativeStock as $r): ?>
    <tr>
      <td><?= e($r['name']) ?></td><td><?= e($r['sku']) ?></td><td><?= e($r['branch_name']) ?></td>
      <td class="text-right" style="color:#dc2626;"><?= e(fmtQty($r['quantity'])) ?></td>
    </tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>

<?php $section('Ca bán hàng lệch tiền (30 ngày gần đây)', 'Tiền đếm thực tế khi đóng ca khác tiền mặt dự kiến.', count($shiftDiffs)); ?>
<?php if ($shiftDiffs): ?>
<div class="card" style="padding:0;overflow-x:auto;"><table class="xep-dt">
  <thead><tr><th>Chi nhánh</th><th>Đóng ca lúc</th><th class="text-right">Dự kiến</th><th class="text-right">Đếm thực tế</th><th class="text-right">Lệch</th></tr></thead>
  <tbody><?php foreach ($shiftDiffs as $r): ?>
    <tr>
      <td><?= e($r['branch_name']) ?></td>
      <td><?= e(date('d/m/Y H:i', strtotime($r['closed_at']))) ?></td>
      <td class="text-right"><?= money($r['expected_cash']) ?></td>
      <td class="text-right"><?= money($r['counted_cash']) ?></td>
      <td class="text-right" style="color:#dc2626;"><?= money($r['difference']) ?></td>
    </tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>

<p class="muted" style="font-size:12px;margin:14px 0 0;max-width:820px;">⚖️ Số liệu trên trang này được tính từ dữ liệu bạn nhập theo cách tính mặc định của phần mềm, chỉ mang tính <b>tham khảo</b> và không thay thế tư vấn của kế toán/cơ quan thuế. Xem <a href="dieu_khoan.php" target="_blank" rel="noopener">Điều khoản sử dụng</a>.</p>
<?php require_once __DIR__ . '/inc_footer.php'; ?>
