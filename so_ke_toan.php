<?php
/**
 * So ke toan ho kinh doanh theo mau Thong tu 152/2025/TT-BTC: S1a, S2a, S2b, S2c, S2d, S2e. Xem tren man hinh, in kho A4 co cho ky, xuat Excel.
 * So lieu lay tu inc_so_ke_toan.php, cung nguon voi uoc tinh thue (accounting.php) va to khai (to_khai_thue.php).
 */
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
require_once __DIR__ . '/inc_so_ke_toan.php';
require_once __DIR__ . '/inc_xlsx.php';
requireRole('ADMIN', 'MANAGER');

$pdo = db();
$tenantId = currentTenantId();
$xuatExcel = isset($_GET['export']);
$in = isset($_GET['in']);

// ----- Ky ke khai -----
$nam = preg_match('/^20\d{2}$/', (string) ($_GET['nam'] ?? '')) ? (int) $_GET['nam'] : (int) date('Y');
$ky = (string) ($_GET['ky'] ?? '');
if (!preg_match('/^(Q[1-4]|T([1-9]|1[0-2])|N|TC)$/', $ky)) $ky = 'Q' . (int) ceil((int) date('n') / 3);
$ngayHopLe = static fn($v): ?string => is_string($v) && ($d = DateTime::createFromFormat('!Y-m-d', $v)) && $d->format('Y-m-d') === $v ? $v : null;
if ($ky === 'TC') {
    $tu = $ngayHopLe($_GET['tu'] ?? null) ?? "$nam-01-01";
    $den = $ngayHopLe($_GET['den'] ?? null) ?? date('Y-m-d');
    if ($den < $tu) [$tu, $den] = [$den, $tu];
    $nam = (int) substr($tu, 0, 4);
    $den = min($den, "$nam-12-31");   // thue tinh theo nam nen so tu chon ngay cung nam gon trong 1 nam
    $tenKy = 'Từ ' . date('d/m/Y', strtotime($tu)) . ' đến ' . date('d/m/Y', strtotime($den));
} else {
    [$t1, $t2] = $ky === 'N' ? [1, 12] : ($ky[0] === 'Q' ? [(int) $ky[1] * 3 - 2, (int) $ky[1] * 3] : [(int) substr($ky, 1), (int) substr($ky, 1)]);
    $tu = sprintf('%d-%02d-01', $nam, $t1);
    $den = date('Y-m-t', strtotime(sprintf('%d-%02d-01', $nam, $t2)));
    $tenKy = $ky === 'N' ? "Năm $nam" : ($ky[0] === 'Q' ? 'Quý ' . $ky[1] . " năm $nam" : 'Tháng ' . substr($ky, 1) . " năm $nam");
}
$sauDen = date('Y-m-d', strtotime($den . ' +1 day'));

// ----- Loai so -----
$dsSo = [
    'S1a' => ['Doanh thu (S1a)', 'SỔ DOANH THU BÁN HÀNG HÓA, DỊCH VỤ', 'Hộ có doanh thu năm từ 1 tỷ đồng trở xuống.'],
    'S2a' => ['Doanh thu và thuế (S2a)', 'SỔ DOANH THU BÁN HÀNG HÓA, DỊCH VỤ', 'Hộ trên 1 tỷ, nộp cả GTGT và TNCN theo tỷ lệ % trên doanh thu.'],
    'S2b' => ['Doanh thu (S2b)', 'SỔ DOANH THU BÁN HÀNG HÓA, DỊCH VỤ', 'Hộ trên 1 tỷ, nộp TNCN theo thu nhập.'],
    'S2c' => ['Doanh thu, chi phí (S2c)', 'SỔ CHI TIẾT DOANH THU, CHI PHÍ', 'Hộ trên 1 tỷ, nộp TNCN theo thu nhập.'],
    'S2d' => ['Hàng hóa, vật liệu (S2d)', 'SỔ CHI TIẾT VẬT LIỆU, DỤNG CỤ, SẢN PHẨM, HÀNG HÓA', 'Hộ trên 1 tỷ, nộp TNCN theo thu nhập.'],
    'S2e' => ['Tiền mặt, ngân hàng (S2e)', 'SỔ CHI TIẾT TIỀN', 'Hộ trên 1 tỷ, nộp TNCN theo thu nhập.'],
    'S3a' => ['Thuế khác (S3a)', 'SỔ THEO DÕI NGHĨA VỤ THUẾ KHÁC', 'Hộ có hàng chịu thuế xuất khẩu, nhập khẩu, tiêu thụ đặc biệt, bảo vệ môi trường, tài nguyên, sử dụng đất.'],
];
$nhomThue = getSetting('accounting_tax_group', '2') === '3' ? '3' : '2';
$thangNganh = doanhThuThangNganh($pdo, $tenantId, $nam);
$dtNam = array_sum(array_map('array_sum', $thangNganh));
$trenNguong = $dtNam > THUE_NGUONG || array_sum(array_map('array_sum', doanhThuThangNganh($pdo, $tenantId, $nam - 1))) > THUE_NGUONG;
$canLap = !$trenNguong ? ['S1a'] : ($nhomThue === '3' ? ['S2b', 'S2c', 'S2d', 'S2e'] : ['S2a']);
const THUE_KHAC_S3A = "'XNK','TTDB','BVMT','TNGUYEN','SDDAT'";   // cac loai thue co cot trong mau S3a (phi, le phi thi khong)
$st = $pdo->prepare('SELECT 1 FROM other_tax_entries WHERE tenant_id = ? AND YEAR(entry_date) = ? AND tax_type IN (' . THUE_KHAC_S3A . ') LIMIT 1');
$st->execute([$tenantId, $nam]);
if ($st->fetchColumn()) $canLap[] = 'S3a';
$so = (string) ($_GET['so'] ?? '');
if (!isset($dsSo[$so])) $so = $canLap[0];

$st = $pdo->prepare('SELECT id, name, address FROM branches WHERE tenant_id = ? ORDER BY id');
$st->execute([$tenantId]);
$diaDiem = array_column($st->fetchAll(), null, 'id');
$theoDiaDiem = in_array($so, ['S1a', 'S2a', 'S2b', 'S2e'], true);
$cn = $theoDiaDiem && count($diaDiem) > 1 && isset($diaDiem[(int) ($_GET['cn'] ?? 0)]) ? (int) $_GET['cn'] : null;
$dsCn = dsChiNhanhThue($pdo, $tenantId, $cn);

$ghi = in_array($_GET['ghi'] ?? '', ['don', 'ngay', 'thang'], true) ? $_GET['ghi'] : '';
$ghiChu = [];
$soTien = static fn(float $v): string => $v < 0 ? '(' . number_format(-$v, 0, ',', '.') . ')' : number_format($v, 0, ',', '.');

/** Chon cach ghi so: tung chung tu khi it, gop theo ngay / thang khi nhieu (Thong tu 152 cho ghi theo nghiep vu hoac dinh ky). */
$chonGhi = static function (int $soChungTu, bool $motSoNgay) use (&$ghi, &$ghiChu, $xuatExcel, $tu, $den): string {
    $soNgay = (strtotime($den) - strtotime($tu)) / 86400;
    $g = $ghi !== '' ? $ghi : ($motSoNgay || $soChungTu > 300 ? ($soNgay > 100 ? 'thang' : 'ngay') : 'don');
    if ($g === 'don' && $soChungTu > ($xuatExcel ? 60000 : 3000)) {
        $g = 'ngay';
        $ghiChu[] = 'Kỳ này có ' . number_format($soChungTu, 0, ',', '.') . ' chứng từ nên sổ ghi gộp theo ngày.' . ($xuatExcel ? '' : ' Chọn kỳ ngắn hơn hoặc xuất Excel để có từng chứng từ.');
    }
    return $g;
};

// ----- Dung so: moi so gom cot, nhom cot va cac dong [kieu, cac o, link]; kieu: nhom | dong | tong | phu -----
$cot = $nhomCot = $dong = [];
$dvt = 'đồng Việt Nam';
$tenHang = '';
$ngang = false;

if (in_array($so, ['S1a', 'S2a', 'S2b'], true)) {
    $st = $pdo->prepare("SELECT COUNT(*) FROM orders o WHERE o.branch_id IN ($dsCn) AND o.created_at >= ? AND o.created_at < ? AND o.status NOT IN ('CANCELLED','DRAFT')");
    $st->execute([$tu, $sauDen]);
    $ghiThuc = $chonGhi((int) $st->fetchColumn(), $so === 'S1a');
    $d = doanhThuNganh($pdo, $tenantId, $tu, $den, $ghiThuc, $cn);
    $hoaDon = [];
    if ($ghiThuc === 'don') {
        $st = $pdo->prepare("SELECT order_id, symbol, number FROM invoice_register WHERE tenant_id = ? AND direction = 'SALE' AND order_id IS NOT NULL AND issue_date >= ?");
        $st->execute([$tenantId, $tu]);
        foreach ($st->fetchAll() as $r) $hoaDon[(int) $r['order_id']] = trim($r['symbol'] . ' ' . $r['number']);
    }
    $ds = [];
    foreach (['ban' => 1, 'tra' => -1] as $loai => $dau) {
        foreach ($d[$loai] as $k => $x) {
            $n = substr((string) $x['ngay'], 0, 10);
            if ($ghiThuc === 'don') {
                $ma = $x['ma'];
                $dg = $loai === 'ban' ? 'Bán hàng cho ' . ($x['khach'] ?: 'khách lẻ') . (isset($hoaDon[$k]) ? ', hóa đơn ' . $hoaDon[$k] : '') : 'Khách trả lại hàng của đơn ' . $x['khach'];
            } else {
                $ma = ($loai === 'ban' ? 'BH-' : 'TH-') . ($ghiThuc === 'ngay' ? date('dmy', strtotime($n)) : substr((string) $k, 5, 2) . substr((string) $k, 2, 2));
                $dg = ($loai === 'ban' ? 'Doanh thu bán hàng' : 'Khách trả lại hàng') . ($ghiThuc === 'ngay' ? ' trong ngày' : ' tháng ' . (int) substr((string) $k, 5, 2)) . ' (' . $x['so'] . ($loai === 'ban' ? ' đơn)' : ' phiếu)');
            }
            $ds[] = ['luc' => (string) $x['ngay'] . ($loai === 'ban' ? '0' : '1'), 'ma' => $ma, 'ngay' => $n, 'dg' => $dg, 'tong' => $dau * $x['tong'], 'nhom' => array_map(static fn($v) => $dau * $v, $x['nhom'])];
        }
    }
    usort($ds, static fn($x, $y) => $x['luc'] <=> $y['luc']);
    $tong = array_sum(array_column($ds, 'tong'));
    if ($so === 'S1a') {
        $cot = [['Ngày tháng', 'A', 'ngay'], ['Diễn giải', 'B', 'chu'], ['Số tiền', '1', 'so']];
        foreach ($ds as $x) $dong[] = ['dong', [$x['ngay'], $x['dg'], $x['tong']]];
        $dong[] = ['tong', ['', 'Tổng cộng', $tong]];
    } else {
        $cot = [['Số hiệu', 'A', 'ma'], ['Ngày tháng', 'B', 'ngay'], ['Diễn giải', 'C', 'chu'], ['Số tiền', '1', 'so']];
        $nhomCot = [['Chứng từ', 2], ['', 2]];
        if ($ky === 'N') {
            $thue = thueTyLeCaNam($thangNganh, $nhomThue === '2', doanhThuGiamThang($pdo, $tenantId, $nam))['nam'] + ['phai_nop' => $dtNam > THUE_NGUONG, 'ky_dau' => false];
        } else {
            $cong = static function (string $a, string $b) use ($pdo, $tenantId): array {
                $t = array_fill_keys(array_keys(nhomNganhThue()), 0.0);
                if ($a > $b) return $t;
                $x = doanhThuNganh($pdo, $tenantId, $a, $b, 'thang');
                foreach (['ban' => 1, 'tra' => -1] as $loai => $dau) foreach ($x[$loai] as $y) foreach ($y['nhom'] as $ma => $v) $t[$ma] += $dau * $v;
                return $t;
            };
            $giam = static fn(string $a, string $b): array => congDoanhThuThang(array_values(doanhThuGiamGtgt($pdo, $tenantId, $a, $b)), 0, 11);
            $dau = "$nam-01-01";
            $truocKy = date('Y-m-d', strtotime($tu . ' -1 day'));
            $thue = thueTyLeTheoKy($cong($dau, $truocKy), $cong($tu, $den), $nhomThue === '2', null, $giam($dau, $truocKy), $giam($tu, $den));
        }
        $stt = 0;
        foreach (nhomNganhThue() as $ma => $n) {
            $cua = array_filter($ds, static fn($x) => abs($x['nhom'][$ma] ?? 0.0) >= 0.5);
            $t = $thue['nhom'][$ma];
            if (!$cua && $t['chiu'] <= 0) continue;
            $stt++;
            $dong[] = ['nhom', ["$stt. Ngành nghề: " . $n['ten']]];
            foreach ($cua as $x) $dong[] = ['dong', [$x['ma'], $x['ngay'], $x['dg'], $x['nhom'][$ma]]];
            $dong[] = ['tong', ['', '', "Tổng cộng ($stt)", array_sum(array_map(static fn($x) => $x['nhom'][$ma], $cua))]];
            if ($cn !== null) continue;
            $tinhTren = $thue['ky_dau'] && $t['chiu'] > 0 ? ' trên ' . $soTien($t['chiu']) . ' doanh thu từ đầu năm' : '';
            $dong[] = ['phu', ['', '', 'Thuế GTGT (' . phanTramThue($n['gtgt']) . $tinhTren . ($t['gtgt_giam'] > 0 ? ', đã giảm 20%: ' . $soTien($t['gtgt_giam']) : '') . ')', $t['gtgt']]];
            if ($so === 'S2a') $dong[] = ['phu', ['', '', 'Thuế TNCN (' . phanTramThue($n['tncn']) . $tinhTren . ($t['tru'] > 0 ? ', đã trừ ' . $soTien($t['tru']) . ' không phải nộp thuế' : '') . ')', $t['tncn']]];
        }
        if (!$stt) $dong[] = ['nhom', ['Không phát sinh doanh thu trong kỳ']];
        if ($stt > 1) $dong[] = ['tong', ['', '', 'Tổng doanh thu trong kỳ', $tong]];
        if ($cn === null) {
            $dong[] = ['tong', ['', '', 'Tổng số thuế GTGT phải nộp', $thue['tong']['gtgt']]];
            if ($so === 'S2a') $dong[] = ['tong', ['', '', 'Tổng số thuế TNCN phải nộp', $thue['tong']['tncn']]];
            if (!$thue['phai_nop']) $ghiChu[] = 'Doanh thu lũy kế đến hết kỳ này chưa vượt 1 tỷ đồng nên chưa phải nộp thuế GTGT, TNCN.';
            elseif ($thue['ky_dau']) $ghiChu[] = 'Đây là kỳ đầu tiên doanh thu lũy kế vượt 1 tỷ đồng: thuế tính trên doanh thu từ đầu năm, các kỳ sau tính theo doanh thu từng kỳ.';
            if ($so === 'S2a' && $dtNam > THUE_MUC_THU_NHAP) $ghiChu[] = 'Doanh thu năm ' . $nam . ' đã vượt 3 tỷ đồng: từ năm ' . ($nam + 1) . ' phải chuyển sang nộp TNCN theo thu nhập và lập các sổ S2b, S2c, S2d, S2e.';
        } else {
            $ghiChu[] = 'Đang xem riêng một địa điểm nên sổ chỉ ghi doanh thu. Mức 1 tỷ đồng tính chung cho cả hộ, xem số thuế ở sổ gộp mọi địa điểm.';
        }
    }
    $ghiChu[] = 'Doanh thu là tổng tiền đơn hàng sau chiết khấu, gồm phí giao hàng thu của khách, kể cả đơn chưa thu tiền; hàng khách trả ghi số âm.';
} elseif ($so === 'S2c') {
    $c = chiPhiHopLyKy($pdo, $tenantId, $tu, $den);
    $dt = doanhThuNganh($pdo, $tenantId, $tu, $den, 'thang');
    $ban = array_sum(array_column($dt['ban'], 'tong'));
    $tra = array_sum(array_column($dt['tra'], 'tong'));
    $thuan = $ban - $tra;
    $cot = [['Số hiệu', 'A', 'ma'], ['Ngày tháng', 'B', 'ngay'], ['Diễn giải', 'C', 'chu'], ['Số tiền', '1', 'so']];
    $nhomCot = [['Chứng từ', 2], ['', 2]];
    $dong[] = ['tong', ['', '', '1. Doanh thu bán hàng hóa, dịch vụ', $thuan]];
    if ($tra > 0) {
        $dong[] = ['dong', ['', '', 'Tiền bán hàng, dịch vụ trong kỳ', $ban]];
        $dong[] = ['dong', ['', '', 'Trừ hàng khách trả lại', -$tra]];
    }
    $dong[] = ['tong', ['', '', '2. Chi phí hợp lý', $c['tong']]];
    $phieu = [];
    if ($ghi !== 'thang') {
        $st = $pdo->prepare("SELECT ce.code, DATE(ce.created_at) AS ngay, ce.reason, ce.amount, ce.expense_group FROM cashbook_entries ce
            WHERE ce.branch_id IN ($dsCn) AND ce.created_at >= ? AND ce.created_at < ? AND ce.deductible = 1 AND " . dieuKienChiKinhDoanh() . ' ORDER BY ce.created_at, ce.id');
        $st->execute([$tu, $sauDen]);
        foreach ($st->fetchAll() as $r) $phieu[mucChiPhi($r['expense_group'])][] = ['dong', [$r['code'], $r['ngay'], $r['reason'], (float) $r['amount']]];
        $theoTen = [];
        foreach (['ASSET' => 'c', 'ITEM' => 'e'] as $nguon => $muc) {
            foreach ($c['trich'][$nguon] as [$ten, , $tien]) $theoTen[$muc][$ten] = ($theoTen[$muc][$ten] ?? 0.0) + $tien;
        }
        foreach ($theoTen as $muc => $x) foreach ($x as $ten => $tien) $phieu[$muc][] = ['dong', ['', '', ($muc === 'c' ? 'Khấu hao ' : 'Phân bổ chi phí trả trước ') . $ten, $tien]];
        $phieu['a'] = [['dong', ['S2d', '', 'Giá trị hàng xuất bán, đã trừ hàng khách trả (theo sổ S2d)', $c['hang_ban']]]];
        if ($c['vat_tu'] > 0) $phieu['a'][] = ['dong', ['S2d', '', 'Vật tư, quà tặng kèm đơn (theo sổ S2d)', $c['vat_tu']]];
    }
    foreach (['a' => 'a) ', 'b' => 'b) ', 'c' => 'c) ', 'd' => 'd) ', 'dd' => 'đ) ', 'e' => 'e) '] as $muc => $chu) {
        $dong[] = ['phu', ['', '', $chu . MUC_CHI_PHI[$muc], $c['muc'][$muc]]];
        foreach ($phieu[$muc] ?? [] as $x) $dong[] = $x;
    }
    $chenh = $thuan - $c['tong'];
    $suat = $dtNam > THUE_NGUONG ? thueSuatTncnThuNhap($dtNam) : 0.0;
    $dong[] = ['tong', ['', '', '3. Chênh lệch (3) = (1) - (2)', $chenh]];
    $dong[] = ['tong', ['', '', '4. Tổng số thuế TNCN phải nộp (4) = (3) x thuế suất ' . phanTramThue($suat), round(max(0.0, $chenh) * $suat)]];
    if ($dtNam <= THUE_NGUONG) $ghiChu[] = 'Doanh thu năm ' . $nam . ' chưa vượt 1 tỷ đồng nên chưa phải nộp thuế TNCN.';
    elseif ($ky !== 'N') $ghiChu[] = 'Từng quý chỉ tạm nộp TNCN 0,5% doanh thu (nhóm hàng hóa) theo tờ khai 01/CNKD; số thuế theo thu nhập chốt khi quyết toán cả năm.';
    if ($c['chua_phan_loai_so'] > 0) $ghiChu[] = 'Còn ' . $c['chua_phan_loai_so'] . ' khoản chi (' . $soTien($c['chua_phan_loai_tien']) . ' đ) chưa phân loại nên chưa tính vào chi phí. Vào <a href="chi_phi.php?from=' . $tu . '&amp;to=' . $den . '&amp;f=todo">Chi phí kinh doanh</a> để phân loại.';
    foreach (['huy' => 'Hàng xuất hủy', 'thieu' => 'Hàng thiếu khi kiểm kho', 'dich_vu' => 'Giá vốn khai cho dịch vụ'] as $k => $ten) {
        if ($c['ngoai'][$k] > 0) $ghiChu[] = $ten . ' trong kỳ ' . $soTien($c['ngoai'][$k]) . ' đ chưa tính vào chi phí' . ($k === 'dich_vu' ? '; hãy ghi phiếu chi thực tế (công, vật tư) ở Sổ quỹ.' : ', chỉ được tính khi có đủ hồ sơ chứng minh tổn thất. Khi đó lập phiếu chi loại "Chi phí khác" hoặc nhờ kế toán bổ sung.');
    }
    $ghiChu[] = 'Lương chỉ có trong sổ khi đã ghi phiếu chi ở Sổ quỹ với loại chi phí "Lương nhân viên". Lương của chủ hộ và thành viên trong hộ không được tính là chi phí.';
    $ghiChu[] = 'Giá trị hàng xuất bán ở đây tính bình quân cả kỳ theo Thông tư 152 nên có thể khác giá vốn ở trang Báo cáo (lấy giá vốn ngay lúc bán).';
} elseif ($so === 'S2d') {
    $kho = tinhSoKho($pdo, $tenantId, $tu, $den);
    $ngang = true;
    $sp = (string) ($_GET['sp'] ?? '');
    $mat = preg_match('/^\d+-\d+$/', $sp) && isset($kho['hang'][str_replace('-', ':', $sp)]) ? str_replace('-', ':', $sp) : null;
    $chiTiet = $mat !== null || ($_GET['sp'] ?? '') === 'tatca';
    if (!$chiTiet) {
        $cot = [['Mã hàng', 'A', 'ma'], ['Tên vật liệu, dụng cụ, sản phẩm, hàng hóa', 'B', 'chu'], ['Đơn vị tính', 'C', 'chu'], ['Số lượng', '1', 'sl'], ['Thành tiền', '2', 'so'],
            ['Số lượng', '3', 'sl'], ['Thành tiền', '4', 'so'], ['Số lượng', '5', 'sl'], ['Thành tiền', '6', 'so'], ['Số lượng', '7', 'sl'], ['Thành tiền', '8', 'so']];
        $nhomCot = [['', 3], ['Tồn đầu kỳ', 2], ['Nhập trong kỳ', 2], ['Xuất trong kỳ', 2], ['Tồn cuối kỳ', 2]];
        foreach ($kho['hang'] as $k => $h) {
            $dong[] = ['dong', [$h['sku'], $h['ten'], $h['dvt'], $h['dau']['sl'], $h['dau']['gt'], $h['nhap_sl'], $h['nhap_gt'], $h['xuat_sl'], $h['xuat_gt'], $h['cuoi']['sl'], $h['cuoi']['gt']], str_replace(':', '-', (string) $k)];
        }
        if (!$dong) $dong[] = ['nhom', ['Không có hàng hóa phát sinh hoặc tồn kho trong kỳ']];
        $x = $kho['tong'];
        $dong[] = ['tong', ['', 'Tổng cộng', '', '', $x['dau'], '', $x['nhap'], '', $x['xuat'], '', $x['cuoi']]];
        $ghiChu[] = 'Bảng tổng hợp mọi mặt hàng. Bấm tên hàng để mở sổ chi tiết từng chứng từ của mặt hàng đó, hoặc chọn "Chi tiết từng mặt hàng" ở ô Cách xem để in, xuất Excel cả tập sổ.';
    } else {
        $cot = [['Số hiệu', 'A', 'ma'], ['Ngày tháng', 'B', 'ngay'], ['Diễn giải', 'C', 'chu'], ['Đơn vị tính', 'D', 'chu'], ['Đơn giá', '1', 'gia'], ['Số lượng', '2', 'sl'], ['Thành tiền', '3', 'so'],
            ['Số lượng', '4', 'sl'], ['Thành tiền', '5', 'so'], ['Số lượng', '6', 'sl'], ['Thành tiền', '7', 'so'], ['Ghi chú', '8', 'chu']];
        $nhomCot = [['Chứng từ', 2], ['', 3], ['Nhập', 2], ['Xuất', 2], ['Tồn', 2], ['', 1]];
        $ct = soKhoChiTiet($pdo, $tenantId, $tu, $den, $kho, $mat, false);
        $soDong = array_sum(array_map('count', $ct));
        if ($ghi === 'ngay' || $soDong > ($xuatExcel ? 20000 : 3000)) {
            $ct = soKhoChiTiet($pdo, $tenantId, $tu, $den, $kho, $mat, true);
            if ($ghi !== 'ngay') $ghiChu[] = 'Kỳ này có ' . number_format($soDong, 0, ',', '.') . ' lượt nhập, xuất nên phần bán hàng ghi gộp theo ngày.';
            $soDong = array_sum(array_map('count', $ct));
        }
        if ($mat !== null) $tenHang = $kho['hang'][$mat]['ten'] . ($kho['hang'][$mat]['sku'] !== '' ? ' (' . $kho['hang'][$mat]['sku'] . ')' : '');
        $hangXem = $mat !== null ? [$mat => $kho['hang'][$mat]] : $kho['hang'];
        if ($mat === null && !$xuatExcel && $soDong + 4 * count($hangXem) > 8000) {
            $giu = [];
            $dem = 0;
            foreach ($hangXem as $k => $h) {
                $dem += count($ct[$k] ?? []) + 4;
                if ($dem > 8000) break;
                $giu[$k] = $h;
            }
            $ghiChu[] = 'Chỉ hiện ' . count($giu) . ' trong ' . count($hangXem) . ' mặt hàng vì quá nhiều dòng. Xuất Excel để có đủ, hoặc chọn kỳ ngắn hơn.';
            $hangXem = $giu;
        }
        foreach ($hangXem as $k => $h) {
            if ($mat === null) $dong[] = ['nhom', ['Tên hàng: ' . $h['ten'] . ($h['sku'] !== '' ? ' (' . $h['sku'] . ')' : '')]];
            $sl = $h['dau']['sl'];
            $gt = $h['dau']['gt'];
            $dong[] = ['phu', ['', '', 'Số dư đầu kỳ', $h['dvt'], $sl != 0.0 ? $h['dau']['gia'] : '', '', '', '', '', $sl, $gt, '']];
            foreach ($ct[$k] ?? [] as $x) {
                $nhap = isset(SO_KHO_NHAP[$x['loai']]);
                $sl = round($sl + ($nhap ? 1 : -1) * $x['sl'], 3);
                $gt += ($nhap ? 1 : -1) * $x['gt'];
                $dg = (SO_KHO_NHAP + SO_KHO_XUAT)[$x['loai']] . ($x['dg'] !== '' ? ', ' . $x['dg'] : '') . ($x['so'] > 1 ? ' (' . $x['so'] . ' chứng từ trong ngày)' : '');
                $so2 = [$x['sl'], $x['gt']];
                $dong[] = ['dong', [$x['so'] > 1 ? 'BH-' . date('dmy', strtotime($x['ngay'])) : $x['ma'], $x['ngay'], $dg, $h['dvt'], $x['sl'] > 0 ? $x['gt'] / $x['sl'] : '', ...($nhap ? $so2 : ['', '']), ...($nhap ? ['', ''] : $so2), $sl, $gt, $x['gc']]];
            }
            $dong[] = ['tong', ['', '', 'Cộng phát sinh trong kỳ', '', '', $h['nhap_sl'], $h['nhap_gt'], $h['xuat_sl'], $h['xuat_gt'], '', '', '']];
            $dong[] = ['tong', ['', '', 'Số dư cuối kỳ', $h['dvt'], $h['cuoi']['sl'] != 0.0 ? $h['cuoi']['gia'] : '', '', '', '', '', $h['cuoi']['sl'], $h['cuoi']['gt'], '']];
        }
    }
    $ghiChu[] = 'Đơn giá xuất kho = (giá trị tồn đầu kỳ + giá trị nhập trong kỳ) / (số lượng tồn đầu kỳ + số lượng nhập trong kỳ), tính theo từng quý. Giá nhập đã trừ chiết khấu và cộng chi phí nhập hàng.';
    $ghiChu[] = 'Thành phẩm tự sản xuất ghi theo giá trị nguyên liệu; tiền công và chi phí khác nằm ở sổ S2c. Số lượng tồn gộp mọi chi nhánh, gồm cả hàng đang chuyển kho.';
    foreach ($kho['hang'] as $h) {
        if ($h['cuoi']['sl'] < 0) { $ghiChu[] = 'Có mặt hàng tồn âm (đã bán nhưng chưa nhập kho). Hãy lập phiếu nhập hoặc kiểm hàng để sổ đúng.'; break; }
    }
} elseif ($so === 'S3a') {
    $ngang = true;
    $cot = [['Ngày tháng ghi sổ', 'A', 'ngay'], ['Diễn giải', 'B', 'chu'], ['Lượng hàng hóa, dịch vụ chịu thuế', '1', 'sl'], ['Mức thuế tuyệt đối', '2', 'so'], ['Giá tính thuế/01 đơn vị hàng hóa, dịch vụ', '3', 'so'], ['Thuế suất', '4', 'chu'],
        ['Phương pháp tính thuế theo tỷ lệ %', '5', 'so'], ['Phương pháp tính thuế tuyệt đối (nếu có)', '6', 'so'], ['Số thuế phải nộp', '7', 'so'], ['Thuế bảo vệ môi trường', '8', 'so'], ['Thuế tài nguyên', '9', 'so'], ['Thuế sử dụng đất', '10', 'so']];
    $nhomCot = [['', 6], ['Thuế xuất khẩu, thuế nhập khẩu, thuế tiêu thụ đặc biệt', 3], ['Các loại thuế khác', 3]];
    $st = $pdo->prepare('SELECT * FROM other_tax_entries WHERE tenant_id = ? AND entry_date BETWEEN ? AND ? AND tax_type IN (' . THUE_KHAC_S3A . ') ORDER BY entry_date, id');
    $st->execute([$tenantId, $tu, $den]);
    $cong = array_fill(5, 6, 0.0);   // cot 5..10 cua mau, vi tri 6..11 trong dong
    foreach ($st->fetchAll() as $r) {
        $nop = (float) $r['amount_payable'];
        $gia = (float) $r['tax_base'];
        $o = array_fill(5, 6, '');
        if ($r['tax_type'] === 'BVMT') $o[8] = $nop;
        elseif ($r['tax_type'] === 'TNGUYEN') $o[9] = $nop;
        elseif ($r['tax_type'] === 'SDDAT') $o[10] = $nop;
        else { $o[$gia > 0 ? 5 : 6] = $nop; $o[7] = $nop; }
        foreach ($o as $i => $v) $cong[$i] += (float) $v;
        $tyLe = $gia > 0 && $r['tax_type'] !== 'BVMT';   // co gia tinh thue: tinh theo ty le %, con lai la muc tuyet doi
        $dong[] = ['dong', [$r['entry_date'], $r['description'], 1, $tyLe || $o[9] !== '' || $o[10] !== '' ? '' : $nop, $tyLe ? $gia : '', $tyLe ? soVn($nop / $gia * 100, 2) . '%' : '', ...array_values($o)]];
    }
    if (!$dong) $dong[] = ['nhom', ['Không phát sinh trong kỳ']];
    $dong[] = ['tong', ['', 'Tổng cộng', '', '', '', '', ...array_values($cong)]];
    $ghiChu[] = 'Mỗi dòng đã ghi ở trang <a href="thue_khac.php?nam=' . $nam . '">Thuế khác</a> tính là một lô hàng (cột 1 bằng 1), lấy theo căn cứ tính thuế và số phải nộp đã nhập. Phí, lệ phí không có cột trong mẫu này.';
} else {   // S2e
    $cot = [['Số hiệu', 'A', 'ma'], ['Ngày tháng', 'B', 'ngay'], ['Diễn giải', 'C', 'chu'], ['Thu/Gửi vào', '1', 'so'], ['Chi/Rút ra', '2', 'so'], ['Số dư', '3', 'so']];
    $nhomCot = [['Chứng từ', 2], ['', 1], ['Số tiền', 3]];
    $dk = "ce.branch_id IN ($dsCn)";
    $laTienMat = "ce.payment_method = 'CASH'";
    $st = $pdo->prepare("SELECT $laTienMat AS tm, SUM(CASE WHEN ce.type = 'RECEIPT' THEN ce.amount ELSE -ce.amount END) AS v FROM cashbook_entries ce WHERE $dk AND ce.created_at < ? GROUP BY tm");
    $st->execute([$tu]);
    $dauKy = array_map('floatval', array_column($st->fetchAll(), 'v', 'tm'));
    $st = $pdo->prepare("SELECT COUNT(*) FROM cashbook_entries ce WHERE $dk AND ce.created_at >= ? AND ce.created_at < ?");
    $st->execute([$tu, $sauDen]);
    $ghiThuc = $chonGhi((int) $st->fetchColumn(), false);
    $k = ['don' => 'ce.id', 'ngay' => 'DATE(ce.created_at)', 'thang' => "DATE_FORMAT(ce.created_at,'%Y-%m')"][$ghiThuc];
    $st = $pdo->prepare($ghiThuc === 'don'
        ? "SELECT $laTienMat AS tm, ce.type, ce.code, DATE(ce.created_at) AS ngay, ce.reason, ce.amount AS v, 1 AS so FROM cashbook_entries ce WHERE $dk AND ce.created_at >= ? AND ce.created_at < ? ORDER BY ce.created_at, ce.id"
        : "SELECT $laTienMat AS tm, ce.type, '' AS code, MAX(DATE(ce.created_at)) AS ngay, '' AS reason, SUM(ce.amount) AS v, COUNT(*) AS so FROM cashbook_entries ce WHERE $dk AND ce.created_at >= ? AND ce.created_at < ? GROUP BY tm, $k, ce.type ORDER BY $k, ce.type = 'PAYMENT'");
    $st->execute([$tu, $sauDen]);
    $phan = [1 => [], 0 => []];
    foreach ($st->fetchAll() as $r) $phan[(int) $r['tm']][] = $r;
    foreach ([1 => ['I. Tiền mặt', 'Tiền mặt đầu kỳ', 'Tổng tiền thu vào trong kỳ', 'Tổng tiền chi ra trong kỳ', 'Tiền mặt tồn cuối kỳ'],
        0 => ['II. Tiền gửi không kỳ hạn (chuyển khoản, quẹt thẻ, quét mã QR)', 'Tiền gửi đầu kỳ', 'Tổng gửi vào trong kỳ', 'Tổng tiền rút ra trong kỳ', 'Tiền gửi cuối kỳ']] as $tm => $ten) {
        $du = $dauKy[$tm] ?? 0.0;
        $dong[] = ['nhom', [$ten[0]]];
        $dong[] = ['phu', ['', '', $ten[1], '', '', $du]];
        $thu = $chi = 0.0;
        foreach ($phan[$tm] as $r) {
            $v = (float) $r['v'];
            $laThu = $r['type'] === 'RECEIPT';
            $laThu ? $thu += $v : $chi += $v;
            $du += $laThu ? $v : -$v;
            $ma = $r['code'] ?: ($laThu ? 'T-' : 'C-') . date($ghiThuc === 'ngay' ? 'dmy' : 'my', strtotime($r['ngay']));
            $dg = $r['reason'] ?: ($laThu ? 'Thu' : 'Chi') . ($ghiThuc === 'ngay' ? ' trong ngày (' : ' tháng ' . date('n', strtotime($r['ngay'])) . ' (') . $r['so'] . ' phiếu)';
            $dong[] = ['dong', [$ma, $r['ngay'], $dg, $laThu ? $v : '', $laThu ? '' : $v, $du]];
        }
        $dong[] = ['tong', ['', '', $ten[2], $thu, '', '']];
        $dong[] = ['tong', ['', '', $ten[3], '', $chi, '']];
        $dong[] = ['tong', ['', '', $ten[4], '', '', $du]];
    }
    $ghiChu[] = 'Số dư đầu kỳ cộng từ mọi phiếu thu, chi trước ngày ' . date('d/m/Y', strtotime($tu)) . '. Nếu lệch với tiền thật, vào <a href="kiem_ke_quy.php">Kiểm kê quỹ</a> để đối chiếu.';
}

// ----- Dau so, xuat Excel -----
$chuHo = getSetting('store_owner', '');
$tenHo = trim(($chuHo !== '' ? $chuHo . ' - ' : '') . getSetting('store_name', ''), ' -');
$diaChi = getSetting('store_address', '');
$mst = getSetting('store_tax_code', '');
$mauSo = $so . '-HKD';
$tenDiaDiem = $cn !== null ? $diaDiem[$cn]['name'] : (count($diaDiem) === 1 ? (string) reset($diaDiem)['name'] : 'Tất cả địa điểm (' . count($diaDiem) . ')');
$dongDau = array_values(array_filter([
    $theoDiaDiem || $so === 'S2c' || $so === 'S3a' ? 'Địa điểm kinh doanh: ' . $tenDiaDiem : '',
    $so === 'S2d' ? 'Tên vật liệu, dụng cụ, sản phẩm, hàng hóa: ' . ($tenHang ?: ($chiTiet ? 'ghi riêng từng mặt hàng' : 'bảng tổng hợp nhập, xuất, tồn')) : '',
    'Kỳ kê khai: ' . $tenKy,
]));
$thieuDau = $mst === '' || $chuHo === '' || $diaChi === '';

if ($xuatExcel) {
    $n = count($cot);
    $x = [['HỘ, CÁ NHÂN KINH DOANH: ' . $tenHo], ['Địa chỉ: ' . $diaChi], ['Mã số thuế: ' . $mst], ['Mẫu số ' . $mauSo . ' (Kèm theo Thông tư số 152/2025/TT-BTC ngày 31 tháng 12 năm 2025 của Bộ trưởng Bộ Tài chính)'], [''], [$dsSo[$so][1]]];
    foreach ($dongDau as $s) $x[] = [$s];
    $x[] = ['Đơn vị tính: ' . $dvt];
    if ($nhomCot) {
        $d1 = [];
        foreach ($nhomCot as [$ten, $gop]) array_push($d1, $ten, ...array_fill(0, $gop - 1, ''));
        $x[] = $d1;
    }
    $x[] = array_column($cot, 0);
    $x[] = array_column($cot, 1);
    foreach ($dong as $r) {
        if ($r[0] === 'nhom') { $x[] = [$r[1][0]]; continue; }
        $o = [];
        foreach ($r[1] as $i => $v) {
            $loaiO = $cot[$i][2];
            if ($v === '' || is_string($v)) $o[] = $loaiO === 'ngay' && $v !== '' ? date('d/m/Y', strtotime($v)) : $v;
            else $o[] = $loaiO === 'sl' ? (string) round($v, 3) : ($loaiO === 'gia' ? (string) round($v, 2) : (string) round($v));
        }
        $x[] = $o;
    }
    array_push($x, [''], ['Ngày ... tháng ... năm ...'], ['NGƯỜI ĐẠI DIỆN HỘ KINH DOANH/CÁ NHÂN KINH DOANH'], ['(Ký, ghi rõ họ tên và đóng dấu (nếu có))'], [''], [$chuHo]);
    logActivity('EXPORT_SO_KE_TOAN', "$mauSo tu=$tu den=$den");
    downloadXlsx($x, 'so_' . $so . '_' . ($ky === 'TC' ? $tu . '_' . $den : $nam . '_' . $ky) . '.xlsx');
    exit;
}

$link = static fn(array $doi): string => 'so_ke_toan.php?' . http_build_query(array_filter(array_merge(
    ['so' => $so, 'ky' => $ky, 'nam' => $nam, 'tu' => $ky === 'TC' ? $tu : null, 'den' => $ky === 'TC' ? $den : null, 'cn' => $cn, 'ghi' => $ghi, 'sp' => $so === 'S2d' ? ($_GET['sp'] ?? null) : null], $doi), static fn($v) => $v !== null && $v !== ''));

/** Ve so ra HTML, dung chung cho man hinh va ban in. */
$veSo = static function () use ($cot, $nhomCot, $dong, $dvt, $dongDau, $so, $dsSo, $mauSo, $tenHo, $diaChi, $mst, $chuHo, $soTien, $link, $in): void {
    $cham = static fn(string $v): string => $v !== '' ? e($v) : '…………………………';
    ?>
<div class="skt">
  <div class="skt-dau">
    <div><b>HỘ, CÁ NHÂN KINH DOANH:</b> <?= $cham($tenHo) ?><br>Địa chỉ: <?= $cham($diaChi) ?><br>Mã số thuế: <?= $cham($mst) ?></div>
    <div class="skt-mau"><b>Mẫu số <?= e($mauSo) ?></b><br><i>(Kèm theo Thông tư số 152/2025/TT-BTC ngày 31 tháng 12 năm 2025 của Bộ trưởng Bộ Tài chính)</i></div>
  </div>
  <div class="skt-ten"><?= e($dsSo[$so][1]) ?></div>
  <?php foreach ($dongDau as $s): ?><div class="skt-giua"><?= e($s) ?></div><?php endforeach; ?>
  <div class="skt-dvt">Đơn vị tính: <?= e($dvt) ?></div>
  <div class="skt-bang"><table style="--rong:<?= count($cot) > 6 ? '900px' : (count($cot) > 4 ? '560px' : '0') ?>">
    <thead>
      <?php   // cot khong nam trong nhom nao (Dien giai, So tien...) gop hai dong tieu de nhu mau
      $dong1 = $dong2 = '';
      $i = 0;
      foreach ($nhomCot ?: [['', count($cot)]] as [$ten, $gop]) {
          if ($ten !== '') $dong1 .= '<th colspan="' . $gop . '">' . e($ten) . '</th>';
          for ($j = 0; $j < $gop; $j++, $i++) {
              if ($ten !== '') $dong2 .= '<th>' . e($cot[$i][0]) . '</th>';
              else $dong1 .= '<th rowspan="' . ($nhomCot ? 2 : 1) . '">' . e($cot[$i][0]) . '</th>';
          }
      }
      echo "<tr>$dong1</tr>" . ($dong2 !== '' ? "<tr>$dong2</tr>" : ''); ?>
      <tr class="skt-kh"><?php foreach ($cot as $c): ?><th><?= e($c[1]) ?></th><?php endforeach; ?></tr>
    </thead>
    <tbody>
      <?php foreach ($dong as $r):
          if ($r[0] === 'nhom'): ?><tr class="skt-nhom"><td colspan="<?= count($cot) ?>"><?= e($r[1][0]) ?></td></tr><?php continue; endif; ?>
        <tr class="skt-<?= $r[0] ?>"><?php foreach ($r[1] as $i => $v):
            $loaiO = $cot[$i][2];
            if ($v === '') { echo '<td></td>'; continue; }
            if ($loaiO === 'ngay') echo '<td class="ng">' . date('d/m/Y', strtotime($v)) . '</td>';
            elseif ($loaiO === 'ma') echo '<td class="ma">' . e((string) $v) . '</td>';
            elseif ($loaiO === 'chu') echo '<td>' . (isset($r[2]) && $i === 1 && !$in ? '<a href="' . e($link(['sp' => $r[2]])) . '">' . e((string) $v) . '</a>' : e((string) $v)) . '</td>';
            else echo '<td class="so">' . ($loaiO === 'sl' ? ($v < 0 ? '(' . fmtQty(-$v) . ')' : fmtQty($v)) : $soTien((float) $v)) . '</td>';
        endforeach; ?></tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
  <div class="skt-ky"><div>Ngày … tháng … năm …<br><b>NGƯỜI ĐẠI DIỆN HỘ KINH DOANH/<br>CÁ NHÂN KINH DOANH</b><br><i>(Ký, ghi rõ họ tên và đóng dấu (nếu có))</i><div class="skt-ho"><?= e($chuHo) ?></div></div></div>
</div>
    <?php
};
$css = '<style>
.skt{font-family:"Times New Roman",serif;font-size:14px;color:#000;background:#fff;line-height:1.45;}
.skt-dau{display:flex;flex-wrap:wrap;gap:8px 24px;justify-content:space-between;margin-bottom:12px;}
.skt-dau>div{flex:1 1 240px;}.skt-mau{text-align:center;}
.skt-ten{text-align:center;font-weight:700;font-size:17px;margin:6px 0;}.skt-giua{text-align:center;}.skt-dvt{text-align:right;font-style:italic;margin:6px 0;}
.skt table{width:100%;border-collapse:collapse;font-size:13px;}
.skt th,.skt td{border:1px solid #64748b;padding:4px 6px;text-align:left;vertical-align:top;background:#fff;color:#000;text-transform:none;letter-spacing:0;font-size:13px;}
.skt th{text-align:center;font-weight:700;vertical-align:middle;}.skt .skt-kh th{font-weight:400;font-style:italic;font-size:12px;padding:2px;}
.skt td.so{text-align:right;white-space:nowrap;}.skt td.ng{white-space:nowrap;}.skt td.ma{font-size:12px;word-break:break-word;min-width:74px;}
.skt .skt-tong td,.skt .skt-nhom td{font-weight:700;}.skt .skt-nhom td{background:#f8fafc;}.skt .skt-phu td{font-style:italic;}
@media screen and (max-width:860px){.skt table{display:table;white-space:normal;min-width:var(--rong);}.skt th,.skt td{font-size:12px;padding:3px 4px;}.skt td.ma{font-size:11px;min-width:52px;}}
.skt-bang{overflow-x:auto;}.skt-ky{display:flex;justify-content:flex-end;margin-top:18px;text-align:center;page-break-inside:avoid;}.skt-ho{margin-top:64px;font-weight:700;}
</style>';

if ($in) {
    echo '<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>' . e($mauSo . ' ' . $tenKy) . '</title>' . $css
        . '<style>@page{size:A4 ' . ($ngang ? 'landscape' : 'portrait') . ';margin:12mm}body{margin:0}.skt-bang{overflow:visible}.skt thead{display:table-header-group}.skt tr{page-break-inside:avoid}.skt th,.skt td{border-color:#000}</style></head><body>';
    $veSo();
    echo '<script>window.print()</script></body></html>';
    exit;
}

require_once __DIR__ . '/inc_header.php';
$tenGhi = ['don' => 'Từng chứng từ', 'ngay' => 'Gộp theo ngày', 'thang' => 'Gộp theo tháng'];
?>
<?= $css ?>
<?= thanhTabThue() ?>
<h1 style="font-size:24px;font-weight:600;margin:0 0 6px;">Sổ kế toán hộ kinh doanh</h1>
<p class="muted" style="font-size:13.5px;margin:0 0 14px;max-width:860px;">Lập sẵn theo mẫu Thông tư 152/2025/TT-BTC từ đơn hàng, phiếu nhập, kho và sổ quỹ đã ghi. In ra ký rồi lưu cùng chứng từ ít nhất 5 năm.</p>

<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;">
  <?php foreach ($dsSo as $k => $x): $can = in_array($k, $canLap, true); ?>
    <a href="<?= e($link(['so' => $k, 'sp' => null, 'ghi' => null, 'cn' => null])) ?>" title="<?= e($x[2]) ?>" style="padding:8px 12px;border-radius:8px;font-size:13.5px;text-decoration:none;border:1px solid <?= $k === $so ? 'var(--brand,#2563eb)' : '#e2e8f0' ?>;<?= $k === $so ? 'background:#eff6ff;color:#1d4ed8;font-weight:600;' : 'background:#fff;color:#334155;' ?>"><?= e($x[0]) ?><?php if ($can): ?> <span class="badge badge-green" style="font-size:11px;">Cần lập</span><?php endif; ?></a>
  <?php endforeach; ?>
</div>
<?php if (!in_array($so, $canLap, true)): ?>
  <p class="muted" style="font-size:13px;margin:0 0 12px;">Sổ <?= e($mauSo) ?> dành cho: <?= e(mb_strtolower(mb_substr($dsSo[$so][2], 0, 1)) . mb_substr($dsSo[$so][2], 1)) ?> Theo doanh thu và cách nộp thuế đang chọn, cửa hàng cần lập <b><?= e(implode(', ', $canLap)) ?></b>; sổ này chỉ để tham khảo. <a href="accounting.php?nam=<?= $nam ?>">Đổi cách nộp thuế</a></p>
<?php endif; ?>

<form method="get" class="card" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;margin-bottom:14px;">
  <input type="hidden" name="so" value="<?= e($so) ?>">
  <label>Kỳ kê khai<br><select class="input" name="ky" id="skt-ky" style="width:auto;">
    <?php for ($q = 1; $q <= 4; $q++): ?><option value="Q<?= $q ?>"<?= $ky === "Q$q" ? ' selected' : '' ?>>Quý <?= $q ?></option><?php endfor; ?>
    <option value="N"<?= $ky === 'N' ? ' selected' : '' ?>>Cả năm</option>
    <?php for ($m = 1; $m <= 12; $m++): ?><option value="T<?= $m ?>"<?= $ky === "T$m" ? ' selected' : '' ?>>Tháng <?= $m ?></option><?php endfor; ?>
    <option value="TC"<?= $ky === 'TC' ? ' selected' : '' ?>>Tự chọn ngày</option>
  </select></label>
  <label class="skt-nam"<?= $ky === 'TC' ? ' hidden' : '' ?>>Năm<br><input class="input" type="number" name="nam" min="2020" max="2099" value="<?= $nam ?>" style="width:92px;"></label>
  <label class="skt-tc"<?= $ky === 'TC' ? '' : ' hidden' ?>>Từ ngày<br><input class="input" type="date" name="tu" value="<?= e($tu) ?>"<?= $ky === 'TC' ? '' : ' disabled' ?>></label>
  <label class="skt-tc"<?= $ky === 'TC' ? '' : ' hidden' ?>>Đến ngày<br><input class="input" type="date" name="den" value="<?= e($den) ?>"<?= $ky === 'TC' ? '' : ' disabled' ?>></label>
  <?php if ($theoDiaDiem && count($diaDiem) > 1): ?>
    <label>Địa điểm<br><select class="input" name="cn" style="width:auto;max-width:220px;"><option value="">Tất cả địa điểm</option><?php foreach ($diaDiem as $id => $b): ?><option value="<?= (int) $id ?>"<?= $cn === (int) $id ? ' selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?></select></label>
  <?php endif; ?>
  <?php if ($so === 'S2d'): ?>
    <label>Cách xem<br><select class="input" name="sp" style="width:auto;max-width:260px;"><option value="">Bảng tổng hợp</option><option value="tatca"<?= ($_GET['sp'] ?? '') === 'tatca' ? ' selected' : '' ?>>Chi tiết từng mặt hàng</option><?php if ($mat !== null): ?><option value="<?= e($sp) ?>" selected><?= e(mb_strimwidth($tenHang, 0, 40, '…')) ?></option><?php endif; ?></select></label>
  <?php elseif ($so === 'S3a'): ?>
    <a class="btn btn-secondary" href="thue_khac.php?nam=<?= $nam ?>">Ghi thêm dòng</a>
  <?php elseif ($so === 'S2c'): ?>
    <label>Ghi theo<br><select class="input" name="ghi" style="width:auto;"><option value="">Từng chứng từ</option><option value="thang"<?= $ghi === 'thang' ? ' selected' : '' ?>>Chỉ tổng từng mục</option></select></label>
  <?php else: ?>
    <label>Ghi theo<br><select class="input" name="ghi" style="width:auto;"><option value="">Tự chọn (<?= e(mb_strtolower($tenGhi[$ghiThuc])) ?>)</option><?php foreach ($tenGhi as $k => $t): ?><option value="<?= $k ?>"<?= $ghi === $k ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select></label>
  <?php endif; ?>
  <button class="btn" type="submit">Xem sổ</button>
  <a class="btn btn-secondary" target="_blank" href="<?= e($link(['in' => 1])) ?>">In / lưu PDF</a>
  <a class="btn btn-secondary" href="<?= e($link(['export' => 1])) ?>">Xuất Excel</a>
</form>
<?php if ($thieuDau): ?><div class="alert alert-warning" style="font-size:13.5px;">Đầu sổ còn thiếu <?= e(implode(', ', array_filter([$chuHo === '' ? 'tên chủ hộ' : '', $mst === '' ? 'mã số thuế' : '', $diaChi === '' ? 'địa chỉ' : '']))) ?>. Nhập một lần ở khung "Thông tin người nộp thuế" của trang <a href="to_khai_thue.php?mau=sansang">Sẵn sàng kê khai</a>, mọi sổ và tờ khai sẽ tự điền.</div><?php endif; ?>
<?php if ($so === 'S2d' && $mat !== null): ?><p style="margin:0 0 10px;font-size:13.5px;"><a href="<?= e($link(['sp' => null])) ?>">← Về bảng tổng hợp mọi mặt hàng</a></p><?php endif; ?>

<div class="card" style="padding:16px;margin-bottom:14px;"><?php $veSo(); ?></div>
<?php if ($ghiChu): ?>
<div class="card muted" style="font-size:13px;line-height:1.6;margin-bottom:14px;"><b>Cách lập sổ này</b><ul style="margin:6px 0 0;padding-left:18px;"><?php foreach ($ghiChu as $g): ?><li><?= $g ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>
<p class="muted" style="font-size:12px;margin:0;max-width:820px;">Sổ lập từ dữ liệu bạn nhập, để đối chiếu và lưu; không thay thế tư vấn của kế toán hoặc cơ quan thuế.</p>
<script>
document.getElementById('skt-ky').addEventListener('change', function () {
  const tc = this.value === 'TC';
  document.querySelectorAll('.skt-tc').forEach(el => { el.hidden = !tc; el.querySelector('input').disabled = !tc; });
  document.querySelector('.skt-nam').hidden = tc;
  if (!tc) this.form.submit();
});
</script>
<?php require_once __DIR__ . '/inc_footer.php'; ?>
