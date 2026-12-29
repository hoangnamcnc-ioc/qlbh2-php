<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
require_once __DIR__ . '/inc_demo.php';
$currentUser = requireLogin();

// $isManagerUp: ADMIN/MANAGER "that", doc lap voi trang dang xem - KHONG dung hasRole() truc
// tiep o day, vi hasRole() mo rong theo SCRIPT_NAME cua trang HIEN TAI (dung cho tung trang rieng
// le), trong khi menu can duyet dong thoi qua NHIEU nhom chuc nang khac trang dang mo. $canGroup()
// la nhung gi thuc su quyet dinh 1 nhom trong menu co hien hay khong: ADMIN/MANAGER that thay het,
// vai tro tuy chinh chi thay dung nhom quyen da duoc tich (xem custom_roles.php).
$isManagerUp = isManagerTier();
$canGroup = static fn(string $group): bool => $isManagerUp || userHasPermissionGroup($group);

$strictNoPos = !$isManagerUp && in_array('strict', currentUserPermissionGroups(), true) && !userHasPermissionGroup('pos');
$navGroups = [
    'Chức năng' => [
        'so_do_chuc_nang.php' => 'Sơ đồ chức năng',
        'huong_dan.php' => 'Hướng dẫn sử dụng',
        'cai_ung_dung.php' => 'Cài ứng dụng (Windows, Android, iOS)',
        '#goi-y' => 'Góp ý / Báo lỗi',
    ],
    'Tổng quan' => ['index.php' => 'Tổng quan'],
    'Bán hàng' => array_merge(
        [
            'pos.php' => 'Bán hàng (POS)',
            'ca_ban_hang.php' => 'Mở ca / đóng ca',
            'order_form.php' => 'Tạo đơn giao hàng',
            'orders.php' => 'Danh sách đơn hàng',
            'quotes.php' => 'Báo giá',
            'order_returns.php' => 'Đơn trả hàng',
            'don_cho_thanh_toan.php' => 'Đơn online chờ thanh toán',
            'shipments.php' => 'Vận chuyển',
        ],
        $canGroup('pos') ? ['channels.php' => 'Kênh bán hàng'] : []
    ),
    'Sản phẩm' => array_merge(
        [
            'products.php' => 'Danh sách sản phẩm',
            'inventory.php' => 'Quản lý kho',
        ],
        $canGroup('products') ? [
            'reorder_suggestions.php' => 'Gợi ý nhập hàng',
            'product_labels.php' => 'In tem giá / mã vạch',
            'stock_takes.php' => 'Kiểm hàng',
            'batches.php' => 'Lô hàng & hạn dùng',
            'xuat_huy.php' => 'Xuất hủy hàng',
            'san_xuat.php' => 'Sản xuất, giá thành',
            'ke_hang.php' => 'Kệ hàng, mã cân',
            'lich_kiem_kho.php' => 'Lịch kiểm kho',
            'vat_tu_qua.php' => 'Vật tư, quà tặng',
            'ton_cham.php' => 'Hàng tồn lâu / bán chậm',
            'kiem_tra_du_lieu.php' => 'Kiểm tra dữ liệu',
            'stock_transfers.php' => 'Chuyển hàng',
            'purchase_orders.php' => 'Đặt hàng nhập',
            'stock_receipts.php' => 'Nhập hàng',
            'suppliers.php' => 'Nhà cung cấp',
            'supplier_returns.php' => 'Trả hàng NCC',
            'price_adjustments.php' => 'Điều chỉnh giá vốn',
            'categories.php' => 'Danh mục',
            'brands.php' => 'Nhãn hiệu',
        ] : []
    ),
    'Khách hàng' => array_merge(
        ['customers.php' => 'Danh sách khách hàng', 'customer_debt_reminders.php' => 'Nhắc nợ khách hàng'],
        $canGroup('customers') ? ['groups.php' => 'Nhóm khách hàng'] : []
    ),
];
if ($canGroup('marketing')) {
    $navGroups['Marketing & Khuyến mại'] = [
        'campaigns.php' => 'Chiến dịch',
        'promotions.php' => 'Quản lý khuyến mại',
        'coupons.php' => 'Mã giảm giá',
    ];
}
if ($canGroup('warranty')) {
    $navGroups['Bảo hành'] = [
        'warranty_cards.php' => 'Phiếu bảo hành',
        'warranty_claims.php' => 'Yêu cầu bảo hành',
        'warranty_policies.php' => 'Chính sách bảo hành',
    ];
}
if ($canGroup('finance')) {
    $navGroups['Tài chính & Báo cáo'] = [
        'cashbook.php' => 'Sổ quỹ',
        'chi_phi.php' => 'Chi phí kinh doanh',
        'hoa_don.php' => 'Sổ hóa đơn',
        'chi_dinh_ky.php' => 'Chi định kỳ',
        'muc_tieu.php' => 'Mục tiêu doanh thu',
        'phan_bo.php' => 'Tài sản và phân bổ',
        'kiem_ke_quy.php' => 'Kiểm kê quỹ',
        'reports.php' => 'Báo cáo',
        'cong_no.php' => 'Công nợ phải thu / phải trả',
        'bank_reconcile.php' => 'Đối soát chuyển khoản',
        'doi_chieu.php' => 'Đối chiếu số liệu',
        'canh_bao.php' => 'Cảnh báo bất thường',
        'tro_ly.php' => 'Trợ lý hỏi đáp',
        'phan_tich.php' => 'Phân tích kinh doanh',
    ];
}
if ($canGroup('finance')) {
    $navGroups['Thuế'] = [
        'to_khai_thue.php' => 'Kê khai thuế',
        'accounting.php' => 'Ước tính thuế, lịch hạn',
        'so_ke_toan.php' => 'Sổ kế toán S1a–S2e',
        'thue_khac.php' => 'Sổ thuế khác (S3a)',
    ];
}
// "Nhan vien & phan quyen" (users.php) tach rieng, luon can hasRole('ADMIN') that (file do tu
// requireRole('ADMIN'), khong phai ADMIN+MANAGER) - de trong nhom 'hr' se cho ca vai tro tuy
// chinh chi duoc tich "Cham cong & bang luong" nhin thay muc quan ly tai khoan/phan quyen (roi
// bam vao thi bi chan 403), va truoc day ca MANAGER that cung bi vay du du hasRole('ADMIN')
// that su can thiet o file - tien the sua luon cho dung.
if ($canGroup('hr') || hasRole('ADMIN')) {
    $navGroups['Nhân sự'] = array_merge(
        hasRole('ADMIN') ? ['users.php' => 'Nhân viên & phân quyền'] : [],
        $canGroup('hr') ? [
            'attendance.php' => 'Chấm công',
            'work_schedules.php' => 'Lịch làm việc',
            'nhan_su.php' => 'Hồ sơ nhân sự',
            'payroll.php' => 'Bảng lương',
        ] : []
    );
}
if (hasRole('ADMIN')) {
    $navGroups['Cấu hình'] = [
        'settings.php' => 'Cấu hình',
        'shipping_settings.php' => 'Cấu hình giao hàng',
        'marketing_settings.php' => 'Cấu hình kênh marketing',
        'custom_roles.php' => 'Vai trò tùy chỉnh',
        'import_from_soft.php' => 'Nhập từ QLBH-SOFT',
        'du_lieu_mau.php' => 'Dữ liệu mẫu',
        'tenant_export.php' => 'Xuất dữ liệu của tôi',
        'gia_han.php' => 'Yêu cầu gia hạn',
    ];
    // Chi ADMIN cua tenant #1 (chu so huu KT-SOFT) moi thay muc quan tri he thong va sao luu toan
    // bo DB - day la cong cu van hanh nen tang, khong phai nghiep vu cua 1 cua hang thong thuong.
    if ((int) ($currentUser['tenant_id'] ?? 0) === 1) {
        $navGroups['Cấu hình']['backup.php'] = 'Sao lưu dữ liệu (toàn hệ thống)';
        $navGroups['Cấu hình']['super_admin_tenants.php'] = 'Quản trị hệ thống (KT-SOFT)';
    }
}

// Muc ca nhan (cham cong, nghi phep cua toi) gop vao nhom Nhan su: ai cung thay, muc quan ly chi hien voi nguoi co quyen
$navGroups['Nhân sự'] = array_merge($navGroups['Nhân sự'] ?? [], ['cham_cong_cua_toi.php' => 'Chấm công & lương của tôi', 'nghi_phep.php' => 'Nghỉ phép']);
if ($strictNoPos) {
    unset($navGroups['Bán hàng']);
}
if (!$isManagerUp && in_array('strict', currentUserPermissionGroups(), true)) {
    if (!userHasPermissionGroup('customers') && !userHasPermissionGroup('pos')) { unset($navGroups['Khách hàng']); }
    if (!userHasPermissionGroup('warranty') && !userHasPermissionGroup('pos')) { unset($navGroups['Bảo hành']); }
}
// Gop man hinh tuong tu: cac trang phu van truy cap duoc (qua thanh tab o dau trang chinh) nhung khong con
// chiem 1 dong rieng o menu ben trai. $allNavFiles giu day du de thanh tab biet nguoi dung duoc mo trang nao.
$allNavFiles = [];
foreach ($navGroups as $lk) {
    foreach ($lk as $f => $t) {
        $allNavFiles[$f] = true;
    }
}
// Thu tu menu theo nhom chuc nang: dau quay (ban hang, khach, khuyen mai, bao hanh) -> hang hoa kho -> tai chinh, thue -> nhan su -> he thong
$thuTuNhom = ['Chức năng', 'Tổng quan', 'Bán hàng', 'Khách hàng', 'Marketing & Khuyến mại', 'Bảo hành', 'Sản phẩm', 'Tài chính & Báo cáo', 'Thuế', 'Nhân sự', 'Cấu hình'];
$sapXep = [];
foreach ($thuTuNhom as $tn) { if (isset($navGroups[$tn])) $sapXep[$tn] = $navGroups[$tn]; }
foreach ($navGroups as $tn => $lk) { if (!isset($sapXep[$tn])) $sapXep[$tn] = $lk; }
$navGroups = $sapXep;
$navGroupsFull = $navGroups; // day du truoc khi gop trang vao tab (dung cho so do nghiep vu tung nhom)
$menuAlias = [
    'order_returns.php' => 'orders.php', 'don_cho_thanh_toan.php' => 'orders.php', 'shipments.php' => 'orders.php', 'quotes.php' => 'orders.php',
    'phan_bo.php' => 'chi_phi.php', 'kiem_ke_quy.php' => 'chi_phi.php', 'hoa_don.php' => 'chi_phi.php', 'chi_dinh_ky.php' => 'chi_phi.php', 'accounting.php' => 'to_khai_thue.php', 'so_ke_toan.php' => 'to_khai_thue.php', 'thue_khac.php' => 'to_khai_thue.php', 'muc_tieu.php' => 'reports.php',
    'doi_chieu.php' => 'canh_bao.php', 'bank_reconcile.php' => 'canh_bao.php',
    'phan_tich.php' => 'reports.php', 'tro_ly.php' => 'reports.php',
    'brands.php' => 'categories.php',
    'coupons.php' => 'promotions.php', 'campaigns.php' => 'promotions.php',
    'batches.php' => 'inventory.php', 'ton_cham.php' => 'inventory.php', 'xuat_huy.php' => 'inventory.php', 'san_xuat.php' => 'inventory.php', 'ke_hang.php' => 'inventory.php', 'lich_kiem_kho.php' => 'inventory.php', 'vat_tu_qua.php' => 'inventory.php',
];
// Nhac no khach da gop vao trang Cong no: nguoi co nhom Tai chinh khong can muc rieng
if (isset($allNavFiles['cong_no.php'])) {
    unset($navGroups['Khách hàng']['customer_debt_reminders.php']);
}
$menuRename = [
    'orders.php' => 'Đơn hàng, báo giá, trả hàng, vận chuyển', 'chi_phi.php' => 'Chi phí, hóa đơn, tài sản, kiểm kê quỹ', 'channels.php' => 'Kênh & nguồn bán hàng',
    'canh_bao.php' => 'Kiểm soát số liệu', 'reports.php' => 'Báo cáo & phân tích',
    'categories.php' => 'Danh mục & nhãn hiệu', 'promotions.php' => 'Khuyến mại, mã giảm giá, chiến dịch',
    'inventory.php' => 'Kho: tồn, lô hạn, xuất hủy',
];
foreach ($navGroups as $gl => $lk) {
    foreach ($lk as $f => $t) {
        if (isset($menuAlias[$f]) && isset($lk[$menuAlias[$f]])) {
            unset($navGroups[$gl][$f]);
        } elseif (isset($menuRename[$f]) && ($f !== 'channels.php' || true)) {
            $navGroups[$gl][$f] = $menuRename[$f];
        }
    }
}
$groupIcons = [
    'Chức năng' => '🧭',
    'Tổng quan' => '📊',
    'Bán hàng' => '🛒',
    'Sản phẩm' => '📦',
    'Khách hàng' => '👤',
    'Marketing & Khuyến mại' => '📣',
    'Bảo hành' => '🛡️',
    'Tài chính & Báo cáo' => '💰',
    'Thuế' => '🏛️',
    'Nhân sự' => '🧑‍💼',
    'Cá nhân' => '🙋',
    'Cấu hình' => '⚙️',
];

$currentFile = basename($_SERVER['SCRIPT_NAME']);
$navCurrent = $menuAlias[$currentFile] ?? $currentFile;
$storeLogo = getSetting('store_logo', '');
$brandColor = getSetting('brand_color', '#2563eb');
$brandColorDark = darkenColor($brandColor, 15);

// Canh bao con lai bao nhieu ngay dung thu - chi hien voi ADMIN/MANAGER (nguoi co the quyet
// dinh nang cap), tranh lam phien CASHIER voi thong tin ho khong xu ly duoc. Khong tinh lai o
// checkTrialExpiry() vi ham do chi chan truy cap, khong luu lai so ngay con lai cho UI dung.
$trialDaysLeft = null;
if ($isManagerUp) {
    $tenantRow = db()->prepare('SELECT plan, trial_ends_at FROM tenants WHERE id = ?');
    $tenantRow->execute([$currentUser['tenant_id']]);
    $tenantRow = $tenantRow->fetch();
    if ($tenantRow && $tenantRow['plan'] === 'TRIAL' && $tenantRow['trial_ends_at']) {
        $trialDaysLeft = (int) ceil((strtotime($tenantRow['trial_ends_at']) - time()) / 86400);
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>QLBH-CLOUD - Quản lý bán hàng</title>
<link rel="manifest" href="manifest.webmanifest">
<meta name="theme-color" content="#2563eb">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="QLBH-CLOUD">
<?php if ($storeLogo): ?><link rel="icon" href="uploads/store/<?= e($storeLogo) ?>"><?php else: ?><link rel="icon" type="image/png" sizes="32x32" href="img/logo-32.png"><link rel="apple-touch-icon" href="img/logo.png"><?php endif; ?>
<style>
  :root { --brand: <?= e($brandColor) ?>; --brand-dark: <?= e($brandColorDark) ?>; }
  * { box-sizing: border-box; }
  body { margin: 0; font-family: -apple-system, Segoe UI, Roboto, sans-serif; background: #f8fafc; color: #1e293b; }
  a { color: var(--brand); text-decoration: none; }
  a:hover { text-decoration: underline; }
  .layout { display: flex; min-height: 100vh; }
  .sidebar { width: 250px; flex-shrink: 0; background: #0f172a; color: #cbd5e1; min-height: 100vh; padding: 8px 10px 24px; }
  .sidebar .brand { padding: 12px 10px 16px; font-size: 20px; font-weight: 700; color: #fff; }
  .sidebar .nav-item { display: block; border-radius: 8px; padding: 9px 12px; font-size: 14px; font-weight: 500; color: #cbd5e1; margin-bottom: 2px; }
  .sidebar .nav-item:hover { background: #1e293b; color: #fff; text-decoration: none; }
  .sidebar .nav-item.active { background: var(--brand); color: #fff; }
  .sidebar .group-toggle { display: flex; align-items: center; justify-content: space-between; border-radius: 8px; padding: 9px 12px; font-size: 14px; font-weight: 500; color: #cbd5e1; cursor: pointer; user-select: none; margin-bottom: 2px; }
  .sidebar .group-toggle:hover { background: #1e293b; color: #fff; }
  .sidebar .group-toggle .chevron { font-size: 26px; line-height: 1; color: #94a3b8; transition: transform .15s; }
  .sidebar .group-toggle:hover .chevron { color: #fff; }
  .sidebar .group-toggle.has-active .chevron { color: #cbd5e1; }
  .sidebar .group-toggle.open .chevron { transform: rotate(90deg); }
  .sidebar .nav-icon { display: inline-block; width: 22px; font-size: 16px; text-align: center; margin-right: 4px; }
  .sidebar .group-toggle.has-active { color: #fff; }
  .sidebar .submenu { display: none; margin: 0 0 4px 12px; padding-left: 10px; border-left: 1px solid #1e293b; }
  .sidebar .submenu.open { display: block; }
  .sidebar .submenu a { display: block; border-radius: 6px; padding: 7px 10px; font-size: 13px; color: #94a3b8; margin-bottom: 1px; }
  .sidebar .submenu a:hover { background: #1e293b; color: #fff; text-decoration: none; }
  .sidebar .submenu a.active { background: var(--brand); color: #fff; }
  .main { flex: 1; min-width: 0; }
  .topbar { height: 56px; background: #fff; border-bottom: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: flex-end; gap: 12px; padding: 0 24px; }
  .trial-banner { background: #eff6ff; border-bottom: 1px solid #bfdbfe; color: #1e40af; font-size: 13px; padding: 8px 24px; display: flex; align-items: center; gap: 10px; }
  .trial-banner a { color: #1e40af; font-weight: 600; text-decoration: underline; margin-left: auto; }
  .trial-banner-urgent { background: #fef2f2; border-bottom-color: #fecaca; color: #b91c1c; }
  .trial-banner-urgent a { color: #b91c1c; }
  .content { padding: 24px; }
  /* Dau trang (tieu de + nhom nut): thieu cho thi nhom nut xuong dong, khong ep chu thanh cot doc */
  .content div[style*="justify-content:space-between"]:has(> h1), .content div[style*="justify-content:space-between"]:has(> div > h1) { flex-wrap: wrap; gap: 10px 12px; }
  .content div[style*="justify-content:space-between"]:has(> h1) > div, .content div[style*="justify-content:space-between"]:has(> div > h1) > div { flex-wrap: wrap; }
  .content div:has(> h1) .btn { white-space: nowrap; }
  .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 16px; }
  a.card:hover { border-color: #93c5fd; background: #f8fafc; text-decoration: none; }
  table { width: 100%; border-collapse: collapse; font-size: 14px; }
  th { text-align: left; font-size: 11px; text-transform: uppercase; color: #64748b; background: #f8fafc; padding: 10px 12px; }
  td { padding: 10px 12px; border-top: 1px solid #f1f5f9; }
  tr:hover td { background: #f8fafc; }
  .btn { display: inline-block; background: var(--brand); color: #fff; border: none; border-radius: 6px; padding: 8px 16px; font-size: 14px; cursor: pointer; }
  .btn:hover { background: var(--brand-dark); text-decoration: none; }
  .btn-secondary { background: #f1f5f9; color: #334155; }
  .btn-secondary:hover { background: #e2e8f0; }
  .btn-danger { background: #dc2626; }
  .input, select { width: 100%; border: 1px solid #cbd5e1; border-radius: 6px; padding: 8px 12px; font-size: 14px; }
  label { display: block; font-size: 13px; font-weight: 500; margin-bottom: 4px; color: #334155; }
  .field { margin-bottom: 16px; }
  .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
  .grid-2:has(> .field) { row-gap: 0; }
  .alert { padding: 10px 14px; border-radius: 6px; font-size: 14px; margin-bottom: 16px; }
  .alert-error { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; }
  .alert-success { background: #f0fdf4; border: 1px solid #bbf7d0; color: #15803d; }
  .alert-warning { background: #fffbeb; border: 1px solid #fde68a; color: #92400e; }
  .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 12px; }
  td .badge { white-space: nowrap; }
  .badge-green { background: #d1fae5; color: #047857; }
  .badge-red { background: #fee2e2; color: #b91c1c; }
  .badge-gray { background: #f1f5f9; color: #475569; }
  .text-right { text-align: right; }
  .text-center { text-align: center; }
  .muted { color: #64748b; }
  [hidden] { display: none !important; }
  .content .tab-chon { display: none; }

  /* Responsive - man hinh dien thoai */
  .hamburger { display: none; background: none; border: none; font-size: 22px; cursor: pointer; color: #334155; padding: 4px 8px; margin-right: auto; }
  .sidebar-overlay { display: none; }
  @media (max-width: 860px) {
    .layout { display: block; }
    .hamburger { display: inline-block; }
    .sidebar {
      position: fixed; top: 0; left: 0; height: 100vh; z-index: 200; width: 250px;
      transform: translateX(-100%); transition: transform .2s ease; overflow-y: auto;
    }
    .sidebar.open { transform: translateX(0); }
    .sidebar-overlay.show { display: block; position: fixed; inset: 0; background: rgba(15,23,42,.5); z-index: 150; }
    .main { width: 100%; }
    .topbar { flex-wrap: wrap; height: auto; min-height: 56px; padding: 10px 14px; gap: 8px; }
    .content { padding: 14px; }
    .grid-2 { grid-template-columns: minmax(0, 1fr); }
    .grid-2 > * { min-width: 0; }
    table { display: block; overflow-x: auto; white-space: nowrap; }
    :where(.content [style*="overflow-x:auto"]) > table:only-child { display: table; }   /* the bao da keo ngang duoc: bang it cot trai kin be ngang the */
    /* Bang it cot (nhan va so tien, viec va tinh trang): xuong dong trong o de khong phai keo ngang */
    .bang-gon { display: table; white-space: normal; }
    .bang-gon td, .bang-gon th { padding: 8px 6px; }
    .bang-gon td.text-right { white-space: nowrap; }
  }
  @media (max-width: 640px) {
    /* Bang co nut thao tac: moi dong thanh mot khoi, thay du cac o, khong phai keo ngang moi thay nut. Nhan cua o lay tu tieu de cot (inc_footer.php). */
    .content table.xep-dt { display: block; white-space: normal; overflow: visible; }
    .xep-dt thead { display: none; }
    .xep-dt tbody, .xep-dt tfoot { display: block; }
    .xep-dt tr { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 16px; padding: 12px; border-top: 1px solid #e2e8f0; }
    .xep-dt tbody tr:first-child { border-top: 0; }
    .xep-dt td { display: block; border: 0; padding: 0; text-align: left !important; max-width: 100%; min-width: 0; }
    .xep-dt td:empty { display: none; }
    .xep-dt td[colspan], .xep-dt td.xep-ten, .xep-dt td.xep-day, .xep-dt td:has(form) { flex: 1 1 100%; }
    .xep-dt td.xep-ten { order: -1; font-weight: 600; }
    .xep-dt td.xep-ten > div { font-weight: 400; }
    .xep-dt td[data-nhan]:not(.xep-ten)::before { content: attr(data-nhan) ':'; margin-right: 5px; font-size: 12px; font-weight: 400; color: #64748b; font-family: -apple-system, Segoe UI, Roboto, sans-serif; }
    .xep-dt td:has(form)::before { display: block; margin-bottom: 3px; }
    .xep-dt td:has(form[style*="inline-flex"]) { flex: 0 1 auto; }
    .xep-dt td:has(form[style*="inline-flex"])::before { display: inline; }
    .xep-dt .quick-toggle::after { content: ' Xem nhanh'; }
    .xep-dt td:not(.xep-day) > .input { width: auto; max-width: 140px; }
    .xep-dt a.remove { display: inline-block; padding: 6px 8px; }
  }
  @media (max-width: 860px) {
    .tab-dai { display: none !important; }
    .content .tab-chon { display: block; margin: 0 0 14px; font-weight: 600; background: #fff; }
    /* Hang bo loc / nut xep ngang cho xuong dong, luoi 2 cot xep thanh 1 cot (tranh tran ngang tren dien thoai) */
    .content form[style*="display:flex"] { flex-wrap: wrap; }
    .content [style*="grid-template-columns:2fr 1fr"], .content [style*="grid-template-columns:1fr 1fr;gap:24px"] { grid-template-columns: minmax(0, 1fr) !important; }
    /* O nhap duoi 16px: iPhone tu phong to trang moi lan cham vao. Nut thap duoi 34px: kho bam trung */
    .content input:not([type=checkbox]):not([type=radio]):not([type=range]):not([type=color]):not([type=file]), .content select, .content textarea, #fbModal .input, #qs-input { font-size: 16px !important; }
    .content input[type=file] { max-width: 100%; }
    .content .btn { min-height: 34px; }
    .content a.btn { padding-top: 8px !important; padding-bottom: 8px !important; }
    .topbar button, .topbar a { padding-top: 6px !important; padding-bottom: 6px !important; }
    .trial-banner { flex-wrap: wrap; padding: 8px 14px; }
    #qs-open .qs-chu { display: none; }
  }
</style>
</head>
<body>
<div class="layout">
  <aside class="sidebar">
    <div class="brand" style="display:flex;align-items:center;gap:8px;">
      <?php if ($storeLogo): ?><img src="uploads/store/<?= e($storeLogo) ?>" alt="" style="width:28px;height:28px;object-fit:contain;border-radius:6px;background:#fff;"><?php else: ?><img src="img/logo-64.png" alt="KT-SOFT" style="width:28px;height:28px;border-radius:6px;"><?php endif; ?>
      <span>QLBH-CLOUD</span>
    </div>
    <?php foreach ($navGroups as $label => $links): ?>
      <?php $hasActive = array_key_exists($navCurrent, $links) || $label === 'Chức năng' || ($currentFile === 'nhom.php' && ($_GET['g'] ?? '') === $label); ?>
      <?php $coSoDo = !in_array($label, ['Chức năng', 'Cá nhân'], true); ?>
      <?php $groupIcon = $groupIcons[$label] ?? '•'; ?>
      <?php if (count($links) > 1): ?>
        <div class="group-toggle<?= $hasActive ? ' open has-active' : '' ?>"<?= $coSoDo ? ' onclick="location.href=\'nhom.php?g=' . e(rawurlencode($label)) . '\'"' : ' onclick="toggleGroup(this)"' ?>>
          <span><span class="nav-icon"><?= $groupIcon ?></span><?= e($label) ?></span>
          <span class="chevron" <?= $coSoDo ? 'onclick="event.stopPropagation();toggleGroup(this.parentNode)" title="Mở rộng, thu gọn"' : '' ?>>▸</span>
        </div>
        <div class="submenu<?= $hasActive ? ' open' : '' ?>">
          <?php foreach ($links as $file => $text): ?>
            <?php if ($file === '#goi-y'): ?>
              <a href="#" onclick="var b=document.getElementById('fbToggleBtn'); if (b) b.click(); return false;"><?= e($text) ?></a>
            <?php else: ?>
              <a href="<?= e($file) ?>" class="<?= $navCurrent === $file ? 'active' : '' ?>"><?= e($text) ?></a>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <?php foreach ($links as $file => $text): ?>
          <a href="<?= e($file) ?>" class="nav-item <?= $navCurrent === $file ? 'active' : '' ?>"><span class="nav-icon"><?= $groupIcon ?></span><?= e($text) ?></a>
        <?php endforeach; ?>
      <?php endif; ?>
    <?php endforeach; ?>
  </aside>
  <div class="sidebar-overlay" onclick="toggleSidebar()"></div>
  <script>
    function toggleGroup(el) {
      el.classList.toggle('open');
      el.nextElementSibling.classList.toggle('open');
    }
    function toggleSidebar() {
      document.querySelector('.sidebar').classList.toggle('open');
      document.querySelector('.sidebar-overlay').classList.toggle('show');
    }
  </script>
  <div class="main">
    <div class="topbar">
      <button type="button" class="hamburger" onclick="toggleSidebar()" aria-label="Mở menu">☰</button>
      <span><?= e($currentUser['name']) ?> · <span class="muted"><?= e(tenVaiTro($currentUser)) ?></span></span>
      <form method="post" action="lock.php" style="display:inline;margin:0;"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="lock"><button type="submit" style="background:none;border:0;padding:0;font:inherit;color:#64748b;cursor:pointer;">🔒 Khóa màn hình</button></form>
      <a href="change_password.php" style="color:#64748b;">Đổi mật khẩu</a>
      <a href="#" id="fbToggleBtn" style="color:#64748b;">💬 Góp ý / Báo lỗi</a>
      <a href="logout.php" style="color:#64748b;">Đăng xuất</a>
    </div>
    <?php if ($trialDaysLeft !== null): ?>
      <div class="trial-banner <?= $trialDaysLeft <= 3 ? 'trial-banner-urgent' : '' ?>">
        <?php if ($trialDaysLeft <= 0): ?>
          <span>⏳ Bản dùng thử đã hết hạn hôm nay.</span>
        <?php elseif ($trialDaysLeft === 1): ?>
          <span>⏳ Bản dùng thử QLBH-CLOUD còn <b>1 ngày</b> — sắp hết hạn.</span>
        <?php else: ?>
          <span>⏳ Bản dùng thử QLBH-CLOUD còn <b><?= $trialDaysLeft ?> ngày</b>.</span>
        <?php endif; ?>
        <a href="gia_han.php">Yêu cầu gia hạn →</a>
      </div>
    <?php endif; ?>
    <?php if (($currentUser['role'] ?? '') === 'ADMIN' && $currentFile !== 'du_lieu_mau.php' && cuaHangDangDungDuLieuMau((int) $currentUser['tenant_id'])): ?>
      <div class="trial-banner" style="background:#fffbeb;border-bottom-color:#fde68a;color:#92400e;">
        <span>🧪 Cửa hàng đang dùng <b>dữ liệu mẫu</b> để tham khảo — đơn, khách, kho bạn thấy là dữ liệu giả.</span>
        <a href="du_lieu_mau.php" style="color:#92400e;">Xóa dữ liệu mẫu, bắt đầu chính thức →</a>
      </div>
    <?php endif; ?>
    <div class="content">
