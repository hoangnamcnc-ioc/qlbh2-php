<?php
/**
 * Ten tieng Viet cua tung thao tac trong activity_logs va cach doc cot chi tiet (luu dang "order_id=12 amount=50000").
 * Dung cho trang Nhat ky hoat dong (activity_log.php) va Xuat / nhap file (file_logs.php).
 */
require_once __DIR__ . '/inc_functions.php';

const NHOM_THAO_TAC = [
    'Tài khoản' => [
        'LOGIN' => 'Đăng nhập', 'LOGOUT' => 'Đăng xuất', 'UNLOCK' => 'Mở khóa màn hình', 'PASSWORD_CHANGE' => 'Tự đổi mật khẩu',
        'PASSWORD_RESET_REQUEST' => 'Xin đặt lại mật khẩu', 'PASSWORD_RESET_DONE' => 'Đặt lại mật khẩu qua email', 'USER_RESET_PASSWORD' => 'Đặt lại mật khẩu nhân viên',
        'USER_CREATE' => 'Tạo tài khoản', 'USER_TOGGLE' => 'Khóa/mở khóa tài khoản', 'USER_ROLE_CHANGE' => 'Đổi vai trò/chi nhánh', 'USER_PAY_CHANGE' => 'Đổi lương/giờ, hoa hồng',
        'CUSTOM_ROLE_CREATE' => 'Tạo vai trò tùy chỉnh', 'CUSTOM_ROLE_UPDATE' => 'Sửa vai trò tùy chỉnh', 'CUSTOM_ROLE_DELETE' => 'Xóa vai trò tùy chỉnh',
        'TENANT_SIGNUP' => 'Đăng ký cửa hàng', 'RENEWAL_REQUEST' => 'Yêu cầu gia hạn',
    ],
    'Bán hàng, khách hàng' => [
        'ORDER_CANCEL' => 'Hủy đơn hàng', 'ORDER_RETURN' => 'Nhận hàng trả lại', 'ORDER_EDIT_ITEMS' => 'Sửa hàng trong đơn', 'ORDER_ADVANCE' => 'Chuyển bước đơn hàng',
        'ORDER_REVERT' => 'Lùi bước đơn hàng', 'ORDER_COPY' => 'Sao chép đơn', 'ORDER_PAY' => 'Thu tiền đơn hàng', 'CUSTOMER_DEBT_PAY' => 'Thu nợ khách hàng', 'CUSTOMER_DEBT_ADJUST' => 'Điều chỉnh nợ khách hàng', 'PAYMENT_REMINDED' => 'Nhắc khách trả tiền', 'SHOP_ORDER_CREATE' => 'Khách đặt online', 'POS_SWITCH_BRANCH' => 'Đổi chi nhánh bán hàng',
        'QUOTE_CREATE' => 'Lập báo giá', 'QUOTE_STATUS' => 'Đổi trạng thái báo giá', 'QUOTE_CONVERT' => 'Chuyển báo giá thành đơn', 'QUOTE_DELETE' => 'Xóa báo giá',
        'SHIPMENT_RECONCILE' => 'Đối soát COD', 'GIFT_REDEEM' => 'Đổi điểm lấy quà', 'COUPON_TOGGLE' => 'Bật/tắt mã giảm giá', 'PROMOTION_TOGGLE' => 'Bật/tắt khuyến mại',
        'SALES_TARGET' => 'Đặt mục tiêu doanh thu',
    ],
    'Hàng hóa, kho' => [
        'PRODUCT_UPDATE' => 'Đổi giá, ngừng bán sản phẩm', 'INVENTORY_SET' => 'Sửa số tồn', 'STOCK_TAKE_BALANCE' => 'Cân bằng phiếu kiểm', 'STOCK_WRITE_OFF' => 'Xuất hủy hàng', 'STOCK_TRANSFER_RECEIVE' => 'Nhận hàng chuyển kho',
        'STOCK_TRANSFER_CANCEL' => 'Hủy phiếu chuyển kho', 'SUPPLIER_RETURN_CREATE' => 'Trả hàng nhà cung cấp', 'REORDER_CREATE_PO' => 'Tạo đơn đặt hàng nhập từ gợi ý',
        'BATCH_CREATE' => 'Thêm lô hàng', 'BATCH_DELETE' => 'Xóa lô hàng', 'PRODUCTION' => 'Lập phiếu sản xuất', 'RECIPE_SAVE' => 'Lưu công thức sản xuất',
        'SHELF_RESTOCK' => 'Đưa hàng ra kệ', 'AUTO_RULE_ADD' => 'Thêm vật tư, quà kèm đơn', 'AUTO_RULE_TOGGLE' => 'Bật/tắt vật tư, quà kèm đơn',
        'AUTO_RULE_DELETE' => 'Xóa vật tư, quà kèm đơn', 'AUTO_MIN_STOCK' => 'Đặt tồn tối thiểu tự động',
        'PRODUCT_BULK_DEACTIVATE' => 'Ngừng bán hàng loạt', 'VARIANT_DELETE' => 'Xóa/ngừng bán biến thể', 'SUPPLIER_EDIT' => 'Sửa nhà cung cấp',
    ],
    'Tiền, chi phí, công nợ' => [
        'CASHBOOK_ADD' => 'Nhập phiếu thu/chi tay', 'CASHBOOK_VOID' => 'Hủy phiếu thu/chi', 'EXPENSE_ADD' => 'Thêm khoản chi phí', 'EXPENSE_CLASSIFY' => 'Phân loại khoản chi',
        'RECURRING_ADD' => 'Thêm khoản chi định kỳ', 'RECURRING_TOGGLE' => 'Bật/tắt khoản chi định kỳ', 'RECURRING_DELETE' => 'Xóa khoản chi định kỳ', 'RECURRING_RUN' => 'Tạo phiếu chi định kỳ', 'CASH_COUNT' => 'Kiểm đếm tiền mặt',
        'SUPPLIER_DEBT_PAY' => 'Trả nợ nhà cung cấp', 'SUPPLIER_DEBT_ADJUST' => 'Điều chỉnh nợ nhà cung cấp', 'STOCK_RECEIPT_PAY' => 'Trả tiền phiếu nhập', 'BANK_TX_ASSIGN' => 'Gán giao dịch ngân hàng cho đơn',
        'ASSET_ADD' => 'Thêm tài sản', 'ASSET_DISPOSE' => 'Thanh lý tài sản', 'ASSET_DELETE' => 'Xóa tài sản', 'ALLOC_ADD' => 'Thêm khoản phân bổ', 'ALLOC_DELETE' => 'Xóa khoản phân bổ', 'ALLOC_POST' => 'Trích khấu hao, phân bổ',
    ],
    'Thuế, sổ sách' => [
        'BOOKS_LOCK' => 'Khóa sổ', 'BOOKS_UNLOCK' => 'Mở khóa sổ', 'INVOICE_ADD' => 'Ghi hóa đơn vào sổ', 'INVOICE_VOID' => 'Đánh dấu hóa đơn hủy', 'INVOICE_DELETE' => 'Xóa hóa đơn khỏi sổ',
        'TAX_GROUP' => 'Đổi cách nộp thuế TNCN', 'TAX_LINE' => 'Đổi ngành nghề tính thuế', 'TAX_VAT_CUT' => 'Bật/tắt giảm 20% thuế GTGT', 'TAX_DONE' => 'Đánh dấu đã nộp thuế',
        'TAX_INFO' => 'Sửa thông tin người nộp thuế', 'TAX_BANK' => 'Sửa số tài khoản khai thuế', 'OTHER_TAX_ADD' => 'Ghi sổ thuế khác', 'OTHER_TAX_DELETE' => 'Xóa dòng sổ thuế khác',
        'TAX_RATE_CREATE' => 'Tạo mức thuế', 'TAX_RATE_TOGGLE' => 'Bật/tắt mức thuế',
    ],
    'Nhân sự' => [
        'ATTENDANCE_SAVE' => 'Ghi chấm công', 'ATTENDANCE_DELETE' => 'Xóa chấm công', 'ATTENDANCE_SELF_IN' => 'Tự chấm công vào', 'ATTENDANCE_SELF_OUT' => 'Tự chấm công ra',
        'ATTENDANCE_GPS_CONFIG' => 'Đặt vị trí chấm công', 'ATTENDANCE_IP_LOCK_CONFIG' => 'Đặt mạng được chấm công', 'WORK_SCHEDULE_CREATE' => 'Xếp lịch làm việc',
        'WORK_SCHEDULE_DELETE' => 'Xóa lịch làm việc', 'LEAVE_REQUEST' => 'Xin nghỉ phép', 'LEAVE_CANCEL' => 'Rút đơn nghỉ phép', 'LEAVE_APPROVE' => 'Duyệt nghỉ phép', 'LEAVE_REJECT' => 'Từ chối nghỉ phép', 'HR_PROFILE' => 'Sửa hồ sơ nhân sự',
    ],
    'Cấu hình' => [
        'STORE_SETTINGS_UPDATE' => 'Sửa thông tin cửa hàng', 'SALES_SETTINGS_UPDATE' => 'Sửa cấu hình bán hàng', 'INVENTORY_SETTINGS_UPDATE' => 'Sửa cấu hình kho',
        'PAYMENT_SETTINGS_UPDATE' => 'Sửa tài khoản nhận tiền', 'DISPLAY_SETTINGS_UPDATE' => 'Sửa giao diện', 'ONLINE_SHOP_SETTINGS_UPDATE' => 'Sửa đặt hàng online',
        'SHIPPING_SETTINGS_SAVE' => 'Sửa phí giao hàng', 'MARKETING_SETTINGS_SAVE' => 'Sửa kênh marketing', 'EXPIRY_WARN_DAYS_UPDATE' => 'Sửa số ngày báo hết hạn',
        'BANK_WEBHOOK_KEY_REGEN' => 'Đổi khóa nhận báo có ngân hàng', 'BRANCH_CREATE' => 'Tạo chi nhánh', 'BRANCH_UPDATE' => 'Sửa chi nhánh', 'BRANCH_TOGGLE' => 'Bật/tắt chi nhánh',
        'CHANNEL_CREATE' => 'Tạo kênh bán hàng', 'CHANNEL_TOGGLE' => 'Bật/tắt kênh bán hàng', 'ORDER_SOURCE_CREATE' => 'Tạo nguồn bán hàng', 'ORDER_SOURCE_TOGGLE' => 'Bật/tắt nguồn bán hàng',
        'CANCEL_REASON_CREATE' => 'Tạo lý do hủy trả', 'CANCEL_REASON_TOGGLE' => 'Bật/tắt lý do hủy trả', 'CUSTOMER_TIER_CREATE' => 'Tạo hạng khách hàng', 'CUSTOMER_TIER_TOGGLE' => 'Bật/tắt hạng khách hàng',
        'GIFT_CREATE' => 'Tạo quà đổi điểm', 'GIFT_TOGGLE' => 'Bật/tắt quà đổi điểm', 'DEMO_DATA_CREATE' => 'Tạo dữ liệu mẫu', 'DEMO_DATA_WIPE' => 'Xóa dữ liệu mẫu',
    ],
    'Xuất, nhập file' => [
        'EXPORT_PRODUCTS' => 'Xuất sản phẩm', 'IMPORT_PRODUCTS' => 'Nhập sản phẩm', 'IMPORT_INVENTORY' => 'Nhập tồn kho', 'EXPORT_CUSTOMERS' => 'Xuất khách hàng', 'IMPORT_CUSTOMERS' => 'Nhập khách hàng',
        'EXPORT_ORDERS' => 'Xuất đơn hàng', 'EXPORT_SALES_REPORT' => 'Xuất báo cáo bán hàng', 'EXPORT_EXPENSES' => 'Xuất chi phí', 'EXPORT_INVOICES' => 'Xuất sổ hóa đơn',
        'EXPORT_DEBT_REPORT' => 'Xuất công nợ', 'EXPORT_ASSETS' => 'Xuất tài sản, phân bổ', 'EXPORT_REORDER_SUGGESTIONS' => 'Xuất gợi ý nhập hàng', 'EXPORT_ACCOUNTING' => 'Xuất ước tính thuế',
        'EXPORT_SO_KE_TOAN' => 'Xuất sổ kế toán', 'EXPORT_S3A' => 'Xuất sổ thuế khác', 'EXPORT_TOKHAI' => 'Xuất tờ khai thuế', 'TENANT_EXPORT' => 'Tải toàn bộ dữ liệu cửa hàng',
        'IMPORT_FROM_SOFT' => 'Nhập từ QLBH-SOFT', 'BACKUP' => 'Sao lưu dữ liệu', 'BACKUP_DOWNLOAD' => 'Tải bản sao lưu',
    ],
];

/** Viec quan tri phan mem: chi tai khoan quan tri he thong (cua hang #1) moi co. */
const THAO_TAC_QUAN_TRI = [
    'SUPER_ADMIN_TENANT_TOGGLE' => 'Khóa/mở khóa cửa hàng', 'SUPER_ADMIN_TENANT_UPGRADE' => 'Chuyển sang trả phí', 'SUPER_ADMIN_TENANT_EXTEND' => 'Gia hạn dùng thử',
    'SUPER_ADMIN_TENANT_SET_TRIAL_END' => 'Đặt ngày hết dùng thử', 'SUPER_ADMIN_TENANT_EXTEND_PAID' => 'Gia hạn trả phí', 'SUPER_ADMIN_TENANT_SET_PAID_UNTIL' => 'Đặt ngày hết trả phí',
    'SUPER_ADMIN_TENANT_PAID_UNLIMITED' => 'Cho dùng không thời hạn', 'SUPER_ADMIN_RENEWAL_RESOLVE' => 'Xử lý yêu cầu gia hạn', 'SUPER_ADMIN_PAYMENT_LINK_CREATE' => 'Tạo link trả phí',
];

function tenThaoTac(string $ma): string
{
    foreach (NHOM_THAO_TAC as $nhom) if (isset($nhom[$ma])) return $nhom[$ma];
    return (THAO_TAC_QUAN_TRI + ['ASSISTANT_ASK' => 'Hỏi trợ lý', 'PAYMENT_SUCCESS' => 'Trả phí phần mềm', 'PAYMENT_SUCCESS_IPN' => 'Trả phí phần mềm'])[$ma] ?? $ma;
}

/** Cac dong ghi truoc 12/2026 con ma tieng Anh, chu khong dau. */
function chuCuTrongNhatKy(string $thaoTac, string $s): string
{
    $ma = match (true) {
        str_starts_with($thaoTac, 'EXPENSE_') => nhomChiPhi(),
        $thaoTac === 'STOCK_WRITE_OFF' => LY_DO_XUAT_HUY,
        $thaoTac === 'HR_PROFILE' => loaiHopDong(),
        $thaoTac === 'LEAVE_REQUEST' => ['ANNUAL' => 'Phép năm', 'SICK' => 'Nghỉ ốm', 'UNPAID' => 'Nghỉ không lương', 'OTHER' => 'Việc riêng, khác'],
        $thaoTac === 'QUOTE_STATUS' => ['SENT' => 'đã gửi khách', 'ACCEPTED' => 'khách đồng ý', 'REJECTED' => 'khách từ chối', 'DRAFT' => 'về nháp'],
        $thaoTac === 'ALLOC_ADD' => ['PREPAID' => 'chi phí trả trước:', 'DEFERRED' => 'doanh thu nhận trước:'],
        $thaoTac === 'AUTO_RULE_ADD' => ['GIFT' => 'quà tặng,', 'CONSUMABLE' => 'vật tư,'],
        str_contains($thaoTac, 'INVOICE') => ['SALE' => 'bán ra', 'PURCHASE' => 'mua vào'],
        default => [],
    };
    if ($ma) $s = preg_replace_callback('/(?<![\w-])[A-Z]{3,}(?![\w-])/', static fn($m) => $ma[$m[0]] ?? $m[0], $s);
    $s = preg_replace_callback('/ ton (-?[\d.]+) -> (-?[\d.]+)/', static fn($m) => ' tồn ' . fmtQty($m[1]) . ' → ' . fmtQty($m[2]), $s);
    return match ($thaoTac) {
        'ATTENDANCE_IP_LOCK_CONFIG' => ['ip_toggle' => 'bật/tắt', 'ip_add' => 'thêm mạng', 'ip_remove' => 'bỏ mạng'][$s] ?? $s,
        'TAX_DONE' => strtr($s, [' undone' => ': bỏ đánh dấu đã nộp', ' done' => ': đã nộp']),
        'TAX_INFO', 'TAX_BANK' => str_starts_with($s, 'cap nhat') ? '' : $s,
        default => strtr($s, ['gia thanh/don vi=' => 'giá thành/đơn vị ', 'tu don ' => 'từ đơn ', 'cach nop TNCN theo thu nhap' => 'theo thu nhập', 'cach nop TNCN ' => '',
            '(tu ho so nhan su)' => '(từ hồ sơ nhân sự)', ' phieu ' => ', phiếu ', 'chia ton ' => 'chia tồn ', 'dich vu ' => 'dịch vụ ', ', nhom hang ' => ', nhóm hàng ']),
    };
}

/** Doi cot chi tiet sang tieng Viet: ma so thanh ten (chi tra trong cua hang $tenantId), ngay, tien, trang thai. Tra ve [id dong => chu]. */
function docChiTietNhatKy(PDO $pdo, int $tenantId, array $logs): array
{
    $quaChiNhanh = ' JOIN branches b ON b.id = t.branch_id WHERE b.tenant_id = ?';
    $quaChiNhanhXuat = ' JOIN branches b ON b.id = t.from_branch_id WHERE b.tenant_id = ?';
    // khoa => [nhan, bang, cot ten, dieu kien cua hang]
    $bang = [
        'order_id' => ['đơn', 'orders', 'code', $quaChiNhanh], 'receipt_id' => ['phiếu nhập', 'stock_receipts', 'code', $quaChiNhanh],
        'user_id' => ['nhân viên', 'users', 'name', ''], 'supplier_id' => ['nhà cung cấp', 'suppliers', 'name', ''], 'product_id' => ['hàng', 'products', 'name', ''],
        'variant_id' => ['biến thể', 'product_variants', 'name', ''], 'branch_id' => ['chi nhánh', 'branches', 'name', ''], 'customer_id' => ['khách', 'customers', 'name', ''],
        'custom_role_id' => ['vai trò riêng', 'custom_roles', 'name', ''],
    ];
    $cungNghia = ['user' => 'user_id', 'branch' => 'branch_id', 'p' => 'product_id'];
    $theoThaoTac = [   // "id=5" la ma cua bang nao thi tuy thao tac
        'BRANCH_TOGGLE' => ['branches', 'name', ''], 'CANCEL_REASON_TOGGLE' => ['cancel_reasons', 'name', ''], 'ORDER_SOURCE_TOGGLE' => ['order_sources', 'name', ''],
        'CHANNEL_TOGGLE' => ['sales_channels', 'name', ''], 'COUPON_TOGGLE' => ['coupons', 'code', ''], 'CUSTOMER_TIER_TOGGLE' => ['customer_tiers', 'name', ''],
        'GIFT_TOGGLE' => ['gifts', 'name', ''], 'PROMOTION_TOGGLE' => ['promotions', 'name', ''], 'TAX_RATE_TOGGLE' => ['tax_rates', 'name', ''],
        'STOCK_TAKE_BALANCE' => ['stock_takes', 'code', $quaChiNhanh], 'STOCK_TRANSFER_RECEIVE' => ['stock_transfers', 'code', $quaChiNhanhXuat], 'STOCK_TRANSFER_CANCEL' => ['stock_transfers', 'code', $quaChiNhanhXuat],
    ];
    $cua = static function (string $khoa, string $thaoTac) use ($bang, $cungNghia, $theoThaoTac): ?array {
        if ($khoa === 'id') return isset($theoThaoTac[$thaoTac]) ? ['', ...$theoThaoTac[$thaoTac]] : null;
        return $bang[$cungNghia[$khoa] ?? $khoa] ?? null;
    };

    // Gom ma so theo bang roi tra ten mot lan cho moi bang
    $can = $ten = [];
    foreach ($logs as $l) {
        preg_match_all('/\b([a-z_]+)=(\d+)\b/', (string) $l['detail'], $m, PREG_SET_ORDER);
        foreach ($m as [, $khoa, $so]) {
            if ((int) $so <= 0 || !($b = $cua($khoa, $l['action']))) continue;
            $can[$b[1]]['nguon'] = $b;
            $can[$b[1]]['id'][(int) $so] = true;
        }
    }
    foreach ($can as $tenBang => ['nguon' => [, , $cot, $dk], 'id' => $id]) {
        $st = $pdo->prepare("SELECT t.id, t.$cot AS ten FROM $tenBang t" . ($dk ?: ' WHERE t.tenant_id = ?') . ' AND t.id IN (' . implode(',', array_keys($id)) . ')');
        $st->execute([$tenantId]);
        $ten[$tenBang] = array_column($st->fetchAll(), 'ten', 'id');
    }

    $nhan = ['amount' => 'số tiền', 'book' => 'theo sổ', 'counted' => 'đếm được', 'hourly_wage' => 'lương/giờ', 'refund' => 'hoàn lại', 'total' => 'tổng', 'commission' => 'hoa hồng', 'qty' => 'số lượng',
        'n' => 'số lượng', 'min' => 'đơn từ', 'date' => 'ngày', 'days' => 'số ngày', 'role' => 'vai trò', 'created' => 'thêm mới', 'updated' => 'cập nhật', 'skipped' => 'bỏ qua', 'not_found' => 'không thấy mã',
        'so_dong' => 'số dòng', 'so_don' => 'số đơn', 'so_khu_vuc' => 'số khu vực', 'thu' => 'số khách còn nợ', 'tra' => 'số nhà cung cấp còn nợ', 'tu' => 'từ', 'den' => 'đến', 'nam' => 'năm', 'lot' => 'lô', 'code' => 'mã',
        'phone' => 'điện thoại', 'gift' => 'quà', 'points' => 'điểm', 'reason' => 'lý do', 'name' => 'tên', 'order' => 'đơn', 'tx' => 'giao dịch', 'perms' => 'quyền', 'email' => 'email', 'tenant' => 'cửa hàng', 'type' => 'loại',
        'phieu' => 'phiếu', 'ids' => 'mã hàng', 'months' => 'số tháng', 'req_id' => 'yêu cầu', 'allow_negative_stock' => 'cho bán âm kho'];
    $tien = ['amount', 'book', 'counted', 'hourly_wage', 'refund', 'total', 'min'];
    $quyen = PERMISSION_GROUPS + ['strict' => 'chỉ thấy phần được giao'];
    $kq = [];
    foreach ($logs as $l) {
        $s = chuCuTrongNhatKy($l['action'], (string) $l['detail']);
        $quanTri = isset(THAO_TAC_QUAN_TRI[$l['action']]);
        // Gia tri la so thi dung o khoang trang; la chu (ten co the nhieu tu) thi den khoa ke tiep
        $s = preg_replace_callback('/\b([a-z_]+)=(\d[\d.]*(?=[\s,]|$)|.*?(?=\s+[a-z_]+=|\s+[A-Z]+->|$))/', static function ($m) use ($cua, $l, $s, $ten, $nhan, $tien, $quyen, $quanTri) {
            [, $khoa, $v] = $m;
            if ($khoa === 'intent' || ($khoa === 'order_id' && str_contains($s, ' code='))) return '';
            if ($khoa === 'tenant_id') return $quanTri ? "cửa hàng #$v," : '';
            if ($b = $cua($khoa, $l['action'])) {
                if ($v === '0' || $v === '-') return '';
                $chu = $ten[$b[1]][(int) $v] ?? '#' . $v;
                return ($b[0] === '' || mb_stripos($chu, $b[0]) === 0 ? '' : $b[0] . ' ') . $chu . ',';   // ten da co chu "Chi nhánh" thi khong lap lai
            }
            if ($khoa === 'id') return str_contains($s, 'name=') ? '' : "#$v,";
            if (!isset($nhan[$khoa])) return $m[0];
            if ($khoa === 'role') $v = TEN_VAI_TRO[$v] ?? $v;
            if ($khoa === 'perms') $v = implode(', ', array_map(static fn($q) => $quyen[$q] ?? $q, explode(',', $v)));
            if ($khoa === 'commission') return "hoa hồng $v%,";
            if ($khoa === 'allow_negative_stock') $v = $v === '1' ? 'có' : 'không';
            if (in_array($khoa, $tien, true) && is_numeric($v)) $v = money((float) $v);
            return $nhan[$khoa] . ' ' . $v . ',';
        }, $s);
        $s = preg_replace_callback('/\b([A-Z]+)->([A-Z]+)\b/', static fn($m) => (TRANG_THAI_DON[$m[1]] ?? $m[1]) . ' → ' . (TRANG_THAI_DON[$m[2]] ?? $m[2]), $s);
        $s = preg_replace(['/(?<![\w-])(\d{4})-(\d{2})-(\d{2})(?![\w-])/', '/(?<![\w-])(\d{4})-(\d{2})(?![\w-])/'], ['$3/$2/$1', '$2/$1'], $s);
        $s = trim(preg_replace(['/\s+/', '/(,\s*)+,/', '/\s+,/'], [' ', ',', ','], $s), ' ,');
        // Viet hoa chu dau, tru khi dong bat dau bang email, ten file, ma
        $kq[$l['id']] = preg_match('/^\pL+([\s:,]|$)/u', $s) ? mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1) : $s;
    }
    return $kq;
}
