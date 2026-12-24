<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
requireRole('ADMIN', 'MANAGER');
require_once __DIR__ . '/inc_xlsx.php';
// Che do xuat Excel: gom moi dau ra cua menu/khung trang vao bo dem roi bo di truoc khi gui file.
if (isset($_GET['export'])) { ob_start(); }
require_once __DIR__ . '/inc_header.php';
echo thanhTabNghiepVu('baocao');

$pdo = db();
$tenantId = currentTenantId();

$from = $_GET['from'] ?? date('Y-m-d', strtotime('-30 days'));
$to = $_GET['to'] ?? date('Y-m-d');
$fromDt = $from . ' 00:00:00';
$toDt = $to . ' 23:59:59';
// Truoc day co dinh Top 10, khong xem duoc nhieu hon - cho chon 10/20/50/100 qua URL, mac
// dinh van la 10 de khong doi hanh vi cu.
$topN = (int) ($_GET['top'] ?? 10);
if (!in_array($topN, [10, 20, 50, 100], true)) {
    $topN = 10;
}

// Toan bo bao cao nay tong hop tren nhieu bang nghiep vu theo chi nhanh (orders,
// stock_receipts, cashbook_entries...) khong co tenant_id rieng - phai JOIN qua branches va
// loc b.tenant_id o MOI truy van, neu khong se gop nham doanh thu/loi nhuan/ton kho... cua
// tat ca tenant khac trong he thong vao 1 bao cao chung.

// --- Doanh thu & lãi gộp trong kỳ ---
$stmt = $pdo->prepare(
    "SELECT COUNT(*) AS order_count, COALESCE(SUM(o.total_amount),0) AS revenue
     FROM orders o JOIN branches b ON b.id = o.branch_id
     WHERE o.created_at BETWEEN ? AND ? AND o.status NOT IN ('CANCELLED','DRAFT') AND b.tenant_id = ?"
);
$stmt->execute([$fromDt, $toDt, $tenantId]);
$salesSummary = $stmt->fetch();

// Tra hang trong ky: tru khoi doanh thu (so tien da hoan khach) de bao cao khop voi so quy.
$stmt = $pdo->prepare(
    "SELECT COALESCE(SUM(r.refund_amount),0) FROM order_returns r
     JOIN orders o ON o.id = r.order_id JOIN branches b ON b.id = o.branch_id
     WHERE r.created_at BETWEEN ? AND ? AND b.tenant_id = ?"
);
$stmt->execute([$fromDt, $toDt, $tenantId]);
$returnsTotal = (float) $stmt->fetchColumn();
$salesSummary['revenue'] = (float) $salesSummary['revenue'] - $returnsTotal;

// Dung gia von da chot san TAI THOI DIEM BAN (oi.cost_price) thay vi gia von hien tai cua san
// pham - tranh bao cao lai gop cua ky trong qua khu bi tinh lai moi khi gia nhap thay doi sau
// nay. COALESCE ve gia hien tai chi la fallback cho don hang rat cu truoc khi co cot nay.
$stmt = $pdo->prepare(
    "SELECT COALESCE(SUM(oi.quantity * COALESCE(oi.cost_price, v.cost_price, p.cost_price)),0) AS total_cost
     FROM order_items oi
     JOIN orders o ON o.id = oi.order_id
     JOIN branches b ON b.id = o.branch_id
     JOIN products p ON p.id = oi.product_id
     LEFT JOIN product_variants v ON v.id = oi.variant_id
     WHERE o.created_at BETWEEN ? AND ? AND o.status NOT IN ('CANCELLED','DRAFT') AND b.tenant_id = ?"
);
$stmt->execute([$fromDt, $toDt, $tenantId]);
$totalCost = (float) $stmt->fetch()['total_cost'];

// Gia von cua hang da tra lai kho trong ky cung duoc tru de lai gop khong bi tinh sai.
$stmt = $pdo->prepare(
    "SELECT COALESCE(SUM(ri.quantity * COALESCE(oi.cost_price, v.cost_price, p.cost_price)),0)
     FROM order_return_items ri
     JOIN order_returns r ON r.id = ri.return_id
     JOIN order_items oi ON oi.id = ri.order_item_id
     JOIN orders o ON o.id = r.order_id JOIN branches b ON b.id = o.branch_id
     JOIN products p ON p.id = oi.product_id
     LEFT JOIN product_variants v ON v.id = oi.variant_id
     WHERE r.created_at BETWEEN ? AND ? AND b.tenant_id = ?"
);
$stmt->execute([$fromDt, $toDt, $tenantId]);
$totalCost -= (float) $stmt->fetchColumn();
$grossProfit = (float) $salesSummary['revenue'] - $totalCost;

// --- Top sản phẩm bán chạy ---
$stmt = $pdo->prepare(
    "SELECT CASE WHEN v.name IS NOT NULL THEN CONCAT(p.name, ' - ', v.name) ELSE p.name END AS name,
            p.sku, SUM(oi.quantity) AS qty, SUM(oi.line_total) AS total
     FROM order_items oi
     JOIN orders o ON o.id = oi.order_id
     JOIN branches b ON b.id = o.branch_id
     JOIN products p ON p.id = oi.product_id
     LEFT JOIN product_variants v ON v.id = oi.variant_id
     WHERE o.created_at BETWEEN ? AND ? AND o.status NOT IN ('CANCELLED','DRAFT') AND b.tenant_id = ?
     GROUP BY oi.product_id, oi.variant_id ORDER BY qty DESC LIMIT $topN"
);
$stmt->execute([$fromDt, $toDt, $tenantId]);
$topProducts = $stmt->fetchAll();

// --- Top khách hàng ---
$stmt = $pdo->prepare(
    "SELECT c.name, c.phone, COUNT(o.id) AS order_count, SUM(o.total_amount) AS total
     FROM orders o JOIN branches b ON b.id = o.branch_id JOIN customers c ON c.id = o.customer_id
     WHERE o.created_at BETWEEN ? AND ? AND o.status NOT IN ('CANCELLED','DRAFT') AND b.tenant_id = ?
     GROUP BY o.customer_id ORDER BY total DESC LIMIT $topN"
);
$stmt->execute([$fromDt, $toDt, $tenantId]);
$topCustomers = $stmt->fetchAll();

// --- Doanh thu theo ngày ---
$stmt = $pdo->prepare(
    "SELECT DATE(o.created_at) AS d, COUNT(*) AS order_count, SUM(o.total_amount) AS total
     FROM orders o JOIN branches b ON b.id = o.branch_id
     WHERE o.created_at BETWEEN ? AND ? AND o.status NOT IN ('CANCELLED','DRAFT') AND b.tenant_id = ?
     GROUP BY DATE(o.created_at) ORDER BY d DESC"
);
$stmt->execute([$fromDt, $toDt, $tenantId]);
$byDay = $stmt->fetchAll();
// Tru tien hang bi tra lai (theo ngay phat sinh tra) khoi doanh thu theo ngay
$retDay = $pdo->prepare(
    "SELECT DATE(r.created_at) AS d, COALESCE(SUM(r.refund_amount),0) AS tra_hang
     FROM order_returns r JOIN orders o ON o.id = r.order_id JOIN branches b ON b.id = o.branch_id
     WHERE r.created_at BETWEEN ? AND ? AND b.tenant_id = ? GROUP BY DATE(r.created_at)"
);
$retDay->execute([$fromDt, $toDt, $tenantId]);
$retDayMap = [];
foreach ($retDay->fetchAll() as $r) { $retDayMap[$r['d']] = (float) $r['tra_hang']; }
foreach ($byDay as &$rowDay) { $rowDay['total'] = (float) $rowDay['total'] - ($retDayMap[$rowDay['d']] ?? 0); unset($retDayMap[$rowDay['d']]); }
unset($rowDay);
foreach ($retDayMap as $d => $v) { $byDay[] = ['d' => $d, 'order_count' => 0, 'total' => -$v]; }
usort($byDay, static fn($a, $b) => strcmp($b['d'], $a['d']));

// --- Tồn kho ---
$stockStmt = $pdo->prepare(
    "SELECT COALESCE(SUM(i.quantity),0) AS total_qty,
            COALESCE(SUM(i.quantity * COALESCE(v.cost_price, p.cost_price)),0) AS total_value
     FROM inventory i
     JOIN branches b ON b.id = i.branch_id
     JOIN products p ON p.id = i.product_id
     LEFT JOIN product_variants v ON v.id = i.variant_id
     WHERE b.tenant_id = ?"
);
$stockStmt->execute([$tenantId]);
$stock = $stockStmt->fetch();

// --- Doanh thu theo kênh bán hàng ---
$stmt = $pdo->prepare(
    "SELECT COALESCE(sc.name, 'Trực tiếp') AS channel_name, COUNT(o.id) AS order_count, SUM(o.total_amount) AS total
     FROM orders o JOIN branches b ON b.id = o.branch_id LEFT JOIN sales_channels sc ON sc.id = o.channel_id
     WHERE o.created_at BETWEEN ? AND ? AND o.status NOT IN ('CANCELLED','DRAFT') AND b.tenant_id = ?
     GROUP BY o.channel_id ORDER BY total DESC"
);
$stmt->execute([$fromDt, $toDt, $tenantId]);
$byChannel = $stmt->fetchAll();
$retCh = $pdo->prepare(
    "SELECT COALESCE(sc.name, 'Trực tiếp') AS channel_name, COALESCE(SUM(r.refund_amount),0) AS tra_hang
     FROM order_returns r JOIN orders o ON o.id = r.order_id JOIN branches b ON b.id = o.branch_id LEFT JOIN sales_channels sc ON sc.id = o.channel_id
     WHERE r.created_at BETWEEN ? AND ? AND b.tenant_id = ? GROUP BY o.channel_id"
);
$retCh->execute([$fromDt, $toDt, $tenantId]);
$retChMap = [];
foreach ($retCh->fetchAll() as $r) { $retChMap[$r['channel_name']] = (float) $r['tra_hang']; }
foreach ($byChannel as &$rowCh) { $rowCh['total'] = (float) $rowCh['total'] - ($retChMap[$rowCh['channel_name']] ?? 0); }
unset($rowCh);

// --- Doanh thu theo phương thức thanh toán ---
$paymentLabels = ['CASH' => 'Tiền mặt', 'BANK_TRANSFER' => 'Chuyển khoản', 'CARD' => 'Quẹt thẻ', 'QR_CODE' => 'Quét mã QR'];
$stmt = $pdo->prepare(
    "SELECT p.method, COUNT(*) AS payment_count, SUM(p.amount) AS total
     FROM payments p JOIN orders o ON o.id = p.order_id JOIN branches b ON b.id = o.branch_id
     WHERE o.created_at BETWEEN ? AND ? AND o.status NOT IN ('CANCELLED','DRAFT') AND b.tenant_id = ?
     GROUP BY p.method ORDER BY total DESC"
);
$stmt->execute([$fromDt, $toDt, $tenantId]);
$byPaymentMethod = $stmt->fetchAll();

// --- Doanh thu theo nhân viên bán hàng ---
$stmt = $pdo->prepare(
    "SELECT o.sold_by_id, u.name AS staff_name, COUNT(o.id) AS order_count, SUM(o.total_amount) AS total
     FROM orders o JOIN branches b ON b.id = o.branch_id JOIN users u ON u.id = o.sold_by_id
     WHERE o.created_at BETWEEN ? AND ? AND o.status NOT IN ('CANCELLED','DRAFT') AND b.tenant_id = ?
     GROUP BY o.sold_by_id ORDER BY total DESC"
);
$stmt->execute([$fromDt, $toDt, $tenantId]);
$byStaff = $stmt->fetchAll();
$retSt = $pdo->prepare(
    "SELECT o.sold_by_id, COALESCE(SUM(r.refund_amount),0) AS tra_hang
     FROM order_returns r JOIN orders o ON o.id = r.order_id JOIN branches b ON b.id = o.branch_id JOIN users u ON u.id = o.sold_by_id
     WHERE r.created_at BETWEEN ? AND ? AND b.tenant_id = ? GROUP BY o.sold_by_id"
);
$retSt->execute([$fromDt, $toDt, $tenantId]);
$retStMap = [];
foreach ($retSt->fetchAll() as $r) { $retStMap[$r['sold_by_id']] = (float) $r['tra_hang']; }
foreach ($byStaff as &$rowSt) { $rowSt['total'] = (float) $rowSt['total'] - ($retStMap[$rowSt['sold_by_id']] ?? 0); }
unset($rowSt);

// --- Trả hàng trong kỳ ---
$stmt = $pdo->prepare(
    "SELECT COUNT(*) AS return_count, COALESCE(SUM(r.refund_amount),0) AS total_refund
     FROM order_returns r JOIN orders o ON o.id = r.order_id JOIN branches b ON b.id = o.branch_id
     WHERE r.created_at BETWEEN ? AND ? AND b.tenant_id = ?"
);
$stmt->execute([$fromDt, $toDt, $tenantId]);
$returnSummary = $stmt->fetch();

$stmt = $pdo->prepare(
    "SELECT CASE WHEN v.name IS NOT NULL THEN CONCAT(p.name, ' - ', v.name) ELSE p.name END AS name,
            SUM(ori.quantity) AS qty, SUM(ori.line_total) AS total
     FROM order_return_items ori
     JOIN order_returns r ON r.id = ori.return_id
     JOIN orders o ON o.id = r.order_id
     JOIN branches b ON b.id = o.branch_id
     JOIN products p ON p.id = ori.product_id
     LEFT JOIN product_variants v ON v.id = ori.variant_id
     WHERE r.created_at BETWEEN ? AND ? AND b.tenant_id = ?
     GROUP BY ori.product_id, ori.variant_id ORDER BY qty DESC LIMIT $topN"
);
$stmt->execute([$fromDt, $toDt, $tenantId]);
$returnsByProduct = $stmt->fetchAll();

// --- Nhập hàng trong kỳ ---
$stmt = $pdo->prepare(
    "SELECT COUNT(*) AS receipt_count, COALESCE(SUM(r.total_amount),0) AS total_amount, COALESCE(SUM(r.total_amount - r.paid_amount),0) AS total_debt
     FROM stock_receipts r JOIN branches b ON b.id = r.branch_id
     WHERE r.created_at BETWEEN ? AND ? AND b.tenant_id = ?"
);
$stmt->execute([$fromDt, $toDt, $tenantId]);
$purchaseSummary = $stmt->fetch();

$stmt = $pdo->prepare(
    "SELECT s.name AS supplier_name, COUNT(r.id) AS receipt_count, COALESCE(SUM(r.total_amount),0) AS total
     FROM stock_receipts r JOIN branches b ON b.id = r.branch_id JOIN suppliers s ON s.id = r.supplier_id
     WHERE r.created_at BETWEEN ? AND ? AND b.tenant_id = ?
     GROUP BY r.supplier_id ORDER BY total DESC LIMIT $topN"
);
$stmt->execute([$fromDt, $toDt, $tenantId]);
$purchaseBySupplier = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT CASE WHEN v.name IS NOT NULL THEN CONCAT(p.name, ' - ', v.name) ELSE p.name END AS name,
            SUM(ri.quantity) AS qty, SUM(ri.quantity * ri.cost_price) AS total
     FROM stock_receipt_items ri
     JOIN stock_receipts r ON r.id = ri.receipt_id
     JOIN branches b ON b.id = r.branch_id
     JOIN products p ON p.id = ri.product_id
     LEFT JOIN product_variants v ON v.id = ri.variant_id
     WHERE r.created_at BETWEEN ? AND ? AND b.tenant_id = ?
     GROUP BY ri.product_id, ri.variant_id ORDER BY qty DESC LIMIT $topN"
);
$stmt->execute([$fromDt, $toDt, $tenantId]);
$purchaseByProduct = $stmt->fetchAll();

// --- Tồn kho theo sản phẩm ---
$stockByProductStmt = $pdo->prepare(
    "SELECT p.name AS product_name, p.sku, SUM(i.quantity) AS qty,
            SUM(i.quantity * COALESCE(v.cost_price, p.cost_price)) AS value
     FROM inventory i
     JOIN branches b ON b.id = i.branch_id
     JOIN products p ON p.id = i.product_id
     LEFT JOIN product_variants v ON v.id = i.variant_id
     WHERE b.tenant_id = ?
     GROUP BY i.product_id ORDER BY value DESC LIMIT 15"
);
$stockByProductStmt->execute([$tenantId]);
$stockByProduct = $stockByProductStmt->fetchAll();

// --- Sổ quỹ trong kỳ ---
$stmt = $pdo->prepare(
    "SELECT COALESCE(SUM(CASE WHEN ce.type='RECEIPT' THEN ce.amount ELSE 0 END),0) AS total_receipt,
            COALESCE(SUM(CASE WHEN ce.type='PAYMENT' THEN ce.amount ELSE 0 END),0) AS total_payment
     FROM cashbook_entries ce JOIN branches b ON b.id = ce.branch_id
     WHERE ce.created_at BETWEEN ? AND ? AND b.tenant_id = ?"
);
$stmt->execute([$fromDt, $toDt, $tenantId]);
$cashSummary = $stmt->fetch();

// Xuat Excel bao cao ban hang cua ky dang chon (cung so lieu da tru hang tra lai nhu tren man hinh).
if (isset($_GET['export'])) {
    $n = static fn($v): string => (string) round((float) $v);
    $r = [
        ['BÁO CÁO BÁN HÀNG', '', '', '', ''],
        ['Lưu ý: số liệu tham khảo từ dữ liệu bạn nhập, không thay thế tư vấn của kế toán/cơ quan thuế.', '', '', '', ''],
        ['Cửa hàng', getSetting('store_name', 'Cửa hàng'), '', '', ''],
        ['Kỳ báo cáo', date('d/m/Y', strtotime($from)) . ' - ' . date('d/m/Y', strtotime($to)), '', '', ''],
        ['', '', '', '', ''],
        ['TỔNG QUAN', 'Giá trị', '', '', ''],
        ['Doanh thu thuần (đã trừ hàng trả lại)', $n($salesSummary['revenue']), '', '', ''],
        ['Số đơn hàng', (string) (int) $salesSummary['order_count'], '', '', ''],
        ['Giá vốn hàng bán', $n($totalCost), '', '', ''],
        ['Lãi gộp ước tính', $n($grossProfit), '', '', ''],
        ['Hàng khách trả lại', $n($returnsTotal), '', '', ''],
        ['Tổng thu (sổ quỹ)', $n($cashSummary['total_receipt']), '', '', ''],
        ['Tổng chi (sổ quỹ)', $n($cashSummary['total_payment']), '', '', ''],
        ['Giá trị tồn kho hiện tại', $n($stock['total_value']), '', '', ''],
        ['', '', '', '', ''],
        ['DOANH THU THEO NGÀY', 'Số đơn', 'Doanh thu', '', ''],
    ];
    foreach ($byDay as $d) { $r[] = [date('d/m/Y', strtotime($d['d'])), (string) (int) $d['order_count'], $n($d['total']), '', '']; }
    $r[] = ['', '', '', '', ''];
    $r[] = ['DOANH THU THEO KÊNH BÁN', 'Số đơn', 'Doanh thu', '', ''];
    foreach ($byChannel as $d) { $r[] = [$d['channel_name'], (string) (int) $d['order_count'], $n($d['total']), '', '']; }
    $r[] = ['', '', '', '', ''];
    $r[] = ['DOANH THU THEO HÌNH THỨC THANH TOÁN', 'Số lần', 'Số tiền', '', ''];
    foreach ($byPaymentMethod as $d) { $r[] = [$paymentLabels[$d['method']] ?? $d['method'], (string) (int) $d['payment_count'], $n($d['total']), '', '']; }
    $r[] = ['', '', '', '', ''];
    $r[] = ['DOANH THU THEO NHÂN VIÊN', 'Số đơn', 'Doanh thu', '', ''];
    foreach ($byStaff as $d) { $r[] = [$d['staff_name'], (string) (int) $d['order_count'], $n($d['total']), '', '']; }
    $r[] = ['', '', '', '', ''];
    $r[] = ['TOP SẢN PHẨM BÁN CHẠY', 'Mã', 'Số lượng', 'Doanh thu', ''];
    foreach ($topProducts as $d) { $r[] = [$d['name'], (string) $d['sku'], (string) round((float) $d['qty'], 3), $n($d['total']), '']; }
    $r[] = ['', '', '', '', ''];
    $r[] = ['TOP KHÁCH HÀNG', 'SĐT', 'Số đơn', 'Chi tiêu', ''];
    foreach ($topCustomers as $d) { $r[] = [$d['name'], (string) $d['phone'], (string) (int) $d['order_count'], $n($d['total']), '']; }
    logActivity('EXPORT_SALES_REPORT', "tu=$from den=$to");
    ob_end_clean();
    downloadXlsx($r, 'bao_cao_ban_hang_' . $from . '_' . $to . '.xlsx');
    exit;
}
?>

<h1 style="font-size:24px;font-weight:600;margin-bottom:16px;">Báo cáo</h1>

<form style="margin-bottom:24px;display:flex;gap:8px;align-items:end;">
  <div><label style="display:block;font-size:12px;margin-bottom:2px;">Từ ngày</label>
    <input type="date" name="from" value="<?= e($from) ?>" class="input" style="width:auto;"></div>
  <div><label style="display:block;font-size:12px;margin-bottom:2px;">Đến ngày</label>
    <input type="date" name="to" value="<?= e($to) ?>" class="input" style="width:auto;"></div>
  <div><label style="display:block;font-size:12px;margin-bottom:2px;">Top</label>
    <select name="top" class="input" style="width:auto;">
      <?php foreach ([10, 20, 50, 100] as $n): ?>
        <option value="<?= $n ?>" <?= $topN === $n ? 'selected' : '' ?>><?= $n ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <button type="submit" class="btn btn-secondary">Lọc</button>
  <a class="btn btn-secondary" href="?export=1&from=<?= e($from) ?>&to=<?= e($to) ?>&top=<?= (int) $topN ?>">⬇ Xuất Excel</a>
</form>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px;margin-bottom:24px;">
  <div class="card">
    <div class="muted" style="font-size:12px;text-transform:uppercase;margin-bottom:4px;">Doanh thu</div>
    <div style="font-size:20px;font-weight:700;color:#2563eb;"><?= money($salesSummary['revenue']) ?></div>
  </div>
  <div class="card">
    <div class="muted" style="font-size:12px;text-transform:uppercase;margin-bottom:4px;">Số đơn hàng</div>
    <div style="font-size:20px;font-weight:700;"><?= (int) $salesSummary['order_count'] ?></div>
  </div>
  <div class="card">
    <div class="muted" style="font-size:12px;text-transform:uppercase;margin-bottom:4px;">Lãi gộp ước tính</div>
    <div style="font-size:20px;font-weight:700;color:<?= $grossProfit >= 0 ? '#059669' : '#dc2626' ?>;"><?= money($grossProfit) ?></div>
  </div>
  <div class="card">
    <div class="muted" style="font-size:12px;text-transform:uppercase;margin-bottom:4px;">Giá trị tồn kho hiện tại</div>
    <div style="font-size:20px;font-weight:700;"><?= money($stock['total_value']) ?></div>
  </div>
  <div class="card">
    <div class="muted" style="font-size:12px;text-transform:uppercase;margin-bottom:4px;">Thu / Chi (sổ quỹ)</div>
    <div style="font-size:16px;font-weight:700;">
      <span style="color:#059669;">+<?= money($cashSummary['total_receipt']) ?></span> /
      <span style="color:#dc2626;">-<?= money($cashSummary['total_payment']) ?></span>
    </div>
  </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;margin-bottom:24px;">
  <div>
    <h2 style="font-size:16px;font-weight:600;margin:0 0 12px;">Top sản phẩm bán chạy</h2>
    <div class="card" style="padding:0;overflow-x:auto;">
      <table>
        <thead><tr><th>Sản phẩm</th><th class="text-right">SL bán</th><th class="text-right">Doanh thu</th></tr></thead>
        <tbody>
          <?php if (!$topProducts): ?>
            <tr><td colspan="3" class="text-center muted" style="padding:20px;">Không có dữ liệu</td></tr>
          <?php endif; ?>
          <?php foreach ($topProducts as $p): ?>
            <tr>
              <td><?= e($p['name']) ?></td>
              <td class="text-right"><?= fmtQty($p['qty']) ?></td>
              <td class="text-right" style="font-weight:600;"><?= money($p['total']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div>
    <h2 style="font-size:16px;font-weight:600;margin:0 0 12px;">Top khách hàng</h2>
    <div class="card" style="padding:0;overflow-x:auto;">
      <table>
        <thead><tr><th>Khách hàng</th><th class="text-right">Số đơn</th><th class="text-right">Chi tiêu</th></tr></thead>
        <tbody>
          <?php if (!$topCustomers): ?>
            <tr><td colspan="3" class="text-center muted" style="padding:20px;">Không có dữ liệu</td></tr>
          <?php endif; ?>
          <?php foreach ($topCustomers as $c): ?>
            <tr>
              <td><?= e($c['name']) ?></td>
              <td class="text-right"><?= (int) $c['order_count'] ?></td>
              <td class="text-right" style="font-weight:600;"><?= money($c['total']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<h2 style="font-size:16px;font-weight:600;margin:0 0 12px;">Doanh thu theo kênh bán hàng</h2>
<div class="card" style="padding:0;overflow-x:auto;margin-bottom:24px;">
  <table>
    <thead><tr><th>Kênh bán</th><th class="text-right">Số đơn</th><th class="text-right">Doanh thu</th></tr></thead>
    <tbody>
      <?php if (!$byChannel): ?>
        <tr><td colspan="3" class="text-center muted" style="padding:20px;">Không có dữ liệu</td></tr>
      <?php endif; ?>
      <?php foreach ($byChannel as $c): ?>
        <tr>
          <td><?= e($c['channel_name']) ?></td>
          <td class="text-right"><?= (int) $c['order_count'] ?></td>
          <td class="text-right" style="font-weight:600;"><?= money($c['total']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<h2 style="font-size:16px;font-weight:600;margin:0 0 12px;">Doanh thu theo ngày</h2>
<div class="card" style="padding:0;overflow-x:auto;">
  <table>
    <thead><tr><th>Ngày</th><th class="text-right">Số đơn</th><th class="text-right">Doanh thu</th></tr></thead>
    <tbody>
      <?php if (!$byDay): ?>
        <tr><td colspan="3" class="text-center muted" style="padding:20px;">Không có dữ liệu trong khoảng thời gian này</td></tr>
      <?php endif; ?>
      <?php foreach ($byDay as $d): ?>
        <tr>
          <td><?= date('d/m/Y', strtotime($d['d'])) ?></td>
          <td class="text-right"><?= (int) $d['order_count'] ?></td>
          <td class="text-right" style="font-weight:600;"><?= money($d['total']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="grid-2" style="margin-bottom:24px;">
  <div>
    <h2 style="font-size:16px;font-weight:600;margin:0 0 12px;">Doanh thu theo phương thức thanh toán</h2>
    <div class="card" style="padding:0;overflow-x:auto;">
      <table>
        <thead><tr><th>Phương thức</th><th class="text-right">Số lượt</th><th class="text-right">Số tiền</th></tr></thead>
        <tbody>
          <?php if (!$byPaymentMethod): ?>
            <tr><td colspan="3" class="text-center muted" style="padding:20px;">Không có dữ liệu</td></tr>
          <?php endif; ?>
          <?php foreach ($byPaymentMethod as $p): ?>
            <tr>
              <td><?= e($paymentLabels[$p['method']] ?? $p['method']) ?></td>
              <td class="text-right"><?= (int) $p['payment_count'] ?></td>
              <td class="text-right" style="font-weight:600;"><?= money($p['total']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div>
    <h2 style="font-size:16px;font-weight:600;margin:0 0 12px;">Doanh thu theo nhân viên</h2>
    <div class="card" style="padding:0;overflow-x:auto;">
      <table>
        <thead><tr><th>Nhân viên</th><th class="text-right">Số đơn</th><th class="text-right">Doanh thu</th></tr></thead>
        <tbody>
          <?php if (!$byStaff): ?>
            <tr><td colspan="3" class="text-center muted" style="padding:20px;">Không có dữ liệu</td></tr>
          <?php endif; ?>
          <?php foreach ($byStaff as $s): ?>
            <tr>
              <td><?= e($s['staff_name']) ?></td>
              <td class="text-right"><?= (int) $s['order_count'] ?></td>
              <td class="text-right" style="font-weight:600;"><?= money($s['total']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<h2 style="font-size:16px;font-weight:600;margin:0 0 12px;">Trả hàng trong kỳ</h2>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:16px;margin-bottom:16px;">
  <div class="card">
    <div class="muted" style="font-size:12px;text-transform:uppercase;margin-bottom:4px;">Số đơn trả hàng</div>
    <div style="font-size:18px;font-weight:700;"><?= (int) $returnSummary['return_count'] ?></div>
  </div>
  <div class="card">
    <div class="muted" style="font-size:12px;text-transform:uppercase;margin-bottom:4px;">Tổng tiền hoàn trả</div>
    <div style="font-size:18px;font-weight:700;color:#dc2626;"><?= money($returnSummary['total_refund']) ?></div>
  </div>
</div>
<div class="card" style="padding:0;overflow-x:auto;margin-bottom:24px;">
  <table>
    <thead><tr><th>Sản phẩm bị trả nhiều nhất</th><th class="text-right">SL trả</th><th class="text-right">Tiền hoàn</th></tr></thead>
    <tbody>
      <?php if (!$returnsByProduct): ?>
        <tr><td colspan="3" class="text-center muted" style="padding:20px;">Không có dữ liệu trả hàng trong kỳ</td></tr>
      <?php endif; ?>
      <?php foreach ($returnsByProduct as $r): ?>
        <tr>
          <td><?= e($r['name']) ?></td>
          <td class="text-right"><?= fmtQty($r['qty']) ?></td>
          <td class="text-right" style="font-weight:600;"><?= money($r['total']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<h2 style="font-size:16px;font-weight:600;margin:0 0 12px;">Nhập hàng trong kỳ</h2>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:16px;margin-bottom:16px;">
  <div class="card">
    <div class="muted" style="font-size:12px;text-transform:uppercase;margin-bottom:4px;">Số phiếu nhập</div>
    <div style="font-size:18px;font-weight:700;"><?= (int) $purchaseSummary['receipt_count'] ?></div>
  </div>
  <div class="card">
    <div class="muted" style="font-size:12px;text-transform:uppercase;margin-bottom:4px;">Tổng tiền nhập</div>
    <div style="font-size:18px;font-weight:700;"><?= money($purchaseSummary['total_amount']) ?></div>
  </div>
  <div class="card">
    <div class="muted" style="font-size:12px;text-transform:uppercase;margin-bottom:4px;">Còn nợ NCC (phát sinh trong kỳ)</div>
    <div style="font-size:18px;font-weight:700;<?= $purchaseSummary['total_debt'] > 0 ? 'color:#dc2626;' : '' ?>"><?= money($purchaseSummary['total_debt']) ?></div>
  </div>
</div>
<div class="grid-2" style="margin-bottom:24px;">
  <div>
    <h3 style="font-size:14px;font-weight:600;margin:0 0 12px;">Nhập hàng theo nhà cung cấp</h3>
    <div class="card" style="padding:0;overflow-x:auto;">
      <table>
        <thead><tr><th>Nhà cung cấp</th><th class="text-right">Số phiếu</th><th class="text-right">Tổng tiền</th></tr></thead>
        <tbody>
          <?php if (!$purchaseBySupplier): ?>
            <tr><td colspan="3" class="text-center muted" style="padding:20px;">Không có dữ liệu</td></tr>
          <?php endif; ?>
          <?php foreach ($purchaseBySupplier as $s): ?>
            <tr>
              <td><?= e($s['supplier_name']) ?></td>
              <td class="text-right"><?= (int) $s['receipt_count'] ?></td>
              <td class="text-right" style="font-weight:600;"><?= money($s['total']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div>
    <h3 style="font-size:14px;font-weight:600;margin:0 0 12px;">Nhập hàng theo sản phẩm</h3>
    <div class="card" style="padding:0;overflow-x:auto;">
      <table>
        <thead><tr><th>Sản phẩm</th><th class="text-right">SL nhập</th><th class="text-right">Tổng tiền</th></tr></thead>
        <tbody>
          <?php if (!$purchaseByProduct): ?>
            <tr><td colspan="3" class="text-center muted" style="padding:20px;">Không có dữ liệu</td></tr>
          <?php endif; ?>
          <?php foreach ($purchaseByProduct as $p): ?>
            <tr>
              <td><?= e($p['name']) ?></td>
              <td class="text-right"><?= fmtQty($p['qty']) ?></td>
              <td class="text-right" style="font-weight:600;"><?= money($p['total']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<h2 style="font-size:16px;font-weight:600;margin:0 0 12px;">Tồn kho theo sản phẩm (top giá trị cao nhất)</h2>
<div class="card" style="padding:0;overflow-x:auto;margin-bottom:24px;">
  <table>
    <thead><tr><th>SKU</th><th>Sản phẩm</th><th class="text-right">Tồn kho</th><th class="text-right">Giá trị tồn</th></tr></thead>
    <tbody>
      <?php if (!$stockByProduct): ?>
        <tr><td colspan="4" class="text-center muted" style="padding:20px;">Không có dữ liệu</td></tr>
      <?php endif; ?>
      <?php foreach ($stockByProduct as $s): ?>
        <tr>
          <td class="muted" style="font-family:monospace;font-size:12px;"><?= e($s['sku']) ?></td>
          <td><?= e($s['product_name']) ?></td>
          <td class="text-right"><?= fmtQty($s['qty']) ?></td>
          <td class="text-right" style="font-weight:600;"><?= money($s['value']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<p class="muted" style="font-size:12px;margin:14px 0 0;max-width:820px;">⚖️ Số liệu trên trang này được tính từ dữ liệu bạn nhập theo cách tính mặc định của phần mềm, chỉ mang tính <b>tham khảo</b> và không thay thế tư vấn của kế toán/cơ quan thuế. Xem <a href="dieu_khoan.php" target="_blank" rel="noopener">Điều khoản sử dụng</a>.</p>
<?php require_once __DIR__ . '/inc_footer.php'; ?>
