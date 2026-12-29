<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
$currentUser = requireRole('ADMIN', 'MANAGER');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('products.php');
checkCsrf();

$pdo = db();
$tenantId = currentTenantId();
$productId = (int) ($_POST['product_id'] ?? 0);
$sku = post('sku');
$barcode = post('barcode') ?: null;
$name = post('name');
$costPrice = postFloat('cost_price');
$sellPrice = postFloat('sell_price');
$initialQty = postQty('initial_qty');

$product = $pdo->prepare('SELECT id FROM products WHERE id = ? AND tenant_id = ?');
$product->execute([$productId, $tenantId]);
if (!$product->fetch()) redirect('products.php');

$baoLoi = static function (string $loi) use ($productId, $sku, $barcode, $name, $costPrice, $sellPrice, $initialQty): never {
    $_SESSION['bien_the_nhap_do'] = ['id' => $productId, 'sku' => $sku, 'barcode' => $barcode, 'name' => $name, 'cost_price' => $costPrice, 'sell_price' => $sellPrice, 'initial_qty' => $initialQty];
    redirect('product_form.php?id=' . $productId . '&variant_error=' . urlencode($loi) . '#bien-the');
};
if ($sku === '' || $name === '') {
    $baoLoi('Vui lòng nhập SKU và tên biến thể');
}

$check = $pdo->prepare('SELECT is_active FROM product_variants WHERE sku = ? AND tenant_id = ?');
$check->execute([$sku, $tenantId]);
$trung = $check->fetchColumn();
if ($trung !== false) {
    $baoLoi((int) $trung ? 'Mã SKU biến thể đã tồn tại' : 'Mã SKU này thuộc một biến thể đã ẩn. Bấm "Bán lại" ở biến thể đó, hoặc dùng mã khác.');
}
$check = $pdo->prepare('SELECT name FROM products WHERE sku = ? AND tenant_id = ?');
$check->execute([$sku, $tenantId]);
if (($trung = $check->fetchColumn()) !== false) {
    $baoLoi('Mã SKU này đang dùng cho sản phẩm "' . $trung . '", hãy đặt mã khác cho biến thể.');
}

$pdo->prepare(
    'INSERT INTO product_variants (product_id, sku, barcode, name, cost_price, sell_price, tenant_id) VALUES (?,?,?,?,?,?,?)'
)->execute([$productId, $sku, $barcode, $name, $costPrice, $sellPrice, $tenantId]);
$variantId = (int) $pdo->lastInsertId();

if ($targetBranchId = chiNhanhTonDau($currentUser)) {
    $pdo->prepare('INSERT INTO inventory (branch_id, product_id, variant_id, quantity) VALUES (?,?,?,?)')
        ->execute([$targetBranchId, $productId, $variantId, $initialQty]);
}

redirect('product_form.php?id=' . $productId);
