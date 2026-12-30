<?php
/**
 * Cong cu DOC trang thai + DON DEP cho tools/regression_test.sh. Chi duoc tai len TAM THOI (ten
 * _chk_probe.php, khoa ngau nhien duoc thay vao __KEY__ luc tai len) va bi xoa ngay khi test xong.
 *   ?key=..&a=state&c=<customer_id>&o=<order_id>   -> JSON trang thai
 *   ?key=..&a=cleanup                              -> xoa moi tenant ten 'ZZTEST Reg'
 */
require_once __DIR__ . '/inc_auth.php';
header('Content-Type: application/json; charset=utf-8');
if (!hash_equals('__KEY__', (string) ($_GET['key'] ?? ''))) {
    http_response_code(403);
    exit('{}');
}
$pdo = db();

if (($_GET['a'] ?? '') === 'state') {
    $c = (int) ($_GET['c'] ?? 0);
    $o = (int) ($_GET['o'] ?? 0);
    $one = static function (string $sql, array $args = []) use ($pdo) {
        $st = $pdo->prepare($sql);
        $st->execute($args);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    };
    echo json_encode([
        'customer' => $one('SELECT debt, loyalty_points FROM customers WHERE id = ?', [$c]),
        'order' => $one('SELECT status, payment_status, paid_amount, total_amount FROM orders WHERE id = ?', [$o]),
        'cash_net' => (float) ($one("SELECT COALESCE(SUM(CASE WHEN type='RECEIPT' THEN amount ELSE -amount END),0) AS n FROM cashbook_entries WHERE order_id = ?", [$o])['n'] ?? 0),
        'by_method' => (static function () use ($pdo, $o) {
            $st = $pdo->prepare("SELECT payment_method, SUM(CASE WHEN type='RECEIPT' THEN amount ELSE -amount END) AS n FROM cashbook_entries WHERE order_id = ? GROUP BY payment_method");
            $st->execute([$o]);
            $out = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $out[$r['payment_method']] = (float) $r['n']; }
            return $out;
        })(),
        'debt_entries' => (float) ($one('SELECT COALESCE(SUM(amount),0) AS n FROM customer_debt_entries WHERE customer_id = ?', [$c])['n'] ?? 0),
    ]);
    exit;
}

if (($_GET['a'] ?? '') === 'backdate') {
    // Lui gio tao cua cac don ONLINE chua thanh toan cua cua hang thu 2 gio (de thu nhac thanh toan sau 1 gio).
    $n = $pdo->exec("UPDATE orders o JOIN branches b ON b.id = o.branch_id JOIN tenants t ON t.id = b.tenant_id
                     SET o.created_at = DATE_SUB(NOW(), INTERVAL 2 HOUR)
                     WHERE t.name = 'ZZTEST Reg' AND o.source = 'ONLINE' AND o.total_amount > o.paid_amount AND o.status <> 'CANCELLED'");
    echo json_encode(['backdated' => $n]);
    exit;
}

if (($_GET['a'] ?? '') === 'terms') {
    $n = (int) $pdo->query("SELECT COUNT(*) FROM store_settings s JOIN tenants t ON t.id = s.tenant_id WHERE t.name = 'ZZTEST Reg' AND s.setting_key = 'terms_accepted_at'")->fetchColumn();
    echo json_encode(['accepted' => $n]);
    exit;
}

if (($_GET['a'] ?? '') === 'mailq') {
    // Trang thai thu trong hang doi gui toi email cua cac cua hang thu (de kiem tra hang doi email).
    $st = $pdo->query("SELECT status, COUNT(*) AS n FROM mail_queue WHERE to_email LIKE 'zzreg_%@example.com' OR to_email LIKE 'zz%@example.com' GROUP BY status");
    echo json_encode(['by_status' => $st->fetchAll(PDO::FETCH_KEY_PAIR)]);
    exit;
}

if (($_GET['a'] ?? '') === 'setting') {
    // Dat 1 cau hinh cho cac cua hang thu 'ZZTEST Reg' (de gia lap IP khac...).
    $ids = $pdo->query("SELECT id FROM tenants WHERE name = 'ZZTEST Reg'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $tid) {
        $pdo->prepare('INSERT INTO store_settings (tenant_id, setting_key, setting_value) VALUES (?,?,?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)')
            ->execute([(int) $tid, (string) $_GET['k'], (string) $_GET['v']]);
    }
    echo json_encode(['set' => count($ids)]);
    exit;
}

if (in_array($_GET['a'] ?? '', ['expire', 'unexpire'], true)) {
    // Gia lap het han dung thu / gia han cho cac cua hang thu 'ZZTEST Reg'.
    $sql = $_GET['a'] === 'expire'
        ? "UPDATE tenants SET trial_ends_at = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE name = 'ZZTEST Reg' AND plan = 'TRIAL'"
        : "UPDATE tenants SET trial_ends_at = DATE_ADD(NOW(), INTERVAL 30 DAY) WHERE name = 'ZZTEST Reg' AND plan = 'TRIAL'";
    echo json_encode(['updated' => $pdo->exec($sql)]);
    exit;
}

if (($_GET['a'] ?? '') === 'cleanup') {
    // Xoa bo dem gioi han dang ky cua CHINH IP dang chay test (moi IP chi duoc tao 5 cua hang/15 phut,
    // bo test tao nhieu cua hang thu nen se tu khoa minh).
    $pdo->prepare("DELETE FROM login_attempts WHERE action IN ('signup','track','login','forgot_password') AND ip_addr = ?")->execute([clientIp()]);
    $ids = array_map('intval', $pdo->query("SELECT id FROM tenants WHERE name = 'ZZTEST Reg'")->fetchAll(PDO::FETCH_COLUMN));
    $tables = $pdo->prepare("SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'tenant_id' AND TABLE_NAME <> 'tenants'");
    $tables->execute();
    $tables = $tables->fetchAll(PDO::FETCH_COLUMN);
    $done = [];
    foreach ($ids as $tid) {
        $br = $pdo->prepare('SELECT id FROM branches WHERE tenant_id = ?');
        $br->execute([$tid]);
        $bl = $br->fetchAll(PDO::FETCH_COLUMN);
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        $pdo->beginTransaction();
        try {
            if ($bl) {
                $in = implode(',', array_fill(0, count($bl), '?'));
                $ord = "SELECT id FROM orders WHERE branch_id IN ($in)";
                $items = "SELECT id FROM order_items WHERE order_id IN ($ord)";
                foreach ([
                    "DELETE FROM order_item_batches WHERE order_item_id IN ($items)",
                    "DELETE FROM warranty_cards WHERE order_item_id IN ($items)",
                    "DELETE FROM order_return_items WHERE return_id IN (SELECT id FROM order_returns WHERE order_id IN ($ord))",
                    "DELETE FROM order_returns WHERE order_id IN ($ord)",
                    "DELETE FROM customer_debt_entries WHERE order_id IN ($ord)",
                    "DELETE FROM order_status_history WHERE order_id IN ($ord)",
                    "DELETE FROM payments WHERE order_id IN ($ord)",
                    "DELETE FROM order_items WHERE order_id IN ($ord)",
                    "DELETE FROM cashbook_entries WHERE branch_id IN ($in)",
                    "DELETE FROM pos_shifts WHERE branch_id IN ($in)",
                    "DELETE FROM inventory WHERE branch_id IN ($in)",
                    "DELETE FROM product_batches WHERE branch_id IN ($in)",
                    "DELETE FROM stock_transfer_batches WHERE transfer_item_id IN (SELECT id FROM stock_transfer_items WHERE transfer_id IN (SELECT id FROM stock_transfers WHERE from_branch_id IN ($in)))",
                    "DELETE FROM stock_transfer_items WHERE transfer_id IN (SELECT id FROM stock_transfers WHERE from_branch_id IN ($in))",
                    "DELETE FROM stock_transfers WHERE from_branch_id IN ($in)",
                    "DELETE FROM supplier_return_items WHERE return_id IN (SELECT id FROM supplier_returns WHERE branch_id IN ($in))",
                    "DELETE FROM supplier_returns WHERE branch_id IN ($in)",
                    "DELETE FROM production_items WHERE production_id IN (SELECT id FROM productions WHERE branch_id IN ($in))",
                    "DELETE FROM stock_receipt_items WHERE receipt_id IN (SELECT id FROM stock_receipts WHERE branch_id IN ($in))",
                    "DELETE FROM stock_receipts WHERE branch_id IN ($in)",
                    "DELETE FROM orders WHERE branch_id IN ($in)",
                ] as $sql) {
                    $reps = (int) (substr_count($sql, '?') / count($bl));
                    $args = [];
                    for ($k = 0; $k < $reps; $k++) {
                        $args = array_merge($args, $bl);
                    }
                    $pdo->prepare($sql)->execute($args);
                }
            }
            $pdo->prepare('DELETE FROM product_variants WHERE product_id IN (SELECT id FROM products WHERE tenant_id = ?)')->execute([$tid]);
            foreach ($tables as $t) {
                $pdo->prepare("DELETE FROM `$t` WHERE tenant_id = ?")->execute([$tid]);
            }
            $pdo->prepare('DELETE FROM tenants WHERE id = ?')->execute([$tid]);
            $pdo->commit();
            $done[] = $tid;
        } catch (Throwable $e) {
            $pdo->rollBack();
            $done[] = "$tid: LOI " . $e->getMessage();
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    }
    echo json_encode(['cleaned' => $done]);
}
