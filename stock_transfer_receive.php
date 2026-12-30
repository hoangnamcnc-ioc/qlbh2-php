<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
$currentUser = requireRole('ADMIN', 'MANAGER');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('stock_transfers.php');
checkCsrf();

$pdo = db();
$transferId = (int) ($_POST['transfer_id'] ?? 0);
$action = $_POST['action'] ?? 'receive';

$stmt = $pdo->prepare(
    'SELECT t.* FROM stock_transfers t JOIN branches fb ON fb.id = t.from_branch_id
     WHERE t.id = ? AND fb.tenant_id = ?'
);
$stmt->execute([$transferId, currentTenantId()]);
$transfer = $stmt->fetch();

// MANAGER chỉ được xác nhận nhận hàng nếu chi nhánh mình là nơi nhận, và chỉ được hủy nếu
// chi nhánh mình là 1 trong 2 đầu của phiếu chuyển — chặn việc chi nhánh không liên quan tự
// ý xác nhận/hủy phiếu chuyển giữa 2 chi nhánh khác.
if ($transfer && !hasRole('ADMIN')) {
    $myBranchId = effectiveBranchId($currentUser);
    $allowed = $action === 'cancel'
        ? ((int) $transfer['from_branch_id'] === $myBranchId || (int) $transfer['to_branch_id'] === $myBranchId)
        : ((int) $transfer['to_branch_id'] === $myBranchId);
    if (!$allowed) {
        $transfer = null;
    }
}

if ($transfer && $transfer['status'] === 'IN_TRANSIT') {
    $pdo->beginTransaction();
    try {
        // Khoa dong phieu va doc lai trang thai TRONG giao dich: bam 2 lan lien tiep (hoac 2 may
        // cung xac nhan) khong con cung thay "IN_TRANSIT" roi cung cong hang vao kho 2 lan.
        $lock = $pdo->prepare('SELECT status FROM stock_transfers WHERE id = ? FOR UPDATE');
        $lock->execute([$transferId]);
        if ($lock->fetchColumn() !== 'IN_TRANSIT') {
            $pdo->rollBack();
            redirect('stock_transfer_view.php?id=' . $transferId);
        }
        $items = $pdo->prepare('SELECT * FROM stock_transfer_items WHERE transfer_id = ?');
        $items->execute([$transferId]);
        $items = $items->fetchAll();

        if ($action === 'cancel') {
            // Hoàn lại hàng về chi nhánh chuyển vì chưa tới nơi nhận
            foreach ($items as $it) {
                if ($it['variant_id']) {
                    $inv = $pdo->prepare('SELECT id FROM inventory WHERE branch_id = ? AND variant_id = ?');
                    $inv->execute([$transfer['from_branch_id'], $it['variant_id']]);
                } else {
                    $inv = $pdo->prepare('SELECT id FROM inventory WHERE branch_id = ? AND product_id = ? AND variant_id IS NULL');
                    $inv->execute([$transfer['from_branch_id'], $it['product_id']]);
                }
                $invRow = $inv->fetch();
                if ($invRow) {
                    $pdo->prepare('UPDATE inventory SET quantity = quantity + ? WHERE id = ?')->execute([$it['quantity'], $invRow['id']]);
                } else {
                    $pdo->prepare('INSERT INTO inventory (branch_id, product_id, variant_id, quantity) VALUES (?,?,?,?)')
                        ->execute([$transfer['from_branch_id'], $it['product_id'], $it['variant_id'], $it['quantity']]);
                }
                nhanLoChuyenKho($pdo, (int) $it['id'], (int) $it['product_id'], (int) $transfer['from_branch_id'], true);
            }
            $pdo->prepare("UPDATE stock_transfers SET status = 'CANCELLED' WHERE id = ?")->execute([$transferId]);
            logActivity('STOCK_TRANSFER_CANCEL', 'id=' . $transferId);
        } else {
            // Cộng hàng vào chi nhánh nhận vì đã xác nhận nhận được
            foreach ($items as $it) {
                if ($it['variant_id']) {
                    $inv = $pdo->prepare('SELECT id FROM inventory WHERE branch_id = ? AND variant_id = ?');
                    $inv->execute([$transfer['to_branch_id'], $it['variant_id']]);
                } else {
                    $inv = $pdo->prepare('SELECT id FROM inventory WHERE branch_id = ? AND product_id = ? AND variant_id IS NULL');
                    $inv->execute([$transfer['to_branch_id'], $it['product_id']]);
                }
                $invRow = $inv->fetch();
                if ($invRow) {
                    $pdo->prepare('UPDATE inventory SET quantity = quantity + ? WHERE id = ?')->execute([$it['quantity'], $invRow['id']]);
                } else {
                    $pdo->prepare('INSERT INTO inventory (branch_id, product_id, variant_id, quantity) VALUES (?,?,?,?)')
                        ->execute([$transfer['to_branch_id'], $it['product_id'], $it['variant_id'], $it['quantity']]);
                }
                nhanLoChuyenKho($pdo, (int) $it['id'], (int) $it['product_id'], (int) $transfer['to_branch_id'], false);
            }
            $pdo->prepare("UPDATE stock_transfers SET status = 'COMPLETED', received_by_id = ?, received_at = NOW() WHERE id = ?")
                ->execute([$currentUser['id'], $transferId]);
            logActivity('STOCK_TRANSFER_RECEIVE', 'id=' . $transferId);
        }

        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
    }
}

redirect('stock_transfer_view.php?id=' . $transferId);
