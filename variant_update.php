<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
$currentUser = requireRole('ADMIN', 'MANAGER');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('products.php');
checkCsrf();

$pdo = db();
$tenantId = currentTenantId();
$variantId = (int) ($_POST['variant_id'] ?? 0);
$productId = (int) ($_POST['product_id'] ?? 0);
$action = post('action');

if ($action === 'show') {   // ban lai bien the da an
    $pdo->prepare('UPDATE product_variants SET is_active = 1 WHERE id = ? AND product_id = ? AND tenant_id = ?')->execute([$variantId, $productId, $tenantId]);
    logActivity('PRODUCT_UPDATE', "variant_id=$variantId bán lại");
    redirect('product_form.php?id=' . $productId . '#bien-the');
}

if ($action === 'split') {   // hang da co ton truoc khi tach bien the: chuyen so ton chung sang 1 bien the
    $branchId = postInt('branch_id');
    $sl = postQty('quantity');
    $gioiHan = chiNhanhDuocSuaTon($currentUser);
    if ($gioiHan && $branchId !== $gioiHan) {
        redirect('product_form.php?id=' . $productId . '&variant_error=' . urlencode(LOI_SUA_TON_CHI_NHANH_KHAC) . '#bien-the');
    }
    $loi = null;
    $pdo->beginTransaction();
    $st = $pdo->prepare(
        'SELECT i.quantity FROM inventory i JOIN branches b ON b.id = i.branch_id AND b.tenant_id = ?
         JOIN product_variants v ON v.product_id = i.product_id AND v.id = ? AND v.is_active = 1 AND v.tenant_id = b.tenant_id
         WHERE i.branch_id = ? AND i.product_id = ? AND i.variant_id IS NULL FOR UPDATE'
    );
    $st->execute([$tenantId, $variantId, $branchId, $productId]);
    $chung = $st->fetchColumn();
    $st->closeCursor();
    if ($chung === false) $loi = 'Hãy chọn biến thể để nhận số tồn này.';
    elseif ($sl <= 0 || $sl > (float) $chung + 0.0005) $loi = 'Số lượng chuyển phải lớn hơn 0 và không quá ' . fmtQty($chung) . '.';
    if ($loi !== null) {
        $pdo->rollBack();
        redirect('product_form.php?id=' . $productId . '&variant_error=' . urlencode($loi) . '#bien-the');
    }
    $st = $pdo->prepare('SELECT quantity FROM inventory WHERE branch_id = ? AND variant_id = ? FOR UPDATE');
    $st->execute([$branchId, $variantId]);
    $dangCo = (float) $st->fetchColumn();
    $st->closeCursor();
    $phieu = datTonKho($pdo, $branchId, (int) $currentUser['id'], [[$productId, null, round((float) $chung - $sl, 3)], [$productId, $variantId, round($dangCo + $sl, 3)]], 'Chia tồn theo biến thể', true);
    // Lo ghi truoc khi tach bien the di theo so hang duoc chia.
    foreach (truLoHangFEFO($pdo, $productId, $branchId, $sl) as [$loId, $lay]) {
        $st = $pdo->prepare('SELECT lot_number, expiry_date FROM product_batches WHERE id = ?');
        $st->execute([$loId]);
        $lo = $st->fetch();
        congLoHang($pdo, $productId, $branchId, $lo['lot_number'], $lo['expiry_date'], $lay, $variantId);
    }
    logActivity('INVENTORY_SET', "product_id=$productId branch_id=$branchId chia tồn " . fmtQty($sl) . " sang variant_id=$variantId" . ($phieu ? " phieu=$phieu" : ''));
    $pdo->commit();
    redirect('product_form.php?id=' . $productId . '#bien-the');
}

$st = $pdo->prepare('SELECT sku, name, sell_price FROM product_variants WHERE id = ? AND product_id = ? AND tenant_id = ?');
$st->execute([$variantId, $productId, $tenantId]);
if ($cu = $st->fetch()) {
    $ten = post('name') ?: $cu['name'];
    $gia = postFloat('sell_price', (float) $cu['sell_price']);
    $pdo->prepare('UPDATE product_variants SET name = ?, sell_price = ?, barcode = ? WHERE id = ?')->execute([$ten, $gia, post('barcode') ?: null, $variantId]);
    ghiDoiGia($cu['sku'] . ' ' . $ten, [['giá bán', (float) $cu['sell_price'], $gia]]);
}
redirect('product_form.php?id=' . $productId . '#bien-the');
