<?php
require_once __DIR__ . '/inc_header.php';

$pdo = db();
$tenantId = currentTenantId();
nhaDonOnlineQuaHan($pdo, $tenantId);
$branchId = effectiveBranchId($currentUser);
$canSwitchBranch = hasRole('ADMIN', 'MANAGER');
if ($canSwitchBranch) {
    $allBranchesStmt = $pdo->prepare('SELECT * FROM branches WHERE is_active = 1 AND tenant_id = ? ORDER BY name');
    $allBranchesStmt->execute([$tenantId]);
    $allBranches = $allBranchesStmt->fetchAll();
} else {
    $allBranches = [];
}
$orderSourcesStmt = $pdo->prepare('SELECT id, name FROM order_sources WHERE is_active = 1 AND tenant_id = ? ORDER BY id');
$orderSourcesStmt->execute([$tenantId]);
$orderSources = $orderSourcesStmt->fetchAll();
$showColStt = getSetting('show_column_stt', '1') === '1';
$showColSku = getSetting('show_column_sku', '0') === '1';
$qa = fn(string $key) => getSetting($key, '1') === '1';
// Khuyen mai tu dong dang chay: man hinh phai tru san dung nhu pos_checkout.php, neu khong thu ngan
// thu cua khach nhieu hon so tien ghi vao don.
$kmStmt = $pdo->prepare(
    "SELECT min_order_amount, discount_percent FROM promotions
     WHERE is_active = 1 AND tenant_id = ?
       AND (start_date IS NULL OR start_date <= CURDATE()) AND (end_date IS NULL OR end_date >= CURDATE())
     ORDER BY discount_percent DESC"
);
$kmStmt->execute([$tenantId]);
$khuyenMai = array_map(static fn(array $r): array => ['min' => (float) $r['min_order_amount'], 'pct' => (float) $r['discount_percent']], $kmStmt->fetchAll());
?>

<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:24px;">
  <h1 style="font-size:24px;font-weight:600;margin:0;">Bán hàng tại quầy</h1>
  <?php if ($canSwitchBranch): ?>
    <form method="post" action="pos_switch_branch.php" style="display:flex;flex-wrap:nowrap;align-items:center;gap:8px;">
      <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
      <label class="muted" style="font-size:13px;margin:0;white-space:nowrap;">Đang bán tại:</label>
      <select name="branch_id" class="input" style="max-width:200px;" onchange="this.form.submit()">
        <?php if (!$branchId): ?><option value="" selected>— Chọn chi nhánh —</option><?php endif; ?>
        <?php foreach ($allBranches as $b): ?>
          <option value="<?= (int) $b['id'] ?>" <?= $branchId === (int) $b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </form>
  <?php endif; ?>
  <?php if (hasRole('ADMIN', 'MANAGER')):
      // Chu cua hang thuong bam ho luc nhan vien dang ban cho khach khac - phai ghi don cho dung
      // nguoi ban thi hoa hong va bang luong moi dung. Thu ngan khong thay o nay (luon ghi chinh
      // minh), va pos_checkout.php chan them mot lan nua o tang xu ly.
      $staffStmt = db()->prepare('SELECT id, name FROM users WHERE tenant_id = ? AND is_active = 1 ORDER BY name');
      $staffStmt->execute([currentTenantId()]);
      $staffList = $staffStmt->fetchAll();
  ?>
    <div style="display:flex;flex-wrap:nowrap;align-items:center;gap:8px;">
      <label class="muted" style="font-size:13px;margin:0;white-space:nowrap;" for="sold-by">Nhân viên bán:</label>
      <select id="sold-by" class="input" style="max-width:200px;">
        <?php foreach ($staffList as $st): ?>
          <option value="<?= (int) $st['id'] ?>" <?= (int) $st['id'] === (int) $currentUser['id'] ? 'selected' : '' ?>><?= e($st['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  <?php endif; ?>
</div>

<?php if (!$branchId): ?>
  <div class="alert alert-warning"><?= $canSwitchBranch ? 'Hãy chọn chi nhánh ở ô "Đang bán tại" phía trên để bắt đầu bán hàng.' : 'Tài khoản của bạn chưa được gán chi nhánh nên chưa bán hàng được. Nhờ quản trị viên gán ở mục Nhân viên.' ?></div>
<?php endif; ?>

<div id="offline-banner" style="display:none;" class="alert alert-warning">
  ⚠️ Đang bán hàng Offline — đơn hàng được lưu tạm trên máy này, sẽ tự động đồng bộ lên hệ thống
  khi có mạng trở lại. <span id="offline-queue-count"></span>
  <a href="#" id="offline-sync-now" style="margin-left:8px;">Đồng bộ ngay</a>
  <a href="#" id="offline-view" style="margin-left:8px;">Xem các đơn đang chờ</a>
</div>

<style>
  /* Man hinh may tinh: 2 cot (gio hang rong, panel thanh toan ben phai) */
  #pos-app { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); gap: 24px; }
  /* minmax(0,..) + min-width:0: khong de bang gio hang (o nhap gia, SL) gian cot vuot man hinh dien thoai */
  #pos-app > * { min-width: 0; }
  #cart-view { overflow-x: auto; }
  /* Dien thoai: o gia/SL hep lai, ten hang duoc xuong dong de bang gio hang vua 1 man hinh */
  @media (max-width: 480px) {
    #cart-view th, #cart-view td { padding: 8px 5px; white-space: normal; }
    #cart-view .price-input { width: 68px !important; }
    #cart-view .qty-input { width: 46px !important; }
  }

  /* Tren may tinh hien day du nhom nut phu, khong can dong/mo */
  #quick-actions > summary,
  #pos-more-options > summary { display: none; }

  /* Thanh thanh toan luon dinh day man hinh.
     Ly do: do that tren ban dung thu cho thay nut Thanh toan nam o 963px trong khi man hinh
     laptop cua hang chi cao 768px - tuc la thao tac lap lai nhieu nhat trong ngay KHONG BAO GIO
     nhin thay duoc, phai cuon xuong mi lan ban. Tren dien thoai con te hon (nut o 1086px/man
     hinh 812px) va khong co phim F1 de thay the.
     Luu y: thu gon nhom nut phu theo @media max-width o duoi khong giai quyet duoc viec nay, vi
     rang buoc that nam o CHIEU CAO man hinh chu khong phai chieu ngang - laptop 1366x768 thua
     chieu ngang nhung thieu chieu cao. */
  #pos-pay-bar {
    position: fixed; bottom: 0; left: 250px; right: 0; z-index: 60;
    display: flex; align-items: center; gap: 16px;
    background: #fff; border-top: 1px solid #e2e8f0; box-shadow: 0 -2px 12px rgba(15,23,42,.10);
    padding: 12px 24px;
  }
  #pos-pay-bar .pay-total { flex: 1; display: flex; align-items: baseline; justify-content: space-between; gap: 12px; }
  #pos-pay-bar .pay-total > span:first-child { font-size: 14px; color: #475569; }
  #pos-pay-bar #cart-total { font-size: 22px; font-weight: 700; color: #2563eb; }
  #pos-pay-bar #checkout-btn { flex: 0 0 auto; min-width: 220px; padding: 12px 24px; font-weight: 600; }
  /* Chua cho thanh co dinh, tranh che mat nut "Dat hang - xu ly sau" va dong goi y phim tat */
  .content { padding-bottom: 96px; }

  @media (max-width: 860px) {
    /* Thanh ben o che do truot ra ngoai man hinh nen thanh thanh toan trai rong het be ngang */
    #pos-pay-bar { left: 0; padding: 10px 14px; gap: 10px; }
    #pos-pay-bar #checkout-btn { min-width: 150px; padding: 12px 16px; }
    #pos-pay-bar #cart-total { font-size: 19px; }
  }

  @media (max-width: 900px) {
    /* Dien thoai: xep 1 cot. Truoc day van giu 2 cot nen panel thanh toan bi ep con ~150px,
       gan nhu khong thao tac duoc tren dien thoai. */
    #pos-app { grid-template-columns: minmax(0, 1fr); gap: 16px; }

    /* 14 nut phu nam giua Gio hang va phan Thanh toan se day thao tac dung nhieu nhat (tinh
       tien) xuong rat sau - gom lai thanh 1 dong, bam mo khi can. */
    #quick-actions > summary {
      display: block; cursor: pointer; margin-top: 16px; padding: 11px 14px;
      background: #f1f5f9; border-radius: 8px; font-weight: 600; font-size: 14px;
      color: #334155; list-style: none;
    }
    #quick-actions > summary::-webkit-details-marker { display: none; }
    #quick-actions > summary::after { content: ' ▾'; }
    #quick-actions[open] > summary::after { content: ' ▴'; }

    /* Goi y phim tat vo nghia tren dien thoai (khong co ban phim vat ly) */
    .kbd-hint { display: none; }

    /* Panel thanh toan cao ~865px vi nhieu truong tuy chon (chiet khau, ma giam gia, giao hang,
       ghi chu, tags) - voi 1 don ban tien mat binh thuong thi khong dung den, ma lai day nut
       Thanh toan xuong rat sau. Gom lai, bam mo khi can. */
    #pos-more-options > summary {
      display: block; cursor: pointer; margin-bottom: 12px; padding: 11px 14px;
      background: #f1f5f9; border-radius: 8px; font-weight: 600; font-size: 13.5px;
      color: #334155; list-style: none;
    }
    #pos-more-options > summary::-webkit-details-marker { display: none; }
    #pos-more-options > summary::after { content: ' ▾'; }
    #pos-more-options[open] > summary::after { content: ' ▴'; }
  }
</style>
<script>
  // Mac dinh thu gon nhom nut phu tren man hinh nho; tren may tinh van mo san nhu truoc.
  if (window.innerWidth <= 900) {
    document.addEventListener('DOMContentLoaded', () => {
      document.getElementById('quick-actions')?.removeAttribute('open');
      document.getElementById('pos-more-options')?.removeAttribute('open');
    });
  }
</script>
<div id="pos-app">
  <div>
    <div id="order-tabs" style="display:flex;gap:6px;margin-bottom:12px;flex-wrap:wrap;align-items:center;"></div>

    <div style="position:relative;margin-bottom:16px;display:flex;gap:8px;">
      <div style="position:relative;flex:1;">
        <input type="text" id="search-input" class="input" placeholder="Tìm sản phẩm theo tên, SKU hoặc quét mã vạch..." autocomplete="off">
        <div id="search-results" style="position:absolute;z-index:10;margin-top:4px;width:100%;background:#fff;border:1px solid #e2e8f0;border-radius:6px;box-shadow:0 4px 12px rgba(0,0,0,.08);max-height:280px;overflow-y:auto;display:none;"></div>
      </div>
      <button type="button" id="scan-btn" class="btn btn-secondary" style="flex-shrink:0;">📷 Quét mã vạch</button>
    </div>
    <div id="pos-hints" style="display:none;margin:-8px 0 12px;">
      <div id="pos-nhac" style="display:none;background:#fffbeb;border:1px solid #fde68a;border-radius:6px;padding:6px 10px;font-size:12px;margin-bottom:6px;"></div>
      <div id="pos-hayban" style="display:none;font-size:12px;"></div>
    </div>
    <div id="scan-modal" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,.6);z-index:1000;align-items:center;justify-content:center;">
      <div style="background:#fff;border-radius:12px;padding:16px;max-width:420px;width:92%;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
          <b style="font-size:15px;">Quét mã vạch bằng camera</b>
          <button type="button" id="scan-close" style="border:none;background:none;font-size:22px;line-height:1;cursor:pointer;color:#64748b;">&times;</button>
        </div>
        <div id="scan-reader" style="width:100%;"></div>
        <p id="scan-hint" class="muted" style="font-size:12px;margin:10px 0 0;">Đưa mã vạch của sản phẩm vào giữa khung hình. Trình duyệt sẽ hỏi quyền dùng camera.</p>
      </div>
    </div>

    <div style="display:flex;gap:6px;margin-bottom:12px;">
      <button type="button" id="tab-browse-off" class="btn btn-secondary" style="background:#2563eb;color:#fff;">Giỏ hàng</button>
      <button type="button" id="tab-browse-on" class="btn btn-secondary">Danh sách sản phẩm</button>
    </div>

    <div id="product-browse" style="display:none;margin-bottom:16px;">
      <div class="card" style="max-height:360px;overflow-y:auto;">
        <div id="browse-list" class="muted" style="padding:16px;text-align:center;">Đang tải danh sách sản phẩm...</div>
      </div>
    </div>

    <div id="cart-view">
    <div class="card" style="padding:0;overflow-x:auto;">
      <table>
        <thead>
          <tr>
            <?php if ($showColStt): ?><th style="width:36px;">STT</th><?php endif; ?>
            <?php if ($showColSku): ?><th>Mã hàng</th><?php endif; ?>
            <th>Sản phẩm</th><th class="text-right">Đơn giá</th><th class="text-center">SL</th><th class="text-right">Thành tiền</th><th></th>
          </tr>
        </thead>
        <tbody id="cart-body">
          <tr id="cart-empty"><td colspan="<?= 4 + ($showColStt ? 1 : 0) + ($showColSku ? 1 : 0) ?>" class="text-center muted" style="padding:40px;">Đơn hàng chưa có sản phẩm</td></tr>
        </tbody>
      </table>
    </div>

    <details id="quick-actions" open>
      <summary>⚙️ Chức năng khác</summary>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:8px;margin-top:16px;">
      <?php if ($qa('qa_add_service')): ?><button type="button" id="qa-add-service" class="btn btn-secondary">Thêm dịch vụ <span class="kbd-hint">(F9)</span></button><?php endif; ?>
      <?php if ($qa('qa_promotions')): ?><button type="button" id="qa-promotions" class="btn btn-secondary">Khuyến mại <span class="kbd-hint">(F8)</span></button><?php endif; ?>
      <?php if ($qa('qa_gift')): ?><button type="button" id="qa-gift" class="btn btn-secondary">Đổi quà</button><?php endif; ?>
      <?php if ($qa('qa_clear_cart')): ?><button type="button" id="qa-clear-cart" class="btn btn-secondary">Xóa toàn bộ sản phẩm</button><?php endif; ?>
      <?php if ($qa('qa_customers')): ?><a href="customers.php" class="btn btn-secondary" style="text-align:center;">Thông tin khách hàng</a><?php endif; ?>
      <?php if ($qa('qa_returns')): ?><a href="order_returns.php" class="btn btn-secondary" style="text-align:center;">Đổi trả hàng</a><?php endif; ?>
      <?php if ($qa('qa_orders')): ?><a href="orders.php" class="btn btn-secondary" style="text-align:center;">Xem danh sách đơn hàng</a><?php endif; ?>
      <?php if ($qa('qa_reports')): ?><a href="reports.php" class="btn btn-secondary" style="text-align:center;">Xem báo cáo</a><?php endif; ?>
      <?php if ($qa('qa_sales_settings')): ?><a href="sales_settings.php" class="btn btn-secondary" style="text-align:center;">Thiết lập chung</a><?php endif; ?>
      <?php if ($qa('qa_cashbook')): ?><a href="cashbook.php" class="btn btn-secondary" style="text-align:center;">Tạo phiếu thu/chi</a><?php endif; ?>
      <?php if ($qa('qa_print_last')): ?><button type="button" id="qa-print-last" class="btn btn-secondary" disabled>In đơn gần nhất <span class="kbd-hint">(Alt+1)</span></button><?php endif; ?>
      <?php if ($qa('qa_customer_display')): ?><button type="button" id="qa-customer-display" class="btn btn-secondary">Kết nối màn hình phụ</button><?php endif; ?>
      <?php if ($qa('qa_qr_payment')): ?><button type="button" id="qa-qr-payment" class="btn btn-secondary">Hiện mã QR thanh toán</button><?php endif; ?>
      <?php if ($qa('qa_batches')): ?><button type="button" id="qa-batches" class="btn btn-secondary">Chọn lô tự động <span class="kbd-hint">(Alt+5)</span></button><?php endif; ?>
      <?php if ($qa('qa_offline')): ?><button type="button" id="qa-offline" class="btn btn-secondary">Bán hàng Offline</button><?php endif; ?>
      </div>
    </details>
    <div id="service-picker" style="display:none;margin-top:8px;" class="card">
      <label style="font-size:13px;font-weight:600;display:block;margin-bottom:6px;">Chọn dịch vụ để thêm vào đơn</label>
      <select id="service-select" class="input">
        <option value="">— Đang tải danh sách dịch vụ —</option>
      </select>
    </div>
    <div id="promotions-panel" style="display:none;margin-top:8px;" class="card"></div>
    <div id="gift-panel" style="display:none;margin-top:8px;" class="card"></div>
    <div id="qr-panel" style="display:none;margin-top:8px;text-align:center;" class="card"></div>
    <div id="batches-panel" style="display:none;margin-top:8px;" class="card"></div>
    <div id="offline-panel" style="display:none;margin-top:8px;" class="card"></div>
    </div>
  </div>

  <div class="card" style="height:fit-content;">
    <div id="pos-message"></div>

    <div class="field">
      <label>SĐT khách hàng (không bắt buộc)</label>
      <input type="text" id="customer-phone" class="input" placeholder="09xxxxxxxx">
      <div id="customer-info" class="muted" style="font-size:12px;margin-top:4px;"></div>
    </div>

    <div class="field">
      <label>Hình thức thanh toán</label>
      <select id="payment-method" class="input">
        <option value="CASH">Tiền mặt</option>
        <option value="BANK_TRANSFER">Chuyển khoản</option>
        <option value="CARD">Quẹt thẻ</option>
        <option value="QR_CODE">Quét mã QR</option>
      </select>
      <label style="font-weight:400;font-size:13px;margin-top:6px;display:flex;gap:6px;align-items:center;">
        <input type="checkbox" id="split-toggle"> Chia nhiều hình thức (vd: một phần tiền mặt, một phần chuyển khoản)
      </label>
      <div id="split-fields" style="display:none;margin-top:8px;">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;">
          <div><span class="muted" style="font-size:11px;">Tiền mặt</span><input type="number" min="0" class="input split-in" data-method="CASH" placeholder="0"></div>
          <div><span class="muted" style="font-size:11px;">Chuyển khoản</span><input type="number" min="0" class="input split-in" data-method="BANK_TRANSFER" placeholder="0"></div>
          <div><span class="muted" style="font-size:11px;">Quẹt thẻ</span><input type="number" min="0" class="input split-in" data-method="CARD" placeholder="0"></div>
          <div><span class="muted" style="font-size:11px;">Quét mã QR</span><input type="number" min="0" class="input split-in" data-method="QR_CODE" placeholder="0"></div>
        </div>
        <div id="split-info" class="muted" style="font-size:12px;margin-top:6px;"></div>
        <button type="button" id="split-fill" class="btn btn-secondary" style="padding:3px 10px;font-size:12px;margin-top:4px;">Điền phần còn lại vào ô đang chọn ở trên</button>
      </div>
    </div>

    <details id="pos-more-options" open>
      <summary>Chiết khấu, mã giảm giá, giao hàng, ghi chú…</summary>
    <div class="field">
      <label>Chiết khấu đơn (F6, không bắt buộc)</label>
      <div style="display:flex;gap:8px;">
        <input type="number" min="0" id="manual-discount-value" class="input" placeholder="0" style="flex:1;">
        <select id="manual-discount-type" aria-label="Giảm theo số tiền hay phần trăm" class="input" style="max-width:90px;">
          <option value="AMOUNT">VNĐ</option>
          <option value="PERCENT">%</option>
        </select>
      </div>
    </div>

    <div class="field">
      <label>Mã giảm giá (không bắt buộc)</label>
      <div style="display:flex;gap:8px;">
        <input type="text" id="coupon-input" class="input" placeholder="vd: SALE10" style="text-transform:uppercase;">
        <button type="button" id="coupon-apply-btn" class="btn btn-secondary" style="white-space:nowrap;">Áp dụng</button>
      </div>
      <div id="coupon-message" style="font-size:12px;margin-top:4px;"></div>
    </div>

    <div class="field">
      <label><input type="checkbox" id="delivery-toggle"> Giao hàng</label>
      <div id="delivery-fields" style="display:none;margin-top:8px;">
        <input type="text" id="delivery-address" class="input" placeholder="Địa chỉ giao hàng" style="margin-bottom:8px;">
        <input type="number" min="0" id="shipping-fee" class="input" placeholder="Phí giao hàng (VNĐ)">
      </div>
    </div>

    <?php if ($orderSources): ?>
    <div class="field">
      <label>Nguồn đơn hàng (khách đặt qua đâu)</label>
      <select id="order-source" class="input">
        <option value="">— Không chọn —</option>
        <?php foreach ($orderSources as $s): ?>
          <option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php endif; ?>

    <div class="field">
      <label>Ghi chú đơn hàng</label>
      <input type="text" id="order-note" class="input" placeholder="Ghi chú cho đơn hàng này...">
    </div>

    <div class="field">
      <label>Tags đơn hàng (cách nhau bằng dấu phẩy)</label>
      <input type="text" id="order-tags" class="input" placeholder="vd: khach quen, giao gap">
    </div>
    </details>

    <div style="display:flex;justify-content:space-between;font-size:14px;margin-bottom:4px;">
      <span>Tạm tính</span>
      <span id="cart-subtotal">0</span>
    </div>
    <div style="display:flex;justify-content:space-between;font-size:14px;margin-bottom:4px;color:#dc2626;">
      <span>Chiết khấu</span>
      <span id="coupon-discount">0</span>
    </div>
    <div id="discount-capped-note" class="muted" style="font-size:12px;margin:-4px 0 8px;display:none;">⚠ Đã giới hạn tối đa 50% giá trị đơn hàng</div>
    <div style="display:flex;justify-content:space-between;font-size:14px;margin-bottom:8px;" id="shipping-fee-row">
      <span>Phí giao hàng</span>
      <span id="shipping-fee-display">0</span>
    </div>
    <div id="pos-pay-bar">
      <div class="pay-total">
        <span>Tổng tiền</span>
        <span id="cart-total">0</span>
      </div>
      <button id="checkout-btn" class="btn" <?= $branchId ? '' : 'disabled' ?>>Thanh toán <span class="kbd-hint">(F1)</span></button>
    </div>

    <div class="field">
      <label><input type="checkbox" id="partial-payment-toggle"> Cho khách nợ một phần</label>
      <div id="partial-payment-fields" style="display:none;margin-top:8px;">
        <input type="number" min="0" id="paid-amount" class="input" placeholder="Khách trả trước (VNĐ)">
        <p class="muted" style="font-size:11px;margin:4px 0 0;">Chỉ áp dụng khi đã chọn khách hàng (nhập SĐT) — phần còn lại sẽ ghi vào công nợ khách hàng.</p>
      </div>
    </div>

    <div class="field">
      <label>Tiền khách đưa <span class="kbd-hint">(F2)</span></label>
      <input type="number" min="0" id="cash-given" class="input" placeholder="0">
      <div id="cash-suggestions" style="display:none;gap:6px;margin-top:6px;flex-wrap:wrap;"></div>
    </div>
    <div style="display:flex;justify-content:space-between;font-size:14px;margin-bottom:16px;">
      <span>Tiền thối lại</span>
      <span id="cash-change" style="font-weight:600;">0</span>
    </div>

    <button id="draft-btn" class="btn btn-secondary" style="width:100%;padding:10px;font-weight:600;margin-top:8px;" <?= $branchId ? '' : 'disabled' ?>>Đặt hàng — xử lý sau (chưa thu tiền, chưa giao)</button>
    <p class="muted kbd-hint" style="font-size:11px;margin-top:8px;text-align:center;">
      F1 Thanh toán · F2 Tiền khách đưa · F3 Tìm sản phẩm · F4 SĐT khách · F6 Chiết khấu · F7 Đổi hình thức TT · F8 Khuyến mại · F9 Thêm dịch vụ · Alt+1 In đơn gần nhất
    </p>
  </div>
</div>

<script>
const csrfToken = <?= json_encode(csrfToken()) ?>;
const requireCustomerPhone = <?= json_encode(getSetting('require_customer_phone', '0') === '1') ?>;
const autoPrintReceipt = <?= json_encode(getSetting('auto_print_receipt', '0') === '1') ?>;
const suggestCashAmounts = <?= json_encode(getSetting('suggest_cash_amounts', '0') === '1') ?>;
const defaultDiscountUnit = <?= json_encode(getSetting('default_discount_unit', 'AMOUNT')) ?>;
const khuyenMai = <?= json_encode($khuyenMai) ?>;   // da sap theo % giam giam dan
const roundTotal = <?= json_encode(getSetting('round_total', '0') === '1') ?>;
const bankCode = <?= json_encode(getSetting('bank_code', '')) ?>;
const bankAccount = <?= json_encode(getSetting('bank_account', '')) ?>;
const bankAccountName = <?= json_encode(getSetting('bank_account_name', '')) ?>;
const showColStt = <?= json_encode($showColStt) ?>;
const showColSku = <?= json_encode($showColSku) ?>;
let lastOrderId = null;
function on(id, ev, fn) { const el = document.getElementById(id); if (el) el.addEventListener(ev, fn); }

const displayChannel = ('BroadcastChannel' in window) ? new BroadcastChannel('qlbh2_pos_display') : null;
let qrShownForDisplay = false;
let payRef = null;        // ma thanh toan TTxxxxxx cua don dang lap (doi sau moi lan thanh toan)
let qrPollTimer = null;
let qrReceived = 0;

// ===== Bán hàng Offline =====
// Khi mất mạng (thật sự mất kết nối, hoặc bật tay để test), đơn hàng được lưu tạm vào
// localStorage thay vì gọi pos_checkout.php ngay. Khi có mạng trở lại, tự động đồng bộ lần lượt
// từng đơn lên server theo đúng thứ tự đã tạo.
const OFFLINE_QUEUE_KEY = 'qlbh2_offline_queue_' + <?= json_encode((int) $branchId) ?>;
let forceOfflineMode = false;
let isSyncing = false;

function isOfflineMode() { return forceOfflineMode || !navigator.onLine; }

function getOfflineQueue() {
  try { return JSON.parse(localStorage.getItem(OFFLINE_QUEUE_KEY) || '[]'); } catch (e) { return []; }
}
function saveOfflineQueue(queue) {
  try { localStorage.setItem(OFFLINE_QUEUE_KEY, JSON.stringify(queue)); } catch (e) {}
}
function addToOfflineQueue(payload) {
  const queue = getOfflineQueue();
  queue.push({ tong: (payload.items || []).reduce((s, it) => s + it.quantity * it.unit_price, 0), localId: 'off_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8), createdAt: new Date().toISOString(), payload, error: null });
  saveOfflineQueue(queue);
}
function removeFromOfflineQueue(localId) {
  saveOfflineQueue(getOfflineQueue().filter(q => q.localId !== localId));
}

function updateOfflineBanner() {
  const queue = getOfflineQueue();
  const banner = document.getElementById('offline-banner');
  const shouldShow = isOfflineMode() || queue.length > 0;
  banner.style.display = shouldShow ? 'block' : 'none';
  document.getElementById('offline-queue-count').textContent = queue.length ? `(${queue.length} đơn đang chờ đồng bộ)` : '';
}

// Gui 1 don dang cho len may chu. Token csrf phai lay cua phien HIEN TAI: don co the duoc luu tu phien
// dang nhap truoc (het phien, dang nhap lai) - gui token cu thi may chu tu choi mai mai.
// Tra ve true neu gui tiep duoc don ke, false neu phai dung (mat mang / het phien dang nhap).
async function guiDonOffline(item, extra) {
  let r, data;
  try {
    r = await fetch('pos_checkout.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ ...item.payload, ...(extra || {}), csrf: csrfToken, offline: true }),
    });
    data = await r.json();
  } catch (e) { return false; }
  if (r.status === 403) return false;
  if (data.error) {
    saveOfflineQueue(getOfflineQueue().map(q => q.localId === item.localId ? { ...q, error: data.error, trung: !!data.duplicate } : q));
  } else {
    removeFromOfflineQueue(item.localId);
  }
  return true;
}

async function syncOfflineQueue() {
  if (isSyncing || isOfflineMode()) return;
  isSyncing = true;
  for (const item of getOfflineQueue()) {
    if (!(await guiDonOffline(item))) break;
  }
  isSyncing = false;
  updateOfflineBanner();
  if (document.getElementById('offline-panel').style.display !== 'none') renderOfflinePanel();
}

// Danh sach don cho dong bo: don bi may chu tu choi (het hang, nghi trung...) phai co cach xu ly, khong ket lai mai.
function renderOfflinePanel() {
  const panel = document.getElementById('offline-panel');
  panel.style.display = 'block';
  const queue = getOfflineQueue();
  if (!queue.length) {
    panel.innerHTML = `<div class="muted">${forceOfflineMode ? 'Đã bật chế độ Offline — đơn hàng thanh toán từ giờ sẽ lưu tạm trên máy này.' : 'Không có đơn nào đang chờ đồng bộ.'}</div>`;
    return;
  }
  panel.innerHTML = '<b style="font-size:13px;">Đơn hàng đang chờ đồng bộ:</b>' + queue.map(q => `
    <div style="padding:6px 0;border-top:1px solid #f1f5f9;font-size:13px;">
      ${new Date(q.createdAt).toLocaleString('vi-VN')} — ${q.payload.items.length} sản phẩm${q.tong ? ', tiền hàng ' + formatMoney(q.tong) : ''}
      ${q.error ? `<div style="color:#dc2626;">Lỗi lần trước: ${escapeHtml(q.error)}</div>` : ''}
      ${q.error ? `<div style="margin-top:4px;display:flex;gap:6px;">
        <button type="button" class="btn btn-secondary off-act" data-id="${escapeHtml(q.localId)}" data-act="${q.trung ? 'van-tao' : 'gui'}" style="padding:2px 10px;font-size:12px;">${q.trung ? 'Không trùng, vẫn tạo đơn' : 'Gửi lại'}</button>
        <button type="button" class="btn btn-secondary off-act" data-id="${escapeHtml(q.localId)}" data-act="bo" style="padding:2px 10px;font-size:12px;color:#b91c1c;">Bỏ đơn này</button></div>` : ''}
    </div>`).join('');
  panel.querySelectorAll('.off-act').forEach(b => b.addEventListener('click', async () => {
    const item = getOfflineQueue().find(q => q.localId === b.dataset.id);
    if (!item) { renderOfflinePanel(); return; }
    if (b.dataset.act === 'bo') {
      if (!confirm('Bỏ hẳn đơn này? Đơn sẽ KHÔNG được ghi vào hệ thống (doanh thu, tồn kho không tính đơn này).')) return;
      removeFromOfflineQueue(item.localId);
    } else {
      if (isSyncing || isOfflineMode()) { alert('Đang mất mạng hoặc đang đồng bộ, vui lòng thử lại sau.'); return; }
      isSyncing = true; b.disabled = true;
      const ok = await guiDonOffline(item, b.dataset.act === 'van-tao' ? { confirm_duplicate: true } : null);
      isSyncing = false;
      if (!ok) alert('Chưa gửi được: mất kết nối hoặc phiên đăng nhập đã hết hạn. Hãy tải lại trang rồi thử lại.');
    }
    updateOfflineBanner();
    renderOfflinePanel();
  }));
}

window.addEventListener('online', () => { updateOfflineBanner(); syncOfflineQueue(); });
window.addEventListener('offline', () => { updateOfflineBanner(); });
function taoKhoaDon() {
  return (self.crypto && crypto.randomUUID) ? crypto.randomUUID() : String(Date.now()) + Math.random().toString(36).slice(2);
}
function makeEmptyOrder() {
  return {
    // Khoa chong tao trung va ma chuyen khoan la cua RIENG tung don: dung chung giua cac tab thi don
    // thu hai co the bi may chu tra ve don thu nhat, hoac tien chuyen khoan gan nham don.
    idemKey: taoKhoaDon(), payRef: null, qrReceived: 0, qrShown: false, priceMap: {},
    cart: [], customerPhone: '', customerId: null, customerPoints: 0, loyaltyDiscountPercent: 0, paymentMethod: 'CASH',
    manualDiscountType: defaultDiscountUnit, manualDiscountValue: '', appliedCoupon: null, couponInput: '',
    isDelivery: false, deliveryAddress: '', shippingFee: '', note: '', tags: '', cashGiven: '',
    partialPayment: false, paidAmount: '', sourceId: '', split: false, splitVals: {},
  };
}

let orders = [makeEmptyOrder()];
let currentOrderIndex = 0;
let cart = orders[0].cart;

function saveCurrentOrderState() {
  const o = orders[currentOrderIndex];
  o.customerPhone = document.getElementById('customer-phone').value;
  o.priceMap = currentPriceMap;
  o.payRef = payRef; o.qrReceived = qrReceived; o.qrShown = qrShownForDisplay;
  o.customerId = currentCustomerId;
  o.customerPoints = currentCustomerPoints;
  o.loyaltyDiscountPercent = currentLoyaltyDiscountPercent;
  o.paymentMethod = document.getElementById('payment-method').value;
  o.manualDiscountType = document.getElementById('manual-discount-type').value;
  o.manualDiscountValue = document.getElementById('manual-discount-value').value;
  o.appliedCoupon = appliedCoupon;
  o.couponInput = document.getElementById('coupon-input').value;
  o.isDelivery = document.getElementById('delivery-toggle').checked;
  o.deliveryAddress = document.getElementById('delivery-address').value;
  o.shippingFee = document.getElementById('shipping-fee').value;
  o.note = document.getElementById('order-note').value;
  o.tags = document.getElementById('order-tags').value;
  o.sourceId = document.getElementById('order-source') ? document.getElementById('order-source').value : '';
  o.cashGiven = document.getElementById('cash-given').value;
  o.partialPayment = document.getElementById('partial-payment-toggle').checked;
  o.paidAmount = document.getElementById('paid-amount').value;
  o.split = document.getElementById('split-toggle').checked;
  o.splitVals = {};
  document.querySelectorAll('.split-in').forEach(i => { o.splitVals[i.dataset.method] = i.value; });
}

function loadOrderState(idx) {
  const o = orders[idx];
  cart = o.cart;
  currentPriceMap = o.priceMap || {};
  stopQrPolling();
  const qrPanel = document.getElementById('qr-panel');
  qrPanel.style.display = 'none'; qrPanel.innerHTML = '';
  payRef = o.payRef; qrReceived = o.qrReceived; qrShownForDisplay = false;
  currentCustomerId = o.customerId;
  currentCustomerPoints = o.customerPoints;
  currentLoyaltyDiscountPercent = o.loyaltyDiscountPercent || 0;
  appliedCoupon = o.appliedCoupon;
  document.getElementById('customer-phone').value = o.customerPhone;
  document.getElementById('customer-info').textContent = '';
  document.getElementById('payment-method').value = o.paymentMethod;
  document.getElementById('manual-discount-type').value = o.manualDiscountType;
  document.getElementById('manual-discount-value').value = o.manualDiscountValue;
  document.getElementById('coupon-input').value = o.couponInput;
  document.getElementById('coupon-message').textContent = '';
  document.getElementById('delivery-toggle').checked = o.isDelivery;
  document.getElementById('delivery-fields').style.display = o.isDelivery ? 'block' : 'none';
  document.getElementById('delivery-address').value = o.deliveryAddress;
  document.getElementById('shipping-fee').value = o.shippingFee;
  document.getElementById('order-note').value = o.note;
  document.getElementById('order-tags').value = o.tags;
  if (document.getElementById('order-source')) document.getElementById('order-source').value = o.sourceId || '';
  document.getElementById('cash-given').value = o.cashGiven;
  document.getElementById('partial-payment-toggle').checked = o.partialPayment;
  document.getElementById('paid-amount').value = o.paidAmount;
  document.getElementById('partial-payment-fields').style.display = o.partialPayment ? 'block' : 'none';
  document.getElementById('split-toggle').checked = !!o.split;
  document.getElementById('split-fields').style.display = o.split ? 'block' : 'none';
  document.querySelectorAll('.split-in').forEach(i => { i.value = (o.splitVals || {})[i.dataset.method] || ''; });
  document.getElementById('pos-message').innerHTML = '';
  renderCart();
  if (o.qrShown) hienQr();
  if (String(o.customerPhone).trim().length >= 6) traCuuKhach();
}

function renderTabs() {
  const el = document.getElementById('order-tabs');
  el.innerHTML = orders.map((o, i) => `
    <span class="order-tab" data-idx="${i}" style="display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:6px;cursor:pointer;font-size:13px;font-weight:600;
      background:${i === currentOrderIndex ? '#2563eb' : '#f1f5f9'};color:${i === currentOrderIndex ? '#fff' : '#334155'};">
      Đơn ${i + 1}${o.cart.length ? ' (' + o.cart.length + ')' : ''}
      ${orders.length > 1 ? `<span class="order-tab-close" data-idx="${i}" style="opacity:.7;">×</span>` : ''}
    </span>`).join('') + `<span id="order-tab-add" style="display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:6px;background:#f1f5f9;cursor:pointer;font-weight:700;">+</span>`;

  el.querySelectorAll('.order-tab').forEach(tab => {
    tab.addEventListener('click', (e) => {
      if (e.target.classList.contains('order-tab-close')) return;
      const idx = parseInt(tab.dataset.idx, 10);
      if (idx === currentOrderIndex) return;
      saveCurrentOrderState();
      currentOrderIndex = idx;
      loadOrderState(idx);
    });
  });
  el.querySelectorAll('.order-tab-close').forEach(btn => {
    btn.addEventListener('click', (e) => {
      e.stopPropagation();
      const idx = parseInt(btn.dataset.idx, 10);
      if (orders[idx].cart.length && !confirm('Đơn này còn sản phẩm chưa thanh toán, đóng và bỏ đơn này?')) return;
      // Dong mot tab KHAC tab dang mo: phai luu tab dang mo truoc, neu khong SDT/chiet khau/ghi chu dang go bi mat.
      if (idx !== currentOrderIndex) saveCurrentOrderState();
      orders.splice(idx, 1);
      if (idx < currentOrderIndex || currentOrderIndex >= orders.length) currentOrderIndex--;
      loadOrderState(currentOrderIndex);
    });
  });
  document.getElementById('order-tab-add').addEventListener('click', () => {
    saveCurrentOrderState();
    orders.push(makeEmptyOrder());
    currentOrderIndex = orders.length - 1;
    loadOrderState(currentOrderIndex);
  });
}

const searchInput = document.getElementById('search-input');
const searchResults = document.getElementById('search-results');
let searchTimer = null;
let currentPriceMap = {};   // bang gia rieng cua nhom khach: {'ma_sp:ma_bien_the': gia}
let currentCustomerId = null;
let currentCustomerPoints = 0;
let currentLoyaltyDiscountPercent = 0;

const customerPhoneInput = document.getElementById('customer-phone');
let phoneTimer = null;
customerPhoneInput.addEventListener('input', () => {
  clearTimeout(phoneTimer);
  currentPriceMap = {};
  currentCustomerId = null;
  currentCustomerPoints = 0;
  currentLoyaltyDiscountPercent = 0;
  document.getElementById('customer-info').textContent = '';
  tinhLaiGiaGio();
  if (customerPhoneInput.value.trim().length < 6) return;
  phoneTimer = setTimeout(traCuuKhach, 400);
});

function traCuuKhach() {
  clearTimeout(phoneTimer);
  const phone = customerPhoneInput.value.trim();
  const don = orders[currentOrderIndex];
  fetch('customer_lookup.php?phone=' + encodeURIComponent(phone))
    .then(r => r.json())
    .then(data => {
      // Tra loi ve tre: da go so khac hoac da chuyen sang don khac thi bo qua, tranh gan nham khach.
      if (orders[currentOrderIndex] !== don || customerPhoneInput.value.trim() !== phone) return;
      const infoEl = document.getElementById('customer-info');
      if (data.found) {
        currentPriceMap = data.bang_gia || {};
        currentCustomerId = data.id;
        currentCustomerPoints = data.loyalty_points;
        currentLoyaltyDiscountPercent = data.loyalty_discount_percent || 0;
        infoEl.innerHTML = renderCustomerInfo(data);
        const addLast = document.getElementById('add-last-order');
        if (addLast) addLast.addEventListener('click', () => {
          (data.lan_truoc || []).forEach(it => { addToCart(it.id, null, it.name, it.price, it.sku); const c = cart.find(x => x.key === it.id + ':'); if (c) c.qty = it.qty; });
          renderCart();
        });
      } else {
        infoEl.textContent = 'Khách hàng mới';
      }
      tinhLaiGiaGio();
    })
    .catch(() => {});
}

function giaCho(id, variantId, giaLe) {
  const g = currentPriceMap[id + ':' + (variantId ?? '')];
  return g !== undefined ? parseFloat(g) : giaLe;
}
// Doi khach thi doi gia cac mon da co trong gio theo bang gia cua khach do (mon nao da sua gia tay thi giu nguyen).
function tinhLaiGiaGio() {
  cart.forEach(c => {
    const g = giaCho(c.id, c.variantId, c.retail);
    if (c.price === c.basePrice) c.price = g;
    c.basePrice = g;
  });
  renderCart();
}

searchInput.addEventListener('input', () => {
  clearTimeout(searchTimer);
  const q = searchInput.value.trim();
  if (!q) { searchResults.style.display = 'none'; return; }
  searchTimer = setTimeout(() => doSearch(q), 250);
});

// Tieng bip phan biet quet thanh cong (1 tieng cao, ngan) voi quet ra nhieu ket qua trung
// (2 tieng thap, canh bao) - dung Web Audio API, khong can file am thanh rieng. Truoc day ca
// 2 truong hop deu im lang nhu nhau, nhan vien ban ron de khong nhan ra hang CHUA duoc them
// vao gio khi ma vach trung nhieu san pham.
function _playBeep(freq, durationMs) {
  try {
    const ctx = new (window.AudioContext || window.webkitAudioContext)();
    const osc = ctx.createOscillator();
    const gain = ctx.createGain();
    osc.connect(gain);
    gain.connect(ctx.destination);
    osc.frequency.value = freq;
    gain.gain.value = 0.15;
    osc.start();
    setTimeout(() => { osc.stop(); ctx.close(); }, durationMs);
  } catch (e) { /* trinh duyet khong ho tro Web Audio - bo qua, khong anh huong luong ban hang */ }
}
function beepThanhCong() { _playBeep(1200, 90); }
function beepCanhBaoTrungMa() {
  _playBeep(400, 120);
  setTimeout(() => _playBeep(400, 120), 160);
}

// Máy quét mã vạch (hoặc camera, xem scanCode bên dưới) gõ nhanh mã rồi tự bấm Enter — bắt
// sự kiện này để tự thêm đúng 1 sản phẩm khớp mã vào giỏ hàng ngay, không cần chọn bằng chuột.
searchInput.addEventListener('keydown', (e) => {
  if (e.key !== 'Enter') return;
  e.preventDefault();
  clearTimeout(searchTimer);
  const q = searchInput.value.trim();
  if (!q) return;
  // Xoa o tim NGAY: quet lien tiep 2 mon ma cho may chu tra loi moi xoa thi ma thu hai bi noi vao ma thu nhat.
  searchInput.value = '';
  searchResults.style.display = 'none';
  scanCode(q);
});

// Dung chung cho ca may quet gun (Enter o tren) va camera (xem openScanner ben duoi) - 1 noi
// duy nhat xu ly logic khop ma, tranh trung lap code giua 2 duong.
function scanCode(q) {
  fetch('pos_search.php?q=' + encodeURIComponent(q))
    .then(r => r.json())
    .then(data => {
      // Uu tien mon trung khop tuyet doi SKU hoac ma vach (may chu danh dau 'khop').
      const khop = data.filter(p => p.khop);
      const p = khop.length === 1 ? khop[0] : (data.length === 1 ? data[0] : null);
      if (p) {
        addToCart(p.id, p.variant_id, p.name, parseFloat(p.sell_price), p.sku, p.scale_qty);
        beepThanhCong();
        return;
      }
      // Khong co, hoac ra NHIEU ket qua ma khong mon nao trung khop - CHUA co gi duoc them vao gio
      // hang. Phai canh bao ro (khac han tieng bip thanh cong) de nhan vien khong quet tiep mon ke.
      beepCanhBaoTrungMa();
      if (!searchInput.value.trim()) { searchInput.value = q; doSearch(q); }
    })
    .catch(() => {
      beepCanhBaoTrungMa();
      if (!searchInput.value.trim()) searchInput.value = q;
    });
}

function renderSearchItems(data, hint) {
  searchResults.innerHTML = (hint ? '<div class="muted" style="padding:6px 12px;font-size:12px;border-bottom:1px solid #f1f5f9;">' + hint + '</div>' : '') + data.map((p, i) => `
    <div class="search-item" data-i="${i}"
         style="padding:8px 12px;font-size:14px;cursor:pointer;display:flex;justify-content:space-between;">
      <span>${escapeHtml(p.name)} <span class="muted" style="font-family:monospace;font-size:12px;">(${escapeHtml(p.sku)})</span></span>
      <span class="muted">${formatMoney(giaCho(p.id, p.variant_id, p.sell_price))} · Tồn: ${fmtQty(p.qty)}</span>
    </div>`).join('');
  searchResults.style.display = 'block';
  searchResults.querySelectorAll('.search-item').forEach(el => {
    el.addEventListener('mouseenter', () => el.style.background = '#f8fafc');
    el.addEventListener('mouseleave', () => el.style.background = '#fff');
    el.addEventListener('click', () => {
      const p = data[parseInt(el.dataset.i, 10)];
      addToCart(p.id, p.variant_id, p.name, parseFloat(p.sell_price), p.sku, p.scale_qty);
      searchInput.value = '';
      searchResults.style.display = 'none';
    });
  });
}

function doSearch(q) {
  fetch('pos_search.php?q=' + encodeURIComponent(q))
    .then(r => r.json())
    .then(data => {
      if (searchInput.value.trim() !== q) return;   // da go tiep / da chon xong
      if (data.length) { renderSearchItems(data, ''); return; }
      // Khong ra gi: thu goi y ten gan giong (go sai chinh ta, thieu dau)
      fetch('pos_search.php?fuzzy=1&q=' + encodeURIComponent(q))
        .then(r => r.json())
        .then(sug => {
          if (searchInput.value.trim() !== q) return;
          if (!sug.length) { searchResults.style.display = 'none'; return; }
          renderSearchItems(sug, 'Không thấy &quot;' + escapeHtml(q) + '&quot; — có phải bạn muốn tìm:');
        })
        .catch(() => { searchResults.style.display = 'none'; });
    });
}

// Khach quen: tom tat nhanh cho thu ngan (ten, no, diem, lan mua cuoi, mon hay mua, nut them mon lan truoc)
function renderCustomerInfo(data) {
  let h = '<b>' + escapeHtml(data.name) + '</b>' + (data.group_name ? ' · Nhóm: ' + escapeHtml(data.group_name) : '') + ' · Điểm: ' + data.loyalty_points
    + (currentLoyaltyDiscountPercent > 0 ? ' · CK thân thiết: ' + currentLoyaltyDiscountPercent + '%' : '')
    + (data.price_list_id ? ' · Bảng giá riêng' : '');
  if (data.no > 0) h += '<div style="color:#dc2626;font-weight:600;">Đang nợ ' + formatMoney(data.no) + '</div>';
  if (data.so_don > 0) h += '<div>Đã mua ' + data.so_don + ' đơn, gần nhất ' + escapeHtml(data.lan_cuoi || '') + '</div>';
  if ((data.hay_mua || []).length) h += '<div>Hay mua: ' + data.hay_mua.map(escapeHtml).join(', ') + '</div>';
  if (data.hay_tra) h += '<div>Thường trả: <b>' + escapeHtml(data.hay_tra.label) + '</b> (' + data.hay_tra.n + '/' + data.hay_tra.tong + ' đơn) · TB ' + formatMoney(data.hay_tra.tb) + '/đơn</div>';
  if ((data.lan_truoc || []).length) h += '<button type="button" id="add-last-order" class="btn btn-secondary" style="padding:2px 10px;font-size:12px;margin-top:4px;">＋ Thêm các món lần trước (' + data.lan_truoc.length + ')</button>';
  return h;
}

// Thong ke so luong moi dong cua tung san pham (de canh bao go nham 100 thay vi 10)
const prodStats = {};
function loadProdStats(id) {
  if (id in prodStats) return;
  prodStats[id] = null;
  fetch('pos_goi_y.php?ids=' + id).then(r => r.json()).then(j => { prodStats[id] = j[String(id)] || false; }).catch(() => { delete prodStats[id]; });
}
function warnQty(c, v) {
  const st = prodStats[c.id];
  const limit = st && st.n >= 3 ? Math.max(3 * st.mx, 10 * st.tb, 20) : 100;
  if (v > limit) {
    return 'Số lượng ' + fmtQty(v) + ' của "' + c.name + '" lớn hơn nhiều so với bình thường'
      + (st && st.n >= 3 ? ' (thường ~' + fmtQty(st.tb) + ', nhiều nhất ' + fmtQty(st.mx) + ' mỗi lần)' : '') + '.\nBạn có gõ nhầm không? Bấm OK để giữ nguyên số này.';
  }
  return '';
}
function warnPrice(c, p) {
  const b = c.basePrice;
  if (b > 0 && (p < b * 0.5 || p > b * 2)) {
    return 'Giá ' + formatMoney(p) + ' của "' + c.name + '" lệch hẳn so với giá thường ' + formatMoney(b) + '.\nBạn có gõ nhầm không? Bấm OK để giữ nguyên giá này.';
  }
  return '';
}

// Don dang gui len may chu; mon quet them trong luc cho duoc giu lai, khong thi mat theo don vua xong.
let donDangGui = null;
const hangCho = [];
function xongGuiDon() {
  const don = donDangGui;
  donDangGui = null;
  if (!hangCho.length) return;
  // Hang quet trong luc cho thuoc don vua gui (neu bi loi) hoac khach KE TIEP (neu da xong): khong bo vao gio
  // dang do cua mot khach khac.
  if (orders[currentOrderIndex] !== don && (cart.length || orders.includes(don))) {
    const thongBao = document.getElementById('pos-message').innerHTML;
    saveCurrentOrderState();
    if (orders.includes(don)) {
      currentOrderIndex = orders.indexOf(don);
    } else {
      orders.push(makeEmptyOrder());
      currentOrderIndex = orders.length - 1;
    }
    loadOrderState(currentOrderIndex);
    document.getElementById('pos-message').innerHTML = thongBao;
  }
  hangCho.splice(0).forEach(a => addToCart(...a));
}

function addToCart(id, variantId, name, giaLe, sku, addQty) {
  if (donDangGui && orders[currentOrderIndex] === donDangGui) { hangCho.push([id, variantId, name, giaLe, sku, addQty]); return; }
  giaLe = parseFloat(giaLe) || 0;
  const price = giaCho(id, variantId, giaLe);
  const key = id + ':' + (variantId ?? '');
  const existing = cart.find(c => c.key === key);
  const aq = parseFloat(addQty) > 0 ? parseFloat(addQty) : 1;   // hang can dien tu: so luong lay tu ma can
  if (existing) { existing.qty = Math.round((existing.qty + aq) * 1000) / 1000; } else { cart.push({ key, id, variantId, name, retail: giaLe, price, basePrice: price, sku: sku || '', qty: aq }); loadProdStats(id); }
  renderCart();
}

function renderCart() {
  const body = document.getElementById('cart-body');
  const colspan = 4 + (showColStt ? 1 : 0) + (showColSku ? 1 : 0);
  if (!cart.length) {
    body.innerHTML = `<tr id="cart-empty"><td colspan="${colspan}" class="text-center muted" style="padding:40px;">Đơn hàng chưa có sản phẩm</td></tr>`;
  } else {
    body.innerHTML = cart.map((c, i) => `
      <tr>
        ${showColStt ? `<td class="muted">${i + 1}</td>` : ''}
        ${showColSku ? `<td class="muted" style="font-family:monospace;font-size:12px;">${escapeHtml(c.sku || '')}</td>` : ''}
        <td>${escapeHtml(c.name)}</td>
        <td class="text-right"><input type="number" min="0" value="${c.price}" data-idx="${i}" class="price-input" title="Đổi giá bán hàng" style="width:90px;text-align:right;padding:4px;border:1px solid #cbd5e1;border-radius:6px;"></td>
        <td class="text-center"><input type="number" min="0.001" step="0.001" value="${c.qty}" data-idx="${i}" class="qty-input" style="width:70px;text-align:center;padding:4px;border:1px solid #cbd5e1;border-radius:6px;"></td>
        <td class="text-right" style="font-weight:600;">${formatMoney(c.price * c.qty)}</td>
        <td class="text-right"><a href="#" data-idx="${i}" class="remove-item" style="color:#ef4444;font-size:12px;">Xóa</a></td>
      </tr>`).join('');
    body.querySelectorAll('.qty-input').forEach(inp => {
      inp.addEventListener('change', () => {
        const idx = parseInt(inp.dataset.idx, 10);
        const nq = Math.round(Math.max(0.001, parseFloat(inp.value) || 1) * 1000) / 1000;
        const wq = warnQty(cart[idx], nq);
        if (wq && !confirm(wq)) { renderCart(); return; }
        cart[idx].qty = nq;
        renderCart();
      });
    });
    body.querySelectorAll('.price-input').forEach(inp => {
      inp.addEventListener('change', () => {
        const idx = parseInt(inp.dataset.idx, 10);
        const np = Math.max(0, parseFloat(inp.value) || 0);
        const wp = warnPrice(cart[idx], np);
        if (wp && !confirm(wp)) { renderCart(); return; }
        cart[idx].price = np;
        renderCart();
      });
    });
    body.querySelectorAll('.remove-item').forEach(a => {
      a.addEventListener('click', (e) => {
        e.preventDefault();
        cart.splice(parseInt(a.dataset.idx, 10), 1);
        renderCart();
      });
    });
  }
  renderTabs();
  updateTotals();
}

let appliedCoupon = null;

function getManualDiscount(subTotal) {
  const val = parseFloat(document.getElementById('manual-discount-value').value) || 0;
  const type = document.getElementById('manual-discount-type').value;
  const amount = type === 'PERCENT' ? subTotal * val / 100 : val;
  return Math.max(0, Math.min(amount, subTotal));
}


// Tu dien phi giao theo bieu phi khai bao o shipping_settings.php: do tu khoa khu vuc trong dia
// chi nguoi dung vua go. Chi dien khi o phi dang de trong hoac dang bang phi goi y truoc do -
// khong bao gio ghi de con so nhan vien da co y sua tay.
const shippingZones = <?= json_encode(json_decode(getSetting('shipping_zones', '[]'), true) ?: [], JSON_UNESCAPED_UNICODE) ?>;
const shippingDefaultFee = <?= (float) getSetting('shipping_default_fee', '0') ?>;
let lastSuggestedFee = null;

function boDau(s) {
  return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/g, 'd');
}

function phiTheoDiaChi(address) {
  const a = boDau(address);
  if (!a.trim()) return null;
  for (const z of shippingZones) {
    for (const kw of (z.keywords || [])) {
      if (kw && a.includes(boDau(kw))) return Number(z.fee) || 0;
    }
  }
  return shippingDefaultFee > 0 ? shippingDefaultFee : null;
}

function apDungPhiGoiY(addressEl, feeEl, onChange) {
  const fee = phiTheoDiaChi(addressEl.value);
  if (fee === null) return;
  const cur = parseFloat(feeEl.value) || 0;
  if (cur === 0 || (lastSuggestedFee !== null && cur === lastSuggestedFee)) {
    feeEl.value = fee;
    lastSuggestedFee = fee;
    if (onChange) onChange();
  }
}

(() => {
  const addr = document.getElementById('delivery-address');
  const fee = document.getElementById('shipping-fee');
  if (addr && fee) addr.addEventListener('input', () => apDungPhiGoiY(addr, fee, updateTotals));
})();

function getShippingFee() {
  if (!document.getElementById('delivery-toggle').checked) return 0;
  return parseFloat(document.getElementById('shipping-fee').value) || 0;
}

// Mot noi duy nhat tinh tong tien tren man hinh, CUNG CONG THUC voi pos_checkout.php (chiet khau tay + ma giam
// gia + khach than thiet + khuyen mai tu dong, tran 50%, lam tron nghin dong neu bat, roi moi cong phi giao).
function tinhTong() {
  const subTotal = cart.reduce((s, c) => s + c.price * c.qty, 0);
  const km = khuyenMai.find(k => subTotal >= k.min);
  const xin = getManualDiscount(subTotal) + giamTheoMa(subTotal)
    + subTotal * currentLoyaltyDiscountPercent / 100 + (km ? subTotal * km.pct / 100 : 0);
  const discount = Math.min(subTotal * 0.5, xin);
  let hang = Math.max(0, subTotal - discount);
  if (roundTotal) hang = Math.round(hang / 1000) * 1000;
  const shippingFee = getShippingFee();
  return { subTotal, discount, xin, shippingFee, total: hang + shippingFee };
}
function giamTheoMa(subTotal) {
  if (!appliedCoupon || subTotal < appliedCoupon.min) return 0;
  return Math.min(subTotal, appliedCoupon.type === 'PERCENT' ? subTotal * appliedCoupon.value / 100 : appliedCoupon.value);
}
function veThongBaoMa(subTotal) {
  if (!appliedCoupon) return;
  const el = document.getElementById('coupon-message');
  const du = subTotal >= appliedCoupon.min;
  el.style.color = du ? '#059669' : '#d97706';
  el.textContent = du ? `Đã áp dụng mã ${appliedCoupon.code}, giảm ${formatMoney(giamTheoMa(subTotal))}`
    : `Mã ${appliedCoupon.code} chỉ giảm cho đơn từ ${formatMoney(appliedCoupon.min)} — đơn này chưa đủ`;
}

function updateTotals() {
  const { subTotal, discount, xin: discountRequested, shippingFee, total } = tinhTong();
  veThongBaoMa(subTotal);
  document.getElementById('cart-subtotal').textContent = formatMoney(subTotal);
  document.getElementById('coupon-discount').textContent = formatMoney(discount);
  document.getElementById('discount-capped-note').style.display = discountRequested > discount + 0.5 ? 'block' : 'none';
  document.getElementById('shipping-fee-display').textContent = formatMoney(shippingFee);
  document.getElementById('cart-total').textContent = formatMoney(total);
  renderCashSuggestions(total);
  updateChange();
  const qrImg = document.getElementById('qr-img');
  if (qrImg && qrShownForDisplay) {   // gio hang doi thi so tien trong ma QR phai doi theo
    const st = qrState();
    if (qrImg.getAttribute('src') !== st.url) qrImg.src = st.url;
    document.getElementById('qr-amt').textContent = formatMoney(st.total) + ' đ';
    renderQrStatus();
  }
  if (displayChannel) {
    const qrInfo = (typeof qrShownForDisplay !== 'undefined' && qrShownForDisplay && typeof payRef !== 'undefined' && payRef && total > 0)
      ? { url: `https://img.vietqr.io/image/${bankCode}-${bankAccount}-compact2.png?amount=${Math.round(total)}&addInfo=${encodeURIComponent(payRef)}&accountName=${encodeURIComponent(bankAccountName)}`, ref: payRef, received: qrReceived }
      : null;
    displayChannel.postMessage({ cart, subTotal, discount, total, qr: qrInfo });
  }
}

function renderCashSuggestions(total) {
  const box = document.getElementById('cash-suggestions');
  if (!suggestCashAmounts || total <= 0) { box.style.display = 'none'; box.innerHTML = ''; return; }
  const rounds = [10000, 50000, 100000, 200000, 500000];
  const amounts = new Set([Math.ceil(total / 1000) * 1000]);
  rounds.forEach(r => { if (r >= total) amounts.add(Math.ceil(total / r) * r); });
  const list = Array.from(amounts).filter(a => a >= total).sort((a, b) => a - b).slice(0, 4);
  box.style.display = 'flex';
  box.innerHTML = list.map(a => `<button type="button" class="btn btn-secondary cash-suggest-btn" data-amt="${a}" style="padding:4px 10px;font-size:12px;">${formatMoney(a)}</button>`).join('');
  box.querySelectorAll('.cash-suggest-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      document.getElementById('cash-given').value = btn.dataset.amt;
      updateChange();
    });
  });
}

document.getElementById('manual-discount-value').addEventListener('input', updateTotals);
document.getElementById('manual-discount-type').addEventListener('change', updateTotals);
document.getElementById('shipping-fee').addEventListener('input', updateTotals);
document.getElementById('delivery-toggle').addEventListener('change', (e) => {
  document.getElementById('delivery-fields').style.display = e.target.checked ? 'block' : 'none';
  updateTotals();
});

function currentOrderTotal() { return tinhTong().total; }
function splitSum() {
  let sum = 0;
  document.querySelectorAll('.split-in').forEach(i => { sum += Math.max(0, parseFloat(i.value) || 0); });
  return sum;
}
function updateSplitInfo() {
  const el = document.getElementById('split-info');
  if (!document.getElementById('split-toggle').checked) { el.textContent = ''; return; }
  const total = currentOrderTotal(), sum = splitSum();
  if (sum <= 0) { el.textContent = 'Nhập số tiền khách trả theo từng hình thức. Tổng cần thu: ' + formatMoney(total); return; }
  if (sum >= total) el.textContent = 'Đã nhập ' + formatMoney(sum) + (sum > total ? ' — thối lại ' + formatMoney(sum - total) + ' (trừ vào tiền mặt)' : ' — đủ tiền');
  else el.textContent = 'Đã nhập ' + formatMoney(sum) + ' — còn thiếu ' + formatMoney(total - sum) + ' (ghi vào công nợ khách, cần nhập SĐT khách)';
}
function updateChange() {
  updateSplitInfo();
  const total = currentOrderTotal();
  const given = parseFloat(document.getElementById('cash-given').value) || 0;
  const change = given - Math.max(0, total);
  document.getElementById('cash-change').textContent = formatMoney(Math.max(0, change));
}
document.getElementById('cash-given').addEventListener('input', updateChange);

document.getElementById('coupon-apply-btn').addEventListener('click', () => {
  const code = document.getElementById('coupon-input').value.trim();
  const msgEl = document.getElementById('coupon-message');
  msgEl.textContent = '';
  if (!code) { appliedCoupon = null; updateTotals(); return; }

  const subTotal = cart.reduce((s, c) => s + c.price * c.qty, 0);
  fetch('coupon_check.php?code=' + encodeURIComponent(code) + '&sub_total=' + subTotal)
    .then(r => r.json())
    .then(data => {
      if (data.error) {
        appliedCoupon = null;
        msgEl.style.color = '#dc2626';
        msgEl.textContent = data.error;
      } else {
        appliedCoupon = { code: data.code, type: data.type, value: data.value, min: data.min };
      }
      updateTotals();
    });
});

function buildCheckoutPayload() {
  return {
    csrf: csrfToken,
    idem_key: orders[currentOrderIndex].idemKey,
    items: cart.map(c => ({ product_id: c.id, variant_id: c.variantId, quantity: c.qty, unit_price: c.price })),
    payment_method: document.getElementById('payment-method').value,
    customer_phone: document.getElementById('customer-phone').value,
    coupon_code: appliedCoupon ? appliedCoupon.code : null,
    manual_discount_type: document.getElementById('manual-discount-type').value,
    manual_discount_value: parseFloat(document.getElementById('manual-discount-value').value) || 0,
    is_delivery: document.getElementById('delivery-toggle').checked,
    delivery_address: document.getElementById('delivery-address').value,
    shipping_fee: getShippingFee(),
    note: document.getElementById('order-note').value,
    tags: document.getElementById('order-tags').value,
    source_id: document.getElementById('order-source') ? (parseInt(document.getElementById('order-source').value, 10) || null) : null,
    // O chon nhan vien chi hien voi ADMIN/MANAGER; thu ngan khong co o nay nen gui null va may
    // chu se ghi chinh nguoi dang dang nhap.
    sold_by_id: document.getElementById('sold-by') ? (parseInt(document.getElementById('sold-by').value, 10) || null) : null,
    paid_amount: document.getElementById('split-toggle').checked
      ? splitSum()
      : (document.getElementById('partial-payment-toggle').checked ? (parseFloat(document.getElementById('paid-amount').value) || 0) : null),
    pay_ref: (payRef && (qrShownForDisplay || qrReceived > 0)) ? payRef : null,
    payments: document.getElementById('split-toggle').checked ? (() => {
      const m = {};
      document.querySelectorAll('.split-in').forEach(i => { const v = parseFloat(i.value) || 0; if (v > 0) m[i.dataset.method] = v; });
      return m;
    })() : null,
  };
}

document.getElementById('split-toggle').addEventListener('change', (e) => {
  document.getElementById('split-fields').style.display = e.target.checked ? 'block' : 'none';
  updateSplitInfo();
});
document.querySelectorAll('.split-in').forEach(i => i.addEventListener('input', updateSplitInfo));
document.getElementById('split-fill').addEventListener('click', () => {
  const sel = document.getElementById('payment-method').value;
  const others = Array.from(document.querySelectorAll('.split-in')).filter(i => i.dataset.method !== sel)
    .reduce((s, i) => s + Math.max(0, parseFloat(i.value) || 0), 0);
  const target = document.querySelector('.split-in[data-method="' + sel + '"]');
  if (target) { target.value = Math.max(0, Math.round(currentOrderTotal() - others)) || ''; updateSplitInfo(); }
});
document.getElementById('partial-payment-toggle').addEventListener('change', (e) => {
  document.getElementById('partial-payment-fields').style.display = e.target.checked ? 'block' : 'none';
});

// Don `don` da xong: bo tab cua no. Trong luc cho may chu nguoi dung co the da sang tab khac - khong duoc xoa nham tab do.
function resetOrderAfterCheckout(don) {
  const idx = orders.indexOf(don);
  if (idx < 0) return;
  if (idx !== currentOrderIndex) {
    orders.splice(idx, 1);
    if (idx < currentOrderIndex) currentOrderIndex--;
    renderTabs();
    return;
  }
  if (orders.length > 1) {
    orders.splice(idx, 1);
    currentOrderIndex = Math.min(idx, orders.length - 1);
  } else {
    orders[0] = makeEmptyOrder();
    currentOrderIndex = 0;
  }
  loadOrderState(currentOrderIndex);
}

document.getElementById('checkout-btn').addEventListener('click', () => {
  const msgBox = document.getElementById('pos-message');
  msgBox.innerHTML = '';
  if (!cart.length || donDangGui) return;
  if (requireCustomerPhone && !document.getElementById('customer-phone').value.trim()) {
    msgBox.innerHTML = '<div class="alert alert-error">Vui lòng nhập SĐT khách hàng trước khi thanh toán (bắt buộc theo cấu hình bán hàng).</div>';
    return;
  }
  if (document.getElementById('split-toggle').checked) {
    const sum = splitSum(), total = currentOrderTotal();
    if (sum <= 0) {
      msgBox.innerHTML = '<div class="alert alert-error">Chọn "Chia nhiều hình thức" thì cần nhập số tiền ở ít nhất một ô.</div>';
      return;
    }
    if (sum < total - 0.5 && !document.getElementById('customer-phone').value.trim()) {
      msgBox.innerHTML = '<div class="alert alert-error">Số tiền khách trả còn thiếu nên cần nhập SĐT khách hàng để ghi công nợ.</div>';
      return;
    }
  }
  if (document.getElementById('partial-payment-toggle').checked && !document.getElementById('customer-phone').value.trim()) {
    msgBox.innerHTML = '<div class="alert alert-error">Cho khách nợ một phần cần nhập SĐT khách hàng để ghi công nợ đúng người.</div>';
    return;
  }

  const btn = document.getElementById('checkout-btn');
  const don = orders[currentOrderIndex];
  const payload = buildCheckoutPayload();
  const khachDua = parseFloat(document.getElementById('cash-given').value) || 0;

  if (isOfflineMode()) {
    addToOfflineQueue(payload);
    msgBox.innerHTML = '<div class="alert alert-success">Không có mạng — đã lưu đơn hàng tạm trên máy này, sẽ tự động đồng bộ khi có mạng trở lại.</div>';
    const successMsg = msgBox.innerHTML;
    resetOrderAfterCheckout(don);
    msgBox.innerHTML = successMsg;
    updateOfflineBanner();
    return;
  }

  btn.disabled = true;
  const nhanCu = btn.innerHTML;
  btn.textContent = 'Đang xử lý...';
  donDangGui = don;

  fetch('pos_checkout.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  })
    .then(r => r.json())
    .then(data => {
      if (data.duplicate) {
        // Don trung vua tao: hoi lai, dong y thi gui lai kem co xac nhan
        if (confirm(data.error + '\n\nVẫn tạo đơn mới?')) {
          const p2 = { ...payload, confirm_duplicate: true };
          return fetch('pos_checkout.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(p2) }).then(r => r.json());
        }
        return { error: 'Đã hủy, không tạo đơn trùng.' };
      }
      return data;
    })
    .then(data => {
      if (data.error) {
        msgBox.innerHTML = `<div class="alert alert-error">${escapeHtml(data.error)}</div>`;
      } else {
        msgBox.innerHTML = `<div class="alert alert-success">Đã tạo đơn hàng ${escapeHtml(data.code)} thành công! Tổng tiền <b>${formatMoney(data.total)}</b>${khachDua > data.total ? ', thối lại <b>' + formatMoney(khachDua - data.total) + '</b>' : ''}. <a href="order_print.php?id=${data.order_id}" target="_blank">In hóa đơn</a></div>`;
        lastOrderId = data.order_id;
        document.getElementById('qa-print-last') && (document.getElementById('qa-print-last').disabled = false);
        if (autoPrintReceipt) { window.open('order_print.php?id=' + data.order_id, '_blank'); }
        const successMsg = msgBox.innerHTML;
        resetOrderAfterCheckout(don);
        msgBox.innerHTML = successMsg;
      }
    })
    .catch(() => {
      // Mất mạng ngay lúc thanh toán: chuyển sang lưu offline thay vì báo lỗi mất luôn đơn.
      addToOfflineQueue(payload);
      msgBox.innerHTML = '<div class="alert alert-success">Không kết nối được máy chủ — đã lưu đơn hàng tạm trên máy này, sẽ tự động đồng bộ khi có mạng trở lại.</div>';
      const successMsg = msgBox.innerHTML;
      resetOrderAfterCheckout(don);
      msgBox.innerHTML = successMsg;
      updateOfflineBanner();
    })
    .finally(() => { btn.disabled = false; btn.innerHTML = nhanCu; xongGuiDon(); });
});

document.getElementById('draft-btn').addEventListener('click', () => {
  const msgBox = document.getElementById('pos-message');
  msgBox.innerHTML = '';
  if (!cart.length || donDangGui) return;

  const btn = document.getElementById('draft-btn');
  btn.disabled = true;
  btn.textContent = 'Đang xử lý...';

  const don = orders[currentOrderIndex];
  const payload = buildCheckoutPayload();
  donDangGui = don;
  payload.draft = true;
  payload.paid_amount = null;

  fetch('pos_checkout.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  })
    .then(r => r.json())
    .then(data => {
      if (data.error) {
        msgBox.innerHTML = `<div class="alert alert-error">${escapeHtml(data.error)}</div>`;
      } else {
        msgBox.innerHTML = `<div class="alert alert-success">Đã lưu đơn hàng ${escapeHtml(data.code)} — chờ xử lý. <a href="order_view.php?id=${data.order_id}">Xem đơn hàng</a></div>`;
        const successMsg = msgBox.innerHTML;
        resetOrderAfterCheckout(don);
        msgBox.innerHTML = successMsg;
      }
    })
    .catch(() => {
      msgBox.innerHTML = '<div class="alert alert-error">Không kết nối được máy chủ, vui lòng thử lại.</div>';
    })
    .finally(() => { btn.disabled = false; btn.textContent = 'Đặt hàng — xử lý sau (chưa thu tiền, chưa giao)'; xongGuiDon(); });
});

document.getElementById('manual-discount-type').value = defaultDiscountUnit;
renderTabs();

document.getElementById('tab-browse-off').addEventListener('click', () => setBrowseMode(false));
document.getElementById('tab-browse-on').addEventListener('click', () => setBrowseMode(true));

let browseLoaded = false;
function setBrowseMode(on) {
  document.getElementById('cart-view').style.display = on ? 'none' : 'block';
  document.getElementById('product-browse').style.display = on ? 'block' : 'none';
  const offBtn = document.getElementById('tab-browse-off');
  const onBtn = document.getElementById('tab-browse-on');
  offBtn.style.background = on ? '' : '#2563eb';
  offBtn.style.color = on ? '' : '#fff';
  onBtn.style.background = on ? '#2563eb' : '';
  onBtn.style.color = on ? '#fff' : '';
  if (on && !browseLoaded) {
    browseLoaded = true;
    fetch('pos_search.php?browse=1')
      .then(r => r.json())
      .then(data => {
        const el = document.getElementById('browse-list');
        if (!data.length) { el.innerHTML = '<div class="muted" style="padding:16px;text-align:center;">Chưa có sản phẩm nào.</div>'; return; }
        el.innerHTML = data.map((p, i) => `
          <div class="browse-item" data-i="${i}" style="padding:10px 12px;font-size:14px;cursor:pointer;display:flex;justify-content:space-between;border-top:1px solid #f1f5f9;">
            <span>${escapeHtml(p.name)} <span class="muted" style="font-family:monospace;font-size:12px;">(${escapeHtml(p.sku)})</span></span>
            <span class="muted">${formatMoney(p.sell_price)} · Tồn: ${fmtQty(p.qty)}</span>
          </div>`).join('');
        el.querySelectorAll('.browse-item').forEach(row => {
          row.addEventListener('mouseenter', () => row.style.background = '#f8fafc');
          row.addEventListener('mouseleave', () => row.style.background = '#fff');
          row.addEventListener('click', () => {
            const p = data[parseInt(row.dataset.i, 10)];
            addToCart(p.id, p.variant_id, p.name, parseFloat(p.sell_price), p.sku, p.scale_qty);
          });
        });
      });
  }
}

on('qa-promotions', 'click', () => {
  const panel = document.getElementById('promotions-panel');
  const isOpen = panel.style.display !== 'none';
  if (isOpen) { panel.style.display = 'none'; return; }
  panel.style.display = 'block';
  panel.innerHTML = '<div class="muted">Đang tải...</div>';
  fetch('pos_promotions.php')
    .then(r => r.json())
    .then(data => {
      if (!data.length) {
        panel.innerHTML = '<div class="muted">Hiện chưa có chương trình khuyến mại tự động nào đang áp dụng.</div>';
        return;
      }
      panel.innerHTML = '<b style="font-size:13px;">Khuyến mại tự động đang áp dụng (tự cộng khi đủ điều kiện):</b>' +
        data.map(p => `<div style="margin-top:6px;font-size:13px;">• ${escapeHtml(p.name)}: giảm ${p.discount_percent}% cho đơn từ ${formatMoney(p.min_order_amount)}</div>`).join('');
    });
});

on('qa-gift', 'click', () => {
  const panel = document.getElementById('gift-panel');
  const isOpen = panel.style.display !== 'none';
  if (isOpen) { panel.style.display = 'none'; return; }
  panel.style.display = 'block';
  if (!currentCustomerId) {
    panel.innerHTML = '<div class="muted">Vui lòng nhập đúng SĐT khách hàng đã có trong hệ thống trước khi đổi quà.</div>';
    return;
  }
  panel.innerHTML = '<div class="muted">Đang tải danh sách quà...</div>';
  fetch('pos_gifts.php')
    .then(r => r.json())
    .then(data => {
      const affordable = data.filter(g => currentCustomerPoints >= g.points_required);
      panel.innerHTML = `<b style="font-size:13px;">Khách hàng đang có ${currentCustomerPoints} điểm</b>`;
      if (!data.length) {
        panel.innerHTML += '<div class="muted" style="margin-top:6px;">Chưa có quà tặng nào trong danh mục. <a href="gifts.php">Thêm quà tặng</a>.</div>';
        return;
      }
      panel.innerHTML += '<div style="margin-top:8px;">' + data.map(g => {
        const can = currentCustomerPoints >= g.points_required;
        return `<div style="display:flex;justify-content:space-between;align-items:center;padding:6px 0;border-top:1px solid #f1f5f9;">
          <span style="font-size:13px;${can ? '' : 'color:#64748b;'}">${escapeHtml(g.name)} — ${g.points_required} điểm${g.stock_qty !== null ? ' (còn ' + g.stock_qty + ')' : ''}</span>
          <button type="button" class="btn ${can ? '' : 'btn-secondary'}" data-gift-id="${g.id}" data-gift-name="${escapeHtml(g.name)}" ${can ? '' : 'disabled'} style="padding:4px 10px;font-size:12px;">Đổi ngay</button>
        </div>`;
      }).join('') + '</div>';
      panel.querySelectorAll('button[data-gift-id]').forEach(btn => {
        btn.addEventListener('click', () => {
          if (!confirm(`Đổi ${btn.dataset.giftName} cho khách hàng này?`)) return;
          fetch('redeem_gift.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ csrf: csrfToken, customer_id: currentCustomerId, gift_id: parseInt(btn.dataset.giftId, 10) }),
          })
            .then(r => r.json())
            .then(res => {
              if (res.error) {
                alert(res.error);
              } else {
                currentCustomerPoints = res.remaining_points;
                document.getElementById('customer-info').textContent = 'Đã đổi quà "' + res.gift_name + '" — còn lại ' + res.remaining_points + ' điểm';
                panel.style.display = 'none';
              }
            });
        });
      });
    });
});

on('qa-customer-display', 'click', () => {
  if (!displayChannel) { alert('Trình duyệt này không hỗ trợ BroadcastChannel để kết nối màn hình phụ.'); return; }
  window.open('pos_customer_display.php', 'pos_customer_display', 'width=480,height=720');
  updateTotals();
});

// ---- QR thanh toan chuyen khoan tai quay: ma tham chieu TTxxxxxx trong noi dung de TU DOI SOAT khi khach chuyen ----
function newPayRef() {
  const alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
  let r = 'TT';
  const buf = new Uint32Array(6);
  (self.crypto || {}).getRandomValues ? crypto.getRandomValues(buf) : buf.forEach((_, k) => buf[k] = Math.floor(Math.random() * 1e9));
  for (let k = 0; k < 6; k++) r += alphabet[buf[k] % alphabet.length];
  return r;
}
function stopQrPolling() { if (qrPollTimer) { clearInterval(qrPollTimer); qrPollTimer = null; } }
function qrState() {
  const total = Math.round(currentOrderTotal());
  return { total, url: payRef ? `https://img.vietqr.io/image/${bankCode}-${bankAccount}-compact2.png?amount=${total}&addInfo=${encodeURIComponent(payRef)}&accountName=${encodeURIComponent(bankAccountName)}` : '' };
}
function renderQrStatus() {
  const el = document.getElementById('qr-status');
  if (!el) return;
  const total = Math.round(currentOrderTotal());
  if (qrReceived >= total && total > 0) {
    el.innerHTML = `<b style="color:#059669;">✅ Đã nhận ${formatMoney(qrReceived)} đ — bấm Thanh toán để hoàn tất</b>`;
  } else if (qrReceived > 0) {
    el.innerHTML = `<b style="color:#d97706;">Đã nhận ${formatMoney(qrReceived)} đ, còn thiếu ${formatMoney(total - qrReceived)} đ</b>`;
  } else {
    el.innerHTML = '<span class="muted">⏳ Đang chờ khách chuyển khoản... (tự cập nhật khi tiền về, cần kết nối đối soát tự động)</span>';
  }
}
function pollQr() {
  if (!payRef) return;
  const ref = payRef;
  fetch('bank_status.php?ref=' + encodeURIComponent(ref), { cache: 'no-store' }).then(r => r.json()).then(d => {
    if (payRef !== ref) return;   // da chuyen sang don khac trong luc cho
    qrReceived = d.received || 0;
    renderQrStatus();
    broadcastCart();
    if (qrReceived >= Math.round(currentOrderTotal()) && qrReceived > 0) {
      document.getElementById('payment-method').value = 'BANK_TRANSFER';
      stopQrPolling();
    }
  }).catch(() => {});
}
function broadcastCart() { updateTotals(); }
on('qa-qr-payment', 'click', () => {
  const panel = document.getElementById('qr-panel');
  const isOpen = panel.style.display !== 'none';
  if (isOpen) { panel.style.display = 'none'; stopQrPolling(); qrShownForDisplay = false; broadcastCart(); return; }
  if (!bankCode || !bankAccount) {
    panel.style.display = 'block';
    panel.innerHTML = '<div class="muted">Chưa cấu hình tài khoản ngân hàng. <a href="payment_settings.php">Thiết lập ngay</a>.</div>';
    return;
  }
  if (currentOrderTotal() <= 0) {
    panel.style.display = 'block';
    panel.innerHTML = '<div class="muted">Giỏ hàng chưa có sản phẩm để tạo mã QR.</div>';
    return;
  }
  hienQr();
});

function hienQr() {
  const panel = document.getElementById('qr-panel');
  if (!payRef) payRef = newPayRef();
  qrReceived = 0;
  const st = qrState();
  panel.style.display = 'block';
  panel.innerHTML = `<img id="qr-img" src="${st.url}" alt="Mã QR thanh toán" style="max-width:260px;"><div id="qr-amt" style="margin-top:8px;font-weight:600;">${formatMoney(st.total)} đ</div>
    <div class="muted" style="font-size:12px;">Nội dung: <b>${payRef}</b> — khách quét bằng app ngân hàng</div>
    <div id="qr-status" style="margin-top:6px;font-size:13px;"></div>
    <div class="muted" style="font-size:11.5px;margin-top:4px;">Khách đã chuyển khoản trên màn hình phụ của khách? Mở "Màn hình khách" để khách tự quét.</div>`;
  qrShownForDisplay = true;
  renderQrStatus();
  broadcastCart();
  stopQrPolling();
  qrPollTimer = setInterval(pollQr, 3000);
  pollQr();
}

on('qa-batches', 'click', () => {
  const panel = document.getElementById('batches-panel');
  const isOpen = panel.style.display !== 'none';
  if (isOpen) { panel.style.display = 'none'; return; }
  panel.style.display = 'block';
  if (!cart.length) {
    panel.innerHTML = '<div class="muted">Giỏ hàng chưa có sản phẩm.</div>';
    return;
  }
  const productIds = [...new Set(cart.map(c => c.id))];
  const trongGio = new Set(cart.map(c => c.id + ':' + (c.variantId || 0)));
  panel.innerHTML = '<div class="muted">Đang tải thông tin lô hàng...</div>';
  fetch('pos_batches.php?product_ids=' + productIds.join(','))
    .then(r => r.json())
    .then(data => {
      data = data.filter(b => trongGio.has(b.product_id + ':' + b.variant_id));
      if (!data.length) {
        panel.innerHTML = '<div class="muted">Các sản phẩm trong giỏ hàng chưa khai báo lô — sẽ bán theo tồn kho thông thường. <a href="batches.php">Khai báo lô hàng</a>.</div>';
        return;
      }
      const byProduct = {};
      data.forEach(b => { const k = b.product_id + ':' + b.variant_id; (byProduct[k] = byProduct[k] || []).push(b); });
      panel.innerHTML = '<b style="font-size:13px;">Lô sẽ tự động được trừ trước (hết hạn sớm nhất trước):</b>' +
        Object.values(byProduct).map(list => {
          const first = list[0];
          return `<div style="margin-top:6px;font-size:13px;">• ${escapeHtml(first.product_name)}: lô <b>${escapeHtml(first.lot_number)}</b>${first.expiry_date ? ' (HSD ' + new Date(first.expiry_date).toLocaleDateString('vi-VN') + ')' : ''} — còn ${fmtQty(first.quantity)}</div>`;
        }).join('');
    });
});

on('qa-offline', 'click', () => {
  forceOfflineMode = !forceOfflineMode;
  const btn = document.getElementById('qa-offline');
  if (btn) {
    btn.textContent = forceOfflineMode ? 'Đang Offline (bấm để tắt)' : 'Bán hàng Offline';
    btn.style.background = forceOfflineMode ? '#fef2f2' : '';
    btn.style.color = forceOfflineMode ? '#b91c1c' : '';
  }
  updateOfflineBanner();
  if (!forceOfflineMode) syncOfflineQueue();

  renderOfflinePanel();
});

document.getElementById('offline-view').addEventListener('click', (e) => {
  e.preventDefault();
  setBrowseMode(false);
  renderOfflinePanel();
  document.getElementById('offline-panel').scrollIntoView({ block: 'center' });
});
document.getElementById('offline-sync-now')?.addEventListener('click', (e) => {
  e.preventDefault();
  if (forceOfflineMode) { alert('Đang bật chế độ Offline thủ công — tắt "Bán hàng Offline" trước khi đồng bộ.'); return; }
  syncOfflineQueue();
});

updateOfflineBanner();
syncOfflineQueue();

on('qa-clear-cart', 'click', () => {
  if (!cart.length) return;
  if (!confirm('Xóa toàn bộ sản phẩm khỏi đơn hàng này?')) return;
  cart.length = 0;
  renderCart();
});

let servicesLoaded = false;
on('qa-add-service', 'click', () => {
  const picker = document.getElementById('service-picker');
  const isOpen = picker.style.display !== 'none';
  if (isOpen) { picker.style.display = 'none'; return; }
  picker.style.display = 'block';
  if (servicesLoaded) return;
  fetch('pos_services.php')
    .then(r => r.json())
    .then(data => {
      const sel = document.getElementById('service-select');
      if (!data.length) {
        sel.innerHTML = '<option value="">Chưa có dịch vụ nào — tạo tại Danh sách sản phẩm (loại Dịch vụ)</option>';
        return;
      }
      sel.innerHTML = '<option value="">— Chọn dịch vụ —</option>' + data.map(s =>
        `<option value="${s.id}" data-name="${escapeHtml(s.name)}" data-price="${s.sell_price}">${escapeHtml(s.name)} (${formatMoney(s.sell_price)})</option>`
      ).join('');
      servicesLoaded = true;
    });
});
document.getElementById('service-select').addEventListener('change', (e) => {
  const opt = e.target.selectedOptions[0];
  if (!opt || !opt.value) return;
  addToCart(parseInt(opt.value, 10), null, opt.dataset.name, parseFloat(opt.dataset.price));
  document.getElementById('service-picker').style.display = 'none';
  e.target.value = '';
});

function formatMoney(n) { return Math.round(n).toLocaleString('vi-VN'); }
function fmtQty(n) { n = parseFloat(n) || 0; return n % 1 === 0 ? String(n) : String(Math.round(n * 1000) / 1000); }
function escapeHtml(s) {
  return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

document.addEventListener('click', (e) => {
  if (!e.target.closest('#search-input') && !e.target.closest('#search-results')) {
    searchResults.style.display = 'none';
  }
});

on('qa-print-last', 'click', () => {
  if (lastOrderId) { window.open('order_print.php?id=' + lastOrderId, '_blank'); }
});

// Phím tắt bán hàng kiểu Sapo
document.addEventListener('keydown', (e) => {
  const key = e.key;
  if (e.altKey && key === '1') {
    e.preventDefault();
    document.getElementById('qa-print-last')?.click();
    return;
  }
  if (e.altKey && key === '5') {
    e.preventDefault();
    document.getElementById('qa-batches')?.click();
    return;
  }
  if (!['F1', 'F2', 'F3', 'F4', 'F6', 'F7', 'F8', 'F9'].includes(key)) return;
  e.preventDefault();
  switch (key) {
    case 'F1':
      document.getElementById('checkout-btn').click();
      break;
    case 'F2':
      document.getElementById('cash-given').focus();
      break;
    case 'F3':
      searchInput.focus();
      break;
    case 'F4':
      document.getElementById('customer-phone').focus();
      break;
    case 'F6':
      document.getElementById('manual-discount-value').focus();
      break;
    case 'F7': {
      const sel = document.getElementById('payment-method');
      sel.selectedIndex = (sel.selectedIndex + 1) % sel.options.length;
      break;
    }
    case 'F8':
      document.getElementById('qa-promotions')?.click();
      break;
    case 'F9':
      document.getElementById('qa-add-service')?.click();
      break;
  }
});

// Quet ma vach bang camera dien thoai/laptop - chi tai thu vien khi bam nut, khong lam nang
// trang cho nguoi khong dung. Ket qua quet duoc dung chung 1 ham scanCode() voi may quet gun.
let html5QrCode = null;
let html5QrStart = null;
let scanCooldown = false;

function openScanner() {
  document.getElementById('scan-modal').style.display = 'flex';
  if (typeof Html5Qrcode === 'undefined') {
    document.getElementById('scan-hint').textContent = 'Không tải được thư viện quét mã. Kiểm tra kết nối mạng rồi thử lại.';
    document.getElementById('scan-hint').style.color = '#dc2626';
    return;
  }
  if (html5QrCode) return; // dang mo / dang chay roi: tranh mo camera hai lan
  html5QrCode = new Html5Qrcode('scan-reader');
  html5QrStart = html5QrCode.start(
    { facingMode: 'environment' },
    { fps: 10, qrbox: { width: 260, height: 160 } },
    (decodedText) => {
      if (scanCooldown) return;
      scanCooldown = true;
      scanCode(decodedText.trim());
      setTimeout(() => { scanCooldown = false; }, 1500);
    },
    () => {}
  );
  html5QrStart.catch((err) => {
    html5QrCode = null;
    document.getElementById('scan-hint').textContent = 'Không mở được camera: ' + err
      + '. Kiểm tra đã cho phép trình duyệt dùng camera chưa.';
    document.getElementById('scan-hint').style.color = '#dc2626';
  });
}

function closeScanner() {
  document.getElementById('scan-modal').style.display = 'none';
  if (html5QrCode) {
    // Cho start() xong roi moi stop(): dong modal luc camera dang khoi dong thi stop() truoc do
    // se loi va den camera bi bat mai.
    const qr = html5QrCode;
    html5QrCode = null;
    (html5QrStart || Promise.resolve()).then(() => qr.stop()).then(() => qr.clear()).catch(() => {});
  }
}
window.addEventListener('pagehide', closeScanner);

// Goi y theo gio + nhac viec ca (lam moi moi 15 phut). Loi mang thi bo qua, POS van chay binh thuong.
function loadHints() {
  fetch('pos_goi_y.php').then(r => r.json()).then(d => {
    const box = document.getElementById('pos-hints');
    const nhac = document.getElementById('pos-nhac');
    const hb = document.getElementById('pos-hayban');
    nhac.style.display = (d.nhac_viec || []).length ? 'block' : 'none';
    nhac.innerHTML = (d.nhac_viec || []).map(t => '📌 ' + escapeHtml(t)).join('<br>');
    hb.style.display = (d.hay_ban || []).length ? 'block' : 'none';
    hb.innerHTML = '<span class="muted">🕒 Hay bán lúc này (' + d.gio + 'h):</span> ' + (d.hay_ban || []).map((p, i) =>
      '<button type="button" class="btn btn-secondary hint-chip" data-i="' + i + '" style="padding:2px 9px;font-size:12px;margin:2px 4px 2px 0;">' + escapeHtml(p.name) + '</button>').join('');
    hb.querySelectorAll('.hint-chip').forEach(b => b.addEventListener('click', () => {
      const p = d.hay_ban[parseInt(b.dataset.i, 10)];
      addToCart(p.id, null, p.name, p.price, p.sku);
    }));
    box.style.display = ((d.nhac_viec || []).length || (d.hay_ban || []).length) ? 'block' : 'none';
  }).catch(() => {});
}
loadHints();
setInterval(loadHints, 15 * 60 * 1000);

document.getElementById('scan-btn').addEventListener('click', openScanner);
document.getElementById('scan-close').addEventListener('click', closeScanner);
</script>
<script src="https://cdn.jsdelivr.net/npm/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>

<?php require_once __DIR__ . '/inc_footer.php'; ?>
