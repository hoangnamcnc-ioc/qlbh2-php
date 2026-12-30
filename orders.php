<?php
require_once __DIR__ . '/inc_header.php';
echo thanhTabNghiepVu('don');

$statusLabels = TRANG_THAI_DON;
$paymentStatusLabels = ['PAID' => 'Đã thanh toán', 'PARTIAL' => 'Trả một phần', 'UNPAID' => 'Chưa thanh toán'];

$status = $_GET['status'] ?? '';
$fromDate = $_GET['from'] ?? '';
$toDate = $_GET['to'] ?? '';
$staffId = (int) ($_GET['staff_id'] ?? 0);
$channelId = (int) ($_GET['channel_id'] ?? 0);
$sourceId = (int) ($_GET['source_id'] ?? 0);
$keyword = trim((string) ($_GET['q'] ?? ''));

$pdo = db();
$tenantId = currentTenantId();
nhaDonOnlineQuaHan($pdo, $tenantId);
$staffListStmt = $pdo->prepare('SELECT id, name FROM users WHERE tenant_id = ? ORDER BY name');
$staffListStmt->execute([$tenantId]);
$staffList = $staffListStmt->fetchAll();
$channelListStmt = $pdo->prepare('SELECT id, name FROM sales_channels WHERE tenant_id = ? ORDER BY name');
$channelListStmt->execute([$tenantId]);
$channelList = $channelListStmt->fetchAll();
$sourceListStmt = $pdo->prepare('SELECT id, name FROM order_sources WHERE tenant_id = ? ORDER BY name');
$sourceListStmt->execute([$tenantId]);
$sourceList = $sourceListStmt->fetchAll();

$sql = 'SELECT o.*, c.name AS customer_name, u.name AS staff_name, sc.name AS channel_name, os.name AS source_name FROM orders o
        JOIN branches b ON b.id = o.branch_id
        LEFT JOIN customers c ON c.id = o.customer_id
        JOIN users u ON u.id = o.sold_by_id
        LEFT JOIN sales_channels sc ON sc.id = o.channel_id
        LEFT JOIN order_sources os ON os.id = o.source_id';
$where = ['b.tenant_id = ?'];
$params = [$tenantId];

if ($keyword !== '') {
    // Tim theo ma don, ma don ben ngoai, ten hoac SDT khach (quan ly can tim lai don khi khach goi hoi).
    $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $keyword) . '%';
    $where[] = '(o.code LIKE ? OR o.external_order_code LIKE ? OR c.name LIKE ? OR c.phone LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}
if ($status !== '' && array_key_exists($status, $statusLabels)) {
    $where[] = 'o.status = ?';
    $params[] = $status;
}
if ($fromDate !== '') {
    $where[] = 'o.created_at >= ?';
    $params[] = $fromDate . ' 00:00:00';
}
if ($toDate !== '') {
    $where[] = 'o.created_at <= ?';
    $params[] = $toDate . ' 23:59:59';
}
if ($staffId) {
    $where[] = 'o.sold_by_id = ?';
    $params[] = $staffId;
}
if ($channelId) {
    $where[] = 'o.channel_id = ?';
    $params[] = $channelId;
}
if ($sourceId) {
    $where[] = 'o.source_id = ?';
    $params[] = $sourceId;
}
// Thu ngan (CASHIER) chi thay danh sach don hang cua chi nhanh minh.
if (!hasRole('ADMIN', 'MANAGER')) {
    $where[] = 'o.branch_id = ?';
    $params[] = effectiveBranchId($currentUser);
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$countStmt = $pdo->prepare('SELECT COUNT(*) FROM orders o JOIN branches b ON b.id = o.branch_id LEFT JOIN customers c ON c.id = o.customer_id' . $whereSql);
$countStmt->execute($params);
$totalOrders = (int) $countStmt->fetchColumn();

$page = trangHienTai();
$offset = ($page - 1) * TRANG_MAC_DINH_SO_DONG;
// Lay ma cua trang nay truoc (chi doc chi muc), roi moi doc du dong: nhieu chuc nghin don van nhanh
$idStmt = $pdo->prepare('SELECT o.id FROM orders o JOIN branches b ON b.id = o.branch_id LEFT JOIN customers c ON c.id = o.customer_id' . $whereSql
    . ' ORDER BY o.created_at DESC, o.id DESC LIMIT ' . TRANG_MAC_DINH_SO_DONG . ' OFFSET ' . $offset);
$idStmt->execute($params);
$trangIds = array_map('intval', $idStmt->fetchAll(PDO::FETCH_COLUMN)) ?: [0];
$sql .= ' WHERE o.id IN (' . implode(',', $trangIds) . ') ORDER BY o.created_at DESC, o.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute();
$orders = $stmt->fetchAll();
?>

<?php
// Mang nguyen bo loc dang chon sang trang xuat file, de file tai ve khop dung nhung gi dang
// hien tren man hinh (khong phai toan bo don hang).
$exportQuery = http_build_query(array_filter([
    'status' => $status, 'from' => $fromDate, 'to' => $toDate,
    'staff_id' => $staffId ?: '', 'channel_id' => $channelId ?: '', 'source_id' => $sourceId ?: '',
], static fn($v) => $v !== '' && $v !== 0));
?>
<?php if (!empty($_GET['err'])): ?>
  <div class="alert alert-error"><?= e($_GET['err']) ?></div>
<?php endif; ?>
<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;gap:8px;flex-wrap:wrap;">
  <h1 style="font-size:24px;font-weight:600;margin:0;">Danh sách đơn hàng</h1>
  <div style="display:flex;gap:8px;flex-wrap:wrap;">
    <a href="orders_export.php<?= $exportQuery ? '?' . e($exportQuery) : '' ?>" class="btn btn-secondary">Xuất file</a>
    <a href="order_form.php" class="btn btn-secondary">+ Đơn giao hàng</a>
    <a href="pos.php" class="btn">+ Bán tại quầy</a>
  </div>
</div>

<form style="margin-bottom:16px;display:flex;gap:8px;flex-wrap:wrap;">
  <input type="search" name="q" value="<?= e($keyword) ?>" class="input" placeholder="Tìm mã đơn, tên hoặc SĐT khách..." style="max-width:260px;">
  <select name="status" class="input" style="max-width:180px;">
    <option value="">Tất cả trạng thái</option>
    <?php foreach ($statusLabels as $k => $label): ?>
      <option value="<?= e($k) ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($label) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="staff_id" class="input" style="max-width:180px;">
    <option value="">Tất cả nhân viên</option>
    <?php foreach ($staffList as $s): ?>
      <option value="<?= (int) $s['id'] ?>" <?= $staffId === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="channel_id" class="input" style="max-width:180px;">
    <option value="">Tất cả kênh bán</option>
    <?php foreach ($channelList as $ch): ?>
      <option value="<?= (int) $ch['id'] ?>" <?= $channelId === (int) $ch['id'] ? 'selected' : '' ?>><?= e($ch['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="source_id" class="input" style="max-width:180px;">
    <option value="">Tất cả nguồn</option>
    <?php foreach ($sourceList as $s): ?>
      <option value="<?= (int) $s['id'] ?>" <?= $sourceId === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <input type="date" name="from" title="Từ ngày" aria-label="Từ ngày" class="input" style="max-width:160px;" value="<?= e($fromDate) ?>">
  <input type="date" name="to" title="Đến ngày" aria-label="Đến ngày" class="input" style="max-width:160px;" value="<?= e($toDate) ?>">
  <button type="submit" class="btn btn-secondary">Lọc</button>
  <a href="orders.php" class="btn btn-secondary">Xóa lọc</a>
</form>

<div class="card" style="padding:0;overflow-x:auto;">
  <table class="xep-dt">
    <thead>
      <tr><th style="width:32px;"></th><th>Mã đơn hàng</th><th>Ngày tạo</th><th>Khách hàng</th><th>Nhân viên</th><th>Kênh bán</th><th>Trạng thái</th><th>Thanh toán</th><th class="text-right">Tổng tiền</th><th></th></tr>
    </thead>
    <tbody>
      <?php if (!$orders): ?>
        <tr><td colspan="10" class="text-center muted" style="padding:32px;">Không có đơn hàng nào khớp bộ lọc.</td></tr>
      <?php endif; ?>
      <?php foreach ($orders as $o): ?>
        <tr>
          <td><a href="#" class="quick-toggle" data-id="<?= (int) $o['id'] ?>" style="text-decoration:none;">▸</a></td>
          <td class="xep-ten"><a href="order_view.php?id=<?= (int) $o['id'] ?>" style="font-family:monospace;"><?= e($o['code']) ?></a></td>
          <td class="muted"><?= date('d/m/Y H:i', strtotime($o['created_at'])) ?></td>
          <td><?= e($o['customer_name'] ?: 'Khách lẻ') ?></td>
          <td class="muted"><?= e($o['staff_name']) ?></td>
          <td class="muted"><?= e($o['channel_name'] ?: 'Trực tiếp') ?></td>
          <td><span class="badge badge-gray"><?= e($statusLabels[$o['status']] ?? $o['status']) ?></span></td>
          <td>
            <?php if ($o['status'] === 'CANCELLED'): ?><span class="muted">—</span>
            <?php elseif ($o['payment_status'] === 'PAID'): ?><span class="badge badge-green"><?= e($paymentStatusLabels['PAID']) ?></span>
            <?php elseif ($o['payment_status'] === 'PARTIAL'): ?><span class="badge badge-red"><?= e($paymentStatusLabels['PARTIAL']) ?></span>
            <?php else: ?><span class="badge badge-red"><?= e($paymentStatusLabels['UNPAID']) ?></span><?php endif; ?>
          </td>
          <td class="text-right" style="font-weight:600;"><?= money($o['total_amount']) ?></td>
          <td class="text-right" style="white-space:nowrap;">
            <?php if ($o['status'] === 'COMPLETED'): ?>
              <a href="order_return_form.php?q=<?= urlencode($o['code']) ?>" class="btn btn-secondary" style="padding:4px 10px;font-size:12px;">Đổi trả</a>
            <?php else: ?>
              <span class="muted" style="font-size:12px;" title="Chỉ đổi trả được khi đơn đã Hoàn thành (đã giao/nhận đủ hàng)">—</span>
            <?php endif; ?>
          </td>
        </tr>
        <tr class="quick-row" data-row-for="<?= (int) $o['id'] ?>" style="display:none;">
          <td></td>
          <td colspan="9" class="muted" style="font-size:13px;padding:8px 12px;background:#f8fafc;">Đang tải...</td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php veKhoiPhanTrang($totalOrders, $page); ?>

<script>
document.querySelectorAll('.quick-toggle').forEach(a => {
  a.addEventListener('click', (e) => {
    e.preventDefault();
    const id = a.dataset.id;
    const row = document.querySelector(`.quick-row[data-row-for="${id}"]`);
    const isOpen = row.style.display !== 'none';
    if (isOpen) { row.style.display = 'none'; a.textContent = '▸'; return; }
    a.textContent = '▾';
    row.style.display = '';
    fetch('order_quick.php?id=' + id)
      .then(r => r.text())
      .then(html => { row.querySelector('td:last-child').innerHTML = html; });
  });
});
</script>

<?php require_once __DIR__ . '/inc_footer.php'; ?>
