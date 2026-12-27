<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
$user = requireLogin();
header('Content-Type: application/json; charset=utf-8');

$input = json_decode(file_get_contents('php://input'), true) ?: [];

if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $input['csrf'] ?? '')) {
    http_response_code(403);
    echo json_encode(['error' => 'Phiên làm việc không hợp lệ, vui lòng tải lại trang.']);
    exit;
}
batKiemTraChat();

// Chong bam dup / gui lai: phien PHP khoa tuan tu cac request cung phien, nen khoa nay da tao don
// thanh cong roi thi tra lai dung don cu thay vi tao them don thu hai.
$idemKey = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($input['idem_key'] ?? ''));
$idemKey = substr($idemKey, 0, 64);
if ($idemKey !== '' && isset($_SESSION['idem'][$idemKey])) {
    echo json_encode($_SESSION['idem'][$idemKey]);
    exit;
}

$branchId = effectiveBranchId($user);
$tenantId = currentTenantId();
// Khoa chong trung con nam trong CHINH MA DON (cot code la duy nhat): don da ghi xong nhung may ban hang khong nhan
// duoc tra loi, roi dang nhap lai va gui lai thi phien cu khong con nho - tim theo ma don de khong tao don thu hai.
$codeTuKhoa = strlen($idemKey) >= 16
    ? 'DH' . str_pad(strtoupper(substr(base_convert(substr(hash('sha256', $tenantId . '|' . $idemKey), 0, 15), 16, 36), 0, 11)), 11, '0', STR_PAD_LEFT)
    : null;
if ($codeTuKhoa !== null) {
    $daCo = db()->prepare('SELECT o.id, o.code, o.total_amount FROM orders o JOIN branches b ON b.id = o.branch_id WHERE o.code = ? AND b.tenant_id = ?');
    $daCo->execute([$codeTuKhoa, $tenantId]);
    if ($don = $daCo->fetch()) {
        echo json_encode(['order_id' => (int) $don['id'], 'code' => $don['code'], 'total' => (float) $don['total_amount']]);
        exit;
    }
}
if (!$branchId) {
    echo json_encode(['error' => 'Tài khoản chưa được gán chi nhánh, không thể tạo đơn']);
    exit;
}

$items = $input['items'] ?? [];
if (!is_array($items) || !$items) {
    echo json_encode(['error' => 'Đơn hàng chưa có sản phẩm']);
    exit;
}

$paymentMethod = in_array($input['payment_method'] ?? '', ['CASH', 'BANK_TRANSFER', 'CARD', 'QR_CODE'], true)
    ? $input['payment_method']
    : 'CASH';
$customerPhone = trim((string) ($input['customer_phone'] ?? ''));
$manualDiscountType = ($input['manual_discount_type'] ?? '') === 'PERCENT' ? 'PERCENT' : 'AMOUNT';
$manualDiscountValue = max(0, (float) ($input['manual_discount_value'] ?? 0));
$isDelivery = !empty($input['is_delivery']);
$deliveryAddress = $isDelivery ? trim((string) ($input['delivery_address'] ?? '')) : null;
$shippingFee = $isDelivery ? max(0, (float) ($input['shipping_fee'] ?? 0)) : 0.0;
$orderNote = trim((string) ($input['note'] ?? '')) ?: null;
$orderTags = trim((string) ($input['tags'] ?? '')) ?: null;
$paidAmountInput = $input['paid_amount'] ?? null;
$paidAmountInput = $paidAmountInput === null || $paidAmountInput === '' ? null : max(0, (float) $paidAmountInput);
$isDraft = !empty($input['draft']);
// Chia nhieu hinh thuc thanh toan: {"CASH": 100000, "BANK_TRANSFER": 50000, ...}. Neu co thi so tien da thu = tong cac phan.
$splitPayments = [];
if (!empty($input['payments']) && is_array($input['payments'])) {
    foreach (['CASH', 'BANK_TRANSFER', 'CARD', 'QR_CODE'] as $m) {
        $v = (float) ($input['payments'][$m] ?? 0);
        if (is_finite($v) && $v > 0) {
            $splitPayments[$m] = round($v);
        }
    }
    if ($splitPayments) {
        $input['paid_amount'] = array_sum($splitPayments);
    }
}
$paidAmountInput = $input['paid_amount'] ?? null;
$paidAmountInput = $paidAmountInput === null || $paidAmountInput === '' ? null : max(0, (float) $paidAmountInput);
$sourceIdInput = (int) ($input['source_id'] ?? 0) ?: null;
$channelIdInput = (int) ($input['channel_id'] ?? 0) ?: null;
$soldByInput = (int) ($input['sold_by_id'] ?? 0) ?: null;
// Ten khach that: khi ban tai quay thuong chi co SDT nen khach moi duoc dat ten = SDT, nhung don
// GIAO HANG thi bat buoc phai co ten nguoi nhan - order_form.php gui kem truong nay.
$customerName = trim((string) ($input['customer_name'] ?? ''));
// orders.source la ENUM('POS','ONLINE'). Don tao tu man hinh ban tai quay la POS; don giao hang
// nhap tay (order_form.php) tinh la ONLINE, dung quy uoc nhu don tu trang dat hang cong khai.
$sourceKind = ($input['source'] ?? '') === 'ONLINE' ? 'ONLINE' : 'POS';

$pdo = db();
$allowNegativeStock = getSetting('allow_negative_stock', '0') === '1';

// Gia ban tung dong khong duoc thap hon ti le nay so voi gia niem yet - cung nguong voi tran
// chiet khau toan don ben duoi ($discount <= 50% $subTotal) de hai co che khong mau thuan nhau.
const POS_MIN_PRICE_RATIO = 0.5;

$sourceId = null;
if ($sourceIdInput) {
    $srcStmt = $pdo->prepare('SELECT id FROM order_sources WHERE id = ? AND is_active = 1 AND tenant_id = ?');
    $srcStmt->execute([$sourceIdInput, $tenantId]);
    $sourceId = $srcStmt->fetchColumn() ?: null;
}

// Kenh ban hang cung phai thuoc dung cua hang hien tai - nhan id tu nguoi dung roi ghi thang se
// gan don hang vao kenh cua cua hang khac.
// Ghi nhan don cho MOT NHAN VIEN KHAC (vd chu cua hang bam ho luc nhan vien ban dang ban cho
// khach khac) - anh huong truc tiep den hoa hong va bang luong, nen:
//   - chi ADMIN/MANAGER duoc chon nguoi khac; thu ngan luon ghi chinh minh,
//   - nguoi duoc chon phai thuoc dung cua hang va con hoat dong.
$soldById = $user['id'];
if ($soldByInput && $soldByInput !== (int) $user['id'] && hasRole('ADMIN', 'MANAGER')) {
    $sbStmt = $pdo->prepare('SELECT id FROM users WHERE id = ? AND tenant_id = ? AND is_active = 1');
    $sbStmt->execute([$soldByInput, $tenantId]);
    $soldById = $sbStmt->fetchColumn() ?: $user['id'];
}

$channelId = null;
if ($channelIdInput) {
    $chStmt = $pdo->prepare('SELECT id FROM sales_channels WHERE id = ? AND is_active = 1 AND tenant_id = ?');
    $chStmt->execute([$channelIdInput, $tenantId]);
    $channelId = $chStmt->fetchColumn() ?: null;
}

try {
    if (!$isDraft && empty($input['confirm_duplicate'])) {
        $trung = donTrungGanDay($pdo, (int) $branchId, (int) $user['id'], $items, $customerPhone);
        if ($trung) {
            http_response_code(409);
            echo json_encode(['error' => 'Đơn này giống hệt đơn ' . $trung . ' vừa tạo cách đây vài phút (cùng hàng, cùng số lượng). Có thể bạn bấm thanh toán hai lần.', 'duplicate' => true]);
            exit;
        }
    }
    $pdo->beginTransaction();

    $customerId = null;
    if ($customerPhone !== '') {
        $stmt = $pdo->prepare('SELECT id FROM customers WHERE phone = ? AND tenant_id = ?');
        $stmt->execute([$customerPhone, $tenantId]);
        $existingCustomer = $stmt->fetch();
        if ($existingCustomer) {
            $customerId = (int) $existingCustomer['id'];
        } else {
            $code = 'CUZN' . substr((string) (int) round(microtime(true) * 1000), -8);
            $pdo->prepare('INSERT INTO customers (code, name, phone, tenant_id) VALUES (?, ?, ?, ?)')
                ->execute([$code, $customerName !== '' ? $customerName : $customerPhone, $customerPhone, $tenantId]);
            $customerId = (int) $pdo->lastInsertId();
        }
    }

    // Bang gia rieng theo nhom khach (vd gia si). Phai nap TRUOC vong lap san pham vi san gia
    // ben duoi lay gia trong bang gia nay lam moc - neu van lay gia le lam moc thi moi don ban
    // si (thuong chi bang 30-50% gia le) deu bi chan oan.
    $priceListOverrides = [];
    if ($customerId) {
        $plStmt = $pdo->prepare(
            'SELECT g.price_list_id FROM customers c
             JOIN customer_groups g ON g.id = c.group_id AND g.tenant_id = c.tenant_id
             WHERE c.id = ? AND c.tenant_id = ?'
        );
        $plStmt->execute([$customerId, $tenantId]);
        $priceListId = (int) ($plStmt->fetchColumn() ?: 0);
        if ($priceListId) {
            $ppStmt = $pdo->prepare(
                'SELECT pp.product_id, pp.variant_id, pp.price FROM product_prices pp
                 JOIN price_lists pl ON pl.id = pp.price_list_id
                 WHERE pp.price_list_id = ? AND pl.tenant_id = ?'
            );
            $ppStmt->execute([$priceListId, $tenantId]);
            foreach ($ppStmt->fetchAll() as $row) {
                $priceListOverrides[$row['product_id'] . ':' . ($row['variant_id'] ?? '')] = (float) $row['price'];
            }
        }
    }

    $subTotal = 0.0;
    $lineData = [];

    $shelfTaken = [];
    foreach ($items as $line) {
        $lineBatches = [];
        $productId = (int) ($line['product_id'] ?? 0);
        $variantId = (int) ($line['variant_id'] ?? 0) ?: null;
        $quantity = round((float) ($line['quantity'] ?? 0), 3);
        $unitPrice = (float) ($line['unit_price'] ?? 0);
        if ($productId <= 0 || $quantity <= 0 || !is_finite($unitPrice) || $unitPrice < 0) {
            throw new RuntimeException('Dữ liệu sản phẩm không hợp lệ');
        }

        // Xac nhan san pham thuc su thuoc tenant hien tai truoc khi ban - chan viec doan
        // product_id cua tenant khac de tao don hang/tru kho gia mao.
        $typeStmt = $pdo->prepare('SELECT product_type, cost_price, sell_price, name FROM products WHERE id = ? AND tenant_id = ?');
        $typeStmt->execute([$productId, $tenantId]);
        $typeRow = $typeStmt->fetch();
        if (!$typeRow) {
            throw new RuntimeException('Sản phẩm không hợp lệ');
        }
        $productType = $typeRow['product_type'];
        $listedPrice = (float) $typeRow['sell_price'];
        $productName = (string) $typeRow['name'];
        // Chot gia von TAI THOI DIEM BAN vao chinh dong don hang - tranh loi bao cao lai gop qua
        // khu bi tinh lai sai moi khi gia nhap san pham thay doi sau nay (chi dung gia von hien
        // tai lam fallback cho du lieu cu chua co cost_price rieng, xem fix_add_cost_price.php).
        $costPrice = (float) $typeRow['cost_price'];

        if ($variantId) {
            $ownVariant = $pdo->prepare('SELECT id, cost_price, sell_price, name FROM product_variants WHERE id = ? AND product_id = ? AND tenant_id = ?');
            $ownVariant->execute([$variantId, $productId, $tenantId]);
            $variantRow = $ownVariant->fetch();
            if (!$variantRow) {
                throw new RuntimeException('Biến thể sản phẩm không hợp lệ');
            }
            $costPrice = (float) $variantRow['cost_price'];
            $listedPrice = (float) $variantRow['sell_price'];
            $productName .= ' - ' . $variantRow['name'];
        }

        // Neu khach thuoc nhom co bang gia rieng (gia si...) thi moc so sanh la gia trong bang
        // gia do, khong phai gia le - nguoc lai se chan nham chinh gia ma cua hang da cau hinh.
        $overrideKey = $productId . ':' . ($variantId ?? '');
        $priceLabel = 'giá niêm yết';
        if (isset($priceListOverrides[$overrideKey])) {
            $listedPrice = $priceListOverrides[$overrideKey];
            $priceLabel = 'giá theo bảng giá riêng của khách này';
        }

        // Chot san gia ban PHIA MAY CHU. POS cho phep sua gia tung dong (tinh nang co y, de mac
        // ca tai quay), nhung gia gui len tu trinh duyet KHONG duoc tin tuyet doi: neu khong
        // kiem tra, chi can sua request la ban duoc gia 0d, va tran chiet khau 50% ben duoi cung
        // bi vo hieu vi no tinh theo chinh $subTotal do client quyet dinh.
        // Dung cung nguong 50% voi tran chiet khau de nhat quan: muon ban re hon nua thi sua gia
        // niem yet cua san pham, khong lam ngam qua tung don.
        if ($listedPrice > 0 && $unitPrice < $listedPrice * POS_MIN_PRICE_RATIO) {
            $sanGia = money($listedPrice * POS_MIN_PRICE_RATIO);
            throw new RuntimeException(
                "Giá bán của \"$productName\" thấp hơn mức cho phép (tối thiểu $sanGia, tức "
                . (int) (POS_MIN_PRICE_RATIO * 100) . "% $priceLabel). "
                . 'Nếu muốn bán rẻ hơn, hãy sửa lại giá bán của sản phẩm (hoặc bảng giá riêng) trước.'
            );
        }

        if ($productType === 'SERVICE') {
            // Dịch vụ không quản lý tồn kho, không cần trừ kho.
        } elseif ($productType === 'COMBO') {
            $comboStmt = $pdo->prepare('SELECT component_product_id, quantity AS comp_qty FROM combo_items WHERE combo_product_id = ?');
            $comboStmt->execute([$productId]);
            $components = $comboStmt->fetchAll();
            if (!$components) {
                throw new RuntimeException('Combo này chưa có sản phẩm thành phần, không thể bán');
            }
            foreach ($components as $comp) {
                $needQty = (float) $comp['comp_qty'] * $quantity;
                $stmt = $pdo->prepare(
                    'SELECT * FROM inventory WHERE product_id = ? AND branch_id = ? AND variant_id IS NULL FOR UPDATE'
                );
                $stmt->execute([$comp['component_product_id'], $branchId]);
                $compInv = $stmt->fetch();
                if (!$allowNegativeStock && (!$compInv || (float) $compInv['quantity'] < $needQty)) {
                    $prod = $pdo->prepare('SELECT name FROM products WHERE id = ?');
                    $prod->execute([$comp['component_product_id']]);
                    $pname = $prod->fetchColumn() ?: ('#' . $comp['component_product_id']);
                    throw new RuntimeException("Sản phẩm thành phần \"$pname\" trong combo không đủ tồn kho");
                }
                if ($compInv) {
                    $pdo->prepare('UPDATE inventory SET quantity = quantity - ? WHERE id = ?')
                        ->execute([$needQty, $compInv['id']]);
                } else {
                    $pdo->prepare('INSERT INTO inventory (branch_id, product_id, variant_id, quantity) VALUES (?,?,NULL,?)')
                        ->execute([$branchId, $comp['component_product_id'], -$needQty]);
                }
            }
        } else {
            if ($variantId) {
                $stmt = $pdo->prepare('SELECT * FROM inventory WHERE variant_id = ? AND branch_id = ? FOR UPDATE');
                $stmt->execute([$variantId, $branchId]);
            } else {
                $stmt = $pdo->prepare(
                    'SELECT * FROM inventory WHERE product_id = ? AND branch_id = ? AND variant_id IS NULL FOR UPDATE'
                );
                $stmt->execute([$productId, $branchId]);
            }
            $inv = $stmt->fetch();

            if (!$allowNegativeStock && (!$inv || (float) $inv['quantity'] < $quantity)) {
                if ($variantId) {
                    $prod = $pdo->prepare(
                        "SELECT CONCAT(p.name, ' - ', v.name) AS name FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = ?"
                    );
                    $prod->execute([$variantId]);
                } else {
                    $prod = $pdo->prepare('SELECT name FROM products WHERE id = ?');
                    $prod->execute([$productId]);
                }
                $pname = $prod->fetchColumn() ?: ('#' . $productId);
                $tonHienCo = $inv ? fmtQty($inv['quantity']) : '0';
                // Bao ro dang co bao nhieu va cach xu ly - truoc day chi bao "khong du ton kho"
                // la ngo cut voi nguoi dung moi (vua tao san pham xong, ton kho = 0).
                throw new RuntimeException(
                    "Sản phẩm \"$pname\" không đủ tồn kho (còn $tonHienCo). "
                    . 'Vào Sản phẩm → Quản lý kho → "Nhập tồn kho từ file" để khai báo tồn đầu kỳ, '
                    . 'hoặc bật "Cho phép bán khi hết hàng" trong Cấu hình.'
                );
            }

            if ($inv) {
                $shelfTake = min((float) ($inv['shelf_qty'] ?? 0), (float) $quantity);
                if ($shelfTake > 0) {
                    $shelfTaken[] = [(int) $productId, $shelfTake];   // ghi vao order_shelf_deductions sau khi co id don, de hoan khi huy
                }
                $pdo->prepare('UPDATE inventory SET quantity = quantity - ?, shelf_qty = GREATEST(0, shelf_qty - ?) WHERE id = ?')
                    ->execute([$quantity, $quantity, $inv['id']]);
            } else {
                $pdo->prepare('INSERT INTO inventory (branch_id, product_id, variant_id, quantity) VALUES (?,?,?,?)')
                    ->execute([$branchId, $productId, $variantId, -$quantity]);
            }

            // Trừ lô hàng theo FEFO (hết hạn sớm nhất trước) nếu sản phẩm có khai báo lô — sổ
            // phụ theo dõi hạn sử dụng, không phải nguồn dữ liệu tồn kho chính.
            if (!$variantId) {
                $remaining = $quantity;
                $batchStmt = $pdo->prepare(
                    'SELECT * FROM product_batches WHERE product_id = ? AND branch_id = ? AND quantity > 0
                     ORDER BY (expiry_date IS NULL), expiry_date FOR UPDATE'
                );
                $batchStmt->execute([$productId, $branchId]);
                foreach ($batchStmt->fetchAll() as $batch) {
                    if ($remaining <= 0) break;
                    $take = min($remaining, (float) $batch['quantity']);
                    $pdo->prepare('UPDATE product_batches SET quantity = quantity - ? WHERE id = ?')->execute([$take, $batch['id']]);
                    $remaining -= $take;
                    $lineBatches[] = [(int) $batch['id'], $take];
                }
            }
        }

        $lineTotal = $unitPrice * $quantity;
        $subTotal += $lineTotal;
        $lineData[] = [$productId, $variantId, $quantity, $unitPrice, $lineTotal, $costPrice, $lineBatches];
    }

    // Chiết khấu đơn nhập tay (F6) tính trước, luôn giới hạn không vượt quá tổng tiền hàng
    $manualDiscount = $manualDiscountType === 'PERCENT'
        ? $subTotal * $manualDiscountValue / 100
        : $manualDiscountValue;
    $discount = min($subTotal, max(0, $manualDiscount));

    // Han muc chiet khau nhap tay cua thu ngan (Cau hinh > Cau hinh ban hang, 0 = khong gioi han):
    // vuot muc phai do Quan ly/Quan tri ban - tranh thu ngan tu y giam gia / tuon hang cho nguoi quen.
    $cashierDiscountLimit = (float) getSetting('cashier_discount_limit', '0');
    if (!isManagerTier() && $cashierDiscountLimit > 0 && $subTotal > 0
        && $manualDiscount > $subTotal * $cashierDiscountLimit / 100 + 0.5) {
        throw new RuntimeException('Chiết khấu nhập tay vượt hạn mức của thu ngân ('
            . rtrim(rtrim(number_format($cashierDiscountLimit, 1, '.', ''), '0'), '.')
            . '% giá trị đơn). Vui lòng nhờ Quản lý bán đơn này.');
    }

    // Xác thực mã giảm giá lại phía server (không tin số liệu client gửi lên)
    $couponCode = null;
    $couponId = null;
    $rawCouponCode = strtoupper(trim((string) ($input['coupon_code'] ?? '')));
    if ($rawCouponCode !== '') {
        $cStmt = $pdo->prepare('SELECT * FROM coupons WHERE code = ? AND tenant_id = ? FOR UPDATE');
        $cStmt->execute([$rawCouponCode, $tenantId]);
        $coupon = $cStmt->fetch();

        if (
            $coupon && $coupon['is_active']
            && (!$coupon['start_date'] || strtotime($coupon['start_date']) <= time())
            && (!$coupon['end_date'] || strtotime($coupon['end_date'] . ' 23:59:59') >= time())
            && (!$coupon['max_uses'] || (int) $coupon['used_count'] < (int) $coupon['max_uses'])
            && $subTotal >= (float) $coupon['min_order_amount']
        ) {
            $couponDiscount = $coupon['discount_type'] === 'PERCENT'
                ? $subTotal * (float) $coupon['discount_value'] / 100
                : (float) $coupon['discount_value'];
            $discount = min($subTotal, $discount + $couponDiscount);
            $couponCode = $coupon['code'];
            $couponId = $coupon['id'];
        } elseif (empty($input['offline']) && (!$coupon || $subTotal >= (float) $coupon['min_order_amount'])) {
            // Ma vua het luot / het han / bi tat sau khi thu ngan da ap dung: bao loi thay vi lang le bo giam gia
            // (man hinh da bao khach so tien da giam). Don chua dat gia tri toi thieu thi man hinh da tu tinh khong giam.
            throw new RuntimeException("Mã giảm giá \"$rawCouponCode\" không còn dùng được. Hãy xóa mã, bấm Áp dụng rồi thanh toán lại.");
        }
    }

    // Chiết khấu khách hàng thân thiết: lấy mức cao hơn giữa chiết khấu riêng của khách
    // và chiết khấu theo hạng thẻ (tính theo tổng chi tiêu lũy kế các đơn chưa hủy), cộng dồn tiếp.
    if ($customerId) {
        $custStmt = $pdo->prepare('SELECT discount_percent FROM customers WHERE id = ?');
        $custStmt->execute([$customerId]);
        $loyaltyDiscountPercent = (float) ($custStmt->fetchColumn() ?: 0);

        $spendStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE customer_id = ? AND status NOT IN ('CANCELLED','DRAFT')"
        );
        $spendStmt->execute([$customerId]);
        $totalSpend = (float) $spendStmt->fetchColumn();

        $tierStmt = $pdo->prepare(
            'SELECT discount_percent FROM customer_tiers WHERE is_active = 1 AND min_spend <= ? AND tenant_id = ? ORDER BY min_spend DESC LIMIT 1'
        );
        $tierStmt->execute([$totalSpend, $tenantId]);
        $tierDiscountPercent = (float) ($tierStmt->fetchColumn() ?: 0);

        $loyaltyDiscountPercent = max($loyaltyDiscountPercent, $tierDiscountPercent);
        if ($loyaltyDiscountPercent > 0) {
            $discount = min($subTotal, $discount + $subTotal * $loyaltyDiscountPercent / 100);
        }
    }

    // Áp dụng tự động chương trình khuyến mại phù hợp nhất (không cần nhập mã),
    // cộng dồn với giảm giá từ coupon nếu có.
    $promotionId = null;
    $pStmt = $pdo->prepare(
        "SELECT * FROM promotions WHERE is_active = 1 AND min_order_amount <= ? AND tenant_id = ?
         AND (start_date IS NULL OR start_date <= CURDATE())
         AND (end_date IS NULL OR end_date >= CURDATE())
         ORDER BY discount_percent DESC LIMIT 1"
    );
    $pStmt->execute([$subTotal, $tenantId]);
    $promotion = $pStmt->fetch();
    if ($promotion) {
        $promoDiscount = $subTotal * (float) $promotion['discount_percent'] / 100;
        $discount = min($subTotal, $discount + $promoDiscount);
        $promotionId = $promotion['id'];
    }

    // Tran an toan: du cong don bao nhieu loai chiet khau (tay + coupon + hang khach + khuyen
    // mai), tong khong duoc vuot qua 50% gia tri don hang - tranh loi cau hinh/lam dung nhieu
    // loai giam gia cung luc lam mot don bi giam gia qua sau ngoai y muon cua chu cua hang.
    $discount = min($discount, $subTotal * 0.5);

    $totalAmount = $subTotal - $discount;
    if (getSetting('round_total', '0') === '1') {
        $totalAmount = round($totalAmount / 1000) * 1000;
    }
    $totalAmount += $shippingFee;

    if ($isDraft) {
        $paidAmount = 0.0;
        $paymentStatus = 'UNPAID';
    } elseif ($paidAmountInput === null || $paidAmountInput >= $totalAmount) {
        $paidAmount = $totalAmount;
    } elseif (!$customerId) {
        throw new RuntimeException('Chỉ có thể cho khách nợ một phần khi đã chọn khách hàng (nhập SĐT)');
    } else {
        $paidAmount = max(0, $paidAmountInput);
    }
    if (!$isDraft) {
        $paymentStatus = $paidAmount >= $totalAmount ? 'PAID' : ($paidAmount > 0 ? 'PARTIAL' : 'UNPAID');
    }
    $initialStatus = $isDraft ? 'DRAFT' : 'COMPLETED';

    $code = $codeTuKhoa ?? 'DH' . strtoupper(base_convert((string) (int) (microtime(true) * 1000000), 10, 36));

    $pdo->prepare(
        'INSERT INTO orders (code, branch_id, customer_id, sold_by_id, source, source_id, channel_id, status, payment_status, sub_total, discount, coupon_code, promotion_id, shipping_fee, shipping_address, is_delivery, note, tags, total_amount, paid_amount)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([$code, $branchId, $customerId, $soldById, $sourceKind, $sourceId, $channelId, $initialStatus, $paymentStatus, $subTotal, $discount, $couponCode, $promotionId, $shippingFee, $deliveryAddress, $isDelivery ? 1 : 0, $orderNote, $orderTags, $totalAmount, $paidAmount]);
    $orderId = (int) $pdo->lastInsertId();
    foreach ($shelfTaken as [$spid, $sqty]) {
        $pdo->prepare('INSERT INTO order_shelf_deductions (order_id, branch_id, product_id, qty) VALUES (?,?,?,?)')->execute([$orderId, $branchId, $spid, $sqty]);
    }

    $pdo->prepare('INSERT INTO order_status_history (order_id, from_status, to_status, changed_by_id) VALUES (?, NULL, ?, ?)')
        ->execute([$orderId, $initialStatus, $user['id']]);

    $itemStmt = $pdo->prepare(
        'INSERT INTO order_items (order_id, product_id, variant_id, quantity, unit_price, line_total, cost_price) VALUES (?,?,?,?,?,?,?)'
    );
    foreach ($lineData as [$productId, $variantId, $quantity, $unitPrice, $lineTotal, $costPrice, $lineBatches]) {
        $itemStmt->execute([$orderId, $productId, $variantId, $quantity, $unitPrice, $lineTotal, $costPrice]);
        if ($lineBatches) {
            $orderItemId = (int) $pdo->lastInsertId();
            foreach ($lineBatches as [$batchId, $takeQty]) {
                $pdo->prepare('INSERT INTO order_item_batches (order_item_id, batch_id, quantity) VALUES (?,?,?)')
                    ->execute([$orderItemId, $batchId, $takeQty]);
            }
        }
    }

    if ($couponId) {
        $pdo->prepare('UPDATE coupons SET used_count = used_count + 1 WHERE id = ?')->execute([$couponId]);
    }

    if (!$isDraft) {
        apDungVatTuVaQua($pdo, currentTenantId(), $branchId, $orderId, (float) $totalAmount);
        createWarrantyCardsForOrder($orderId, $customerId, $user['id']);

        if ($paidAmount > 0) {
            // Phan bo so tien da thu theo tung hinh thuc. Chia nhieu hinh thuc: khoan khong phai tien mat duoc ghi
            // dung so khach tra (toi da bang tong don), tien mat lay phan con lai (tien khach dua thua = tien thoi lai).
            $parts = [];
            if ($splitPayments) {
                $left = $paidAmount;
                foreach (['BANK_TRANSFER', 'CARD', 'QR_CODE'] as $m) {
                    if (!empty($splitPayments[$m]) && $left > 0) {
                        $take = min($splitPayments[$m], $left);
                        $parts[$m] = $take;
                        $left -= $take;
                    }
                }
                if ($left > 0) {
                    $parts['CASH'] = $left;
                }
            } else {
                $parts[$paymentMethod] = $paidAmount;
            }
            foreach ($parts as $m => $amt) {
                $pdo->prepare('INSERT INTO payments (order_id, method, amount) VALUES (?,?,?)')->execute([$orderId, $m, $amt]);
                recordCashbookEntry($branchId, 'RECEIPT', $amt, "Thu tiền bán hàng $code", $m, $user['id'], $orderId);
            }
        }

        if ($customerId) {
            $points = (int) floor($totalAmount / 10000);
            $pdo->prepare('UPDATE customers SET loyalty_points = loyalty_points + ? WHERE id = ?')
                ->execute([$points, $customerId]);
            $unpaid = $totalAmount - $paidAmount;
            if ($unpaid > 0) {
                $pdo->prepare('UPDATE customers SET debt = debt + ? WHERE id = ?')->execute([$unpaid, $customerId]);
                $pdo->prepare('INSERT INTO customer_debt_entries (customer_id, order_id, amount, note, created_by_id) VALUES (?,?,?,?,?)')
                    ->execute([$customerId, $orderId, $unpaid, 'Bán hàng chưa thanh toán đủ', $user['id']]);
            }
        }
    }

    $pdo->commit();
    // Khach da chuyen khoan qua ma QR tai quay (ma TTxxxxxx): gan giao dich ngan hang vao don nay de khong bi tinh lai.
    $payRef = strtoupper(trim((string) ($input['pay_ref'] ?? '')));
    if (!$isDraft && preg_match('/^TT[A-HJ-NP-Z2-9]{6}$/', $payRef)) {
        $pdo->prepare("UPDATE bank_transactions SET status = 'POS_DONE', order_id = ? WHERE tenant_id = ? AND pos_ref = ? AND status = 'POS_REF'")
            ->execute([$orderId, $tenantId, $payRef]);
    }
    $okResponse = ['order_id' => $orderId, 'code' => $code, 'total' => (float) $totalAmount];
    if ($idemKey !== '') {
        $_SESSION['idem'][$idemKey] = $okResponse;
        if (count($_SESSION['idem']) > 50) {
            $_SESSION['idem'] = array_slice($_SESSION['idem'], -50, null, true);
        }
    }
    echo json_encode($okResponse);
} catch (RuntimeException $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['error' => loiDeHieu($ex)]);
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['error' => 'Không thể tạo đơn hàng, vui lòng thử lại']);
}
