<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
$currentUser = requireRole('ADMIN', 'MANAGER');

$pdo = db();
$tenantId = currentTenantId();
$id = (int) ($_GET['id'] ?? 0);
$product = null;
$images = [];
$inventories = [];
$variants = [];
$variantInventories = [];
$branchesStmt = $pdo->prepare('SELECT * FROM branches WHERE tenant_id = ? ORDER BY name');
$branchesStmt->execute([$tenantId]);
$branches = $branchesStmt->fetchAll();
$cnSuaTon = chiNhanhDuocSuaTon($currentUser);
$categoriesStmt = $pdo->prepare('SELECT * FROM categories WHERE tenant_id = ? ORDER BY name');
$categoriesStmt->execute([$tenantId]);
$categories = $categoriesStmt->fetchAll();
$brandsStmt = $pdo->prepare('SELECT * FROM brands WHERE tenant_id = ? ORDER BY name');
$brandsStmt->execute([$tenantId]);
$brands = $brandsStmt->fetchAll();
$priceListsStmt = $pdo->prepare('SELECT * FROM price_lists WHERE tenant_id = ? ORDER BY name');
$priceListsStmt->execute([$tenantId]);
$priceLists = $priceListsStmt->fetchAll();
$tenBangGia = array_column($priceLists, 'name', 'id');
$taxRatesStmt = $pdo->prepare("SELECT * FROM tax_rates WHERE is_active = 1 AND type = 'OUTPUT' AND tenant_id = ? ORDER BY rate_percent");
$taxRatesStmt->execute([$tenantId]);
$taxRates = $taxRatesStmt->fetchAll();
$warrantyPoliciesStmt = $pdo->prepare('SELECT * FROM warranty_policies WHERE tenant_id = ? ORDER BY name');
$warrantyPoliciesStmt->execute([$tenantId]);
$warrantyPolicies = $warrantyPoliciesStmt->fetchAll();
$comboItems = [];
$productPrices = [];
$allProducts = [];
$error = null;

if ($id) {
    $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ? AND tenant_id = ?');
    $stmt->execute([$id, $tenantId]);
    $product = $stmt->fetch();
    if (!$product) {
        redirect('products.php');
    }
    $stmt = $pdo->prepare('SELECT * FROM inventory WHERE product_id = ? AND variant_id IS NULL');
    $stmt->execute([$id]);
    foreach ($stmt->fetchAll() as $inv) {
        $inventories[$inv['branch_id']] = $inv;
    }

    $stmt = $pdo->prepare('SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order');
    $stmt->execute([$id]);
    $images = $stmt->fetchAll();

    $stmt = $pdo->prepare('SELECT * FROM product_variants WHERE product_id = ? ORDER BY id');
    $stmt->execute([$id]);
    $variants = $stmt->fetchAll();

    $variantInventories = [];
    if ($variants) {
        $stmt = $pdo->prepare(
            'SELECT * FROM inventory WHERE variant_id IN (' . implode(',', array_fill(0, count($variants), '?')) . ')'
        );
        $stmt->execute(array_map('intval', array_column($variants, 'id')));
        foreach ($stmt->fetchAll() as $inv) {
            $variantInventories[$inv['variant_id']][$inv['branch_id']] = $inv;
        }
    }

    if ($product['product_type'] === 'COMBO') {
        $stmt = $pdo->prepare(
            'SELECT ci.*, p.name AS product_name, p.sku AS product_sku
             FROM combo_items ci JOIN products p ON p.id = ci.component_product_id
             WHERE ci.combo_product_id = ?'
        );
        $stmt->execute([$id]);
        $comboItems = $stmt->fetchAll();
        $allProducts = $pdo->prepare("SELECT id, sku, name FROM products WHERE id != ? AND product_type != 'COMBO' AND tenant_id = ? ORDER BY name");
        $allProducts->execute([$id, $tenantId]);
        $allProducts = $allProducts->fetchAll();
    }

    $stmt = $pdo->prepare('SELECT * FROM product_prices WHERE product_id = ? AND variant_id IS NULL');
    $stmt->execute([$id]);
    foreach ($stmt->fetchAll() as $pp) {
        $productPrices[$pp['price_list_id']] = $pp;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $sku = post('sku');
    $barcode = post('barcode') ?: null;
    $name = post('name');
    $unit = post('unit') ?: null;
    $packUnit = post('pack_unit') ?: null;
    // pack_size < 1 khong co nghia (1 don vi lon phai >= 1 don vi le) - ep ve 1 (= khong quy doi)
    // thay vi luu gia tri sai roi lam gay cong thuc chia sau nay.
    $packSize = max(1.0, postFloat('pack_size') ?: 1.0);
    if (!$packUnit) {
        $packSize = 1.0; // khong khai bao ten don vi lon thi he so quy doi vo nghia, ep ve 1
    }
    $costPrice = postFloat('cost_price');
    $sellPrice = postFloat('sell_price');
    $isActive = isset($_POST['is_active']) ? 1 : 0;
    $categoryId = (int) ($_POST['category_id'] ?? 0) ?: null;
    $brandId = (int) ($_POST['brand_id'] ?? 0) ?: null;
    $tags = post('tags') ?: null;
    $productType = in_array($_POST['product_type'] ?? '', ['PRODUCT', 'SERVICE', 'COMBO'], true) ? $_POST['product_type'] : 'PRODUCT';
    $weightGrams = postInt('weight_grams');
    $taxRateId = (int) ($_POST['tax_rate_id'] ?? 0) ?: null;
    $hasWarranty = isset($_POST['has_warranty']) ? 1 : 0;
    $warrantyPolicyId = (int) ($_POST['warranty_policy_id'] ?? 0) ?: null;

    // Ma SKU khong bat buoc: chu cua hang nho thuong khong co san ma cho tung mat hang, bat ho
    // tu nghi ra ma duy nhat cho hang tram san pham la rao can lon ngay o san pham dau tien.
    if ($id === 0 && $sku === '') {
        $sku = genCode('SP');
    }

    if ($name === '') {
        $error = 'Vui lòng nhập Tên sản phẩm';
    } else {
        // Chỉ cho phép gán category/brand/tax_rate/warranty_policy thuộc đúng tenant hiện tại -
        // tránh gắn nhầm/cố ý gắn sản phẩm sang danh mục của tenant khác qua request thủ công.
        if ($categoryId && !in_array($categoryId, array_map('intval', array_column($categories, 'id')), true)) $categoryId = null;
        if ($brandId && !in_array($brandId, array_map('intval', array_column($brands, 'id')), true)) $brandId = null;
        if ($taxRateId && !in_array($taxRateId, array_map('intval', array_column($taxRates, 'id')), true)) $taxRateId = null;
        if ($warrantyPolicyId && !in_array($warrantyPolicyId, array_map('intval', array_column($warrantyPolicies, 'id')), true)) $warrantyPolicyId = null;

        try {
            if ($id) {
                $pdo->prepare(
                    'UPDATE products SET name=?, barcode=?, unit=?, pack_unit=?, pack_size=?, cost_price=?, sell_price=?, is_active=?, category_id=?, brand_id=?, tags=?, product_type=?, weight_grams=?, tax_rate_id=?, has_warranty=?, warranty_policy_id=? WHERE id=? AND tenant_id=?'
                )->execute([$name, $barcode, $unit, $packUnit, $packSize, $costPrice, $sellPrice, $isActive, $categoryId, $brandId, $tags, $productType, $weightGrams, $taxRateId, $hasWarranty, $warrantyPolicyId, $id, $tenantId]);
                capNhatGiaVonCombo($pdo, $id);
                $doiGia = [['giá bán', (float) $product['sell_price'], $sellPrice]];
                if ($productType !== 'COMBO') {   // gia von combo tu tinh theo thanh phan
                    $doiGia[] = ['giá vốn', (float) $product['cost_price'], $costPrice];
                    if (round((float) $product['cost_price']) !== round($costPrice)) {
                        $pdo->prepare('INSERT INTO price_adjustments (product_id, variant_id, old_cost_price, new_cost_price, reason, created_by_id) VALUES (?,NULL,?,?,?,?)')
                            ->execute([$id, $product['cost_price'], $costPrice, 'Sửa ở trang sản phẩm', $currentUser['id']]);
                    }
                }

                foreach ($_POST['price_list_id'] ?? [] as $plId => $price) {
                    $plId = (int) $plId;
                    if (!in_array($plId, array_map('intval', array_column($priceLists, 'id')), true)) {
                        continue;
                    }
                    $price = $price === '' ? null : max(0.0, (float) $price);
                    $doiGia[] = ['bảng giá ' . $tenBangGia[$plId], isset($productPrices[$plId]) ? (float) $productPrices[$plId]['price'] : null, $price];
                    if ($price === null) {
                        $pdo->prepare('DELETE FROM product_prices WHERE product_id = ? AND price_list_id = ? AND variant_id IS NULL')->execute([$id, $plId]);
                    } else {
                        $check = $pdo->prepare('SELECT id FROM product_prices WHERE product_id = ? AND price_list_id = ? AND variant_id IS NULL');
                        $check->execute([$id, $plId]);
                        $existing = $check->fetch();
                        if ($existing) {
                            $pdo->prepare('UPDATE product_prices SET price = ? WHERE id = ?')->execute([$price, $existing['id']]);
                        } else {
                            $pdo->prepare('INSERT INTO product_prices (product_id, price_list_id, price) VALUES (?,?,?)')->execute([$id, $plId, $price]);
                        }
                    }
                }
                ghiDoiGia($product['sku'] . ' ' . $name, $doiGia, (int) $product['is_active'] === $isActive ? '' : ($isActive ? 'bán lại' : 'ngừng bán'));
            } else {
                $check = $pdo->prepare('SELECT id FROM products WHERE sku = ? AND tenant_id = ?');
                $check->execute([$sku, $tenantId]);
                if ($check->fetch()) {
                    throw new RuntimeException('Mã SKU đã tồn tại, vui lòng chọn mã khác');
                }
                $pdo->beginTransaction();
                $pdo->prepare(
                    'INSERT INTO products (sku, barcode, name, unit, pack_unit, pack_size, cost_price, sell_price, category_id, brand_id, tags, product_type, weight_grams, tax_rate_id, has_warranty, warranty_policy_id, tenant_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
                )->execute([$sku, $barcode, $name, $unit, $packUnit, $packSize, $costPrice, $sellPrice, $categoryId, $brandId, $tags, $productType, $weightGrams, $taxRateId, $hasWarranty, $warrantyPolicyId, $tenantId]);
                $id = (int) $pdo->lastInsertId();

                if ($productType === 'PRODUCT') {
                    $initialQty = postQty('initial_qty');
                    $minStock = postInt('min_stock');
                    if ($targetBranchId = chiNhanhTonDau($currentUser)) {
                        $pdo->prepare('INSERT INTO inventory (branch_id, product_id, quantity, min_stock) VALUES (?,?,?,?)')
                            ->execute([$targetBranchId, $id, $initialQty, $minStock]);
                    }
                }
                $pdo->commit();
            }
            redirect('product_form.php?id=' . $id . '&saved=1');
        } catch (RuntimeException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = loiDeHieu($ex);
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = 'Không lưu được sản phẩm (có thể mã SKU/mã vạch bị trùng), vui lòng kiểm tra lại.';
        }
    }
}

if (isset($_GET['saved'])) {
    $success = 'Đã lưu thành công';
}
$variantError = $_GET['variant_error'] ?? null;
$bienTheBan = array_filter($variants, static fn(array $v): bool => (bool) $v['is_active']);
$btNhap = ($_SESSION['bien_the_nhap_do']['id'] ?? 0) === $id && $id ? $_SESSION['bien_the_nhap_do'] : [];
unset($_SESSION['bien_the_nhap_do']);

$cnNhieu = tenChiNhanhNeuNhieu();
$cnTonDau = $cnNhieu ? ' tại ' . e($cnNhieu[chiNhanhTonDau($currentUser)] ?? '') : '';

// Bien lai gop trung binh cua cua hang (de goi y gia ban khi nhap gia von)
$avgMarginStmt = $pdo->prepare("SELECT AVG((sell_price - cost_price) / sell_price) FROM products WHERE tenant_id = ? AND is_active = 1 AND product_type = 'PRODUCT' AND cost_price > 0 AND sell_price > cost_price");
$avgMarginStmt->execute([currentTenantId()]);
$avgMargin = (float) $avgMarginStmt->fetchColumn();
if ($avgMargin < 0.05 || $avgMargin > 0.8) {
    $avgMargin = 0.25;   // chua du du lieu: mac dinh 25%
}
require_once __DIR__ . '/inc_header.php';
?>

<a href="products.php" class="muted" style="font-size:14px;">← Danh sách sản phẩm</a>
<div style="display:flex;align-items:center;justify-content:space-between;margin:8px 0 24px;">
  <h1 style="font-size:24px;font-weight:600;margin:0;">
    <?= $product ? e($product['name']) : 'Thêm sản phẩm' ?>
  </h1>
  <?php if ($product): ?>
    <form method="post" action="product_copy.php" style="display:inline;">
      <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
      <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
      <button type="submit" class="btn btn-secondary">Sao chép sản phẩm</button>
    </form>
  <?php endif; ?>
</div>

<?php if (!empty($success)): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>
<?php if ($error || !empty($_GET['err'])): ?><div class="alert alert-error"><?= e($error ?: $_GET['err']) ?></div><?php endif; ?>
<?php if (!empty($_GET['loi_anh'])): ?><div class="alert alert-error">Ảnh chưa được thêm: <?= e((string) $_GET['loi_anh']) ?></div><?php endif; ?>

<?php if ($product): ?>
<div class="card" style="max-width:640px;margin-bottom:16px;">
  <h2 style="font-size:14px;font-weight:600;margin:0 0 12px;">Hình ảnh sản phẩm</h2>
  <div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:12px;">
    <?php foreach ($images as $img): ?>
      <div style="position:relative;width:90px;">
        <img src="uploads/products/<?= e($img['filename']) ?>" alt="" style="width:90px;height:90px;object-fit:cover;border-radius:6px;border:1px solid #e2e8f0;">
        <form method="post" action="product_image_delete.php" style="position:absolute;top:2px;right:2px;" onsubmit="return confirm('Xóa ảnh này?')">
          <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
          <input type="hidden" name="image_id" value="<?= (int) $img['id'] ?>">
          <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
          <button type="submit" title="Xóa ảnh này" aria-label="Xóa ảnh này" style="background:#dc2626;color:#fff;border:none;border-radius:50%;width:28px;height:28px;font-size:16px;cursor:pointer;line-height:1;padding:0;">×</button>
        </form>
      </div>
    <?php endforeach; ?>
    <?php if (!$images): ?><p class="muted" style="font-size:13px;margin:0;">Chưa có ảnh nào.</p><?php endif; ?>
  </div>
  <form method="post" action="product_image_upload.php" enctype="multipart/form-data" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
    <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
    <input type="file" name="image" accept="image/jpeg,image/png,image/webp" aria-label="Chọn ảnh sản phẩm" required style="max-width:100%;">
    <button type="submit" class="btn btn-secondary">Tải ảnh lên</button>
  </form>
</div>
<?php endif; ?>

<div class="card" style="max-width:640px;">
  <form method="post">
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">

    <div class="field">
      <label for="f-name">Tên sản phẩm *</label>
      <input id="f-name" class="input" name="name" required placeholder="vd: Nước ngọt Coca 330ml" value="<?= e($product['name'] ?? '') ?>">
    </div>

    <div class="grid-2">
      <div class="field">
        <label for="f-sku">Mã SKU <span class="muted" style="font-weight:400;">(để trống sẽ tự sinh)</span></label>
        <?php if ($product): ?>
          <input class="input" id="f-sku" value="<?= e($product['sku']) ?>" disabled>
        <?php else: ?>
          <input class="input" id="f-sku" name="sku" placeholder="Bỏ trống để hệ thống tự tạo mã">
        <?php endif; ?>
      </div>
      <div class="field">
        <label for="f-barcode">Mã barcode</label>
        <input id="f-barcode" class="input" name="barcode" value="<?= e($product['barcode'] ?? '') ?>">
      </div>
    </div>

    <div class="grid-2">
      <div class="field">
        <label for="f-unit">Đơn vị tính (đơn vị lẻ, dùng khi bán)</label>
        <input id="f-unit" class="input" name="unit" value="<?= e($product['unit'] ?? '') ?>" placeholder="vd: lon, cái, chai">
      </div>
      <div></div>
    </div>

    <div class="grid-2">
      <div class="field">
        <label for="f-pack-unit">Đơn vị lớn (tùy chọn - dùng khi nhập hàng)</label>
        <input id="f-pack-unit" class="input" name="pack_unit" value="<?= e($product['pack_unit'] ?? '') ?>" placeholder="vd: Thùng, Lốc">
        <p class="muted" style="font-size:12px;margin:4px 0 0;">
          Để trống nếu chỉ nhập/bán theo 1 đơn vị. Khai báo để nhập hàng theo Thùng/Lốc mà không
          phải tự nhân chia ra đơn vị lẻ.
        </p>
      </div>
      <div class="field">
        <label for="f-pack-size">1 <?= e($product['pack_unit'] ?? 'đơn vị lớn') ?> = ? <?= e($product['unit'] ?? 'đơn vị lẻ') ?></label>
        <input id="f-pack-size" class="input" type="number" min="1" step="1" name="pack_size" value="<?= fmtQty($product['pack_size'] ?? 1) ?>">
      </div>
    </div>

    <div class="grid-2">
      <div class="field">
        <label for="f-product-type">Loại sản phẩm</label>
        <select id="f-product-type" class="input" name="product_type">
          <?php $pt = $product['product_type'] ?? 'PRODUCT'; ?>
          <option value="PRODUCT" <?= $pt === 'PRODUCT' ? 'selected' : '' ?>>Hàng hóa</option>
          <option value="SERVICE" <?= $pt === 'SERVICE' ? 'selected' : '' ?>>Dịch vụ (không quản lý tồn kho)</option>
          <option value="COMBO" <?= $pt === 'COMBO' ? 'selected' : '' ?>>Combo (gồm nhiều sản phẩm khác)</option>
        </select>
      </div>
      <div></div>
    </div>

    <div class="grid-2">
      <div class="field">
        <label for="f-category">Danh mục (<a href="categories.php" class="muted">quản lý</a>)</label>
        <div style="display:flex;gap:6px;"><select id="f-category" class="input" style="flex:1;min-width:0;" name="category_id">
          <option value="">— Không chọn —</option>
          <?php foreach ($categories as $c): ?>
            <option value="<?= (int) $c['id'] ?>" <?= ($product['category_id'] ?? null) == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <?= nutThemNhanhDanhMuc('f-category', 'category', 'danh mục') ?></div>
      </div>
      <div class="field">
        <label for="f-brand">Nhãn hiệu (<a href="brands.php" class="muted">quản lý</a>)</label>
        <div style="display:flex;gap:6px;"><select id="f-brand" class="input" style="flex:1;min-width:0;" name="brand_id">
          <option value="">— Không chọn —</option>
          <?php foreach ($brands as $b): ?>
            <option value="<?= (int) $b['id'] ?>" <?= ($product['brand_id'] ?? null) == $b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <?= nutThemNhanhDanhMuc('f-brand', 'brand', 'nhãn hiệu') ?></div>
      </div>
    </div>

    <div class="grid-2">
      <div class="field">
        <label for="f-cost-price">Giá vốn</label>
        <?php $vonCombo = $comboItems ? giaVonCombo($pdo, (int) $product['id']) : null; ?>
        <input id="f-cost-price" class="input" type="number" min="0" name="cost_price" value="<?= fmtQty($vonCombo ?? $product['cost_price'] ?? 0) ?>"<?= $vonCombo !== null ? ' readonly' : '' ?>>
        <?php if ($vonCombo !== null): ?><div class="muted" style="font-size:12px;margin-top:3px;">Tự cộng từ giá vốn các sản phẩm thành phần bên dưới.</div><?php endif; ?>
      </div>
      <div class="field">
        <label for="f-sell-price">Giá bán</label>
        <input id="f-sell-price" class="input" type="number" min="0" name="sell_price" value="<?= fmtQty($product['sell_price'] ?? 0) ?>">
        <div id="price-hint" style="font-size:12px;margin-top:3px;"></div>
      </div>
    </div>

    <div class="grid-2">
      <div class="field">
        <label for="f-weight">Khối lượng (gram)</label>
        <input id="f-weight" class="input" type="number" min="0" name="weight_grams" value="<?= e((string) ($product['weight_grams'] ?? '0')) ?>">
      </div>
      <div class="field">
        <label for="f-tax-rate">Thuế suất (<a href="tax_rates.php" class="muted">quản lý</a>)</label>
        <select id="f-tax-rate" class="input" name="tax_rate_id">
          <option value="">— Không áp dụng —</option>
          <?php foreach ($taxRates as $t): ?>
            <option value="<?= (int) $t['id'] ?>" <?= ($product['tax_rate_id'] ?? null) == $t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?> (<?= soVn((float) $t['rate_percent'], 1) ?>%)</option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="field">
      <label style="font-weight:400;"><input type="checkbox" name="has_warranty" <?= !empty($product['has_warranty']) ? 'checked' : '' ?>> Áp dụng bảo hành cho sản phẩm này</label>
    </div>

    <div class="field">
      <label for="f-warranty-policy">Chính sách bảo hành mặc định (khi bán sẽ tự tạo phiếu bảo hành theo chính sách này)</label>
      <select id="f-warranty-policy" class="input" name="warranty_policy_id">
        <option value="">— Mặc định 12 tháng —</option>
        <?php foreach ($warrantyPolicies as $wp): ?>
          <option value="<?= (int) $wp['id'] ?>" <?= ($product['warranty_policy_id'] ?? null) == $wp['id'] ? 'selected' : '' ?>><?= e($wp['name']) ?> (<?= (int) $wp['duration_months'] ?> tháng)</option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="field">
      <label for="f-tags">Tags (cách nhau bằng dấu phẩy)</label>
      <input id="f-tags" class="input" name="tags" value="<?= e($product['tags'] ?? '') ?>" placeholder="vd: ban chay, moi ve">
    </div>

    <?php if ($product && $priceLists): ?>
    <div class="field">
      <label for="f-pl-<?= (int) $priceLists[0]['id'] ?>">Giá riêng theo bảng giá (<a href="price_lists.php" class="muted">quản lý</a>)</label>
      <?php foreach ($priceLists as $pl): ?>
        <div style="display:flex;align-items:center;gap:8px;margin-bottom:6px;">
          <label class="muted" for="f-pl-<?= (int) $pl['id'] ?>" style="font-size:13px;width:160px;margin-bottom:0;"><?= e($pl['name']) ?></label>
          <input class="input" id="f-pl-<?= (int) $pl['id'] ?>" type="number" min="0" step="1000" name="price_list_id[<?= (int) $pl['id'] ?>]"
                 value="<?= e((string) ($productPrices[$pl['id']]['price'] ?? '')) ?>"
                 placeholder="để trống = dùng giá mặc định" style="max-width:220px;">
        </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if (!$product): ?>
      <div class="grid-2">
        <div class="field">
          <label for="f-initial-qty">Tồn kho ban đầu<?= $cnTonDau ?></label>
          <input id="f-initial-qty" class="input" type="number" min="0" step="0.001" name="initial_qty" value="0">
        </div>
        <div class="field">
          <label for="f-min-stock">Định mức tối thiểu</label>
          <input id="f-min-stock" class="input" type="number" min="0" name="min_stock" value="0">
        </div>
      </div>
    <?php else: ?>
      <div class="field">
        <label><input type="checkbox" name="is_active" <?= $product['is_active'] ? 'checked' : '' ?>> Đang bán</label>
      </div>
    <?php endif; ?>

    <button type="submit" class="btn">Lưu sản phẩm</button>
  </form>
</div>

<?php if ($product && !$bienTheBan && $product['product_type'] === 'PRODUCT'): ?>
<h2 style="font-size:18px;font-weight:600;margin:32px 0 4px;">Tồn kho theo chi nhánh</h2>
<p class="muted" style="font-size:13px;margin:0 0 12px;">Mua thêm hàng thì lập <a href="stock_receipt_form.php">phiếu nhập</a>. Sửa số tồn ở đây sẽ tự lập phiếu kiểm hàng cho phần chênh lệch.</p>
<div class="card" style="max-width:640px;padding:0;">
  <?php foreach ($branches as $b): ?>
    <?php $inv = $inventories[$b['id']] ?? ['quantity' => 0, 'min_stock' => 0, 'max_stock' => null, 'storage_location' => '']; ?>
    <?php if ($cnSuaTon && (int) $b['id'] !== $cnSuaTon): ?>
      <div style="display:flex;gap:10px;padding:12px 16px;border-top:1px solid #f1f5f9;font-size:14px;"><span style="flex:1;font-weight:500;"><?= e($b['name']) ?></span><span class="muted">SL: <?= fmtQty($inv['quantity']) ?></span></div>
    <?php continue; endif; ?>
    <form method="post" action="inventory_save.php" style="display:flex;align-items:center;gap:10px;padding:12px 16px;border-top:1px solid #f1f5f9;flex-wrap:wrap;">
      <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
      <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
      <input type="hidden" name="branch_id" value="<?= (int) $b['id'] ?>">
      <input type="hidden" name="redirect" value="product_form.php?id=<?= (int) $product['id'] ?>">
      <div style="flex:1;font-size:14px;font-weight:500;min-width:120px;">
        <?= e($b['name']) ?>
        <?php if ((int) $inv['min_stock'] > 0 && (float) $inv['quantity'] <= (int) $inv['min_stock']): ?>
          <span class="badge badge-red">Dưới định mức</span>
        <?php endif; ?>
      </div>
      <label class="muted" style="font-size:12px;">SL:
        <input type="number" min="0" step="0.001" name="quantity" value="<?= fmtQty($inv['quantity']) ?>" style="width:70px;padding:4px 8px;border:1px solid #cbd5e1;border-radius:6px;">
      </label>
      <label class="muted" style="font-size:12px;">Tối thiểu:
        <input type="number" min="0" name="min_stock" value="<?= (int) $inv['min_stock'] ?>" style="width:70px;padding:4px 8px;border:1px solid #cbd5e1;border-radius:6px;">
      </label>
      <label class="muted" style="font-size:12px;">Tối đa:
        <input type="number" min="0" name="max_stock" value="<?= e($inv['max_stock'] !== null ? (string) $inv['max_stock'] : '') ?>" style="width:70px;padding:4px 8px;border:1px solid #cbd5e1;border-radius:6px;">
      </label>
      <label class="muted" style="font-size:12px;">Vị trí kho:
        <input type="text" name="storage_location" value="<?= e($inv['storage_location'] ?? '') ?>" placeholder="vd: A1-K2" style="width:80px;padding:4px 8px;border:1px solid #cbd5e1;border-radius:6px;">
      </label>
      <button type="submit" class="btn btn-secondary" style="padding:6px 12px;font-size:12px;">Cập nhật</button>
    </form>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($product && $product['product_type'] === 'PRODUCT'): ?>
<h2 id="bien-the" style="font-size:18px;font-weight:600;margin:32px 0 12px;">Biến thể sản phẩm (màu/size)</h2>
<?php if ($variantError): ?><div class="alert alert-error" style="max-width:640px;"><?= e($variantError) ?></div><?php endif; ?>

<?php if ($variants): ?>
  <div class="muted" style="max-width:640px;margin-bottom:12px;font-size:13px;">
    <?= $bienTheBan ? 'Sản phẩm này bán theo biến thể — mỗi biến thể có giá và tồn kho riêng theo từng chi nhánh.' : 'Các biến thể đều đã ẩn nên sản phẩm này đang bán như hàng không có biến thể.' ?>
  </div>
  <?php foreach ($bienTheBan ? $branches : [] as $b): $chung = (float) ($inventories[$b['id']]['quantity'] ?? 0); if ($chung <= 0 || ($cnSuaTon && (int) $b['id'] !== $cnSuaTon)) continue; ?>
    <form method="post" action="variant_update.php" class="card" style="max-width:640px;margin-bottom:12px;border-color:#f59e0b;background:#fffbeb;">
      <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="split">
      <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>"><input type="hidden" name="branch_id" value="<?= (int) $b['id'] ?>">
      <div style="font-size:14px;margin-bottom:10px;"><b><?= e($b['name']) ?></b> còn <b><?= fmtQty($chung) ?> <?= e($product['unit']) ?></b> chưa chia theo biến thể nên chưa bán được. Chọn biến thể nhận số hàng này:</div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
        <input class="input" type="number" name="quantity" min="0.001" max="<?= fmtQty($chung) ?>" step="0.001" value="<?= fmtQty($chung) ?>" required style="width:110px;" aria-label="Số lượng chuyển">
        <select class="input" name="variant_id" required style="width:auto;min-width:160px;flex:1;" aria-label="Biến thể nhận hàng"><option value="">— Biến thể —</option><?php foreach ($bienTheBan as $v): ?><option value="<?= (int) $v['id'] ?>"><?= e($v['name']) ?></option><?php endforeach; ?></select>
        <button type="submit" class="btn">Chuyển</button>
      </div>
    </form>
  <?php endforeach; ?>
  <?php foreach ($variants as $v): ?>
    <div class="card" style="max-width:640px;margin-bottom:12px;">
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:8px;">
        <div>
          <b><?= e($v['name']) ?></b>
          <span class="muted" style="font-family:monospace;font-size:12px;"> (<?= e($v['sku']) ?>)</span>
          <?php if (!$v['is_active']): ?><span class="badge badge-gray">Đã ẩn</span><?php endif; ?>
        </div>
        <div style="display:flex;align-items:center;gap:12px;">
          <span class="muted" style="font-size:13px;white-space:nowrap;">Giá vốn: <?= money($v['cost_price']) ?></span>
          <?php if ($v['is_active']): ?>
            <?php $conTon = array_sum(array_column($variantInventories[$v['id']] ?? [], 'quantity')); ?>
            <form method="post" action="variant_delete.php" onsubmit="return confirm('<?= abs($conTon) > 0.0005 ? 'Biến thể này còn tồn ' . fmtQty($conTon) . '. Ẩn đi thì không bán được số hàng đó nữa (vẫn nằm trong giá trị tồn kho). Vẫn ẩn?' : 'Bỏ biến thể này? Biến thể đã có mua bán thì được ẩn đi, có thể bán lại sau.' ?>');">
              <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
              <input type="hidden" name="variant_id" value="<?= (int) $v['id'] ?>">
              <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
              <button type="submit" class="btn btn-danger" style="padding:4px 10px;font-size:12px;">Xóa</button>
            </form>
          <?php else: ?>
            <form method="post" action="variant_update.php">
              <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="show">
              <input type="hidden" name="variant_id" value="<?= (int) $v['id'] ?>"><input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
              <button type="submit" class="btn btn-secondary" style="padding:4px 10px;font-size:12px;white-space:nowrap;">Bán lại</button>
            </form>
          <?php endif; ?>
        </div>
      </div>
      <form method="post" action="variant_update.php" style="display:flex;align-items:end;gap:10px;flex-wrap:wrap;margin-bottom:8px;">
        <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
        <input type="hidden" name="variant_id" value="<?= (int) $v['id'] ?>">
        <label class="muted" style="font-size:12px;">Tên<br>
          <input type="text" name="name" required maxlength="255" value="<?= e($v['name']) ?>" style="width:140px;padding:4px 8px;border:1px solid #cbd5e1;border-radius:6px;">
        </label>
        <label class="muted" style="font-size:12px;">Giá bán<br>
          <input type="number" min="0" name="sell_price" required value="<?= (int) round((float) $v['sell_price']) ?>" style="width:110px;padding:4px 8px;border:1px solid #cbd5e1;border-radius:6px;">
        </label>
        <label class="muted" style="font-size:12px;">Mã vạch riêng<br>
          <input type="text" name="barcode" value="<?= e($v['barcode'] ?? '') ?>" placeholder="quét hoặc nhập" style="width:150px;padding:4px 8px;border:1px solid #cbd5e1;border-radius:6px;">
        </label>
        <button type="submit" class="btn btn-secondary" style="padding:6px 12px;font-size:12px;">Lưu</button>
      </form>
      <?php foreach ($branches as $b): ?>
        <?php $inv = $variantInventories[$v['id']][$b['id']] ?? ['quantity' => 0, 'min_stock' => 0]; ?>
        <?php if ($cnSuaTon && (int) $b['id'] !== $cnSuaTon): ?>
          <div style="display:flex;gap:12px;padding:8px 0;border-top:1px solid #f1f5f9;font-size:13px;"><span style="flex:1;"><?= e($b['name']) ?></span><span class="muted">SL: <?= fmtQty($inv['quantity']) ?></span></div>
        <?php continue; endif; ?>
        <form method="post" action="inventory_save.php" style="display:flex;align-items:center;gap:12px;padding:8px 0;border-top:1px solid #f1f5f9;">
          <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
          <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
          <input type="hidden" name="variant_id" value="<?= (int) $v['id'] ?>">
          <input type="hidden" name="branch_id" value="<?= (int) $b['id'] ?>">
          <input type="hidden" name="redirect" value="product_form.php?id=<?= (int) $product['id'] ?>">
          <div style="flex:1;font-size:13px;">
            <?= e($b['name']) ?>
            <?php if ((int) $inv['min_stock'] > 0 && (float) $inv['quantity'] <= (int) $inv['min_stock']): ?>
              <span class="badge badge-red">Dưới định mức</span>
            <?php endif; ?>
          </div>
          <label class="muted" style="font-size:12px;">SL:
            <input type="number" min="0" step="0.001" name="quantity" value="<?= fmtQty($inv['quantity']) ?>" style="width:70px;padding:4px 8px;border:1px solid #cbd5e1;border-radius:6px;">
          </label>
          <label class="muted" style="font-size:12px;">Định mức:
            <input type="number" min="0" name="min_stock" value="<?= (int) $inv['min_stock'] ?>" style="width:70px;padding:4px 8px;border:1px solid #cbd5e1;border-radius:6px;">
          </label>
          <button type="submit" class="btn btn-secondary" style="padding:4px 10px;font-size:12px;">Cập nhật</button>
        </form>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>
<?php endif; ?>

<div class="card" style="max-width:640px;">
  <h3 style="font-size:14px;font-weight:600;margin:0 0 12px;">Thêm biến thể mới</h3>
  <form method="post" action="variant_save.php">
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
    <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
    <div class="grid-2">
      <div class="field"><label for="v-sku">Mã SKU biến thể *</label><input id="v-sku" class="input" name="sku" required value="<?= e($btNhap['sku'] ?? '') ?>" placeholder="vd: <?= e($product['sku']) ?>-DO-L"></div>
      <div class="field"><label for="v-name">Tên biến thể *</label><input id="v-name" class="input" name="name" required value="<?= e($btNhap['name'] ?? '') ?>" placeholder="vd: Đỏ - L"></div>
    </div>
    <div class="field"><label for="v-barcode">Mã barcode riêng (nếu khác SKU)</label><input id="v-barcode" class="input" name="barcode" value="<?= e($btNhap['barcode'] ?? '') ?>" placeholder="quét/nhập mã vạch in trên sản phẩm"></div>
    <div class="grid-2">
      <div class="field"><label for="v-cost-price">Giá vốn</label><input id="v-cost-price" class="input" type="number" min="0" name="cost_price" value="<?= (int) round($btNhap['cost_price'] ?? $product['cost_price']) ?>"></div>
      <div class="field"><label for="v-sell-price">Giá bán</label><input id="v-sell-price" class="input" type="number" min="0" name="sell_price" value="<?= (int) round($btNhap['sell_price'] ?? $product['sell_price']) ?>"></div>
    </div>
    <div class="field"><label for="v-initial-qty">Tồn kho ban đầu<?= $cnTonDau ?></label><input id="v-initial-qty" class="input" type="number" min="0" step="0.001" name="initial_qty" value="<?= fmtQty($btNhap['initial_qty'] ?? 0) ?>" style="max-width:200px;"><?php if (!$bienTheBan && array_sum(array_column($inventories, 'quantity')) > 0): ?><div class="muted" style="font-size:12px;margin-top:4px;">Chỉ nhập hàng chưa tính trong số tồn hiện có. Số đang tồn sẽ được hỏi chia cho biến thể nào ngay sau khi thêm.</div><?php endif; ?></div>
    <button type="submit" class="btn">Thêm biến thể</button>
  </form>
</div>
<?php endif; ?>

<?php if ($product && $product['product_type'] === 'COMBO'): ?>
<h2 style="font-size:18px;font-weight:600;margin:32px 0 12px;">Thành phần Combo</h2>
<div class="card" style="max-width:640px;padding:0;margin-bottom:16px;">
  <?php if (!$comboItems): ?>
    <div class="muted" style="padding:16px;font-size:13px;">Chưa có sản phẩm thành phần nào.</div>
  <?php endif; ?>
  <?php foreach ($comboItems as $ci): ?>
    <form method="post" action="combo_item_delete.php" style="display:flex;justify-content:space-between;align-items:center;padding:10px 16px;border-top:1px solid #f1f5f9;" onsubmit="return confirm('Xóa thành phần này khỏi combo?')">
      <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
      <input type="hidden" name="combo_item_id" value="<?= (int) $ci['id'] ?>">
      <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
      <div style="font-size:14px;">
        <?= e($ci['product_name']) ?>
        <span class="muted" style="font-family:monospace;font-size:12px;"> (<?= e($ci['product_sku']) ?>)</span>
        <span class="muted"> × <?= fmtQty($ci['quantity']) ?></span>
      </div>
      <button type="submit" class="btn btn-danger" style="padding:4px 10px;font-size:12px;">Xóa</button>
    </form>
  <?php endforeach; ?>
</div>
<div class="card" style="max-width:640px;">
  <h3 style="font-size:14px;font-weight:600;margin:0 0 12px;">Thêm sản phẩm vào combo</h3>
  <form method="post" action="combo_item_save.php" style="display:flex;gap:8px;align-items:end;">
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
    <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
    <div class="field" style="flex:1;margin:0;">
      <label for="c-component">Sản phẩm</label>
      <select class="input" id="c-component" name="component_product_id" required>
        <?php foreach ($allProducts as $ap): ?>
          <option value="<?= (int) $ap['id'] ?>"><?= e($ap['name']) ?> (<?= e($ap['sku']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field" style="margin:0;">
      <label for="c-quantity">Số lượng</label>
      <input class="input" id="c-quantity" type="number" min="0.001" step="0.001" name="quantity" value="1" style="width:90px;">
    </div>
    <button type="submit" class="btn">Thêm</button>
  </form>
</div>
<?php endif; ?>

<script>
// Goi y gia ban thong minh: dua tren bien lai gop trung binh cua cua hang
(function () {
  const AVG = <?= json_encode(round($avgMargin, 4)) ?>;
  const cost = document.getElementById('f-cost-price'), sell = document.getElementById('f-sell-price'), hint = document.getElementById('price-hint');
  if (!cost || !sell || !hint) return;
  const fmt = n => Math.round(n).toLocaleString('vi-VN');
  function update() {
    const c = parseFloat(cost.value) || 0, s = parseFloat(sell.value) || 0;
    hint.innerHTML = '';
    if (c <= 0) return;
    const goiY = Math.ceil(c / (1 - AVG) / 500) * 500;
    if (s > 0 && s < c) {
      hint.innerHTML = '<span style="color:#dc2626;">⚠ Giá bán thấp hơn giá vốn — bán mỗi cái là lỗ.</span> ';
    } else if (s > 0 && (s - c) / s < AVG / 2) {
      hint.innerHTML = '<span style="color:#d97706;">Biên lãi ' + Math.round((s - c) / s * 100) + '% thấp hơn nhiều so với trung bình cửa hàng (' + Math.round(AVG * 100) + '%).</span> ';
    } else if (s > 0) { return; }
    hint.innerHTML += '<span class="muted">Gợi ý giá bán ~' + fmt(goiY) + 'đ (biên ' + Math.round(AVG * 100) + '%).</span> <a href="#" id="use-price" style="font-size:12px;">Dùng giá này</a>';
    const a = document.getElementById('use-price');
    if (a) a.addEventListener('click', e => { e.preventDefault(); sell.value = goiY; update(); });
  }
  cost.addEventListener('input', update); sell.addEventListener('input', update); update();
})();
</script>

<?php require_once __DIR__ . '/inc_footer.php'; ?>
