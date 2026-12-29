<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
requireRole('ADMIN', 'MANAGER');
header('Content-Type: application/json; charset=utf-8');

$q = trim($_GET['q'] ?? '');
if ($q === '') { echo '[]'; exit; }

$like = '%' . $q . '%';
$pdo = db();
$tenantId = currentTenantId();

$stmt = $pdo->prepare(
    'SELECT id, NULL AS variant_id, sku, barcode, name, cost_price, sell_price, pack_unit, pack_size FROM products
     WHERE tenant_id = ? AND product_type = \'PRODUCT\' AND (name LIKE ? OR sku LIKE ? OR barcode LIKE ?)
       AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = products.id AND v.is_active = 1)
     LIMIT 15'
);
$stmt->execute([$tenantId, $like, $like, $like]);
$products = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT p.id, v.id AS variant_id, v.sku, v.barcode, CONCAT(p.name, ' - ', v.name) AS name, v.cost_price, v.sell_price
     FROM product_variants v JOIN products p ON p.id = v.product_id
     WHERE v.is_active = 1 AND v.tenant_id = ? AND (p.name LIKE ? OR v.name LIKE ? OR v.sku LIKE ? OR v.barcode LIKE ?)
     LIMIT 15"
);
$stmt->execute([$tenantId, $like, $like, $like, $like]);
$variants = $stmt->fetchAll();

echo json_encode(array_merge($products, $variants), JSON_UNESCAPED_UNICODE);
