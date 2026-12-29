<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
require_once __DIR__ . '/inc_cong_no.php';
$currentUser = requireRole('ADMIN', 'MANAGER');

$pdo = db();
$tenantId = currentTenantId();
$id = (int) ($_GET['id'] ?? 0);

$stmt = $pdo->prepare('SELECT * FROM suppliers WHERE id = ? AND tenant_id = ?');
$stmt->execute([$id, $tenantId]);
$supplier = $stmt->fetch();
if (!$supplier) redirect('suppliers.php');

$branchesStmt = $pdo->prepare('SELECT id, name FROM branches WHERE is_active = 1 AND tenant_id = ? ORDER BY name');
$branchesStmt->execute([$tenantId]);
$branches = $branchesStmt->fetchAll();

$error = null;
$reviewKinds = ['LATE' => 'Giao chậm', 'DEFECT' => 'Hàng lỗi / móp méo', 'PRICE_UP' => 'Tăng giá bất thường', 'GOOD' => 'Tốt (đúng hẹn, đúng hàng)', 'OTHER' => 'Khác'];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'review') {
    checkCsrf();
    $kind = array_key_exists($_POST['kind'] ?? '', $reviewKinds) ? $_POST['kind'] : 'OTHER';
    $pdo->prepare('INSERT INTO supplier_reviews (tenant_id, supplier_id, kind, note, created_by_id) VALUES (?,?,?,?,?)')
        ->execute([$tenantId, $id, $kind, mb_substr(post('note'), 0, 255) ?: null, $currentUser['id']]);
    redirect('supplier_view.php?id=' . $id . '#danh-gia');
}
$infoError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'info') {
    checkCsrf();
    $newName = mb_substr(post('name'), 0, 255);
    $newTax = chuanHoaMaSoThue(post('tax_code'));
    $newAddr = mb_substr(post('address'), 0, 255);
    if ($newName === '') {
        $infoError = 'Vui lòng nhập tên nhà cung cấp';
    } elseif ($newTax === null) {
        $infoError = LOI_MA_SO_THUE;
    } elseif ($newAddr === '') {
        $infoError = 'Vui lòng nhập địa chỉ nhà cung cấp';
    } else {
        $pdo->prepare('UPDATE suppliers SET name = ?, tax_code = ?, address = ?, phone = ? WHERE id = ? AND tenant_id = ?')
            ->execute([$newName, $newTax, $newAddr, mb_substr(post('phone'), 0, 50) ?: null, $id, $tenantId]);
        logActivity('SUPPLIER_EDIT', "supplier_id=$id");
        redirect('supplier_view.php?id=' . $id);
    }
    // Loi: giu lai gia tri vua go de nguoi dung sua tiep
    $supplier['name'] = $newName; $supplier['tax_code'] = post('tax_code'); $supplier['address'] = $newAddr; $supplier['phone'] = post('phone');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'category') {
    checkCsrf();
    $pdo->prepare('UPDATE suppliers SET category = ? WHERE id = ? AND tenant_id = ?')
        ->execute([mb_substr(post('category'), 0, 100) ?: null, $id, $tenantId]);
    redirect('supplier_view.php?id=' . $id);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === '') {   // tra no; form sua thong tin bi loi khong duoc lot xuong day
    checkCsrf();
    $amount = postFloat('amount');
    $branchId = hasRole('ADMIN') ? (int) ($_POST['branch_id'] ?? 0) : effectiveBranchId($currentUser);
    if ($branchId && !in_array($branchId, array_map('intval', array_column($branches, 'id')), true)) {
        $branchId = 0;
    }

    if (!$branchId) {
        $error = 'Vui lòng chọn chi nhánh chi tiền';
    } else {
        $kq = traNoNcc($pdo, $id, $amount, hinhThucTraDaChon('method'), (int) $branchId, (int) $currentUser['id']);
        if (isset($kq['loi'])) {
            $error = $kq['loi'];
        } else {
            $_SESSION['bao_tra_ncc'] = thongBaoTraNcc($amount, $supplier['name'], $kq['ma'], $kq['phieu']);
            redirect('supplier_view.php?id=' . $id);
        }
    }
}
$nhanError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'nhan_lai') {
    checkCsrf();
    $kq = nhanLaiTienNcc($pdo, $id, postFloat('amount'), hinhThucTraDaChon('method'), chiNhanhGhiPhieu($currentUser), (int) $currentUser['id']);
    if (isset($kq['loi'])) {
        $nhanError = $kq['loi'];
    } else {
        $_SESSION['bao_tra_ncc'] = 'Đã nhận lại ' . money(postFloat('amount')) . ' từ ' . e($supplier['name']) . '. Phiếu thu <a href="cashbook.php?phieu=' . urlencode($kq['ma']) . '">' . e($kq['ma']) . '</a>.';
        redirect('supplier_view.php?id=' . $id);
    }
}
$adjustError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'dieu_chinh_no') {
    checkCsrf();
    $adjustError = dieuChinhNoNcc($pdo, $id, ($_POST['chieu'] ?? '') !== 'giam', postFloat('so_tien'), mb_substr(post('ly_do'), 0, 200));
    if ($adjustError === null) redirect('supplier_view.php?id=' . $id . '&dc=1');
}

canDoiPhieuNhapCu($pdo, $tenantId);
$receipts = $pdo->prepare(
    'SELECT r.*, ' . sqlConNoPhieuNhap() . ' AS con_no, u.name AS created_by_name FROM stock_receipts r
     JOIN users u ON u.id = r.created_by_id
     WHERE r.supplier_id = ? ORDER BY r.created_at DESC LIMIT 50'
);
$receipts->execute([$id]);
$receipts = $receipts->fetchAll();
$reviews = $pdo->prepare(
    'SELECT r.*, u.name AS user_name FROM supplier_reviews r LEFT JOIN users u ON u.id = r.created_by_id
     WHERE r.supplier_id = ? AND r.tenant_id = ? ORDER BY r.created_at DESC LIMIT 100'
);
$reviews->execute([$id, $tenantId]);
$reviews = $reviews->fetchAll();
$reviewCount = array_count_values(array_column($reviews, 'kind'));
$lanTra = lanTraNcc($pdo, $id, $supplier['name']);
$baoTraNcc = $_SESSION['bao_tra_ncc'] ?? null;
unset($_SESSION['bao_tra_ncc']);

require_once __DIR__ . '/inc_header.php';
?>

<a href="suppliers.php" class="muted" style="font-size:14px;">← Nhà cung cấp</a>
<h1 style="font-size:24px;font-weight:600;margin:8px 0 24px;"><?= e($supplier['name']) ?></h1>
<?php if ($baoTraNcc): ?><div class="alert alert-success"><?= $baoTraNcc ?></div><?php elseif (!empty($_GET['dc'])): ?><div class="alert alert-success">Đã điều chỉnh công nợ nhà cung cấp.</div><?php endif; ?>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:16px;margin-bottom:24px;">
  <div class="card">
    <div class="muted" style="font-size:11px;text-transform:uppercase;margin-bottom:4px;"><?= $supplier['debt'] < 0 ? 'NCC phải trả lại cửa hàng' : 'Công nợ phải trả' ?></div>
    <div style="font-size:18px;font-weight:700;<?= $supplier['debt'] > 0 ? 'color:#dc2626;' : ($supplier['debt'] < 0 ? 'color:#059669;' : '') ?>"><?= money(abs((float) $supplier['debt'])) ?></div>
  </div>
  <div class="card">
    <div class="muted" style="font-size:11px;text-transform:uppercase;margin-bottom:4px;">SĐT</div>
    <div style="font-size:16px;"><?= e($supplier['phone'] ?: '—') ?></div>
  </div>
  <div class="card">
    <div class="muted" style="font-size:11px;text-transform:uppercase;margin-bottom:4px;">Mã số thuế</div>
    <div style="font-size:16px;"><?= e($supplier['tax_code'] ?: '—') ?></div>
  </div>
  <div class="card">
    <div class="muted" style="font-size:11px;text-transform:uppercase;margin-bottom:4px;">Địa chỉ</div>
    <div style="font-size:16px;"><?= e($supplier['address'] ?: '—') ?></div>
  </div>
  <div class="card">
    <div class="muted" style="font-size:11px;text-transform:uppercase;margin-bottom:4px;">Nhóm ngành hàng</div>
    <form method="post" style="display:flex;gap:6px;">
      <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="category">
      <input class="input" name="category" maxlength="100" value="<?= e($supplier['category'] ?? '') ?>" placeholder="vd: Bánh kẹo" style="min-width:0;">
      <button class="btn btn-secondary" type="submit" style="padding:4px 10px;">Lưu</button>
    </form>
  </div>
</div>

<details class="card" style="margin-bottom:24px;max-width:640px;" <?= $infoError || !$supplier['tax_code'] || !$supplier['address'] ? 'open' : '' ?>>
  <summary style="cursor:pointer;font-size:14px;font-weight:600;">Thông tin nhà cung cấp<?= !$supplier['tax_code'] || !$supplier['address'] ? ' <span class="badge badge-red">Thiếu mã số thuế / địa chỉ</span>' : '' ?></summary>
  <?php if ($infoError): ?><div class="alert alert-error" style="margin-top:12px;"><?= e($infoError) ?></div><?php endif; ?>
  <form method="post" style="margin-top:12px;">
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="info">
    <div class="grid-2">
      <div class="field"><label>Tên nhà cung cấp *</label><input class="input" name="name" required value="<?= e($supplier['name']) ?>"></div>
      <div class="field"><label>Mã số thuế *</label><input class="input" name="tax_code" required maxlength="14" placeholder="10 số; cá nhân: 12 số căn cước" value="<?= e($supplier['tax_code'] ?? '') ?>"></div>
    </div>
    <div class="grid-2">
      <div class="field"><label>Địa chỉ *</label><input class="input" name="address" required value="<?= e($supplier['address'] ?? '') ?>"></div>
      <div class="field"><label>Số điện thoại</label><input class="input" name="phone" inputmode="tel" value="<?= e($supplier['phone'] ?? '') ?>"></div>
    </div>
    <button type="submit" class="btn">Lưu thông tin</button>
  </form>
</details>

<?php if ($supplier['debt'] > 0): ?>
<div class="card" style="margin-bottom:24px;max-width:480px;">
  <h2 style="font-size:14px;font-weight:600;margin:0 0 12px;">Ghi nhận trả nợ nhà cung cấp</h2>
  <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
  <p class="muted" style="font-size:13px;margin:0 0 10px;">Tiền trả tự trừ vào các phiếu nhập còn nợ, phiếu cũ nhất trước. Muốn trả đúng một phiếu thì mở phiếu đó ở bảng bên dưới.</p>
  <form method="post" style="display:flex;align-items:end;gap:12px;flex-wrap:wrap;">
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
    <?php if (hasRole('ADMIN')): ?>
      <div>
        <label style="font-size:12px;">Chi từ chi nhánh</label>
        <select name="branch_id" class="input" style="width:180px;" required>
          <?php foreach ($branches as $b): ?>
            <option value="<?= (int) $b['id'] ?>"><?= e($b['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>
    <div>
      <label for="tra-tien" style="font-size:12px;">Số tiền trả</label>
      <input id="tra-tien" type="number" name="amount" min="1" max="<?= (float) $supplier['debt'] ?>" required style="width:200px;padding:8px 12px;border:1px solid #cbd5e1;border-radius:6px;">
    </div>
    <?= oHinhThucTra('method', 'tra-tien') ?>
    <button type="submit" class="btn">Ghi nhận trả</button>
  </form>
</div>
<?php endif; ?>

<?php if ($supplier['debt'] < 0): ?>
<div class="card" id="nhan-lai" style="margin-bottom:24px;max-width:480px;">
  <h2 style="font-size:14px;font-weight:600;margin:0 0 12px;">Nhận lại tiền từ nhà cung cấp</h2>
  <?php if ($nhanError): ?><div class="alert alert-error"><?= e($nhanError) ?></div><?php endif; ?>
  <p class="muted" style="font-size:13px;margin:0 0 10px;">Hàng trả lại nhiều hơn số còn nợ nên nhà cung cấp phải trả lại <?= money(-(float) $supplier['debt']) ?>. Chưa nhận tiền thì để vậy, lần nhập hàng sau tự trừ.</p>
  <form method="post" style="display:flex;align-items:end;gap:12px;flex-wrap:wrap;">
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="nhan_lai">
    <?= oChiNhanhGhiPhieu($currentUser, 'Vào sổ quỹ chi nhánh', 0, '') ?>
    <div>
      <label for="nhan-tien">Số tiền nhận</label>
      <input class="input" id="nhan-tien" type="number" name="amount" min="1" max="<?= -(float) $supplier['debt'] ?>" required style="width:180px;">
    </div>
    <div>
      <label for="nhan-hinh-thuc">Hình thức</label>
      <select class="input" id="nhan-hinh-thuc" name="method" style="width:auto;"><option value="CASH">Tiền mặt</option><option value="BANK_TRANSFER">Chuyển khoản</option></select>
    </div>
    <button type="submit" class="btn">Ghi nhận tiền về</button>
  </form>
</div>
<?php endif; ?>

<details class="card" id="no-cu" style="margin-bottom:24px;max-width:640px;" <?= $adjustError ? 'open' : '' ?>>
  <summary style="cursor:pointer;font-size:14px;font-weight:600;">Nợ cũ và điều chỉnh</summary>
  <p class="muted" style="font-size:13px;margin:10px 0;">Dùng cho khoản cửa hàng nợ từ trước khi dùng phần mềm, nợ quên ghi, hoặc khi nhà cung cấp bớt tiền. Không phải tiền chi nên không ghi sổ quỹ.</p>
  <?php if ($adjustError): ?><div class="alert alert-error"><?= e($adjustError) ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="dieu_chinh_no">
    <div class="grid-2">
      <div class="field"><label for="no-chieu">Việc cần làm</label><select class="input" id="no-chieu" name="chieu"><option value="tang">Ghi thêm nợ</option><option value="giam" <?= ($_POST['chieu'] ?? '') === 'giam' ? 'selected' : '' ?>>Giảm nợ</option></select></div>
      <div class="field"><label for="no-tien">Số tiền</label><input class="input" id="no-tien" type="number" name="so_tien" min="1" required value="<?= e(post('so_tien')) ?>"></div>
    </div>
    <div class="field"><label for="no-ly-do">Lý do</label><input class="input" id="no-ly-do" name="ly_do" required maxlength="200" value="<?= e(post('ly_do')) ?>" placeholder="vd: Nợ trước khi dùng phần mềm"></div>
    <button type="submit" class="btn btn-secondary">Lưu điều chỉnh</button>
  </form>
</details>

<h2 id="danh-gia" style="font-size:18px;font-weight:600;margin:0 0 12px;">Đánh giá nhà cung cấp</h2>
<div class="card" style="margin-bottom:24px;max-width:760px;">
  <p class="muted" style="font-size:13px;margin:0 0 10px;">Ghi lại mỗi lần giao chậm, hàng lỗi/móp méo hoặc tăng giá để có căn cứ khi thương lượng hoặc đổi nhà cung cấp.</p>
  <?php if ($reviewCount): ?>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
      <?php foreach ($reviewKinds as $k => $label): if (empty($reviewCount[$k])) continue; ?>
        <span class="badge <?= $k === 'GOOD' ? 'badge-green' : ($k === 'OTHER' ? 'badge-gray' : 'badge-red') ?>"><?= e($label) ?>: <?= (int) $reviewCount[$k] ?></span>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <form method="post" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end;margin-bottom:12px;">
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="review">
    <div><label style="font-size:12px;display:block;">Loại</label>
      <select name="kind" class="input" style="width:auto;"><?php foreach ($reviewKinds as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?></select></div>
    <div style="flex:1;min-width:200px;"><label style="font-size:12px;display:block;">Ghi chú</label><input class="input" name="note" maxlength="255" placeholder="vd: giao trễ 2 ngày, phiếu PN12345"></div>
    <button class="btn" type="submit">Ghi nhận</button>
  </form>
  <?php foreach ($reviews as $rv): ?>
    <div style="display:flex;justify-content:space-between;gap:8px;font-size:13px;padding:5px 0;border-top:1px solid #f1f5f9;">
      <span><b><?= e($reviewKinds[$rv['kind']] ?? $rv['kind']) ?></b><?= $rv['note'] ? ' — ' . e($rv['note']) : '' ?></span>
      <span class="muted" style="white-space:nowrap;font-size:12px;"><?= date('d/m/Y', strtotime($rv['created_at'])) ?> · <?= e($rv['user_name'] ?? '') ?></span>
    </div>
  <?php endforeach; ?>
</div>

<?php if ($lanTra): ?>
<h2 style="font-size:18px;font-weight:600;margin:0 0 12px;">Các lần trả và nhận lại tiền</h2>
<div class="card" style="padding:0;overflow-x:auto;margin-bottom:24px;">
  <table class="xep-dt" data-ten="0">
    <thead><tr><th>Phiếu</th><th>Nội dung</th><th>Hình thức</th><th>Người ghi</th><th>Ngày</th><th class="text-right">Số tiền</th></tr></thead>
    <tbody>
      <?php foreach ($lanTra as $t): ?>
        <tr>
          <td><a href="cashbook.php?phieu=<?= urlencode($t['code']) ?>" title="Xem hoặc hủy phiếu" style="font-family:monospace;"><?= e($t['code']) ?></a><?= $t['da_huy'] ? ' <span class="badge badge-red">Đã hủy</span>' : '' ?></td>
          <td><?= e($t['reason']) ?></td>
          <td><?= $t['payment_method'] === 'CASH' ? 'Tiền mặt' : 'Chuyển khoản' ?></td>
          <td class="muted"><?= e($t['nguoi']) ?></td>
          <td class="muted"><?= date('d/m/Y H:i', strtotime($t['created_at'])) ?></td>
          <td class="text-right" style="font-weight:600;<?= $t['da_huy'] ? 'text-decoration:line-through;color:#94a3b8;' : '' ?>"><?= $t['type'] === 'RECEIPT' ? 'nhận lại ' : '' ?><?= money($t['amount']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<h2 style="font-size:18px;font-weight:600;margin:0 0 12px;">Lịch sử nhập hàng</h2>
<div class="card" style="padding:0;overflow-x:auto;">
  <table class="xep-dt" data-ten="0">
    <thead><tr><th>Mã phiếu</th><th>Người tạo</th><th>Ngày</th><th class="text-right">Tổng tiền</th><th class="text-right">Còn nợ</th></tr></thead>
    <tbody>
      <?php if (!$receipts): ?>
        <tr><td colspan="5" class="text-center muted" style="padding:24px;">Chưa có phiếu nhập nào.</td></tr>
      <?php endif; ?>
      <?php foreach ($receipts as $r): ?>
        <tr>
          <td><a href="stock_receipt_view.php?id=<?= (int) $r['id'] ?>" style="font-family:monospace;"><?= e($r['code']) ?></a></td>
          <td><?= e($r['created_by_name']) ?></td>
          <td class="muted"><?= date('d/m/Y H:i', strtotime($r['created_at'])) ?></td>
          <td class="text-right" style="font-weight:600;"><?= money($r['total_amount']) ?></td>
          <td class="text-right" style="<?= (float) $r['con_no'] > 0 ? 'color:#dc2626;font-weight:600;' : '' ?>"><?= (float) $r['con_no'] > 0 ? money($r['con_no']) : 'Đã trả đủ' ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php require_once __DIR__ . '/inc_footer.php'; ?>
