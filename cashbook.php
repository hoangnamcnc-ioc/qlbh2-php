<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
require_once __DIR__ . '/inc_cong_no.php';
$currentUser = requireRole('ADMIN', 'MANAGER');

$pdo = db();
$tenantId = currentTenantId();
$error = null;
$paymentLabels = ['CASH' => 'Tiền mặt', 'BANK_TRANSFER' => 'Chuyển khoản', 'CARD' => 'Quẹt thẻ', 'QR_CODE' => 'Quét mã QR'];

$loiHuy = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'huy') {
    checkCsrf();
    $loiHuy = huyPhieuThuChi($pdo, post('phieu'), post('ly_do_huy'), $currentUser);
    if ($loiHuy === null) redirect('cashbook.php?phieu=' . urlencode(post('phieu')) . '&da_huy=1');
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $rawType = (string) ($_POST['type'] ?? '');
    // Chu rut tien / chu gop von: van la phieu chi / thu nhung danh dau rieng de KHONG tinh vao chi phi kinh doanh
    $category = $rawType === 'OWNER_DRAW' ? 'OWNER_DRAW' : ($rawType === 'OWNER_DEPOSIT' ? 'OWNER_DEPOSIT' : null);
    $type = in_array($rawType, ['PAYMENT', 'OWNER_DRAW'], true) ? 'PAYMENT' : 'RECEIPT';
    $amount = postFloat('amount');
    $reason = post('reason');
    $paymentMethod = in_array($_POST['payment_method'] ?? '', ['CASH', 'BANK_TRANSFER', 'CARD', 'QR_CODE'], true)
        ? $_POST['payment_method'] : 'CASH';
    $branchId = chiNhanhGhiPhieu($currentUser);
    // Chuyen tien giua quy tien mat va tai khoan: ghi 1 phieu chi + 1 phieu thu cung luc, khong phai doanh thu hay chi phi
    $chuyen = ['TO_BANK' => ['CASH', 'BANK_TRANSFER', 'Nộp tiền mặt vào tài khoản ngân hàng'], 'TO_CASH' => ['BANK_TRANSFER', 'CASH', 'Rút tiền từ tài khoản về quỹ tiền mặt']][$rawType] ?? null;
    if ($chuyen && $reason === '') $reason = $chuyen[2];

    if ($amount <= 0) {
        $error = 'Số tiền phải lớn hơn 0';
    } elseif ($reason === '') {
        $error = 'Vui lòng nhập lý do thu/chi';
    } elseif (!$branchId) {
        $error = LOI_CHUA_CO_CHI_NHANH;
    } elseif ($chuyen) {
        $so = substr((string) (int) round(microtime(true) * 1000), -8);
        $pdo->beginTransaction();
        $ghi = $pdo->prepare("INSERT INTO cashbook_entries (code, branch_id, type, amount, reason, payment_method, created_by_id, category) VALUES (?,?,?,?,?,?,?, 'TRANSFER')");
        $ghi->execute(['PC' . $so, $branchId, 'PAYMENT', $amount, $reason, $chuyen[0], $currentUser['id']]);
        $ghi->execute(['PT' . $so, $branchId, 'RECEIPT', $amount, $reason, $chuyen[1], $currentUser['id']]);
        logActivity('CASHBOOK_ADD', "Chuyển quỹ PC$so, PT$so: " . money($amount) . ', ' . $reason);
        $pdo->commit();
        redirect('cashbook.php');
    } else {
        $prefix = $type === 'RECEIPT' ? 'PT' : 'PC';
        $code = $prefix . substr((string) (int) round(microtime(true) * 1000), -8);
        $pdo->beginTransaction();   // phieu va nhat ky ghi cung nhau
        $pdo->prepare(
            'INSERT INTO cashbook_entries (code, branch_id, type, amount, reason, payment_method, created_by_id, category) VALUES (?,?,?,?,?,?,?,?)'
        )->execute([$code, $branchId, $type, $amount, $reason, $paymentMethod, $currentUser['id'], $category]);
        $loai = $category === 'OWNER_DRAW' ? 'Chủ rút tiền' : ($category === 'OWNER_DEPOSIT' ? 'Chủ góp vốn' : ($type === 'RECEIPT' ? 'Phiếu thu' : 'Phiếu chi'));
        logActivity('CASHBOOK_ADD', "$loai $code: " . money($amount) . ', ' . $paymentLabels[$paymentMethod] . ', ' . $reason);
        $pdo->commit();
        redirect('cashbook.php');
    }
}

$from = $_GET['from'] ?? date('Y-m-d', strtotime('-30 days'));
$to = $_GET['to'] ?? date('Y-m-d');
$fromDt = $from . ' 00:00:00';
$toDt = $to . ' 23:59:59';
$typeFilter = $_GET['type'] ?? '';
$branchFilter = (int) ($_GET['branch_id'] ?? 0);
$paymentFilter = $_GET['payment_method'] ?? '';
$staffFilter = (int) ($_GET['staff_id'] ?? 0);

$branchesStmt = $pdo->prepare('SELECT * FROM branches WHERE tenant_id = ? ORDER BY name');
$branchesStmt->execute([$tenantId]);
$branches = $branchesStmt->fetchAll();
$staffStmt = $pdo->prepare('SELECT id, name FROM users WHERE tenant_id = ? ORDER BY name');
$staffStmt->execute([$tenantId]);
$staffList = $staffStmt->fetchAll();

// Số dư đầu kỳ: tổng thu - chi của mọi phiếu trước ngày bắt đầu lọc (chỉ tính các chi nhánh
// thuộc tenant hiện tại — cashbook_entries không có tenant_id riêng, phải JOIN qua branches).
// Lọc theo chi nhánh hoặc hình thức thì số dư cũng chỉ của chi nhánh, hình thức đó; lọc theo loại phiếu hay người tạo không làm đổi số dư quỹ.
$quy = ['b.tenant_id = ?'];
$quyTs = [$tenantId];
if ($branchFilter) {
    $quy[] = 'ce.branch_id = ?';
    $quyTs[] = $branchFilter;
}
if (array_key_exists($paymentFilter, $paymentLabels)) {
    $quy[] = 'ce.payment_method = ?';
    $quyTs[] = $paymentFilter;
}
$soDu = $pdo->prepare(
    "SELECT COALESCE(SUM(CASE WHEN ce.created_at < ? THEN IF(ce.type='RECEIPT', ce.amount, -ce.amount) ELSE 0 END),0) AS dau,
            COALESCE(SUM(IF(ce.type='RECEIPT', ce.amount, -ce.amount)),0) AS cuoi
     FROM cashbook_entries ce JOIN branches b ON b.id = ce.branch_id
     WHERE ce.created_at <= ? AND " . implode(' AND ', $quy)
);
$soDu->execute([$fromDt, max($fromDt, $toDt), ...$quyTs]);
[$openingBalance, $closingBalance] = array_map('floatval', $soDu->fetch(PDO::FETCH_NUM));

$where = ['ce.created_at BETWEEN ? AND ?', ...$quy];
$params = [$fromDt, $toDt, ...$quyTs];
if ($typeFilter === 'RECEIPT' || $typeFilter === 'PAYMENT') {
    $where[] = 'ce.type = ?';
    $params[] = $typeFilter;
}
if ($staffFilter) {
    $where[] = 'ce.created_by_id = ?';
    $params[] = $staffFilter;
}
$whereSql = implode(' AND ', $where);

$totals = $pdo->prepare(
    "SELECT COUNT(*) AS so_phieu, COALESCE(SUM(CASE WHEN ce.type = 'RECEIPT' THEN ce.amount ELSE 0 END), 0) AS total_receipt,
            COALESCE(SUM(CASE WHEN ce.type = 'PAYMENT' THEN ce.amount ELSE 0 END), 0) AS total_payment,
            COALESCE(SUM(CASE WHEN ce.category = 'OWNER_DRAW' THEN ce.amount ELSE 0 END), 0) AS owner_draw,
            COALESCE(SUM(CASE WHEN ce.category = 'OWNER_DEPOSIT' THEN ce.amount ELSE 0 END), 0) AS owner_deposit,
            COALESCE(SUM(CASE WHEN ce.category = 'TRANSFER' AND ce.type = 'RECEIPT' THEN ce.amount ELSE 0 END), 0) AS chuyen_den,
            COALESCE(SUM(CASE WHEN ce.category = 'TRANSFER' AND ce.type = 'PAYMENT' THEN ce.amount ELSE 0 END), 0) AS chuyen_di
     FROM cashbook_entries ce JOIN branches b ON b.id = ce.branch_id WHERE $whereSql"
);
$totals->execute($params);
$totals = $totals->fetch();

$page = trangHienTai();
$entries = $pdo->prepare(
    "SELECT ce.*, b.name AS branch_name, u.name AS created_by_name, o.code AS order_code, r.code AS receipt_code, h.id AS phieu_huy
     FROM cashbook_entries ce
     LEFT JOIN cashbook_entries h ON h.code = CONCAT(ce.code, '-H')
     JOIN branches b ON b.id = ce.branch_id
     JOIN users u ON u.id = ce.created_by_id
     LEFT JOIN orders o ON o.id = ce.order_id
     LEFT JOIN stock_receipts r ON r.id = ce.receipt_id
     WHERE $whereSql
     ORDER BY ce.created_at DESC, ce.id DESC LIMIT " . TRANG_MAC_DINH_SO_DONG . ' OFFSET ' . ($page - 1) * TRANG_MAC_DINH_SO_DONG
);
$entries->execute($params);
$entries = $entries->fetchAll();

// Goi y ly do hay dung (phieu thu/chi nhap tay) de go nhanh va dat ten thong nhat cho bao cao
$reasonStmt = $pdo->prepare(
    "SELECT ce.reason, COUNT(*) AS c FROM cashbook_entries ce JOIN branches b ON b.id = ce.branch_id
     WHERE b.tenant_id = ? AND ce.auto_generated = 0 AND ce.amount > 0 AND (ce.category IS NULL OR ce.category NOT IN ('TRANSFER','HUY')) GROUP BY ce.reason ORDER BY c DESC, MAX(ce.created_at) DESC LIMIT 12"
);
$reasonStmt->execute([$tenantId]);
$reasonList = $reasonStmt->fetchAll(PDO::FETCH_COLUMN);

if (!is_string($_GET['phieu'] ?? '')) unset($_GET['phieu']);
$xemPhieu = ($_GET['phieu'] ?? '') !== '' ? phieuThuChi($pdo, $_GET['phieu']) : null;

require_once __DIR__ . '/inc_header.php';
?>

<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
  <h1 style="font-size:24px;font-weight:600;margin:0;">Sổ quỹ</h1>
  <a href="cashbook_export.php?<?= e(http_build_query(array_diff_key($_GET, ['phieu' => 1, 'da_huy' => 1, 'page' => 1]))) ?>" class="btn btn-secondary">Xuất file</a>
</div>

<?php if (!empty($_GET['phieu']) && !$xemPhieu): ?><div class="alert alert-error">Không tìm thấy phiếu <?= e((string) $_GET['phieu']) ?>.</div><?php endif; ?>
<?php if ($xemPhieu): $loaiXem = $xemPhieu['type'] === 'RECEIPT' ? 'Phiếu thu' : 'Phiếu chi'; $lyDoKhongHuy = loiHuyPhieu($xemPhieu, $currentUser); ?>
<?php if (!empty($_GET['da_huy']) && $xemPhieu['da_huy']): ?><div class="alert alert-success">Đã hủy phiếu <?= e($xemPhieu['code']) ?>.</div><?php endif; ?>
<div class="card" id="phieu" style="max-width:640px;margin-bottom:24px;">
  <h2 style="font-size:16px;font-weight:600;margin:0 0 8px;"><?= $loaiXem ?> <span style="font-family:monospace;"><?= e($xemPhieu['code']) ?></span><?= $xemPhieu['da_huy'] ? ' <span class="badge badge-red">Đã hủy</span>' : '' ?></h2>
  <p style="margin:0 0 4px;"><b><?= money($xemPhieu['amount']) ?></b> · <?= e($paymentLabels[$xemPhieu['payment_method']] ?? $xemPhieu['payment_method']) ?> · <?= e($xemPhieu['branch_name']) ?></p>
  <p style="margin:0 0 4px;"><?= e($xemPhieu['reason']) ?></p>
  <p class="muted" style="margin:0;font-size:13px;"><?= e($xemPhieu['created_by_name']) ?> lập lúc <?= date('d/m/Y H:i', strtotime($xemPhieu['created_at'])) ?><?php if ($xemPhieu['order_code']): ?> · Đơn <a href="order_view.php?id=<?= (int) $xemPhieu['order_id'] ?>"><?= e($xemPhieu['order_code']) ?></a><?php elseif ($xemPhieu['receipt_code']): ?> · Phiếu nhập <a href="stock_receipt_view.php?id=<?= (int) $xemPhieu['receipt_id'] ?>"><?= e($xemPhieu['receipt_code']) ?></a><?php endif; ?></p>
  <?php if ($xemPhieu['da_huy']): ?>
    <p style="margin:10px 0 0;font-size:14px;">Phiếu hủy: <a href="cashbook.php?phieu=<?= urlencode($xemPhieu['code'] . '-H') ?>"><?= e($xemPhieu['code']) ?>-H</a></p>
  <?php elseif ($lyDoKhongHuy): ?>
    <p class="muted" style="margin:10px 0 0;font-size:14px;"><?= e($lyDoKhongHuy) ?></p>
  <?php else: ?>
    <form method="post" action="cashbook.php?phieu=<?= urlencode($xemPhieu['code']) ?>" style="margin-top:14px;border-top:1px solid #e2e8f0;padding-top:12px;">
      <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="huy"><input type="hidden" name="phieu" value="<?= e($xemPhieu['code']) ?>">
      <div style="font-weight:600;font-size:14px;margin-bottom:4px;">Phiếu ghi nhầm? Hủy phiếu thì:</div>
      <ul style="margin:0 0 10px;padding-left:18px;font-size:14px;line-height:1.6;"><?php foreach (heQuaHuyPhieu($pdo, $xemPhieu) as $dong): ?><li><?= e($dong) ?></li><?php endforeach; ?></ul>
      <?php if ($loiHuy): ?><div class="alert alert-error"><?= e($loiHuy) ?></div><?php endif; ?>
      <div class="field"><label for="ly-do-huy">Lý do hủy</label><input class="input" id="ly-do-huy" name="ly_do_huy" required maxlength="200" value="<?= e(post('ly_do_huy')) ?>" placeholder="vd: Gõ nhầm số tiền"></div>
      <button type="submit" class="btn btn-danger">Hủy phiếu này</button>
    </form>
  <?php endif; ?>
</div>
<?php endif; ?>

<form style="margin-bottom:16px;display:flex;gap:8px;flex-wrap:wrap;align-items:end;">
  <div><label style="display:block;font-size:12px;margin-bottom:2px;">Từ ngày</label>
    <input type="date" name="from" value="<?= e($from) ?>" class="input" style="width:auto;"></div>
  <div><label style="display:block;font-size:12px;margin-bottom:2px;">Đến ngày</label>
    <input type="date" name="to" value="<?= e($to) ?>" class="input" style="width:auto;"></div>
  <select name="type" class="input" style="max-width:150px;">
    <option value="">Thu và chi</option>
    <option value="RECEIPT" <?= $typeFilter === 'RECEIPT' ? 'selected' : '' ?>>Phiếu thu</option>
    <option value="PAYMENT" <?= $typeFilter === 'PAYMENT' ? 'selected' : '' ?>>Phiếu chi</option>
  </select>
  <select name="branch_id" class="input" style="max-width:170px;">
    <option value="">Tất cả chi nhánh</option>
    <?php foreach ($branches as $b): ?>
      <option value="<?= (int) $b['id'] ?>" <?= $branchFilter === (int) $b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="payment_method" class="input" style="max-width:170px;">
    <option value="">Mọi hình thức</option>
    <?php foreach ($paymentLabels as $val => $lbl): ?>
      <option value="<?= e($val) ?>" <?= $paymentFilter === $val ? 'selected' : '' ?>><?= e($lbl) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="staff_id" class="input" style="max-width:170px;">
    <option value="">Tất cả người tạo</option>
    <?php foreach ($staffList as $s): ?>
      <option value="<?= (int) $s['id'] ?>" <?= $staffFilter === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <button type="submit" class="btn btn-secondary">Lọc</button>
  <a href="cashbook.php" class="btn btn-secondary">Xóa lọc</a>
</form>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:16px;margin-bottom:24px;">
  <div class="card">
    <div class="muted" style="font-size:12px;text-transform:uppercase;margin-bottom:4px;">Số dư đầu kỳ</div>
    <div style="font-size:18px;font-weight:700;"><?= money($openingBalance) ?></div>
  </div>
  <div class="card">
    <div class="muted" style="font-size:12px;text-transform:uppercase;margin-bottom:4px;">Tổng thu</div>
    <div style="font-size:18px;font-weight:700;color:#059669;"><?= moneyDau($totals['total_receipt'], '+') ?></div>
    <?php if ((float) $totals['owner_deposit'] > 0): ?><div class="muted" style="font-size:12px;margin-top:2px;">trong đó chủ góp vốn: <?= money($totals['owner_deposit']) ?></div><?php endif; ?>
    <?php if ((float) $totals['chuyen_den'] > 0): ?><div class="muted" style="font-size:12px;margin-top:2px;">trong đó chuyển quỹ: <?= money($totals['chuyen_den']) ?></div><?php endif; ?>
  </div>
  <div class="card">
    <div class="muted" style="font-size:12px;text-transform:uppercase;margin-bottom:4px;">Tổng chi</div>
    <div style="font-size:18px;font-weight:700;color:#dc2626;"><?= moneyDau($totals['total_payment'], '-') ?></div>
    <?php if ((float) $totals['owner_draw'] > 0): ?><div class="muted" style="font-size:12px;margin-top:2px;">trong đó chủ rút: <?= money($totals['owner_draw']) ?></div><?php endif; ?>
    <?php if ((float) $totals['chuyen_di'] > 0): ?><div class="muted" style="font-size:12px;margin-top:2px;">trong đó chuyển quỹ: <?= money($totals['chuyen_di']) ?></div><?php endif; ?>
  </div>
  <div class="card">
    <div class="muted" style="font-size:12px;text-transform:uppercase;margin-bottom:4px;">Tồn cuối kỳ</div>
    <div style="font-size:18px;font-weight:700;color:#2563eb;"><?= money($closingBalance) ?></div>
  </div>
</div>

<div class="card" style="max-width:480px;margin-bottom:24px;">
  <h2 style="font-size:14px;font-weight:600;margin:0 0 12px;">Tạo phiếu thu / chi</h2>
  <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">

    <div class="grid-2">
      <div class="field">
        <label>Loại phiếu</label>
        <select class="input" name="type">
          <option value="RECEIPT">Phiếu thu</option>
          <option value="PAYMENT">Phiếu chi</option>
          <option value="TO_BANK">Nộp tiền mặt vào tài khoản</option>
          <option value="TO_CASH">Rút tài khoản về tiền mặt</option>
          <option value="OWNER_DRAW">Chủ rút tiền / chi tiêu cá nhân</option>
          <option value="OWNER_DEPOSIT">Chủ góp vốn / tiền có sẵn lúc mới dùng</option>
        </select>
        <div class="muted" style="font-size:11px;margin-top:2px;">Bốn loại cuối tách riêng, không tính vào doanh thu, chi phí kinh doanh.</div>
      </div>
      <div class="field" id="o-hinh-thuc">
        <label>Hình thức thanh toán</label>
        <select class="input" name="payment_method">
          <?php foreach ($paymentLabels as $val => $lbl): ?>
            <option value="<?= e($val) ?>"><?= e($lbl) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <?= oChiNhanhGhiPhieu($currentUser, 'Ghi vào sổ quỹ chi nhánh') ?>
    <div class="field">
      <label>Số tiền</label>
      <input class="input" type="number" min="1" name="amount" required>
    </div>

    <div class="field">
      <label>Lý do</label>
      <input class="input" name="reason" required list="reason-list" maxlength="255" placeholder="vd: Thu tiền bán hàng, Chi tiền điện...">
      <datalist id="reason-list"><?php foreach ($reasonList as $rs): ?><option value="<?= e($rs) ?>"><?php endforeach; ?></datalist>
    </div>

    <button type="submit" class="btn">Lưu phiếu</button>
  </form>
  <script>
  document.addEventListener('DOMContentLoaded', () => {   // chuyen quy: hinh thuc da ro nen an di, ly do dien san
    const loai = document.querySelector('form[method=post] select[name=type]'), lyDo = document.querySelector('input[name=reason]'), mau = {TO_BANK: 'Nộp tiền mặt vào tài khoản ngân hàng', TO_CASH: 'Rút tiền từ tài khoản về quỹ tiền mặt'};
    const doi = () => {
      document.getElementById('o-hinh-thuc').hidden = loai.value in mau;
      if (loai.value in mau && (lyDo.value === '' || Object.values(mau).includes(lyDo.value))) lyDo.value = mau[loai.value];
      else if (Object.values(mau).includes(lyDo.value)) lyDo.value = '';
    };
    loai.addEventListener('change', doi);
    doi();
  });
  </script>
</div>

<div class="card" style="padding:0;overflow-x:auto;">
  <table class="xep-dt" data-ten="3">
    <thead>
      <tr><th>Mã phiếu</th><th>Loại</th><th>Nguồn</th><th>Lý do</th><th>Hình thức TT</th><th>Chi nhánh</th><th>Người tạo</th><th>Ngày</th><th class="text-right">Số tiền</th></tr>
    </thead>
    <tbody>
      <?php if (!$entries): ?>
        <tr><td colspan="9" class="text-center muted" style="padding:32px;">Không có phiếu thu/chi nào khớp bộ lọc.</td></tr>
      <?php endif; ?>
      <?php foreach ($entries as $en): ?>
        <tr>
          <td style="font-family:monospace;font-size:12px;"><a href="cashbook.php?phieu=<?= urlencode($en['code']) ?>" title="Xem hoặc hủy phiếu"><?= e($en['code']) ?></a></td>
          <td>
            <?php if ($en['type'] === 'RECEIPT'): ?>
              <span class="badge badge-green">Phiếu thu</span>
            <?php else: ?>
              <span class="badge badge-red">Phiếu chi</span>
            <?php endif; ?>
            <?php if (($en['category'] ?? '') === 'OWNER_DRAW'): ?><span class="badge badge-gray">Chủ rút</span>
            <?php elseif (($en['category'] ?? '') === 'OWNER_DEPOSIT'): ?><span class="badge badge-gray">Chủ góp vốn</span>
            <?php elseif (($en['category'] ?? '') === 'TRANSFER'): ?><span class="badge badge-gray">Chuyển quỹ</span><?php endif; ?>
            <?php if ($en['phieu_huy']): ?><span class="badge badge-red">Đã hủy</span><?php elseif (str_ends_with($en['code'], '-H')): ?><span class="badge badge-gray">Phiếu hủy</span><?php endif; ?>
          </td>
          <td>
            <?php if ($en['order_code']): ?>
              <span class="badge badge-gray">Tự động</span> <a href="order_view.php?id=<?= (int) $en['order_id'] ?>" style="font-family:monospace;font-size:12px;"><?= e($en['order_code']) ?></a>
            <?php elseif ($en['receipt_code']): ?>
              <span class="badge badge-gray">Tự động</span> <a href="stock_receipt_view.php?id=<?= (int) $en['receipt_id'] ?>" style="font-family:monospace;font-size:12px;"><?= e($en['receipt_code']) ?></a>
            <?php elseif ($en['auto_generated']): ?>
              <span class="badge badge-gray">Tự động</span>
            <?php else: ?>
              <span class="muted" style="font-size:12px;">Thủ công</span>
            <?php endif; ?>
          </td>
          <td><?= e($en['reason']) ?></td>
          <td class="muted"><?= e($paymentLabels[$en['payment_method']] ?? $en['payment_method']) ?></td>
          <td><?= e($en['branch_name']) ?></td>
          <td><?= e($en['created_by_name']) ?></td>
          <td class="muted"><?= date('d/m/Y H:i', strtotime($en['created_at'])) ?></td>
          <?php $vaoQuy = $en['type'] === 'RECEIPT' ? (float) $en['amount'] : -(float) $en['amount'];   // phieu huy ghi so am: hien theo chieu tien that ?>
          <td class="text-right" style="font-weight:600;<?= $vaoQuy >= 0 ? 'color:#059669;' : 'color:#dc2626;' ?>"><?= $vaoQuy >= 0 ? '+' : '-' ?><?= money(abs($vaoQuy)) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php unset($_GET['phieu'], $_GET['da_huy']); veKhoiPhanTrang((int) $totals['so_phieu'], $page); ?>

<?php require_once __DIR__ . '/inc_footer.php'; ?>
