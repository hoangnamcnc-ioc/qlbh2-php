<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
$currentUser = requireRole('ADMIN', 'MANAGER');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('stock_receipts.php');
checkCsrf();

$pdo = db();
$receiptId = (int) ($_POST['receipt_id'] ?? 0);
$amount = postFloat('amount');

$receipt = layPhieuNhapCuaToi($receiptId);

if ($receipt && $receipt['supplier_id'] && $amount > 0) {
    if ($amount > 0) {
        $pdo->beginTransaction();
        try {
            // Khoa phieu nhap va tinh lai so con no TRONG giao dich: 2 nguoi (2 may) cung bam khong con cung thay
            // "con no 1.000.000" roi cung chi 1.000.000 (so quy chi 2 lan, no NCC tru 2 lan).
            // Can doi truoc: no da tra truc tiep cho NCC hoac hang da tra lai thi khong chi tien them lan nua.
            truNoVaoPhieuNhap($pdo, (int) $receipt['supplier_id']);
            $lockRc = $pdo->prepare('SELECT ' . sqlConNoPhieuNhap() . ' FROM stock_receipts r WHERE r.id = ? FOR UPDATE');
            $lockRc->execute([$receiptId]);
            $remaining = (float) $lockRc->fetchColumn();
            $amount = min($amount, $remaining);
            if ($amount <= 0) {
                $pdo->commit();
                redirect('stock_receipt_view.php?id=' . $receiptId);
            }
            $pdo->prepare('UPDATE stock_receipts SET paid_amount = paid_amount + ? WHERE id = ?')->execute([$amount, $receiptId]);
            $pdo->prepare('UPDATE suppliers SET debt = GREATEST(0, debt - ?) WHERE id = ?')->execute([$amount, $receipt['supplier_id']]);
            recordCashbookEntry((int) $receipt['branch_id'], 'PAYMENT', $amount, 'Trả nợ NCC phiếu nhập ' . $receipt['code'], hinhThucTraDaChon('method'), $currentUser['id'], null, $receiptId);
            $pdo->commit();
            logActivity('STOCK_RECEIPT_PAY', "receipt_id=$receiptId amount=$amount");
        } catch (Throwable $ex) {
            $pdo->rollBack();
        }
    }
}

redirect('stock_receipt_view.php?id=' . $receiptId);
