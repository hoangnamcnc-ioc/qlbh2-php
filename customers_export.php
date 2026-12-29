<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
require_once __DIR__ . '/inc_xlsx.php';
requireRole('ADMIN', 'MANAGER');

$pdo = db();
$customersStmt = $pdo->prepare('SELECT c.*, g.name AS nhom FROM customers c LEFT JOIN customer_groups g ON g.id = c.group_id WHERE c.tenant_id = ? ORDER BY c.created_at DESC, c.id DESC');
$customersStmt->execute([currentTenantId()]);
$customers = $customersStmt->fetchAll();
logActivity('EXPORT_CUSTOMERS', count($customers) . ' khách hàng');

$rows = [['Mã khách hàng', 'Tên khách hàng', 'Số điện thoại', 'Địa chỉ', 'Nhóm khách hàng', 'Nợ hiện tại', 'Điểm tích lũy']];   // cung ten cot voi file nhap (customers_import.php)
foreach ($customers as $c) {
    $rows[] = [$c['code'], $c['name'], $c['phone'], $c['address'], $c['nhom'], $c['debt'], $c['loyalty_points']];
}
downloadXlsx($rows, 'khach_hang.xlsx');
