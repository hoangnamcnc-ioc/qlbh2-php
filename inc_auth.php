<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/inc_functions.php';
require_once __DIR__ . '/inc_mail.php';

if (session_status() === PHP_SESSION_NONE) {
    // Dat ten cookie session rieng theo tung deployment (dua tren AUTH_SALT) thay vi dung
    // ten mac dinh PHPSESSID - tranh xung dot/de doan ten cookie khi hosting chia se co
    // nhieu app PHP khac chay chung 1 domain/subdomain.
    session_name('qlbh2_' . substr(hash('sha256', AUTH_SALT), 0, 12));
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        // Bat co 'secure' khi truy cap qua HTTPS (deploy that len app.kt-soft.vn se luon la
        // HTTPS) - tren local/HTTP (vd dang test) van hoat dong binh thuong vi co dieu kien.
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'),
    ]);
    session_start();
}

function currentUser(): ?array
{
    return $_SESSION['user'] ?? null;
}

/** Dấu của mật khẩu đang dùng, giữ trong phiên: mật khẩu đổi thì dấu khác đi và các phiên cũ tự hết hiệu lực. */
function dauMatKhau(string $passwordHash): string
{
    return substr(hash('sha256', $passwordHash), 0, 32);
}

/**
 * Đồng bộ lại role/chi nhánh/trạng thái hoạt động của user trong session với dữ liệu mới nhất
 * trong DB — tránh trường hợp tài khoản đã bị khóa/đổi quyền nhưng phiên đăng nhập cũ (trình
 * duyệt vẫn đang mở) tiếp tục hoạt động với quyền cũ cho đến khi tự đăng xuất. Chỉ chạy 1 lần
 * mỗi request nhờ cờ tĩnh, nên chi phí thêm là 1 câu SELECT đơn giản theo khóa chính.
 */
function refreshUserSession(): void
{
    static $checked = false;
    if ($checked || empty($_SESSION['user'])) {
        return;
    }
    $checked = true;

    $stmt = db()->prepare('SELECT role, branch_id, tenant_id, is_active, name, custom_role_id, password_hash FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user']['id']]);
    $fresh = $stmt->fetch();

    if (!$fresh || !$fresh['is_active']) {
        $_SESSION = [];
        session_destroy();
        redirect('login.php?locked=1');
    }

    // Mat khau da doi (tu doi o may khac, dat lai qua email, hoac chu cua hang dat lai): phien cu phai dang nhap lai.
    // Phien mo tu truoc khi co tinh nang nay chua co dau thi nhan dau hien tai, khong bi day ra dot ngot.
    $dau = dauMatKhau($fresh['password_hash']);
    if (!hash_equals($_SESSION['mk'] ?? $dau, $dau)) {
        $_SESSION = [];
        session_destroy();
        redirect('login.php?doimk=1');
    }
    $_SESSION['mk'] = $dau;

    $_SESSION['user']['role'] = $fresh['role'];
    $_SESSION['user']['branch_id'] = $fresh['branch_id'];
    $_SESSION['user']['tenant_id'] = $fresh['tenant_id'];
    $_SESSION['user']['name'] = $fresh['name'];
    // Dong bo lai vai tro tuy chinh moi request, giong het role/branch_id o tren - neu ADMIN vua
    // thu hoi hoac doi quyen cua vai tro tuy chinh, phien dang mo cua nhan vien phai nhan hieu
    // luc ngay, khong doi den khi ho tu dang xuat.
    $_SESSION['user']['custom_role_id'] = $fresh['custom_role_id'];
}

/**
 * Chặn truy cập nếu tenant (công ty) của user đang dùng thử đã hết hạn — không xóa dữ liệu,
 * chỉ khóa vào app cho tới khi nâng cấp lên PAID. Chỉ kiểm tra 1 lần/request giống
 * refreshUserSession(), và luôn cho qua trang trial_expired.php/logout.php để tránh vòng lặp
 * chuyển hướng.
 */
/** Het han: trang thuong thi chuyen sang trial_expired.php; API JSON (POS...) tra loi JSON 402 de man hinh bao
 * dung ly do thay vi nhan 1 trang HTML roi am tham chuyen sang "luu don offline". */
function chuyenSangTrangHetHan(): void
{
    $file = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $isJson = str_starts_with($file, 'pos_') || $file === 'redeem_gift.php' || $file === 'coupon_check.php'
        || stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== false;
    if ($isJson) {
        http_response_code(402);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Gói dùng thử/dịch vụ đã hết hạn. Vui lòng gia hạn để tiếp tục bán hàng.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    redirect('trial_expired.php');
}

function checkTrialExpiry(): void
{
    static $checked = false;
    if ($checked || empty($_SESSION['user'])) {
        return;
    }
    $checked = true;

    $currentFile = basename($_SERVER['SCRIPT_NAME']);
    // tenant_export.php: cua hang het han van PHAI lay duoc du lieu cua minh (quyen so huu du lieu).
    if (in_array($currentFile, ['trial_expired.php', 'logout.php', 'gia_han.php', 'tenant_export.php'], true)) {
        return;
    }

    $stmt = db()->prepare('SELECT id, name, plan, trial_ends_at, trial_reminder_sent_at, paid_until, owner_email, is_active, last_weekly_report_at, created_at FROM tenants WHERE id = ?');
    $stmt->execute([$_SESSION['user']['tenant_id']]);
    $tenant = $stmt->fetch();

    if (!$tenant || !$tenant['is_active']) {
        $_SESSION = [];
        session_destroy();
        redirect('login.php?locked=1');
    }

    if ($tenant['plan'] === 'TRIAL' && $tenant['trial_ends_at'] !== null && strtotime($tenant['trial_ends_at']) < time()) {
        chuyenSangTrangHetHan();
    }

    // paid_until = NULL nghia la khong gioi han (nang cap thu cong truoc khi co tinh nang thanh
    // toan online, hoac tenant #1 - chu so huu) - chi ap dung het han cho tenant da tung thanh
    // toan qua VNPay (co gia tri paid_until that).
    if ($tenant['plan'] === 'PAID' && $tenant['paid_until'] !== null && strtotime($tenant['paid_until']) < time()) {
        chuyenSangTrangHetHan();
    }

    maybeSendTrialReminder($tenant);
    maybeSendWeeklyReport($tenant);
}

/**
 * Gui email nhac con 3 ngay het han dung thu - chi gui 1 lan/tenant (danh dau qua
 * trial_reminder_sent_at). Khong dung cron (hosting khong co SSH/cron de tao job rieng) - kiem
 * tra ngay tren request cua chinh nguoi dung do khi ho dang nhap/dung app.
 *
 * Danh doi cua cach nay: khach KHONG mo app trong 3 ngay cuoi thi khong nhan duoc email nhac -
 * ma do lai dung la nhom de mat nhat. Dang ky hien cap 12 THANG dung thu (dang-ky.php), nen
 * khoang cach giua luc dang ky va luc nhac la rat dai. Neu ve sau thay nhieu khach im lang roi
 * het han ma khong ai nhac duoc, nen chuyen viec nhac sang cron (backup_cron.php da co san mau
 * goi qua HTTP kem key).
 */
function maybeSendTrialReminder(array $tenant): void
{
    if ($tenant['plan'] !== 'TRIAL' || $tenant['trial_ends_at'] === null || empty($tenant['owner_email'])) {
        return;
    }
    if ($tenant['trial_reminder_sent_at'] !== null) {
        return;
    }
    $secondsLeft = strtotime($tenant['trial_ends_at']) - time();
    if ($secondsLeft <= 0 || $secondsLeft > 3 * 86400) {
        return;
    }

    $daysLeft = max(1, (int) ceil($secondsLeft / 86400));
    $subject = "QLBH-CLOUD - Con {$daysLeft} ngay dung thu";
    $body = "Xin chao,\n\n"
        . "Goi dung thu QLBH-CLOUD cua ban ({$tenant['name']}) se het han sau {$daysLeft} ngay nua.\n"
        . "De tiep tuc su dung khong gian doan, vui long lien he nang cap len goi tra phi:\n\n"
        . "DT/Zalo: 0945289666\nEmail: hoangnamcnc@gmail.com\n\n"
        . "Sau khi het han dung thu, du lieu cua ban van duoc giu nguyen - chi tam khoa truy cap"
        . " cho toi khi nang cap.\n";
    sendMail($tenant['owner_email'], $subject, $body);

    db()->prepare('UPDATE tenants SET trial_reminder_sent_at = NOW() WHERE id = ?')->execute([$tenant['id']]);
}

/**
 * Gui email tom tat doanh thu/don hang 7 ngay qua cho chu cua hang, moi 7 ngay/lan - cung khong
 * dung cron (giong maybeSendTrialReminder), kiem tra tren chinh request cua nguoi dung do. Muc
 * tieu: tao thoi quen quay lai dung phan mem, khong chi de "quen" sau khi dang ky.
 */
function maybeSendWeeklyReport(array $tenant): void
{
    if (empty($tenant['owner_email'])) {
        return;
    }
    $lastSent = $tenant['last_weekly_report_at'] ?? $tenant['created_at'];
    if ($lastSent === null || (time() - strtotime($lastSent)) < 7 * 86400) {
        return;
    }

    $pdo = db();
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(o.total_amount),0) AS revenue, COUNT(*) AS order_count
         FROM orders o JOIN branches b ON b.id = o.branch_id
         WHERE b.tenant_id = ? AND o.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) AND o.status NOT IN ('CANCELLED','DRAFT')"
    );
    $stmt->execute([$tenant['id']]);
    $stats = $stmt->fetch();
    // Tru hang khach tra lai, cung cach tinh doanh thu voi trang Bao cao.
    $tra = $pdo->prepare("SELECT COALESCE(SUM(r.refund_amount),0) FROM order_returns r JOIN orders o ON o.id = r.order_id JOIN branches b ON b.id = o.branch_id WHERE b.tenant_id = ? AND r.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
    $tra->execute([$tenant['id']]);
    $stats['revenue'] = (float) $stats['revenue'] - (float) $tra->fetchColumn();

    // Khong lam phien chu cua hang neu tuan do khong co hoat dong gi - email rong khong co gia
    // tri, chi nen bao khi co so lieu thuc su de xem.
    if ((int) $stats['order_count'] > 0) {
        $subject = 'QLBH-CLOUD - Báo cáo tuần: ' . $tenant['name'];
        $body = "Tổng kết 7 ngày qua cho {$tenant['name']}:\n\n"
            . "Doanh thu: " . number_format((float) $stats['revenue'], 0, ',', '.') . "đ\n"
            . "Số đơn hàng: {$stats['order_count']}\n\n"
            . "Xem chi tiết tại: https://app.kt-soft.vn/reports.php\n";
        sendMail($tenant['owner_email'], $subject, $body);
    }

    $pdo->prepare('UPDATE tenants SET last_weekly_report_at = NOW() WHERE id = ?')->execute([$tenant['id']]);
}

/**
 * Bao cao CUOI NGAY qua email - khac maybeSendWeeklyReport() o 2 diem quan trong:
 *   1. Duoc goi tu daily_cron.php (cron THAT, hosting tu dong goi 1 lan/ngay), khong "an theo"
 *      request cua nguoi dung nhu maybeSendTrialReminder/maybeSendWeeklyReport - neu khong ai mo
 *      app hom do thi 2 ham kia se khong bao gio chay, con ham nay van chay dung gio.
 *   2. Tom tat 1 NGAY (hom nay), khong phai 7 ngay - dung y "chu quan dong cua ve nha la co bao
 *      cao trong hop thu" trong y tuong nang cap goc.
 * Chi gui neu hom do CO don hang (tranh lam phien nhung ngay nghi/khong mo cua) va CHUA gui trong
 * ngay (so sanh theo ngay duong lich, khong phai khoang cach gio, de cron chay lai nhieu lan trong
 * cung 1 ngay - vd hosting retry khi timeout - khong gui trung).
 */
function sendDailyReportForTenant(array $tenant): void
{
    if (empty($tenant['owner_email'])) {
        return;
    }
    if ($tenant['last_daily_report_at'] !== null && date('Y-m-d', strtotime($tenant['last_daily_report_at'])) === date('Y-m-d')) {
        return;
    }

    $pdo = db();
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(o.total_amount),0) AS revenue, COUNT(*) AS order_count,
                COALESCE(SUM(o.total_amount - o.paid_amount),0) AS chua_thu
         FROM orders o JOIN branches b ON b.id = o.branch_id
         WHERE b.tenant_id = ? AND DATE(o.created_at) = CURDATE() AND o.status NOT IN ('CANCELLED','DRAFT')"
    );
    $stmt->execute([$tenant['id']]);
    $stats = $stmt->fetch();
    // Tru hang khach tra lai, cung cach tinh doanh thu voi trang Bao cao.
    $tra = $pdo->prepare("SELECT COALESCE(SUM(r.refund_amount),0) FROM order_returns r JOIN orders o ON o.id = r.order_id JOIN branches b ON b.id = o.branch_id WHERE b.tenant_id = ? AND DATE(r.created_at) = CURDATE()");
    $tra->execute([$tenant['id']]);
    $stats['revenue'] = (float) $stats['revenue'] - (float) $tra->fetchColumn();

    if ((int) $stats['order_count'] > 0) {
        $topStmt = $pdo->prepare(
            "SELECT p.name, SUM(oi.quantity) AS sl
             FROM order_items oi JOIN orders o ON o.id = oi.order_id JOIN branches b ON b.id = o.branch_id
             JOIN products p ON p.id = oi.product_id
             WHERE b.tenant_id = ? AND DATE(o.created_at) = CURDATE() AND o.status NOT IN ('CANCELLED','DRAFT')
             GROUP BY oi.product_id ORDER BY sl DESC LIMIT 5"
        );
        $topStmt->execute([$tenant['id']]);
        $topLines = '';
        foreach ($topStmt->fetchAll() as $t) {
            $topLines .= '- ' . $t['name'] . ': ' . fmtQty($t['sl']) . "\n";
        }

        $subject = 'QLBH-CLOUD - Báo cáo cuối ngày ' . date('d/m/Y') . ': ' . $tenant['name'];
        $body = "Tổng kết hôm nay ({$tenant['name']}):\n\n"
            . 'Doanh thu: ' . money((float) $stats['revenue']) . "đ\n"
            . "Số đơn hàng: {$stats['order_count']}\n"
            . 'Chưa thu (bán chịu): ' . money((float) $stats['chua_thu']) . "đ\n\n"
            . ($topLines !== '' ? "Bán chạy nhất hôm nay:\n$topLines\n" : '')
            . "Xem chi tiết tại: https://app.kt-soft.vn/reports.php\n";
        sendMail($tenant['owner_email'], $subject, $body);
    }

    $pdo->prepare('UPDATE tenants SET last_daily_report_at = NOW() WHERE id = ?')->execute([$tenant['id']]);
}

/**
 * Sao luu dinh ky RIENG 1 tenant, gui email kem link tai ve co han dung 7 ngay - thay the y
 * tuong "sao luu vao Google Drive" trong de xuat goc: QLBH-CLOUD chay tren MAY CHU (hosting dung
 * chung), khong the ghi truc tiep vao 1 thu muc tren MAY CUA KHACH HANG du co hay khong co API -
 * khong giong ung dung desktop (QLBH-SOFT) co the ghi thang vao thu muc Drive da dong bo san.
 * Giai phap tuong duong kha thi phia server: dinh ky tao ban sao rieng cua tung cua hang, GUI
 * QUA EMAIL cho chu cua hang duoi dang link tai (khong dinh kem - file co the vuot gioi han dinh
 * kem cua nhieu nha cung cap email) - ho tu luu vao Drive/may tinh theo y ho, giai quyet dung
 * rui ro goc (sao luu dang nam CHUNG 1 noi voi du lieu goc) ma khong can dang ky OAuth Google
 * Drive (ngoai pham vi thuc te kha thi trong 1 lan lam).
 */
function sendBackupEmailForTenant(array $tenant): void
{
    if (empty($tenant['owner_email'])) {
        return;
    }
    $lastSent = $tenant['last_backup_email_at'];
    if ($lastSent !== null && (time() - strtotime($lastSent)) < 7 * 86400) {
        return;
    }

    $pdo = db();
    $filename = createTenantBackupFile((int) $tenant['id']);
    $token = bin2hex(random_bytes(32));
    $pdo->prepare('INSERT INTO tenant_backup_downloads (tenant_id, token, filename, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 7 DAY))')
        ->execute([$tenant['id'], $token, $filename]);

    $subject = 'QLBH-CLOUD - Sao lưu dữ liệu định kỳ: ' . $tenant['name'];
    $body = "Bản sao lưu dữ liệu định kỳ cho {$tenant['name']} đã sẵn sàng.\n\n"
        . "Tải về (liên kết có hạn dùng 7 ngày, chỉ tải được 1 lần):\n"
        . 'https://' . ($_SERVER['HTTP_HOST'] ?? 'app.kt-soft.vn') . "/tenant_backup_download.php?token=$token\n\n"
        . "Khuyên bạn lưu file này vào Google Drive, USB hoặc máy tính khác - tách biệt khỏi\n"
        . "nơi đang chứa dữ liệu chính, để phòng khi ổ cứng/máy chủ gặp sự cố.\n";
    sendMail($tenant['owner_email'], $subject, $body);

    $pdo->prepare('UPDATE tenants SET last_backup_email_at = NOW() WHERE id = ?')->execute([$tenant['id']]);
}

function requireLogin(): array
{
    $user = currentUser();
    if (!$user) {
        redirect('login.php');
    }
    refreshUserSession();
    checkTrialExpiry();

    $currentFile = basename($_SERVER['SCRIPT_NAME']);
    if (!empty($_SESSION['locked']) && !in_array($currentFile, ['lock.php', 'logout.php'], true)) {
        redirect('lock.php');
    }

    // Vai tro tuy chinh "chat" (co the 'strict'): khong kem quyen ban hang co ban cua thu ngan - chi
    // vao duoc khu Ban hang (POS, don hang, van chuyen...) khi duoc tich nhom 'pos'.
    $u = currentUser();
    $strictBlockGroup = null;
    if (!empty($u['custom_role_id']) && in_array('strict', currentUserPermissionGroups(), true)) {
        $f = basename($_SERVER['SCRIPT_NAME']);
        $g = detectPagePermissionGroup();
        // Vai tro 'chat': ngoai khu Ban hang con khoa trang Khach hang / Bao hanh co ban neu khong duoc tich nhom tuong ung.
        if ($g === 'pos' && !userHasPermissionGroup('pos')) $strictBlockGroup = 'pos';
        elseif (in_array($f, ['customers.php', 'customer_form.php', 'customer_view.php', 'customer_debt_reminders.php'], true) && !userHasPermissionGroup('customers') && !userHasPermissionGroup('pos')) $strictBlockGroup = 'customers';
        elseif (in_array($f, ['warranty_cards.php', 'warranty_claims.php', 'warranty_card_form.php', 'warranty_card_view.php', 'warranty_claim_form.php', 'warranty_claim_view.php'], true) && !userHasPermissionGroup('warranty') && !userHasPermissionGroup('pos')) $strictBlockGroup = 'warranty';
    }
    if ($strictBlockGroup !== null) {
        http_response_code(403);
        require_once __DIR__ . '/inc_header.php';
        echo '<div class="alert alert-error">Vai trò của bạn không được dùng khu ' . ['pos' => 'Bán hàng', 'customers' => 'Khách hàng', 'warranty' => 'Bảo hành'][$strictBlockGroup] . '.</div>';
        require_once __DIR__ . '/inc_footer.php';
        exit;
    }

    return currentUser();
}

/** Chỉ cho phép các role được liệt kê. Chặn (403) nếu không đúng quyền. */
function requireRole(string ...$roles): array
{
    $user = requireLogin();
    // Dung CHUNG logic voi hasRole() (bao gom ca phan mo rong cho vai tro tuy chinh) thay vi tu
    // kiem tra rieng $user['role'] - truoc day 2 ham nay tach doi nhau nen sua hasRole() se
    // khong co tac dung gi voi requireRole(), la duong gate thuc su duoc dung o dau moi file.
    if (!hasRole(...$roles)) {
        http_response_code(403);
        require_once __DIR__ . '/inc_header.php';
        echo '<div class="alert alert-error">Bạn không có quyền truy cập trang này.</div>';
        require_once __DIR__ . '/inc_footer.php';
        exit;
    }
    return $user;
}

function hasRole(string ...$roles): bool
{
    $user = currentUser();
    if (!$user) {
        return false;
    }
    if (in_array($user['role'], $roles, true)) {
        return true;
    }
    // Vai tro tuy chinh: CHI mo rong duoc yeu cau kem 'MANAGER' (vd requireRole('ADMIN','MANAGER')
    // o dau file cashbook.php, hoac hasRole('ADMIN','MANAGER') giua chung 1 file) - khong bao gio
    // mo rong duoc yeu cau 'ADMIN' dung 1 minh, nen cac trang chi ADMIN (users.php, settings.php,
    // backup.php...) tuyet doi khong the vao duoc qua vai tro tuy chinh. Va CHI ap dung dung file
    // dang chay (detectPagePermissionGroup() doc tu SCRIPT_NAME) - vai tro "Thu kho" duoc quyen
    // 'products' se qua duoc requireRole('ADMIN','MANAGER') o products.php nhung KHONG qua duoc
    // o cashbook.php, vi cashbook.php khong thuoc nhom 'products'.
    if (in_array('MANAGER', $roles, true) && !empty($user['custom_role_id'])) {
        $group = detectPagePermissionGroup();
        if ($group !== null && userHasPermissionGroup($group)) {
            return true;
        }
    }
    return false;
}

/**
 * Trang quản trị hệ thống (danh sách toàn bộ tenant) — CỐ Ý phá vỡ quy tắc "mỗi tenant chỉ
 * thấy dữ liệu của mình" vì đây là công cụ vận hành nền tảng cho chủ sở hữu (KT-SOFT), không
 * phải nghiệp vụ của 1 cửa hàng. Giới hạn chặt: chỉ ADMIN của tenant #1 (tenant khởi tạo sẵn
 * khi migrate, xem fix_multitenant_migrate.php) mới qua được, không dùng role thường.
 */
function requireSuperAdmin(): array
{
    $user = requireLogin();
    if ($user['role'] !== 'ADMIN' || (int) $user['tenant_id'] !== 1) {
        http_response_code(403);
        require_once __DIR__ . '/inc_header.php';
        echo '<div class="alert alert-error">Bạn không có quyền truy cập trang này.</div>';
        require_once __DIR__ . '/inc_footer.php';
        exit;
    }
    return $user;
}

// Chong do mat khau: khoa tam 15 phut sau 5 lan sai lien tiep THEO IP, luu o bang login_attempts
// (khong phai session) - ke tan cong xoa cookie/mo tab an danh se duoc session moi tinh, vo hieu
// hoan toan khoa kieu session. Khoa theo IP (khong phai theo email) de chan ca kieu do quet nhieu
// email tu 1 nguon.
//
// Dem THEM theo cap IP + email: bo dem theo IP bi xoa khi dang nhap dung, nen ke do mat khau chi can cu 4 lan
// lai dang nhap tai khoan cua chinh minh la do tiep duoc mai. Bo dem theo email chi xoa khi dung email do dang nhap.
function loginEmailAction(string $email): string
{
    return 'login_' . substr(md5(strtolower($email)), 0, 14); // cot action toi da 20 ky tu
}

function loginLockedUntil(string $email): int
{
    $secondsLeft = max(rateLimitSecondsLeft('login'), rateLimitSecondsLeft(loginEmailAction($email)));
    return $secondsLeft > 0 ? time() + $secondsLeft : 0;
}

function attemptLogin(string $email, string $password): ?array
{
    if (loginLockedUntil($email) > 0) {
        return null;
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE email = ? AND is_active = 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        rateLimitRecordFailure('login');
        rateLimitRecordFailure(loginEmailAction($email));
        return null;
    }

    rateLimitReset('login');
    rateLimitReset(loginEmailAction($email));
    $dau = dauMatKhau($user['password_hash']);
    unset($user['password_hash']);
    // Doi session ID moi khi dang nhap thanh cong - chan "session fixation" (ke tan cong dat
    // truoc 1 session ID roi du nan nhan dang nhap bang chinh ID do de chiem phien sau khi
    // dang nhap thanh cong).
    session_regenerate_id(true);
    $_SESSION['user'] = $user;
    $_SESSION['mk'] = $dau;
    require_once __DIR__ . '/inc_functions.php';
    logActivity('LOGIN', $user['email']);
    return $user;
}

function logout(): void
{
    $user = currentUser();
    if ($user) {
        require_once __DIR__ . '/inc_functions.php';
        logActivity('LOGOUT', $user['email'] ?? '');
    }
    $_SESSION = [];
    session_destroy();
}

/** Token CSRF cho form POST. */
function csrfToken(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function checkCsrf(): void
{
    // Tep gui len vuot post_max_size thi PHP bo ca $_POST: bao dung ly do, khong bao nham la het phien
    if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/form-data')) {
        trangBaoLoi('Tệp gửi lên quá lớn, máy chủ không nhận được. Vui lòng chọn tệp nhỏ hơn.', 413);
    }
    $token = (string) ($_POST['csrf'] ?? '');
    // hash_equals('', '') tra ve true (2 chuoi rong bang nhau) - neu khong co phien nao
    // (chua tung goi csrfToken() de sinh $_SESSION['csrf']) va request cung khong gui csrf,
    // ca 2 ve deu la chuoi rong va se "khop" mot cach sai lech, vo hieu hoa hoan toan kiem
    // tra CSRF cho cac trang cong khai khong bat buoc dang nhap truoc. Phai bat buoc session
    // da co token that (khong rong) truoc khi so sanh.
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $token)) {
        trangBaoLoi('Phiên làm việc không hợp lệ hoặc đã hết hạn. Bấm quay lại rồi lưu lần nữa, dữ liệu vừa nhập vẫn còn.', 403);
    }
    batKiemTraChat();
}
