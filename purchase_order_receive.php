<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
$currentUser = requireRole('ADMIN', 'MANAGER');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('purchase_orders.php');
checkCsrf();

$pdo = db();
$poId = (int) ($_POST['po_id'] ?? 0);

$po = layDonDatHangCuaToi($poId);
if (!$po || $po['status'] !== 'PENDING') redirect('purchase_order_view.php?id=' . $poId);

$items = $pdo->prepare('SELECT * FROM purchase_order_items WHERE po_id = ?');
$items->execute([$poId]);
$items = $items->fetchAll();

if ($items) {
    $pdo->beginTransaction();
    try {
        if ($po['supplier_id']) khoaNhaCungCap($pdo, (int) $po['supplier_id']);
        // Khoa dong don dat hang va doc lai trang thai TRONG giao dich: 2 nguoi cung bam "Nhan hang"
        // khong con cung cong kho + cong no nha cung cap hai lan.
        $lockPo = $pdo->prepare('SELECT status FROM purchase_orders WHERE id = ? FOR UPDATE');
        $lockPo->execute([$poId]);
        if ($lockPo->fetchColumn() !== 'PENDING') {
            $pdo->rollBack();
            redirect('purchase_order_view.php?id=' . $poId);
        }
        $total = array_sum(array_map(fn($i) => $i['quantity'] * $i['cost_price'], $items));
        $code = 'PN' . substr((string) (int) round(microtime(true) * 1000), -8);

        $pdo->prepare(
            'INSERT INTO stock_receipts (code, branch_id, supplier_id, created_by_id, total_amount, note, purchase_order_id) VALUES (?,?,?,?,?,?,?)'
        )->execute([$code, $po['branch_id'], $po['supplier_id'], $currentUser['id'], $total, 'Nhập từ đặt hàng ' . $po['code'], $poId]);
        $receiptId = (int) $pdo->lastInsertId();

        $itemStmt = $pdo->prepare('INSERT INTO stock_receipt_items (receipt_id, product_id, variant_id, quantity, cost_price) VALUES (?,?,?,?,?)');
        foreach ($items as $it) {
            $itemStmt->execute([$receiptId, $it['product_id'], $it['variant_id'], $it['quantity'], $it['cost_price']]);

            if ($it['variant_id']) {
                $inv = $pdo->prepare('SELECT id FROM inventory WHERE branch_id = ? AND variant_id = ?');
                $inv->execute([$po['branch_id'], $it['variant_id']]);
            } else {
                $inv = $pdo->prepare('SELECT id FROM inventory WHERE branch_id = ? AND product_id = ? AND variant_id IS NULL');
                $inv->execute([$po['branch_id'], $it['product_id']]);
            }
            $invRow = $inv->fetch();
            if ($invRow) {
                $pdo->prepare('UPDATE inventory SET quantity = quantity + ? WHERE id = ?')->execute([$it['quantity'], $invRow['id']]);
            } else {
                $pdo->prepare('INSERT INTO inventory (branch_id, product_id, variant_id, quantity) VALUES (?,?,?,?)')
                    ->execute([$po['branch_id'], $it['product_id'], $it['variant_id'], $it['quantity']]);
            }

            capNhatGiaVonKhiNhap($pdo, (int) $it['product_id'], $it['variant_id'] ? (int) $it['variant_id'] : null, (float) $it['quantity'], (float) $it['cost_price']);
        }

        if ($po['supplier_id']) {
            $pdo->prepare('UPDATE suppliers SET debt = debt + ? WHERE id = ?')->execute([$total, $po['supplier_id']]);
            truNoVaoPhieuNhap($pdo, (int) $po['supplier_id']);   // nhu stock_receipt_form.php
        }

        $pdo->prepare("UPDATE purchase_orders SET status = 'RECEIVED' WHERE id = ?")->execute([$poId]);

        $pdo->commit();
        redirect('stock_receipt_view.php?id=' . $receiptId);
    } catch (Throwable $ex) {
        $pdo->rollBack();
        redirect('purchase_order_view.php?id=' . $poId);
    }
}

redirect('purchase_order_view.php?id=' . $poId);
