<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
requireRole('ADMIN', 'MANAGER');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('products.php');
checkCsrf();

$pdo = db();
$productId = (int) ($_POST['product_id'] ?? 0);

$stmt = $pdo->prepare('SELECT id FROM products WHERE id = ? AND tenant_id = ?');
$stmt->execute([$productId, currentTenantId()]);
if (!$stmt->fetch()) redirect('products.php');

[$filename, $loiAnh] = luuAnhTaiLen($_FILES['image'] ?? null, 'products', 'p' . $productId);
if ($filename !== null) {
    $maxOrder = $pdo->prepare('SELECT COALESCE(MAX(sort_order),0) FROM product_images WHERE product_id = ?');
    $maxOrder->execute([$productId]);
    $pdo->prepare('INSERT INTO product_images (product_id, filename, sort_order) VALUES (?,?,?)')
        ->execute([$productId, $filename, (int) $maxOrder->fetchColumn() + 1]);
} elseif ($loiAnh === null) {
    $loiAnh = 'Chưa chọn ảnh.';
}

redirect('product_form.php?id=' . $productId . ($loiAnh !== null ? '&loi_anh=' . urlencode($loiAnh) : ''));
