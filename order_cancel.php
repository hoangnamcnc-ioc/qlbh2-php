<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
require_once __DIR__ . '/inc_cong_no.php';
$currentUser = requireRole('ADMIN', 'MANAGER');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('orders.php');
checkCsrf();

$pdo = db();
$orderId = (int) ($_POST['order_id'] ?? 0);
$reason = post('reason');
if ($reason === '__OTHER__') {
    $reason = post('reason_other');
}
$reason = $reason ?: null;

$order = layDonHangCuaToi($orderId);

if ($order && $order['status'] !== 'CANCELLED') {
    if (kyDaKhoa((string) $order['created_at'])) {
        redirect('order_view.php?id=' . $orderId . '&err=' . urlencode('Đơn thuộc kỳ đã khóa sổ đến ' . date('d/m/Y', strtotime(ngayKhoaSo())) . ', không hủy được.'));
    }
    // Đơn đã có phiếu trả hàng: hủy nữa sẽ hoàn kho/tiền lần thứ hai cho cùng số hàng đó.
    $returnCheck = $pdo->prepare('SELECT COUNT(*) FROM order_returns WHERE order_id = ?');
    $returnCheck->execute([$orderId]);
    if ((int) $returnCheck->fetchColumn() > 0) {
        redirect('order_view.php?id=' . $orderId . '&err=' . urlencode('Đơn này đã có phiếu trả hàng nên không thể hủy nữa (hàng và tiền đã được hoàn theo phiếu trả).'));
    }
    // Tien khach da tra no truc tiep phai nam trong don truoc khi huy, neu khong se khong hoan lai cho khach.
    if ($order['customer_id']) canDoiNoKhach($pdo, (int) currentTenantId(), (int) $order['customer_id']);
    $pdo->beginTransaction();
    try {
        // Khoa dong don roi doc lai trang thai: hai nguoi cung bam Huy se khong cung hoan kho/tien hai lan.
        $lockSt = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
        $lockSt->execute([$orderId]);
        $order = $lockSt->fetch();
        if (!$order || $order['status'] === 'CANCELLED') {
            $pdo->rollBack();
            redirect('order_view.php?id=' . $orderId . '&err=' . urlencode('Đơn hàng này đã được hủy từ trước.'));
        }
        // Phieu tra co the vua duoc lap boi nguoi khac trong luc cho khoa.
        $returnCheck->execute([$orderId]);
        if ((int) $returnCheck->fetchColumn() > 0) {
            $pdo->rollBack();
            redirect('order_view.php?id=' . $orderId . '&err=' . urlencode('Đơn này vừa có phiếu trả hàng nên không thể hủy nữa.'));
        }
        huyDonHangTrongGiaoDich($pdo, $order, (int) $currentUser['id'], $reason);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        redirect('order_view.php?id=' . $orderId . '&err=' . urlencode('Hủy đơn thất bại, vui lòng thử lại. Nếu vẫn lỗi, liên hệ hỗ trợ.'));
    }
} elseif (!$order) {
    redirect('orders.php?err=' . urlencode('Không tìm thấy đơn hàng này.'));
} elseif ($order['status'] === 'CANCELLED') {
    redirect('order_view.php?id=' . $orderId . '&err=' . urlencode('Đơn hàng này đã được hủy từ trước.'));
}

redirect('order_view.php?id=' . $orderId);
