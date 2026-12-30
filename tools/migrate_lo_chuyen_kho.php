<?php
/**
 * Them bang stock_transfer_batches: lo hang di theo phieu chuyen kho. Chi THEM bang, khong sua hay xoa du lieu; chay lai khong sao.
 * Chay: MIG_SCRIPT=tools/migrate_lo_chuyen_kho.php tools/run_migrate_tap_hoa.sh (truoc khi dua ma moi len).
 */
require_once __DIR__ . '/inc_auth.php';
if ((string) ($_GET['k'] ?? '') !== '__KEY__') {
    http_response_code(404);
    exit;
}
$pdo = db();
$pdo->exec('CREATE TABLE IF NOT EXISTS stock_transfer_batches (id INT AUTO_INCREMENT PRIMARY KEY, transfer_item_id INT NOT NULL, batch_id INT NULL, lot_number VARCHAR(100) NOT NULL, expiry_date DATE NULL, quantity DECIMAL(12,3) NOT NULL, FOREIGN KEY (transfer_item_id) REFERENCES stock_transfer_items(id) ON DELETE CASCADE, FOREIGN KEY (batch_id) REFERENCES product_batches(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
echo 'ok: ' . implode(', ', $pdo->query('SHOW COLUMNS FROM stock_transfer_batches')->fetchAll(PDO::FETCH_COLUMN)) . "\n";
