<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
$currentUser = requireRole('ADMIN', 'MANAGER');
header('Content-Type: application/json; charset=utf-8');

$q = trim($_GET['q'] ?? '');
$branchId = (int) ($_GET['branch_id'] ?? 0);
$tenantId = currentTenantId();
// MANAGER chỉ được tra tồn kho của chi nhánh mình khi tạo phiếu kiểm hàng.
if (!hasRole('ADMIN') && $branchId !== effectiveBranchId($currentUser)) {
    echo '[]';
    exit;
}
$pdo = db();
// ADMIN vẫn phải chọn đúng chi nhánh thuộc tenant mình.
if (hasRole('ADMIN') && $branchId) {
    $chk = $pdo->prepare('SELECT id FROM branches WHERE id = ? AND tenant_id = ?');
    $chk->execute([$branchId, $tenantId]);
    if (!$chk->fetch()) {
        echo '[]';
        exit;
    }
}
// Hang de mat (danh dau o trang Ke hang): kiem moi ngay
if (!empty($_GET['loss']) && $branchId) {
    $stmt = $pdo->prepare(
        "SELECT p.id, NULL AS variant_id, p.sku, p.name, COALESCE(i.quantity,0) AS qty
         FROM products p
         LEFT JOIN inventory i ON i.product_id = p.id AND i.branch_id = ? AND i.variant_id IS NULL
         WHERE p.tenant_id = ? AND p.high_loss = 1 AND p.is_active = 1 AND p.product_type = 'PRODUCT'
         ORDER BY p.name LIMIT 500"
    );
    $stmt->execute([$branchId, $tenantId]);
    echo json_encode($stmt->fetchAll(), JSON_UNESCAPED_UNICODE);
    exit;
}
// Them ca 1 nhom hang vao phieu kiem (kiem theo nhom: thu 2 banh keo, thu 4 hoa my pham...)
$categoryId = (int) ($_GET['category_id'] ?? 0);
if ($categoryId && $branchId) {
    $catChk = $pdo->prepare('SELECT id FROM categories WHERE id = ? AND tenant_id = ?');
    $catChk->execute([$categoryId, $tenantId]);
    if (!$catChk->fetch()) {
        echo '[]';
        exit;
    }
    $stmt = $pdo->prepare(
        "SELECT p.id, NULL AS variant_id, p.sku, p.name, COALESCE(i.quantity,0) AS qty
         FROM products p
         LEFT JOIN inventory i ON i.product_id = p.id AND i.branch_id = ? AND i.variant_id IS NULL
         WHERE p.tenant_id = ? AND p.category_id = ? AND p.is_active = 1 AND p.product_type = 'PRODUCT'
           AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.is_active = 1)
         ORDER BY p.name LIMIT 500"
    );
    $stmt->execute([$branchId, $tenantId, $categoryId]);
    $products = $stmt->fetchAll();
    $stmt = $pdo->prepare(
        "SELECT p.id, v.id AS variant_id, v.sku, CONCAT(p.name, ' - ', v.name) AS name, COALESCE(i.quantity,0) AS qty
         FROM product_variants v
         JOIN products p ON p.id = v.product_id
         LEFT JOIN inventory i ON i.variant_id = v.id AND i.branch_id = ?
         WHERE v.is_active = 1 AND v.tenant_id = ? AND p.category_id = ? AND p.is_active = 1
         ORDER BY p.name LIMIT 500"
    );
    $stmt->execute([$branchId, $tenantId, $categoryId]);
    echo json_encode(array_merge($products, $stmt->fetchAll()), JSON_UNESCAPED_UNICODE);
    exit;
}
if ($q === '' || !$branchId) { echo '[]'; exit; }

$like = '%' . $q . '%';

$stmt = $pdo->prepare(
    'SELECT p.id, NULL AS variant_id, p.sku, p.barcode, p.name, COALESCE(i.quantity,0) AS qty
     FROM products p
     LEFT JOIN inventory i ON i.product_id = p.id AND i.branch_id = ? AND i.variant_id IS NULL
     WHERE p.tenant_id = ? AND (p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ?)
       AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.is_active = 1)
     LIMIT 15'
);
$stmt->execute([$branchId, $tenantId, $like, $like, $like]);
$products = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT p.id, v.id AS variant_id, v.sku, v.barcode, CONCAT(p.name, ' - ', v.name) AS name, COALESCE(i.quantity,0) AS qty
     FROM product_variants v
     JOIN products p ON p.id = v.product_id
     LEFT JOIN inventory i ON i.variant_id = v.id AND i.branch_id = ?
     WHERE v.is_active = 1 AND v.tenant_id = ? AND (p.name LIKE ? OR v.name LIKE ? OR v.sku LIKE ? OR v.barcode LIKE ?)
     LIMIT 15"
);
$stmt->execute([$branchId, $tenantId, $like, $like, $like, $like]);
$variants = $stmt->fetchAll();

echo json_encode(array_merge($products, $variants), JSON_UNESCAPED_UNICODE);
