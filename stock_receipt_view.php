<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
requireRole('ADMIN', 'MANAGER');

$pdo = db();
$id = (int) ($_GET['id'] ?? 0);

$stmt = $pdo->prepare(
    'SELECT r.*, ' . sqlConNoPhieuNhap() . ' AS con_no, s.name AS supplier_name, b.name AS branch_name, u.name AS created_by_name
     FROM stock_receipts r
     LEFT JOIN suppliers s ON s.id = r.supplier_id
     JOIN branches b ON b.id = r.branch_id
     JOIN users u ON u.id = r.created_by_id
     WHERE r.id = ? AND b.tenant_id = ?'
);
$stmt->execute([$id, currentTenantId()]);
$receipt = $stmt->fetch();
if (!$receipt) redirect('stock_receipts.php');

$items = $pdo->prepare(
    'SELECT ri.*, p.name AS product_name, v.name AS variant_name
     FROM stock_receipt_items ri
     JOIN products p ON p.id = ri.product_id
     LEFT JOIN product_variants v ON v.id = ri.variant_id
     WHERE ri.receipt_id = ?'
);
$items->execute([$id]);
$items = $items->fetchAll();

require_once __DIR__ . '/inc_header.php';
?>

<a href="stock_receipts.php" class="muted" style="font-size:14px;">← Danh sách phiếu nhập</a>
<div style="display:flex;align-items:center;justify-content:space-between;">
  <h1 style="font-size:24px;font-weight:600;font-family:monospace;margin:8px 0 4px;"><?= e($receipt['code']) ?></h1>
  <?php if ($receipt['supplier_id'] && hasRole('ADMIN', 'MANAGER')): ?>
    <a href="supplier_return_form.php?q=<?= urlencode($receipt['code']) ?>" class="btn btn-secondary">Trả hàng NCC</a>
  <?php endif; ?>
</div>
<p class="muted" style="margin:0 0 24px;"><?= date('d/m/Y H:i', strtotime($receipt['created_at'])) ?></p>

<div class="grid-2" style="margin-bottom:24px;">
  <div class="card">
    <p style="margin:2px 0;">Nhà cung cấp: <?= e($receipt['supplier_name'] ?: '—') ?></p>
    <?php if ($receipt['supplier_id']): ?>
      <a href="supplier_view.php?id=<?= (int) $receipt['supplier_id'] ?>" class="muted" style="font-size:13px;">Xem nhà cung cấp →</a>
    <?php endif; ?>
  </div>
  <div class="card">
    <p style="margin:2px 0;">Nhập tại: <?= e($receipt['branch_name']) ?></p>
    <p style="margin:2px 0;">Người tạo: <?= e($receipt['created_by_name']) ?></p>
    <?php if ($receipt['invoice_date']): ?><p style="margin:2px 0;">Ngày hoá đơn: <?= date('d/m/Y', strtotime($receipt['invoice_date'])) ?></p><?php endif; ?>
    <?php if ($receipt['reference_no']): ?><p style="margin:2px 0;">Tham chiếu: <?= e($receipt['reference_no']) ?></p><?php endif; ?>
    <?php if (!empty($receipt['due_date']) && (float) $receipt['con_no'] > 0): ?><p style="margin:2px 0;color:#d97706;">Hạn trả NCC: <b><?= date('d/m/Y', strtotime($receipt['due_date'])) ?></b></p><?php endif; ?>
    <?php if ($receipt['note']): ?><p style="margin:2px 0;">Ghi chú: <?= e($receipt['note']) ?></p><?php endif; ?>
  </div>
</div>

<?php
$remaining = (float) $receipt['con_no'];
$hangTra = $pdo->prepare('SELECT COALESCE(SUM(refund_amount),0) FROM supplier_returns WHERE receipt_id = ?');
$hangTra->execute([$id]);
$hangTra = (float) $hangTra->fetchColumn();
?>
<?php if ($receipt['supplier_id']): ?>
<div class="card" style="max-width:480px;margin-bottom:24px;">
  <h2 style="font-size:14px;font-weight:600;margin:0 0 12px;">Thanh toán NCC</h2>
  <div style="display:flex;justify-content:space-between;font-size:14px;margin-bottom:4px;"><span>Tiền cần trả NCC</span><span><?= money($receipt['total_amount']) ?></span></div>
  <div style="display:flex;justify-content:space-between;font-size:14px;margin-bottom:4px;color:#059669;"><span>Đã trả</span><span><?= money($receipt['paid_amount']) ?></span></div>
  <?php if ($hangTra > 0): ?><div style="display:flex;justify-content:space-between;font-size:14px;margin-bottom:4px;color:#059669;"><span>Hàng đã trả lại NCC</span><span><?= money($hangTra) ?></span></div><?php endif; ?>
  <?php $traDu = (float) $receipt['paid_amount'] + $hangTra - (float) $receipt['total_amount']; if ($traDu > 0.01): ?><p class="muted" style="font-size:12px;margin:0 0 6px;">Hàng trả lại vượt số còn nợ <?= money($traDu) ?>: đã trừ vào nợ chung của <a href="supplier_view.php?id=<?= (int) $receipt['supplier_id'] ?>">nhà cung cấp</a>.</p><?php endif; ?>
  <div style="display:flex;justify-content:space-between;border-top:1px solid #e2e8f0;padding-top:8px;margin-bottom:12px;font-weight:600;<?= $remaining > 0 ? 'color:#dc2626;' : '' ?>"><span>Còn phải trả</span><span><?= money($remaining) ?></span></div>
  <?php if ($remaining > 0): ?>
    <form method="post" action="stock_receipt_pay.php" style="display:flex;flex-wrap:wrap;gap:8px;align-items:end;">
      <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
      <input type="hidden" name="receipt_id" value="<?= (int) $receipt['id'] ?>">
      <div class="field" style="flex:1 1 140px;margin:0;">
        <label for="tra-them">Số tiền trả thêm</label>
        <input class="input" id="tra-them" type="number" min="1" max="<?= (float) $remaining ?>" name="amount" required>
      </div>
      <?= oHinhThucTra('method', 'tra-them') ?>
      <button type="submit" class="btn">Ghi nhận trả</button>
    </form>
  <?php endif; ?>
  <?php
    $phieuChi = $pdo->prepare("SELECT ce.code FROM cashbook_entries ce WHERE ce.receipt_id = ? AND ce.type = 'PAYMENT' AND ce.amount > 0 AND NOT EXISTS (SELECT 1 FROM cashbook_entries h WHERE h.code = CONCAT(ce.code, '-H')) ORDER BY ce.id");
    $phieuChi->execute([$id]);
    if ($phieuChi = $phieuChi->fetchAll(PDO::FETCH_COLUMN)): ?>
    <p class="muted" style="margin:12px 0 0;font-size:12px;">Ghi trả nhầm? Mở phiếu chi để hủy:<?php foreach ($phieuChi as $n => $ma): ?><?= $n ? ', ' : ' ' ?><a href="cashbook.php?phieu=<?= urlencode($ma) ?>"><?= e($ma) ?></a><?php endforeach; ?></p>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php
// Co chiet khau / chi phi nhap hang thi gia von nhap kho khac gia mua: hien them de doi chieu voi so S2d.
$giaNhapKho = (float) $receipt['discount_amount'] > 0 || (float) $receipt['extra_cost'] > 0
    ? donGiaNhapKho(array_map(static fn($i) => [(float) $i['quantity'], (float) $i['cost_price']], $items), (float) $receipt['discount_amount'], (float) $receipt['extra_cost']) : null;
?>
<div class="card" style="padding:0;overflow-x:auto;margin-bottom:16px;">
  <table class="bang-gon">
    <thead><tr><th>Sản phẩm</th><th class="text-right">SL</th><th class="text-right">Giá nhập</th><th class="text-right">Thành tiền</th><?php if ($giaNhapKho): ?><th class="text-right" title="Đã trừ chiết khấu và cộng chi phí nhập hàng, chia theo thành tiền">Giá vốn nhập kho</th><?php endif; ?></tr></thead>
    <tbody>
      <?php foreach ($items as $stt => $it): ?>
        <tr>
          <td><?= e($it['product_name']) ?><?php if ($it['variant_name']): ?> <span class="muted">(<?= e($it['variant_name']) ?>)</span><?php endif; ?></td>
          <td class="text-right"><?= fmtQty($it['quantity']) ?></td>
          <td class="text-right"><?= money($it['cost_price']) ?></td>
          <td class="text-right" style="font-weight:600;"><?= money($it['quantity'] * $it['cost_price']) ?></td>
          <?php if ($giaNhapKho): ?><td class="text-right"><?= money($giaNhapKho[$stt]) ?></td><?php endif; ?>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div style="max-width:400px;margin-left:auto;">
  <?php $subTotal = array_sum(array_map(fn($i) => $i['quantity'] * $i['cost_price'], $items)); ?>
  <div style="display:flex;justify-content:space-between;font-size:14px;margin-bottom:4px;"><span>Tạm tính</span><span><?= money($subTotal) ?></span></div>
  <?php if ($receipt['discount_amount'] > 0): ?><div style="display:flex;justify-content:space-between;font-size:14px;margin-bottom:4px;color:#dc2626;"><span>Chiết khấu</span><span>-<?= money($receipt['discount_amount']) ?></span></div><?php endif; ?>
  <?php if ($receipt['extra_cost'] > 0): ?><div style="display:flex;justify-content:space-between;font-size:14px;margin-bottom:4px;"><span>Chi phí nhập hàng</span><span>+<?= money($receipt['extra_cost']) ?></span></div><?php endif; ?>
  <div style="display:flex;justify-content:space-between;border-top:1px solid #e2e8f0;padding-top:8px;font-size:16px;font-weight:700;color:#2563eb;"><span>Tổng tiền</span><span><?= money($receipt['total_amount']) ?></span></div>
</div>

<?php require_once __DIR__ . '/inc_footer.php'; ?>
