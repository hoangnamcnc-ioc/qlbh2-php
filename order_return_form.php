<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
require_once __DIR__ . '/inc_cong_no.php';
$currentUser = requireLogin();

$pdo = db();
$tenantId = currentTenantId();
$error = null;
$order = null;
$items = [];

$returnReasonsStmt = $pdo->prepare("SELECT * FROM cancel_reasons WHERE is_active = 1 AND applies_to IN ('RETURN','BOTH') AND tenant_id = ? ORDER BY id");
$returnReasonsStmt->execute([$tenantId]);
$returnReasons = $returnReasonsStmt->fetchAll();

$q = trim($_GET['q'] ?? '');

if ($q !== '') {
    // Loc theo tenant qua JOIN branches: ma don hang la chuoi ngan, doan duoc - khong co dieu
    // kien nay thi bat ky cua hang nao cung tra cuu duoc don hang cua cua hang khac (thay san
    // pham, so luong, don gia, ten khach).
    $stmt = $pdo->prepare(
        'SELECT o.*, c.name AS customer_name FROM orders o
         JOIN branches b ON b.id = o.branch_id
         LEFT JOIN customers c ON c.id = o.customer_id
         WHERE o.code = ? AND b.tenant_id = ?'
    );
    $stmt->execute([$q, $tenantId]);
    $order = $stmt->fetch();

    if (!$order) {
        $error = 'Không tìm thấy đơn hàng với mã "' . $q . '"';
    } elseif (!hasRole('ADMIN', 'MANAGER') && (int) $order['branch_id'] !== effectiveBranchId($currentUser)) {
        // Thu ngan (CASHIER) khong duoc tao tra hang cho don cua chi nhanh khac - tranh
        // dieu chinh nham ton kho/so quy cua chi nhanh minh khong quan ly.
        $order = null;
        $error = 'Đơn hàng "' . $q . '" không thuộc chi nhánh của bạn.';
    } else {
        $stmt = $pdo->prepare(
            'SELECT oi.*, p.name AS product_name, v.name AS variant_name,
                    oi.quantity - COALESCE((
                        SELECT SUM(ori.quantity) FROM order_return_items ori WHERE ori.order_item_id = oi.id
                    ), 0) AS remaining_qty
             FROM order_items oi
             JOIN products p ON p.id = oi.product_id
             LEFT JOIN product_variants v ON v.id = oi.variant_id
             WHERE oi.order_id = ?'
        );
        $stmt->execute([$order['id']]);
        $items = $stmt->fetchAll();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $orderId = (int) ($_POST['order_id'] ?? 0);
    $reason = post('reason');
    if ($reason === '__OTHER__') {
        $reason = post('reason_other');
    }
    $quantities = $_POST['qty'] ?? [];

    // Phai qua cong kiem tra tenant: kiem tra quyen ngay duoi day chi so sanh branch_id va CHI
    // ap dung voi CASHIER - ADMIN/MANAGER di thang qua. Khong co dong nay thi quan tri cua hang
    // A gui order_id cua cua hang B se tao duoc don tra hang tren so sach cua B (cong ton kho
    // vao chi nhanh cua ho va ghi mot phieu chi tien vao so quy cua ho).
    $orderRow = layDonHangCuaToi($orderId);

    if (!$orderRow) {
        $error = 'Đơn hàng không hợp lệ';
    } elseif (!hasRole('ADMIN', 'MANAGER') && (int) $orderRow['branch_id'] !== effectiveBranchId($currentUser)) {
        $error = 'Bạn không có quyền tạo trả hàng cho đơn của chi nhánh khác';
    } elseif ($orderRow['status'] !== 'COMPLETED') {
        // Đơn đã hủy/nháp/chưa giao xong thì chưa có giao dịch bán thật để trả - trả hàng sẽ cộng
        // kho và chi tiền cho 1 lần bán không tồn tại (hoặc đã được hoàn khi hủy).
        $error = 'Chỉ tạo trả hàng cho đơn đã Hoàn thành';
    } else {
        $hasQty = false;
        foreach ($quantities as $qty) {
            if ((float) $qty > 0) { $hasQty = true; break; }
        }

        if (!$hasQty) {
            $error = 'Vui lòng nhập số lượng trả cho ít nhất 1 sản phẩm';
        } else {
            // Tien khach da tra no truc tiep phai nam trong don truoc khi tinh phan hoan lai.
            if ($orderRow['customer_id']) canDoiNoKhach($pdo, (int) $tenantId, (int) $orderRow['customer_id']);
            try {
                $pdo->beginTransaction();

                // Khoa dong don: khong cho huy don va tra hang chay song song (hoan kho/tien 2 lan).
                $lockOrder = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
                $lockOrder->execute([$orderId]);
                $orderRow = $lockOrder->fetch();
                if (!$orderRow || $orderRow['status'] !== 'COMPLETED') {
                    throw new RuntimeException('Đơn vừa đổi trạng thái, không tạo trả hàng được nữa');
                }
                $conThu = conPhaiThuCuaDon($pdo, $orderId);   // khach con thieu bao nhieu truoc khi tra hang

                $refundTotal = 0.0;
                $lineData = [];

                foreach ($quantities as $orderItemId => $qtyRaw) {
                    $qty = round((float) $qtyRaw, 3);
                    if ($qty <= 0) continue;

                    $stmt = $pdo->prepare(
                        'SELECT oi.*, oi.quantity - COALESCE((
                            SELECT SUM(ori.quantity) FROM order_return_items ori WHERE ori.order_item_id = oi.id
                         ), 0) AS remaining_qty
                         FROM order_items oi WHERE oi.id = ? AND oi.order_id = ? FOR UPDATE'
                    );
                    $stmt->execute([(int) $orderItemId, $orderId]);
                    $item = $stmt->fetch();

                    if (!$item || $qty > (float) $item['remaining_qty']) {
                        throw new RuntimeException('Số lượng trả vượt quá số lượng còn lại có thể trả');
                    }

                    $lineTotal = (float) $item['unit_price'] * $qty;
                    $refundTotal += $lineTotal;
                    $lineData[] = [$item['id'], $item['product_id'], $item['variant_id'], $qty, $item['unit_price'], $lineTotal];

                    // Hoàn lại tồn kho tại chi nhánh đã bán (đúng biến thể nếu có).
                    // Dịch vụ không quản lý tồn kho nên bỏ qua; Combo hoàn ngược lại tồn kho
                    // của từng sản phẩm thành phần thay vì chính sản phẩm combo.
                    $typeStmt = $pdo->prepare('SELECT product_type FROM products WHERE id = ?');
                    $typeStmt->execute([$item['product_id']]);
                    $productType = $typeStmt->fetchColumn() ?: 'PRODUCT';

                    if ($productType === 'SERVICE') {
                        // không hoàn tồn kho
                    } elseif ($productType === 'COMBO') {
                        foreach (thanhPhanComboCoKho($pdo, (int) $item['product_id']) as $comp) {
                            $restoreQty = (float) $comp['comp_qty'] * $qty;
                            $inv = $pdo->prepare('SELECT id FROM inventory WHERE branch_id = ? AND product_id = ? AND variant_id IS NULL');
                            $inv->execute([$orderRow['branch_id'], $comp['component_product_id']]);
                            $invRow = $inv->fetch();
                            if ($invRow) {
                                $pdo->prepare('UPDATE inventory SET quantity = quantity + ? WHERE id = ?')
                                    ->execute([$restoreQty, $invRow['id']]);
                            } else {
                                $pdo->prepare('INSERT INTO inventory (branch_id, product_id, variant_id, quantity) VALUES (?,?,NULL,?)')
                                    ->execute([$orderRow['branch_id'], $comp['component_product_id'], $restoreQty]);
                            }
                        }
                    } else {
                        if ($item['variant_id']) {
                            $inv = $pdo->prepare('SELECT id FROM inventory WHERE branch_id = ? AND variant_id = ?');
                            $inv->execute([$orderRow['branch_id'], $item['variant_id']]);
                        } else {
                            $inv = $pdo->prepare('SELECT id FROM inventory WHERE branch_id = ? AND product_id = ? AND variant_id IS NULL');
                            $inv->execute([$orderRow['branch_id'], $item['product_id']]);
                        }
                        $invRow = $inv->fetch();
                        if ($invRow) {
                            $pdo->prepare('UPDATE inventory SET quantity = quantity + ? WHERE id = ?')
                                ->execute([$qty, $invRow['id']]);
                        } else {
                            $pdo->prepare('INSERT INTO inventory (branch_id, product_id, variant_id, quantity) VALUES (?,?,?,?)')
                                ->execute([$orderRow['branch_id'], $item['product_id'], $item['variant_id'], $qty]);
                        }
                        hoanLoHangTheoDong($pdo, (int) $item['id'], (float) $qty);
                    }
                }

                // Giá trị hoàn = giá niêm yết các dòng trả x tỷ lệ (tiền hàng sau giảm giá / tiền hàng
                // trước giảm giá) của đơn - khách đã được giảm giá thì chỉ hoàn đúng số đã trả cho
                // phần hàng đó, không hoàn theo giá niêm yết.
                $subTotal = (float) $orderRow['sub_total'];
                // Lay tien hang THUC THU (gom ca lam tron nghin dong) de khong hoan nhieu/it hon so khach da tra.
                $tienHangThu = (float) $orderRow['total_amount'] - (float) $orderRow['shipping_fee'];
                $discountRatio = $subTotal > 0 ? max(0.0, $tienHangThu / $subTotal) : 1.0;
                $refundTotal = round($refundTotal * $discountRatio);

                // Thu ngan chi duoc tra hang den han muc cau hinh (Cau hinh > Cau hinh ban hang);
                // vuot muc phai do Quan ly/Quan tri lap phieu - tranh hoan nhieu tien khong ai duyet.
                $returnLimit = (float) getSetting('cashier_return_limit', '500000');
                if (!isManagerTier() && $returnLimit > 0 && $refundTotal > $returnLimit) {
                    throw new RuntimeException('Số tiền hoàn ' . money($refundTotal) . ' vượt hạn mức trả hàng của thu ngân (' . money($returnLimit) . '). Vui lòng nhờ Quản lý lập phiếu trả hàng này.');
                }

                $code = 'SRN' . substr((string) (int) round(microtime(true) * 1000), -8);

                $pdo->prepare(
                    'INSERT INTO order_returns (code, order_id, customer_id, reason, refund_amount, created_by_id)
                     VALUES (?,?,?,?,?,?)'
                )->execute([$code, $orderId, $orderRow['customer_id'], $reason ?: null, $refundTotal, $currentUser['id']]);
                $returnId = (int) $pdo->lastInsertId();

                $itemStmt = $pdo->prepare(
                    'INSERT INTO order_return_items (return_id, order_item_id, product_id, variant_id, quantity, unit_price, line_total) VALUES (?,?,?,?,?,?,?)'
                );
                foreach ($lineData as [$orderItemId, $productId, $variantId, $qty, $unitPrice, $lineTotal]) {
                    $itemStmt->execute([$returnId, $orderItemId, $productId, $variantId, $qty, $unitPrice, $lineTotal]);
                }

                if ($refundTotal > 0) {
                    // Khách còn thiếu tiền đơn này thì hàng trả lại trừ vào số thiếu trước, phần vượt quá mới chi tiền
                    // hoàn thật (tối đa bằng số khách đã trả).
                    $truSoThieu = min($refundTotal, $conThu);
                    if ($orderRow['customer_id']) {
                        ghiNoKhach($pdo, (int) $orderRow['customer_id'], $orderId, -min($truSoThieu, congNoConLaiCuaDon($pdo, $orderId)), 'Trả hàng ' . $code . ' - trừ vào công nợ', (int) $currentUser['id']);
                    }
                    $cashRefund = $refundTotal - $truSoThieu;
                    foreach (soTienDaThuRongTheoPhuongThuc($pdo, $orderId, true) as $method => $net) {
                        if ($cashRefund <= 0) break;
                        $amountForMethod = min($cashRefund, $net);
                        recordCashbookEntry(
                            (int) $orderRow['branch_id'], 'PAYMENT', $amountForMethod,
                            'Hoàn tiền đơn trả hàng ' . $code, $method, (int) $currentUser['id'], $orderId
                        );
                        $cashRefund -= $amountForMethod;
                    }

                    if ($orderRow['customer_id']) {
                        $points = (int) floor($refundTotal / 10000);
                        if ($points > 0) {
                            $pdo->prepare('UPDATE customers SET loyalty_points = GREATEST(0, loyalty_points - ?) WHERE id = ?')
                                ->execute([$points, $orderRow['customer_id']]);
                        }
                    }
                }

                capNhatTrangThaiThanhToan($pdo, $orderId);
                logActivity('ORDER_RETURN', "$code, order_id=$orderId refund=$refundTotal" . ($reason ? " reason=$reason" : ''));
                $pdo->commit();
                redirect('order_returns.php?created=' . $code);
            } catch (RuntimeException $ex) {
                $pdo->rollBack();
                $error = loiDeHieu($ex);
            }
        }
    }
}

require_once __DIR__ . '/inc_header.php';
?>

<a href="order_returns.php" class="muted" style="font-size:14px;">← Danh sách đơn trả hàng</a>
<h1 style="font-size:24px;font-weight:600;margin:8px 0 24px;">Tạo đơn trả hàng</h1>

<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

<div class="card" style="max-width:480px;margin-bottom:24px;">
  <form method="get">
    <div class="field">
      <label>Nhập mã đơn hàng gốc</label>
      <input class="input" name="q" required value="<?= e($q) ?>" placeholder="vd: DH6C9VT3D2L">
    </div>
    <button type="submit" class="btn btn-secondary">Tìm đơn hàng</button>
  </form>
</div>

<?php if ($order && $items): ?>
<div class="card" style="max-width:720px;">
  <h2 style="font-size:16px;font-weight:600;margin:0 0 4px;">
    Đơn gốc: <span style="font-family:monospace;"><?= e($order['code']) ?></span>
  </h2>
  <p class="muted" style="margin:0 0 4px;">Khách hàng: <?= e($order['customer_name'] ?: 'Khách lẻ') ?></p>
  <?php $conThieu = conPhaiThuCuaDon($pdo, (int) $order['id']); if ($order['status'] === 'COMPLETED'): ?>
  <p class="muted" style="margin:0 0 16px;font-size:13px;"><?= $conThieu > 0
      ? 'Khách còn thiếu ' . money($conThieu) . ' của đơn này: tiền hàng trả lại trừ vào số đó trước, phần vượt quá mới hoàn cho khách.'
      : 'Đơn đã trả đủ tiền: sổ quỹ tự ghi phiếu chi hoàn tiền theo hình thức khách đã trả.' ?></p>
  <?php endif; ?>

  <form method="post">
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
    <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">

    <table class="xep-dt" style="margin-bottom:16px;" data-ten="0">
      <thead>
        <tr><th>Sản phẩm</th><th class="text-right">Đơn giá</th><th class="text-right">SL đã mua</th><th class="text-right">Còn có thể trả</th><th class="text-center">SL trả</th></tr>
      </thead>
      <tbody>
        <?php foreach ($items as $it): ?>
          <tr>
            <td><?= e($it['product_name']) ?><?php if ($it['variant_name']): ?> <span class="muted">(<?= e($it['variant_name']) ?>)</span><?php endif; ?></td>
            <td class="text-right"><?= money($it['unit_price']) ?></td>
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
        <input class="input" name="reason" placeholder="vd: Hàng lỗi, đổi ý...">
      <?php endif; ?>
    </div>

    <button type="submit" class="btn">Tạo đơn trả hàng</button>
  </form>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/inc_footer.php'; ?>
