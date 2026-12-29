<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
require_once __DIR__ . '/inc_nhat_ky.php';
requireRole('ADMIN');

$pdo = db();
$tenantId = currentTenantId();
$actionFilter = is_string($_GET['action'] ?? '') ? $_GET['action'] ?? '' : '';
$nguoi = (int) ($_GET['nguoi'] ?? 0);
$ngay = static fn(string $k): string => is_string($_GET[$k] ?? null) && preg_match('/^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $_GET[$k]) ? $_GET[$k] : '';
[$tu, $den] = [$ngay('tu'), $ngay('den')];

$sql = 'SELECT * FROM activity_logs WHERE tenant_id = ?';
$params = [$tenantId];
foreach ([[tenThaoTac($actionFilter) !== $actionFilter, ' AND action = ?', $actionFilter], [$nguoi > 0, ' AND user_id = ?', $nguoi],
    [$tu !== '', ' AND created_at >= ?', $tu], [$den !== '', ' AND created_at < ? + INTERVAL 1 DAY', $den]] as [$co, $dk, $gt]) {
    if (!$co) continue;
    $sql .= $dk;
    $params[] = $gt;
}
$stmt = $pdo->prepare($sql . ' ORDER BY id DESC LIMIT 200');
$stmt->execute($params);
$logs = $stmt->fetchAll();
$chiTiet = docChiTietNhatKy($pdo, $tenantId, $logs);
$nv = $pdo->prepare('SELECT id, name FROM users WHERE tenant_id = ? ORDER BY name');
$nv->execute([$tenantId]);
$nhanVien = $nv->fetchAll();

require_once __DIR__ . '/inc_header.php';
?>

<a href="settings.php" class="muted" style="font-size:14px;">← Cấu hình</a>
<h1 style="font-size:24px;font-weight:600;margin:8px 0 8px;">Nhật ký hoạt động</h1>
<p class="muted" style="margin:0 0 16px;font-size:13px;">
  Ai đã làm gì, lúc nào: đăng nhập, sửa đơn, thu chi, sửa tồn kho, khóa sổ, đổi cấu hình, xuất file. Mỗi lần xem tối đa 200 dòng mới nhất, lọc theo ngày để xem cũ hơn.
</p>

<form class="card" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;margin-bottom:16px;">
  <label>Hoạt động<br><select name="action" class="input" style="max-width:260px;">
    <option value="">Tất cả hoạt động</option>
    <?php foreach (NHOM_THAO_TAC + ($tenantId === 1 ? ['Quản trị phần mềm' => THAO_TAC_QUAN_TRI] : []) as $nhomTen => $ds): ?><optgroup label="<?= e($nhomTen) ?>">
      <?php foreach ($ds as $val => $lbl): ?><option value="<?= e($val) ?>"<?= $actionFilter === $val ? ' selected' : '' ?>><?= e($lbl) ?></option><?php endforeach; ?>
    </optgroup><?php endforeach; ?>
  </select></label>
  <label>Người thực hiện<br><select name="nguoi" class="input" style="max-width:220px;">
    <option value="">Tất cả</option>
    <?php foreach ($nhanVien as $n): ?><option value="<?= (int) $n['id'] ?>"<?= $nguoi === (int) $n['id'] ? ' selected' : '' ?>><?= e($n['name']) ?></option><?php endforeach; ?>
  </select></label>
  <label>Từ ngày<br><input class="input" type="date" name="tu" value="<?= e($tu) ?>"></label>
  <label>Đến ngày<br><input class="input" type="date" name="den" value="<?= e($den) ?>"></label>
  <button class="btn" type="submit">Lọc</button>
  <?php if ($actionFilter !== '' || $nguoi || $tu !== '' || $den !== ''): ?><a class="btn btn-secondary" href="activity_log.php">Bỏ lọc</a><?php endif; ?>
</form>

<div class="card" style="padding:0;overflow-x:auto;">
  <table class="xep-dt" data-ten="2">
    <thead><tr><th>Thời gian</th><th>Người thực hiện</th><th>Hoạt động</th><th>Chi tiết</th></tr></thead>
    <tbody>
      <?php if (!$logs): ?><tr><td colspan="4" class="text-center muted" style="padding:24px;"><?= count($params) > 1 ? 'Không có nhật ký nào theo điều kiện lọc.' : 'Chưa có nhật ký nào.' ?></td></tr><?php endif; ?>
      <?php foreach ($logs as $l): ?>
        <tr>
          <td class="muted"><?= date('d/m/Y H:i:s', strtotime($l['created_at'])) ?></td>
          <td><?= e($l['user_name'] ?: 'Hệ thống') ?></td>
          <td><span class="badge badge-gray"><?= e(tenThaoTac($l['action'])) ?></span></td>
          <td class="muted" style="font-size:13px;overflow-wrap:anywhere;"><?= e($chiTiet[$l['id']] ?: '—') ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php require_once __DIR__ . '/inc_footer.php'; ?>
