<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
require_once __DIR__ . '/inc_xlsx.php';
$currentUser = requireRole('ADMIN', 'MANAGER');

$pdo = db();
$tenantId = currentTenantId();
$error = null;
$result = null;
$previewRows = null;
$previewFilename = '';

const CUSTOMER_IMPORT_SPEC = [
    'name' => ['display' => 'Tên khách hàng', 'required' => true,
        'labels' => ['Tên khách hàng', 'Tên khách', 'Họ tên', 'Tên', 'name']],
    'phone' => ['display' => 'Số điện thoại', 'required' => false,
        'labels' => ['Số điện thoại', 'Điện thoại', 'SĐT', 'phone']],
    'code' => ['display' => 'Mã khách hàng', 'required' => false,
        'labels' => ['Mã khách hàng', 'Mã khách', 'Mã KH', 'Mã', 'code']],
    'address' => ['display' => 'Địa chỉ', 'required' => false,
        'labels' => ['Địa chỉ', 'address']],
    'group' => ['display' => 'Nhóm khách hàng', 'required' => false,
        'labels' => ['Nhóm khách hàng', 'Nhóm khách', 'Nhóm', 'group']],
    'debt' => ['display' => 'Nợ cũ', 'required' => false,
        'labels' => ['Nợ cũ', 'Nợ hiện tại', 'Nợ cần thu hiện tại', 'Công nợ', 'Dư nợ', 'debt']],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();

    if (($_POST['action'] ?? '') === 'confirm') {
        // Buoc 2: nguoi dung da xem truoc va bam Xac nhan - gio moi ghi that vao CSDL.
        $rows = $_SESSION['import_preview_customers'] ?? null;
        if (!$rows) {
            $error = 'Phiên xem trước đã hết hạn, vui lòng chọn lại file.';
        } else {
            $created = 0;
            $updated = 0;
            $skipped = 0;
            $noCu = ['khach' => 0, 'tien' => 0.0, 'bo' => 0];   // no cu chi ghi cho khach moi: khach da co thi so no dang theo doi trong phan mem moi dung

            $pdo->beginTransaction();
            try {
            foreach ($rows as $row) {
                $name = mb_substr(trim((string) ($row['name'] ?? '')), 0, 255);
                if ($name === '') { $skipped++; continue; }

                $phoneRaw = trim((string) ($row['phone'] ?? ''));
                $phone = chuanSdtTuFile($phoneRaw);
                $address = mb_substr(trim((string) ($row['address'] ?? '')), 0, 255) ?: null;
                $code = mb_substr(trim((string) ($row['code'] ?? '')), 0, 50);
                $no = max(0.0, round(parseSoNhap((string) ($row['debt'] ?? '')), 2));
                $groupName = trim((string) ($row['group'] ?? ''));
                $groupId = null;
                if ($groupName !== '') {
                    $gs = $pdo->prepare('SELECT id FROM customer_groups WHERE tenant_id = ? AND LOWER(name) = LOWER(?) LIMIT 1');
                    $gs->execute([$tenantId, $groupName]);
                    $groupId = (int) $gs->fetchColumn();
                    if (!$groupId) {
                        $pdo->prepare('INSERT INTO customer_groups (name, tenant_id) VALUES (?,?)')->execute([mb_substr($groupName, 0, 255), $tenantId]);
                        $groupId = (int) $pdo->lastInsertId();
                    }
                }

                $existing = null;
                if ($phone) {
                    $check = $pdo->prepare('SELECT id FROM customers WHERE phone IN (?, ?) AND tenant_id = ? LIMIT 1');
                    $check->execute([$phone, $phoneRaw, $tenantId]);
                    $existing = $check->fetch();
                }
                // Khong trung so dien thoai nhung trung MA khach: cung la khach do (file xuat ra sua roi nhap lai).
                // Neu 2 ben co so dien thoai khac nhau thi la khach khac: tao moi voi ma tu sinh.
                if (!$existing && $code !== '') {
                    $check = $pdo->prepare('SELECT id, phone FROM customers WHERE code = ? AND tenant_id = ?');
                    $check->execute([$code, $tenantId]);
                    if ($trungMa = $check->fetch()) {
                        if ($phone === null || (string) $trungMa['phone'] === '') {
                            $existing = $trungMa;
                            if ($phone !== null) {
                                $pdo->prepare('UPDATE customers SET phone = ? WHERE id = ? AND tenant_id = ?')->execute([$phone, $trungMa['id'], $tenantId]);
                            }
                        } else {
                            $code = '';
                        }
                    }
                }

                if ($existing) {
                    $pdo->prepare('UPDATE customers SET name=?, address = COALESCE(?, address), group_id = COALESCE(?, group_id) WHERE id=? AND tenant_id = ?')
                        ->execute([$name, $address, $groupId, $existing['id'], $tenantId]);
                    $updated++;
                    if ($no > 0) $noCu['bo']++;
                } else {
                    $newCode = $code ?: genCode('KH');
                    $pdo->prepare('INSERT INTO customers (code, name, phone, address, tenant_id, group_id) VALUES (?,?,?,?,?,?)')
                        ->execute([$newCode, $name, $phone, $address, $tenantId, $groupId]);
                    $created++;
                    if ($no > 0) {
                        ghiNoKhach($pdo, (int) $pdo->lastInsertId(), null, $no, 'Nợ cũ: nhập từ file Excel', (int) $currentUser['id']);
                        $noCu['khach']++;
                        $noCu['tien'] += $no;
                    }
                }
            }
            $pdo->commit();
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log('customers_import: ' . $ex->getMessage());
                $error = 'Không nhập được file, chưa có khách hàng nào được ghi. Vui lòng kiểm tra lại dữ liệu rồi thử lại.';
            }

            unset($_SESSION['import_preview_customers']);
            if ($error === null) {
            $result = "Đã thêm mới $created, cập nhật $updated"
                . ($skipped ? ", bỏ qua $skipped dòng thiếu tên khách hàng" : '') . '.'
                . ($noCu['khach'] ? " Ghi nợ cũ cho {$noCu['khach']} khách, tổng " . money($noCu['tien']) . '.' : '')
                . ($noCu['bo'] ? " {$noCu['bo']} khách đã có trong phần mềm nên giữ nguyên số nợ đang theo dõi; cần đổi thì mở trang khách hàng, mục \"Nợ cũ và điều chỉnh\"." : '');
            logActivity('IMPORT_CUSTOMERS', "created=$created updated=$updated skipped=$skipped" . ($noCu['khach'] ? ', nợ cũ ' . money($noCu['tien']) . " của {$noCu['khach']} khách" : ''));
            }
        }
    } elseif (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        $error = 'Vui lòng chọn file để tải lên';
    } else {
        // Buoc 1: doc file, anh xa cot theo tieu de, giu tam trong session de xem truoc.
        try {
            $previewRows = readMappedImportRows($_FILES['file']['tmp_name'], $_FILES['file']['name'], CUSTOMER_IMPORT_SPEC);
            $_SESSION['import_preview_customers'] = $previewRows;
            $previewFilename = $_FILES['file']['name'];
        } catch (Throwable $e) {
            $previewRows = null;
            $error = loiDeHieu($e);
        }
    }
}

require_once __DIR__ . '/inc_header.php';
?>

<a href="customers.php" class="muted" style="font-size:14px;">← Danh sách khách hàng</a>
<h1 style="font-size:24px;font-weight:600;margin:8px 0 24px;">Nhập file khách hàng (Excel)</h1>

<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<?php if ($result): ?><div class="alert alert-success"><?= e($result) ?></div><?php endif; ?>

<?php if ($previewRows): ?>
  <?php renderImportPreview($previewRows, CUSTOMER_IMPORT_SPEC, $previewFilename, csrfToken()); ?>
<?php else: ?>
  <div class="card" style="max-width:720px;">
    <p class="muted" style="margin:0 0 14px;">
      Tải lên file <b>Excel (.xlsx)</b>. Dòng đầu tiên phải là <b>dòng tiêu đề ghi tên cột</b> —
      thứ tự các cột thế nào cũng được, hệ thống tự nhận theo tên cột.
    </p>
    <table class="bang-gon data-table" style="margin-bottom:14px;">
      <thead><tr><th>Cột</th><th>Bắt buộc</th><th>Tên cột chấp nhận</th></tr></thead>
      <tbody>
        <?php foreach (CUSTOMER_IMPORT_SPEC as $def): ?>
          <tr>
            <td><b><?= e($def['display']) ?></b></td>
            <td><?= $def['required'] ? '<span style="color:#dc2626;font-weight:600;">Có</span>' : '<span class="muted">Không</span>' ?></td>
            <td class="muted" style="font-size:13px;"><?= e(implode(', ', array_slice($def['labels'], 0, 4))) ?>…</td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <p class="muted" style="margin:0 0 14px;font-size:13px;">
      Khách trùng số điện thoại sẽ được cập nhật tên/địa chỉ. Nếu file không có cột mã khách,
      hệ thống <b>tự sinh mã</b>. Cột <b>Nợ cũ</b> là số khách đang nợ từ trước khi dùng phần mềm, chỉ ghi cho khách mới. <a href="customers_export.php">Tải file mẫu (xuất từ dữ liệu hiện tại)</a>.
    </p>
    <form method="post" enctype="multipart/form-data">
      <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
      <div class="field"><label>Chọn file Excel (.xlsx)</label><input class="input" type="file" name="file" accept=".xlsx" required></div>
      <button type="submit" class="btn">Xem trước dữ liệu</button>
    </form>
  </div>
<?php endif; ?>

<?php require_once __DIR__ . '/inc_footer.php'; ?>
