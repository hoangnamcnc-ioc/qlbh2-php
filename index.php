<?php
require_once __DIR__ . '/inc_header.php';

$pdo = db();
$today = date('Y-m-d 00:00:00');
$tenantId = currentTenantId();
$branchesStmt = $pdo->prepare('SELECT id, name FROM branches WHERE tenant_id = ? ORDER BY name');
$branchesStmt->execute([$tenantId]);
$branches = $branchesStmt->fetchAll();

// CASHIER chỉ xem được số liệu của chi nhánh mình, giống các trang Đơn hàng/Vận chuyển/Tồn
// kho đã chặn theo chi nhánh — tránh lộ doanh thu/tồn kho toàn chuỗi cho nhân viên cấp thấp.
// ADMIN/MANAGER được chọn xem "Tất cả chi nhánh" hoặc lọc theo 1 chi nhánh cụ thể (giống Sapo).
if (hasRole('ADMIN', 'MANAGER')) {
    $branchId = (int) ($_GET['branch_id'] ?? 0);
    // Nếu chọn 1 chi nhánh cụ thể, xác nhận chi nhánh đó thực sự thuộc tenant hiện tại -
    // tránh truyền branch_id của tenant khác qua URL để xem lẫn số liệu.
    if ($branchId && !in_array($branchId, array_map('intval', array_column($branches, 'id')), true)) {
        $branchId = 0;
    }
} else {
    $branchId = effectiveBranchId($currentUser);
}
// "Tất cả chi nhánh" (branchId=0) vẫn phải giới hạn trong đúng các chi nhánh của tenant hiện
// tại — không được lộ số liệu tổng hợp của tenant khác.
if ($branchId) {
    $branchWhere = ' AND o.branch_id = ?';
    $branchParam = [$branchId];
} else {
    $branchWhere = ' AND o.branch_id IN (SELECT id FROM branches WHERE tenant_id = ?)';
    $branchParam = [$tenantId];
}

$revenueToday = $pdo->prepare(
    "SELECT COALESCE(SUM(total_amount),0) AS total FROM orders o WHERE created_at >= ? AND status NOT IN ('CANCELLED','DRAFT')$branchWhere"
);
$revenueToday->execute([$today, ...$branchParam]);
$revenueToday = (float) $revenueToday->fetch()['total'];
// Doanh thu thuan: tru tien hang bi tra lai phat sinh trong ngay
$retToday = $pdo->prepare("SELECT COALESCE(SUM(r.refund_amount),0) FROM order_returns r JOIN orders o ON o.id = r.order_id WHERE r.created_at >= ?$branchWhere");
$retToday->execute([$today, ...$branchParam]);
$revenueToday -= (float) $retToday->fetchColumn();

// ---- Chi so cho chu quan / quan ly: lai gop hom nay, so voi cung ngay tuan truoc, tien trong so quy ----
$showFinance = isManagerTier();
$profitToday = 0.0;
$revenueLastWeek = 0.0;
$cashOnHand = 0.0;
$otherMoney = 0.0;
if ($showFinance) {
    $startToday = $today;
    $dayLastWeek = date('Y-m-d', strtotime('-7 days'));
    $startLW = $dayLastWeek . ' 00:00:00';
    $endLW = $dayLastWeek . ' 23:59:59';
    $cogs = static function (string $from, ?string $to) use ($pdo, $branchWhere, $branchParam): float {
        $sql = "SELECT COALESCE(SUM(oi.quantity * COALESCE(oi.cost_price, p.cost_price)),0)
                FROM order_items oi JOIN orders o ON o.id = oi.order_id JOIN products p ON p.id = oi.product_id
                WHERE o.created_at >= ?" . ($to ? ' AND o.created_at <= ?' : '') . " AND o.status NOT IN ('CANCELLED','DRAFT')$branchWhere";
        $st = $pdo->prepare($sql);
        $st->execute($to ? [$from, $to, ...$branchParam] : [$from, ...$branchParam]);
        return (float) $st->fetchColumn();
    };
    $retCogs = static function (string $from, ?string $to) use ($pdo, $branchWhere, $branchParam): float {
        $sql = "SELECT COALESCE(SUM(ri.quantity * COALESCE(oi.cost_price, p.cost_price)),0)
                FROM order_return_items ri JOIN order_returns r ON r.id = ri.return_id JOIN order_items oi ON oi.id = ri.order_item_id
                JOIN orders o ON o.id = r.order_id JOIN products p ON p.id = oi.product_id
                WHERE r.created_at >= ?" . ($to ? ' AND r.created_at <= ?' : '') . $branchWhere;
        $st = $pdo->prepare($sql);
        $st->execute($to ? [$from, $to, ...$branchParam] : [$from, ...$branchParam]);
        return (float) $st->fetchColumn();
    };
    $profitToday = $revenueToday - ($cogs($startToday, null) - $retCogs($startToday, null));

    $lw = $pdo->prepare("SELECT COALESCE(SUM(total_amount),0) FROM orders o WHERE created_at BETWEEN ? AND ? AND status NOT IN ('CANCELLED','DRAFT')$branchWhere");
    $lw->execute([$startLW, $endLW, ...$branchParam]);
    $revenueLastWeek = (float) $lw->fetchColumn();
    $lwRet = $pdo->prepare("SELECT COALESCE(SUM(r.refund_amount),0) FROM order_returns r JOIN orders o ON o.id = r.order_id WHERE r.created_at BETWEEN ? AND ?$branchWhere");
    $lwRet->execute([$startLW, $endLW, ...$branchParam]);
    $revenueLastWeek -= (float) $lwRet->fetchColumn();

    $cbWhere = str_replace('o.branch_id', 'ce.branch_id', $branchWhere);
    $money = $pdo->prepare("SELECT ce.payment_method, COALESCE(SUM(CASE WHEN ce.type='RECEIPT' THEN ce.amount ELSE -ce.amount END),0) AS n FROM cashbook_entries ce WHERE 1=1$cbWhere GROUP BY ce.payment_method");
    $money->execute($branchParam);
    foreach ($money->fetchAll() as $r) {
        if ($r['payment_method'] === 'CASH') { $cashOnHand += (float) $r['n']; } else { $otherMoney += (float) $r['n']; }
    }
}

$newOrdersToday = $pdo->prepare("SELECT COUNT(*) AS c FROM orders o WHERE created_at >= ?$branchWhere");
$newOrdersToday->execute([$today, ...$branchParam]);
$newOrdersToday = (int) $newOrdersToday->fetch()['c'];

$cancelledToday = $pdo->prepare("SELECT COUNT(*) AS c FROM orders o WHERE created_at >= ? AND status = 'CANCELLED'$branchWhere");
$cancelledToday->execute([$today, ...$branchParam]);
$cancelledToday = (int) $cancelledToday->fetch()['c'];

$returnedToday = $pdo->prepare(
    "SELECT COUNT(*) AS c FROM order_returns r JOIN orders o ON o.id = r.order_id WHERE r.created_at >= ?$branchWhere"
);
$returnedToday->execute([$today, ...$branchParam]);
$returnedToday = (int) $returnedToday->fetch()['c'];

if ($branchId) {
    $stockWhere = ' WHERE i.branch_id = ?';
    $stockParam = [$branchId];
} else {
    $stockWhere = ' WHERE i.branch_id IN (SELECT id FROM branches WHERE tenant_id = ?)';
    $stockParam = [$tenantId];
}
$stockStmt = $pdo->prepare("SELECT COALESCE(SUM(i.quantity),0) AS qty, COALESCE(SUM(i.quantity * COALESCE(v.cost_price, p.cost_price)),0) AS val FROM inventory i JOIN products p ON p.id = i.product_id LEFT JOIN product_variants v ON v.id = i.variant_id$stockWhere");
$stockStmt->execute($stockParam);
$stockRow = $stockStmt->fetch();
$totalStock = fmtQty($stockRow['qty']);
$totalStockValue = (float) $stockRow['val'];

// Doanh thu 7 ngày qua (theo ngày) để vẽ biểu đồ
$from7 = date('Y-m-d 00:00:00', strtotime('-6 days'));
$stmt = $pdo->prepare(
    "SELECT DATE(created_at) AS d, COALESCE(SUM(total_amount),0) AS total
     FROM orders o WHERE created_at >= ? AND status NOT IN ('CANCELLED','DRAFT')$branchWhere
     GROUP BY DATE(created_at)"
);
$stmt->execute([$from7, ...$branchParam]);
$revenueByDay = [];
foreach ($stmt->fetchAll() as $r) {
    $revenueByDay[$r['d']] = (float) $r['total'];
}
$retChart = $pdo->prepare("SELECT DATE(r.created_at) AS d, COALESCE(SUM(r.refund_amount),0) AS t FROM order_returns r JOIN orders o ON o.id = r.order_id WHERE r.created_at >= ?$branchWhere GROUP BY DATE(r.created_at)");
$retChart->execute([$from7, ...$branchParam]);
foreach ($retChart->fetchAll() as $r) {
    $revenueByDay[$r['d']] = ($revenueByDay[$r['d']] ?? 0) - (float) $r['t'];
}
$chartDays = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $chartDays[$d] = $revenueByDay[$d] ?? 0;
}
$maxRevenue = max([1, ...array_values($chartDays)]);

// Đơn hàng cần xử lý (theo từng bước trong pipeline, chưa hoàn thành/hủy)
$pendingStatusLabels = [
    'DRAFT' => 'Chờ duyệt', 'APPROVED' => 'Chờ đóng gói', 'PACKED' => 'Chờ lấy hàng', 'SHIPPED' => 'Đang giao hàng',
];
$stmt = $pdo->prepare(
    "SELECT status, COUNT(*) AS c FROM orders o WHERE status IN ('DRAFT','APPROVED','PACKED','SHIPPED')$branchWhere GROUP BY status"
);
$stmt->execute($branchParam);
$pendingCounts = array_fill_keys(array_keys($pendingStatusLabels), 0);
foreach ($stmt->fetchAll() as $r) {
    $pendingCounts[$r['status']] = (int) $r['c'];
}

// Chờ thanh toán: đơn đã hoàn thành nhưng khách còn nợ tiền — Sapo tách riêng ô này khỏi
// pipeline giao hàng vì đây là việc "cần xử lý" ở khâu công nợ, không phải khâu kho/vận chuyển.
$awaitingPaymentStmt = $pdo->prepare(
    "SELECT COUNT(*) AS c FROM orders o WHERE payment_status != 'PAID' AND status NOT IN ('CANCELLED','DRAFT')$branchWhere"
);
$awaitingPaymentStmt->execute($branchParam);
$awaitingPayment = (int) $awaitingPaymentStmt->fetch()['c'];

// Top sản phẩm bán chạy 7 ngày qua (theo doanh thu)
$topProductsStmt = $pdo->prepare(
    "SELECT p.name, SUM(oi.quantity) AS qty, SUM(oi.line_total) AS revenue
     FROM order_items oi
     JOIN orders o ON o.id = oi.order_id
     JOIN products p ON p.id = oi.product_id
     WHERE o.created_at >= ? AND o.status NOT IN ('CANCELLED','DRAFT')$branchWhere
     GROUP BY oi.product_id, p.name
     ORDER BY revenue DESC LIMIT 5"
);
$topProductsStmt->execute([$from7, ...$branchParam]);
$topProducts = $topProductsStmt->fetchAll();

// Sản phẩm dưới định mức
if ($branchId) {
    $lowStockWhere = ' AND i.branch_id = ?';
    $lowStockParam = [$branchId];
} else {
    $lowStockWhere = ' AND b.tenant_id = ?';
    $lowStockParam = [$tenantId];
}
$lowStockStmt = $pdo->prepare(
    "SELECT i.quantity, i.min_stock, p.name AS product_name, v.name AS variant_name, b.name AS branch_name
     FROM inventory i
     JOIN products p ON p.id = i.product_id
     LEFT JOIN product_variants v ON v.id = i.variant_id
     JOIN branches b ON b.id = i.branch_id
     WHERE i.min_stock > 0 AND i.quantity <= i.min_stock$lowStockWhere
     ORDER BY i.quantity ASC LIMIT 10"
);
$lowStockStmt->execute($lowStockParam);
$lowStock = $lowStockStmt->fetchAll();

// Canh bao hang can date / het han va phieu nhap NCC den han tra (chi quan ly moi thay)
$canHan = $denHanTra = $batThuong = $banTin = [];
$warnDays = expiryWarnDays();
if (hasRole('ADMIN', 'MANAGER')) {
    require_once __DIR__ . '/inc_thong_minh.php';
    $batThuong = phatHienBatThuong($pdo, $tenantId, (int) $branchId);
    $banTin = banTinSang($pdo, $tenantId, (int) $branchId);
    $canHan = layLoCanHan($pdo, $tenantId, (int) $branchId, $warnDays, 8);
    $denHanTra = layPhieuNhapDenHan($pdo, $tenantId, (int) $branchId, 7, 8);
}

// Checklist lam quen (onboarding) - chi tinh toan va hien thi khi con thieu buoc nao do, chi
// ADMIN/MANAGER moi thay (nhan vien thuong khong can quan tam thiet lap ban dau). Tu bien mat
// vinh vien khi ca 3 buoc da xong - khong can luu trang thai "da an" rieng vi du lieu that da
// chung minh ho dang dung roi.
$showOnboarding = false;
if (hasRole('ADMIN', 'MANAGER')) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM products WHERE tenant_id = ?');
    $stmt->execute([$tenantId]);
    $obProductCount = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM orders o JOIN branches b ON b.id = o.branch_id WHERE b.tenant_id = ?');
    $stmt->execute([$tenantId]);
    $obOrderCount = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE tenant_id = ?');
    $stmt->execute([$tenantId]);
    $obEmployeeCount = (int) $stmt->fetchColumn();

    // Phai co ton kho truoc khi ban thu: mac dinh he thong KHONG cho ban khi ton = 0, nen neu
    // checklist bao "ban thu" ngay sau khi tao san pham thi nguoi dung moi se bi chan va tac.
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM inventory i JOIN branches b ON b.id = i.branch_id
         WHERE b.tenant_id = ? AND i.quantity > 0'
    );
    $stmt->execute([$tenantId]);
    $obStockCount = (int) $stmt->fetchColumn();

    $obSteps = [
        // Tro ve DANH SACH san pham chu khong vao thang trang nhap Excel: nhan ghi "hoac nhap tu
        // file Excel" nhung link chi dua toi 1 trong 2 loi, khien chu cua hang chi co vai mon
        // muon go tay phai tu mo nguoc ra. Trang danh sach co san ca nut "+ Them san pham" lan
        // nut "Nhap file".
        ['done' => $obProductCount > 0, 'label' => 'Thêm sản phẩm (gõ tay hoặc nhập cả danh sách từ file Excel)', 'link' => 'products.php'],
        ['done' => $obStockCount > 0, 'label' => 'Khai báo tồn kho đang có', 'link' => 'inventory_import.php'],
        ['done' => $obOrderCount > 0, 'label' => 'Tạo đơn hàng thử (bán hàng tại POS)', 'link' => 'pos.php'],
        ['done' => $obEmployeeCount > 1, 'label' => 'Thêm nhân viên vào cửa hàng', 'link' => 'users.php'],
    ];
    $showOnboarding = count(array_filter($obSteps, fn ($s) => !$s['done'])) > 0;
}
?>

<?php if (isset($_GET['welcome'])): ?>
  <div class="alert alert-success" style="margin-bottom:16px;">
    🎉 Chào mừng bạn đến với QLBH-CLOUD! Tài khoản sử dụng miễn phí 12 tháng đã sẵn sàng — bắt đầu bằng
    cách thêm chi nhánh, sản phẩm và bán hàng thử ngay.
  </div>
<?php endif; ?>

<?php if ($showOnboarding): ?>
  <div class="card" style="margin-bottom:24px;border:1px solid #bfdbfe;background:#eff6ff;">
    <div style="font-weight:600;margin-bottom:12px;">🚀 Bắt đầu với QLBH-CLOUD</div>
    <div style="display:flex;flex-direction:column;gap:8px;">
      <?php foreach ($obSteps as $step): ?>
        <div style="display:flex;align-items:center;gap:10px;">
          <span style="font-size:16px;"><?= $step['done'] ? '✅' : '⬜' ?></span>
          <span style="<?= $step['done'] ? 'color:#64748b;text-decoration:line-through;' : '' ?>"><?= e($step['label']) ?></span>
          <?php if (!$step['done']): ?>
            <a href="<?= e($step['link']) ?>" style="margin-left:auto;font-size:13px;">Thực hiện →</a>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>

<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:24px;">
  <h1 style="font-size:24px;font-weight:600;margin:0;">Tổng quan</h1>
  <?php if (hasRole('ADMIN', 'MANAGER')): ?>
    <form method="get">
      <select name="branch_id" class="input" style="width:auto;" onchange="this.form.submit()">
        <option value="0">Tất cả chi nhánh</option>
        <?php foreach ($branches as $b): ?>
          <option value="<?= (int) $b['id'] ?>" <?= $branchId === (int) $b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </form>
  <?php endif; ?>
</div>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px;margin-bottom:24px;">
  <div class="card">
    <div class="muted" style="font-size:12px;text-transform:uppercase;margin-bottom:4px;">Doanh thu hôm nay</div>
    <div style="font-size:24px;font-weight:700;color:#2563eb;"><?= money($revenueToday) ?></div>
    <?php if ($showFinance): ?>
      <?php if ($revenueLastWeek > 0): $pct = ($revenueToday - $revenueLastWeek) / $revenueLastWeek * 100; ?>
        <div style="font-size:12px;color:<?= $pct >= 0 ? '#059669' : '#dc2626' ?>;"><?= $pct >= 0 ? '▲' : '▼' ?> <?= number_format(abs($pct), 1, ',', '.') ?>% so với cùng ngày tuần trước (<?= money($revenueLastWeek) ?>)</div>
      <?php else: ?>
        <div class="muted" style="font-size:12px;">Cùng ngày tuần trước: <?= money($revenueLastWeek) ?></div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
  <?php if ($showFinance): ?>
    <div class="card">
      <div class="muted" style="font-size:12px;text-transform:uppercase;margin-bottom:4px;">Tiền trong sổ quỹ</div>
      <div style="font-size:20px;font-weight:700;">💵 <?= money($cashOnHand) ?></div>
      <div class="muted" style="font-size:12.5px;">🏦 Chuyển khoản/thẻ/QR: <?= money($otherMoney) ?></div>
    </div>
  <?php endif; ?>
  <?php if ($showFinance): ?>
    <div class="card">
      <div class="muted" style="font-size:12px;text-transform:uppercase;margin-bottom:4px;">Lãi gộp hôm nay</div>
      <div style="font-size:24px;font-weight:700;color:<?= $profitToday >= 0 ? '#059669' : '#dc2626' ?>;"><?= money($profitToday) ?></div>
      <?php if ($revenueToday > 0): ?><div class="muted" style="font-size:12px;">Biên lãi gộp <?= number_format($profitToday / $revenueToday * 100, 1, ',', '.') ?>%</div><?php endif; ?>
    </div>
  <?php endif; ?>
  <div class="card">
    <div class="muted" style="font-size:12px;text-transform:uppercase;margin-bottom:4px;">Đơn hàng mới</div>
    <div style="font-size:24px;font-weight:700;color:#059669;"><?= $newOrdersToday ?></div>
  </div>
  <div class="card">
    <div class="muted" style="font-size:12px;text-transform:uppercase;margin-bottom:4px;">Đơn trả hàng</div>
    <div style="font-size:24px;font-weight:700;color:#d97706;"><?= $returnedToday ?></div>
  </div>
  <div class="card">
    <div class="muted" style="font-size:12px;text-transform:uppercase;margin-bottom:4px;">Đơn hủy</div>
    <div style="font-size:24px;font-weight:700;color:#dc2626;"><?= $cancelledToday ?></div>
  </div>
</div>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px;margin-bottom:24px;">
  <div class="card">
    <div class="muted" style="font-size:12px;text-transform:uppercase;margin-bottom:4px;">Số tồn kho<?= $branchId ? '' : ' (tất cả CN)' ?></div>
    <div style="font-size:24px;font-weight:700;"><?= $totalStock ?></div>
  </div>
  <div class="card">
    <div class="muted" style="font-size:12px;text-transform:uppercase;margin-bottom:4px;">Giá trị tồn kho</div>
    <div style="font-size:24px;font-weight:700;"><?= money($totalStockValue) ?></div>
  </div>
</div>

<div class="card" style="margin-bottom:24px;">
  <h2 style="font-size:14px;font-weight:600;margin:0 0 12px;">Đơn hàng cần xử lý</h2>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:12px;">
    <?php foreach ($pendingStatusLabels as $status => $label): ?>
      <a href="orders.php?status=<?= e($status) ?>" style="display:block;padding:12px;border:1px solid #e2e8f0;border-radius:8px;text-decoration:none;color:inherit;">
        <div class="muted" style="font-size:12px;margin-bottom:4px;"><?= e($label) ?></div>
        <div style="font-size:20px;font-weight:700;<?= $pendingCounts[$status] > 0 ? 'color:#dc2626;' : '' ?>"><?= $pendingCounts[$status] ?></div>
      </a>
    <?php endforeach; ?>
    <a href="orders.php" style="display:block;padding:12px;border:1px solid #e2e8f0;border-radius:8px;text-decoration:none;color:inherit;">
      <div class="muted" style="font-size:12px;margin-bottom:4px;">Chờ thanh toán</div>
      <div style="font-size:20px;font-weight:700;<?= $awaitingPayment > 0 ? 'color:#dc2626;' : '' ?>"><?= $awaitingPayment ?></div>
    </a>
  </div>
</div>

<div style="display:grid;grid-template-columns:2fr 1fr;gap:16px;margin-bottom:24px;">
  <div class="card">
    <h2 style="font-size:14px;font-weight:600;margin:0 0 16px;">Doanh thu 7 ngày qua</h2>
    <div style="display:flex;align-items:flex-end;gap:12px;height:140px;">
      <?php foreach ($chartDays as $d => $rev): $h = max(4, (int) round($rev / $maxRevenue * 120)); ?>
        <div style="flex:1;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;height:100%;">
          <div class="muted" style="font-size:11px;margin-bottom:4px;"><?= $rev > 0 ? number_format($rev / 1000, 0) . 'k' : '' ?></div>
          <div style="width:100%;max-width:36px;background:#2563eb;border-radius:4px 4px 0 0;height:<?= $h ?>px;" title="<?= money($rev) ?>"></div>
          <div class="muted" style="font-size:11px;margin-top:4px;"><?= date('d/m', strtotime($d)) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="card">
    <h2 style="font-size:14px;font-weight:600;margin:0 0 12px;">Sản phẩm dưới định mức</h2>
    <?php if (!$lowStock): ?>
      <p class="muted" style="font-size:13px;margin:0;">Không có sản phẩm nào dưới định mức.</p>
    <?php else: ?>
      <?php foreach ($lowStock as $it): ?>
        <div style="display:flex;justify-content:space-between;font-size:13px;padding:4px 0;border-top:1px solid #f1f5f9;">
          <span><?= e($it['product_name']) ?><?= $it['variant_name'] ? ' (' . e($it['variant_name']) . ')' : '' ?><br><span class="muted" style="font-size:11px;"><?= e($it['branch_name']) ?></span></span>
          <span style="font-weight:600;color:#dc2626;"><?= fmtQty($it['quantity']) ?>/<?= (int) $it['min_stock'] ?></span>
        </div>
      <?php endforeach; ?>
      <a href="inventory.php" class="muted" style="font-size:12px;display:block;margin-top:8px;">Xem tất cả →</a>
    <?php endif; ?>
  </div>
</div>

<?php if (hasRole('ADMIN', 'MANAGER')) {
    $mTgt = $pdo->prepare('SELECT amount FROM sales_targets WHERE tenant_id = ? AND month = ?');
    $mTgt->execute([$tenantId, date('Y-m')]);
    $mTgt = (float) ($mTgt->fetchColumn() ?: 0);
    if ($mTgt > 0) {
        $mRev = $pdo->prepare("SELECT COALESCE(SUM(o.total_amount),0) FROM orders o JOIN branches b ON b.id = o.branch_id WHERE b.tenant_id = ? AND DATE_FORMAT(o.created_at,'%Y-%m') = ? AND o.status NOT IN ('CANCELLED','DRAFT')");
        $mRev->execute([$tenantId, date('Y-m')]);
        $mRev = (float) $mRev->fetchColumn();
        $mRet = $pdo->prepare("SELECT COALESCE(SUM(r.refund_amount),0) FROM order_returns r JOIN orders o ON o.id = r.order_id JOIN branches b ON b.id = o.branch_id WHERE b.tenant_id = ? AND DATE_FORMAT(r.created_at,'%Y-%m') = ?");
        $mRet->execute([$tenantId, date('Y-m')]);
        $mRev = max(0.0, $mRev - (float) $mRet->fetchColumn());
        $mPct = $mRev / $mTgt * 100; ?>
<a href="muc_tieu.php" class="card" style="display:block;margin-bottom:16px;text-decoration:none;color:inherit;">
  <div style="display:flex;justify-content:space-between;font-size:13px;margin-bottom:6px;"><b>🎯 Mục tiêu doanh thu tháng <?= e(date('m/Y')) ?></b><span><?= money($mRev) ?> / <?= money($mTgt) ?> · <b><?= round($mPct) ?>%</b></span></div>
  <div style="height:10px;background:#e2e8f0;border-radius:99px;overflow:hidden;"><div style="height:100%;width:<?= min(100, round($mPct, 1)) ?>%;background:<?= $mPct >= 100 ? '#059669' : '#2563eb' ?>;"></div></div>
</a>
<?php } } ?>
<?php if ($banTin): $bq = $banTin['hom_qua']; $bt = $banTin['tuan_truoc'];
  $chenh = $bt['doanh_thu'] > 0 ? round(($bq['doanh_thu'] / $bt['doanh_thu'] - 1) * 100) : null; ?>
<div class="card" style="margin-bottom:16px;border-left:4px solid #2563eb;">
  <h2 style="font-size:14px;font-weight:600;margin:0 0 8px;">☀️ Bản tin hôm nay</h2>
  <div style="font-size:14px;margin-bottom:8px;">Hôm qua: doanh thu <b><?= money($bq['doanh_thu']) ?></b> (<?= (int) $bq['so_don'] ?> đơn), lãi gộp ước tính <b><?= money($bq['lai']) ?></b><?= $chenh !== null ? ' — <span style="color:' . ($chenh >= 0 ? '#059669' : '#dc2626') . ';">' . ($chenh >= 0 ? '+' : '') . $chenh . '% so với cùng thứ tuần trước</span>' : '' ?>.</div>
  <?php $nh = $banTin['nhip'] ?? null; if ($nh && $nh['pct'] !== null): $mau = $nh['pct'] <= -30 ? '#dc2626' : ($nh['pct'] >= 30 ? '#059669' : '#64748b'); ?>
    <div style="font-size:13px;margin-bottom:6px;">Hôm nay đến giờ: <b><?= money($nh['hom_nay']) ?></b> — <span style="color:<?= $mau ?>;font-weight:600;"><?= $nh['pct'] >= 0 ? '+' : '' ?><?= (int) round($nh['pct']) ?>% so với cùng giờ các <?= (int) $nh['so_tuan'] ?> tuần trước</span><?= $nh['pct'] <= -30 ? ' — đang bán chậm hơn thường' : '' ?>.</div>
  <?php endif; ?>
  <?php $th = $banTin['thang']; ?>
  <div style="font-size:13px;margin-bottom:8px;">Tháng này: <b><?= money($th['mtd']) ?></b> sau <?= (int) $th['so_ngay'] ?> ngày — dự báo cả tháng khoảng <b><?= money($th['du_bao']) ?></b><?= $th['pct'] !== null ? ' (<span style="color:' . ($th['pct'] >= 0 ? '#059669' : '#dc2626') . ';">' . ($th['pct'] >= 0 ? '+' : '') . round($th['pct']) . '% so với tháng trước</span>)' : '' ?>.</div>
  <?php if ($banTin['viec']): ?>
    <div style="font-size:13px;font-weight:600;margin-bottom:4px;">Việc nên làm hôm nay:</div>
    <?php foreach ($banTin['viec'] as $v): ?>
      <a href="<?= e($v[2]) ?>" style="display:block;font-size:13px;padding:3px 0;color:inherit;text-decoration:none;">☐ <b><?= e($v[0]) ?></b> <span class="muted">— <?= e($v[1]) ?></span></a>
    <?php endforeach; ?>
  <?php else: ?><div class="muted" style="font-size:13px;">Hôm nay chưa có việc gấp nào. 👍</div><?php endif; ?>
  <a href="phan_tich.php" class="muted" style="font-size:12px;display:block;margin-top:6px;">Phân tích kinh doanh (dòng tiền, ABC, khách sắp bỏ đi, combo) →</a>
</div>
<?php endif; ?>

<?php if ($canHan || $denHanTra || $batThuong): ?>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;margin-bottom:24px;">
  <?php if ($batThuong): $mauMuc = ['cao' => '#dc2626', 'trung' => '#d97706', 'thap' => '#64748b']; ?>
  <div class="card" style="grid-column:1/-1;">
    <h2 style="font-size:14px;font-weight:600;margin:0 0 12px;">🚨 Cảnh báo bất thường (<?= count($batThuong) ?>)</h2>
    <?php foreach (array_slice($batThuong, 0, 3) as $al): ?>
      <a href="<?= e($al['link']) ?>" style="display:flex;gap:10px;align-items:baseline;font-size:13px;padding:5px 0;border-top:1px solid #f1f5f9;color:inherit;text-decoration:none;">
        <span style="width:8px;height:8px;border-radius:50%;background:<?= $mauMuc[$al['muc']] ?>;flex-shrink:0;"></span>
        <span><b><?= e($al['tieu_de']) ?></b> — <?= e($al['chi_tiet']) ?></span>
      </a>
    <?php endforeach; ?>
    <a href="canh_bao.php" class="muted" style="font-size:12px;display:block;margin-top:8px;">Xem tất cả cảnh báo →</a>
  </div>
  <?php endif; ?>
  <?php if ($canHan): ?>
  <div class="card">
    <h2 style="font-size:14px;font-weight:600;margin:0 0 12px;">⏰ Hàng hết hạn / sắp hết hạn (≤ <?= (int) $warnDays ?> ngày)</h2>
    <?php foreach ($canHan as $it): $het = strtotime($it['expiry_date']) < strtotime('today'); $conLai = (int) floor((strtotime($it['expiry_date']) - strtotime('today')) / 86400); ?>
      <div style="display:flex;justify-content:space-between;gap:8px;font-size:13px;padding:4px 0;border-top:1px solid #f1f5f9;">
        <span><?= e($it['product_name']) ?> <span class="muted" style="font-size:11px;">· lô <?= e($it['lot_number']) ?> · <?= fmtQty($it['quantity']) ?></span><br><span class="muted" style="font-size:11px;"><?= e($it['branch_name']) ?></span></span>
        <span style="font-weight:600;white-space:nowrap;color:<?= $het ? '#dc2626' : '#d97706' ?>;"><?= $het ? 'Hết hạn ' . date('d/m', strtotime($it['expiry_date'])) : 'Còn ' . $conLai . ' ngày' ?></span>
      </div>
    <?php endforeach; ?>
    <a href="batches.php?f=can" class="muted" style="font-size:12px;display:block;margin-top:8px;">Xem tất cả / xuất hủy →</a>
  </div>
  <?php endif; ?>
  <?php if ($denHanTra): ?>
  <div class="card">
    <h2 style="font-size:14px;font-weight:600;margin:0 0 12px;">💳 Nợ nhà cung cấp đến hạn trả (≤ 7 ngày)</h2>
    <?php foreach ($denHanTra as $it): $qua = strtotime($it['due_date']) < strtotime('today'); ?>
      <div style="display:flex;justify-content:space-between;gap:8px;font-size:13px;padding:4px 0;border-top:1px solid #f1f5f9;">
        <span><a href="stock_receipt_view.php?id=<?= (int) $it['id'] ?>"><?= e($it['supplier_name'] ?? 'Không rõ NCC') ?></a> <span class="muted" style="font-size:11px;">· <?= e($it['code']) ?></span><br><span class="muted" style="font-size:11px;">Hạn <?= date('d/m/Y', strtotime($it['due_date'])) ?></span></span>
        <span style="font-weight:600;white-space:nowrap;color:<?= $qua ? '#dc2626' : '#d97706' ?>;"><?= money($it['con_no']) ?><?= $qua ? ' · quá hạn' : '' ?></span>
      </div>
    <?php endforeach; ?>
    <a href="cong_no.php" class="muted" style="font-size:12px;display:block;margin-top:8px;">Xem công nợ →</a>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="card" style="margin-bottom:24px;">
  <h2 style="font-size:14px;font-weight:600;margin:0 0 12px;">Top sản phẩm bán chạy (7 ngày qua)</h2>
  <?php if (!$topProducts): ?>
    <p class="muted" style="font-size:13px;margin:0;">Chưa có dữ liệu bán hàng.</p>
  <?php else: ?>
    <table>
      <thead><tr><th>Sản phẩm</th><th class="text-right">Số lượng bán</th><th class="text-right">Doanh thu</th></tr></thead>
      <tbody>
        <?php foreach ($topProducts as $tp): ?>
          <tr>
            <td><?= e($tp['name']) ?></td>
            <td class="text-right"><?= fmtQty($tp['qty']) ?></td>
            <td class="text-right"><?= money($tp['revenue']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<div class="card muted" style="font-size:14px;">
  Xem <a href="pos.php">Bán hàng</a>, <a href="products.php">Sản phẩm</a>,
  <a href="customers.php">Khách hàng</a>, <?= (isManagerTier() || userHasPermissionGroup('finance')) ? '<a href="reports.php">Báo cáo</a> ' : '' ?>chi tiết hơn.
</div>

<?php require_once __DIR__ . '/inc_footer.php'; ?>
