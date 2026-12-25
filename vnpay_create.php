<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/inc_functions.php';
require_once __DIR__ . '/inc_vnpay.php';

$orderCode = $_POST['order'] ?? '';
$pdo = db();
$stmt = $pdo->prepare("SELECT * FROM subscription_payments WHERE order_code = ? AND status <> 'SUCCESS'");
$stmt->execute([$orderCode]);
$payment = $stmt->fetch();

if (!$payment || !vnpayConfigured()) {
    http_response_code(404);
    exit('Không tìm thấy đơn thanh toán hoặc thanh toán online chưa được cấu hình.');
}

// Lan truoc bi huy / that bai: mo lai don de khach thanh toan lai bang chinh link nay.
$pdo->prepare("UPDATE subscription_payments SET status = 'PENDING' WHERE id = ? AND status = 'FAILED'")->execute([$payment['id']]);

$url = vnpayBuildPaymentUrl(vnpayMaLanThu($orderCode), (int) $payment['amount'], 'QLBH-CLOUD_' . $orderCode);
redirect($url);
