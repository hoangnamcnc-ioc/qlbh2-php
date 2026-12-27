<?php
/** Them chi muc cho don hang va so quy (trang chu, bao cao, doi chieu quet ca bang khi nhieu don). Khong doi du lieu.
 *  Idempotent. Chay: MIG_SCRIPT=tools/migrate_chi_muc.php bash tools/run_migrate_tap_hoa.sh */
require_once __DIR__ . '/inc_auth.php';
if ((string) ($_GET['k'] ?? '') !== '__KEY__') {
    http_response_code(404);
    exit;
}
$pdo = db();
foreach ([
    ['orders', 'idx_orders_branch_ngay', '(branch_id, created_at, status)'],
    ['cashbook_entries', 'idx_cashbook_branch_ngay', '(branch_id, created_at)'],
    ['cashbook_entries', 'idx_cashbook_order', '(order_id)'],
    ['cashbook_entries', 'idx_cashbook_receipt', '(receipt_id)'],
] as [$bang, $ten, $cot]) {
    try {
        $co = $pdo->prepare('SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? LIMIT 1');
        $co->execute([$bang, $ten]);
        if ($co->fetchColumn()) { echo "da co: $ten\n"; continue; }
        $pdo->exec("ALTER TABLE `$bang` ADD INDEX `$ten` $cot");
        echo "ok: $ten\n";
    } catch (Throwable $e) {
        echo 'LOI: ' . $ten . ' ' . $e->getMessage() . "\n";
    }
}
