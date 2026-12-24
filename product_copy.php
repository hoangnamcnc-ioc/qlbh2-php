<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
requireRole('ADMIN', 'MANAGER');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('products.php');
checkCsrf();

$pdo = db();
$tenantId = currentTenantId();
$productId = (int) ($_POST['product_id'] ?? 0);

$stmt = $pdo->prepare('SELECT * FROM products WHERE id = ? AND tenant_id = ?');
$stmt->execute([$productId, $tenantId]);
$product = $stmt->fetch();
if (!$product) redirect('products.php');

$newSku = $product['sku'] . '-COPY-' . substr((string) (int) round(microtime(true) * 1000), -5);

$pdo->prepare(
    'INSERT INTO products (sku, barcode, name, description, unit, cost_price, sell_price, category_id, brand_id, tags, is_active, tenant_id,
        product_type, pack_unit, pack_size, weight_grams, tax_rate_id, has_warranty, warranty_policy_id)
     VALUES (?,?,?,?,?,?,?,?,?,?,0,?,?,?,?,?,?,?,?)'
)->execute([
    $newSku, null, $product['name'] . ' (Sao chép)', $product['description'], $product['unit'],
    $product['cost_price'], $product['sell_price'], $product['category_id'], $product['brand_id'], $product['tags'], $tenantId,
    $product['product_type'], $product['pack_unit'], $product['pack_size'], $product['weight_grams'], $product['tax_rate_id'], $product['has_warranty'], $product['warranty_policy_id'],
]);
$newId = (int) $pdo->lastInsertId();
// Combo: chep ca cac thanh phan, neu khong ban sao ban ra se khong tru kho thanh phan nao.
$pdo->prepare('INSERT INTO combo_items (combo_product_id, component_product_id, quantity) SELECT ?, component_product_id, quantity FROM combo_items WHERE combo_product_id = ?')
    ->execute([$newId, $productId]);

redirect('product_form.php?id=' . $newId . '&saved=1');
