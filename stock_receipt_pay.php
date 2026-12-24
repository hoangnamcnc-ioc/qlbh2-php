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
            $lockRc = $pdo->prepare('SELECT total_amount, paid_amount FROM stock_receipts WHERE id = ? FOR UPDATE');
            $lockRc->execute([$receiptId]);
            $rc = $lockRc->fetch();
            $remaining = $rc ? (float) $rc['total_amount'] - (float) $rc['paid_amount'] : 0.0;
            $amount = min($amount, $remaining);
            if ($amount <= 0) {
                $pdo->rollBack();
                redirect('stock_receipt_view.php?id=' . $receiptId);
            }
            $pdo->prepare('UPDATE stock_receipts SET paid_amount = paid_amount + ? WHERE id = ?')->execute([$amount, $receiptId]);
            $pdo->prepare('UPDATE suppliers SET debt = GREATEST(0, debt - ?) WHERE id = ?')->execute([$amount, $receipt['supplier_id']]);
            recordCashbookEntry((int) $receipt['branch_id'], 'PAYMENT', $amount, 'Trả nợ NCC phiếu nhập ' . $receipt['code'], 'CASH', $currentUser['id'], null, $receiptId);
            $pdo->commit();
            logActivity('STOCK_RECEIPT_PAY', "receipt_id=$receiptId amount=$amount");
        } catch (Throwable $ex) {
            $pdo->rollBack();
        }
    }
}

redirect('stock_receipt_view.php?id=' . $receiptId);
