<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
requireLogin();

$pdo = db();
$tenantId = currentTenantId();
$id = (int) ($_GET['id'] ?? 0);
$customer = null;
$error = null;

if ($id) {
    $stmt = $pdo->prepare('SELECT * FROM customers WHERE id = ? AND tenant_id = ?');
    $stmt->execute([$id, $tenantId]);
    $customer = $stmt->fetch();
    if (!$customer) redirect('customers.php');
}

$groupsStmt = $pdo->prepare('SELECT * FROM customer_groups WHERE tenant_id = ? ORDER BY name');
$groupsStmt->execute([$tenantId]);
$groups = $groupsStmt->fetchAll();
// Nhom co bang gia rieng (gia si): chi quan ly va chu cua hang duoc dua khach vao hoac ra.
$nhomGiaRieng = array_map('intval', array_column(array_filter($groups, static fn($g) => $g['price_list_id']), 'id'));
$nhomCu = (int) ($customer['group_id'] ?? 0);
$khoaNhom = !isManagerTier() && in_array($nhomCu, $nhomGiaRieng, true);
$staffStmt = $pdo->prepare('SELECT id, name FROM users WHERE is_active = 1 AND tenant_id = ? ORDER BY name');
$staffStmt->execute([$tenantId]);
$staffList = $staffStmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $name = post('name');
    $phone = post('phone') ?: null;
    $address = post('address') ?: null;
    $groupId = post('group_id') ?: null;
    if ($groupId && !in_array((int) $groupId, array_map('intval', array_column($groups, 'id')), true)) {
        $groupId = null;
    }
    if ($khoaNhom) {
        $groupId = $nhomCu;
    } elseif (!isManagerTier() && in_array((int) $groupId, $nhomGiaRieng, true)) {
        $error = 'Nhóm khách này có bảng giá riêng. Vui lòng nhờ Quản lý chọn nhóm cho khách.';
    }
    $birthday = post('birthday') ?: null;
    $gender = in_array($_POST['gender'] ?? '', ['MALE', 'FEMALE', 'OTHER'], true) ? $_POST['gender'] : null;
    $email = post('email') ?: null;
    $taxCode = post('tax_code') ?: null;
    $website = post('website') ?: null;
    $description = post('description') ?: null;
    $tags = post('tags') ?: null;
    $assignedStaffId = (int) ($_POST['assigned_staff_id'] ?? 0) ?: null;
    if ($assignedStaffId && !in_array($assignedStaffId, array_map('intval', array_column($staffList, 'id')), true)) {
        $assignedStaffId = null;
    }
    $defaultPaymentMethod = in_array($_POST['default_payment_method'] ?? '', ['CASH', 'BANK_TRANSFER', 'CARD', 'QR_CODE'], true)
        ? $_POST['default_payment_method'] : null;
    $discountPercent = min(100.0, postFloat('discount_percent'));
    // Han muc chiet khau cua thu ngan ap dung ca o day: neu khong, thu ngan chi can nang chiet khau rieng cua khach
    // la vuot duoc han muc khi ban. Giu nguyen muc quan ly da dat truoc do.
    $hanMuc = (float) getSetting('cashier_discount_limit', '0');
    $mucCu = (float) ($customer['discount_percent'] ?? 0);
    if (!isManagerTier() && $hanMuc > 0 && $discountPercent > max($hanMuc, $mucCu)) {
        $error = 'Chiết khấu riêng vượt hạn mức của thu ngân (' . rtrim(rtrim(number_format($hanMuc, 1, '.', ''), '0'), '.') . '%). Vui lòng nhờ Quản lý đặt mức này.';
    }

    if ($error) {
        // giu nguyen loi han muc o tren
    } elseif ($name === '') {
        $error = 'Vui lòng nhập tên khách hàng';
    } elseif ($phone) {
        $check = $pdo->prepare('SELECT id FROM customers WHERE phone = ? AND id != ? AND tenant_id = ?');
        $check->execute([$phone, $id, $tenantId]);
        if ($check->fetch()) {
            $error = 'Số điện thoại này đã tồn tại trong hệ thống';
        }
    }

    if (!$error) {
        if ($id) {
            $pdo->prepare(
                'UPDATE customers SET name=?, phone=?, address=?, group_id=?, birthday=?, gender=?, email=?, tax_code=?, website=?, description=?, tags=?, assigned_staff_id=?, default_payment_method=?, discount_percent=? WHERE id=? AND tenant_id=?'
            )->execute([$name, $phone, $address, $groupId, $birthday, $gender, $email, $taxCode, $website, $description, $tags, $assignedStaffId, $defaultPaymentMethod, $discountPercent, $id, $tenantId]);
            redirect('customer_view.php?id=' . $id);
        } else {
            // Ma khach theo mili-giay; neu trung (2 nguoi them cung luc) thi sinh lai, khong de loi 500
            $ins = $pdo->prepare(
                'INSERT INTO customers (code, name, phone, address, group_id, birthday, gender, email, tax_code, website, description, tags, assigned_staff_id, default_payment_method, discount_percent, tenant_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            for ($lan = 0; ; $lan++) {
                $code = 'CUZN' . substr((string) (int) round(microtime(true) * 1000), -8) . ($lan ? (string) random_int(10, 99) : '');
                try {
                    $ins->execute([$code, $name, $phone, $address, $groupId, $birthday, $gender, $email, $taxCode, $website, $description, $tags, $assignedStaffId, $defaultPaymentMethod, $discountPercent, $tenantId]);
                    break;
                } catch (PDOException $ex) {
                    if ($lan >= 4 || ($ex->errorInfo[1] ?? 0) !== 1062) {
                        throw $ex;
                    }
                    usleep(2000);
                }
            }
            redirect('customer_view.php?id=' . $pdo->lastInsertId());
        }
    }
}

require_once __DIR__ . '/inc_header.php';
?>

<a href="customers.php" class="muted" style="font-size:14px;">← Danh sách khách hàng</a>
<h1 style="font-size:24px;font-weight:600;margin:8px 0 24px;">
  <?= $customer ? 'Sửa khách hàng' : 'Thêm khách hàng' ?>
</h1>

<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

<div class="card" style="max-width:640px;">
  <form method="post">
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">

    <h2 style="font-size:14px;font-weight:600;margin:0 0 12px;">Thông tin cá nhân</h2>
    <div class="field">
      <label>Tên khách hàng *</label>
      <input class="input" name="name" required value="<?= e($customer['name'] ?? '') ?>">
    </div>

    <div class="grid-2">
      <div class="field">
        <label>Số điện thoại</label>
        <input class="input" name="phone" inputmode="tel" id="f-phone" value="<?= e($customer['phone'] ?? '') ?>">
        <div id="phone-hint" style="font-size:12px;margin-top:3px;color:#b45309;"></div>
      </div>
      <div class="field">
        <label>Email</label>
        <input class="input" type="email" name="email" value="<?= e($customer['email'] ?? '') ?>">
      </div>
    </div>

    <div class="grid-2">
      <div class="field">
        <label>Ngày sinh</label>
        <input class="input" type="date" name="birthday" value="<?= e($customer['birthday'] ?? '') ?>">
      </div>
      <div class="field">
        <label>Giới tính</label>
        <select class="input" name="gender">
          <option value="">— Không chọn —</option>
          <option value="MALE" <?= ($customer['gender'] ?? '') === 'MALE' ? 'selected' : '' ?>>Nam</option>
          <option value="FEMALE" <?= ($customer['gender'] ?? '') === 'FEMALE' ? 'selected' : '' ?>>Nữ</option>
          <option value="OTHER" <?= ($customer['gender'] ?? '') === 'OTHER' ? 'selected' : '' ?>>Khác</option>
        </select>
      </div>
    </div>

    <div class="field">
      <label>Địa chỉ</label>
      <input class="input" name="address" value="<?= e($customer['address'] ?? '') ?>">
    </div>

    <div class="grid-2">
      <div class="field">
        <label>Nhóm khách hàng</label>
        <div style="display:flex;gap:6px;"><select class="input" style="flex:1;min-width:0;" id="f-group" name="group_id"<?= $khoaNhom ? ' disabled' : '' ?>>
          <option value="">— Không nhóm —</option>
          <?php foreach ($groups as $g): if (!isManagerTier() && !$khoaNhom && in_array((int) $g['id'], $nhomGiaRieng, true)) continue; ?>
            <option value="<?= (int) $g['id'] ?>" <?= ($customer['group_id'] ?? null) == $g['id'] ? 'selected' : '' ?>><?= e($g['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <?= nutThemNhanhDanhMuc('f-group', 'customer_group', 'nhóm khách hàng') ?></div>
        <?php if (!isManagerTier() && $nhomGiaRieng): ?><div class="muted" style="font-size:12px;margin-top:4px;">Nhóm có bảng giá riêng do Quản lý chọn.</div><?php endif; ?>
      </div>
      <div class="field">
        <label>Nhân viên phụ trách</label>
        <select class="input" name="assigned_staff_id">
          <option value="">— Không chọn —</option>
          <?php foreach ($staffList as $s): ?>
            <option value="<?= (int) $s['id'] ?>" <?= ($customer['assigned_staff_id'] ?? null) == $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="field">
      <label>Tags (cách nhau bằng dấu phẩy)</label>
      <input class="input" name="tags" value="<?= e($customer['tags'] ?? '') ?>">
    </div>

    <h2 style="font-size:14px;font-weight:600;margin:20px 0 12px;">Thông tin doanh nghiệp (không bắt buộc)</h2>
    <div class="grid-2">
      <div class="field"><label>Mã số thuế</label><input class="input" name="tax_code" value="<?= e($customer['tax_code'] ?? '') ?>"></div>
      <div class="field"><label>Website</label><input class="input" name="website" value="<?= e($customer['website'] ?? '') ?>"></div>
    </div>
    <div class="field">
      <label>Mô tả</label>
      <textarea class="input" name="description" rows="2"><?= e($customer['description'] ?? '') ?></textarea>
    </div>

    <h2 style="font-size:14px;font-weight:600;margin:20px 0 12px;">Thông tin gợi ý khi bán hàng</h2>
    <div class="grid-2">
      <div class="field">
        <label>Chiết khấu riêng cho khách (%)</label>
        <input class="input" type="number" min="0" max="100" step="0.1" name="discount_percent" value="<?= fmtQty($customer['discount_percent'] ?? 0) ?>">
      </div>
      <div class="field">
        <label>Hình thức thanh toán mặc định</label>
        <select class="input" name="default_payment_method">
          <option value="">— Không chọn —</option>
          <option value="CASH" <?= ($customer['default_payment_method'] ?? '') === 'CASH' ? 'selected' : '' ?>>Tiền mặt</option>
          <option value="BANK_TRANSFER" <?= ($customer['default_payment_method'] ?? '') === 'BANK_TRANSFER' ? 'selected' : '' ?>>Chuyển khoản</option>
          <option value="CARD" <?= ($customer['default_payment_method'] ?? '') === 'CARD' ? 'selected' : '' ?>>Quẹt thẻ</option>
          <option value="QR_CODE" <?= ($customer['default_payment_method'] ?? '') === 'QR_CODE' ? 'selected' : '' ?>>Quét mã QR</option>
        </select>
      </div>
    </div>

    <button type="submit" class="btn">Lưu khách hàng</button>
  </form>
</div>

<script>
// Canh bao khach trung so dien thoai (ke ca viet khac nhau: 0912..., +84912..., co dau cach)
(function () {
  const ph = document.getElementById('f-phone'), hint = document.getElementById('phone-hint');
  if (!ph || !hint) return;
  const selfId = <?= (int) ($customer['id'] ?? 0) ?>;
  ph.addEventListener('blur', () => {
    hint.textContent = '';
    if (ph.value.replace(/\D/g, '').length < 8) return;
    fetch('khach_trung.php?phone=' + encodeURIComponent(ph.value) + '&id=' + selfId).then(r => r.json()).then(d => {
      if ((d.dup || []).length) hint.textContent = '⚠ Số này đã có khách: ' + d.dup.map(x => x.name + ' (' + x.phone + ')').join(', ') + ' — kiểm tra để tránh tạo hồ sơ trùng.';
    }).catch(() => {});
  });
})();
</script>

<?php require_once __DIR__ . '/inc_footer.php'; ?>
