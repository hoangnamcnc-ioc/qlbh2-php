<?php
/**
 * So ke toan ho kinh doanh theo Thong tu 152/2025/TT-BTC: S1a, S2a, S2b (doanh thu), S2c (doanh thu, chi phi), S2d (vat lieu, san pham,
 * hang hoa), S2e (tien). Day la NGUON DUY NHAT cho doanh thu theo nganh nghe, gia von va chi phi tinh thue: uoc tinh thue, to khai quy
 * 01/CNKD, to quyet toan 02/CNKD-TNCN-QTT va cac so deu goi ham o day nen so lieu luon khop nhau.
 */
require_once __DIR__ . '/inc_functions.php';

const THUE_NGUONG = 1000000000;           // tu 1 ty/nam tro xuong khong chiu GTGT, khong nop TNCN (ND 68/2026 Dieu 3, 4, sua boi ND 141/2026)
const THUE_MUC_THU_NHAP = 3000000000;     // tren 3 ty/nam phai tinh TNCN theo thu nhap (Luat TNCN 109/2025 Dieu 7 khoan 2, 3)
const THUE_MUC_KHAI_THANG = 50000000000;  // tren 50 ty/nam khai theo thang
// Giam 20% muc ty le % tinh GTGT khi ban (co hoa don ghi giam) hang hoa, dich vu thuoc nhom thue suat 10%: NQ 204/2025/QH15, ND 174/2025/ND-CP Dieu 1 khoan 2 diem b, Dieu 2
const GTGT_GIAM = 0.20;
const GTGT_GIAM_TU = '2025-07-01';
const GTGT_GIAM_DEN = '2026-12-31';

// ===== Nganh nghe va ty le thue =====

/** 6 nhom nganh nghe cua to khai 01/CNKD. GTGT: Luat 48/2024/QH15 Dieu 12 khoan 2 diem b; TNCN: Luat 109/2025/QH15 Dieu 7 khoan 3. */
function nhomNganhThue(): array
{
    return [
        'a' => ['ma' => '(a)', 'ten' => 'Phân phối, cung cấp hàng hóa', 'gtgt' => 0.01, 'tncn' => 0.005],
        'b' => ['ma' => '(b)', 'ten' => 'Dịch vụ, xây dựng không bao thầu nguyên vật liệu', 'gtgt' => 0.05, 'tncn' => 0.02],
        'c' => ['ma' => '(c)', 'ten' => 'Hoạt động cho thuê tài sản trừ bất động sản', 'gtgt' => 0.05, 'tncn' => 0.05],
        'd' => ['ma' => '(d)', 'ten' => 'Sản xuất, vận tải, dịch vụ có gắn với hàng hóa, xây dựng có bao thầu nguyên vật liệu', 'gtgt' => 0.03, 'tncn' => 0.015],
        'dd' => ['ma' => '(đ)', 'ten' => 'Hoạt động cung cấp sản phẩm nội dung thông tin số về giải trí, trò chơi điện tử, phim số, ảnh số, nhạc số, quảng cáo số', 'gtgt' => 0.05, 'tncn' => 0.05],
        'e' => ['ma' => '(e)', 'ten' => 'Hoạt động kinh doanh khác', 'gtgt' => 0.02, 'tncn' => 0.01],
    ];
}

function phanTramThue(float $tyLe): string
{
    return rtrim(rtrim(number_format($tyLe * 100, 2, ',', ''), '0'), ',') . '%';
}

/** Chuoi id chi nhanh cua cua hang de dat vao IN (...). $chi: chi lay 1 dia diem (phai thuoc cua hang). */
function dsChiNhanhThue(PDO $pdo, int $tenantId, ?int $chi = null): string
{
    static $nho = [];
    if (!isset($nho[$tenantId])) {
        $st = $pdo->prepare('SELECT id FROM branches WHERE tenant_id = ?');
        $st->execute([$tenantId]);
        $nho[$tenantId] = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }
    $ds = $chi !== null ? array_intersect($nho[$tenantId], [$chi]) : $nho[$tenantId];
    return $ds ? implode(',', $ds) : '0';
}

/**
 * Nganh nghe cua tung mat hang: dich vu theo muc chung (mac dinh nhom b), hang hoa mac dinh nhom (a) phan phoi; chu cua hang dat rieng duoc
 * cho tung nhom hang (vd banh tu lam: san xuat), nhom con theo nhom cha. Tra ve ['dich_vu' => ma, 'dat' => [id nhom => ma], 'nhom' => [id => ma da ap xuong nhom con]].
 * 'giam_gtgt': chu cua hang da bat tinh giam 20% muc ty le GTGT; 'khong_giam': nhom hang danh dau khong duoc giam, 'khong_giam_nhom': ca nhom con.
 */
function cauHinhNganhThue(PDO $pdo, int $tenantId): array
{
    static $nho = [];
    if (isset($nho[$tenantId])) return $nho[$tenantId];
    $hopLe = nhomNganhThue();
    $dv = getSettingForTenant($tenantId, 'tax_line_service', 'b');
    $dat = [];
    foreach ((array) json_decode(getSettingForTenant($tenantId, 'tax_line_cats', ''), true) as $id => $ma) {
        if (is_string($ma) && isset($hopLe[$ma])) $dat[(int) $id] = $ma;
    }
    $khong = array_map('intval', array_filter((array) json_decode(getSettingForTenant($tenantId, 'tax_vat_khong_giam', ''), true), 'is_scalar'));
    $nhom = $khongNhom = [];
    if ($dat || $khong) {
        $st = $pdo->prepare('SELECT id, parent_id FROM categories WHERE tenant_id = ?');
        $st->execute([$tenantId]);
        $cha = [];
        foreach ($st->fetchAll() as $r) $cha[(int) $r['id']] = (int) $r['parent_id'];
        foreach ($cha as $id => $_) {
            for ($x = $id, $n = 0; $x && $n < 20; $x = $cha[$x] ?? 0, $n++) {
                if (isset($dat[$x])) { $nhom[$id] = $dat[$x]; break; }
            }
            for ($x = $id, $n = 0; $x && $n < 20; $x = $cha[$x] ?? 0, $n++) {
                if (in_array($x, $khong, true)) { $khongNhom[] = $id; break; }
            }
        }
    }
    return $nho[$tenantId] = ['dich_vu' => isset($hopLe[$dv]) ? $dv : 'b', 'dat' => $dat, 'nhom' => $nhom,
        'giam_gtgt' => getSettingForTenant($tenantId, 'tax_vat_giam', '') === '1', 'khong_giam' => $khong, 'khong_giam_nhom' => $khongNhom];
}

/** Bieu thuc SQL: ma nhom nganh cua dong hang (bang products phai co bi danh p). */
function sqlNganhThue(PDO $pdo, int $tenantId): string
{
    $c = cauHinhNganhThue($pdo, $tenantId);
    $sql = 'CASE';
    foreach (array_keys(nhomNganhThue()) as $ma) {
        $ids = array_keys($c['nhom'], $ma, true);
        if ($ids) $sql .= ' WHEN p.category_id IN (' . implode(',', $ids) . ") THEN '$ma'";
    }
    return $sql . " WHEN p.product_type = 'SERVICE' THEN '" . $c['dich_vu'] . "' ELSE 'a' END";
}

/** Co mat hang nao ngoai nhom (a) khong; khong co thi khong phai chia doanh thu theo tung dong hang. */
function coNganhKhac(PDO $pdo, int $tenantId): bool
{
    static $nho = [];
    if (!isset($nho[$tenantId])) {
        $st = $pdo->prepare('SELECT 1 FROM products p WHERE p.tenant_id = ? AND ' . sqlNganhThue($pdo, $tenantId) . " <> 'a' LIMIT 1");
        $st->execute([$tenantId]);
        $nho[$tenantId] = (bool) $st->fetchColumn();
    }
    return $nho[$tenantId];
}

// ===== Doanh thu =====

/** Dieu kien va khoa gop dung chung cho cac truy van doanh thu: [dieu kien don ban, dieu kien phieu tra, khoa cua don, khoa cua phieu tra]. $theo = thang | ngay | don. */
function mauTruyVanDoanhThu(string $cn, string $theo): array
{
    return [
        "o.branch_id IN ($cn) AND o.created_at >= ? AND o.created_at < ? AND o.status NOT IN ('CANCELLED','DRAFT')",
        "o.branch_id IN ($cn) AND r.created_at >= ? AND r.created_at < ?",
        ['thang' => "DATE_FORMAT(o.created_at,'%Y-%m')", 'ngay' => 'DATE(o.created_at)', 'don' => 'o.id'][$theo],
        ['thang' => "DATE_FORMAT(r.created_at,'%Y-%m')", 'ngay' => 'DATE(r.created_at)', 'don' => 'r.id'][$theo],
    ];
}

/** Phan doanh thu cua cac dong hang thoa $dk (bang products bi danh p), chia tien don theo ty trong thanh tien tung dong: ['ban' => [[k, n: nhom nganh, v]...], 'tra' => [...]]. */
function chiaDoanhThu(PDO $pdo, int $tenantId, string $cn, array $ngay, string $theo, string $dk): array
{
    [$donDk, $traDk, $kDon, $kTra] = mauTruyVanDoanhThu($cn, $theo);
    $nganh = sqlNganhThue($pdo, $tenantId);
    $kq = [];
    foreach ([
        'ban' => "SELECT $kDon AS k, $nganh AS n, SUM(o.total_amount * oi.line_total / o.sub_total) AS v FROM orders o JOIN order_items oi ON oi.order_id = o.id JOIN products p ON p.id = oi.product_id
                  WHERE $donDk AND o.sub_total > 0 AND $dk GROUP BY k, n",
        'tra' => "SELECT $kTra AS k, $nganh AS n, SUM(r.refund_amount * ri.line_total / h.tong) AS v FROM order_returns r JOIN orders o ON o.id = r.order_id
                  JOIN order_return_items ri ON ri.return_id = r.id JOIN products p ON p.id = ri.product_id
                  JOIN (SELECT x.return_id, SUM(x.line_total) AS tong FROM order_return_items x JOIN order_returns r ON r.id = x.return_id JOIN orders o ON o.id = r.order_id WHERE $traDk GROUP BY x.return_id) h ON h.return_id = r.id
                  WHERE $traDk AND h.tong > 0 AND $dk GROUP BY k, n",
    ] as $loai => $sql) {
        $st = $pdo->prepare($sql);
        $st->execute($loai === 'tra' ? [...$ngay, ...$ngay] : $ngay);
        $kq[$loai] = $st->fetchAll();
    }
    return $kq;
}

/**
 * Doanh thu tung nhom nganh trong [tu, den], gop theo thang / ngay / tung chung tu ($theo = thang | ngay | don).
 * Doanh thu don = tong tien don (sau chiet khau, gom phi giao hang, lam tron); don co nhieu nganh thi chia theo ty trong thanh tien tung dong,
 * phan con lai thuoc nhom (a) nen tong cac nhom luon dung bang tien don. Hang tra lai nam rieng o 'tra' (so duong, ghi giam doanh thu).
 * Tra ve ['ban' => [khoa => ['tong', 'nhom' => [ma => tien], ...]], 'tra' => [...]].
 */
function doanhThuNganh(PDO $pdo, int $tenantId, string $tu, string $den, string $theo = 'thang', ?int $chiNhanh = null): array
{
    $cn = dsChiNhanhThue($pdo, $tenantId, $chiNhanh);
    $ngay = [$tu, date('Y-m-d', strtotime($den . ' +1 day'))];
    [$donDk, $traDk, $kDon, $kTra] = mauTruyVanDoanhThu($cn, $theo);
    $chinh = [
        'ban' => $theo === 'don'
            ? "SELECT o.id AS k, o.total_amount AS tong, 1 AS so, o.code AS ma, o.code AS ma2, o.created_at AS ngay, c.name AS khach
               FROM orders o LEFT JOIN customers c ON c.id = o.customer_id WHERE $donDk ORDER BY o.created_at, o.id"
            : "SELECT $kDon AS k, SUM(o.total_amount) AS tong, COUNT(*) AS so, MIN(o.code) AS ma, MAX(o.code) AS ma2, MAX(DATE(o.created_at)) AS ngay, NULL AS khach
               FROM orders o WHERE $donDk GROUP BY k ORDER BY k",
        'tra' => $theo === 'don'
            ? "SELECT r.id AS k, r.refund_amount AS tong, 1 AS so, r.code AS ma, r.code AS ma2, r.created_at AS ngay, o.code AS khach
               FROM order_returns r JOIN orders o ON o.id = r.order_id WHERE $traDk ORDER BY r.created_at, r.id"
            : "SELECT $kTra AS k, SUM(r.refund_amount) AS tong, COUNT(*) AS so, MIN(r.code) AS ma, MAX(r.code) AS ma2, MAX(DATE(r.created_at)) AS ngay, NULL AS khach
               FROM order_returns r JOIN orders o ON o.id = r.order_id WHERE $traDk GROUP BY k ORDER BY k",
    ];
    $kq = [];
    foreach ($chinh as $loai => $sql) {
        $kq[$loai] = [];
        $st = $pdo->prepare($sql);
        $st->execute($ngay);
        foreach ($st->fetchAll() as $r) {
            $kq[$loai][$r['k']] = ['tong' => (float) $r['tong'], 'nhom' => ['a' => (float) $r['tong']], 'so' => (int) $r['so'], 'ma' => $r['ma'], 'ma2' => $r['ma2'], 'ngay' => $r['ngay'], 'khach' => $r['khach']];
        }
    }
    if (!coNganhKhac($pdo, $tenantId)) return $kq;
    foreach (chiaDoanhThu($pdo, $tenantId, $cn, $ngay, $theo, sqlNganhThue($pdo, $tenantId) . " <> 'a'") as $loai => $ds) {
        foreach ($ds as $r) {
            if (!isset($kq[$loai][$r['k']])) continue;
            $v = round((float) $r['v']);
            $kq[$loai][$r['k']]['nhom'][$r['n']] = $v;
            $kq[$loai][$r['k']]['nhom']['a'] -= $v;
        }
    }
    return $kq;
}

/** Doanh thu thuan (da tru hang tra lai) tung thang, tung nhom nganh cua ca nam: [1..12 => [ma => tien]]. */
function doanhThuThangNganh(PDO $pdo, int $tenantId, int $nam, ?int $chiNhanh = null): array
{
    static $nho = [];
    $k = "$tenantId|$nam|" . (int) $chiNhanh;
    if (isset($nho[$k])) return $nho[$k];
    $kq = array_fill(1, 12, array_fill_keys(array_keys(nhomNganhThue()), 0.0));
    $d = doanhThuNganh($pdo, $tenantId, "$nam-01-01", "$nam-12-31", 'thang', $chiNhanh);
    foreach (['ban' => 1, 'tra' => -1] as $loai => $dau) {
        foreach ($d[$loai] as $thang => $x) {
            foreach ($x['nhom'] as $ma => $v) $kq[(int) substr((string) $thang, 5, 2)][$ma] += $dau * $v;
        }
    }
    return $nho[$k] = $kq;
}

/** Cong doanh thu theo nhom nganh cua cac thang [$tuThang..$denThang]. */
function congDoanhThuThang(array $thang, int $tuThang, int $denThang): array
{
    $t = array_fill_keys(array_keys(nhomNganhThue()), 0.0);
    for ($m = $tuThang; $m <= $denThang; $m++) {
        foreach ($thang[$m] ?? [] as $ma => $v) $t[$ma] += $v;
    }
    return $t;
}

/**
 * Doanh thu thuan duoc giam 20% muc ty le GTGT trong [tu, den], tung thang, tung nhom nganh: ['YYYY-MM' => [ma => tien]].
 * Rong neu cua hang chua bat tinh giam hoac khoang ngay nam ngoai 01/7/2025 - 31/12/2026.
 */
function doanhThuGiamGtgt(PDO $pdo, int $tenantId, string $tu, string $den): array
{
    $c = cauHinhNganhThue($pdo, $tenantId);
    $tu = max($tu, GTGT_GIAM_TU);
    $den = min($den, GTGT_GIAM_DEN);
    if (!$c['giam_gtgt'] || $tu > $den) return [];
    $kq = [];
    foreach (doanhThuNganh($pdo, $tenantId, $tu, $den) as $loai => $ds) {
        foreach ($ds as $k => $x) foreach ($x['nhom'] as $ma => $v) $kq[$k][$ma] = ($kq[$k][$ma] ?? 0.0) + ($loai === 'ban' ? $v : -$v);
    }
    if ($c['khong_giam_nhom']) {
        $ngay = [$tu, date('Y-m-d', strtotime($den . ' +1 day'))];
        foreach (chiaDoanhThu($pdo, $tenantId, dsChiNhanhThue($pdo, $tenantId), $ngay, 'thang', 'p.category_id IN (' . implode(',', $c['khong_giam_nhom']) . ')') as $loai => $ds) {
            foreach ($ds as $r) $kq[$r['k']][$r['n']] = ($kq[$r['k']][$r['n']] ?? 0.0) - ($loai === 'ban' ? 1 : -1) * round((float) $r['v']);
        }
    }
    return $kq;
}

/** doanhThuGiamGtgt() cua ca nam, xep [1..12 => [ma => tien]] nhu doanhThuThangNganh(). */
function doanhThuGiamThang(PDO $pdo, int $tenantId, int $nam): array
{
    $kq = [];
    foreach (doanhThuGiamGtgt($pdo, $tenantId, "$nam-01-01", "$nam-12-31") as $k => $x) $kq[(int) substr((string) $k, 5, 2)] = $x;
    return $kq;
}

/**
 * Thue GTGT, TNCN theo ty le % tren doanh thu cua mot ky (quy, nam...). $truoc: doanh thu tu dau nam den truoc ky; $trongKy: doanh thu trong ky, ca hai theo nhom nganh.
 *  - Luy ke chua vuot 1 ty: chua phai nop. Ky dau tien vuot 1 ty tinh tren doanh thu luy ke tu dau nam, cac ky sau tinh tren doanh thu cua ky (ND 68/2026 Dieu 8, 9).
 *  - $duocTru (ho nop TNCN theo % doanh thu): duoc tru 1 ty khi tinh TNCN; nhieu nganh thi tru vao nganh co thue suat cao truoc cho co loi nhat (Dieu 4 khoan 3).
 *  - Ho tinh TNCN theo thu nhap: so TNCN o day la so TAM NOP theo quy, khong tru 1 ty (Dieu 10 khoan 2 diem b).
 *  - $giamTruoc, $giamKy: phan doanh thu duoc giam 20% muc ty le GTGT (doanhThuGiamGtgt). 'gtgt' la so con phai nop sau khi giam, 'gtgt_giam' la so duoc giam.
 */
function thueTyLeTheoKy(array $truoc, array $trongKy, bool $duocTru, ?bool $daVuot = null, array $giamTruoc = [], array $giamKy = []): array
{
    $dm = nhomNganhThue();
    $luyTruoc = array_sum($truoc);
    $daVuot = $daVuot ?? $luyTruoc > THUE_NGUONG;
    $phaiNop = $daVuot || $luyTruoc + array_sum($trongKy) > THUE_NGUONG;
    $kyDau = $phaiNop && !$daVuot;
    $nhom = [];
    foreach ($dm as $ma => $_) {
        $dt = max(0.0, ($trongKy[$ma] ?? 0.0) + ($kyDau ? ($truoc[$ma] ?? 0.0) : 0.0));
        $giam = $phaiNop ? max(0.0, min($dt, ($giamKy[$ma] ?? 0.0) + ($kyDau ? ($giamTruoc[$ma] ?? 0.0) : 0.0))) : 0.0;
        $nhom[$ma] = ['doanh_thu' => $dt, 'mien' => $phaiNop ? 0.0 : $dt, 'chiu' => $phaiNop ? $dt : 0.0, 'tru' => 0.0, 'dt_giam' => $giam];
    }
    if ($kyDau && $duocTru) {
        $con = (float) THUE_NGUONG;
        $thuTu = $dm;
        uasort($thuTu, static fn($x, $y) => $y['tncn'] <=> $x['tncn']);
        foreach ($thuTu as $ma => $_) {
            $nhom[$ma]['tru'] = min($con, $nhom[$ma]['chiu']);
            $con -= $nhom[$ma]['tru'];
        }
    }
    $tong = THUE_TONG_0;
    foreach ($nhom as $ma => &$x) {
        $x['gtgt_giam'] = round($x['dt_giam'] * $dm[$ma]['gtgt'] * GTGT_GIAM);
        $x['gtgt'] = round($x['chiu'] * $dm[$ma]['gtgt']) - $x['gtgt_giam'];
        $x['tncn'] = round(($x['chiu'] - $x['tru']) * $dm[$ma]['tncn']);
        foreach ($tong as $k => $_) $tong[$k] += $x[$k];
    }
    unset($x);
    return ['phai_nop' => $phaiNop, 'ky_dau' => $kyDau, 'nhom' => $nhom, 'tong' => $tong];
}

const THUE_TONG_0 = ['doanh_thu' => 0.0, 'mien' => 0.0, 'chiu' => 0.0, 'tru' => 0.0, 'dt_giam' => 0.0, 'gtgt_giam' => 0.0, 'gtgt' => 0.0, 'tncn' => 0.0];

/** Giam 30% thue TNCN phai nop cua ky tinh thue nam 2026, 2027 cho ho co doanh thu nam khong qua 10 ty dong (NQ 43/2026/QH16, ND 398/2026/ND-CP Dieu 2). */
function mucGiamTncn(int $nam, float $doanhThuNam): float
{
    return ($nam === 2026 || $nam === 2027) && $doanhThuNam <= 10000000000 ? 0.30 : 0.0;
}

/**
 * Thue theo ty le % cua 4 quy va ca nam (ca nam = tong 4 quy). $giam: doanhThuGiamThang(). Tra ve ['quy' => [1..4], 'nam' => ['nhom', 'tong'], 'quy_dau' => quy dau tien vuot 1 ty | null].
 */
function thueTyLeCaNam(array $thang, bool $duocTru, array $giam = []): array
{
    $quyDau = null;
    $quy = [];
    $nam = ['nhom' => [], 'tong' => THUE_TONG_0];
    for ($q = 1; $q <= 4; $q++) {
        $truoc = congDoanhThuThang($thang, 1, ($q - 1) * 3);
        $quy[$q] = thueTyLeTheoKy($truoc, congDoanhThuThang($thang, $q * 3 - 2, $q * 3), $duocTru, $quyDau !== null, congDoanhThuThang($giam, 1, ($q - 1) * 3), congDoanhThuThang($giam, $q * 3 - 2, $q * 3));
        if ($quyDau === null && $quy[$q]['phai_nop']) $quyDau = $q;
        foreach ($quy[$q]['nhom'] as $ma => $x) {
            foreach ($x as $k => $v) $nam['nhom'][$ma][$k] = ($nam['nhom'][$ma][$k] ?? 0.0) + $v;
        }
        foreach ($quy[$q]['tong'] as $k => $v) $nam['tong'][$k] += $v;
    }
    // Quy dau tien da gom doanh thu luy ke cac quy truoc: doanh thu ca nam phai lay theo so thuc, khong cong hai lan
    foreach (congDoanhThuThang($thang, 1, 12) as $ma => $v) {
        $nam['nhom'][$ma]['doanh_thu'] = $v;
        $nam['nhom'][$ma]['mien'] = $quyDau === null ? $v : 0.0;
    }
    foreach (['doanh_thu', 'mien'] as $k) $nam['tong'][$k] = array_sum(array_column($nam['nhom'], $k));
    return ['quy' => $quy, 'nam' => $nam, 'quy_dau' => $quyDau];
}

// ===== Nhap xuat ton kho va gia von tinh thue (S2d) =====

const SO_KHO_NHAP = ['N' => 'Nhập mua hàng', 'S' => 'Nhập kho thành phẩm sản xuất', 'K' => 'Khách trả lại hàng', 'D' => 'Kiểm kho thừa'];
const SO_KHO_XUAT = ['B' => 'Xuất bán', 'V' => 'Vật tư, quà tặng kèm đơn', 'L' => 'Xuất nguyên liệu sản xuất', 'T' => 'Xuất trả nhà cung cấp', 'H' => 'Xuất hủy', 'M' => 'Kiểm kho thiếu', 'X' => 'Điều chỉnh giá trị'];

/**
 * Moi chung tu lam doi ton kho. gt: gia tri ghi tren chung tu (phieu nhap da phan bo chiet khau va chi phi nhap hang theo thanh tien; phieu tra NCC), 0 = tinh theo don gia xuat binh quan.
 * gd: thoi gian|don gia dau tien biet duoc, de dinh gia ton ban dau chua co chung tu nhap. dg, gc, noi: chi dung khi xem chi tiet.
 */
function nguonNhapXuat(string $cn, int $tenantId): array
{
    $don = "o.branch_id IN ($cn) AND o.status NOT IN ('CANCELLED','DRAFT')";
    $tienNhap = 'CASE WHEN h.tien > 0 THEN sri.quantity * sri.cost_price * GREATEST(0, h.tien - sr.discount_amount + sr.extra_cost) / h.tien
        WHEN h.sl > 0 THEN sri.quantity * GREATEST(0, sr.extra_cost - sr.discount_amount) / h.sl ELSE 0 END';
    $ban = 'orders o JOIN order_items oi ON oi.order_id = o.id JOIN products p ON p.id = oi.product_id';
    $tra = 'order_returns r JOIN orders o ON o.id = r.order_id JOIN order_return_items ri ON ri.return_id = r.id JOIN products p ON p.id = ri.product_id';
    $n = static fn(string $loai, string $pid, string $vid, string $ngay, string $ma, string $sl, string $bang, string $dk, array $them = []) => $them + [
        'loai' => $loai, 'pid' => $pid, 'vid' => $vid, 'ngay' => $ngay, 'ma' => $ma, 'sl' => $sl, 'bang' => $bang, 'dk' => $dk, 'gt' => '0', 'gd' => 'NULL', 'dg' => "''", 'gc' => "''", 'noi' => ''];
    return [
        $n('N', 'sri.product_id', 'IFNULL(sri.variant_id,0)', 'sr.created_at', 'sr.code', 'sri.quantity',
            "stock_receipt_items sri JOIN stock_receipts sr ON sr.id = sri.receipt_id JOIN (SELECT i.receipt_id, SUM(i.quantity * i.cost_price) AS tien, SUM(i.quantity) AS sl
             FROM stock_receipt_items i JOIN stock_receipts r ON r.id = i.receipt_id WHERE r.branch_id IN ($cn) GROUP BY i.receipt_id) h ON h.receipt_id = sr.id", "sr.branch_id IN ($cn)",
            ['gt' => "ROUND($tienNhap)", 'gd' => "MIN(IF(sri.quantity > 0 AND ($tienNhap) > 0, CONCAT(sr.created_at, '|', ($tienNhap) / sri.quantity), NULL))",
             'noi' => 'LEFT JOIN suppliers s ON s.id = sr.supplier_id', 'dg' => 's.name', 'gc' => 'sr.reference_no']),
        $n('T', 'si.product_id', 'IFNULL(si.variant_id,0)', 's.created_at', 's.code', 'si.quantity',
            "supplier_return_items si JOIN supplier_returns s ON s.id = si.return_id JOIN (SELECT i.return_id, SUM(i.line_total) AS tien FROM supplier_return_items i JOIN supplier_returns r ON r.id = i.return_id WHERE r.branch_id IN ($cn) GROUP BY i.return_id) h ON h.return_id = s.id", "s.branch_id IN ($cn)",
            ['gt' => 'ROUND(IF(h.tien > 0, si.line_total * s.refund_amount / h.tien, 0))', 'noi' => 'LEFT JOIN suppliers n ON n.id = s.supplier_id', 'dg' => 'n.name']),
        $n('B', 'oi.product_id', 'IFNULL(oi.variant_id,0)', 'o.created_at', 'o.code', 'oi.quantity', $ban, "$don AND p.product_type = 'PRODUCT'",
            ['gd' => "MIN(IF(oi.cost_price > 0, CONCAT(o.created_at, '|', oi.cost_price), NULL))"]),
        $n('B', 'ci.component_product_id', '0', 'o.created_at', 'o.code', 'oi.quantity * ci.quantity', "$ban JOIN combo_items ci ON ci.combo_product_id = oi.product_id", "$don AND p.product_type = 'COMBO'", ['dg' => "CONCAT('trong combo ', p.name)"]),
        $n('K', 'ri.product_id', 'IFNULL(ri.variant_id,0)', 'r.created_at', 'r.code', 'ri.quantity', $tra, "o.branch_id IN ($cn) AND p.product_type = 'PRODUCT'", ['dg' => "CONCAT('đơn ', o.code)"]),
        $n('K', 'ci.component_product_id', '0', 'r.created_at', 'r.code', 'ri.quantity * ci.quantity', "$tra JOIN combo_items ci ON ci.combo_product_id = ri.product_id", "o.branch_id IN ($cn) AND p.product_type = 'COMBO'", ['dg' => "CONCAT('đơn ', o.code, ', combo ', p.name)"]),
        $n('H', 'w.product_id', 'IFNULL(w.variant_id,0)', 'w.created_at', 'w.code', 'w.quantity', 'stock_write_offs w', 'w.tenant_id = ' . $tenantId, ['dg' => "CONCAT_WS(', ', CASE w.reason WHEN 'EXPIRED' THEN 'hết hạn' WHEN 'DAMAGED' THEN 'hư hỏng' WHEN 'LOST' THEN 'mất' END, w.note)"]),
        $n('S', 'sx.product_id', '0', 'sx.prod_date', 'sx.code', 'sx.qty', 'productions sx', 'sx.tenant_id = ' . $tenantId, ['gt' => 'ROUND(sx.material_cost)', 'dg' => 'sx.note']),
        $n('L', 'pi.material_id', '0', 'sx.prod_date', 'sx.code', 'pi.qty', 'productions sx JOIN production_items pi ON pi.production_id = sx.id', 'sx.tenant_id = ' . $tenantId, ['noi' => 'JOIN products tp ON tp.id = sx.product_id', 'dg' => "CONCAT('làm ', tp.name)"]),
        $n('V', 'a.product_id', '0', 'o.created_at', 'o.code', 'a.qty', 'order_auto_deductions a JOIN orders o ON o.id = a.order_id', "$don AND a.restored = 0", ['dg' => "IF(a.kind = 'GIFT', 'quà tặng', 'vật tư')"]),
        $n('D', 'ti.product_id', 'IFNULL(ti.variant_id,0)', 't.balanced_at', 't.code', 'ti.counted_qty - ti.system_qty', 'stock_takes t JOIN stock_take_items ti ON ti.take_id = t.id', "t.branch_id IN ($cn) AND t.status = 'BALANCED' AND ti.counted_qty > ti.system_qty", ['dg' => 't.note']),
        $n('M', 'ti.product_id', 'IFNULL(ti.variant_id,0)', 't.balanced_at', 't.code', 'ti.system_qty - ti.counted_qty', 'stock_takes t JOIN stock_take_items ti ON ti.take_id = t.id', "t.branch_id IN ($cn) AND t.status = 'BALANCED' AND ti.counted_qty < ti.system_qty", ['dg' => 't.note']),
    ];
}

/**
 * Don gia xuat kho cua mot ky theo TT 152 (S2d): (gia tri ton dau ky + gia tri nhap trong ky) / (so luong ton dau ky + so luong nhap trong ky).
 * Hang tra lai NCC tru khoi phan nhap. Ton dau ky am (ban truoc nhap sau) thi lay binh quan cua hang nhap trong ky; khong nhap gi thi giu don gia ky truoc.
 */
function donGiaXuatKy(array $dau, array $sl, array $gt): float
{
    $slNhap = ($sl['N'] ?? 0.0) + ($sl['S'] ?? 0.0);
    $gtNhap = ($gt['N'] ?? 0.0) + ($gt['S'] ?? 0.0);
    $slCo = $dau['sl'] + $slNhap - ($sl['T'] ?? 0.0);
    $gtCo = $dau['gt'] + $gtNhap - ($gt['T'] ?? 0.0);
    if ($dau['sl'] >= 0 && $slCo > 0.0005 && $gtCo > 0) return $gtCo / $slCo;
    if ($slNhap > 0.0005 && $gtNhap > 0) return $gtNhap / $slNhap;
    return $dau['gia'];
}

/**
 * Nhap, xuat, ton tung mat hang (tung bien the) trong ky [tu, den], so luong va gia tri. Don gia xuat binh quan tinh theo QUY (ky ke khai cua ho), noi tiep nhau:
 * cuoi ky truoc = dau ky sau; dau va cuoi khoang ngay dang xem cung la moc chia ky nen so cua ky nao cung dung cong thuc TT 152 cho ky do, va ca nam = tong 4 quy.
 * Ton ban dau suy nguoc tu ton hien tai (gom hang dang chuyen giua cac chi nhanh va don cho duyet dang giu hang) tru moi phat sinh da co chung tu.
 * Luon giu dang thuc: dau ky + nhap - xuat = cuoi ky, ca so luong lan gia tri. Tra ve ['hang' => ['pid:vid' => [...]], 'tong' => [...]].
 */
function tinhSoKho(PDO $pdo, int $tenantId, string $tu, string $den): array
{
    static $nho = [];
    $kNho = "$tenantId|$tu|$den";
    if (isset($nho[$kNho])) return $nho[$kNho];
    $cn = dsChiNhanhThue($pdo, $tenantId);
    $qTu = $pdo->quote($tu);
    $qSau = $pdo->quote(date('Y-m-d', strtotime($den . ' +1 day')));

    // Hang hoa cua cua hang
    $sp = [];
    $st = $pdo->prepare("SELECT id, name, sku, unit, cost_price FROM products WHERE tenant_id = ? AND product_type = 'PRODUCT' ORDER BY name, sku");
    $st->execute([$tenantId]);
    foreach ($st->fetchAll() as $i => $r) $sp[(int) $r['id']] = $r + ['thu_tu' => $i];
    $bt = [];
    $st = $pdo->prepare('SELECT id, product_id, name, sku, cost_price FROM product_variants WHERE tenant_id = ?');
    $st->execute([$tenantId]);
    foreach ($st->fetchAll() as $r) $bt[(int) $r['id']] = $r;

    // Phat sinh gop theo mat hang, ky (nam, quy, doan truoc = 0 / trong = 1 / sau = 2 khoang dang xem)
    $ps = [];
    $rong = [];
    $giaDau = [];
    foreach (nguonNhapXuat($cn, $tenantId) as $n) {
        $ky = "YEAR({$n['ngay']}) * 100 + QUARTER({$n['ngay']}) * 10 + ({$n['ngay']} >= $qTu) + ({$n['ngay']} >= $qSau)";
        $nhap = isset(SO_KHO_NHAP[$n['loai']]);
        foreach ($pdo->query("SELECT {$n['pid']} AS pid, {$n['vid']} AS vid, $ky AS ky, SUM({$n['sl']}) AS sl, SUM({$n['gt']}) AS gt, {$n['gd']} AS gd FROM {$n['bang']} WHERE {$n['dk']} GROUP BY pid, vid, ky")->fetchAll() as $r) {
            if (!isset($sp[(int) $r['pid']])) continue;
            $k = (int) $r['pid'] . ':' . (int) $r['vid'];
            $x = &$ps[(int) $r['ky']][$k];
            $x['sl'][$n['loai']] = ($x['sl'][$n['loai']] ?? 0.0) + (float) $r['sl'];
            $x['gt'][$n['loai']] = ($x['gt'][$n['loai']] ?? 0.0) + (float) $r['gt'];
            unset($x);
            $rong[$k] = ($rong[$k] ?? 0.0) + ($nhap ? 1 : -1) * (float) $r['sl'];
            if ($r['gd'] !== null && (!isset($giaDau[$k]) || $r['gd'] < $giaDau[$k])) $giaDau[$k] = $r['gd'];
        }
    }
    // Nguyen lieu cua tung thanh pham trong ky: thanh pham nhap kho theo gia tri nguyen lieu da xuat (khong gom cong va chi phi khac vi so S2c ghi rieng cac khoan do)
    $sanXuat = [];
    $kySx = "YEAR(sx.prod_date) * 100 + QUARTER(sx.prod_date) * 10 + (sx.prod_date >= $qTu) + (sx.prod_date >= $qSau)";
    foreach ($pdo->query("SELECT $kySx AS ky, sx.product_id AS tp, pi.material_id AS nl, SUM(pi.qty) AS sl FROM productions sx JOIN production_items pi ON pi.production_id = sx.id WHERE sx.tenant_id = $tenantId GROUP BY ky, tp, nl")->fetchAll() as $r) {
        $sanXuat[(int) $r['ky']][(int) $r['tp'] . ':0'][(int) $r['nl'] . ':0'] = (float) $r['sl'];
    }

    // Ton hien tai
    $ton = [];
    foreach ([
        "SELECT product_id AS pid, IFNULL(variant_id,0) AS vid, SUM(quantity) AS sl FROM inventory WHERE branch_id IN ($cn) GROUP BY pid, vid",
        "SELECT ti.product_id AS pid, IFNULL(ti.variant_id,0) AS vid, SUM(ti.quantity) AS sl FROM stock_transfer_items ti JOIN stock_transfers t ON t.id = ti.transfer_id WHERE t.status = 'IN_TRANSIT' AND t.from_branch_id IN ($cn) GROUP BY pid, vid",
        "SELECT oi.product_id AS pid, IFNULL(oi.variant_id,0) AS vid, SUM(oi.quantity) AS sl FROM orders o JOIN order_items oi ON oi.order_id = o.id JOIN products p ON p.id = oi.product_id WHERE o.branch_id IN ($cn) AND o.status = 'DRAFT' AND p.product_type = 'PRODUCT' GROUP BY pid, vid",
        "SELECT ci.component_product_id AS pid, 0 AS vid, SUM(oi.quantity * ci.quantity) AS sl FROM orders o JOIN order_items oi ON oi.order_id = o.id JOIN products p ON p.id = oi.product_id JOIN combo_items ci ON ci.combo_product_id = oi.product_id WHERE o.branch_id IN ($cn) AND o.status = 'DRAFT' AND p.product_type = 'COMBO' GROUP BY pid, vid",
    ] as $sql) {
        foreach ($pdo->query($sql)->fetchAll() as $r) {
            if (isset($sp[(int) $r['pid']])) $ton[$r['pid'] . ':' . $r['vid']] = ($ton[$r['pid'] . ':' . $r['vid']] ?? 0.0) + (float) $r['sl'];
        }
    }

    // Trang thai ban dau (truoc chung tu dau tien)
    $tt = [];
    foreach ($ton + $rong as $k => $_) {
        [$pid, $vid] = array_map('intval', explode(':', (string) $k));
        $gia = isset($giaDau[$k]) ? (float) substr($giaDau[$k], strpos($giaDau[$k], '|') + 1) : (float) ($bt[$vid]['cost_price'] ?? $sp[$pid]['cost_price']);
        $sl = round(($ton[$k] ?? 0.0) - ($rong[$k] ?? 0.0), 3);
        $tt[$k] = ['sl' => $sl, 'gt' => round($sl * $gia), 'gia' => $gia];
    }

    ksort($ps);
    $dau = null;
    $trong = [];
    foreach ($ps as $ky => $hang) {
        $doan = $ky % 10;
        if ($doan >= 1 && $dau === null) $dau = $tt;
        if ($doan === 2) break;
        $gia = [];
        foreach ($hang as $k => $x) $gia[$k] = donGiaXuatKy($tt[$k], $x['sl'], $x['gt']);
        for ($lan = 0; $lan < 8 && isset($sanXuat[$ky]); $lan++) {   // thanh pham lam tu thanh pham khac: lap den khi gia khong doi nua
            $doi = false;
            foreach ($sanXuat[$ky] as $kTp => $nl) {
                if (!isset($hang[$kTp])) continue;
                $v = 0.0;
                foreach ($nl as $kNl => $sl) $v += $sl * ($gia[$kNl] ?? $tt[$kNl]['gia'] ?? 0.0);
                if (abs(round($v) - $hang[$kTp]['gt']['S']) >= 1) {
                    $hang[$kTp]['gt']['S'] = round($v);
                    $gia[$kTp] = donGiaXuatKy($tt[$kTp], $hang[$kTp]['sl'], $hang[$kTp]['gt']);
                    $doi = true;
                }
            }
            if (!$doi) break;
        }
        foreach ($hang as $k => $x) {
            $g = $gia[$k];
            $sl = $x['sl'];
            $gt = [];
            foreach ($sl as $loai => $q) $gt[$loai] = in_array($loai, ['N', 'S', 'T'], true) ? round($x['gt'][$loai]) : round($q * $g);
            $slCuoi = $tt[$k]['sl'];
            $gtSo = $tt[$k]['gt'];
            foreach ($sl as $loai => $q) {
                $huong = isset(SO_KHO_NHAP[$loai]) ? 1 : -1;
                $slCuoi += $huong * $q;
                $gtSo += $huong * $gt[$loai];
            }
            $slCuoi = round($slCuoi, 3);
            $gtCuoi = round($slCuoi * $g);
            // Chenh lam tron, chenh gia tra NCC, bu gia cho hang da ban luc ton am: dua vao gia tri xuat ban de so luon can
            $lech = $gtSo - $gtCuoi;
            if ($lech != 0.0) {
                $vao = null;
                foreach (['B', 'V', 'L', 'H', 'M'] as $loai) if (($sl[$loai] ?? 0.0) > 0) { $vao = $loai; break; }
                if ($vao === null && abs($lech) <= 5) {   // chi la lam tron: chinh vao dong khach tra / kiem kho thua
                    foreach (['K', 'D'] as $loai) if (($sl[$loai] ?? 0.0) > 0) { $gt[$loai] -= $lech; $lech = 0.0; break; }
                }
                if ($lech != 0.0) {
                    $vao = $vao ?? 'X';
                    $gt[$vao] = ($gt[$vao] ?? 0.0) + $lech;
                    $sl[$vao] = $sl[$vao] ?? 0.0;
                }
            }
            $tt[$k] = ['sl' => $slCuoi, 'gt' => $gtCuoi, 'gia' => $g];
            if ($doan === 1) $trong[$k][$ky] = ['sl' => $sl, 'gt' => $gt, 'gia' => $g];
        }
    }
    $dau = $dau ?? $tt;

    $kq = ['hang' => [], 'tong' => ['dau' => 0.0, 'nhap' => 0.0, 'xuat' => 0.0, 'cuoi' => 0.0, 'gt' => []]];
    foreach ($tt as $k => $cuoi) {
        if (!isset($trong[$k]) && $dau[$k]['sl'] == 0.0 && $dau[$k]['gt'] == 0.0) continue;
        [$pid, $vid] = array_map('intval', explode(':', (string) $k));
        $h = ['pid' => $pid, 'vid' => $vid, 'ten' => $sp[$pid]['name'] . (isset($bt[$vid]) ? ' - ' . $bt[$vid]['name'] : ''), 'sku' => (string) ($bt[$vid]['sku'] ?? $sp[$pid]['sku']), 'dvt' => (string) $sp[$pid]['unit'],
            'dau' => $dau[$k], 'cuoi' => $cuoi, 'nhap_sl' => 0.0, 'nhap_gt' => 0.0, 'xuat_sl' => 0.0, 'xuat_gt' => 0.0, 'ky' => $trong[$k] ?? []];
        foreach ($h['ky'] as $x) {
            foreach ($x['sl'] as $loai => $q) {
                $huong = isset(SO_KHO_NHAP[$loai]) ? 'nhap' : 'xuat';
                $h[$huong . '_sl'] += $q;
                $h[$huong . '_gt'] += $x['gt'][$loai];
                $kq['tong']['gt'][$loai] = ($kq['tong']['gt'][$loai] ?? 0.0) + $x['gt'][$loai];
            }
        }
        $kq['hang'][$k] = $h;
        $kq['tong']['dau'] += $h['dau']['gt'];
        $kq['tong']['nhap'] += $h['nhap_gt'];
        $kq['tong']['xuat'] += $h['xuat_gt'];
        $kq['tong']['cuoi'] += $h['cuoi']['gt'];
    }
    uasort($kq['hang'], static fn($x, $y) => [$sp[$x['pid']]['thu_tu'], $x['vid']] <=> [$sp[$y['pid']]['thu_tu'], $y['vid']]);
    return $nho[$kNho] = $kq;
}

/**
 * Tung dong chung tu cua so S2d trong ky. $mat: 'pid:vid' de xem 1 mat hang, null = moi mat hang. $gopNgay: gop xuat ban, vat tu, khach tra theo ngay.
 * Gia tri tung dong cong lai dung bang tinhSoKho() (chenh lam tron nam o dong cuoi). Tra ve ['pid:vid' => [dong...]].
 */
function soKhoChiTiet(PDO $pdo, int $tenantId, string $tu, string $den, array $soKho, ?string $mat, bool $gopNgay): array
{
    $cn = dsChiNhanhThue($pdo, $tenantId);
    $khoang = [$tu, date('Y-m-d', strtotime($den . ' +1 day'))];
    $dong = [];
    foreach (nguonNhapXuat($cn, $tenantId) as $n) {
        $loc = '';
        if ($mat !== null) {
            [$pid, $vid] = array_map('intval', explode(':', $mat));
            $loc = " AND {$n['pid']} = $pid AND {$n['vid']} = $vid";
        }
        $dk = "{$n['dk']} AND {$n['ngay']} >= ? AND {$n['ngay']} < ?$loc";
        $gop = $gopNgay && in_array($n['loai'], ['B', 'V', 'K'], true);
        $sql = $gop
            ? "SELECT {$n['pid']} AS pid, {$n['vid']} AS vid, DATE({$n['ngay']}) AS ngay, MIN({$n['ma']}) AS ma, MAX({$n['ma']}) AS ma2, COUNT(DISTINCT {$n['ma']}) AS so, SUM({$n['sl']}) AS sl, 0 AS gt, '' AS dg, '' AS gc FROM {$n['bang']} WHERE $dk GROUP BY pid, vid, DATE({$n['ngay']})"
            : "SELECT {$n['pid']} AS pid, {$n['vid']} AS vid, {$n['ngay']} AS ngay, {$n['ma']} AS ma, {$n['ma']} AS ma2, 1 AS so, {$n['sl']} AS sl, {$n['gt']} AS gt, {$n['dg']} AS dg, {$n['gc']} AS gc FROM {$n['bang']} {$n['noi']} WHERE $dk";
        $st = $pdo->prepare($sql);
        $st->execute($khoang);
        foreach ($st->fetchAll() as $r) {
            $k = $r['pid'] . ':' . $r['vid'];
            if (!isset($soKho['hang'][$k])) continue;
            $t = strtotime($r['ngay']);
            $dong[$k][] = ['luc' => $gop ? date('Y-m-d 23:59:59', $t) : (string) $r['ngay'], 'ngay' => date('Y-m-d', $t), 'ky' => (int) date('Y', $t) * 100 + (int) ceil((int) date('n', $t) / 3) * 10 + 1,
                'loai' => $n['loai'], 'ma' => $r['ma'], 'ma2' => $r['ma2'], 'so' => (int) $r['so'], 'sl' => (float) $r['sl'], 'gt' => (float) $r['gt'], 'dg' => trim((string) $r['dg']), 'gc' => trim((string) $r['gc'])];
        }
    }
    foreach ($dong as $k => &$ds) {
        usort($ds, static fn($x, $y) => [$x['luc'], isset(SO_KHO_NHAP[$x['loai']]) ? 0 : 1, $x['ma']] <=> [$y['luc'], isset(SO_KHO_NHAP[$y['loai']]) ? 0 : 1, $y['ma']]);
        $con = [];
        $cuoi = [];
        foreach ($soKho['hang'][$k]['ky'] as $ky => $x) {
            foreach ($x['gt'] as $loai => $v) $con[$ky][$loai] = $v;
        }
        foreach ($ds as $i => &$d) {
            $ky = $soKho['hang'][$k]['ky'][$d['ky']] ?? null;
            if ($ky === null) continue;
            if ($d['loai'] === 'S') $d['gt'] = ($ky['sl']['S'] ?? 0.0) > 0 ? round($d['sl'] * $ky['gt']['S'] / $ky['sl']['S']) : 0.0;
            elseif (!in_array($d['loai'], ['N', 'T'], true)) $d['gt'] = round($d['sl'] * $ky['gia']);
            $con[$d['ky']][$d['loai']] = ($con[$d['ky']][$d['loai']] ?? 0.0) - $d['gt'];
            $cuoi[$d['ky']][$d['loai']] = $i;
        }
        unset($d);
        foreach ($con as $ky => $x) {
            foreach ($x as $loai => $v) {
                if (abs($v) < 0.5) continue;
                if (isset($cuoi[$ky][$loai])) $ds[$cuoi[$ky][$loai]]['gt'] += $v;
                else $ds[] = ['luc' => '9999', 'ngay' => '', 'ky' => $ky, 'loai' => $loai, 'ma' => '', 'ma2' => '', 'so' => 1, 'sl' => 0.0, 'gt' => $v, 'dg' => 'chênh lệch giá trả NCC, tồn âm', 'gc' => ''];
            }
        }
    }
    unset($ds);
    return $dong;
}

// ===== Chi phi hop ly (S2c, to quyet toan) =====

const MUC_CHI_PHI = [
    'a' => 'Chi phí nguyên liệu, vật liệu, nhiên liệu, năng lượng, hàng hóa sử dụng vào sản xuất, kinh doanh',
    'b' => 'Chi phí tiền lương, tiền công, các khoản phụ cấp, bảo hiểm bắt buộc và các khoản chi trả cho người lao động',
    'c' => 'Chi phí khấu hao tài sản cố định phục vụ cho hoạt động sản xuất, kinh doanh',
    'd' => 'Chi phí dịch vụ mua ngoài như điện, nước, điện thoại, internet, vận chuyển, thuê tài sản, sửa chữa, bảo dưỡng',
    'dd' => 'Chi phí trả lãi tiền vay vốn sản xuất, kinh doanh',
    'e' => 'Các khoản chi khác phục vụ trực tiếp hoạt động sản xuất, kinh doanh',
];

/** Nhom chi phi cua phan mem (cashbook_entries.expense_group) thuoc muc nao cua so S2c / to 02/CNKD-TNCN-QTT. */
function mucChiPhi(?string $nhom): string
{
    return ['SALARY' => 'b', 'RENT' => 'd', 'UTILITY' => 'd', 'TRANSPORT' => 'd', 'MARKETING' => 'd', 'REPAIR' => 'd', 'FEE' => 'd', 'INTEREST' => 'dd'][(string) $nhom] ?? 'e';
}

/** Khau hao va phan bo tra truoc da trich trong cac thang cua ky: ['ASSET' => [[ten, thang, tien]], 'ITEM' => [...]]. */
function trichTrongKy(PDO $pdo, int $tenantId, string $tu, string $den): array
{
    $st = $pdo->prepare(
        "SELECT e.source, e.period, e.amount, COALESCE(a.name, i.name) AS ten FROM allocation_entries e
         LEFT JOIN fixed_assets a ON e.source = 'ASSET' AND a.id = e.source_id LEFT JOIN allocation_items i ON e.source = 'ITEM' AND i.id = e.source_id
         WHERE e.tenant_id = ? AND e.period BETWEEN ? AND ? AND (e.source = 'ASSET' OR i.kind = 'PREPAID') ORDER BY e.period, ten"
    );
    $st->execute([$tenantId, substr($tu, 0, 7), substr($den, 0, 7)]);
    $kq = ['ASSET' => [], 'ITEM' => []];
    foreach ($st->fetchAll() as $r) $kq[$r['source']][] = [(string) $r['ten'], $r['period'], (float) $r['amount']];
    return $kq;
}

/**
 * Chi phi hop ly trong ky theo 6 muc a-e cua S2c. Muc (a) = gia tri hang xuat ban (tru hang khach tra) + vat tu, qua tang kem don, lay tu so S2d.
 * Chi khoan chi da danh dau "duoc tru" moi duoc tinh. Hang huy, thieu kiem kho, gia von khai cho dich vu KHONG tu tinh (can ho so, chung tu), chi bao o 'ngoai'.
 */
function chiPhiHopLyKy(PDO $pdo, int $tenantId, string $tu, string $den): array
{
    $g = tinhSoKho($pdo, $tenantId, $tu, $den)['tong']['gt'];
    $hangBan = ($g['B'] ?? 0.0) + ($g['X'] ?? 0.0) - ($g['K'] ?? 0.0);
    $vatTu = $g['V'] ?? 0.0;
    $trich = trichTrongKy($pdo, $tenantId, $tu, $den);
    $khauHao = array_sum(array_column($trich['ASSET'], 2));
    $traTruoc = array_sum(array_column($trich['ITEM'], 2));
    $muc = ['a' => $hangBan + $vatTu, 'b' => 0.0, 'c' => $khauHao, 'd' => 0.0, 'dd' => 0.0, 'e' => $traTruoc];
    $sau = date('Y-m-d', strtotime($den . ' +1 day'));
    $cn = dsChiNhanhThue($pdo, $tenantId);
    $st = $pdo->prepare("SELECT ce.expense_group AS nhom, ce.deductible AS dt, SUM(ce.amount) AS tien, COUNT(*) AS so FROM cashbook_entries ce
        WHERE ce.branch_id IN ($cn) AND ce.created_at >= ? AND ce.created_at < ? AND " . dieuKienChiKinhDoanh() . ' GROUP BY ce.expense_group, ce.deductible');
    $st->execute([$tu, $sau]);
    $chi = ['duoc' => 0.0, 'khong' => 0.0, 'chua' => 0.0, 'chua_so' => 0];
    foreach ($st->fetchAll() as $r) {
        if ($r['dt'] === null) { $chi['chua'] += (float) $r['tien']; $chi['chua_so'] += (int) $r['so']; }
        elseif ((int) $r['dt'] === 1) { $chi['duoc'] += (float) $r['tien']; $muc[mucChiPhi($r['nhom'])] += (float) $r['tien']; }
        else $chi['khong'] += (float) $r['tien'];
    }
    $st = $pdo->prepare("SELECT COALESCE(SUM(oi.cost_price * oi.quantity), 0) FROM orders o JOIN order_items oi ON oi.order_id = o.id JOIN products p ON p.id = oi.product_id
        WHERE o.branch_id IN ($cn) AND o.created_at >= ? AND o.created_at < ? AND o.status NOT IN ('CANCELLED','DRAFT') AND p.product_type = 'SERVICE' AND oi.cost_price > 0");
    $st->execute([$tu, $sau]);
    return ['muc' => $muc, 'tong' => array_sum($muc), 'hang_ban' => $hangBan, 'vat_tu' => $vatTu, 'khau_hao' => $khauHao, 'tra_truoc' => $traTruoc, 'trich' => $trich,
        'chi_duoc_tru' => $chi['duoc'], 'chi_khong_tru' => $chi['khong'], 'chua_phan_loai_tien' => $chi['chua'], 'chua_phan_loai_so' => $chi['chua_so'],
        'ngoai' => ['huy' => $g['H'] ?? 0.0, 'thieu' => $g['M'] ?? 0.0, 'dich_vu' => (float) $st->fetchColumn()]];
}

// ===== Lich nghia vu thue =====

/**
 * Lich han khai, nop thue cua mot nam: [khoa danh dau da nop, han, viec, co phai lam khong, ghi chu].
 * - Khai quy: ngay cuoi thang dau quy sau, bat dau tu quy doanh thu luy ke vuot 1 ty (ND 68/2026 Dieu 8, 10).
 * - Thong bao doanh thu nam 01/TKN-CNKD: 31/01 nam sau, danh cho ho tu 1 ty tro xuong.
 * - Quyet toan TNCN 02/CNKD-TNCN-QTT: 31/03 nam sau, danh cho ho tinh TNCN theo thu nhap.
 */
function lichHanThue(int $nam, float $doanhThuNam, ?int $quyDau, string $nhomThue): array
{
    $sau = $nam + 1;
    $ds = [];
    foreach ([1 => "$nam-04-30", 2 => "$nam-07-31", 3 => "$nam-10-31", 4 => "$sau-01-31"] as $q => $han) {
        $ds[] = [$nam . 'Q' . $q, $han, "Khai và nộp thuế GTGT, TNCN Quý $q/$nam (mẫu 01/CNKD)", $quyDau !== null && $q >= $quyDau,
            $quyDau === null ? 'chỉ khi doanh thu vượt 1 tỷ' : 'trước quý doanh thu vượt 1 tỷ'];
    }
    $ds[] = [$nam . 'N', "$sau-01-31", "Thông báo doanh thu năm $nam (mẫu 01/TKN-CNKD)", $doanhThuNam <= THUE_NGUONG, 'chỉ hộ có doanh thu năm từ 1 tỷ trở xuống'];
    $ds[] = [$nam . 'QT', "$sau-03-31", "Quyết toán thuế TNCN năm $nam (mẫu 02/CNKD-TNCN-QTT)", $doanhThuNam > THUE_NGUONG && $nhomThue === '3', 'chỉ hộ tính TNCN theo thu nhập'];
    return array_map(static fn($x) => ['key' => $x[0], 'han' => $x[1], 'ten' => $x[2], 'bat_buoc' => $x[3], 'ghi_chu' => $x[4], 'xong' => getSetting('tax_done_' . $x[0], '')], $ds);
}

/** Cac viec phai lam cua nam $nam con han trong nam sau: to khai quy 4, thong bao doanh thu, quyet toan. Nam do chua ban gi, hoac truoc 2026 (chua khai theo mau nay) thi khong co. */
function viecThueConLaiCuaNam(PDO $pdo, int $tenantId, int $nam): array
{
    $thang = $nam < 2026 ? [] : doanhThuThangNganh($pdo, $tenantId, $nam);
    $tong = array_sum(array_map('array_sum', $thang));
    if ($tong <= 0) return [];
    $quyDau = thueTyLeCaNam($thang, true, doanhThuGiamThang($pdo, $tenantId, $nam))['quy_dau'];
    return array_values(array_filter(lichHanThue($nam, $tong, $quyDau, getSetting('accounting_tax_group', '2') === '3' ? '3' : '2'),
        static fn($h) => $h['bat_buoc'] && $h['han'] > "$nam-12-31"));
}

/** Viec khai thue den han trong 20 ngay toi hoac qua han chua qua 30 ngay ma chua danh dau da nop. Ngoai cac khoang do khong tinh doanh thu nen khong lam cham trang chu. */
function viecThueSapDenHan(PDO $pdo, int $tenantId): array
{
    $tu = date('Y-m-d', strtotime('-30 days'));
    $den = date('Y-m-d', strtotime('+20 days'));
    $gan = static fn(array $h): bool => $h['bat_buoc'] && !$h['xong'] && $h['han'] >= $tu && $h['han'] <= $den;
    $kq = [];
    foreach ([(int) date('Y') - 1, (int) date('Y')] as $nam) {
        if ($nam < 2026 || !array_filter(array_merge(lichHanThue($nam, THUE_NGUONG + 1, 1, '3'), lichHanThue($nam, 0, null, '2')), $gan)) continue;
        $thang = doanhThuThangNganh($pdo, $tenantId, $nam);
        $tong = array_sum(array_map('array_sum', $thang));
        if ($tong <= 0) continue;
        $quyDau = thueTyLeCaNam($thang, true, doanhThuGiamThang($pdo, $tenantId, $nam))['quy_dau'];
        array_push($kq, ...array_filter(lichHanThue($nam, $tong, $quyDau, getSetting('accounting_tax_group', '2') === '3' ? '3' : '2'), $gan));
    }
    return $kq;
}
