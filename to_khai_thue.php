<?php
/**
 * To khai thue ho kinh doanh dien san tu so lieu da ghi (theo bo mau cua KT-HKD):
 *  - 01/CNKD (to khai quy, TT 50/2026/TT-BTC), 02/CNKD-TNCN-QTT (quyet toan TNCN nam, ho tinh tren thu nhap),
 *  - Mau 01 giam 30% thue TNCN theo NQ 43/2026/QH16 (ND 398/2026), mau 01 giam thue GTGT theo NQ 204/2025/QH15 (ND 174/2025), bang ke thu mua khong hoa don 02/TNDN,
 *  - 01/TB-DDKD (thong bao dia diem kinh doanh), 01/TKN-CNKD (thong bao doanh thu nam), tong hop thue nam.
 * Chi la ban doi chieu de nhap vao ung dung ke khai cua co quan thue, khong phai ban nop.
 */
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
require_once __DIR__ . '/inc_so_ke_toan.php';
require_once __DIR__ . '/inc_xlsx.php';
$currentUser = requireRole('ADMIN', 'MANAGER');

$pdo = db();
$tenantId = currentTenantId();

$mau = (string) ($_GET['mau'] ?? 'tonghop');
// Chua chon ky: mo san ky dang phai khai. Thang dau quy thi khai quy vua het; ba thang dau nam thi quyet toan, thong bao doanh thu, ton kho cua nam truoc.
$kyKhai = strtotime('first day of last month');
$namKhai = (int) (in_array($mau, ['02qtt', '01tkn', 'bkhtk'], true) ? date('Y', strtotime(date('Y-m-01') . ' -3 months')) : date('Y', $kyKhai));
if ($mau === 'giam20') $namKhai = min($namKhai, (int) substr(GTGT_GIAM_DEN, 0, 4));
$nam = (string) ($_GET['nam'] ?? $namKhai);
$nam = preg_match('/^\d{4}$/', $nam) ? (int) $nam : $namKhai;
$quy = (int) ($_GET['quy'] ?? ceil((int) date('n', $kyKhai) / 3));
if ($quy < 1 || $quy > 4) $quy = 1;
$dsMau = [
    'tonghop' => 'Tổng hợp thuế năm', '01cnkd' => '01/CNKD (quý)', '02qtt' => '02/CNKD-TNCN-QTT (quyết toán)',
    'giam20' => 'Giảm 20% GTGT (NQ 204)', 'giam43' => 'Giảm 30% TNCN (NQ 43)', '01tkn' => '01/TKN-CNKD (doanh thu năm)', 'thumua' => 'Bảng kê thu mua không hóa đơn',
    'ddkd' => '01/TB-ĐĐKD (địa điểm)', 'bkstk' => '01/BK-STK (số tài khoản)', 'bkhtk' => '01/BK-HTK (tồn kho, máy móc)',
    'sansang' => 'Sẵn sàng kê khai', 'dubao' => 'Dự báo ngưỡng doanh thu',
];
if ("$nam-12-31" < GTGT_GIAM_TU || "$nam-01-01" > GTGT_GIAM_DEN) unset($dsMau['giam20']);
if (!isset($dsMau[$mau])) $mau = 'tonghop';
$loai = ['establish' => 'Thành lập', 'change' => 'Thay đổi thông tin', 'suspend' => 'Tạm ngừng', 'resume' => 'Khôi phục trước hạn', 'close' => 'Chấm dứt'];   // mau 01/TB-DDKD
$nhomThue = getSetting('accounting_tax_group', '2') === '3' ? '3' : '2';   // 2: TNCN theo % doanh thu, 3: theo thu nhập

// Luu thong tin nguoi nop thue (dung cho dau to khai)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'info') {
    checkCsrf();
    setSetting('store_tax_code', mb_substr(post('tax_code'), 0, 20));
    setSetting('store_owner', mb_substr(post('owner'), 0, 100));
    setSetting('store_address', mb_substr(post('address'), 0, 255));
    logActivity('TAX_INFO', post('owner') . ', MST ' . post('tax_code'));
    redirect('to_khai_thue.php?mau=' . urlencode($mau) . '&nam=' . $nam . '&quy=' . $quy);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'bank') {
    checkCsrf();
    setSetting('tax_bank_accounts', mb_substr(trim((string) ($_POST['accounts'] ?? '')), 0, 2000));
    logActivity('TAX_BANK');
    redirect('to_khai_thue.php?mau=bkstk&nam=' . $nam);
}
$nnt = [
    'ten' => getSetting('store_name', ''), 'mst' => getSetting('store_tax_code', ''), 'chu' => getSetting('store_owner', ''),
    'dia_chi' => getSetting('store_address', ''), 'sdt' => getSetting('store_phone', ''),
];

/** So lieu 01/CNKD cua mot quy, lay tu thueTyLeCaNam(): tong cong va tung nhom nganh nghe. */
function tkQuy(array $caNam, int $quy): array
{
    $x = $caNam['quy'][$quy];
    $t = $x['tong'];
    return ['first' => $caNam['quy_dau'], 'liable' => $x['phai_nop'], 'total' => $t['doanh_thu'], 'exempt' => $t['mien'], 'vat' => $t['gtgt'], 'vat_giam' => $t['gtgt_giam'], 'base' => $t['chiu'], 'ded' => $t['tru'], 'pit' => $t['tncn'], 'nhom' => $x['nhom']];
}

function tkSo(float $v): string { return number_format(round($v), 0, ',', '.'); }
function tkTieuDe(array $nnt, string $ma, string $ref, string $tieuDe, string $ky): array
{
    return ['ma' => $ma, 'ref' => $ref, 'tieu_de' => $tieuDe, 'ky' => $ky, 'dau' => [
        'Người nộp thuế: ' . $nnt['chu'] . ' (hộ kinh doanh: ' . $nnt['ten'] . ')', 'Mã số thuế: ' . ($nnt['mst'] ?: '……………'),
        'Địa chỉ: ' . ($nnt['dia_chi'] ?: '……………') . ($nnt['sdt'] ? '   Điện thoại: ' . $nnt['sdt'] : ''),
    ], 'bang' => [], 'ghi_chu' => []];
}

// Doanh thu va thue lay tu inc_so_ke_toan.php, cung nguon voi so ke toan va trang uoc tinh thue
$thangNganh = doanhThuThangNganh($pdo, $tenantId, $nam);
$rev = [];
for ($k = 1; $k <= 4; $k++) $rev[$k] = array_sum(congDoanhThuThang($thangNganh, $k * 3 - 2, $k * 3));
$tongNam = array_sum($rev);
$caNam = thueTyLeCaNam($thangNganh, $nhomThue === '2', doanhThuGiamThang($pdo, $tenantId, $nam));
$first = $caNam['quy_dau'];
$theoNganh = array_column($caNam['nam']['nhom'], 'doanh_thu');
$nganhChinh = array_keys($caNam['nam']['nhom'])[array_search(max($theoNganh), $theoNganh, true)];   // nganh co doanh thu lon nhat
$form = null;
require_once __DIR__ . '/inc_to_khai_mau.php';

if ($mau === '01cnkd') {
    $form = tkMauCnkd($nnt, $nam, $quy, tkQuy($caNam, $quy), $first, $nhomThue);
} elseif ($mau === '02qtt') {
    $cp = tongHopChiPhiNam($pdo, $tenantId, (string) $nam);
    $c = $cp['muc'];
    $chi = array_sum($c);
    $thuNhap = $tongNam - $chi;
    $suat = thueSuatTncnThuNhap($tongNam);
    $pit = $thuNhap > 0 ? round($thuNhap * $suat) : 0.0;
    $tam = thueTyLeCaNam($thangNganh, false)['nam']['tong']['tncn'];
    $net = $pit - $tam;
    $phaiNop = max(0.0, $net);
    $kho = tinhSoKho($pdo, $tenantId, "$nam-01-01", "$nam-12-31")['tong'];
    $form = tkMauQtt($nnt, $nam, ['rev' => $tongNam, 'chi' => $chi, 'c' => $c, 'thu_nhap' => $thuNhap, 'suat' => $suat, 'pit' => $pit, 'tam' => $tam, 'phai_nop' => $phaiNop,
        'mien' => ($phaiNop > 0 && $phaiNop <= 50000) ? $phaiNop : 0.0, 'thua' => max(0.0, -$net), 'kho' => $kho, 'nhom' => $nhomThue, 'chua_pl_so' => $cp['chua_phan_loai_so'], 'chua_pl_tien' => $cp['chua_phan_loai_tien']]);
} elseif ($mau === 'giam43') {
    $cut = mucGiamTncn($nam, $tongNam);
    $dong = [];
    if ($nhomThue === '3') {
        $cpx = tongHopChiPhiNam($pdo, $tenantId, (string) $nam);
        $thuNhapX = max(0.0, $tongNam - $cpx['tong']);
        $pitX = $tongNam > THUE_NGUONG ? round($thuNhapX * thueSuatTncnThuNhap($tongNam)) : 0.0;
        $ky = 'Năm ' . $nam . ' (hộ tính TNCN trên thu nhập, theo tờ khai 02/CNKD-TNCN-QTT)';
        if ($pitX > 0) $dong[] = [$pitX, '', $nnt['ten'], nhomNganhThue()[$nganhChinh]['ten']];
    } else {
        $f = tkQuy($caNam, $quy);
        $ky = 'Quý ' . $quy . ' năm ' . $nam . ' (theo tờ khai 01/CNKD cùng kỳ)';
        foreach ($f['nhom'] as $k => $x) if ($x['tncn'] > 0) $dong[] = [$x['tncn'], '', 'Trụ sở kinh doanh', nhomNganhThue()[$k]['ten']];
    }
    $form = tkMauGiam($nnt, $nam, $ky, $dong, $cut, $tongNam);
} elseif ($mau === 'giam20') {
    $form = tkMauGiamGtgt($nnt, $nam, $quy, tkQuy($caNam, $quy), cauHinhNganhThue($pdo, $tenantId)['giam_gtgt']);
} elseif ($mau === '01tkn') {
    $form = tkMauTkn($nnt, $nam, $tongNam, $caNam['nam']);
} elseif ($mau === 'thumua') {
    $tu = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['tu'] ?? '') ? $_GET['tu'] : "$nam-01-01";
    $den = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['den'] ?? '') ? $_GET['den'] : "$nam-12-31";
    // Mua cua ca nhan khong co hoa don: nha cung cap chua khai ma so thue, hoac khai so can cuoc 12 so.
    $st = $pdo->prepare("SELECT r.id, r.code, r.discount_amount, COALESCE(r.invoice_date, DATE(r.created_at)) ngay, s.name sname, s.address saddr, s.phone sphone, s.tax_code,
            p.name pname, p.unit, i.quantity, i.cost_price
        FROM stock_receipts r JOIN branches b ON b.id=r.branch_id LEFT JOIN suppliers s ON s.id=r.supplier_id
        JOIN stock_receipt_items i ON i.receipt_id=r.id JOIN products p ON p.id=i.product_id
        WHERE b.tenant_id=? AND COALESCE(r.invoice_date, DATE(r.created_at)) BETWEEN ? AND ?
          AND (r.reference_no IS NULL OR r.reference_no = '') AND (s.tax_code IS NULL OR s.tax_code = '' OR CHAR_LENGTH(s.tax_code) = 12)
        ORDER BY ngay, r.id, i.id");
    $st->execute([$tenantId, $tu, $den]);
    $rows = $phieu = [];
    $tong = 0.0;
    foreach ($st->fetchAll() as $r) $phieu[$r['id']][] = $r;
    foreach ($phieu as $ds) {
        // Gia that tra nguoi ban: da tru chiet khau cua phieu, khong gom cuoc van chuyen tra ben thu ba.
        $gia = donGiaNhapKho(array_map(static fn($r) => [(float) $r['quantity'], (float) $r['cost_price']], $ds), (float) $ds[0]['discount_amount'], 0.0);
        foreach ($ds as $k => $r) {
            $tt = (float) $r['quantity'] * $gia[$k];
            $tong += $tt;
            $rows[] = [date('d/m/Y', strtotime($r['ngay'])), (string) $r['sname'], (string) $r['saddr'], (string) $r['tax_code'], (string) $r['sphone'], $r['pname'],
                soVn($r['quantity'], 3) . ' ' . $r['unit'], (int) round($gia[$k]), (int) round($tt), $r['code']];
        }
    }
    $form = tkMauThuMua($nnt, $tu, $den, $rows, $tong);
} elseif ($mau === 'ddkd') {
    $lo = isset($loai[(string) ($_GET['loai'] ?? '')]) ? $_GET['loai'] : 'establish';
    $st = $pdo->prepare('SELECT name, address, phone FROM branches WHERE tenant_id = ? ORDER BY id');
    $st->execute([$tenantId]);
    $form = tkMauDdkd($nnt, $lo, $st->fetchAll());
} elseif ($mau === 'bkstk') {
    $acc = [];
    foreach (preg_split('/\r?\n/', getSetting('tax_bank_accounts', '')) as $ln) {
        if (trim($ln) === '') continue;
        $pp = array_map('trim', explode('|', $ln)) + ['', '', ''];
        $acc[] = [$pp[0], $pp[1], $pp[2]];
    }
    $form = tkMauStk($nnt, $acc, $nnt['ten']);
} elseif ($mau === 'bkhtk') {
    $ngayTon = min("$nam-12-31", date('Y-m-d'));   // nam da qua: ton tai 31/12 nam do, tinh nguoc tu chung tu; nam nay: ton den hom nay
    $hang = [];
    foreach (tinhSoKho($pdo, $tenantId, "$nam-01-01", max("$nam-01-01", $ngayTon))['hang'] as $h) {
        if ($h['cuoi']['sl'] > 0) $hang[] = ['name' => $h['ten'], 'unit' => $h['dvt'], 'qty' => $h['cuoi']['sl'], 'value' => $h['cuoi']['gt']];
    }
    $st = $pdo->prepare('SELECT name, cost FROM fixed_assets WHERE tenant_id=? AND acquired_date <= ? AND (disposed_date IS NULL OR disposed_date > ?) ORDER BY name');
    $st->execute([$tenantId, $ngayTon, $ngayTon]);
    $tsan = [];
    foreach ($st->fetchAll() as $r) $tsan[] = ['name' => $r['name'], 'unit' => 'cái', 'qty' => 1.0, 'value' => (float) $r['cost']];
    $form = tkMauHtk($nnt, $ngayTon, $hang, $tsan);
}

// Xuat Excel
if ($form && isset($_GET['export'])) {
    logActivity('EXPORT_TOKHAI', $dsMau[$mau] . ", nam=$nam");
    downloadXlsx(tkExcelRows($form), 'to_khai_' . $mau . '_' . $nam . '.xlsx');
    exit;
}

$qs = fn(array $o = []) => 'to_khai_thue.php?' . http_build_query(array_merge(['mau' => $mau, 'nam' => $nam, 'quy' => $quy], $o));
$inMode = isset($_GET['in']);
if (!$inMode) require_once __DIR__ . '/inc_header.php';
else echo '<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>' . e($form['code'] ?? 'Tờ khai') . '</title><style>@page{size:A4 landscape;margin:10mm}.noprint{display:none}</style></head><body style="margin:0;">';
?>
<?php if (!$inMode): ?>
<?= thanhTabThue($mau) ?>
<h1 style="font-size:24px;font-weight:600;margin-bottom:6px;">Tờ khai thuế hộ kinh doanh</h1>
<p class="muted" style="font-size:13px;margin:0 0 14px;">Điền sẵn từ đơn hàng, chi phí, khấu hao đã ghi sổ để đối chiếu và nhập vào ứng dụng kê khai của cơ quan thuế. Không phải bản nộp, không thay thế tư vấn của kế toán.</p>

<form method="get" class="card" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;margin-bottom:12px;">
  <label>Mẫu<br><select name="mau" onchange="this.form.submit()"><?php foreach ($dsMau as $k => $t): ?><option value="<?= e($k) ?>"<?= $k === $mau ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select></label>
  <label>Năm<br><input class="input" type="number" name="nam" value="<?= e((string) $nam) ?>" min="2020" max="2100" style="width:90px;"></label>
  <?php if (in_array($mau, ['01cnkd', 'giam20', 'giam43'], true)): ?><label>Quý<br><select name="quy"><?php for ($k = 1; $k <= 4; $k++): ?><option value="<?= $k ?>"<?= $k === $quy ? ' selected' : '' ?>>Quý <?= $k ?></option><?php endfor; ?></select></label><?php endif; ?>
  <?php if ($mau === 'thumua'): ?><label>Từ<br><input class="input" type="date" name="tu" value="<?= e($_GET['tu'] ?? "$nam-01-01") ?>"></label><label>Đến<br><input class="input" type="date" name="den" value="<?= e($_GET['den'] ?? "$nam-12-31") ?>"></label><?php endif; ?>
  <?php if ($mau === 'ddkd'): ?><label>Loại<br><select name="loai"><?php foreach ($loai as $k => $t): ?><option value="<?= e($k) ?>"<?= $k === ($lo ?? '') ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select></label><?php endif; ?>
  <button class="btn" type="submit">Xem</button>
  <?php if ($form): ?><a class="btn" href="<?= e($qs(['export' => 1] + array_filter(['tu' => $_GET['tu'] ?? null, 'den' => $_GET['den'] ?? null, 'loai' => $_GET['loai'] ?? null]))) ?>">Xuất Excel</a>
  <a class="btn" target="_blank" href="<?= e($qs(['in' => 1] + array_filter(['tu' => $_GET['tu'] ?? null, 'den' => $_GET['den'] ?? null, 'loai' => $_GET['loai'] ?? null]))) ?>">In</a><?php endif; ?>
</form>

<details class="card" style="margin-bottom:12px;"<?= $nnt['mst'] === '' ? ' open' : '' ?>>
  <summary style="cursor:pointer;font-weight:600;">Thông tin người nộp thuế (in ở đầu tờ khai)</summary>
  <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;margin-top:10px;">
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="info">
    <label>Mã số thuế<br><input class="input" name="tax_code" value="<?= e($nnt['mst']) ?>" maxlength="20" placeholder="Số căn cước của chủ hộ"></label>
    <label>Chủ hộ kinh doanh<br><input class="input" name="owner" value="<?= e($nnt['chu']) ?>" maxlength="100"></label>
    <label style="flex:1;min-width:240px;">Địa chỉ trụ sở<br><input class="input" name="address" value="<?= e($nnt['dia_chi']) ?>" maxlength="255" style="width:100%;"></label>
    <button class="btn" type="submit" style="align-self:flex-end;">Lưu</button>
  </form>
</details>
<?php endif; ?>

<?php if ($mau === 'sansang'): ?>
  <?php
  $cpS = tongHopChiPhiNam($pdo, $tenantId, (string) $nam);
  $tonAm = (int) $pdo->query("SELECT COUNT(DISTINCT i.product_id) FROM inventory i JOIN products p ON p.id = i.product_id WHERE i.quantity < 0 AND p.product_type = 'PRODUCT' AND i.branch_id IN (" . dsChiNhanhThue($pdo, $tenantId) . ')')->fetchColumn();
  $ds = [
      ['Đã nhập mã số thuế, chủ hộ, địa chỉ ở đầu tờ khai', $nnt['mst'] !== '' && $nnt['chu'] !== '' && $nnt['dia_chi'] !== '', 'Nhập ở khung "Thông tin người nộp thuế" phía trên.'],
      ['Mọi khoản chi đã phân loại được trừ / không được trừ', $cpS['chua_phan_loai_so'] === 0, 'Còn ' . (int) $cpS['chua_phan_loai_so'] . ' khoản chưa phân loại (' . tkSo($cpS['chua_phan_loai_tien']) . ' đ). Vào trang Chi phí.'],
      ['Đã khóa sổ kỳ trước', ngayKhoaSo() !== null, 'Khóa sổ để số liệu đã kê khai không bị sửa nữa (trang Chi phí).'],
      ['Đã chọn cách tính TNCN (% doanh thu hoặc thu nhập)', $tongNam <= THUE_NGUONG || getSetting('accounting_tax_group', '') !== '', 'Chọn ở tab "Ước tính & lịch hạn", khung "Cách nộp thuế TNCN".'],
      ['Không có mặt hàng nào tồn kho âm', $tonAm === 0, 'Có ' . $tonAm . ' mặt hàng tồn âm (đã bán nhưng chưa nhập kho). Lập phiếu nhập hoặc kiểm hàng để sổ S2d đúng.'],
      ['Đã khai báo số tài khoản ngân hàng nếu doanh thu trên 1 tỷ', $tongNam <= THUE_NGUONG || trim(getSetting('tax_bank_accounts', '')) !== '', 'Lập mẫu 01/BK-STK.'],
  ];
  ?>
  <div class="card"><h2 style="font-size:15px;font-weight:600;margin:0 0 10px;">Sẵn sàng kê khai năm <?= e((string) $nam) ?></h2>
    <table class="table bang-gon" style="width:100%;max-width:760px;">
      <?php foreach ($ds as [$t, $ok, $g]): ?><tr><td style="width:36px;font-size:18px;"><?= $ok ? '✅' : '⚠️' ?></td><td><?= e($t) ?><?php if (!$ok): ?><div class="muted" style="font-size:12px;"><?= e($g) ?></div><?php endif; ?></td></tr><?php endforeach; ?>
    </table>
    <p class="muted" style="font-size:13px;margin:10px 0 0;">Xong các mục trên thì lập <a href="<?= e($qs(['mau' => '01cnkd'])) ?>">tờ khai quý 01/CNKD</a> hoặc <a href="<?= e($qs(['mau' => '01tkn'])) ?>">thông báo doanh thu năm</a>.</p>
  </div>
<?php elseif ($mau === 'dubao'): ?>
  <?php
  $thangQua = $nam === (int) date('Y') ? max(1, (int) date('n')) : 12;
  $tb = $tongNam / $thangQua;
  $moc = [THUE_NGUONG => '1 tỷ (bắt đầu nộp thuế, bắt buộc hóa đơn điện tử)', THUE_MUC_THU_NHAP => '3 tỷ (từ năm sau phải nộp TNCN theo thu nhập)'];
  $doanh30 = doanhThuThuan($pdo, $tenantId, 0, date('Y-m-d 00:00:00', strtotime('-29 days')), date('Y-m-d 23:59:59'))['doanh_thu'];
  ?>
  <div class="card"><h2 style="font-size:15px;font-weight:600;margin:0 0 10px;">Dự báo ngưỡng doanh thu năm <?= e((string) $nam) ?></h2>
    <table class="table bang-gon" style="width:100%;max-width:700px;">
      <tr><td>Doanh thu thuần đến nay</td><td style="text-align:right;"><?= tkSo($tongNam) ?></td></tr>
      <tr><td>Trung bình mỗi tháng (<?= (int) $thangQua ?> tháng)</td><td style="text-align:right;"><?= tkSo($tb) ?></td></tr>
      <tr><td>Doanh thu 30 ngày gần nhất</td><td style="text-align:right;"><?= tkSo($doanh30) ?></td></tr>
      <tr><td>Dự kiến cả năm theo nhịp hiện tại</td><td style="text-align:right;"><b><?= tkSo($tb * 12) ?></b></td></tr>
      <?php foreach ($moc as $m => $ten): $con = $m - $tongNam; ?>
        <tr><td>Mốc <?= e($ten) ?></td><td style="text-align:right;"><?= $con <= 0 ? '<b style="color:#b45309;">Đã vượt</b>' : 'Còn ' . tkSo($con) . ($doanh30 > 0 ? ' (khoảng ' . ceil($con / ($doanh30 / 30)) . ' ngày nữa)' : '') ?></td></tr>
      <?php endforeach; ?>
    </table>
    <p class="muted" style="font-size:13px;margin:10px 0 0;">Dự báo chỉ mang tính tham khảo, tính theo doanh thu 30 ngày gần nhất. Khi doanh thu lũy kế vượt 1 tỷ đồng, quý đó phải khai và nộp thuế GTGT, TNCN.</p>
  </div>
<?php elseif ($mau === 'tonghop'): ?>
  <?php
  $cpN = tongHopChiPhiNam($pdo, $tenantId, (string) $nam);
  $thuNhapN = max(0.0, $tongNam - $cpN['tong']);
  $tncnTL = thueTyLeCaNam($thangNganh, true)['nam']['tong']['tncn'];
  $suatN = thueSuatTncnThuNhap($tongNam);
  $tncnTN = $tongNam > THUE_NGUONG ? round($thuNhapN * $suatN) : 0.0;
  ?>
  <div class="card" style="margin-bottom:12px;overflow-x:auto;">
    <h2 style="font-size:15px;font-weight:600;margin:0 0 10px;">Thuế phải nộp theo quý, năm <?= e((string) $nam) ?></h2>
    <table class="table" style="width:100%;min-width:560px;">
      <thead><tr><th>Quý</th><th style="text-align:right;">Doanh thu</th><th style="text-align:right;">Doanh thu tính thuế</th><th style="text-align:right;">Thuế GTGT</th><th style="text-align:right;"><?= $nhomThue === '3' ? 'TNCN tạm nộp' : 'Thuế TNCN' ?></th><th>Tờ khai</th></tr></thead>
      <tbody>
      <?php $sv = $sp = 0.0; foreach ([1, 2, 3, 4] as $k): $f = tkQuy($caNam, $k); $sv += $f['vat']; $sp += $f['pit']; ?>
        <tr><td>Quý <?= $k ?></td><td style="text-align:right;"><?= tkSo($rev[$k]) ?></td><td style="text-align:right;"><?= tkSo($f['base']) ?></td>
          <td style="text-align:right;"><?= tkSo($f['vat']) ?></td><td style="text-align:right;"><?= tkSo($f['pit']) ?></td>
          <td><a href="<?= e($qs(['mau' => '01cnkd', 'quy' => $k])) ?>">01/CNKD quý <?= $k ?></a></td></tr>
      <?php endforeach; ?>
        <tr style="font-weight:600;"><td>Cả năm</td><td style="text-align:right;"><?= tkSo($tongNam) ?></td><td></td><td style="text-align:right;"><?= tkSo($sv) ?></td><td style="text-align:right;"><?= tkSo($sp) ?></td><td></td></tr>
      </tbody>
    </table>
    <p class="muted" style="font-size:13px;margin:10px 0 0;">
      <?php if ($first === null): ?>Doanh thu năm chưa vượt 1 tỷ đồng: chưa phải nộp thuế GTGT, TNCN; chỉ cần nộp <a href="<?= e($qs(['mau' => '01tkn'])) ?>">thông báo doanh thu năm 01/TKN-CNKD</a> trước 31/01 năm sau.
      <?php else: ?>Quý <?= (int) $first ?> là quý đầu tiên doanh thu lũy kế vượt 1 tỷ đồng, bắt đầu phải khai và nộp thuế.<?php endif; ?>
      Cách tính TNCN hiện chọn: <b><?= $nhomThue === '3' ? 'theo thu nhập (doanh thu − chi phí)' : 'theo % doanh thu' ?></b> (<a href="accounting.php?nam=<?= $nam ?>#cach-nop">đổi</a>).
      Tỷ lệ thuế lấy theo <a href="accounting.php?nam=<?= $nam ?>#nganh-nghe">ngành nghề</a> của từng mặt hàng.
      <?php if ($caNam['nam']['tong']['gtgt_giam'] > 0): ?>Thuế GTGT đã trừ <?= tkSo($caNam['nam']['tong']['gtgt_giam']) ?> đ được giảm 20%, nộp kèm <a href="<?= e($qs(['mau' => 'giam20'])) ?>">phụ lục giảm thuế GTGT</a>.<?php endif; ?>
    </p>
  </div>
  <div class="card" style="margin-bottom:12px;">
    <h2 style="font-size:15px;font-weight:600;margin:0 0 10px;">So sánh hai cách tính TNCN năm <?= e((string) $nam) ?></h2>
    <table class="bang-gon table" style="width:100%;max-width:640px;">
      <tr><td>Doanh thu thuần cả năm</td><td style="text-align:right;"><?= tkSo($tongNam) ?></td></tr>
      <tr><td>Chi phí được trừ (giá vốn, chi phí đã phân loại, khấu hao, phân bổ)</td><td style="text-align:right;"><?= tkSo($cpN['tong']) ?></td></tr>
      <tr><td>Thu nhập tính thuế</td><td style="text-align:right;"><?= tkSo($thuNhapN) ?></td></tr>
      <tr><td>TNCN theo thu nhập (thuế suất <?= rtrim(rtrim(number_format($suatN * 100, 1, ',', ''), '0'), ',') ?>%)</td><td style="text-align:right;"><b><?= tkSo($tncnTN) ?></b></td></tr>
      <tr><td>TNCN theo % doanh thu (đã trừ 1 tỷ đồng)</td><td style="text-align:right;"><b><?= tkSo($tncnTL) ?></b></td></tr>
      <?php if (mucGiamTncn($nam, $tongNam) > 0 && $tongNam > THUE_NGUONG): ?><tr><td colspan="2" class="muted" style="font-size:13px;">Cả hai cách đều được giảm tiếp 30% theo <a href="<?= e($qs(['mau' => 'giam43'])) ?>">NĐ 398/2026/NĐ-CP</a>.</td></tr><?php endif; ?>
    </table>
    <?php if ($cpN['chua_phan_loai_so'] > 0): ?><p style="color:#b45309;font-size:13px;margin:8px 0 0;">Còn <?= (int) $cpN['chua_phan_loai_so'] ?> khoản chi chưa phân loại (<?= tkSo($cpN['chua_phan_loai_tien']) ?> đ) chưa được tính vào chi phí. <a href="chi_phi.php">Phân loại ngay</a></p><?php endif; ?>
  </div>
  <div class="card"><h2 style="font-size:15px;font-weight:600;margin:0 0 8px;">Các mẫu khác</h2>
    <ul style="margin:0;padding-left:18px;line-height:1.9;">
      <?php foreach ($dsMau as $k => $t): if ($k === 'tonghop') continue; ?><li><a href="<?= e($qs(['mau' => $k])) ?>"><?= e($t) ?></a></li><?php endforeach; ?>
      <li><a href="so_ke_toan.php?nam=<?= e((string) $nam) ?>">Sổ kế toán S1a–S2e</a> · <a href="accounting.php?nam=<?= e((string) $nam) ?>">Lịch hạn nộp</a> · <a href="thue_khac.php">Sổ thuế khác S3a</a></li>
    </ul></div>
<?php elseif ($form): ?>
<?php if ($mau === 'bkstk' && !$inMode): ?>
  <form method="post" class="card" style="margin-bottom:12px;"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="bank">
    <label><b>Danh sách tài khoản</b> (mỗi dòng: Ngân hàng hoặc ví | Số tài khoản | Tên chủ tài khoản)<br>
    <textarea name="accounts" rows="4" style="width:100%;" placeholder="Vietcombank | 0123456789 | Nguyễn Văn A"><?= e(getSetting('tax_bank_accounts', '')) ?></textarea></label>
    <button class="btn" type="submit" style="margin-top:8px;">Lưu danh sách</button></form>
<?php endif; ?>
<?php if (!$inMode): ?><div class="card" style="background:#fffbeb;border:1px solid #fcd34d;margin-bottom:12px;font-size:13px;"><b>Kiểm tra trước khi nộp.</b> Số liệu điền sẵn từ chứng từ đã ghi sổ theo đúng bố cục mẫu của cơ quan thuế. Hãy đối chiếu các mục tự khai (ủy quyền, đại lý thuế, địa bàn, hạn nộp) rồi in ký hoặc nhập vào ứng dụng kê khai của cơ quan thuế (eTax, HTKK).</div><?php endif; ?>
<div class="card" style="<?= $inMode ? 'border:0;padding:0;' : 'overflow-x:auto;padding:0;' ?>"><?php tkRender($form); ?></div>
<?php endif; ?>

<?php
if ($inMode) { echo '<script>window.print()</script></body></html>'; exit; }
require_once __DIR__ . '/inc_footer.php';
