<?php
/**
 * Cong no phai thu (khach no cua hang) va phai tra (cua hang no nha cung cap) tren 1 trang, co xuat Excel de in/gui ke toan.
 */
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
require_once __DIR__ . '/inc_cong_no.php';
require_once __DIR__ . '/inc_xlsx.php';
requireRole('ADMIN', 'MANAGER');

$pdo = db();
$tenantId = currentTenantId();
$currentUser = currentUser();

// Thu no khach / tra no NCC ngay tren trang nay (cung nghiep vu voi customer_view.php / supplier_view.php), ghi so quy chi nhanh dang lam viec.
$msg = null;   // [ok|err, noi dung da thoat ky tu HTML]
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['thu', 'tra'], true)) {
    checkCsrf();
    $isThu = $_POST['action'] === 'thu';
    $objId = (int) ($_POST['id'] ?? 0);
    $amount = postFloat('amount');
    $method = in_array($_POST['method'] ?? '', ['CASH', 'BANK_TRANSFER', 'CARD', 'QR_CODE'], true) ? $_POST['method'] : 'CASH';
    $branchId = chiNhanhGhiPhieu($currentUser);
    $ten = $pdo->prepare('SELECT name FROM ' . ($isThu ? 'customers' : 'suppliers') . ' WHERE id = ? AND tenant_id = ?');
    $ten->execute([$objId, $tenantId]);
    $ten = (string) $ten->fetchColumn();
    $kq = $isThu ? thuNoKhach($pdo, $objId, $amount, $method, $branchId, (int) $currentUser['id'])
        : traNoNcc($pdo, $objId, $amount, hinhThucTraDaChon('method'), $branchId, (int) $currentUser['id']);
    if (isset($kq['loi'])) {
        $msg = ['err', e($kq['loi'])];
    } else {
        // Chuyen huong sau khi ghi: tai lai trang (F5) khong thu / tra lan nua.
        $_SESSION['bao_cong_no'] = $isThu ? thongBaoThuNo($amount, $ten, $kq['ma'], $kq['tru']) : thongBaoTraNcc($amount, $ten, $kq['ma'], $kq['phieu']);
        redirect(rtrim('cong_no.php?' . http_build_query(array_filter(['cn' => isset($_POST['branch_id']) ? $branchId : 0, 'page' => trangHienTai() > 1 ? trangHienTai() : 0])), '?'));
    }
}
if (isset($_GET['cn'])) $_POST['branch_id'] = $_GET['cn'];   // giu chi nhanh vua chon cho lan thu tiep theo
if (isset($_SESSION['bao_cong_no'])) {
    $msg = ['ok', $_SESSION['bao_cong_no']];
    unset($_SESSION['bao_cong_no']);
}
canDoiNoKhach($pdo, (int) $tenantId);

// Phai thu: khach con no, kem so ngay tu lan ghi no cu nhat con chua tra (xep theo tuoi no).
$stmt = $pdo->prepare(
    "SELECT c.id, c.name, c.phone, c.debt,
            (SELECT MAX(e.created_at) FROM customer_debt_entries e WHERE e.customer_id = c.id) AS gan_nhat
     FROM customers c WHERE c.tenant_id = ? AND c.debt > 0 ORDER BY c.debt DESC"
);
$stmt->execute([$tenantId]);
$phaiThu = $stmt->fetchAll();
$noTu = noKhachTuNgay($pdo, $tenantId);
foreach ($phaiThu as &$r) {
    $r['dau_tien'] = $noTu[(int) $r['id']] ?? null;
}
unset($r);

// Phai tra: nha cung cap con no (tong phieu nhap - da tra - hang tra lai NCC), lay theo cot debt da duoc cac phieu cap nhat.
$stmt = $pdo->prepare('SELECT s.id, s.name, s.phone, s.debt FROM suppliers s WHERE s.tenant_id = ? AND s.debt > 0 ORDER BY s.debt DESC');
$stmt->execute([$tenantId]);
$phaiTra = $stmt->fetchAll();

// Phieu nhap con no NCC co ghi han tra (xep theo han, qua han len dau)
canDoiPhieuNhapCu($pdo, $tenantId);
$phieuCoHan = layPhieuNhapDenHan($pdo, $tenantId, 0, 3650, 200);

$tenCuaHang = getSetting('store_name', '');
$trang = min(trangHienTai(), max(1, (int) ceil(count($phaiThu) / TRANG_MAC_DINH_SO_DONG)));
$tongThu = array_sum(array_map(static fn($r) => (float) $r['debt'], $phaiThu));
$nccTraLai = $pdo->prepare('SELECT id, name, phone, -debt AS so FROM suppliers WHERE tenant_id = ? AND debt < 0 ORDER BY debt');   // tra hang vuot so no
$nccTraLai->execute([$tenantId]);
$nccTraLai = $nccTraLai->fetchAll();
$tongTra = array_sum(array_map(static fn($r) => (float) $r['debt'], $phaiTra));
$tuoi = static fn(?string $ts): string => $ts ? (string) max(0, (int) floor((time() - strtotime($ts)) / 86400)) : '';

if (isset($_GET['export'])) {
    $rows = [
        ['BÁO CÁO CÔNG NỢ', date('d/m/Y H:i'), '', '', ''],
        ['Lưu ý: số liệu tham khảo từ dữ liệu bạn nhập, không thay thế tư vấn của kế toán/cơ quan thuế.', '', '', '', ''],
        ['Cửa hàng', getSetting('store_name', 'Cửa hàng'), '', '', ''],
        ['', '', '', '', ''],
        ['PHẢI THU TỪ KHÁCH HÀNG', '', '', '', ''],
        ['Khách hàng', 'Số điện thoại', 'Còn nợ', 'Nợ từ ngày', 'Số ngày nợ'],
    ];
    foreach ($phaiThu as $r) {
        $rows[] = [$r['name'], (string) $r['phone'], (string) round((float) $r['debt']),
            $r['dau_tien'] ? date('d/m/Y', strtotime($r['dau_tien'])) : '', $tuoi($r['dau_tien'])];
    }
    $rows[] = ['Tổng phải thu', '', (string) round($tongThu), '', ''];
    $rows[] = ['', '', '', '', ''];
    $rows[] = ['PHẢI TRẢ NHÀ CUNG CẤP', '', '', '', ''];
    $rows[] = ['Nhà cung cấp', 'Số điện thoại', 'Còn nợ', '', ''];
    foreach ($phaiTra as $r) {
        $rows[] = [$r['name'], (string) $r['phone'], (string) round((float) $r['debt']), '', ''];
    }
    $rows[] = ['Tổng phải trả', '', (string) round($tongTra), '', ''];
    foreach ($nccTraLai as $i => $r) {
        if (!$i) array_push($rows, ['', '', '', '', ''], ['NHÀ CUNG CẤP PHẢI TRẢ LẠI TIỀN HÀNG', '', '', '', ''], ['Nhà cung cấp', 'Số điện thoại', 'Số tiền', '', '']);
        $rows[] = [$r['name'], (string) $r['phone'], (string) round((float) $r['so']), '', ''];
    }
    $rows[] = ['', '', '', '', ''];
    $rows[] = ['Chênh lệch (phải thu - phải trả)', '', (string) round($tongThu - $tongTra), '', ''];
    logActivity('EXPORT_DEBT_REPORT', 'thu=' . count($phaiThu) . ' tra=' . count($phaiTra));
    downloadXlsx($rows, 'cong_no_' . date('Ymd') . '.xlsx');
    exit;
}

require_once __DIR__ . '/inc_header.php';
?>

<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
  <h1 style="font-size:24px;font-weight:600;margin:0;">Công nợ phải thu / phải trả</h1>
  <a class="btn btn-secondary" href="?export=1">⬇ Xuất Excel</a>
</div>
<p class="muted" style="font-size:13px;margin:0 0 16px;max-width:760px;">
  Tiền khách trả trừ vào đơn cũ nhất trước; bấm tên khách hoặc nhà cung cấp để xem từng đơn, từng phiếu nhập.
  Nút "Sao chép tin nhắc" soạn sẵn lời nhắc để bạn dán vào Zalo, SMS; phần mềm không tự gửi tin.
</p>

<div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:20px;">
  <div class="card" style="min-width:200px;"><div class="muted" style="font-size:12px;">Phải thu từ khách</div><div style="font-size:22px;font-weight:700;color:#059669;"><?= money($tongThu) ?></div><div class="muted" style="font-size:12px;"><?= count($phaiThu) ?> khách đang nợ</div></div>
  <div class="card" style="min-width:200px;"><div class="muted" style="font-size:12px;">Phải trả nhà cung cấp</div><div style="font-size:22px;font-weight:700;color:#dc2626;"><?= money($tongTra) ?></div><div class="muted" style="font-size:12px;"><?= count($phaiTra) ?> nhà cung cấp</div></div>
  <div class="card" style="min-width:200px;"><div class="muted" style="font-size:12px;">Chênh lệch</div><div style="font-size:22px;font-weight:700;"><?= money($tongThu - $tongTra) ?></div><div class="muted" style="font-size:12px;">phải thu − phải trả</div></div>
</div>

<?php $oChiNhanh = oChiNhanhGhiPhieu($currentUser, 'Tiền thu, trả ghi vào sổ quỹ chi nhánh', 0, 'field'); if ($oChiNhanh): ?><div style="max-width:320px;"><?= $oChiNhanh ?></div><?php endif; ?>
<?php if ($msg): ?><div class="alert alert-<?= $msg[0] === 'ok' ? 'success' : 'error' ?>"><?= $msg[1] ?></div><?php endif; ?>
<?php $anChiNhanh = str_contains($oChiNhanh, '<select') ? '<input type="hidden" name="branch_id" class="chi-nhanh-ghi" value="' . (chiNhanhGhiPhieu($currentUser) ?: '') . '">' : ''; ?>
<h2 style="font-size:16px;margin:0 0 8px;">Khách hàng còn nợ</h2>
<div class="card" style="padding:0;overflow-x:auto;">
  <table class="xep-dt">
    <thead><tr><th>Khách hàng</th><th>SĐT</th><th class="text-right">Còn nợ</th><th>Nợ từ</th><th class="text-right">Số ngày</th><th>Thu nợ</th><th>Nhắc nợ</th></tr></thead>
    <tbody>
      <?php if (!$phaiThu): ?><tr><td colspan="7" class="text-center muted" style="padding:20px;">Không có khách nào đang nợ.</td></tr><?php endif; ?>
      <?php foreach (array_slice($phaiThu, ($trang - 1) * TRANG_MAC_DINH_SO_DONG, TRANG_MAC_DINH_SO_DONG) as $r): ?>
        <?php $ngay = (int) $tuoi($r['dau_tien']);
          $tin = 'Chào ' . $r['name'] . ', ' . ($tenCuaHang ? $tenCuaHang . ' xin ' : '') . 'nhắc bạn hiện còn khoản công nợ ' . money((float) $r['debt']) . 'đ tại cửa hàng. Bạn sắp xếp thanh toán giúp mình nhé, cảm ơn bạn!'; ?>
        <tr>
          <td class="xep-ten"><a href="customer_view.php?id=<?= (int) $r['id'] ?>"><?= e($r['name']) ?></a></td>
          <td><?= e((string) $r['phone']) ?></td>
          <td class="text-right"><b><?= money($r['debt']) ?></b></td>
          <td class="muted"><?= $r['dau_tien'] ? e(date('d/m/Y', strtotime($r['dau_tien']))) : '—' ?></td>
          <td class="text-right" style="<?= $ngay >= 30 ? 'color:#dc2626;font-weight:600;' : '' ?>"><?= $r['dau_tien'] ? $ngay : '—' ?></td>
          <td>
            <form method="post" style="display:flex;gap:4px;align-items:center;" onsubmit="return confirm('Ghi nhận thu nợ khách này?');">
              <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="thu"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><?= $anChiNhanh ?>
              <input type="number" name="amount" min="1" max="<?= (float) $r['debt'] ?>" value="<?= (float) $r['debt'] ?>" required style="width:110px;padding:4px 6px;border:1px solid #cbd5e1;border-radius:6px;">
              <select name="method" style="padding:4px;border:1px solid #cbd5e1;border-radius:6px;font-size:12px;width:auto;"><option value="CASH">Tiền mặt</option><option value="BANK_TRANSFER">Chuyển khoản</option></select>
              <button type="submit" class="btn" style="padding:4px 10px;font-size:13px;">Thu</button>
            </form>
          </td>
          <td><button type="button" class="btn btn-secondary copy-btn" style="padding:4px 10px;font-size:12px;white-space:nowrap;" data-tin="<?= e($tin) ?>">Sao chép tin nhắc</button></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php if (count($phaiThu) > TRANG_MAC_DINH_SO_DONG) veKhoiPhanTrang(count($phaiThu), $trang); ?>

<h2 style="font-size:16px;margin:24px 0 4px;">Nhà cung cấp cửa hàng còn nợ</h2>
<p class="muted" style="font-size:13px;margin:0 0 8px;">Mỗi lần trả từ 5 triệu đồng nên chuyển khoản: trả tiền mặt thì khoản đó không được tính là chi phí khi nộp thuế theo thu nhập.</p>
<div class="card" style="padding:0;overflow-x:auto;">
  <table class="xep-dt">
    <thead><tr><th>Nhà cung cấp</th><th>SĐT</th><th class="text-right">Còn nợ</th><th>Trả nợ</th></tr></thead>
    <tbody>
      <?php if (!$phaiTra): ?><tr><td colspan="4" class="text-center muted" style="padding:20px;">Không còn nợ nhà cung cấp nào.</td></tr><?php endif; ?>
      <?php foreach ($phaiTra as $r): ?>
        <tr>
          <td class="xep-ten"><a href="supplier_view.php?id=<?= (int) $r['id'] ?>"><?= e($r['name']) ?></a></td>
          <td><?= e((string) $r['phone']) ?></td>
          <td class="text-right"><b><?= money($r['debt']) ?></b></td>
          <td>
            <form method="post" style="display:flex;gap:4px;align-items:center;" onsubmit="return confirm('Ghi nhận trả nợ nhà cung cấp này?');">
              <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="tra"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><?= $anChiNhanh ?>
              <input type="number" name="amount" min="1" max="<?= (float) $r['debt'] ?>" value="<?= (float) $r['debt'] ?>" required style="width:110px;padding:4px 6px;border:1px solid #cbd5e1;border-radius:6px;">
              <select name="method" style="padding:4px;border:1px solid #cbd5e1;border-radius:6px;font-size:12px;width:auto;"><option value="CASH">Tiền mặt</option><option value="BANK_TRANSFER">Chuyển khoản</option></select>
              <button type="submit" class="btn" style="padding:4px 10px;font-size:13px;">Trả</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php if ($nccTraLai): ?>
<p style="font-size:14px;margin:12px 0 0;">Nhà cung cấp còn phải trả lại tiền hàng cho cửa hàng: <?php foreach ($nccTraLai as $i => $r): ?><?= $i ? ', ' : '' ?><a href="supplier_view.php?id=<?= (int) $r['id'] ?>#nhan-lai"><?= e($r['name']) ?></a> <b><?= money($r['so']) ?></b><?php endforeach; ?>.</p>
<?php endif; ?>

<h2 style="font-size:16px;margin:24px 0 8px;">Hạn trả tiền nhà cung cấp</h2>
<div class="card" style="padding:0;overflow-x:auto;">
  <table class="xep-dt">
    <thead><tr><th>Nhà cung cấp</th><th>Phiếu nhập</th><th>Hạn trả</th><th class="text-right">Còn nợ</th><th>Tình trạng</th></tr></thead>
    <tbody>
      <?php if (!$phieuCoHan): ?><tr><td colspan="5" class="text-center muted" style="padding:20px;">Chưa có phiếu nhập nào còn nợ kèm hạn trả. Khi lập phiếu nhập có nợ, nhập "Hạn trả tiền NCC" để được nhắc.</td></tr><?php endif; ?>
      <?php foreach ($phieuCoHan as $r):
        $conNgay = (int) floor((strtotime($r['due_date']) - strtotime('today')) / 86400); ?>
        <tr>
          <td class="xep-ten"><?= $r['supplier_id'] ? '<a href="supplier_view.php?id=' . (int) $r['supplier_id'] . '">' . e($r['supplier_name']) . '</a>' : '—' ?></td>
          <td><a href="stock_receipt_view.php?id=<?= (int) $r['id'] ?>" style="font-family:monospace;"><?= e($r['code']) ?></a></td>
          <td><?= e(date('d/m/Y', strtotime($r['due_date']))) ?></td>
          <td class="text-right"><b><?= money($r['con_no']) ?></b></td>
          <td><?php if ($conNgay < 0): ?><span class="badge badge-red">Quá hạn <?= -$conNgay ?> ngày</span>
              <?php elseif ($conNgay <= 7): ?><span class="badge badge-red">Còn <?= $conNgay ?> ngày</span>
              <?php else: ?><span class="muted">Còn <?= $conNgay ?> ngày</span><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<p class="muted" style="font-size:12px;margin:14px 0 0;max-width:820px;">⚖️ Số liệu trên trang này được tính từ dữ liệu bạn nhập theo cách tính mặc định của phần mềm, chỉ mang tính <b>tham khảo</b> và không thay thế tư vấn của kế toán/cơ quan thuế. Xem <a href="dieu_khoan.php" target="_blank" rel="noopener">Điều khoản sử dụng</a>.</p>
<script>
document.querySelector('select#o-chi-nhanh')?.addEventListener('change', e => document.querySelectorAll('.chi-nhanh-ghi').forEach(o => { o.value = e.target.value; }));
document.querySelectorAll('.copy-btn').forEach(btn => {
  btn.addEventListener('click', () => {
    navigator.clipboard.writeText(btn.dataset.tin).then(() => {
      const old = btn.textContent;
      btn.textContent = 'Đã sao chép ✓';
      setTimeout(() => { btn.textContent = old; }, 1500);
    });
  });
});
</script>
<?php require_once __DIR__ . '/inc_footer.php'; ?>
