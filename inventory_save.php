<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
$currentUser = requireRole('ADMIN', 'MANAGER');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('inventory.php');
}
checkCsrf();

$productId = postInt('product_id');
$variantId = postInt('variant_id') ?: null;
$branchId = postInt('branch_id');
$quantity = postQty('quantity');
$minStock = postInt('min_stock');
$maxStockRaw = post('max_stock');
$maxStock = $maxStockRaw === '' ? null : max(0, (int) $maxStockRaw);
$storageLocation = post('storage_location') ?: null;
$redirectTo = post('redirect');
// Chỉ cho phép chuyển hướng nội bộ (đường dẫn tương đối trong site), chặn open-redirect.
if ($redirectTo === '' || !preg_match('/^[a-zA-Z0-9_.\\-]+\\.php(\\?[a-zA-Z0-9_=&%.\\-]*)?$/', $redirectTo)) {
    $redirectTo = 'inventory.php';
}

if ($productId && $branchId) {
    $pdo = db();
    $tenantId = currentTenantId();

    // Xac nhan chi nhanh + san pham (va bien the neu co) thuc su thuoc tenant hien tai truoc
    // khi ghi ton kho - tranh ghi nham/co y ghi de ton kho cua tenant khac qua request thu cong.
    $ownBranch = $pdo->prepare('SELECT id FROM branches WHERE id = ? AND tenant_id = ?');
    $ownBranch->execute([$branchId, $tenantId]);
    $ownProduct = $pdo->prepare('SELECT id FROM products WHERE id = ? AND tenant_id = ?');
    $ownProduct->execute([$productId, $tenantId]);
    $ownVariantOk = true;
    if ($variantId) {
        $ownVariant = $pdo->prepare('SELECT id FROM product_variants WHERE id = ? AND product_id = ? AND tenant_id = ?');
        $ownVariant->execute([$variantId, $productId, $tenantId]);
        $ownVariantOk = (bool) $ownVariant->fetch();
    }
    if (!$ownBranch->fetch() || !$ownProduct->fetch() || !$ownVariantOk) {
        redirect($redirectTo);
    }

    $gioiHan = chiNhanhDuocSuaTon($currentUser);
    if ($gioiHan && $branchId !== $gioiHan) {
        redirect($redirectTo . (str_contains($redirectTo, '?') ? '&' : '?') . 'err=' . urlencode(LOI_SUA_TON_CHI_NHANH_KHAC));
    }

    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT quantity FROM inventory WHERE branch_id = ? AND product_id = ? AND variant_id <=> ? FOR UPDATE');
    $stmt->execute([$branchId, $productId, $variantId]);
    $oldQty = $stmt->fetchColumn();
    $stmt->closeCursor();
    $phieu = datTonKho($pdo, $branchId, (int) $currentUser['id'], [[$productId, $variantId, $quantity]], 'Sửa số tồn trực tiếp');
    // Form nao khong co o "Toi da", "Vi tri kho" (tung bien the) thi giu nguyen gia tri dang luu.
    $pdo->prepare('UPDATE inventory SET min_stock = ?, max_stock = IF(?, ?, max_stock), storage_location = IF(?, ?, storage_location) WHERE branch_id = ? AND product_id = ? AND variant_id <=> ?')
        ->execute([$minStock, (int) isset($_POST['max_stock']), $maxStock, (int) isset($_POST['storage_location']), $storageLocation, $branchId, $productId, $variantId]);
    if ($oldQty === false || (float) $oldQty !== (float) $quantity) {
        logActivity('INVENTORY_SET', "product_id=$productId variant_id=" . ($variantId ?? 0) . " branch_id=$branchId tồn " . fmtQty($oldQty ?: 0) . ' → ' . fmtQty($quantity) . ($phieu ? ", phieu=$phieu" : ''));
    }
    $pdo->commit();
}

redirect($redirectTo);
