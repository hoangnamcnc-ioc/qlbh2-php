<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
require_once __DIR__ . '/inc_xlsx.php';
requireRole('ADMIN', 'MANAGER');

$pdo = db();
$paymentLabels = ['CASH' => 'Tiền mặt', 'BANK_TRANSFER' => 'Chuyển khoản', 'CARD' => 'Quẹt thẻ', 'QR_CODE' => 'Quét mã QR'];
$typeLabels = ['RECEIPT' => 'Phiếu thu', 'PAYMENT' => 'Phiếu chi'];
$loaiRieng = ['OWNER_DRAW' => ' (chủ rút)', 'OWNER_DEPOSIT' => ' (chủ góp vốn)', 'TRANSFER' => ' (chuyển quỹ)', 'HUY' => ''];

$from = $_GET['from'] ?? date('Y-m-d', strtotime('-30 days'));
$to = $_GET['to'] ?? date('Y-m-d');
$fromDt = $from . ' 00:00:00';
$toDt = $to . ' 23:59:59';
$typeFilter = $_GET['type'] ?? '';
$branchFilter = (int) ($_GET['branch_id'] ?? 0);
$paymentFilter = $_GET['payment_method'] ?? '';
$staffFilter = (int) ($_GET['staff_id'] ?? 0);

$where = ['ce.created_at BETWEEN ? AND ?', 'b.tenant_id = ?'];
$params = [$fromDt, $toDt, currentTenantId()];
if ($typeFilter === 'RECEIPT' || $typeFilter === 'PAYMENT') {
    $where[] = 'ce.type = ?';
    $params[] = $typeFilter;
}
if ($branchFilter) {
    $where[] = 'ce.branch_id = ?';
    $params[] = $branchFilter;
}
if (array_key_exists($paymentFilter, $paymentLabels)) {
    $where[] = 'ce.payment_method = ?';
    $params[] = $paymentFilter;
}
if ($staffFilter) {
    $where[] = 'ce.created_by_id = ?';
    $params[] = $staffFilter;
}
$whereSql = implode(' AND ', $where);

$stmt = $pdo->prepare(
    "SELECT ce.*, b.name AS branch_name, u.name AS created_by_name, o.code AS order_code, r.code AS receipt_code,
            EXISTS (SELECT 1 FROM cashbook_entries h WHERE h.code = CONCAT(ce.code, '-H')) AS da_huy
     FROM cashbook_entries ce JOIN branches b ON b.id = ce.branch_id JOIN users u ON u.id = ce.created_by_id
     LEFT JOIN orders o ON o.id = ce.order_id
     LEFT JOIN stock_receipts r ON r.id = ce.receipt_id
     WHERE $whereSql ORDER BY ce.created_at DESC, ce.id DESC"
);
$stmt->execute($params);
$entries = $stmt->fetchAll();

$rows = [['Mã phiếu', 'Loại', 'Nguồn', 'Chứng từ liên quan', 'Lý do', 'Hình thức', 'Chi nhánh', 'Người tạo', 'Ngày', 'Số tiền thu', 'Số tiền chi']];   // phieu huy ghi so am
foreach ($entries as $en) {
    $rows[] = [
        $en['code'], ($typeLabels[$en['type']] ?? $en['type']) . ($loaiRieng[$en['category'] ?? ''] ?? '') . ($en['da_huy'] ? ' (đã hủy)' : (str_ends_with($en['code'], '-H') ? ' (phiếu hủy)' : '')),
        $en['auto_generated'] ? 'Tự động' : 'Thủ công', $en['order_code'] ?: ($en['receipt_code'] ?: ''),
        $en['reason'], $paymentLabels[$en['payment_method']] ?? $en['payment_method'], $en['branch_name'], $en['created_by_name'],
        $en['created_at'], $en['type'] === 'RECEIPT' ? $en['amount'] : '', $en['type'] === 'PAYMENT' ? $en['amount'] : '',
    ];
}
downloadXlsx($rows, 'so_quy.xlsx');
