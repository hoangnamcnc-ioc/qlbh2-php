<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
require_once __DIR__ . '/inc_xlsx.php';
$currentUser = requireRole('ADMIN', 'MANAGER');

$pdo = db();
$tenantId = currentTenantId();
$branchesStmt = $pdo->prepare('SELECT id, name FROM branches WHERE tenant_id = ? ORDER BY name');
$branchesStmt->execute([$tenantId]);
$branches = $branchesStmt->fetchAll();
if ($gioiHan = chiNhanhDuocSuaTon($currentUser)) $branches = array_values(array_filter($branches, static fn($b) => (int) $b['id'] === $gioiHan));
$branchIds = array_map('intval', array_column($branches, 'id'));

$error = null;
$result = null;
$previewRows = null;
$previewFilename = '';
$previewBranchId = 0;

const INVENTORY_IMPORT_SPEC = [
    'sku' => ['display' => 'Mã hàng (SKU)', 'required' => true,
        'labels' => ['Mã hàng', 'Mã sản phẩm', 'Mã SKU', 'SKU', 'Mã', 'sku']],
    'quantity' => ['display' => 'Số lượng tồn', 'required' => true,
        'labels' => ['Số lượng tồn', 'Số lượng', 'Tồn kho', 'Tồn', 'quantity']],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $branchId = (int) ($_POST['branch_id'] ?? 0);

    // Xac nhan chi nhanh thuc su thuoc tenant hien tai - tranh truyen branch_id cua tenant khac
    // qua form de ghi de ton kho cua ho.
    if (!in_array($branchId, $branchIds, true)) {
        $error = 'Vui lòng chọn chi nhánh hợp lệ.';
    } elseif (($_POST['action'] ?? '') === 'confirm') {
        // Buoc 2: nguoi dung da xem truoc va bam Xac nhan - gio moi ghi that vao CSDL.
        $rows = $_SESSION['import_preview_inventory'] ?? null;
        if (!$rows) {
            $error = 'Phiên xem trước đã hết hạn, vui lòng chọn lại file.';
        } else {
            $updated = 0;
            $skipped = 0;
            $notFound = [];
            $canBienThe = [];   // ma cua hang ban theo bien the: phai nhap theo ma cua tung bien the
            $dong = [];   // moi mat hang 1 dong; file lap lai ma hang thi dong sau cung duoc dung
            $timBt = $pdo->prepare('SELECT id, product_id FROM product_variants WHERE sku = ? AND tenant_id = ? AND is_active = 1');
            $timSp = $pdo->prepare('SELECT p.id, EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.is_active = 1) AS co_bt FROM products p WHERE p.sku = ? AND p.tenant_id = ?');

            foreach ($rows as $row) {
                $sku = trim((string) ($row['sku'] ?? ''));
                $quantity = parseSoNhapHoacNull((string) ($row['quantity'] ?? ''));
                if ($sku === '' || $quantity === null) { $skipped++; continue; }

                $timBt->execute([$sku, $tenantId]);
                if ($bt = $timBt->fetch()) {
                    $dong['bt' . $bt['id']] = [(int) $bt['product_id'], (int) $bt['id'], round((float) $quantity, 3)];
                    continue;
                }
                $timSp->execute([$sku, $tenantId]);
                $product = $timSp->fetch();
                if (!$product) {
                    $notFound[] = $sku;
                    continue;
                }
                if ($product['co_bt']) {
                    $canBienThe[] = $sku;
                    continue;
                }

                // Nhap ton kho la khai bao so luong THUC TE dang co (ghi de), khac voi Nhap hang
                // (cong don) - vi day la nhap ton dau ky tu file Excel co san cua khach.
                $dong[(int) $product['id']] = [(int) $product['id'], null, round((float) $quantity, 3)];
            }
            $updated = count($dong);
            $phieu = null;
            if ($dong) {
                $pdo->beginTransaction();
                $phieu = datTonKho($pdo, $branchId, (int) $currentUser['id'], $dong, 'Nhập tồn kho từ file');
                $pdo->commit();
            }

            unset($_SESSION['import_preview_inventory']);
            // Liet ke thang cac ma hang khong tim thay thay vi chi bao so luong - de nguoi dung
            // biet chinh xac phai sua gi trong file.
            $result = "Đã cập nhật tồn kho cho $updated sản phẩm."
                . ($phieu ? " Phần chênh lệch của hàng đã có mua bán được ghi vào phiếu kiểm hàng $phieu." : '')
                . ($notFound ? ' Không tìm thấy ' . count($notFound) . ' mã hàng: '
                    . e(implode(', ', array_slice($notFound, 0, 10)))
                    . (count($notFound) > 10 ? '…' : '')
                    . ' — hãy tạo sản phẩm trước (Nhập file sản phẩm) rồi nhập tồn kho lại.' : '')
                . ($canBienThe ? ' Có ' . count($canBienThe) . ' mã là hàng bán theo biến thể nên chưa nhập: ' . e(implode(', ', array_slice($canBienThe, 0, 10))) . (count($canBienThe) > 10 ? '…' : '') . ' — hãy dùng mã SKU của từng biến thể.' : '')
                . ($skipped ? " Bỏ qua $skipped dòng thiếu mã hàng hoặc số lượng không hợp lệ." : '');
            logActivity('IMPORT_INVENTORY', "branch_id=$branchId updated=$updated not_found=" . count($notFound) . " skipped=$skipped");
        }
    } elseif (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        $error = 'Vui lòng chọn file để tải lên';
    } else {
        // Buoc 1: doc file, anh xa cot theo tieu de, giu tam trong session de xem truoc.
        try {
            $previewRows = readMappedImportRows($_FILES['file']['tmp_name'], $_FILES['file']['name'], INVENTORY_IMPORT_SPEC);
            $_SESSION['import_preview_inventory'] = $previewRows;
            $previewFilename = $_FILES['file']['name'];
            $previewBranchId = $branchId;
        } catch (Throwable $e) {
            $previewRows = null;
            $error = loiDeHieu($e);
        }
    }
}

require_once __DIR__ . '/inc_header.php';
?>

<a href="inventory.php" class="muted" style="font-size:14px;">← Quản lý kho</a>
<h1 style="font-size:24px;font-weight:600;margin:8px 0 24px;">Nhập tồn kho (Excel)</h1>

<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
<?php if ($result): ?><div class="alert alert-success"><?= $result ?></div><?php endif; ?>

<?php if ($previewRows): ?>
  <?php renderImportPreview($previewRows, INVENTORY_IMPORT_SPEC, $previewFilename, csrfToken(), ['branch_id' => $previewBranchId]); ?>
<?php else: ?>
  <div class="card" style="max-width:720px;">
    <p class="muted" style="margin:0 0 14px;">
      Tải lên file <b>Excel (.xlsx)</b>. Dòng đầu tiên phải là <b>dòng tiêu đề ghi tên cột</b> —
      thứ tự các cột thế nào cũng được, hệ thống tự nhận theo tên cột.
    </p>
    <table class="bang-gon data-table" style="margin-bottom:14px;">
      <thead><tr><th>Cột</th><th>Bắt buộc</th><th>Tên cột chấp nhận</th></tr></thead>
      <tbody>
        <?php foreach (INVENTORY_IMPORT_SPEC as $def): ?>
          <tr>
            <td><b><?= e($def['display']) ?></b></td>
            <td><?= $def['required'] ? '<span style="color:#dc2626;font-weight:600;">Có</span>' : '<span class="muted">Không</span>' ?></td>
            <td class="muted" style="font-size:13px;"><?= e(implode(', ', array_slice($def['labels'], 0, 4))) ?>…</td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <p class="muted" style="margin:0 0 14px;font-size:13px;">
      Dùng khi mới bắt đầu sử dụng phần mềm, khai báo số lượng tồn <b>thực tế đang có</b> —
      số lượng nhập vào sẽ <b>thay thế</b> số tồn hiện có (không cộng dồn). Sản phẩm phải được
      tạo trước qua "Nhập file sản phẩm".
    </p>
    <form method="post" enctype="multipart/form-data">
      <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
      <div class="field">
        <label>Chi nhánh</label>
        <select class="input" name="branch_id" required>
          <option value="">— Chọn chi nhánh —</option>
          <?php foreach ($branches as $b): ?>
            <option value="<?= (int) $b['id'] ?>"><?= e($b['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>Chọn file Excel (.xlsx)</label><input class="input" type="file" name="file" accept=".xlsx" required></div>
      <button type="submit" class="btn">Xem trước dữ liệu</button>
    </form>
  </div>
<?php endif; ?>

<?php require_once __DIR__ . '/inc_footer.php'; ?>
