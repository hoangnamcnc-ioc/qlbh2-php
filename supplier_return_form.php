<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
$currentUser = requireRole('ADMIN', 'MANAGER');

$pdo = db();
$tenantId = currentTenantId();
$error = null;
$receipt = null;
$items = [];
$reasonsStmt = $pdo->prepare("SELECT * FROM cancel_reasons WHERE is_active = 1 AND applies_to IN ('RETURN','BOTH') AND tenant_id = ? ORDER BY id");
$reasonsStmt->execute([$tenantId]);
$returnReasons = $reasonsStmt->fetchAll();

$q = trim($_GET['q'] ?? '');

if ($q !== '') {
    // Loc theo tenant qua JOIN branches - phieu nhap cua tenant khac coi nhu khong ton tai,
    // tranh doan ma phieu de xem/tao tra hang gia mao anh huong ton kho/cong no tenant khac.
    $stmt = $pdo->prepare(
        'SELECT sr.*, s.name AS supplier_name, s.debt AS supplier_debt FROM stock_receipts sr
         JOIN branches b ON b.id = sr.branch_id
         LEFT JOIN suppliers s ON s.id = sr.supplier_id
         WHERE sr.code = ? AND b.tenant_id = ?'
    );
    $stmt->execute([$q, $tenantId]);
    $receipt = $stmt->fetch();

    if (!$receipt) {
        $error = 'Không tìm thấy phiếu nhập với mã "' . $q . '"';
    } elseif (!$receipt['supplier_id']) {
        $error = 'Phiếu nhập này không gắn nhà cung cấp, không thể tạo trả hàng NCC';
        $receipt = null;
    } else {
        $stmt = $pdo->prepare(
            'SELECT sri.*, p.name AS product_name, v.name AS variant_name,
                    sri.quantity - COALESCE((
                        SELECT SUM(sret.quantity) FROM supplier_return_items sret WHERE sret.product_id = sri.product_id AND (sret.variant_id <=> sri.variant_id)
                        AND sret.return_id IN (SELECT id FROM supplier_returns WHERE receipt_id = sri.receipt_id)
                    ), 0) AS remaining_qty
             FROM stock_receipt_items sri
             JOIN products p ON p.id = sri.product_id
             LEFT JOIN product_variants v ON v.id = sri.variant_id
             WHERE sri.receipt_id = ?'
        );
        $stmt->execute([$receipt['id']]);
        $items = $stmt->fetchAll();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $receiptId = (int) ($_POST['receipt_id'] ?? 0);
    $reason = post('reason');
    if ($reason === '__OTHER__') {
        $reason = post('reason_other');
    }
    $quantities = $_POST['qty'] ?? [];

    $stmt = $pdo->prepare(
        'SELECT sr.* FROM stock_receipts sr JOIN branches b ON b.id = sr.branch_id WHERE sr.id = ? AND b.tenant_id = ?'
    );
    $stmt->execute([$receiptId, $tenantId]);
    $receiptRow = $stmt->fetch();

    if (!$receiptRow || !$receiptRow['supplier_id']) {
        $error = 'Phiếu nhập không hợp lệ';
    } else {
        $hasQty = false;
        foreach ($quantities as $qty) {
            if ((float) $qty > 0) { $hasQty = true; break; }
        }

        if (!$hasQty) {
            $error = 'Vui lòng nhập số lượng trả cho ít nhất 1 sản phẩm';
        } else {
            try {
                $pdo->beginTransaction();
                khoaNhaCungCap($pdo, (int) $receiptRow['supplier_id']);

                $refundTotal = 0.0;
                $lineData = [];

                foreach ($quantities as $itemId => $qtyRaw) {
                    $qty = round((float) $qtyRaw, 3);
                    if ($qty <= 0) continue;

                    $stmt = $pdo->prepare(
                        'SELECT sri.*, sri.quantity - COALESCE((
                            SELECT SUM(sret.quantity) FROM supplier_return_items sret WHERE sret.product_id = sri.product_id AND (sret.variant_id <=> sri.variant_id)
                            AND sret.return_id IN (SELECT id FROM supplier_returns WHERE receipt_id = sri.receipt_id)
                         ), 0) AS remaining_qty
                         FROM stock_receipt_items sri WHERE sri.id = ? AND sri.receipt_id = ? FOR UPDATE'
                    );
                    $stmt->execute([(int) $itemId, $receiptId]);
                    $item = $stmt->fetch();

                    if (!$item || $qty > (float) $item['remaining_qty']) {
                        throw new RuntimeException('Số lượng trả vượt quá số lượng còn lại có thể trả');
                    }

                    $lineTotal = (float) $item['cost_price'] * $qty;
                    $refundTotal += $lineTotal;
                    $lineData[] = [$item['product_id'], $item['variant_id'], $qty, $item['cost_price'], $lineTotal];

                    // Tru ton kho vi hang da tra lai nha cung cap. Khoa dong (FOR UPDATE) va
                    // kiem tra du so luong truoc khi tru, tranh am kho khi co nhieu thao tac
                    // dong thoi tren cung 1 dong ton kho.
                    if ($item['variant_id']) {
                        $inv = $pdo->prepare('SELECT id, quantity FROM inventory WHERE branch_id = ? AND variant_id = ? FOR UPDATE');
                        $inv->execute([$receiptRow['branch_id'], $item['variant_id']]);
                    } else {
                        $inv = $pdo->prepare('SELECT id, quantity FROM inventory WHERE branch_id = ? AND product_id = ? AND variant_id IS NULL FOR UPDATE');
                        $inv->execute([$receiptRow['branch_id'], $item['product_id']]);
                    }
                    $invRow = $inv->fetch();
                    if (!$invRow) {
                        throw new RuntimeException('Không tìm thấy tồn kho tương ứng để trừ khi trả hàng - vui lòng kiểm tra lại tồn kho trước khi trả');
                    }
                    if ((float) $invRow['quantity'] < $qty) {
                        throw new RuntimeException('Tồn kho hiện tại không đủ để trả (còn ' . fmtQty($invRow['quantity']) . ')');
                    }
                    $pdo->prepare('UPDATE inventory SET quantity = quantity - ? WHERE id = ?')->execute([$qty, $invRow['id']]);
                    truLoTraNcc($pdo, (int) $item['product_id'], $item['variant_id'] ? (int) $item['variant_id'] : null, (int) $receiptRow['branch_id'], $receiptId, $qty);
                }

                // Phieu nhap co chiet khau thi chi giam no theo gia da chiet khau (cung cach voi tra hang cua khach).
                $subStmt = $pdo->prepare('SELECT COALESCE(SUM(quantity * cost_price), 0) FROM stock_receipt_items WHERE receipt_id = ?');
                $subStmt->execute([$receiptId]);
                $receiptSub = (float) $subStmt->fetchColumn();
                if ($receiptSub > 0) {
                    $refundTotal = round($refundTotal * max(0.0, $receiptSub - (float) $receiptRow['discount_amount']) / $receiptSub, 2);
                }

                $code = 'SRT' . substr((string) (int) round(microtime(true) * 1000), -8);

                $pdo->prepare(
                    'INSERT INTO supplier_returns (code, supplier_id, branch_id, receipt_id, reason, refund_amount, created_by_id)
                     VALUES (?,?,?,?,?,?,?)'
                )->execute([$code, $receiptRow['supplier_id'], $receiptRow['branch_id'], $receiptId, $reason ?: null, $refundTotal, $currentUser['id']]);
                $returnId = (int) $pdo->lastInsertId();

                $itemStmt = $pdo->prepare(
                    'INSERT INTO supplier_return_items (return_id, product_id, variant_id, quantity, unit_price, line_total) VALUES (?,?,?,?,?,?)'
                );
                foreach ($lineData as [$productId, $variantId, $qty, $unitPrice, $lineTotal]) {
                    $itemStmt->execute([$returnId, $productId, $variantId, $qty, $unitPrice, $lineTotal]);
                }

                // Giảm công nợ phải trả NCC tương ứng giá trị hàng trả lại; vượt quá số đang nợ thì thành số âm: NCC còn phải trả lại tiền.
                $pdo->prepare('UPDATE suppliers SET debt = debt - ? WHERE id = ?')
                    ->execute([$refundTotal, $receiptRow['supplier_id']]);
                // Phieu da tra du tien roi moi tra hang: phan du bu vao cac phieu con no khac cua cung NCC.
                truNoVaoPhieuNhap($pdo, (int) $receiptRow['supplier_id']);

                $pdo->commit();
                logActivity('SUPPLIER_RETURN_CREATE', "code=$code refund=$refundTotal");
                redirect('supplier_returns.php?created=' . $code);
            } catch (RuntimeException $ex) {
                $pdo->rollBack();
                $error = loiDeHieu($ex);
            }
        }
    }
}

require_once __DIR__ . '/inc_header.php';
?>

<a href="supplier_returns.php" class="muted" style="font-size:14px;">← Danh sách trả hàng NCC</a>
<h1 style="font-size:24px;font-weight:600;margin:8px 0 24px;">Tạo trả hàng nhà cung cấp</h1>

<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

<div class="card" style="max-width:480px;margin-bottom:24px;">
  <form method="get">
    <div class="field">
      <label>Nhập mã phiếu nhập hàng gốc</label>
      <input class="input" name="q" required value="<?= e($q) ?>" placeholder="vd: PN6C9VT3D2L">
    </div>
    <button type="submit" class="btn btn-secondary">Tìm phiếu nhập</button>
  </form>
</div>

<?php if ($receipt && $items): ?>
<div class="card" style="max-width:720px;">
  <h2 style="font-size:16px;font-weight:600;margin:0 0 4px;">
    Phiếu nhập gốc: <span style="font-family:monospace;"><?= e($receipt['code']) ?></span>
  </h2>
  <p class="muted" style="margin:0 0 4px;">Nhà cung cấp: <?= e($receipt['supplier_name']) ?></p>
  <p class="muted" style="margin:0 0 16px;font-size:13px;"><?= $receipt['supplier_debt'] > 0 ? 'Tiền hàng trả trừ vào số đang nợ nhà cung cấp (' . money($receipt['supplier_debt']) . '). Phần vượt quá là tiền nhà cung cấp phải trả lại' : 'Cửa hàng không còn nợ nhà cung cấp này nên tiền hàng trả là tiền nhà cung cấp phải trả lại' ?>: tự trừ vào lần nhập sau, hoặc ghi nhận ở trang nhà cung cấp khi nhận được tiền.</p>

  <form method="post">
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
    <input type="hidden" name="receipt_id" value="<?= (int) $receipt['id'] ?>">

    <table class="xep-dt" style="margin-bottom:16px;" data-ten="0">
      <thead>
        <tr><th>Sản phẩm</th><th class="text-right">Giá nhập</th><th class="text-right">SL đã nhập</th><th class="text-right">Còn có thể trả</th><th class="text-center">SL trả</th></tr>
      </thead>
      <tbody>
        <?php foreach ($items as $it): ?>
          <tr>
            <td><?= e($it['product_name']) ?><?php if ($it['variant_name']): ?> <span class="muted">(<?= e($it['variant_name']) ?>)</span><?php endif; ?></td>
            <td class="text-right"><?= money($it['cost_price']) ?></td>
            <td class="text-right"><?= fmtQty($it['quantity']) ?></td>
            <td class="text-right"><?= fmtQty($it['remaining_qty']) ?></td>
            <td class="text-center">
              <?php if ((float) $it['remaining_qty'] > 0): ?>
                <input type="number" name="qty[<?= (int) $it['id'] ?>]" min="0" step="0.001" max="<?= (float) $it['remaining_qty'] ?>" value="0" style="width:70px;text-align:center;padding:4px;border:1px solid #cbd5e1;border-radius:6px;">
              <?php else: ?>
                <span class="muted">Đã trả hết</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <div class="field">
      <label>Lý do trả hàng (<a href="cancel_reasons.php" class="muted">quản lý danh sách</a>)</label>
      <?php if ($returnReasons): ?>
        <select class="input" name="reason">
          <option value="">— Chọn lý do —</option>
          <?php foreach ($returnReasons as $r): ?>
            <option value="<?= e($r['name']) ?>"><?= e($r['name']) ?></option>
          <?php endforeach; ?>
          <option value="__OTHER__">Khác (nhập bên dưới)</option>
        </select>
        <input class="input" name="reason_other" placeholder="Nhập lý do khác nếu chọn 'Khác'" style="margin-top:8px;">
      <?php else: ?>
        <input class="input" name="reason" placeholder="vd: Hàng lỗi, hết hạn sử dụng...">
      <?php endif; ?>
    </div>

    <button type="submit" class="btn">Tạo trả hàng NCC</button>
  </form>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/inc_footer.php'; ?>
