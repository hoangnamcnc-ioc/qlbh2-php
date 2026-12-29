<?php
/**
 * Ke toan va Thue: uoc tinh thue ho kinh doanh theo nganh nghe, so sanh hai cach nop TNCN, chon cach nop, dat nganh nghe cho nhom hang,
 * lich han khai nop va loi sang tung so ke toan (so_ke_toan.php). Moi con so lay tu inc_so_ke_toan.php, cung nguon voi so va to khai.
 *
 * Can cu: ND 68/2026/ND-CP (sua boi ND 141/2026: nguong 1 ty), Luat GTGT 48/2024/QH15 Dieu 12, Luat TNCN 109/2025/QH15 Dieu 7,
 * TT 152/2025/TT-BTC (so ke toan), ND 398/2026/ND-CP (giam 30% TNCN nam 2026, 2027), ND 174/2025/ND-CP (giam 20% muc ty le GTGT den 31/12/2026).
 */
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
require_once __DIR__ . '/inc_so_ke_toan.php';
require_once __DIR__ . '/inc_xlsx.php';
requireRole('ADMIN', 'MANAGER');

$pdo = db();
$tenantId = currentTenantId();
$nam = preg_match('/^20\d{2}$/', (string) ($_GET['nam'] ?? '')) ? (int) $_GET['nam'] : (int) date('Y');
$dsNganh = nhomNganhThue();

$st = $pdo->prepare('SELECT id, name, parent_id FROM categories WHERE tenant_id = ? ORDER BY name');
$st->execute([$tenantId]);
$nhomHang = array_column($st->fetchAll(), null, 'id');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'tax_done') {   // danh dau da nop to khai / thong bao doanh thu: chi de nhac viec, khong gui gi cho co quan thue
        $k = (string) ($_POST['k'] ?? '');
        if (preg_match('/^\d{4}(Q[1-4]|N|QT)$/', $k)) {
            setSetting('tax_done_' . $k, !empty($_POST['done']) ? date('Y-m-d') : '');
            $viec = ['N' => 'thông báo doanh thu năm ', 'QT' => 'quyết toán năm '][substr($k, 4)] ?? 'quý ' . substr($k, 5) . '/';
            logActivity('TAX_DONE', $viec . substr($k, 0, 4) . (!empty($_POST['done']) ? ': đã nộp' : ': bỏ đánh dấu đã nộp'));
        }
        redirect("accounting.php?nam=$nam#han-nop");
    }
    if ($action === 'nganh') {
        $dat = [];
        foreach ((array) ($_POST['nganh'] ?? []) as $id => $ma) {
            if (isset($nhomHang[(int) $id]) && is_string($ma) && isset($dsNganh[$ma])) $dat[(int) $id] = $ma;
        }
        $them = (int) ($_POST['them_nhom'] ?? 0);
        if (isset($nhomHang[$them], $dsNganh[$_POST['them_nganh'] ?? ''])) $dat[$them] = $_POST['them_nganh'];
        setSetting('tax_line_cats', $dat ? json_encode($dat) : '');
        if (isset($dsNganh[$_POST['dich_vu'] ?? ''])) setSetting('tax_line_service', $_POST['dich_vu']);
        $tenNganh = static fn($ma): string => mb_strimwidth($dsNganh[$ma]['ten'] ?? '', 0, 60, '…');
        logActivity('TAX_LINE', 'dịch vụ: ' . $tenNganh($_POST['dich_vu'] ?? '') . implode('', array_map(static fn($id, $ma) => '; nhóm ' . $nhomHang[$id]['name'] . ': ' . $tenNganh($ma), array_keys($dat), $dat)));
        redirect("accounting.php?nam=$nam&luu=1#nganh-nghe");
    }
    if ($action === 'giam_gtgt') {   // cua hang lap hoa don co ghi giam 20% muc ty le GTGT: bat / tat, danh dau nhom hang khong duoc giam
        $khong = array_values(array_intersect(array_map('intval', array_filter((array) ($_POST['khong_giam'] ?? []), 'is_scalar')), array_keys($nhomHang)));
        setSetting('tax_vat_giam', !empty($_POST['giam']) ? '1' : '0');
        setSetting('tax_vat_khong_giam', json_encode($khong));
        logActivity('TAX_VAT_CUT', (!empty($_POST['giam']) ? 'bật' : 'tắt') . ($khong ? ', nhóm hàng không giảm: ' . implode(', ', array_map(static fn($id) => $nhomHang[$id]['name'], $khong)) : ''));
        redirect("accounting.php?nam=$nam&luu=giam#giam-gtgt");
    }
}

// Cach nop TNCN khi da vuot nguong (chi ho kinh doanh tu chon): 2 = theo % doanh thu (so S2a), 3 = theo thu nhap (so S2b, S2c, S2d, S2e)
if (in_array($_GET['nhom'] ?? '', ['2', '3'], true) && $_GET['nhom'] !== getSetting('accounting_tax_group', '')) {
    setSetting('accounting_tax_group', $_GET['nhom']);
    logActivity('TAX_GROUP', $_GET['nhom'] === '3' ? 'theo thu nhập' : 'theo % doanh thu');
}
$nhomThue = getSetting('accounting_tax_group', '2') === '3' ? '3' : '2';

$thangNganh = doanhThuThangNganh($pdo, $tenantId, $nam);
$byMonth = array_map('array_sum', $thangNganh);
$tongDoanhThuNam = array_sum($byMonth);
$vuotNguong = $tongDoanhThuNam > THUE_NGUONG;
$namTruocVuot = array_sum(array_map('array_sum', doanhThuThangNganh($pdo, $tenantId, $nam - 1))) > THUE_NGUONG;
$tyLe = thueTyLeCaNam($thangNganh, true, doanhThuGiamThang($pdo, $tenantId, $nam));
$tongTL = $tyLe['nam']['tong'];
$cp = tongHopChiPhiNam($pdo, $tenantId, (string) $nam);
$thuNhapNam = max(0.0, $tongDoanhThuNam - $cp['tong']);
$suatThuNhap = thueSuatTncnThuNhap($tongDoanhThuNam);
$tncnThuNhap = $vuotNguong ? round($thuNhapNam * $suatThuNhap) : 0.0;
$giam = mucGiamTncn($nam, $tongDoanhThuNam);
$tong2 = $tongTL['gtgt'] + $tongTL['tncn'] - round($tongTL['tncn'] * $giam);
$tong3 = $tongTL['gtgt'] + $tncnThuNhap - round($tncnThuNhap * $giam);
$cauHinh = cauHinhNganhThue($pdo, $tenantId);
$coGiamGtgt = "$nam-12-31" >= GTGT_GIAM_TU && "$nam-01-01" <= GTGT_GIAM_DEN;   // nam dang xem co ngay nao trong thoi gian duoc giam GTGT

if (isset($_GET['export'])) {
    $x = [['ƯỚC TÍNH THUẾ HỘ KINH DOANH NĂM ' . $nam], ['Số liệu tham khảo tính từ dữ liệu bạn nhập, không thay thế tư vấn của kế toán hoặc cơ quan thuế.'],
        ['Hộ kinh doanh', getSetting('store_name', 'Cửa hàng')], ['Mã số thuế', getSetting('store_tax_code', '')], [''],
        ['Tháng', ...array_map(static fn($n) => $n['ma'] . ' ' . $n['ten'], array_values($dsNganh)), 'Cộng doanh thu']];
    foreach ($thangNganh as $m => $v) $x[] = ['Tháng ' . $m . '/' . $nam, ...array_map(static fn($y) => (string) round($y), array_values($v)), (string) round(array_sum($v))];
    $x[] = ['Cả năm', ...array_map(static fn($ma) => (string) round($tyLe['nam']['nhom'][$ma]['doanh_thu']), array_keys($dsNganh)), (string) round($tongDoanhThuNam)];
    array_push($x, [''], ['Nhóm ngành nghề', 'Doanh thu chịu thuế', 'Thuế GTGT được giảm 20%', 'Thuế GTGT phải nộp', 'Doanh thu được trừ', 'Thuế TNCN theo tỷ lệ']);
    foreach ($tyLe['nam']['nhom'] as $ma => $n) $x[] = [$dsNganh[$ma]['ma'] . ' ' . $dsNganh[$ma]['ten'], ...array_map(static fn($k) => (string) round($n[$k]), ['chiu', 'gtgt_giam', 'gtgt', 'tru', 'tncn'])];
    $x[] = ['Cộng', ...array_map(static fn($k) => (string) round($tongTL[$k]), ['chiu', 'gtgt_giam', 'gtgt', 'tru', 'tncn'])];
    array_push($x, [''], ['TNCN theo thu nhập'], ['Doanh thu', (string) round($tongDoanhThuNam)]);
    foreach (MUC_CHI_PHI as $ma => $ten) $x[] = [($ma === 'dd' ? 'đ' : $ma) . ') ' . $ten, (string) round($cp['muc'][$ma])];
    array_push($x, ['Thu nhập tính thuế', (string) round($thuNhapNam)], ['Thuế TNCN theo thu nhập (' . phanTramThue($suatThuNhap) . ')', (string) $tncnThuNhap]);
    if ($giam > 0) $x[] = ['TNCN được giảm 30% (NĐ 398/2026/NĐ-CP): theo tỷ lệ / theo thu nhập', (string) round($tongTL['tncn'] * $giam), (string) round($tncnThuNhap * $giam)];
    logActivity('EXPORT_ACCOUNTING', "nam=$nam");
    downloadXlsx($x, 'uoc_tinh_thue_' . $nam . '.xlsx');
    exit;
}

$lichHan = array_merge(viecThueConLaiCuaNam($pdo, $tenantId, $nam - 1), lichHanThue($nam, $tongDoanhThuNam, $tyLe['quy_dau'], $nhomThue));   // to khai quy 4, quyet toan nam truoc den han trong nam nay
$chuaDatGiam = getSetting('tax_vat_khong_giam', '') === '';   // chua luu lan nao: danh dau san cac nhom hang co ten thuong khong duoc giam
$canLap = !$vuotNguong && !$namTruocVuot ? ['S1a'] : ($nhomThue === '3' ? ['S2b', 'S2c', 'S2d', 'S2e'] : ['S2a']);
$dem = $pdo->prepare("SELECT SUM(product_type = 'SERVICE' AND is_active = 1) AS dich_vu, (SELECT COUNT(DISTINCT r.product_id) FROM product_recipes r WHERE r.tenant_id = ?) AS tu_lam FROM products WHERE tenant_id = ?");
$dem->execute([$tenantId, $tenantId]);
$dem = $dem->fetch();
$chonNganh = static function (string $ten, string $dang, string $dau = '') use ($dsNganh): string {
    $h = '<select class="input" name="' . e($ten) . '" style="min-width:0;">' . $dau;
    foreach ($dsNganh as $ma => $n) $h .= '<option value="' . $ma . '"' . ($ma === $dang ? ' selected' : '') . '>' . e(mb_strimwidth($n['ten'], 0, 60, '…') . ' (' . phanTramThue($n['gtgt']) . ' + ' . phanTramThue($n['tncn']) . ')') . '</option>';
    return $h . '</select>';
};

require_once __DIR__ . '/inc_header.php';
?>

<?= thanhTabThue() ?>
<h1 style="font-size:24px;font-weight:600;margin:0 0 6px;">Kế toán và Thuế</h1>
<p class="muted" style="font-size:13.5px;margin:0 0 16px;max-width:860px;">Ước tính thuế, hạn phải khai nộp và sổ sách của hộ kinh doanh, tính từ đơn hàng, phiếu nhập và sổ quỹ đã ghi.</p>

<div class="card" style="margin-bottom:24px;">
  <div style="display:flex;flex-wrap:wrap;gap:10px;justify-content:space-between;align-items:end;margin-bottom:14px;">
    <h2 style="font-size:15px;font-weight:600;margin:0;">Ước tính thuế hộ kinh doanh</h2>
    <form method="get" style="display:flex;gap:8px;align-items:end;">
      <label style="font-size:12px;">Năm<br><input type="number" name="nam" value="<?= $nam ?>" min="2020" max="2099" class="input" style="width:100px;"></label>
      <button type="submit" class="btn btn-secondary">Xem</button>
      <a class="btn btn-secondary" href="?export=1&amp;nam=<?= $nam ?>">Xuất Excel</a>
    </form>
  </div>

  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-bottom:16px;">
    <div class="card">
      <div class="muted" style="font-size:11px;text-transform:uppercase;margin-bottom:4px;">Doanh thu năm <?= $nam ?></div>
      <div style="font-size:18px;font-weight:700;"><?= money($tongDoanhThuNam) ?></div>
    </div>
    <div class="card">
      <div class="muted" style="font-size:11px;text-transform:uppercase;margin-bottom:4px;">Mức không phải nộp thuế</div>
      <div style="font-size:18px;font-weight:700;"><?= money(THUE_NGUONG) ?></div>
    </div>
    <div class="card">
      <div class="muted" style="font-size:11px;text-transform:uppercase;margin-bottom:4px;">Trạng thái</div>
      <div style="font-size:16px;font-weight:700;<?= $vuotNguong ? 'color:#dc2626;' : 'color:#059669;' ?>">
        <?= $vuotNguong ? 'Phải nộp thuế từ quý ' . (int) $tyLe['quy_dau'] : 'Chưa phải nộp thuế' ?>
      </div>
    </div>
    <div class="card">
      <div class="muted" style="font-size:11px;text-transform:uppercase;margin-bottom:4px;">Thuế ước tính cả năm</div>
      <div style="font-size:18px;font-weight:700;color:#2563eb;"><?= money($vuotNguong ? ($nhomThue === '3' ? $tong3 : $tong2) : 0) ?></div>
    </div>
  </div>

  <?php if ($vuotNguong): ?>
    <div style="overflow-x:auto;">
    <table style="min-width:620px;">
      <thead><tr><th>Ngành nghề</th><th class="text-right">Doanh thu</th><th class="text-right">Thuế GTGT</th><th class="text-right">Doanh thu tính TNCN</th><th class="text-right">Thuế TNCN</th></tr></thead>
      <tbody>
        <?php foreach ($tyLe['nam']['nhom'] as $ma => $n): if ($n['doanh_thu'] == 0.0 && $n['chiu'] <= 0) continue; ?>
          <tr><td><?= e($dsNganh[$ma]['ten']) ?></td><td class="text-right"><?= money($n['doanh_thu']) ?></td>
            <td class="text-right"><?= money($n['gtgt']) ?><div class="muted" style="font-size:12px;"><?= phanTramThue($dsNganh[$ma]['gtgt']) ?><?= $n['gtgt_giam'] > 0 ? ', đã giảm ' . money($n['gtgt_giam']) : '' ?></div></td>
            <td class="text-right"><?= money($n['chiu'] - $n['tru']) ?><?php if ($n['tru'] > 0): ?><div class="muted" style="font-size:12px;">đã trừ <?= money($n['tru']) ?></div><?php endif; ?></td>
            <td class="text-right"><?= money($n['tncn']) ?><div class="muted" style="font-size:12px;"><?= phanTramThue($dsNganh[$ma]['tncn']) ?></div></td></tr>
        <?php endforeach; ?>
        <tr style="font-weight:700;"><td>Cộng</td><td class="text-right"><?= money($tongTL['doanh_thu']) ?></td><td class="text-right"><?= money($tongTL['gtgt']) ?></td><td class="text-right"><?= money($tongTL['chiu'] - $tongTL['tru']) ?></td><td class="text-right"><?= money($tongTL['tncn']) ?></td></tr>
        <?php if ($giam > 0): ?><tr><td colspan="4">Giảm 30% thuế TNCN năm 2026, 2027 (doanh thu không quá 10 tỷ, NĐ 398/2026/NĐ-CP)</td><td class="text-right">− <?= money(round($tongTL['tncn'] * $giam)) ?></td></tr><?php endif; ?>
        <tr style="font-weight:700;"><td colspan="4">Tổng thuế ước tính, nộp theo tỷ lệ % trên doanh thu</td><td class="text-right" style="color:#2563eb;"><?= money($tong2) ?></td></tr>
      </tbody>
    </table>
    </div>
    <?php if ($coGiamGtgt && !$cauHinh['giam_gtgt']): ?>
      <p style="font-size:13.5px;margin:12px 0 0;">Chưa tính khoản giảm 20% thuế GTGT áp dụng đến hết 31/12/2026. Nếu hóa đơn bán hàng của bạn có ghi giảm, hãy <a href="#giam-gtgt">bật ở khung bên dưới</a>.</p>
    <?php endif; ?>
    <?php if ($tongDoanhThuNam > THUE_MUC_THU_NHAP): ?>
      <div class="alert alert-warning" style="margin:14px 0 0;">Doanh thu năm <?= $nam ?> đã vượt <?= money(THUE_MUC_THU_NHAP) ?>. Nếu đang nộp TNCN theo % doanh thu thì <b>từ năm <?= $nam + 1 ?></b> phải chuyển sang nộp theo thu nhập (NĐ 68/2026 Điều 4 khoản 5): mở sổ S2b, S2c, S2d, S2e và kiểm kê hàng tồn ngày 31/12/<?= $nam ?> để có số dư đầu năm.</div>
    <?php endif; ?>
  <?php else: ?>
    <p style="font-size:13.5px;margin:0;">Doanh thu năm từ 1 tỷ đồng trở xuống không phải nộp thuế GTGT và TNCN; chỉ cần <a href="to_khai_thue.php?mau=01tkn&amp;nam=<?= $nam ?>">thông báo doanh thu năm</a> trước 31/01/<?= $nam + 1 ?>.</p>
  <?php endif; ?>

  <details style="margin-top:14px;">
    <summary style="cursor:pointer;font-size:13.5px;font-weight:600;">Doanh thu từng tháng</summary>
    <table class="bang-gon" style="margin-top:8px;max-width:420px;">
      <thead><tr><th>Tháng</th><th class="text-right">Doanh thu</th></tr></thead>
      <tbody>
        <?php foreach ($byMonth as $m => $v): ?><tr><td><?= $m ?>/<?= $nam ?></td><td class="text-right"><?= money($v) ?></td></tr><?php endforeach; ?>
      </tbody>
    </table>
  </details>
</div>

<?php if ($vuotNguong || $namTruocVuot): ?>
<div class="card" id="cach-nop" style="margin-bottom:24px;">
  <h2 style="font-size:15px;font-weight:600;margin:0 0 8px;">Cách nộp thuế TNCN đang chọn</h2>
  <p class="muted" style="font-size:13px;margin:0 0 12px;max-width:860px;">Chọn đúng cách đã đăng ký với cơ quan thuế: tờ khai và sổ phải lập đi theo cách này. Đã chọn thì giữ ổn định 2 năm liên tục. Doanh thu năm trên 3 tỷ đồng bắt buộc nộp theo thu nhập từ năm sau.</p>
  <form method="get" style="display:flex;gap:10px 20px;flex-wrap:wrap;margin-bottom:14px;">
    <input type="hidden" name="nam" value="<?= $nam ?>">
    <label style="display:flex;align-items:center;gap:6px;font-size:13.5px;font-weight:normal;"><input type="radio" name="nhom" value="2" <?= $nhomThue === '2' ? 'checked' : '' ?> onchange="this.form.submit()"> Theo tỷ lệ % trên doanh thu (sổ S2a)</label>
    <label style="display:flex;align-items:center;gap:6px;font-size:13.5px;font-weight:normal;"><input type="radio" name="nhom" value="3" <?= $nhomThue === '3' ? 'checked' : '' ?> onchange="this.form.submit()"> Theo thu nhập: doanh thu trừ chi phí (sổ S2b, S2c, S2d, S2e)</label>
  </form>
  <?php if ($vuotNguong): ?>
  <h3 style="font-size:14px;font-weight:600;margin:0 0 6px;">Nếu nộp theo thu nhập</h3>
  <table class="bang-gon" style="max-width:680px;">
    <tbody>
      <tr><td>Doanh thu thuần năm <?= $nam ?></td><td class="text-right"><?= money($tongDoanhThuNam) ?></td></tr>
      <tr><td>Giá trị hàng xuất bán, vật tư (<a href="so_ke_toan.php?so=S2d&amp;ky=N&amp;nam=<?= $nam ?>">sổ S2d</a>)</td><td class="text-right">− <?= money($cp['muc']['a']) ?></td></tr>
      <?php foreach (['b' => 'Lương và các khoản trả cho người lao động', 'c' => 'Khấu hao tài sản', 'd' => 'Thuê mặt bằng, điện nước, vận chuyển, dịch vụ mua ngoài', 'dd' => 'Lãi vay vốn kinh doanh', 'e' => 'Chi phí khác, phân bổ chi phí trả trước'] as $k => $ten): if ($cp['muc'][$k] <= 0) continue; ?>
        <tr><td><?= e($ten) ?></td><td class="text-right">− <?= money($cp['muc'][$k]) ?></td></tr>
      <?php endforeach; ?>
      <tr><td style="font-weight:600;">Thu nhập tính thuế</td><td class="text-right" style="font-weight:600;"><?= money($thuNhapNam) ?></td></tr>
      <tr><td>Thuế TNCN (<?= phanTramThue($suatThuNhap) ?> × thu nhập)<?= $giam > 0 ? ', đã giảm 30%' : '' ?></td><td class="text-right"><?= money($tncnThuNhap - round($tncnThuNhap * $giam)) ?></td></tr>
      <tr><td>Thuế GTGT</td><td class="text-right"><?= money($tongTL['gtgt']) ?></td></tr>
      <tr><td style="font-weight:700;">Tổng thuế ước tính, nộp theo thu nhập</td><td class="text-right" style="font-weight:700;color:#2563eb;"><?= money($tong3) ?></td></tr>
    </tbody>
  </table>
  <?php if ($tongDoanhThuNam <= THUE_MUC_THU_NHAP): ?>
    <div class="alert" style="margin:14px 0 0;background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;">
      Theo % doanh thu <b><?= money($tong2) ?></b>, theo thu nhập <b><?= money($tong3) ?></b>:
      <?= $tong2 == $tong3 ? 'hai cách bằng nhau.' : ($tong2 < $tong3 ? 'nộp theo % doanh thu nhẹ hơn ' . money($tong3 - $tong2) . '.' : 'nộp theo thu nhập nhẹ hơn ' . money($tong2 - $tong3) . '.') ?>
      Chi phí chỉ được trừ khi có hóa đơn, chứng từ; hãy đối chiếu với kế toán trước khi chọn.
    </div>
  <?php endif; ?>
  <?php if ($cp['chua_phan_loai_so'] > 0): ?>
    <div class="alert" style="margin:14px 0 0;background:#fffbeb;border:1px solid #fde68a;color:#92400e;">
      Còn <b><?= (int) $cp['chua_phan_loai_so'] ?></b> khoản chi chưa phân loại (<?= money($cp['chua_phan_loai_tien']) ?>) chưa được tính là chi phí.
      <a href="chi_phi.php?from=<?= $nam ?>-01-01&amp;to=<?= $nam ?>-12-31&amp;f=todo">Phân loại ngay</a>.
    </div>
  <?php endif; ?>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="card" id="han-nop" style="margin-bottom:24px;">
  <h2 style="font-size:15px;font-weight:600;margin:0 0 8px;">Lịch hạn kê khai và nộp thuế <?= $nam ?></h2>
  <p class="muted" style="font-size:13px;margin:0 0 10px;">Nhắc theo doanh thu đã ghi. Hạn rơi vào ngày nghỉ được lùi sang ngày làm việc tiếp theo. Bấm "Đã nộp" để ghi nhớ.</p>
  <table class="bang-gon">
    <thead><tr><th>Hạn</th><th>Việc phải làm</th><th>Tình trạng</th></tr></thead>
    <tbody>
      <?php foreach ($lichHan as $h):
          $conLai = (int) floor((strtotime($h['han']) - strtotime(date('Y-m-d'))) / 86400); ?>
        <tr<?= !$h['bat_buoc'] ? ' style="opacity:.6;"' : '' ?>>
          <td style="white-space:nowrap;"><?= e(date('d/m/Y', strtotime($h['han']))) ?></td>
          <td><?= e($h['ten']) ?><?php if (!$h['bat_buoc']): ?> <span class="muted" style="font-size:12px;">(chưa phải làm: <?= e($h['ghi_chu']) ?>)</span><?php endif; ?></td>
          <td>
            <form method="post" action="accounting.php?nam=<?= $nam ?>" style="display:flex;gap:8px;align-items:center;margin:0;flex-wrap:wrap;">
              <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="tax_done"><input type="hidden" name="k" value="<?= e($h['key']) ?>">
              <?php if ($h['xong']): ?>
                <span class="badge badge-green">Đã nộp <?= e(date('d/m/Y', strtotime($h['xong']))) ?></span>
                <button class="btn btn-secondary" style="padding:3px 10px;font-size:12px;" type="submit">Bỏ đánh dấu</button>
              <?php elseif ($h['bat_buoc']): ?>
                <?php if ($conLai < 0): ?><span style="color:#dc2626;font-size:13px;">Quá hạn <?= -$conLai ?> ngày</span>
                <?php elseif ($conLai <= 30): ?><span style="color:#d97706;font-size:13px;">Còn <?= $conLai ?> ngày</span>
                <?php else: ?><span class="muted" style="font-size:13px;">Còn <?= $conLai ?> ngày</span><?php endif; ?>
                <input type="hidden" name="done" value="1"><button class="btn btn-secondary" style="padding:3px 10px;font-size:12px;white-space:nowrap;" type="submit">Đã nộp</button>
              <?php else: ?><span class="muted">—</span><?php endif; ?>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <details style="margin-top:12px;font-size:13px;"><summary style="cursor:pointer;">Trường hợp khác</summary>
    <ul class="muted" style="margin:8px 0 0;padding-left:18px;line-height:1.7;">
      <li>Mới ra kinh doanh trong 6 tháng đầu năm: thông báo doanh thu đến 30/06 trước 31/07, phần còn lại trước 31/01 năm sau.</li>
      <li>Doanh thu năm trên 50 tỷ đồng: khai theo tháng, hạn ngày 20 tháng sau.</li>
      <li>Mở thêm địa điểm, đổi tài khoản ngân hàng, tạm ngừng kinh doanh: lập <a href="to_khai_thue.php?mau=ddkd">thông báo địa điểm</a>, <a href="to_khai_thue.php?mau=bkstk">thông báo số tài khoản</a>.</li>
    </ul></details>
</div>

<div class="card" style="margin-bottom:24px;">
  <h2 style="font-size:15px;font-weight:600;margin:0 0 4px;">Sổ kế toán phải lập</h2>
  <p class="muted" style="font-size:13px;margin:0 0 12px;">Theo Thông tư 152/2025/TT-BTC. Mở sổ để xem, in ký hoặc xuất Excel.</p>
  <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:10px;">
    <?php foreach (['S1a' => 'Sổ doanh thu', 'S2a' => 'Sổ doanh thu và thuế', 'S2b' => 'Sổ doanh thu', 'S2c' => 'Sổ doanh thu, chi phí', 'S2d' => 'Sổ hàng hóa, vật liệu', 'S2e' => 'Sổ tiền mặt, ngân hàng'] as $k => $ten): $can = in_array($k, $canLap, true); ?>
      <a href="so_ke_toan.php?so=<?= $k ?>&amp;nam=<?= $nam ?>" style="display:block;padding:12px;border:1px solid <?= $can ? '#86efac' : '#e2e8f0' ?>;border-radius:8px;text-decoration:none;color:inherit;<?= $can ? 'background:#f0fdf4;' : 'opacity:.75;' ?>">
        <div style="font-weight:600;font-size:14px;"><?= e($ten) ?></div>
        <div class="muted" style="font-size:12px;margin-top:2px;">Mẫu <?= $k ?>-HKD<?= $can ? ' · <b style="color:#166534;">cần lập</b>' : '' ?></div>
      </a>
    <?php endforeach; ?>
    <a href="thue_khac.php?nam=<?= $nam ?>" style="display:block;padding:12px;border:1px solid #e2e8f0;border-radius:8px;text-decoration:none;color:inherit;opacity:.75;">
      <div style="font-weight:600;font-size:14px;">Sổ nghĩa vụ thuế khác</div><div class="muted" style="font-size:12px;margin-top:2px;">Mẫu S3a-HKD · chỉ khi có thuế nhập khẩu, tiêu thụ đặc biệt, môi trường...</div>
    </a>
  </div>
</div>

<?php if ($coGiamGtgt): ?>
<details class="card" id="giam-gtgt" style="margin-bottom:24px;"<?= ($_GET['luu'] ?? '') === 'giam' ? ' open' : '' ?>>
  <summary style="cursor:pointer;font-size:15px;font-weight:600;">Giảm 20% thuế GTGT đến hết 31/12/2026
    <span class="muted" style="font-weight:400;font-size:13px;">· <?= $cauHinh['giam_gtgt'] ? 'đang tính giảm' . ($cauHinh['khong_giam'] ? ', trừ ' . count($cauHinh['khong_giam']) . ' nhóm hàng' : '') : 'chưa bật' ?></span></summary>
  <?php if (($_GET['luu'] ?? '') === 'giam'): ?><div class="alert alert-success" style="margin-top:12px;">Đã lưu, số thuế tính lại ngay.</div><?php endif; ?>
  <p class="muted" style="font-size:13px;margin:12px 0;max-width:860px;">Hộ nộp thuế GTGT theo tỷ lệ % được giảm 20% mức tỷ lệ (hàng hóa 1% còn 0,8%) khi lập hóa đơn có ghi phần giảm, từ 01/7/2025 đến hết 31/12/2026 (Nghị định 174/2025/NĐ-CP). Ví dụ tiền hàng 3.000.000 đồng: dòng "Cộng tiền hàng hóa, dịch vụ" ghi 2.994.000 đồng kèm ghi chú "đã giảm 6.000 đồng tương ứng 20% mức tỷ lệ % để tính thuế giá trị gia tăng theo Nghị quyết số 204/2025/QH15". Nộp kèm tờ khai quý <a href="to_khai_thue.php?mau=giam20&amp;nam=<?= $nam ?>">phụ lục giảm thuế GTGT</a>.</p>
  <form method="post" action="accounting.php?nam=<?= $nam ?>" style="max-width:760px;">
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="giam_gtgt">
    <label style="display:flex;align-items:center;gap:8px;font-weight:600;margin-bottom:12px;"><input type="checkbox" name="giam" value="1"<?= $cauHinh['giam_gtgt'] ? ' checked' : '' ?>> Hóa đơn bán hàng có ghi giảm, tính giảm 20% thuế GTGT</label>
    <?php if ($nhomHang): ?>
    <fieldset style="border:1px solid var(--border,#e2e8f0);border-radius:8px;padding:10px 14px;margin:0 0 12px;">
      <legend style="font-size:13.5px;font-weight:600;padding:0 4px;">Nhóm hàng không được giảm</legend>
      <p class="muted" style="font-size:13px;margin:0 0 8px;">Rượu, bia, thuốc lá, nước giải khát có đường trên 5g/100ml (từ 2026), máy lạnh trên 24.000 đến 90.000 BTU, bài lá, vàng mã; sắt thép và sản phẩm kim loại; sim thẻ, dịch vụ viễn thông; bảo hiểm, tài chính, bất động sản; hàng chịu thuế 5% hoặc không chịu thuế. Đánh dấu nhóm cha thì các nhóm con cũng không được giảm.</p>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:6px 14px;max-height:260px;overflow-y:auto;">
        <?php foreach ($nhomHang as $id => $c): $goiY = $chuaDatGiam && preg_match('/(?<!\pL)(thuốc lá|rượu|bia|nước ngọt|nước giải khát|vàng mã|bài lá|thẻ cào|sim|sắt|thép|inox|nhôm|kim loại|vàng|bạc|bảo hiểm|phân bón|thuốc|sách)(?!\pL)/iu', $c['name']); ?>
        <label style="display:flex;align-items:center;gap:8px;font-weight:normal;font-size:13.5px;"><input type="checkbox" name="khong_giam[]" value="<?= (int) $id ?>"<?= $goiY || in_array((int) $id, $cauHinh['khong_giam'], true) ? ' checked' : '' ?>> <?= e($c['name']) ?></label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <?php endif; ?>
    <button class="btn" type="submit">Lưu</button>
  </form>
</details>
<?php endif; ?>

<details class="card" id="nganh-nghe" style="margin-bottom:24px;"<?= ($_GET['luu'] ?? '') === '1' ? ' open' : '' ?>>
  <summary style="cursor:pointer;font-size:15px;font-weight:600;">Ngành nghề tính thuế
    <span class="muted" style="font-weight:400;font-size:13px;">· hàng hóa 1% + 0,5%, dịch vụ <?= phanTramThue($dsNganh[$cauHinh['dich_vu']]['gtgt']) ?> + <?= phanTramThue($dsNganh[$cauHinh['dich_vu']]['tncn']) ?><?= $cauHinh['dat'] ? ', ' . count($cauHinh['dat']) . ' nhóm hàng đặt riêng' : '' ?></span></summary>
  <?php if (($_GET['luu'] ?? '') === '1'): ?><div class="alert alert-success" style="margin-top:12px;">Đã lưu ngành nghề, số thuế tính lại ngay.</div><?php endif; ?>
  <p class="muted" style="font-size:13px;margin:12px 0;max-width:860px;">Mỗi ngành có tỷ lệ GTGT + TNCN riêng. Hàng hóa bán lại mặc định thuộc nhóm phân phối. Nếu cửa hàng tự sản xuất, chế biến, sửa chữa có kèm vật tư, cho thuê đồ… thì đặt riêng cho nhóm hàng đó; nhóm con theo nhóm cha.</p>
  <?php if ((int) $dem['tu_lam'] > 0 && !in_array('d', $cauHinh['dat'], true)): ?><div class="alert alert-warning" style="font-size:13px;">Có <?= (int) $dem['tu_lam'] ?> mặt hàng khai công thức tự làm. Bán hàng tự sản xuất, chế biến thường thuộc nhóm "Sản xuất, vận tải, dịch vụ có gắn với hàng hóa" (3% + 1,5%): hãy đặt cho nhóm hàng của chúng nếu đúng.</div><?php endif; ?>
  <form method="post" action="accounting.php?nam=<?= $nam ?>" style="max-width:760px;">
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="nganh">
    <div class="field"><label>Hàng loại "Dịch vụ"<?= (int) $dem['dich_vu'] > 0 ? ' (' . (int) $dem['dich_vu'] . ' mặt hàng)' : '' ?></label><?= $chonNganh('dich_vu', $cauHinh['dich_vu']) ?></div>
    <?php foreach ($cauHinh['dat'] as $id => $ma): if (!isset($nhomHang[$id])) continue; ?>
      <div class="field"><label>Nhóm hàng "<?= e($nhomHang[$id]['name']) ?>"</label><?= $chonNganh("nganh[$id]", $ma, '<option value="">Bỏ đặt riêng</option>') ?></div>
    <?php endforeach; ?>
    <?php if ($nhomHang): ?>
    <div class="grid-2">
      <div class="field"><label>Đặt riêng cho nhóm hàng</label><select class="input" name="them_nhom"><option value="">Chọn nhóm hàng</option><?php foreach ($nhomHang as $id => $c): if (isset($cauHinh['dat'][$id])) continue; ?><option value="<?= (int) $id ?>"><?= e(($c['parent_id'] && isset($nhomHang[$c['parent_id']]) ? $nhomHang[$c['parent_id']]['name'] . ' › ' : '') . $c['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Ngành nghề</label><?= $chonNganh('them_nganh', 'd') ?></div>
    </div>
    <?php else: ?><p class="muted" style="font-size:13px;">Chưa có danh mục hàng nào để đặt riêng. <a href="categories.php">Tạo danh mục</a></p><?php endif; ?>
    <button class="btn" type="submit">Lưu ngành nghề</button>
  </form>
</details>

<div class="card">
  <h2 style="font-size:15px;font-weight:600;margin:0 0 8px;">Hóa đơn điện tử</h2>
  <ul style="font-size:13.5px;margin:0;padding-left:18px;line-height:1.7;">
    <li>Doanh thu năm từ 1 tỷ đồng: <b>bắt buộc</b> dùng hóa đơn điện tử, đăng ký trong 30 ngày kể từ ngày cuối kỳ tính thuế có doanh thu lũy kế đạt 1 tỷ<?= $vuotNguong ? '. <b style="color:#b45309;">Cửa hàng đã thuộc trường hợp này</b>' : '' ?>.</li>
    <li>Trên 500 triệu đến dưới 1 tỷ đồng: được chọn dùng nếu cần.</li>
    <li>Phần mềm chưa tự phát hành hóa đơn điện tử. Phát hành ở phần mềm của nhà cung cấp hóa đơn (Viettel, VNPT, MISA...) rồi ghi số vào <a href="hoa_don.php">Sổ hóa đơn</a>: số hóa đơn sẽ hiện trong sổ doanh thu.</li>
  </ul>
</div>

<p class="muted" style="font-size:12px;margin:14px 0 0;max-width:860px;">Tỷ lệ thuế theo Luật Thuế GTGT 48/2024/QH15 (Điều 12) và Luật Thuế TNCN 109/2025/QH15 (Điều 7); mức 1 tỷ đồng theo Nghị định 68/2026/NĐ-CP sửa bởi Nghị định 141/2026/NĐ-CP. Số liệu chỉ để tham khảo, không thay thế tư vấn của kế toán hoặc cơ quan thuế. Xem <a href="dieu_khoan.php" target="_blank" rel="noopener">Điều khoản sử dụng</a>.</p>
<?php require_once __DIR__ . '/inc_footer.php'; ?>
