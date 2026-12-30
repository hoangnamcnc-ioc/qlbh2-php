<?php
/**
 * Them cot variant_id vao product_batches: lo hang rieng cho tung bien the. Chi THEM cot, khong sua hay xoa du lieu; chay lai khong sao.
 * Chay: MIG_SCRIPT=tools/migrate_lo_bien_the.php tools/run_migrate_tap_hoa.sh (truoc khi dua ma moi len).
 */
require_once __DIR__ . '/inc_auth.php';
if ((string) ($_GET['k'] ?? '') !== '__KEY__') {
    http_response_code(404);
    exit;
}
$pdo = db();
$dem = static fn(string $sql): int => (int) $pdo->query($sql)->fetchColumn();
if (!$dem("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'product_batches' AND COLUMN_NAME = 'variant_id'")) {
    $pdo->exec('ALTER TABLE product_batches ADD COLUMN variant_id INT NULL AFTER product_id');
}
if (!$dem("SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'product_batches' AND COLUMN_NAME = 'variant_id' AND REFERENCED_TABLE_NAME = 'product_variants'")) {
    $pdo->exec('ALTER TABLE product_batches ADD CONSTRAINT fk_batch_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE CASCADE');
}
echo 'ok: ' . implode(', ', $pdo->query('SHOW COLUMNS FROM product_batches')->fetchAll(PDO::FETCH_COLUMN)) . "\n";
echo 'lo cu chua ghi bien the: ' . $dem('SELECT COUNT(*) FROM product_batches b WHERE b.variant_id IS NULL AND b.quantity > 0 AND EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = b.product_id AND v.is_active = 1)') . "\n";
