<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
requireRole('ADMIN', 'MANAGER');

$pdo = db();
$tenantId = currentTenantId();

$thang = $_GET['thang'] ?? date('Y-m');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $thang)) $thang = date('Y-m');

function tinhGioCong(?string $gioVao, ?string $gioRa): float
{
    if (!$gioVao || !$gioRa) return 0;
    [$hV, $mV] = array_map('intval', explode(':', $gioVao));
    [$hR, $mR] = array_map('intval', explode(':', $gioRa));
    $phut = ($hR * 60 + $mR) - ($hV * 60 + $mV);
    if ($phut == 0) return 0; // vao va ra cung phut = chua lam gi (khong tinh thanh 24 gio)
    if ($phut < 0) $phut += 24 * 60; // ca qua dem
    return $phut / 60;
}

// Nhan vien da khoa van phai tra luong thang con di lam: giu lai neu thang nay co cong, co don ban hoac co don bi tra hang.
$employeesStmt = $pdo->prepare(
    "SELECT u.id, u.name, u.hourly_wage, u.commission_percent, u.is_active FROM users u WHERE u.tenant_id = ? AND (u.is_active = 1
        OR EXISTS (SELECT 1 FROM attendance a WHERE a.tenant_id = u.tenant_id AND a.user_id = u.id AND a.work_date BETWEEN ? AND ?)
        OR (u.commission_percent > 0 AND EXISTS (SELECT 1 FROM orders o WHERE o.sold_by_id = u.id AND o.status = 'COMPLETED' AND o.created_at BETWEEN ? AND ?)))
     ORDER BY u.is_active DESC, u.name"
);
$cuoiThang = date('Y-m-t', strtotime("$thang-01"));
$employeesStmt->execute([$tenantId, "$thang-01", $cuoiThang, "$thang-01 00:00:00", "$cuoiThang 23:59:59"]);
$employees = $employeesStmt->fetchAll();

// Doanh so tinh hoa hong = doanh thu don da hoan thanh do chinh nhan vien ban ra TRU DI phan da
// bi tra lai trong thang - tranh tinh hoa hong tren doanh thu khach da tra hang, dung theo mau
// da ap dung o QLBH-SOFT. Loc them qua branches de dam bao dung tenant (phong thu du).
$revenueStmt = $pdo->prepare(
    "SELECT COALESCE(SUM(o.total_amount), 0) AS doanh_thu
     FROM orders o JOIN branches b ON b.id = o.branch_id
     WHERE o.sold_by_id = ? AND o.status = 'COMPLETED' AND DATE_FORMAT(o.created_at, '%Y-%m') = ? AND b.tenant_id = ?"
);
$returnStmt = $pdo->prepare(
    "SELECT COALESCE(SUM(r.refund_amount), 0) AS tra_hang
     FROM order_returns r
     JOIN orders o ON o.id = r.order_id
     JOIN branches b ON b.id = o.branch_id
     WHERE o.sold_by_id = ? AND DATE_FORMAT(r.created_at, '%Y-%m') = ? AND b.tenant_id = ?"
);
$attendanceStmt = $pdo->prepare(
    "SELECT time_in, time_out FROM attendance WHERE tenant_id = ? AND user_id = ? AND work_date LIKE ?"
);

$profStmt = $pdo->prepare('SELECT * FROM hr_profiles WHERE tenant_id = ?');
$profStmt->execute([$tenantId]);
$profiles = [];
foreach ($profStmt->fetchAll() as $pr) { $profiles[(int) $pr['user_id']] = $pr; }
$thamSo = thamSoLuong("$thang-01");

$rows = [];
$tongThucNhan = 0;
$tongBhNld = 0;
$tongThue = 0;
$tongLinh = 0;
$tongBhDn = 0;
foreach ($employees as $emp) {
    $revenueStmt->execute([$emp['id'], $thang, $tenantId]);
    $doanhThuGop = (float) $revenueStmt->fetch()['doanh_thu'];
    $returnStmt->execute([$emp['id'], $thang, $tenantId]);
    $traHang = (float) $returnStmt->fetch()['tra_hang'];
    $doanhSo = max(0, $doanhThuGop - $traHang);
    $hoaHong = $doanhSo * (float) $emp['commission_percent'] / 100;

    $attendanceStmt->execute([$tenantId, $emp['id'], $thang . '%']);
    $gioCong = 0;
    foreach ($attendanceStmt->fetchAll() as $a) {
        $gioCong += tinhGioCong($a['time_in'], $a['time_out']);
    }
    $luongGioThanhTien = round($gioCong * (float) $emp['hourly_wage']);
    $thucNhan = $luongGioThanhTien + $hoaHong;
    $tongThucNhan += $thucNhan;

    // Khau tru bao hiem va thue TNCN theo ho so nhan su (neu da khai). Chua co ho so thi khong khau tru.
    $pr = $profiles[(int) $emp['id']] ?? null;
    $bhNld = 0;
    $bhDn = 0;
    $thue = 0;
    // Thang khong co thu nhap nao (nghi ca thang) thi khong dong bao hiem thang do.
    if ($pr && (int) $pr['insured'] && (float) $pr['insured_salary'] > 0 && $thucNhan > 0) {
        $bh = tinhBaoHiem((float) $pr['insured_salary'], (int) $pr['region'], "$thang-01");
        $bhNld = $bh['nld'];
        $bhDn = $bh['dn'];
    }
    if ($pr && $pr['contract_type'] !== 'SEASONAL') {
        $giamTru = $thamSo['giam_tru_ban_than'] + (int) $pr['dependents'] * $thamSo['giam_tru_phu_thuoc'];
        $thue = thueTncnTienLuong(max(0.0, $thucNhan - $bhNld - $giamTru));
    } elseif ($pr) {
        // Thoi vu: khau tru 10% khi moi lan tra tu muc quy dinh neu khong co cam ket (don gian hoa, ke toan can doi chieu)
        $thue = $thucNhan >= $thamSo['khau_tru_10_tu'] ? (int) round($thucNhan * 0.10) : 0;
    }
    $linh = $thucNhan - $bhNld - $thue;
    $thieu = max(0.0, -$linh);   // luong thang khong du tru bao hiem: khong tra am, phan thieu ghi ro de thu lai
    $linh = max(0.0, $linh);
    $tongBhNld += $bhNld;
    $tongBhDn += $bhDn;
    $tongThue += $thue;
    $tongLinh += $linh;

    $rows[] = [
        'name' => $emp['name'], 'khoa' => !(int) $emp['is_active'], 'thieu' => $thieu, 'dong_bh' => $pr && (int) $pr['insured'],
        'gio_cong' => $gioCong,
        'hourly_wage' => (float) $emp['hourly_wage'],
        'luong_gio' => $luongGioThanhTien,
        'doanh_so' => $doanhSo,
        'commission_percent' => (float) $emp['commission_percent'],
        'hoa_hong' => $hoaHong,
        'thuc_nhan' => $thucNhan,
        'bh_nld' => $bhNld, 'bh_dn' => $bhDn, 'thue' => $thue, 'linh' => $linh, 'co_ho_so' => (bool) $pr,
    ];
}

require_once __DIR__ . '/inc_header.php';
?>

<h1 style="font-size:24px;font-weight:600;margin-bottom:4px;">Bảng lương</h1>
<p class="muted" style="margin:0 0 16px;font-size:13px;">
  Tổng thu nhập = giờ công trong tháng (lấy từ <a href="attendance.php?thang=<?= e($thang) ?>">bảng chấm công</a>) × lương/giờ + (doanh số bán trong tháng − hàng khách trả) × % hoa hồng.
  Thực lĩnh = tổng thu nhập − bảo hiểm − thuế TNCN. Không có lương cứng: ngày nào không chấm công thì tính 0 giờ.
  Lương/giờ và % hoa hồng của từng người đặt ở trang <?= hasRole('ADMIN') ? '<a href="users.php">Nhân viên và phân quyền</a>' : 'Nhân viên và phân quyền (chủ cửa hàng mở được)' ?>.
</p>

<div class="card" style="padding:0;overflow-x:auto;">
  <div style="padding:16px 16px 0;">
    <form method="get">
      <label style="display:block;font-size:12px;margin-bottom:2px;">Tháng</label>
      <input type="month" name="thang" value="<?= e($thang) ?>" class="input" style="max-width:180px;" onchange="this.form.submit()">
    </form>
  </div>
  <table class="xep-dt" style="margin-top:12px;" data-ten="0">
    <thead>
      <tr>
        <th>Họ tên</th><th class="text-right">Giờ công</th><th class="text-right">Lương/giờ</th>
        <th class="text-right">Thành tiền lương giờ</th><th class="text-right">Doanh số bán</th>
        <th class="text-right">% Hoa hồng</th><th class="text-right">Hoa hồng</th><th class="text-right">Tổng thu nhập</th>
        <th class="text-right">Trừ bảo hiểm</th><th class="text-right">Thuế TNCN</th><th class="text-right">Thực lĩnh</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$rows): ?><tr><td colspan="11" class="muted" style="text-align:center;padding:24px;">Chưa có nhân viên nào đang hoạt động.</td></tr><?php endif; ?>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= e($r['name']) ?><?php if ($r['khoa']): ?> <span class="badge badge-gray">Đã khóa</span><?php endif; ?></td>
          <td class="text-right"><?= soVn($r['gio_cong'], 1) ?></td>
          <td class="text-right muted"><?= money($r['hourly_wage']) ?></td>
          <td class="text-right"><?= money($r['luong_gio']) ?></td>
          <td class="text-right muted"><?= money($r['doanh_so']) ?></td>
          <td class="text-right muted"><?= soVn($r['commission_percent'], 1) ?>%</td>
          <td class="text-right"><?= money($r['hoa_hong']) ?></td>
          <td class="text-right"><?= money($r['thuc_nhan']) ?></td>
          <td class="text-right muted"><?= $r['bh_nld'] ? '− ' . money($r['bh_nld']) : (!$r['co_ho_so'] ? '<a href="nhan_su.php">chưa khai hồ sơ</a>' : ($r['dong_bh'] && $r['thuc_nhan'] <= 0 ? '<span title="Tháng không có thu nhập thì không đóng bảo hiểm tháng đó">không có công</span>' : '—')) ?></td>
          <td class="text-right muted"><?= $r['thue'] ? '− ' . money($r['thue']) : '—' ?></td>
          <td class="text-right" style="font-weight:700;color:#2563eb;"><?= money($r['linh']) ?><?php if ($r['thieu'] > 0): ?><div style="font-weight:400;font-size:11px;color:#b45309;">còn thiếu bảo hiểm <?= money($r['thieu']) ?></div><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
    <?php if ($rows): ?>
      <tfoot><tr style="border-top:1px solid #e2e8f0;"><td colspan="7" style="font-weight:700;">Tổng tháng <?= e(date('m/Y', strtotime("$thang-01"))) ?></td><td class="text-right" style="font-weight:700;"><?= money($tongThucNhan) ?></td><td class="text-right" style="font-weight:700;"><?= moneyDau($tongBhNld, '− ') ?></td><td class="text-right" style="font-weight:700;"><?= moneyDau($tongThue, '− ') ?></td><td class="text-right" style="font-weight:700;color:#2563eb;"><?= money($tongLinh) ?></td></tr></tfoot>
    <?php endif; ?>
  </table>
</div>

<?php if ($rows): ?>
<div class="card" style="margin-top:16px;max-width:760px;font-size:13px;">
  <b>Cửa hàng đóng thêm:</b> bảo hiểm phần của chủ <?= money($tongBhDn) ?>. Tổng chi phí nhân sự tháng này = tổng thu nhập + bảo hiểm phần của chủ = <b><?= money($tongThucNhan + $tongBhDn) ?></b>.
  <?php $kyLuong = date('m/Y', strtotime("$thang-01"));
  $ghi = static fn(string $nd, float $tien) => 'chi_phi.php?' . http_build_query(['reason' => $nd . ' tháng ' . $kyLuong, 'amount' => (int) round($tien), 'expense_group' => 'SALARY']) . '#ghi-chi'; ?>
  <?php if ($tongLinh + $tongBhNld + $tongBhDn + $tongThue > 0): ?>
  <div style="margin-top:10px;">Bảng lương chưa tự ghi sổ. Trả khoản nào thì bấm để ghi phiếu chi khoản đó, số liệu sẽ lên sổ quỹ và sổ chi phí S2c:</div>
  <div style="display:flex;gap:8px;flex-wrap:wrap;margin:8px 0 4px;">
    <?php foreach (['Trả lương nhân viên' => $tongLinh, 'Nộp bảo hiểm bắt buộc' => $tongBhNld + $tongBhDn, 'Nộp thuế TNCN khấu trừ của nhân viên' => $tongThue] as $nd => $tien): if ($tien <= 0) continue; ?>
      <a class="btn btn-secondary" href="<?= e($ghi($nd, $tien)) ?>"><?= e($nd) ?>: <?= money($tien) ?></a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <div class="muted" style="margin-top:6px;">
    Bảo hiểm người lao động 10,5% (BHXH 8%, BHYT 1,5%, BHTN 1%) trên lương đóng bảo hiểm trong hồ sơ nhân sự; thuế TNCN lũy tiến từng phần sau giảm trừ bản thân 15,5 triệu và người phụ thuộc 6,2 triệu/người.
    Lao động thời vụ khấu trừ 10% khi trả từ <?= money($thamSo['khau_tru_10_tu']) ?> đồng một lần, trừ khi có bản cam kết thu nhập chưa đến mức nộp thuế.
    Nhân viên chưa khai hồ sơ ở <a href="nhan_su.php">Hồ sơ nhân sự</a> thì chưa khấu trừ. Tham số theo quy định 2026, kế toán cần đối chiếu văn bản hiện hành trước khi trả lương.
    Lương của chủ hộ và thành viên trong hộ không được tính là chi phí khi nộp thuế theo thu nhập.
  </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/inc_footer.php'; ?>
