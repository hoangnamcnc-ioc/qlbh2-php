<?php
/**
 * Mở gói form nhiều dòng (inc_form.php gói lại vì PHP chỉ nhận max_input_vars trường, phần dư mất âm thầm).
 * Trả dữ liệu về đúng dạng $_POST thường: a, a[], a[khoa], a[k1][k2]. Không đi qua parse_str vì hàm này cũng bị giới hạn.
 */
function moGoiForm(): void
{
    if (!isset($_POST['qlbh_goi']) || !is_string($_POST['qlbh_goi'])) return;
    $ds = json_decode($_POST['qlbh_goi'], true);
    $_POST = [];
    if (!is_array($ds)) return;
    foreach ($ds as $m) {
        if (!is_array($m) || count($m) !== 2 || !is_string($m[0] ?? null) || !is_string($m[1] ?? null)) continue;
        if (!preg_match('/^([^\[\]]+)((?:\[[^\[\]]*\])*)$/', $m[0], $t)) continue;
        preg_match_all('/\[([^\[\]]*)\]/', $t[2], $k);
        $o = &$_POST[$t[1]];
        foreach ($k[1] as $khoa) {
            if (!is_array($o)) $o = [];
            if ($khoa === '') { $o[] = null; $o = &$o[array_key_last($o)]; } else { $o = &$o[$khoa]; }
        }
        $o = $m[1];
        unset($o);
    }
}
moGoiForm();

// Khong trang nao nhan tham so dia chi dang mang (?q[]=1): bo di de khong gay loi kieu du lieu
$_GET = array_filter($_GET, 'is_scalar');

/**
 * Bat che do kiem tra chat cua MySQL cho lan luu nay: gia tri qua dai/qua lon thi bao loi (loiDeHieu), khong am tham cat cut roi luu.
 * May chu that mac dinh khong bat. Goi sau khi kiem tra CSRF; webhook ngan hang va tac vu cron khong goi de khong lo khoan nao.
 */
function batKiemTraChat(): void
{
    db()->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
}

/**
 * Câu báo lỗi cho người dùng đọc. Lỗi nghiệp vụ (RuntimeException tự viết) giữ nguyên lời; lỗi cơ sở dữ liệu
 * (PDOException cũng là RuntimeException) thì đổi sang câu dễ hiểu, không để lộ câu lệnh SQL.
 */
function loiDeHieu(Throwable $ex): string
{
    if (!$ex instanceof PDOException) {
        return $ex instanceof Error ? 'Có lỗi xảy ra, dữ liệu chưa được lưu. Vui lòng thử lại.' : $ex->getMessage();
    }
    error_log((string) $ex);
    $m = $ex->getMessage();
    $cot = preg_match("/for column '([^']+)'/", $m, $t) ? $t[1] : '';
    $ten = ['name' => 'Tên', 'full_name' => 'Họ tên', 'phone' => 'Số điện thoại', 'code' => 'Mã', 'sku' => 'Mã SKU', 'barcode' => 'Mã vạch', 'unit' => 'Đơn vị tính',
        'note' => 'Ghi chú', 'address' => 'Địa chỉ', 'email' => 'Email', 'reason' => 'Lý do', 'description' => 'Diễn giải', 'recipient_name' => 'Tên người nhận',
        'lot_number' => 'Số lô', 'reference_no' => 'Số chứng từ', 'tax_code' => 'Mã số thuế', 'quantity' => 'Số lượng', 'qty' => 'Số lượng', 'amount' => 'Số tiền',
        'cost_price' => 'Giá vốn', 'sell_price' => 'Giá bán', 'opening_cash' => 'Tiền đầu ca', 'hourly_wage' => 'Lương giờ', 'rate_percent' => 'Phần trăm',
        'min_spend' => 'Mức chi tiêu', 'points_required' => 'Số điểm', 'duration_months' => 'Số tháng', 'discount_value' => 'Mức giảm', 'work_date' => 'Ngày',
        'entry_date' => 'Ngày', 'count_date' => 'Ngày', 'invoice_date' => 'Ngày hóa đơn', 'due_date' => 'Hạn trả', 'expiry_date' => 'Hạn dùng'][$cot] ?? '';
    $o = $ten !== '' ? 'Ô "' . $ten . '"' : 'Có ô';
    return match ((int) ($ex->errorInfo[1] ?? 0)) {
        1406 => $o . ' nhập quá dài, vui lòng rút ngắn rồi lưu lại.',
        1264, 1690 => $o . ' có số quá lớn hoặc không hợp lệ, vui lòng kiểm tra lại (có thể máy quét đã quét mã vạch vào ô số).',
        1292, 1366, 1411 => $o . ' có ngày giờ hoặc số không hợp lệ, vui lòng kiểm tra lại.',
        1062 => 'Dữ liệu bị trùng với mục đã có, vui lòng kiểm tra lại.',
        1451, 1452 => 'Mục này đang được dùng ở nơi khác hoặc không còn tồn tại, vui lòng tải lại trang.',
        1205, 1213 => 'Hệ thống đang bận xử lý thao tác khác, vui lòng thử lại sau vài giây.',
        default => 'Có lỗi khi lưu dữ liệu, vui lòng thử lại.',
    };
}

/** Lỗi không trang nào bắt: thay trang trắng bằng lời giải thích và nút quay lại (trình duyệt giữ nguyên dữ liệu đã nhập). */
function trangLoiChung(Throwable $ex): void
{
    if (!$ex instanceof PDOException) error_log((string) $ex);
    $loi = loiDeHieu($ex);
    if (!$ex instanceof PDOException) $loi = 'Có lỗi xảy ra, vui lòng thử lại.';
    if (PHP_SAPI === 'cli') { fwrite(STDERR, $ex . "\n"); exit(1); }
    while (ob_get_level() > 0) ob_end_clean();
    $maLoi = $ex instanceof PDOException && in_array((int) ($ex->errorInfo[1] ?? 0), [1406, 1264, 1690, 1292, 1366, 1411, 1062], true) ? 422 : 500;
    trangBaoLoi($loi, $maLoi);
}

/** Trang báo lỗi dùng chung (hoặc JSON nếu do script gọi). Bấm quay lại thì inc_form.php điền lại dữ liệu vừa nhập. */
function trangBaoLoi(string $loi, int $maLoi): never
{
    if (!headers_sent()) http_response_code($maLoi);
    $json = str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'json') || ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'empty';
    foreach (headers_list() as $h) if (stripos($h, 'content-type: application/json') === 0) $json = true;
    if ($json) {
        if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => $loi], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!headers_sent()) header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Chưa thực hiện được</title></head>'
        . '<body style="margin:0;font-family:-apple-system,Segoe UI,Roboto,sans-serif;background:#f8fafc;color:#1e293b;"><div style="max-width:460px;margin:12vh auto 0;padding:24px;">'
        . '<div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:24px;"><h1 style="font-size:20px;margin:0 0 10px;">Chưa thực hiện được</h1>'
        . '<p style="font-size:15px;line-height:1.5;margin:0 0 18px;">' . e($loi) . '</p>'
        . '<button type="button" onclick="try{sessionStorage.setItem(\'qlbh_form_loi\',\'1\')}catch(e){}history.back()" style="background:#2563eb;color:#fff;border:0;border-radius:6px;padding:10px 18px;font-size:15px;cursor:pointer;">← Quay lại sửa</button> '
        . '<a href="index.php" style="margin-left:12px;font-size:14px;color:#2563eb;">Về trang chủ</a></div></div></body></html>';
    exit;
}
set_exception_handler('trangLoiChung');

/** Lưu 1 ảnh tải lên vào uploads/$thuMuc. Trả về [tên file, null] hoặc [null, câu báo lỗi]; [null, null] nếu không chọn ảnh. */
function luuAnhTaiLen(?array $f, string $thuMuc, string $tienTo): array
{
    $ma = $f['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($ma === UPLOAD_ERR_NO_FILE) return [null, null];
    if ($ma === UPLOAD_ERR_INI_SIZE || $ma === UPLOAD_ERR_FORM_SIZE || ($ma === UPLOAD_ERR_OK && $f['size'] > 3 * 1024 * 1024)) {
        return [null, 'Ảnh quá lớn (tối đa 3MB), vui lòng chọn ảnh nhỏ hơn.'];
    }
    if ($ma !== UPLOAD_ERR_OK) return [null, 'Tải ảnh lên không thành công, vui lòng thử lại.'];
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][(string) mime_content_type($f['tmp_name'])] ?? null;
    if ($ext === null) return [null, 'Tệp này không phải ảnh JPG, PNG hoặc WEBP.'];
    $dir = __DIR__ . '/uploads/' . $thuMuc;
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $ten = $tienTo . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $ten)) return [null, 'Không lưu được ảnh trên máy chủ, vui lòng thử lại.'];
    return [$ten, null];
}

function money($amount): string
{
    return number_format((float) $amount, 0, ',', '.');
}

function e(?string $s): string
{
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

function backupDir(): string
{
    $dir = __DIR__ . '/backups';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    if (!file_exists($dir . '/.htaccess')) {
        file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
    }
    return $dir;
}

/**
 * Sinh SQL dump CHỈ chứa dữ liệu của 1 tenant (dùng chung cho tenant_export.php - tải tay - và
 * daily_cron.php - gửi email định kỳ). Rút ra thành hàm riêng để 2 nơi không có 2 bản sao danh
 * sách ~52 bảng có thể lệch nhau theo thời gian khi thêm bảng mới vào hệ thống.
 */
function generateTenantExportSql(int $tid): string
{
    $pdo = db();
    $branchSub = "SELECT id FROM branches WHERE tenant_id = $tid";
    $orderSub = "SELECT id FROM orders WHERE branch_id IN ($branchSub)";
    $customerSub = "SELECT id FROM customers WHERE tenant_id = $tid";
    $productSub = "SELECT id FROM products WHERE tenant_id = $tid";
    $orderItemSub = "SELECT id FROM order_items WHERE order_id IN ($orderSub)";

    $tables = [
        'tenants' => "id = $tid",
        'branches' => "tenant_id = $tid",
        'users' => "tenant_id = $tid",
        'store_settings' => "tenant_id = $tid",
        'categories' => "tenant_id = $tid",
        'brands' => "tenant_id = $tid",
        'products' => "tenant_id = $tid",
        'product_variants' => "tenant_id = $tid",
        'product_images' => "product_id IN ($productSub)",
        'product_prices' => "product_id IN ($productSub)",
        'product_batches' => "product_id IN ($productSub)",
        'combo_items' => "combo_product_id IN ($productSub)",
        'price_adjustments' => "product_id IN ($productSub)",
        'price_lists' => "tenant_id = $tid",
        'suppliers' => "tenant_id = $tid",
        'customer_groups' => "tenant_id = $tid",
        'customer_tiers' => "tenant_id = $tid",
        'customers' => "tenant_id = $tid",
        'customer_addresses' => "customer_id IN ($customerSub)",
        'customer_notes' => "customer_id IN ($customerSub)",
        'customer_debt_entries' => "customer_id IN ($customerSub)",
        'sales_channels' => "tenant_id = $tid",
        'order_sources' => "tenant_id = $tid",
        'cancel_reasons' => "tenant_id = $tid",
        'tax_rates' => "tenant_id = $tid",
        'coupons' => "tenant_id = $tid",
        'campaigns' => "tenant_id = $tid",
        'promotions' => "tenant_id = $tid",
        'gifts' => "tenant_id = $tid",
        'gift_redemptions' => "gift_id IN (SELECT id FROM gifts WHERE tenant_id = $tid)",
        'inventory' => "branch_id IN ($branchSub)",
        'orders' => "branch_id IN ($branchSub)",
        'order_items' => "order_id IN ($orderSub)",
        'payments' => "order_id IN ($orderSub)",
        'order_status_history' => "order_id IN ($orderSub)",
        'order_returns' => "order_id IN ($orderSub)",
        'order_return_items' => "return_id IN (SELECT id FROM order_returns WHERE order_id IN ($orderSub))",
        'cashbook_entries' => "branch_id IN ($branchSub)",
        'shipments' => "order_id IN ($orderSub)",
        'stock_receipts' => "branch_id IN ($branchSub)",
        'stock_receipt_items' => "receipt_id IN (SELECT id FROM stock_receipts WHERE branch_id IN ($branchSub))",
        'stock_takes' => "branch_id IN ($branchSub)",
        'stock_take_items' => "take_id IN (SELECT id FROM stock_takes WHERE branch_id IN ($branchSub))",
        'stock_transfers' => "from_branch_id IN ($branchSub)",
        'stock_transfer_items' => "transfer_id IN (SELECT id FROM stock_transfers WHERE from_branch_id IN ($branchSub))",
        'purchase_orders' => "branch_id IN ($branchSub)",
        'purchase_order_items' => "po_id IN (SELECT id FROM purchase_orders WHERE branch_id IN ($branchSub))",
        'supplier_returns' => "branch_id IN ($branchSub)",
        'supplier_return_items' => "return_id IN (SELECT id FROM supplier_returns WHERE branch_id IN ($branchSub))",
        'warranty_policies' => "tenant_id = $tid",
        'warranty_cards' => "order_item_id IN ($orderItemSub)",
        'warranty_claims' => "warranty_card_id IN (SELECT id FROM warranty_cards WHERE order_item_id IN ($orderItemSub))",
        'stock_write_offs' => "tenant_id = $tid",
        'other_tax_entries' => "tenant_id = $tid",
        'fixed_assets' => "tenant_id = $tid",
        'allocation_items' => "tenant_id = $tid",
        'allocation_entries' => "tenant_id = $tid",
        'cash_counts' => "tenant_id = $tid",
        'hr_profiles' => "tenant_id = $tid",
        'quotes' => "tenant_id = $tid",
        'product_recipes' => "tenant_id = $tid",
        'productions' => "tenant_id = $tid",
        'invoice_register' => "tenant_id = $tid",
        'sales_targets' => "tenant_id = $tid",
        'checklist_items' => "tenant_id = $tid",
        'stock_take_schedules' => "tenant_id = $tid",
        'auto_deduct_rules' => "tenant_id = $tid",
        'recurring_expenses' => "tenant_id = $tid",
        'leave_requests' => "tenant_id = $tid",
        'supplier_reviews' => "tenant_id = $tid",
        'activity_logs' => "tenant_id = $tid",
        // Cac bang chi tiet truoc day bi thieu: bao gia/lenh san xuat khong co dong hang, mat ca ban hang, cham cong...
        'custom_roles' => "tenant_id = $tid",
        'attendance' => "tenant_id = $tid",
        'work_schedules' => "tenant_id = $tid",
        'pos_shifts' => "branch_id IN ($branchSub)",
        'shift_checklist_results' => "shift_id IN (SELECT id FROM pos_shifts WHERE branch_id IN ($branchSub))",
        'quote_items' => "quote_id IN (SELECT id FROM quotes WHERE tenant_id = $tid)",
        'production_items' => "production_id IN (SELECT id FROM productions WHERE tenant_id = $tid)",
        'recurring_runs' => "recurring_id IN (SELECT id FROM recurring_expenses WHERE tenant_id = $tid)",
        'order_item_batches' => "order_item_id IN ($orderItemSub)",
        'order_auto_deductions' => "order_id IN ($orderSub)",
        'order_shelf_deductions' => "order_id IN ($orderSub)",
        'payment_reminders' => "order_id IN ($orderSub)",
        'bank_transactions' => "tenant_id = $tid",
        'subscription_payments' => "tenant_id = $tid",
        'renewal_requests' => "tenant_id = $tid",
    ];

    $sql = "-- QLBH-CLOUD - Xuat du lieu tenant #$tid - " . date('c') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";
    foreach ($tables as $table => $where) {
        $count = (int) $pdo->query("SELECT COUNT(*) FROM `$table` WHERE $where")->fetchColumn();
        if ($count === 0) {
            continue;
        }
        $chunk = 500;
        for ($offset = 0; $offset < $count; $offset += $chunk) {
            $rows = $pdo->query("SELECT * FROM `$table` WHERE $where ORDER BY 1, 2 LIMIT $chunk OFFSET $offset")->fetchAll(PDO::FETCH_ASSOC);
            if (!$rows) {
                break;
            }
            $colList = '`' . implode('`,`', array_keys($rows[0])) . '`';
            $valueGroups = [];
            foreach ($rows as $row) {
                $vals = array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote($v), $row);
                $valueGroups[] = '(' . implode(',', $vals) . ')';
            }
            $sql .= "INSERT INTO `$table` ($colList) VALUES " . implode(',', $valueGroups) . ";\n";
        }
    }
    $sql .= "\nSET FOREIGN_KEY_CHECKS=1;\n";
    return $sql;
}

/**
 * Thư mục sao lưu riêng cho 1 tenant (khác hẳn backupDir() - đó là sao lưu TOÀN HỆ THỐNG chỉ
 * chủ sở hữu KT-SOFT truy cập). Dùng cho sao lưu định kỳ gửi email (daily_cron.php).
 */
function tenantBackupDir(): string
{
    $dir = __DIR__ . '/tenant_backups';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    if (!file_exists($dir . '/.htaccess')) {
        file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
    }
    return $dir;
}

/**
 * Tạo file sao lưu .sql.gz riêng cho 1 tenant, trả về tên file (không kèm đường dẫn thư mục).
 * Không đính kèm file vào email (sendMail() chỉ hỗ trợ text/plain, và file có thể vượt giới hạn
 * đính kèm nhiều nhà cung cấp email) - thay vào đó tenant_backup_download.php phục vụ file này
 * qua 1 token ngẫu nhiên có hạn dùng, gửi kèm trong email.
 */
function createTenantBackupFile(int $tenantId): string
{
    $sql = generateTenantExportSql($tenantId);
    $filename = 'tenant' . $tenantId . '_' . date('Ymd_His') . '.sql.gz';
    file_put_contents(tenantBackupDir() . '/' . $filename, gzencode($sql, 9));
    return $filename;
}

/**
 * Sao lưu 1-click bằng PHP thuần (dump SQL + nén gzip) vì hosting chia sẻ không có SSH/shell
 * để dùng mysqldump thật. Dump từng bảng theo lô 500 dòng để tránh tràn bộ nhớ với bảng lớn.
 * Giữ lại tối đa 20 bản sao lưu gần nhất, tự xóa bản cũ hơn.
 */
function createBackup(): string
{
    $pdo = db();
    $dir = backupDir();
    $filename = 'backup_' . date('Ymd_His') . '.sql.gz';
    $gz = gzopen($dir . '/' . $filename, 'wb9');

    gzwrite($gz, "-- QLBH-CLOUD backup " . date('c') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");

    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $table) {
        $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch();
        gzwrite($gz, "DROP TABLE IF EXISTS `$table`;\n" . $create['Create Table'] . ";\n\n");

        $count = (int) $pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
        $chunk = 500;
        for ($offset = 0; $offset < $count; $offset += $chunk) {
            $rows = $pdo->query("SELECT * FROM `$table` ORDER BY 1, 2 LIMIT $chunk OFFSET $offset")->fetchAll(PDO::FETCH_ASSOC);
            if (!$rows) {
                break;
            }
            $colList = '`' . implode('`,`', array_keys($rows[0])) . '`';
            $valueGroups = [];
            foreach ($rows as $row) {
                $vals = array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote($v), $row);
                $valueGroups[] = '(' . implode(',', $vals) . ')';
            }
            gzwrite($gz, "INSERT INTO `$table` ($colList) VALUES " . implode(',', $valueGroups) . ";\n");
        }
        gzwrite($gz, "\n");
    }

    gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n");
    gzclose($gz);

    $files = glob($dir . '/backup_*.sql.gz');
    usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));
    foreach (array_slice($files, 20) as $old) {
        unlink($old);
    }

    return $filename;
}

function listBackups(): array
{
    $files = glob(backupDir() . '/backup_*.sql.gz');
    usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));
    return array_map(fn ($f) => ['name' => basename($f), 'size' => filesize($f), 'time' => filemtime($f)], $files);
}

function redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

function genCode(string $prefix): string
{
    return $prefix . strtoupper(base_convert((string) (int) (microtime(true) * 1000000), 10, 36));
}

/** Lấy giá trị POST đã trim, hoặc chuỗi rỗng. */
function post(string $key): string
{
    return trim((string) ($_POST[$key] ?? ''));
}

function postFloat(string $key, float $default = 0): float
{
    $v = $_POST[$key] ?? null;
    if ($v === null || $v === '') return $default;
    $n = (float) $v;
    return $n >= 0 ? $n : $default;
}

function postInt(string $key, int $default = 0): int
{
    $v = $_POST[$key] ?? null;
    if ($v === null || $v === '') return $default;
    $n = (int) $v;
    return $n >= 0 ? $n : $default;
}

/**
 * Đọc 1 giá trị số lượng từ POST — cho phép số lẻ (vd 0.35 kg hàng cân) thay vì chỉ số nguyên,
 * làm tròn 3 chữ số thập phân (đủ chính xác tới gram). Dùng cho mọi cột quantity đã đổi sang
 * DECIMAL(12,3): order_items, inventory, stock_receipt_items, stock_transfer_items...
 */
function postQty(string $key, float $default = 0): float
{
    $v = $_POST[$key] ?? null;
    if ($v === null || $v === '') return $default;
    $n = round((float) $v, 3);
    return $n >= 0 ? $n : $default;
}

/** Hiển thị số lượng đẹp: bỏ số 0 thừa ở cuối (1 thay vì 1.000, 0.5 thay vì 0.500). */
function fmtQty($value): string
{
    $n = round((float) $value, 3);
    if ($n == (int) $n) return (string) (int) $n;
    return rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.');
}

/** Chi nhánh đang bán hàng trong phiên POS hiện tại — mặc định là chi nhánh gán cho tài khoản,
 * nhưng ADMIN/MANAGER có thể tạm đổi sang chi nhánh khác qua nút "Đổi chi nhánh" trong POS. */
function effectiveBranchId(array $user): int
{
    if (in_array($user['role'], ['ADMIN', 'MANAGER'], true) && !empty($_SESSION['pos_branch_id'])) {
        // Lop bao ve thu hai: xac nhan lai chi nhanh dang chon trong phien thuc su thuoc tenant
        // hien tai. Can thiet ngay ca khi pos_switch_branch.php da kiem tra, vi phien dang nhap
        // cu (tao truoc khi va loi) co the con giu branch_id cua tenant khac. Chi kiem tra 1 lan
        // moi request nho cache tinh - chi phi them toi da 1 cau SELECT theo khoa chinh.
        static $verified = null;
        $sessionBranchId = (int) $_SESSION['pos_branch_id'];
        if ($verified === null || $verified['id'] !== $sessionBranchId) {
            $stmt = db()->prepare('SELECT id FROM branches WHERE id = ? AND tenant_id = ?');
            $stmt->execute([$sessionBranchId, (int) ($user['tenant_id'] ?? 0)]);
            $verified = ['id' => $sessionBranchId, 'ok' => (bool) $stmt->fetchColumn()];
        }
        if ($verified['ok']) {
            return $sessionBranchId;
        }
        unset($_SESSION['pos_branch_id']);
    }
    return (int) ($user['branch_id'] ?? 0);
}

/** Tenant (công ty/cửa hàng) của tài khoản đang đăng nhập — dùng để lọc mọi bảng "gốc"
 * (sản phẩm, khách hàng, NCC, danh mục...) sao cho các tenant khác nhau không thấy dữ liệu
 * của nhau. Bắt buộc phải có, vì mọi user đều thuộc đúng 1 tenant kể từ khi migrate. */
function currentTenantId(): int
{
    return (int) (currentUser()['tenant_id'] ?? 0);
}

/**
 * VAI TRO TUY CHINH (thu kho, thu quy, nhan vien ban hang...) - cho phep 1 tai khoan CASHIER
 * duoc cap them quyen thao tac (khong chi xem) tren MOT SO khu vuc chuc nang cu the, thay vi
 * phai nang len MANAGER (duoc toan bo moi khu vuc).
 *
 * Co che: moi khu vuc chuc nang ("nhom quyen") tuong ung voi 1 tap file PHP cu the - dung file
 * nao dang bi chan boi requireRole('ADMIN','MANAGER')/hasRole('ADMIN','MANAGER') hien co, dong
 * bo voi cac nhom da hien thi trong menu ($navGroups o inc_header.php). Khi 1 CASHIER co
 * custom_role_id tro toi vai tro co nhom do, hasRole() se coi nhu ho du dieu kien 'MANAGER'
 * NHUNG CHI KHI DANG DUNG DUNG FILE THUOC NHOM DO - xem detectPagePermissionGroup() va phan mo
 * rong trong hasRole() o inc_auth.php.
 *
 * CO Y KHONG dua vao day: users.php (quan ly nhan vien/phan quyen), settings.php, backup.php,
 * super_admin_tenants.php, tenant_export.php, gia_han.php, custom_roles.php - day la nhung dac
 * quyen chi ADMIN moi co (requireRole('ADMIN') dung 1 minh, khong co 'MANAGER'), nen khong nam
 * trong pham vi ma vai tro tuy chinh co the cham toi - tranh 1 "thu kho" tu tao duoc tai khoan
 * ADMIN moi hoac tu nang quyen cho chinh minh.
 */
const PERMISSION_GROUPS = [
    'pos' => 'Bán hàng & vận chuyển',
    'products' => 'Sản phẩm, kho, nhập hàng & nhà cung cấp',
    'customers' => 'Nhóm khách hàng & hạng thành viên',
    'marketing' => 'Marketing & khuyến mại',
    'warranty' => 'Bảo hành',
    'finance' => 'Sổ quỹ, báo cáo & kế toán',
    'hr' => 'Chấm công & bảng lương',
];

const PERMISSION_GROUP_FILES = [
    'pos' => [
        'pos.php', 'ca_ban_hang.php', 'ban_giao_ca.php', 'pos_checkout.php', 'pos_switch_branch.php', 'orders.php', 'orders_export.php',
        'order_view.php', 'order_edit.php', 'order_edit_items.php', 'don_cho_thanh_toan.php', 'order_advance.php', 'order_cancel.php', 'order_revert.php',
        'quotes.php', 'quote_form.php', 'quote_view.php', 'order_pay.php', 'order_returns.php', 'order_return_form.php', 'shipments.php',
        'shipment_form.php', 'shipment_reconcile.php', 'shipping_settings.php', 'channels.php',
    ],
    'products' => [
        'inventory.php', 'inventory_save.php', 'inventory_import.php', 'batches.php',
        'categories.php', 'brands.php', 'product_form.php', 'product_copy.php',
        'product_image_upload.php', 'product_image_delete.php', 'variant_save.php',
        'variant_update.php', 'variant_delete.php', 'combo_item_save.php', 'combo_item_delete.php',
        'products.php', 'products_export.php', 'products_import.php', 'price_lists.php',
        'price_adjustments.php', 'price_adjustment_search.php', 'reorder_suggestions.php', 'purchase_orders.php',
        'san_xuat.php', 'ke_hang.php', 'lich_kiem_kho.php', 'vat_tu_qua.php', 'purchase_order_form.php', 'purchase_order_view.php', 'purchase_order_receive.php',
        'purchase_order_search.php', 'stock_receipts.php', 'stock_receipt_form.php',
        'stock_receipt_view.php', 'stock_receipt_pay.php', 'stock_receipt_search.php', 'stock_receipt_stats.php', 'product_quick_add.php',
        'stock_takes.php', 'stock_take_form.php', 'stock_take_view.php', 'stock_take_balance.php',
        'stock_take_search.php', 'stock_transfers.php', 'stock_transfer_form.php',
        'stock_transfer_view.php', 'stock_transfer_receive.php', 'stock_transfer_search.php',
        'suppliers.php', 'supplier_view.php', 'supplier_returns.php', 'supplier_return_form.php',
        'product_labels.php', 'xuat_huy.php', 'ton_cham.php', 'kiem_tra_du_lieu.php', 'ncc_gia.php',
    ],
    'customers' => ['customers_export.php', 'customers_import.php', 'groups.php', 'customer_tiers.php'],
    'marketing' => [
        'campaigns.php', 'promotions.php', 'promotion_toggle.php', 'coupons.php', 'coupon_toggle.php',
        'gifts.php', 'marketing_settings.php', 'online_shop_settings.php',
    ],
    'warranty' => ['warranty_claim_view.php', 'warranty_policies.php'],
    'finance' => ['accounting.php', 'chi_phi.php', 'thue_khac.php', 'to_khai_thue.php', 'hoa_don.php', 'muc_tieu.php', 'chi_dinh_ky.php', 'phan_bo.php', 'kiem_ke_quy.php', 'cashbook.php', 'cashbook_export.php', 'reports.php', 'doi_chieu.php', 'cong_no.php', 'bank_reconcile.php', 'canh_bao.php', 'tro_ly.php', 'phan_tich.php'],
    'hr' => ['attendance.php', 'payroll.php', 'work_schedules.php', 'nhan_su.php'],
];

/** File hien tai (script duoc trinh duyet goi truc tiep) thuoc nhom quyen nao, null neu khong
 * nam trong nhom nao (nghia la file do van chi ADMIN/MANAGER "that" moi vao duoc, khong the
 * giao cho vai tro tuy chinh - mac dinh an toan). */
function detectPagePermissionGroup(): ?string
{
    $file = basename($_SERVER['SCRIPT_NAME'] ?? '');
    foreach (PERMISSION_GROUP_FILES as $group => $files) {
        if (in_array($file, $files, true)) {
            return $group;
        }
    }
    return null;
}

/** Danh sach nhom quyen cua vai tro tuy chinh dang gan cho user hien tai (rong neu khong co
 * vai tro tuy chinh, hoac user la ADMIN/MANAGER that - nhung nguoi do da co toan quyen roi,
 * khong can tra qua bang custom_roles). */
function currentUserPermissionGroups(): array
{
    $user = currentUser();
    if (!$user || empty($user['custom_role_id'])) {
        return [];
    }
    static $cache = [];
    $roleId = (int) $user['custom_role_id'];
    if (!array_key_exists($roleId, $cache)) {
        $stmt = db()->prepare('SELECT permissions FROM custom_roles WHERE id = ? AND tenant_id = ?');
        $stmt->execute([$roleId, currentTenantId()]);
        $perms = $stmt->fetchColumn();
        $cache[$roleId] = $perms ? array_filter(explode(',', $perms)) : [];
    }
    return $cache[$roleId];
}

/** User hien tai co quyen thao tac tren nhom $group hay khong - qua vai tro tuy chinh. */
function userHasPermissionGroup(string $group): bool
{
    return in_array($group, currentUserPermissionGroups(), true);
}

/** ADMIN/MANAGER "that" (khong qua vai tro tuy chinh) - doc lap voi trang dang chay, khac voi
 * hasRole('ADMIN','MANAGER') von phu thuoc SCRIPT_NAME hien tai. Dung khi can duyet NHIEU nhom
 * quyen cung luc (vd dung menu inc_header.php), khong dung duoc cho tung trang rieng le. */
function isManagerTier(): bool
{
    $user = currentUser();
    return $user !== null && in_array($user['role'], ['ADMIN', 'MANAGER'], true);
}

/** So ngay canh bao lo hang sap het han (Cau hinh tai trang Lo hang & Han su dung), mac dinh 30 ngay. */
function expiryWarnDays(): int
{
    return max(1, min(365, (int) getSetting('expiry_warn_days', '30')));
}

/**
 * Cac lo hang con hang va da het han / sap het han trong $days ngay, cua ca cua hang ($branchId = 0)
 * hoac 1 chi nhanh. Dung cho Trang chu va trang Lo hang. Xep theo han gan nhat.
 */
function layLoCanHan(PDO $pdo, int $tenantId, int $branchId, int $days, int $limit = 200): array
{
    $sql = "SELECT b.id, b.lot_number, b.expiry_date, b.quantity, p.id AS product_id, p.name AS product_name, p.sku,
                   br.name AS branch_name, br.id AS branch_id, p.cost_price, p.sell_price
            FROM product_batches b
            JOIN products p ON p.id = b.product_id
            JOIN branches br ON br.id = b.branch_id
            WHERE b.quantity > 0 AND b.expiry_date IS NOT NULL AND br.tenant_id = ?
              AND b.expiry_date <= DATE_ADD(CURDATE(), INTERVAL ? DAY)";
    $params = [$tenantId, $days];
    if ($branchId) {
        $sql .= ' AND b.branch_id = ?';
        $params[] = $branchId;
    }
    $sql .= ' ORDER BY b.expiry_date ASC LIMIT ' . (int) $limit;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** Bieu thuc SQL so tien CON NO cua 1 phieu nhap: tong tien - da tra - hang cua phieu do da tra lai NCC. */
function sqlConNoPhieuNhap(string $r = 'r'): string
{
    return "GREATEST(0, $r.total_amount - $r.paid_amount - COALESCE((SELECT SUM(sx.refund_amount) FROM supplier_returns sx WHERE sx.receipt_id = $r.id), 0))";
}

/** Khoa dong nha cung cap. Moi giao dich dong toi no NCC goi ham nay DAU TIEN de 2 nguoi khong cho khoa lan nhau. */
function khoaNhaCungCap(PDO $pdo, int $supplierId): ?float
{
    $st = $pdo->prepare('SELECT debt FROM suppliers WHERE id = ? FOR UPDATE');
    $st->execute([$supplierId]);
    $debt = $st->fetchColumn();
    return $debt === false ? null : (float) $debt;
}

/**
 * Tru tien tra no NCC vao tung phieu nhap, phieu cu nhat truoc. Goi trong giao dich, SAU khi da tru suppliers.debt.
 * $soTien: tien vua tra truc tiep cho NCC (0 neu chi can can doi lai). Neu tong con no cua cac phieu van lon hon no NCC
 * (cac lan tra truoc day chua tru vao phieu) thi tru luon phan chenh do. Tra ve ma cac phieu da duoc tru.
 */
function truNoVaoPhieuNhap(PDO $pdo, int $supplierId, float $soTien = 0.0): array
{
    $debt = khoaNhaCungCap($pdo, $supplierId);
    if ($debt === null) return [];
    $st = $pdo->prepare('SELECT r.id, r.code, ' . sqlConNoPhieuNhap() . ' AS con_no FROM stock_receipts r WHERE r.supplier_id = ? ORDER BY r.created_at, r.id FOR UPDATE');
    $st->execute([$supplierId]);
    $phieu = $st->fetchAll();
    $con = round(max($soTien, array_sum(array_map(static fn($p) => (float) $p['con_no'], $phieu)) - $debt), 2);
    $up = $pdo->prepare('UPDATE stock_receipts SET paid_amount = paid_amount + ? WHERE id = ?');
    $codes = [];
    foreach ($phieu as $p) {
        if ($con <= 0) break;
        $tru = round(min($con, (float) $p['con_no']), 2);
        if ($tru <= 0) continue;
        $up->execute([$tru, $p['id']]);
        $con = round($con - $tru, 2);
        $codes[] = $p['code'];
    }
    return $codes;
}

/** Can doi cac phieu nhap con ghi no nhieu hon no NCC thuc te (du lieu tra no truoc day). $tenantId = 0: moi cua hang. */
function canDoiPhieuNhapCu(PDO $pdo, int $tenantId = 0): int
{
    $st = $pdo->prepare(
        'SELECT s.id FROM suppliers s JOIN stock_receipts r ON r.supplier_id = s.id WHERE (? = 0 OR s.tenant_id = ?)
         GROUP BY s.id, s.debt HAVING SUM(' . sqlConNoPhieuNhap() . ') > s.debt + 0.01'
    );
    $st->execute([$tenantId, $tenantId]);
    $n = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $sid) {
        $pdo->beginTransaction();
        try {
            if (truNoVaoPhieuNhap($pdo, (int) $sid)) $n++;
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('canDoiPhieuNhapCu: ' . $e->getMessage());
        }
    }
    return $n;
}

/** Phieu nhap con no NCC co han tra trong $days ngay toi (hoac da qua han). */
function layPhieuNhapDenHan(PDO $pdo, int $tenantId, int $branchId, int $days = 7, int $limit = 100): array
{
    $sql = "SELECT r.id, r.code, r.due_date, " . sqlConNoPhieuNhap() . " AS con_no, s.name AS supplier_name, s.id AS supplier_id
            FROM stock_receipts r
            JOIN branches br ON br.id = r.branch_id
            LEFT JOIN suppliers s ON s.id = r.supplier_id
            WHERE br.tenant_id = ? AND r.due_date IS NOT NULL AND " . sqlConNoPhieuNhap() . " > 0
              AND r.due_date <= DATE_ADD(CURDATE(), INTERVAL ? DAY)";
    $params = [$tenantId, $days];
    if ($branchId) {
        $sql .= ' AND r.branch_id = ?';
        $params[] = $branchId;
    }
    $sql .= ' ORDER BY r.due_date ASC LIMIT ' . (int) $limit;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

const LY_DO_XUAT_HUY = ['EXPIRED' => 'Hết hạn sử dụng', 'DAMAGED' => 'Hư hỏng / vỡ / móp', 'LOST' => 'Mất / thất thoát', 'OTHER' => 'Lý do khác'];

/** Làm tối 1 màu hex đi $percent% (dùng cho trạng thái hover của màu chủ đạo tùy chỉnh). */
function darkenColor(string $hex, int $percent = 15): string
{
    $hex = ltrim($hex, '#');
    if (strlen($hex) !== 6) return '#1d4ed8';
    [$r, $g, $b] = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    $factor = 1 - $percent / 100;
    $r = max(0, (int) round($r * $factor));
    $g = max(0, (int) round($g * $factor));
    $b = max(0, (int) round($b * $factor));
    return sprintf('#%02x%02x%02x', $r, $g, $b);
}

/** Ghi 1 dòng nhật ký hoạt động (Cấu hình > Nhật ký hoạt động). */
/** $taiKhoan: nguoi thuc hien khi chua dang nhap (vd dat lai mat khau qua email), de nhat ky cua cua hang do van thay. */
function logActivity(string $action, string $detail = '', ?array $taiKhoan = null): void
{
    // Trang goi tu ben ngoai (VNPay IPN / return...) khong nap inc_auth.php: khong co nguoi dang nhap, ghi la "He thong".
    $user = $taiKhoan ?? (function_exists('currentUser') ? currentUser() : null);
    db()->prepare('INSERT INTO activity_logs (user_id, user_name, action, detail, tenant_id) VALUES (?,?,?,?,?)')
        ->execute([$user['id'] ?? null, $user['name'] ?? 'Hệ thống', $action, $detail, $user['tenant_id'] ?? null]);
}

/** Đọc 1 giá trị cấu hình chung của cửa hàng (bảng store_settings, dạng key-value, theo tenant). */
function getSetting(string $key, string $default = ''): string
{
    // Trang cong khai khong co phien dang nhap thi mac dinh ve tenant #1 (chu so huu); cac trang
    // cong khai da biet tenant (shop.php?s=...) goi thang getSettingForTenant().
    return getSettingForTenant(currentTenantId() ?: 1, $key, $default);
}

/** Doc cau hinh cua 1 tenant CU THE (dung cho trang cong khai da xac dinh tenant theo duong dan). */
function getSettingForTenant(int $tenantId, string $key, string $default = ''): string
{
    $cache = &$GLOBALS['qlbh_cau_hinh'];   // dung chung voi setSetting() de vua luu xong la doc duoc gia tri moi
    if (!is_array($cache)) $cache = [];
    if (!isset($cache[$tenantId])) {
        $cache[$tenantId] = [];
        $stmt = db()->prepare('SELECT setting_key, setting_value FROM store_settings WHERE tenant_id = ?');
        $stmt->execute([$tenantId]);
        foreach ($stmt->fetchAll() as $row) {
            $cache[$tenantId][$row['setting_key']] = $row['setting_value'];
        }
    }
    return $cache[$tenantId][$key] ?? $default;
}

/** Tenant cua cua hang online theo duong dan (shop_slug). Khong co slug -> tenant #1 (link cu van chay);
 * slug sai / tenant bi khoa -> 0. */
function shopTenantFromSlug(string $slug): int
{
    $slug = strtolower(trim($slug));
    if ($slug === '') {
        return 1;
    }
    if (!preg_match('/^[a-z0-9-]{3,60}$/', $slug)) {
        return 0;
    }
    $stmt = db()->prepare(
        "SELECT s.tenant_id FROM store_settings s JOIN tenants t ON t.id = s.tenant_id
         WHERE s.setting_key = 'shop_slug' AND s.setting_value = ? AND t.is_active = 1 LIMIT 1"
    );
    $stmt->execute([$slug]);
    return (int) $stmt->fetchColumn();
}

/** Ghi 1 giá trị cấu hình cho tenant hiện tại (bảng store_settings, PRIMARY KEY (tenant_id, setting_key)). */
function setSetting(string $key, string $value): void
{
    db()->prepare(
        'INSERT INTO store_settings (tenant_id, setting_key, setting_value) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    )->execute([currentTenantId(), $key, $value]);
    if (isset($GLOBALS['qlbh_cau_hinh'][currentTenantId()])) $GLOBALS['qlbh_cau_hinh'][currentTenantId()][$key] = $value;
}

/**
 * Hop "Dieu kien de dung duoc tinh nang nay" - hien ngay tren trang cua tinh nang do.
 *
 * Vi sao can: mot so tinh nang chi la KHUNG NOI BO, muon chay that thi khach phai co thu gi do o
 * ben ngoai (hop dong voi hang van chuyen, tai khoan hoa don dien tu, brandname SMS...). Neu
 * khong noi ro ngay tai cho, khach se tuong da dung duoc roi va chi phat hien khi can gap.
 *
 * @param string   $lamDuocGi Phan mem HIEN TAI lam duoc gi (noi truoc, de khong bi hieu la "chua co gi")
 * @param string[] $dieuKien  Nhung thu khach phai co/phai lam de dung that
 * @param string   $ghiChu    Dong ket, tuy chon
 */
function hopDieuKienTrienKhai(string $lamDuocGi, array $dieuKien, string $ghiChu = ''): void
{
    ?>
    <div class="alert alert-warning" style="max-width:760px;">
      <div style="font-weight:600;margin-bottom:6px;">Điều kiện để dùng được tính năng này</div>
      <p style="margin:0 0 8px;"><?= $lamDuocGi ?></p>
      <?php if ($dieuKien): ?>
        <p style="margin:0 0 4px;">Để chạy thật, bạn cần:</p>
        <ol style="margin:0;padding-left:20px;">
          <?php foreach ($dieuKien as $dk): ?><li><?= $dk ?></li><?php endforeach; ?>
        </ol>
      <?php endif; ?>
      <?php if ($ghiChu !== ''): ?>
        <p style="margin:8px 0 0;"><?= $ghiChu ?></p>
      <?php endif; ?>
    </div>
    <?php
}

/** Tự động tạo phiếu bảo hành cho các dòng sản phẩm có bật has_warranty trong 1 đơn hàng đã hoàn thành. */
function createWarrantyCardsForOrder(int $orderId, ?int $customerId, int $createdById): void
{
    $pdo = db();
    $items = $pdo->prepare(
        'SELECT oi.id AS order_item_id, oi.product_id, p.has_warranty, p.warranty_policy_id
         FROM order_items oi JOIN products p ON p.id = oi.product_id
         WHERE oi.order_id = ? AND p.has_warranty = 1'
    );
    $items->execute([$orderId]);

    $warrantyStmt = $pdo->prepare(
        'INSERT INTO warranty_cards (code, order_item_id, product_id, customer_id, policy_id, start_date, end_date, created_by_id) VALUES (?,?,?,?,?,?,?,?)'
    );
    foreach ($items->fetchAll() as $it) {
        $duration = 12;
        if ($it['warranty_policy_id']) {
            $durStmt = $pdo->prepare('SELECT duration_months FROM warranty_policies WHERE id = ?');
            $durStmt->execute([$it['warranty_policy_id']]);
            $duration = (int) ($durStmt->fetchColumn() ?: 12);
        }
        $wCode = 'WR' . strtoupper(base_convert((string) (microtime(true) * 1000 + $it['order_item_id']), 10, 36));
        $wStart = date('Y-m-d');
        $wEnd = date('Y-m-d', strtotime("+$duration months"));
        $warrantyStmt->execute([$wCode, $it['order_item_id'], $it['product_id'], $customerId, $it['warranty_policy_id'], $wStart, $wEnd, $createdById]);
    }
}

/** Tự động ghi 1 phiếu thu/chi vào Sổ quỹ khi có dòng tiền thật phát sinh (bán hàng, thu nợ, trả NCC...). */
function recordCashbookEntry(
    int $branchId,
    string $type,
    float $amount,
    string $reason,
    string $paymentMethod,
    int $createdById,
    ?int $orderId = null,
    ?int $receiptId = null
): void {
    if ($amount <= 0 || !$branchId) {
        return;
    }
    $prefix = $type === 'RECEIPT' ? 'PT' : 'PC';
    $code = genCode($prefix);
    db()->prepare(
        'INSERT INTO cashbook_entries (code, branch_id, type, amount, reason, payment_method, created_by_id, order_id, receipt_id, auto_generated) VALUES (?,?,?,?,?,?,?,?,?,1)'
    )->execute([$code, $branchId, $type, $amount, $reason, $paymentMethod, $createdById, $orderId, $receiptId]);
}

/**
 * Số tiền ĐÃ THU RÒNG của 1 đơn theo từng phương thức thanh toán (thu - chi/hoàn đã ghi sổ quỹ
 * gắn với đơn này), chỉ trả về các phương thức còn dương. Dùng để hoàn tiền khi hủy/trả hàng
 * đúng bằng số tiền thật sự đã nhận, không phải số trên giấy tờ.
 */
function soTienDaThuRongTheoPhuongThuc(PDO $pdo, int $orderId, bool $boQuaPhiShip = false): array
{
    // $boQuaPhiShip: phi hang van chuyen khau tru tu COD la chi phi cua cua hang, khong phai tien da tra lai khach.
    // Khi hoan tien tra hang phai tinh theo so khach da tra, neu khong so quy ghi thieu dung phan phi do.
    $loc = $boQuaPhiShip ? " AND NOT (type = 'PAYMENT' AND reason LIKE 'Phí vận chuyển hãng khấu trừ từ COD%')" : '';
    $stmt = $pdo->prepare(
        "SELECT payment_method AS m,
                SUM(CASE WHEN type = 'RECEIPT' THEN amount ELSE -amount END) AS net
         FROM cashbook_entries WHERE order_id = ?$loc GROUP BY payment_method"
    );
    $stmt->execute([$orderId]);
    $result = [];
    foreach ($stmt->fetchAll() as $row) {
        if ((float) $row['net'] > 0) {
            $result[$row['m'] ?: 'CASH'] = (float) $row['net'];
        }
    }
    arsort($result);
    return $result;
}

/** Công nợ còn lại của riêng đơn này (tổng các dòng customer_debt_entries gắn với đơn), >= 0. */
function congNoConLaiCuaDon(PDO $pdo, int $orderId): float
{
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM customer_debt_entries WHERE order_id = ?');
    $stmt->execute([$orderId]);
    return max(0.0, (float) $stmt->fetchColumn());
}

/**
 * Hoàn tác các ảnh hưởng tài chính của 1 đơn khi HỦY đơn (chạy trong transaction của nơi gọi):
 * hoàn tiền đã thu (phiếu chi gắn với đơn, đúng phương thức đã thu), xóa phần công nợ còn lại của
 * đơn, trừ điểm tích lũy đã cộng (chỉ khi đơn đang ở trạng thái Hoàn thành), trả lại 1 lượt dùng
 * mã giảm giá, xóa phiếu bảo hành đã tự tạo. Tồn kho do nơi gọi tự hoàn.
 */
function hoanTacTaiChinhKhiHuyDon(PDO $pdo, array $order, int $userId): void
{
    $orderId = (int) $order['id'];
    $branchId = (int) $order['branch_id'];

    foreach (soTienDaThuRongTheoPhuongThuc($pdo, $orderId) as $method => $net) {
        recordCashbookEntry($branchId, 'PAYMENT', $net, 'Hoàn tiền hủy đơn ' . $order['code'], $method, $userId, $orderId);
    }

    if ($order['customer_id']) {
        $debt = congNoConLaiCuaDon($pdo, $orderId);
        if ($debt > 0) {
            $pdo->prepare('UPDATE customers SET debt = GREATEST(0, debt - ?) WHERE id = ?')->execute([$debt, $order['customer_id']]);
            $pdo->prepare('INSERT INTO customer_debt_entries (customer_id, order_id, amount, note, created_by_id) VALUES (?,?,?,?,?)')
                ->execute([$order['customer_id'], $orderId, -$debt, 'Hủy đơn hàng ' . $order['code'], $userId]);
        }
        if ($order['status'] === 'COMPLETED') {
            $points = (int) floor((float) $order['total_amount'] / 10000);
            if ($points > 0) {
                $pdo->prepare('UPDATE customers SET loyalty_points = GREATEST(0, loyalty_points - ?) WHERE id = ?')
                    ->execute([$points, $order['customer_id']]);
            }
        }
    }

    if (!empty($order['coupon_code'])) {
        $pdo->prepare('UPDATE coupons SET used_count = GREATEST(0, used_count - 1) WHERE code = ? AND tenant_id = ?')
            ->execute([$order['coupon_code'], currentTenantId()]);
    }

    $pdo->prepare(
        'DELETE wc FROM warranty_cards wc JOIN order_items oi ON oi.id = wc.order_item_id WHERE oi.order_id = ?'
    )->execute([$orderId]);
}

/**
 * Tra lai hang vao DUNG cac lo (FEFO) da bi tru khi ban don nay. Ban ghi order_item_batches luu
 * "dong don nay da lay bao nhieu tu lo nao". $quantity = null: hoan toan bo (huy don); co so:
 * hoan dung so luong do (tra hang) theo thu tu da lay. Giam so da ghi de tra nhieu lan khong vuot.
 * Don cu truoc khi co bang ghi nay se khong co dong nao -> khong lam gi (nhu hanh vi cu).
 */
function hoanLoHangTheoDong(PDO $pdo, int $orderItemId, ?float $quantity = null): void
{
    $rows = $pdo->prepare('SELECT id, batch_id, quantity FROM order_item_batches WHERE order_item_id = ? AND quantity > 0 ORDER BY id FOR UPDATE');
    $rows->execute([$orderItemId]);
    $remaining = $quantity;
    foreach ($rows->fetchAll() as $r) {
        $give = $remaining === null ? (float) $r['quantity'] : min($remaining, (float) $r['quantity']);
        if ($give <= 0) break;
        $pdo->prepare('UPDATE product_batches SET quantity = quantity + ? WHERE id = ?')->execute([$give, $r['batch_id']]);
        $pdo->prepare('UPDATE order_item_batches SET quantity = quantity - ? WHERE id = ?')->execute([$give, $r['id']]);
        if ($remaining !== null) {
            $remaining -= $give;
            if ($remaining <= 0) break;
        }
    }
}

/** Cong/tru ton kho 1 mat hang (san pham hoac bien the) tai 1 chi nhanh; chua co dong ton thi tao moi. */
function capNhatTonKho(PDO $pdo, int $branchId, int $productId, ?int $variantId, float $delta): void
{
    if ($variantId) {
        $inv = $pdo->prepare('SELECT id FROM inventory WHERE branch_id = ? AND variant_id = ? FOR UPDATE');
        $inv->execute([$branchId, $variantId]);
    } else {
        $inv = $pdo->prepare('SELECT id FROM inventory WHERE branch_id = ? AND product_id = ? AND variant_id IS NULL FOR UPDATE');
        $inv->execute([$branchId, $productId]);
    }
    $invId = $inv->fetchColumn();
    if ($invId) {
        $pdo->prepare('UPDATE inventory SET quantity = quantity + ? WHERE id = ?')->execute([$delta, $invId]);
    } else {
        $pdo->prepare('INSERT INTO inventory (branch_id, product_id, variant_id, quantity) VALUES (?,?,?,?)')
            ->execute([$branchId, $productId, $variantId, $delta]);
    }
}

/** Tru lo hang theo FEFO (het han som nhat truoc) cho san pham khong bien the; tra ve [[batch_id, so_luong_lay], ...]. */
function truLoHangFEFO(PDO $pdo, int $productId, int $branchId, float $qty): array
{
    $taken = [];
    $remaining = $qty;
    $stmt = $pdo->prepare(
        'SELECT id, quantity FROM product_batches WHERE product_id = ? AND branch_id = ? AND quantity > 0
         ORDER BY (expiry_date IS NULL), expiry_date FOR UPDATE'
    );
    $stmt->execute([$productId, $branchId]);
    foreach ($stmt->fetchAll() as $b) {
        if ($remaining <= 0) break;
        $take = min($remaining, (float) $b['quantity']);
        $pdo->prepare('UPDATE product_batches SET quantity = quantity - ? WHERE id = ?')->execute([$take, $b['id']]);
        $taken[] = [(int) $b['id'], $take];
        $remaining -= $take;
    }
    return $taken;
}

/**
 * Huy don hang TRONG 1 giao dich do nguoi goi quan ly (beginTransaction/commit): hoan kho + lo hang, hoan tai chinh
 * (so quy/cong no/diem/coupon/bao hanh), doi trang thai CANCELLED va ghi lich su. Dung chung cho order_cancel.php va
 * khi van don chuyen sang "Da hoan" (hang quay ve shop).
 */
function huyDonHangTrongGiaoDich(PDO $pdo, array $order, int $userId, ?string $reason): void
{
    $orderId = (int) $order['id'];
    $items = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ?');
    $items->execute([$orderId]);

    foreach ($items->fetchAll() as $item) {
        $typeStmt = $pdo->prepare('SELECT product_type FROM products WHERE id = ?');
        $typeStmt->execute([$item['product_id']]);
        $productType = $typeStmt->fetchColumn() ?: 'PRODUCT';

        if ($productType === 'SERVICE') {
            continue; // dich vu khong quan ly ton kho
        }
        if ($productType === 'COMBO') {
            $comboStmt = $pdo->prepare('SELECT component_product_id, quantity AS comp_qty FROM combo_items WHERE combo_product_id = ?');
            $comboStmt->execute([$item['product_id']]);
            foreach ($comboStmt->fetchAll() as $comp) {
                capNhatTonKho($pdo, (int) $order['branch_id'], (int) $comp['component_product_id'], null, (float) $comp['comp_qty'] * (float) $item['quantity']);
            }
            continue;
        }
        hoanLoHangTheoDong($pdo, (int) $item['id']);
        capNhatTonKho($pdo, (int) $order['branch_id'], (int) $item['product_id'], $item['variant_id'] ? (int) $item['variant_id'] : null, (float) $item['quantity']);
    }

    hoanVatTuVaQua($pdo, $orderId);
    hoanKeKhiHuy($pdo, $orderId);
    hoanTacTaiChinhKhiHuyDon($pdo, $order, $userId);
    $pdo->prepare("UPDATE orders SET status = 'CANCELLED' WHERE id = ?")->execute([$orderId]);
    $pdo->prepare('INSERT INTO order_status_history (order_id, from_status, to_status, note, changed_by_id) VALUES (?,?,"CANCELLED",?,?)')
        ->execute([$orderId, $order['status'], $reason, $userId]);
}

/** Khoang cach (met) giua 2 toa do GPS theo cong thuc Haversine. */
function khoangCachMet(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $r = 6371000.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return 2 * $r * asin(min(1.0, sqrt($a)));
}

/** Link anh QR chuyen khoan chuan VietQR (cung dich vu anh voi man hinh POS) cho dung so tien + noi dung. */
function vietQrUrl(string $bankCode, string $account, string $accountName, float $amount, string $info): string
{
    return 'https://img.vietqr.io/image/' . rawurlencode($bankCode) . '-' . rawurlencode($account) . '-compact2.png'
        . '?amount=' . (int) round($amount) . '&addInfo=' . rawurlencode($info) . '&accountName=' . rawurlencode($accountName);
}

/**
 * Cap nhat gia von khi NHAP HANG. Cach tinh theo Cau hinh > Quan ly kho (costing_method): 'LAST' = gia nhap gan nhat (mac dinh),
 * 'AVG' = BINH QUAN GIA QUYEN = (ton cu x gia von cu + so luong nhap x gia nhap) / (ton cu + so luong nhap). Goi SAU khi da cong ton kho.
 */
function capNhatGiaVonKhiNhap(PDO $pdo, int $productId, ?int $variantId, float $qtyIn, float $costIn): void
{
    $newCost = $costIn;
    if (getSetting('costing_method', 'LAST') === 'AVG' && $qtyIn > 0) {
        $tenantId = currentTenantId();
        if ($variantId) {
            $cur = $pdo->prepare('SELECT cost_price FROM product_variants WHERE id = ?');
            $cur->execute([$variantId]);
            $qs = $pdo->prepare('SELECT COALESCE(SUM(i.quantity),0) FROM inventory i JOIN branches b ON b.id = i.branch_id WHERE i.variant_id = ? AND b.tenant_id = ?');
            $qs->execute([$variantId, $tenantId]);
        } else {
            $cur = $pdo->prepare('SELECT cost_price FROM products WHERE id = ?');
            $cur->execute([$productId]);
            $qs = $pdo->prepare('SELECT COALESCE(SUM(i.quantity),0) FROM inventory i JOIN branches b ON b.id = i.branch_id WHERE i.product_id = ? AND i.variant_id IS NULL AND b.tenant_id = ?');
            $qs->execute([$productId, $tenantId]);
        }
        $oldCost = (float) $cur->fetchColumn();
        $before = max(0.0, (float) $qs->fetchColumn() - $qtyIn);
        if ($before > 0 && $oldCost > 0) {
            $newCost = round(($before * $oldCost + $qtyIn * $costIn) / ($before + $qtyIn), 2);
        }
    }
    if ($variantId) {
        $pdo->prepare('UPDATE product_variants SET cost_price = ? WHERE id = ?')->execute([$newCost, $variantId]);
    } else {
        $pdo->prepare('UPDATE products SET cost_price = ? WHERE id = ?')->execute([$newCost, $productId]);
    }
}

const RATE_LIMIT_MAX = 5;
const RATE_LIMIT_LOCK_SECONDS = 15 * 60;

function clientIp(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
}

/**
 * Số giây còn lại bị khóa cho 1 hành động (login/forgot_password) theo IP hiện tại — 0 nếu
 * không bị khóa. Lưu ở DB (không phải session) để không thể bypass bằng cách xóa cookie.
 */
function rateLimitSecondsLeft(string $action): int
{
    $stmt = db()->prepare('SELECT locked_until FROM login_attempts WHERE ip_addr = ? AND action = ?');
    $stmt->execute([clientIp(), $action]);
    $lockedUntil = $stmt->fetchColumn();
    if (!$lockedUntil || strtotime($lockedUntil) <= time()) {
        return 0;
    }
    return strtotime($lockedUntil) - time();
}

/** Ghi 1 lần thất bại cho hành động theo IP hiện tại, tự khóa RATE_LIMIT_LOCK_SECONDS khi đạt RATE_LIMIT_MAX lần. */
function rateLimitRecordFailure(string $action): void
{
    $ip = clientIp();
    $stmt = db()->prepare('SELECT attempt_count FROM login_attempts WHERE ip_addr = ? AND action = ?');
    $stmt->execute([$ip, $action]);
    $count = (int) $stmt->fetchColumn() + 1;

    if ($count >= RATE_LIMIT_MAX) {
        $lockedUntil = date('Y-m-d H:i:s', time() + RATE_LIMIT_LOCK_SECONDS);
        db()->prepare(
            'INSERT INTO login_attempts (ip_addr, action, attempt_count, locked_until) VALUES (?,?,0,?)
             ON DUPLICATE KEY UPDATE attempt_count = 0, locked_until = VALUES(locked_until)'
        )->execute([$ip, $action, $lockedUntil]);
    } else {
        db()->prepare(
            'INSERT INTO login_attempts (ip_addr, action, attempt_count, locked_until) VALUES (?,?,?,NULL)
             ON DUPLICATE KEY UPDATE attempt_count = VALUES(attempt_count), locked_until = NULL'
        )->execute([$ip, $action, $count]);
    }
}

/** Xóa bộ đếm thất bại khi thành công (đăng nhập đúng...). */
function rateLimitReset(string $action): void
{
    db()->prepare('DELETE FROM login_attempts WHERE ip_addr = ? AND action = ?')->execute([clientIp(), $action]);
}

// ============================================================================
// CONG KIEM TRA DUNG CHUNG: lay 1 ban ghi theo ID va BAT BUOC thuoc tenant hien tai.
//
// Vi sao can: 3 vong ra soat lien tiep deu tim ra cung 1 loai loi - nhan ID tu nguoi dung
// (POST/GET) roi truy van "WHERE id = ?" ma quen kiem tra ban ghi do thuoc cua hang nao. Hau
// qua that da tai hien duoc tren production: bom don hang gia vao so sach cua hang khac, xoa
// cong no NCC cua ho, ep nhan don dat hang cua ho. Moi lan vet 1 cho thi lan sau lai sot cho
// khac, vi viec kiem tra duoc viet lai thu cong o tung file.
//
// Tu gio MOI cho nhan ID tu nguoi dung deu nen di qua cac ham duoi day thay vi tu viet query -
// chi can nho "layDonHangCuaToi()" thay vi nho phai JOIN branches va so tenant_id.
//
// Cach dung:
//     $order = layDonHangCuaToi($orderId);
//     if (!$order) { redirect('orders.php'); }   // khong ton tai HOAC khong phai cua minh
// ============================================================================

/**
 * Lay 1 ban ghi theo ID, chi tra ve neu ban ghi do thuoc tenant dang dang nhap - nguoc lai
 * tra ve null (khong phan biet "khong ton tai" va "cua nguoi khac", tranh de lo su ton tai
 * cua du lieu tenant khac).
 *
 * $table chi duoc nhan gia tri trong danh sach co dinh ben duoi, khong bao gio ghep truc tiep
 * tu dau vao nguoi dung.
 */
function layBanGhiCuaToi(string $table, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }

    // Moi bang noi ve tenant theo 1 duong khac nhau - khai bao tap trung o day de khong con
    // phai nho tung truong hop khi viet code moi.
    $scopes = [
        // Bang co cot tenant_id truc tiep
        'branches' => "SELECT t.* FROM branches t WHERE t.id = ? AND t.tenant_id = ?",
        'products' => "SELECT t.* FROM products t WHERE t.id = ? AND t.tenant_id = ?",
        'customers' => "SELECT t.* FROM customers t WHERE t.id = ? AND t.tenant_id = ?",
        'suppliers' => "SELECT t.* FROM suppliers t WHERE t.id = ? AND t.tenant_id = ?",
        'users' => "SELECT t.* FROM users t WHERE t.id = ? AND t.tenant_id = ?",
        'coupons' => "SELECT t.* FROM coupons t WHERE t.id = ? AND t.tenant_id = ?",
        'gifts' => "SELECT t.* FROM gifts t WHERE t.id = ? AND t.tenant_id = ?",
        'promotions' => "SELECT t.* FROM promotions t WHERE t.id = ? AND t.tenant_id = ?",
        'price_lists' => "SELECT t.* FROM price_lists t WHERE t.id = ? AND t.tenant_id = ?",
        'categories' => "SELECT t.* FROM categories t WHERE t.id = ? AND t.tenant_id = ?",
        'brands' => "SELECT t.* FROM brands t WHERE t.id = ? AND t.tenant_id = ?",
        'warranty_policies' => "SELECT t.* FROM warranty_policies t WHERE t.id = ? AND t.tenant_id = ?",

        // Bang ke thua tenant qua chi nhanh
        'orders' => "SELECT t.* FROM orders t JOIN branches b ON b.id = t.branch_id WHERE t.id = ? AND b.tenant_id = ?",
        'stock_receipts' => "SELECT t.* FROM stock_receipts t JOIN branches b ON b.id = t.branch_id WHERE t.id = ? AND b.tenant_id = ?",
        'purchase_orders' => "SELECT t.* FROM purchase_orders t JOIN branches b ON b.id = t.branch_id WHERE t.id = ? AND b.tenant_id = ?",
        'stock_takes' => "SELECT t.* FROM stock_takes t JOIN branches b ON b.id = t.branch_id WHERE t.id = ? AND b.tenant_id = ?",
        'cashbook_entries' => "SELECT t.* FROM cashbook_entries t JOIN branches b ON b.id = t.branch_id WHERE t.id = ? AND b.tenant_id = ?",
        'inventory' => "SELECT t.* FROM inventory t JOIN branches b ON b.id = t.branch_id WHERE t.id = ? AND b.tenant_id = ?",
        // Chuyen hang: kiem tra theo chi nhanh GUI (chi nhanh nhan cung phai cung tenant vi
        // form chi cho chon trong danh sach chi nhanh cua chinh tenant do)
        'stock_transfers' => "SELECT t.* FROM stock_transfers t JOIN branches b ON b.id = t.from_branch_id WHERE t.id = ? AND b.tenant_id = ?",

        // Bang ke thua qua don hang
        'shipments' => "SELECT t.* FROM shipments t JOIN orders o ON o.id = t.order_id JOIN branches b ON b.id = o.branch_id WHERE t.id = ? AND b.tenant_id = ?",
        'order_returns' => "SELECT t.* FROM order_returns t JOIN orders o ON o.id = t.order_id JOIN branches b ON b.id = o.branch_id WHERE t.id = ? AND b.tenant_id = ?",
    ];

    if (!isset($scopes[$table])) {
        // Sai ten bang la loi lap trinh, khong phai loi nguoi dung - bao that to thay vi am tham
        // tra ve null (de khong vo tinh tao ra 1 cho "luon khong tim thay" ma khong ai biet).
        throw new InvalidArgumentException("layBanGhiCuaToi(): chua khai bao cach xac dinh tenant cho bang \"$table\"");
    }

    $stmt = db()->prepare($scopes[$table]);
    $stmt->execute([$id, currentTenantId()]);
    return $stmt->fetch() ?: null;
}

/** Cac ham goi tat cho de doc tai noi su dung. */
function layDonHangCuaToi(int $id): ?array { return layBanGhiCuaToi('orders', $id); }
function layPhieuNhapCuaToi(int $id): ?array { return layBanGhiCuaToi('stock_receipts', $id); }
function layDonDatHangCuaToi(int $id): ?array { return layBanGhiCuaToi('purchase_orders', $id); }
function layPhieuKiemHangCuaToi(int $id): ?array { return layBanGhiCuaToi('stock_takes', $id); }
function layPhieuChuyenHangCuaToi(int $id): ?array { return layBanGhiCuaToi('stock_transfers', $id); }
function laySanPhamCuaToi(int $id): ?array { return layBanGhiCuaToi('products', $id); }
function layKhachHangCuaToi(int $id): ?array { return layBanGhiCuaToi('customers', $id); }
function layNhaCungCapCuaToi(int $id): ?array { return layBanGhiCuaToi('suppliers', $id); }
function layChiNhanhCuaToi(int $id): ?array { return layBanGhiCuaToi('branches', $id); }

const TRANG_MAC_DINH_SO_DONG = 100;

/**
 * Tinh trang hien tai (>=1) tu $_GET['page']. Dung chung cho cac trang danh sach co phan trang
 * (orders.php, products.php, customers.php, inventory.php...) de khong lap lai logic parse/
 * validate o tung file.
 */
function trangHienTai(): int
{
    $p = (int) ($_GET['page'] ?? 1);
    return $p > 0 ? $p : 1;
}

/**
 * Ve khoi phan trang (Trang truoc/sau + so trang) o cuoi 1 danh sach dai - giu nguyen moi bo
 * loc dang co qua $_GET (tru 'page') khi chuyen trang. $totalRows la tong so dong THOA DIEU
 * KIEN LOC (khong phai tong toan bo bang), $pageSize la so dong/trang dang dung.
 */
function veKhoiPhanTrang(int $totalRows, int $page, int $pageSize = TRANG_MAC_DINH_SO_DONG): void
{
    $totalPages = (int) ceil($totalRows / $pageSize);
    if ($totalPages <= 1) {
        if ($totalRows > 0) {
            echo '<p class="muted" style="font-size:13px;margin:12px 0 0;">' . $totalRows . ' kết quả</p>';
        }
        return;
    }
    $queryWithoutPage = $_GET;
    unset($queryWithoutPage['page']);
    $baseQuery = $queryWithoutPage ? http_build_query($queryWithoutPage) . '&' : '';
    $file = basename($_SERVER['SCRIPT_NAME']);

    echo '<div style="display:flex;align-items:center;justify-content:space-between;margin-top:16px;font-size:13px;">';
    echo '<span class="muted">Trang ' . $page . '/' . $totalPages . ' — tổng ' . $totalRows . ' kết quả</span>';
    echo '<div style="display:flex;gap:6px;">';
    if ($page > 1) {
        echo '<a class="btn btn-secondary" style="padding:5px 12px;" href="' . e($file) . '?' . e($baseQuery) . 'page=' . ($page - 1) . '">← Trang trước</a>';
    }
    if ($page < $totalPages) {
        echo '<a class="btn btn-secondary" style="padding:5px 12px;" href="' . e($file) . '?' . e($baseQuery) . 'page=' . ($page + 1) . '">Trang sau →</a>';
    }
    echo '</div></div>';
}

/** Ma so thue Viet Nam: 10 so, hoac 13 so (10 + 3 so chi nhanh, co the cach bang dau gach). Tra ve dang chuan hoa hoac null neu sai. */
function chuanHoaMaSoThue(string $raw): ?string
{
    $s = preg_replace('/\s+/', '', $raw);
    if (preg_match('/^(\d{10})(?:-?(\d{3}))?$/', $s, $m)) {
        return $m[1] . (isset($m[2]) ? '-' . $m[2] : '');
    }
    return null;
}

/**
 * Nut "+ Them nhanh" canh o chon danh muc (category | brand | customer_group): hoi ten, tao qua
 * danh_muc_quick_add.php roi chon luon muc vua tao trong o <select> $selectId. Chi hien cho ADMIN/MANAGER
 * (cung quyen voi trang quan ly danh muc).
 */
function nutThemNhanhDanhMuc(string $selectId, string $type, string $nhan): string
{
    if (!hasRole('ADMIN', 'MANAGER')) {
        return '';
    }
    $id = 'tn-' . preg_replace('/[^a-z0-9]/i', '', $selectId) . '-' . $type;
    ob_start(); ?>
<button type="button" id="<?= e($id) ?>" class="btn btn-secondary" style="flex-shrink:0;padding:6px 10px;font-size:13px;" title="Thêm nhanh <?= e($nhan) ?>">➕ Thêm</button>
<script>
document.getElementById(<?= json_encode($id) ?>).addEventListener('click', function () {
  var ten = prompt(<?= json_encode('Tên ' . $nhan . ' mới:') ?>);
  if (!ten || !ten.trim()) return;
  var btn = this, sel = document.getElementById(<?= json_encode($selectId) ?>) || document.querySelector('select[name=' + <?= json_encode($selectId) ?> + ']');
  var fd = new FormData();
  fd.append('csrf', <?= json_encode(csrfToken()) ?>); fd.append('type', <?= json_encode($type) ?>); fd.append('name', ten.trim());
  btn.disabled = true;
  fetch('danh_muc_quick_add.php', { method: 'POST', body: fd })
    .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
    .then(function (x) {
      btn.disabled = false;
      if (!x.ok) { alert(x.d.error || 'Không thêm được.'); return; }
      var opt = Array.prototype.find.call(sel.options, function (o) { return parseInt(o.value, 10) === x.d.id; });
      if (!opt) { opt = new Option(x.d.name, x.d.id); sel.add(opt); }
      sel.value = String(x.d.id);
    })
    .catch(function () { btn.disabled = false; alert('Lỗi kết nối, vui lòng thử lại.'); });
});
</script>
<?php
    return ob_get_clean();
}

/**
 * Thanh tab noi cac man hinh cung nghiep vu (don hang / tra hang / van chuyen, bao cao / phan tich...) o dau
 * trang. Chi hien tab ma nguoi dung thuc su mo duoc (theo dung quy tac hien muc trong menu, $allNavFiles do
 * inc_header.php dung); neu chi con 1 tab thi khong ve gi.
 */
function thanhTabNghiepVu(string $nhom): string
{
    global $allNavFiles, $currentFile;
    $bo = [
        'don' => ['orders.php' => 'Đơn hàng', 'quotes.php' => 'Báo giá', 'order_returns.php' => 'Đơn trả hàng', 'don_cho_thanh_toan.php' => 'Đơn online chờ thanh toán', 'shipments.php' => 'Vận chuyển'],
        'kiemsoat' => ['canh_bao.php' => 'Cảnh báo bất thường', 'doi_chieu.php' => 'Đối chiếu số liệu', 'bank_reconcile.php' => 'Đối soát chuyển khoản', 'kiem_tra_du_lieu.php' => 'Kiểm tra dữ liệu'],
        'ketoan' => ['chi_phi.php' => 'Chi phí', 'chi_dinh_ky.php' => 'Chi định kỳ', 'hoa_don.php' => 'Sổ hóa đơn', 'phan_bo.php' => 'Tài sản & phân bổ', 'kiem_ke_quy.php' => 'Kiểm kê quỹ'],
        'baocao' => ['reports.php' => 'Báo cáo', 'muc_tieu.php' => 'Mục tiêu doanh thu', 'phan_tich.php' => 'Phân tích kinh doanh', 'tro_ly.php' => 'Trợ lý hỏi đáp'],
        'danhmuc' => ['categories.php' => 'Danh mục', 'brands.php' => 'Nhãn hiệu', 'groups.php' => 'Nhóm khách hàng'],
        'khuyenmai' => ['promotions.php' => 'Khuyến mại', 'coupons.php' => 'Mã giảm giá', 'campaigns.php' => 'Chiến dịch'],
        'kho' => ['inventory.php' => 'Tồn kho', 'ke_hang.php' => 'Kệ hàng, mã cân', 'lich_kiem_kho.php' => 'Lịch kiểm kho', 'vat_tu_qua.php' => 'Vật tư, quà tặng', 'san_xuat.php' => 'Sản xuất, giá thành', 'batches.php' => 'Lô & hạn dùng', 'ton_cham.php' => 'Tồn lâu / bán chậm', 'xuat_huy.php' => 'Xuất hủy', 'stock_takes.php' => 'Kiểm hàng'],
        'nhap' => ['reorder_suggestions.php' => 'Gợi ý nhập hàng', 'purchase_orders.php' => 'Đặt hàng nhập', 'stock_receipts.php' => 'Nhập hàng', 'supplier_returns.php' => 'Trả hàng NCC', 'suppliers.php' => 'Nhà cung cấp'],
    ];
    $tabs = [];
    foreach ($bo[$nhom] ?? [] as $file => $nhan) {
        $mo = isset($allNavFiles[$file]) || ($file === 'order_sources.php' && hasRole('ADMIN'));
        if ($mo || $file === $currentFile) {
            $tabs[$file] = $nhan;
        }
    }
    if (count($tabs) < 2) {
        return '';
    }
    $html = '<div class="tab-nghiep-vu" style="display:flex;gap:6px;flex-wrap:wrap;margin:0 0 16px;border-bottom:1px solid #e2e8f0;padding-bottom:8px;">';
    foreach ($tabs as $file => $nhan) {
        $dang = $file === $currentFile;
        $html .= '<a href="' . e($file) . '" style="padding:6px 12px;border-radius:6px;font-size:13px;text-decoration:none;'
            . ($dang ? 'background:var(--brand,#2563eb);color:#fff;font-weight:600;' : 'background:#f1f5f9;color:#334155;') . '">' . e($nhan) . '</a>';
    }
    return $html . '</div>';
}

/** Thanh tab chung cua nhom Thue (lich & so sach, cac mau to khai, so thue khac) - cung kieu chu voi thanhTabNghiepVu. */
function thanhTabThue(string $mau = ''): string
{
    global $currentFile;
    $nam = (int) ($_GET['nam'] ?? date('Y'));
    $tabs = [
        'accounting.php?nam=' . $nam => ['Lịch & sổ sách', $currentFile === 'accounting.php'],
    ];
    foreach (['sansang' => 'Sẵn sàng kê khai', 'tonghop' => 'Tổng hợp theo quý', '01tkn' => 'Thông báo doanh thu', 'dubao' => 'Dự báo ngưỡng', '01cnkd' => 'Tờ khai quý 01/CNKD',
        '02qtt' => 'Quyết toán TNCN', 'thumua' => 'Bảng kê thu mua không hóa đơn', 'giam43' => 'Giảm 30% TNCN (NĐ 398)', 'ddkd' => 'Thông báo địa điểm KD',
        'bkstk' => 'Thông báo số tài khoản', 'bkhtk' => 'Bảng kê tồn kho, máy móc'] as $k => $t) {
        $tabs['to_khai_thue.php?mau=' . $k . '&nam=' . $nam] = [$t, $currentFile === 'to_khai_thue.php' && $mau === $k];
    }
    $tabs['thue_khac.php'] = ['Sổ thuế khác (S3a)', $currentFile === 'thue_khac.php'];
    $html = '<div class="tab-nghiep-vu" style="display:flex;gap:6px;flex-wrap:wrap;margin:0 0 16px;border-bottom:1px solid #e2e8f0;padding-bottom:8px;">';
    foreach ($tabs as $href => [$nhan, $dang]) {
        $html .= '<a href="' . e($href) . '" style="padding:6px 12px;border-radius:6px;font-size:13px;text-decoration:none;'
            . ($dang ? 'background:var(--brand,#2563eb);color:#fff;font-weight:600;' : 'background:#f1f5f9;color:#334155;') . '">' . e($nhan) . '</a>';
    }
    return $html . '</div>';
}

// ===== Chi phi kinh doanh, thue theo thu nhap, khoa so (nang cap ke toan thue) =====
const NGUONG_CHI_TIEN_MAT = 5000000; // khoan chi tu muc nay tra tien mat thi khong chac duoc tru (NĐ 68/2026 Điều 6)

function nhomChiPhi(): array
{
    return [
        'RENT' => 'Thuê mặt bằng', 'UTILITY' => 'Điện, nước, internet', 'SALARY' => 'Lương nhân viên',
        'TRANSPORT' => 'Vận chuyển, giao hàng', 'MARKETING' => 'Quảng cáo, marketing', 'REPAIR' => 'Sửa chữa, bảo trì',
        'FEE' => 'Phí ngân hàng, phí sàn', 'TAX' => 'Thuế, lệ phí', 'OTHER' => 'Chi phí khác',
    ];
}

/** Khoa so: moi but toan co ngay <= ngay khoa khong con duoc sua/huy. Luu o store_settings.books_locked_until (Y-m-d). */
function ngayKhoaSo(): ?string
{
    $v = getSetting('books_locked_until', '');
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
}

function kyDaKhoa(string $date): bool
{
    $k = ngayKhoaSo();
    return $k !== null && substr($date, 0, 10) <= $k;
}

/** Dieu kien SQL cua cac khoan chi kinh doanh (phieu chi nhap tay, khong phai chu rut, hoan tien don, tra NCC). */
function dieuKienChiKinhDoanh(): string
{
    return "ce.type = 'PAYMENT' AND ce.auto_generated = 0 AND ce.order_id IS NULL AND ce.receipt_id IS NULL AND (ce.category IS NULL OR ce.category NOT IN ('OWNER_DRAW','OWNER_DEPOSIT'))";
}

/**
 * Chi phi cua 1 nam de tinh thue theo thu nhap: gia von hang ban (tru hang tra lai) + chi phi da danh dau "duoc tru".
 * Chi phi chua phan loai KHONG duoc tru cho den khi chu cua hang phan loai.
 */
function tongHopChiPhiNam(PDO $pdo, int $tenantId, string $nam): array
{
    $gv = $pdo->prepare(
        "SELECT COALESCE(SUM(COALESCE(NULLIF(oi.cost_price,0), p.cost_price, 0) * oi.quantity),0)
         FROM order_items oi JOIN orders o ON o.id = oi.order_id JOIN branches b ON b.id = o.branch_id
         JOIN products p ON p.id = oi.product_id
         WHERE YEAR(o.created_at) = ? AND o.status NOT IN ('CANCELLED','DRAFT') AND b.tenant_id = ?"
    );
    $gv->execute([$nam, $tenantId]);
    $giaVon = (float) $gv->fetchColumn();
    $gt = $pdo->prepare(
        "SELECT COALESCE(SUM(COALESCE(NULLIF(oi.cost_price,0), p.cost_price, 0) * ri.quantity),0)
         FROM order_return_items ri JOIN order_returns r ON r.id = ri.return_id JOIN order_items oi ON oi.id = ri.order_item_id
         JOIN products p ON p.id = ri.product_id JOIN orders o ON o.id = r.order_id JOIN branches b ON b.id = o.branch_id
         WHERE YEAR(r.created_at) = ? AND b.tenant_id = ?"
    );
    $gt->execute([$nam, $tenantId]);
    $giaVon = max(0.0, $giaVon - (float) $gt->fetchColumn());

    $cp = $pdo->prepare(
        'SELECT COALESCE(SUM(CASE WHEN ce.deductible = 1 THEN ce.amount ELSE 0 END),0) AS duoc_tru,
                COALESCE(SUM(CASE WHEN ce.deductible = 0 THEN ce.amount ELSE 0 END),0) AS khong_tru,
                COALESCE(SUM(CASE WHEN ce.deductible IS NULL THEN ce.amount ELSE 0 END),0) AS chua_pl_tien,
                COALESCE(SUM(CASE WHEN ce.deductible IS NULL THEN 1 ELSE 0 END),0) AS chua_pl_so
         FROM cashbook_entries ce JOIN branches b ON b.id = ce.branch_id
         WHERE YEAR(ce.created_at) = ? AND b.tenant_id = ? AND ' . dieuKienChiKinhDoanh()
    );
    $cp->execute([$nam, $tenantId]);
    $r = $cp->fetch();
    $pb = phanBoChiPhiNam($pdo, $tenantId, $nam);
    return [
        'khau_hao' => $pb['khau_hao'], 'phan_bo_tra_truoc' => $pb['tra_truoc'],
        'gia_von' => $giaVon, 'chi_phi_duoc_tru' => (float) $r['duoc_tru'] + $pb['khau_hao'] + $pb['tra_truoc'], 'chi_phi_khong_tru' => (float) $r['khong_tru'],
        'chua_phan_loai_tien' => (float) $r['chua_pl_tien'], 'chua_phan_loai_so' => (int) $r['chua_pl_so'],
    ];
}

/** Thue suat TNCN luy tien theo doanh thu khi tinh theo thu nhap: 15% den 3 ty, 17% den 50 ty, 20% tren 50 ty. */
function thueSuatTncnThuNhap(float $doanhThu): float
{
    return $doanhThu > 50000000000 ? 0.20 : ($doanhThu > 3000000000 ? 0.17 : 0.15);
}

/** Gia von hang ban trong khoang ngay (tru hang tra lai), dung cho so doanh thu chi phi S2c. */
function giaVonTheoKy(PDO $pdo, int $tenantId, string $tu, string $den): float
{
    $gv = $pdo->prepare(
        "SELECT COALESCE(SUM(COALESCE(NULLIF(oi.cost_price,0), p.cost_price, 0) * oi.quantity),0)
         FROM order_items oi JOIN orders o ON o.id = oi.order_id JOIN branches b ON b.id = o.branch_id
         JOIN products p ON p.id = oi.product_id
         WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status NOT IN ('CANCELLED','DRAFT') AND b.tenant_id = ?"
    );
    $gv->execute([$tu, $den, $tenantId]);
    $v = (float) $gv->fetchColumn();
    $gt = $pdo->prepare(
        "SELECT COALESCE(SUM(COALESCE(NULLIF(oi.cost_price,0), p.cost_price, 0) * ri.quantity),0)
         FROM order_return_items ri JOIN order_returns r ON r.id = ri.return_id JOIN order_items oi ON oi.id = ri.order_item_id
         JOIN products p ON p.id = ri.product_id JOIN orders o ON o.id = r.order_id JOIN branches b ON b.id = o.branch_id
         WHERE DATE(r.created_at) BETWEEN ? AND ? AND b.tenant_id = ?"
    );
    $gt->execute([$tu, $den, $tenantId]);
    return max(0.0, $v - (float) $gt->fetchColumn());
}

/**
 * Số lượng nhập, xuất từng mặt hàng trong kỳ, từ mọi chứng từ làm đổi tồn kho: phiếu nhập, đơn bán (combo tách ra thành phần),
 * khách trả, trả nhà cung cấp, xuất hủy, sản xuất, vật tư/quà tặng kèm đơn, cân bằng kiểm kho. Chuyển kho giữa các chi nhánh của
 * cùng cửa hàng không tính. Dịch vụ không có tồn nên không có trong sổ. Trả về [product_id => ['nhap' => x, 'xuat' => y]].
 */
function nhapXuatTheoKy(PDO $pdo, int $tenantId, string $tu, string $den): array
{
    $ban = "FROM order_items oi JOIN orders o ON o.id = oi.order_id JOIN branches b ON b.id = o.branch_id JOIN products p ON p.id = oi.product_id";
    $banDk = "WHERE o.created_at >= ? AND o.created_at < ? AND o.status NOT IN ('CANCELLED','DRAFT') AND b.tenant_id = ?";
    $tra = "FROM order_return_items ri JOIN order_returns r ON r.id = ri.return_id JOIN orders o ON o.id = r.order_id JOIN branches b ON b.id = o.branch_id JOIN products p ON p.id = ri.product_id";
    $traDk = "WHERE r.created_at >= ? AND r.created_at < ? AND b.tenant_id = ?";
    $nguon = [
        "SELECT sri.product_id AS pid, sri.quantity AS nhap, 0 AS xuat FROM stock_receipt_items sri JOIN stock_receipts sr ON sr.id = sri.receipt_id JOIN branches b ON b.id = sr.branch_id
         WHERE sr.created_at >= ? AND sr.created_at < ? AND b.tenant_id = ?",
        "SELECT oi.product_id, 0, oi.quantity $ban $banDk AND p.product_type = 'PRODUCT'",
        "SELECT ci.component_product_id, 0, oi.quantity * ci.quantity $ban JOIN combo_items ci ON ci.combo_product_id = oi.product_id $banDk AND p.product_type = 'COMBO'",
        "SELECT ri.product_id, ri.quantity, 0 $tra $traDk AND p.product_type = 'PRODUCT'",
        "SELECT ci.component_product_id, ri.quantity * ci.quantity, 0 $tra JOIN combo_items ci ON ci.combo_product_id = ri.product_id $traDk AND p.product_type = 'COMBO'",
        "SELECT si.product_id, 0, si.quantity FROM supplier_return_items si JOIN supplier_returns s ON s.id = si.return_id JOIN branches b ON b.id = s.branch_id
         WHERE s.created_at >= ? AND s.created_at < ? AND b.tenant_id = ?",
        "SELECT w.product_id, 0, w.quantity FROM stock_write_offs w WHERE w.created_at >= ? AND w.created_at < ? AND w.tenant_id = ?",
        "SELECT sx.product_id, sx.qty, 0 FROM productions sx WHERE sx.prod_date >= ? AND sx.prod_date < ? AND sx.tenant_id = ?",
        "SELECT pi.material_id, 0, pi.qty FROM production_items pi JOIN productions sx ON sx.id = pi.production_id WHERE sx.prod_date >= ? AND sx.prod_date < ? AND sx.tenant_id = ?",
        "SELECT a.product_id, 0, a.qty FROM order_auto_deductions a JOIN orders o ON o.id = a.order_id JOIN branches b ON b.id = a.branch_id
         WHERE o.created_at >= ? AND o.created_at < ? AND b.tenant_id = ? AND a.restored = 0 AND o.status NOT IN ('CANCELLED','DRAFT')",
        "SELECT ti.product_id, GREATEST(ti.counted_qty - ti.system_qty, 0), GREATEST(ti.system_qty - ti.counted_qty, 0) FROM stock_take_items ti JOIN stock_takes t ON t.id = ti.take_id
         JOIN branches b ON b.id = t.branch_id WHERE t.balanced_at >= ? AND t.balanced_at < ? AND b.tenant_id = ? AND t.status = 'BALANCED'",
    ];
    $denSau = date('Y-m-d', strtotime($den . ' +1 day'));
    $kq = $pdo->prepare('SELECT pid, SUM(nhap) AS nhap, SUM(xuat) AS xuat FROM (' . implode("\n UNION ALL ", $nguon) . ') x GROUP BY pid');
    $kq->execute(array_merge(...array_fill(0, count($nguon), [$tu, $denSau, $tenantId])));
    $map = [];
    foreach ($kq->fetchAll() as $r) $map[(int) $r['pid']] = ['nhap' => (float) $r['nhap'], 'xuat' => (float) $r['xuat']];
    return $map;
}

// ===== Tai san co dinh, phan bo chi phi tra truoc / doanh thu nhan truoc =====
function congThang(string $ym, int $n): string
{
    return date('Y-m', strtotime($ym . '-01 +' . $n . ' month'));
}

/** Lich khau hao duong thang: thang sau thang dua vao su dung, moi thang (nguyen gia - gia tri thanh ly) / so thang; thang cuoi lay phan con lai. */
function lichKhauHao(array $a): array
{
    $total = max(0.0, (float) $a['cost'] - (float) $a['salvage']);
    $n = max(1, (int) $a['life_months']);
    $per = round($total / $n);
    $start = congThang(substr((string) $a['in_service_date'], 0, 7), 1);
    $stopAfter = !empty($a['disposed_date']) ? substr((string) $a['disposed_date'], 0, 7) : null;
    $out = [];
    $done = 0.0;
    for ($i = 0; $i < $n; $i++) {
        $p = congThang($start, $i);
        if ($stopAfter !== null && $p > $stopAfter) break;
        $amt = $i === $n - 1 ? round($total - $done) : $per;
        $out[$p] = $amt;
        $done += $amt;
    }
    return $out;
}

/** Lich phan bo deu cho chi phi tra truoc / doanh thu nhan truoc: bat dau ngay tu thang bat dau. */
function lichPhanBo(array $it): array
{
    $n = max(1, (int) $it['months']);
    $per = round((float) $it['total'] / $n);
    $out = [];
    $done = 0.0;
    for ($i = 0; $i < $n; $i++) {
        $amt = $i === $n - 1 ? round((float) $it['total'] - $done) : $per;
        $out[congThang((string) $it['start_month'], $i)] = $amt;
        $done += $amt;
    }
    return $out;
}

/** Ghi cac ky khau hao / phan bo con thieu den het thang $den (Y-m). Lam lai nhieu lan khong bi trung (khoa duy nhat). Tra ve so dong moi. */
function trichPhanBoDen(PDO $pdo, int $tenantId, string $den): int
{
    $moi = 0;
    $ins = $pdo->prepare('INSERT IGNORE INTO allocation_entries (tenant_id, source, source_id, period, amount) VALUES (?,?,?,?,?)');
    $st = $pdo->prepare('SELECT * FROM fixed_assets WHERE tenant_id = ?');
    $st->execute([$tenantId]);
    foreach ($st->fetchAll() as $a) {
        foreach (lichKhauHao($a) as $p => $amt) {
            if ($p <= $den && $amt > 0) { $ins->execute([$tenantId, 'ASSET', $a['id'], $p, $amt]); $moi += $ins->rowCount(); }
        }
    }
    $st = $pdo->prepare('SELECT * FROM allocation_items WHERE tenant_id = ?');
    $st->execute([$tenantId]);
    foreach ($st->fetchAll() as $it) {
        foreach (lichPhanBo($it) as $p => $amt) {
            if ($p <= $den && $amt > 0) { $ins->execute([$tenantId, 'ITEM', $it['id'], $p, $amt]); $moi += $ins->rowCount(); }
        }
    }
    return $moi;
}

/** Tong khau hao + phan bo chi phi tra truoc DA TRICH trong nam: la chi phi duoc tru khi tinh TNCN theo thu nhap. */
function phanBoChiPhiNam(PDO $pdo, int $tenantId, string $nam): array
{
    $st = $pdo->prepare(
        "SELECT COALESCE(SUM(CASE WHEN e.source = 'ASSET' THEN e.amount ELSE 0 END),0) AS khau_hao,
                COALESCE(SUM(CASE WHEN e.source = 'ITEM' AND i.kind = 'PREPAID' THEN e.amount ELSE 0 END),0) AS tra_truoc
         FROM allocation_entries e LEFT JOIN allocation_items i ON e.source = 'ITEM' AND i.id = e.source_id
         WHERE e.tenant_id = ? AND e.period LIKE ?"
    );
    $st->execute([$tenantId, $nam . '-%']);
    $r = $st->fetch();
    return ['khau_hao' => (float) $r['khau_hao'], 'tra_truoc' => (float) $r['tra_truoc']];
}

// ===== Nhan su: bao hiem xa hoi, thue TNCN tien luong, nghi phep =====
// Tham so phap ly (so lieu 2026, giong Ke toan HKD) - ke toan PHAI doi chieu voi van ban hien hanh truoc khi dung that.
function thamSoLuong(): array
{
    return [
        'luong_co_so' => 2340000, 'luong_toi_thieu_vung' => [1 => 5310000, 2 => 4730000, 3 => 4140000, 4 => 3700000],
        'nld_bhxh' => 0.08, 'nld_bhyt' => 0.015, 'nld_bhtn' => 0.01,
        'dn_bhxh' => 0.175, 'dn_bhyt' => 0.03, 'dn_bhtn' => 0.01,
        'tran_boi_so' => 20, 'giam_tru_ban_than' => 15500000, 'giam_tru_phu_thuoc' => 6200000,
        'bieu_thue' => [[10000000, 5], [30000000, 10], [60000000, 20], [100000000, 30], [PHP_INT_MAX, 35]],
    ];
}

/** Bao hiem phai dong tren luong dong bao hiem: tran BHXH, BHYT = 20 lan luong co so; BHTN = 20 lan luong toi thieu vung. */
function tinhBaoHiem(float $luongDong, int $vung): array
{
    $p = thamSoLuong();
    $xh = min($luongDong, $p['luong_co_so'] * $p['tran_boi_so']);
    $tn = min($luongDong, ($p['luong_toi_thieu_vung'][max(1, min(4, $vung))]) * $p['tran_boi_so']);
    return [
        'nld' => (int) round($xh * $p['nld_bhxh']) + (int) round($xh * $p['nld_bhyt']) + (int) round($tn * $p['nld_bhtn']),
        'dn' => (int) round($xh * $p['dn_bhxh']) + (int) round($xh * $p['dn_bhyt']) + (int) round($tn * $p['dn_bhtn']),
    ];
}

/** Thue TNCN tien luong luy tien tung phan tren thu nhap tinh thue cua thang. */
function thueTncnTienLuong(float $thuNhapTinhThue): int
{
    $tax = 0.0;
    $truoc = 0.0;
    foreach (thamSoLuong()['bieu_thue'] as [$tran, $suat]) {
        if ($thuNhapTinhThue <= $truoc) break;
        $tax += (min($thuNhapTinhThue, $tran) - $truoc) * $suat / 100;
        $truoc = $tran;
    }
    return (int) round($tax);
}

function loaiHopDong(): array
{
    return ['PROBATION' => 'Thử việc', 'FIXED' => 'Có thời hạn', 'INDEFINITE' => 'Không thời hạn', 'SEASONAL' => 'Thời vụ'];
}

/** Dem so ngay nghi (tru Chu nhat) giua hai ngay, tinh ca hai dau. */
function demNgayNghi(string $tu, string $den): float
{
    $n = 0;
    for ($t = strtotime($tu); $t <= strtotime($den); $t += 86400) {
        if ((int) date('w', $t) !== 0) $n++;
    }
    return (float) $n;
}

/** Ngay phep nam da dung (da duyet) va con lai cua 1 nhan vien trong nam. */
function soDuNghiPhep(PDO $pdo, int $userId, string $nam, float $quyDinh): array
{
    $st = $pdo->prepare("SELECT COALESCE(SUM(days),0) FROM leave_requests WHERE user_id = ? AND leave_type = 'ANNUAL' AND status = 'APPROVED' AND YEAR(from_date) = ?");
    $st->execute([$userId, $nam]);
    $dung = (float) $st->fetchColumn();
    return ['quy_dinh' => $quyDinh, 'da_dung' => $dung, 'con_lai' => $quyDinh - $dung];
}

// ===== Vat tu tieu hao, qua tang theo moc hoa don (tu tru kho) =====
/**
 * Ap dung cho 1 don vua hoan tat: tru kho cac vat tu tieu hao (vd tui nilon moi don) va qua tang theo moc hoa don (chi bac cao nhat dat duoc).
 * Chi tru toi da so ton hien co (khong tao ton am). Ghi lai tung dong de truy vet va hoan kho khi huy don.
 */
function apDungVatTuVaQua(PDO $pdo, int $tenantId, int $branchId, int $orderId, float $orderTotal): void
{
    $st = $pdo->prepare("SELECT * FROM auto_deduct_rules WHERE tenant_id = ? AND is_active = 1 AND min_total <= ? ORDER BY min_total DESC, id");
    $st->execute([$tenantId, $orderTotal]);
    $rules = $st->fetchAll();
    $giftDone = false;
    foreach ($rules as $r) {
        if ($r['kind'] === 'GIFT') {
            if ($giftDone) continue;   // chi tang 1 bac (bac cao nhat dat duoc)
            $giftDone = true;
        }
        $inv = $pdo->prepare('SELECT id, quantity FROM inventory WHERE branch_id = ? AND product_id = ? AND variant_id IS NULL FOR UPDATE');
        $inv->execute([$branchId, (int) $r['product_id']]);
        $row = $inv->fetch();
        if (!$row || (float) $row['quantity'] <= 0) continue;
        $take = min((float) $r['qty'], (float) $row['quantity']);
        $shelfNow = $pdo->prepare('SELECT shelf_qty FROM inventory WHERE id = ?');
        $shelfNow->execute([$row['id']]);
        $shelfTake = min((float) $shelfNow->fetchColumn(), $take);
        $pdo->prepare('UPDATE inventory SET quantity = quantity - ?, shelf_qty = GREATEST(0, shelf_qty - ?) WHERE id = ?')->execute([$take, $take, $row['id']]);
        $cost = $pdo->prepare('SELECT cost_price FROM products WHERE id = ? AND tenant_id = ?');
        $cost->execute([(int) $r['product_id'], $tenantId]);
        $pdo->prepare('INSERT INTO order_auto_deductions (order_id, branch_id, kind, product_id, qty, cost_price, shelf_taken) VALUES (?,?,?,?,?,?,?)')
            ->execute([$orderId, $branchId, $r['kind'], (int) $r['product_id'], $take, (float) ($cost->fetchColumn() ?: 0), $shelfTake]);
    }
}

/** Hoan kho cac vat tu / qua da tru tu dong khi huy don. */
function hoanVatTuVaQua(PDO $pdo, int $orderId): void
{
    $st = $pdo->prepare('SELECT * FROM order_auto_deductions WHERE order_id = ? AND restored = 0');
    $st->execute([$orderId]);
    foreach ($st->fetchAll() as $d) {
        $pdo->prepare('UPDATE inventory SET quantity = quantity + ?, shelf_qty = shelf_qty + ? WHERE branch_id = ? AND product_id = ? AND variant_id IS NULL')->execute([$d['qty'], (float) $d['shelf_taken'], $d['branch_id'], $d['product_id']]);
        $pdo->prepare('UPDATE order_auto_deductions SET restored = 1 WHERE id = ?')->execute([$d['id']]);
    }
}

// ===== Danh sach mo/dong cua, tu cham cong khi mo/dong ca =====
function layChecklist(PDO $pdo, int $tenantId, string $kind): array
{
    $st = $pdo->prepare('SELECT id, label FROM checklist_items WHERE tenant_id = ? AND kind = ? AND is_active = 1 ORDER BY sort_order, id');
    $st->execute([$tenantId, $kind]);
    return $st->fetchAll();
}

/** Doc ket qua tick tu form: moi muc chua tick phai ghi ly do. Tra ve [danh sach ket qua, loi|null]. */
function docChecklistTuForm(array $items): array
{
    $out = [];
    foreach ($items as $it) {
        $id = (int) $it['id'];
        $done = !empty($_POST['chk'][$id]) ? 1 : 0;
        $note = trim(mb_substr((string) ($_POST['chk_note'][$id] ?? ''), 0, 255));
        if (!$done && $note === '') {
            return [[], 'Mục "' . $it['label'] . '" chưa tick: hãy ghi lý do chưa làm.'];
        }
        $out[] = ['label' => $it['label'], 'done' => $done, 'note' => $note !== '' ? $note : null];
    }
    return [$out, null];
}

function luuChecklist(PDO $pdo, int $shiftId, string $kind, array $results): void
{
    $ins = $pdo->prepare('INSERT INTO shift_checklist_results (shift_id, kind, label, done, note) VALUES (?,?,?,?,?)');
    foreach ($results as $r) {
        $ins->execute([$shiftId, $kind, $r['label'], $r['done'], $r['note']]);
    }
}

/** Mo ca tu cham cong vao (neu hom nay chua co dong cham cong). */
function chamCongVao(PDO $pdo, int $tenantId, int $userId): void
{
    $pdo->prepare("INSERT IGNORE INTO attendance (tenant_id, user_id, work_date, time_in, note) VALUES (?,?,CURDATE(),CURTIME(),'Tự chấm công khi mở ca')")->execute([$tenantId, $userId]);
}

/** So dien thoai doc tu file Excel: o kieu SO bi mat so 0 dau (0901... -> 901...), hoac ghi kieu +84. Dua ve dang 0xxxxxxxxx. */
function chuanSdtTuFile(string $raw): ?string
{
    $raw = trim($raw);
    if ($raw === '') return null;
    if (!preg_match('/^[+\d\s.()\-]+$/', $raw)) return mb_substr($raw, 0, 50);
    $so = preg_replace('/\D/', '', (string) preg_replace('/\.0$/', '', $raw));
    if (preg_match('/^84([2-9]\d{8,9})$/', $so, $m)) return '0' . $m[1];
    if (preg_match('/^[2-9]\d{8,9}$/', $so)) return '0' . $so;
    return $so !== '' ? $so : null;
}

/** Dong ca tu cham cong ra: dong cham cong gan nhat (hom nay hoac hom qua) con thieu gio ra. */
function chamCongRa(PDO $pdo, int $tenantId, int $userId): void
{
    $pdo->prepare('UPDATE attendance SET time_out = CURTIME() WHERE tenant_id = ? AND user_id = ? AND time_in IS NOT NULL AND time_out IS NULL AND work_date >= DATE_SUB(CURDATE(), INTERVAL 1 DAY) AND TIMESTAMP(work_date, time_in) >= DATE_SUB(NOW(), INTERVAL 16 HOUR) ORDER BY work_date DESC LIMIT 1')->execute([$tenantId, $userId]);
}

/**
 * Don vua tao trong N phut cua cung nguoi ban, cung chi nhanh, cung danh sach hang va so luong: nghi bam nham 2 lan hoac quet trung.
 * Tra ve ma don cu neu trung, null neu khong.
 */
function donTrungGanDay(PDO $pdo, int $branchId, int $userId, array $items, string $customerPhone = '', int $phut = 3): ?string
{
    // Chi canh bao khi du dau hieu "bam nham": co khach cu the, hoac don co tu 3 mat hang tro len.
    // Don 1-2 mat hang cho khach le giong nhau (hai nguoi cung mua 1 goi thuoc) la binh thuong, khong hoi.
    $cid = null;
    if ($customerPhone !== '') {
        $c = $pdo->prepare('SELECT id FROM customers WHERE phone = ? AND tenant_id = ? LIMIT 1');
        $c->execute([$customerPhone, currentTenantId()]);
        $cid = $c->fetchColumn() ?: null;
    }
    if ($cid === null && count($items) < 3) {
        return null;
    }
    $sig = [];
    foreach ($items as $it) {
        $sig[] = (int) ($it['product_id'] ?? 0) . ':' . (int) ($it['variant_id'] ?? 0) . ':' . round((float) ($it['quantity'] ?? 0), 3);
    }
    sort($sig);
    $st = $pdo->prepare("SELECT id, code FROM orders WHERE branch_id = ? AND sold_by_id = ? AND (customer_id <=> ?) AND status <> 'DRAFT' AND status <> 'CANCELLED' AND created_at >= DATE_SUB(NOW(), INTERVAL ? MINUTE) ORDER BY id DESC LIMIT 5");
    $st->execute([$branchId, $userId, $cid, $phut]);
    $oi = $pdo->prepare('SELECT product_id, variant_id, quantity FROM order_items WHERE order_id = ?');
    foreach ($st->fetchAll() as $o) {
        $oi->execute([$o['id']]);
        $s2 = [];
        foreach ($oi->fetchAll() as $r) {
            $s2[] = (int) $r['product_id'] . ':' . (int) $r['variant_id'] . ':' . round((float) $r['quantity'], 3);
        }
        sort($s2);
        if ($s2 === $sig) return $o['code'];
    }
    return null;
}

/** Hoan so luong tren ke da bi tru khi ban cac mat hang cua don (chi phan thuc su da tru tren ke luc ban). */
function hoanKeKhiHuy(PDO $pdo, int $orderId): void
{
    $st = $pdo->prepare('SELECT * FROM order_shelf_deductions WHERE order_id = ? AND restored = 0');
    $st->execute([$orderId]);
    foreach ($st->fetchAll() as $d) {
        $pdo->prepare('UPDATE inventory SET shelf_qty = LEAST(quantity, shelf_qty + ?) WHERE branch_id = ? AND product_id = ? AND variant_id IS NULL')->execute([$d['qty'], $d['branch_id'], $d['product_id']]);
        $pdo->prepare('UPDATE order_shelf_deductions SET restored = 1 WHERE id = ?')->execute([$d['id']]);
    }
}

/**
 * Ngay phat sinh khoan no CU NHAT CON CHUA TRA cua tung khach dang no: [customer_id => 'Y-m-d H:i:s'].
 * Tien khach tra duoc tru vao khoan cu truoc, nen khoan con lai la cac lan ghi no gan nhat cong don cho den khi
 * bang so no hien tai. Khong duoc lay lan ghi no dau tien trong lich su: khach da tra het no cu roi moi no lai
 * hom qua se bi bao la "no 300 ngay".
 */
function noKhachTuNgay(PDO $pdo, int $tenantId): array
{
    $st = $pdo->prepare(
        'SELECT e.customer_id, c.debt, SUM(e.amount) AS so, MIN(e.created_at) AS tu
         FROM customer_debt_entries e JOIN customers c ON c.id = e.customer_id
         WHERE c.tenant_id = ? AND c.debt > 0
         GROUP BY e.customer_id, c.debt, COALESCE(e.order_id, -e.id)
         HAVING so > 0 ORDER BY e.customer_id, tu DESC'
    );
    $st->execute([$tenantId]);
    $out = $conLai = [];
    foreach ($st->fetchAll() as $r) {
        $id = (int) $r['customer_id'];
        $conLai[$id] ??= (float) $r['debt'];
        if ($conLai[$id] > 0.5) {
            $out[$id] = $r['tu'];
            $conLai[$id] -= (float) $r['so'];
        }
    }
    return $out;
}

/**
 * Tong tien don khi SUA don (sau chiet khau, gom phi giao). Don duoc lam tron nghin dong luc ban (hoac cua hang dang bat
 * lam tron) thi van lam tron: neu khong, chi sua ghi chu cung lam tong lech voi so tien khach da tra.
 */
function tongDonSauKhiSua(array $donCu, float $subTotal, float $discount): float
{
    $phiGiao = (float) $donCu['shipping_fee'];
    $chenhLamTron = (float) $donCu['total_amount'] - ((float) $donCu['sub_total'] - (float) $donCu['discount'] + $phiGiao);
    if (abs($subTotal - (float) $donCu['sub_total']) < 0.005 && abs($discount - (float) $donCu['discount']) < 0.005) {
        return (float) $donCu['total_amount'];
    }
    $tienHang = $subTotal - $discount;
    if (abs($chenhLamTron) > 0.005 || getSetting('round_total', '0') === '1') {
        $tienHang = round($tienHang / 1000) * 1000;
    }
    return $tienHang + $phiGiao;
}
