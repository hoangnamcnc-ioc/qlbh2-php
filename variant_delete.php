<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
requireRole('ADMIN', 'MANAGER');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('products.php');
checkCsrf();

$pdo = db();
$tenantId = currentTenantId();
$variantId = (int) ($_POST['variant_id'] ?? 0);
$productId = (int) ($_POST['product_id'] ?? 0);

$ownVariant = $pdo->prepare('SELECT sku, name FROM product_variants WHERE id = ? AND tenant_id = ?');
$ownVariant->execute([$variantId, $tenantId]);
$bienThe = $ownVariant->fetch();
if (!$bienThe) {
    redirect('product_form.php?id=' . $productId);
}

// Chi xoa han khi chua tung ban, chua tung nhap va khong con ton - neu khong se mat ton kho / lich su nhap hang.
$stmt = $pdo->prepare(
    'SELECT EXISTS(SELECT 1 FROM order_items WHERE variant_id = ?)
         OR EXISTS(SELECT 1 FROM stock_receipt_items WHERE variant_id = ?)
         OR EXISTS(SELECT 1 FROM inventory WHERE variant_id = ? AND quantity <> 0)'
);
$stmt->execute([$variantId, $variantId, $variantId]);
$coLichSu = (bool) (int) $stmt->fetchColumn();
if (!$coLichSu) {
    try {
        $pdo->prepare('DELETE FROM product_variants WHERE id = ?')->execute([$variantId]);
    } catch (PDOException $ex) {
        $coLichSu = true; // con phieu kiem kho / chuyen kho / dieu chinh gia... tham chieu toi
    }
}
if ($coLichSu) {
    $pdo->prepare('UPDATE product_variants SET is_active = 0 WHERE id = ?')->execute([$variantId]);
}
logActivity('VARIANT_DELETE', $bienThe['sku'] . ' ' . $bienThe['name'] . ($coLichSu ? ': ngừng bán (đã có lịch sử)' : ': xóa'));

redirect('product_form.php?id=' . $productId);
