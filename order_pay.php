<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
require_once __DIR__ . '/inc_cong_no.php';
$currentUser = requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('orders.php');
checkCsrf();

$pdo = db();
$orderId = (int) ($_POST['order_id'] ?? 0);
$amount = postFloat('amount');
$payMethod = in_array($_POST['method'] ?? '', ['CASH', 'BANK_TRANSFER', 'CARD', 'QR_CODE'], true) ? $_POST['method'] : 'CASH';
$ghiNo = ($_POST['action'] ?? '') === 'ghi_no' && isManagerTier();   // dua phan con thieu cua don da hoan thanh vao cong no khach
$loi = null;

$order = layDonHangCuaToi($orderId);

// Thu ngan (CASHIER) khong duoc ghi nhan thu no cho don cua chi nhanh khac.
if ($order && !hasRole('ADMIN', 'MANAGER') && (int) $order['branch_id'] !== effectiveBranchId($currentUser)) {
    $order = null;
}

if ($order) {   // don dat truoc co the khong gan khach: van thu tien duoc
    $trangThaiThu = ['APPROVED', 'PACKED', 'SHIPPED', 'COMPLETED'];
    if (!in_array($order['status'], $trangThaiThu, true)) {
        $loi = $order['status'] === 'DRAFT' ? 'Đơn chưa duyệt. Hãy duyệt đơn rồi ghi nhận thu tiền.' : 'Đơn đã hủy nên không thu tiền được.';
    } elseif (!$ghiNo && $amount <= 0) {
        $loi = 'Số tiền thu phải lớn hơn 0.';
    } else {
        if ($order['customer_id']) canDoiNoKhach($pdo, (int) currentTenantId(), (int) $order['customer_id']);   // tien khach da tra truc tiep truoc day phai tru vao don truoc khi thu them
        $pdo->beginTransaction();
        try {
            // Khóa dòng đơn rồi tính số còn phải trả BÊN TRONG transaction - bấm 2 lần liên tiếp không còn
            // cùng thấy "còn nợ 400.000" rồi cùng thu 400.000.
            $lock = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
            $lock->execute([$orderId]);
            $order = $lock->fetch();
            if ($order && in_array($order['status'], $trangThaiThu, true)) {
                if ($ghiNo) {
                    $thu = ghiNoDonHoanThanh($pdo, $orderId, (int) $currentUser['id']);
                    if ($thu > 0) logActivity('CUSTOMER_DEBT_ADJUST', 'customer_id=' . (int) $order['customer_id'] . ' ghi thêm nợ ' . money($thu) . ', đơn ' . $order['code'] . ' đã hoàn thành còn thiếu tiền');
                } else {
                    $thu = ghiThuDon($pdo, $order, $amount, $payMethod, 'Thu nợ đơn hàng ' . $order['code'], 'Thu nợ đơn hàng', (int) $currentUser['id']);
                    if ($thu > 0) logActivity('ORDER_PAY', "order_id=$orderId amount=$thu");
                    else $loi = 'Đơn này đã thanh toán đủ, không ghi thêm khoản thu.';
                }
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            $loi = loiDeHieu($ex);
        }
    }
}

redirect('order_view.php?id=' . $orderId . ($loi ? '&err=' . urlencode($loi) : ''));
