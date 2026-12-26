<?php
/**
 * Trợ giúp dùng chung cho mọi form (được inc_footer.php nạp ở cuối trang):
 *  - máy chủ báo lỗi thì trả lại dữ liệu vừa nhập, kể cả danh sách dòng hàng;
 *  - bấm Lưu hai lần chỉ gửi một lần;
 *  - phiếu rất nhiều dòng gửi gọn trong 1 trường (PHP mặc định chỉ nhận 1.000 trường, phần dư bị bỏ âm thầm),
 *    phía máy chủ mở ra ở moGoiForm() trong inc_functions.php;
 *  - lăn chuột không làm đổi số; bấm vào nhãn thì con trỏ vào ô; rời phiếu đang dở có hỏi lại.
 * Dữ liệu chỉ nằm tạm trong sessionStorage của thẻ trình duyệt và bị xóa ngay ở lần mở trang kế tiếp. Không giữ mật khẩu.
 */
$formLoi = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && !empty($error);
?>
<script>
(function () {
  var KHOA = 'qlbh_form', LOI = <?= $formLoi ? 'true' : 'false' ?>;
  var TOI_DA = 800;            // so truong bat dau goi gon (gioi han mac dinh cua PHP la 1000)
  var dangRoi = false;

  function coDong() { try { return typeof lines !== 'undefined' && Array.isArray(lines); } catch (e) { return false; } }
  function formPost() { return Array.prototype.filter.call(document.querySelectorAll('.content form'), function (f) { return f.method === 'post'; }); }
  // Dau hieu nhan ra form: noi gui + ten cac truong co dinh (bo truong dang mang vi so dong thay doi)
  function dauHieu(f) {
    var t = {};
    Array.prototype.forEach.call(f.elements, function (x) { if (x.name && x.name.indexOf('[') < 0) t[x.name] = 1; });
    return (f.getAttribute('action') || '') + '|' + Object.keys(t).sort().join(',');
  }
  function boQua(x) { return !x.name || x.name === 'csrf' || ['password', 'file', 'submit', 'button', 'image', 'reset'].indexOf(x.type) >= 0; }

  function luu(f) {
    var o = [], ds = formPost();
    Array.prototype.forEach.call(f.elements, function (x) {
      if (boQua(x)) return;
      if (x.type === 'checkbox' || x.type === 'radio') o.push([x.name, x.checked ? 1 : 0, x.value]);
      else if (x.type === 'select-multiple') o.push([x.name, Array.prototype.filter.call(x.options, function (p) { return p.selected; }).map(function (p) { return p.value; })]);
      else o.push([x.name, x.value]);
    });
    try {
      sessionStorage.setItem(KHOA, JSON.stringify({ trang: location.pathname, dh: dauHieu(f), vt: ds.indexOf(f), so: ds.length, o: o, dong: coDong() ? lines : null }));
    } catch (e) { /* het cho luu hoac bi chan: bo qua, form van gui binh thuong */ }
  }

  function traLai() {
    var s = null;
    try { s = JSON.parse(sessionStorage.getItem(KHOA) || 'null'); sessionStorage.removeItem(KHOA); } catch (e) { return; }
    if (!LOI || !s || s.trang !== location.pathname) return;
    var ds = formPost(), f = ds[s.vt];
    if (!f || dauHieu(f) !== s.dh) {
      // Trang bao loi co the bot/them truong an (vd phieu nhap tu don dat da nhap roi): cung so form thi lay theo vi tri
      f = ds.filter(function (x) { return dauHieu(x) === s.dh; })[0] || (ds.length === s.so ? ds[s.vt] : null);
    }
    if (!f) return;
    var dem = {}, phieuDong = coDong() && Array.isArray(s.dong), doi = [];
    s.o.forEach(function (m) {
      var i = dem[m[0]] = (dem[m[0]] === undefined ? 0 : dem[m[0]] + 1);
      var x = Array.prototype.filter.call(f.elements, function (e) { return e.name === m[0] && !boQua(e); })[i];
      if (!x) return;
      if (m.length === 3) { if (x.value === m[2] && x.checked !== !!m[1]) { x.checked = !!m[1]; doi.push(x); } }
      else if (Array.isArray(m[1])) Array.prototype.forEach.call(x.options, function (p) { p.selected = m[1].indexOf(p.value) >= 0; });
      else if (x.value !== m[1]) {
        var cu = x.value; x.value = m[1];
        if (x.tagName === 'SELECT' && x.selectedIndex < 0) { x.value = cu; return; }   // lua chon khong con
        doi.push(x);
      }
    });
    // Bao cho trang ve lai phan phu thuoc (an hien o, tinh tong). Phieu co dong hang thi khong bao "change":
    // doi chi nhanh / thanh pham o do se xoa danh sach dong.
    doi.forEach(function (x) {
      if (x.type === 'hidden') return;
      x.dispatchEvent(new Event('input', { bubbles: true }));
      if (!phieuDong && !/submit|location/.test(x.getAttribute('onchange') || '')) x.dispatchEvent(new Event('change', { bubbles: true }));
    });
    if (phieuDong && typeof render === 'function') {
      window.qlbhDaTraLai = true;
      lines.splice.apply(lines, [0, lines.length].concat(s.dong));
      try { render(); } catch (e) { console.error(e); }
    }
    var a = document.querySelector('.content .alert-error');
    if (a) a.scrollIntoView({ block: 'center' });
  }
  traLai();

  // ---- Gui form: chan gui lan hai, nho du lieu ----
  document.addEventListener('submit', function (e) {
    var t = e.target.qlbhGui;
    if (t && Date.now() - t < 15000) { e.preventDefault(); e.stopImmediatePropagation(); }
  }, true);
  window.addEventListener('submit', function (e) {
    var f = e.target;
    if (e.defaultPrevented || f.method !== 'post' || f.target === '_blank') return;
    f.qlbhGui = Date.now();
    dangRoi = true;
    if (e.submitter) e.submitter.style.opacity = '.55';
    if (f.closest('.content')) luu(f);
  });
  window.addEventListener('pageshow', function (e) {
    if (!e.persisted) return;
    dangRoi = false;
    Array.prototype.forEach.call(document.forms, function (f) { f.qlbhGui = 0; });
    document.querySelectorAll('button').forEach(function (b) { if (b.style.opacity === '0.55') b.style.opacity = ''; });
  });

  // ---- Phieu rat nhieu dong: goi tat ca vao 1 truong ----
  document.addEventListener('formdata', function (e) {
    if (e.target.method !== 'post') return;
    var d = e.formData, ds = [], coFile = false;
    d.forEach(function (v, k) { if (typeof v !== 'string') coFile = true; ds.push([k, v]); });
    if (coFile || ds.length < TOI_DA) return;
    ds.forEach(function (m) { d.delete(m[0]); });
    d.append('qlbh_goi', JSON.stringify(ds));
  });

  // ---- Lan chuot tren o so dang chon lam doi so ma khong ai hay ----
  document.addEventListener('wheel', function () {
    var x = document.activeElement;
    if (x && x.tagName === 'INPUT' && x.type === 'number') x.blur();
  }, { passive: true, capture: true });

  // ---- Gan nhan voi o nhap dung ngay sau no ----
  var so = 0, CHON = 'input:not([type=hidden]),select,textarea';
  document.querySelectorAll('label:not([for])').forEach(function (l) {
    if (l.querySelector(CHON)) return;
    var n = l.nextElementSibling;
    if (!n || n.tagName === 'LABEL') return;
    var x = n.matches(CHON) ? n : null;
    if (!x) { var c = n.querySelectorAll(CHON); if (c.length === 1) x = c[0]; }
    if (!x || (x.labels && x.labels.length)) return;
    if (!x.id) x.id = 'o-nhap-' + (++so);
    l.htmlFor = x.id;
  });

  // O nhap nam trong bang: lay ten cot lam ten o (cho trinh doc man hinh)
  document.querySelectorAll('.content td').forEach(function (d) {
    d.querySelectorAll(CHON).forEach(function (x) {
      if ((x.labels && x.labels.length) || x.placeholder || x.title || x.getAttribute('aria-label')) return;
      var b = d.closest('table'), h = b && b.querySelectorAll('tr:first-child th')[d.cellIndex];
      if (h && h.textContent.trim()) x.setAttribute('aria-label', h.textContent.trim());
    });
  });

  // ---- Nhom menu ben trai dung duoc bang ban phim ----
  document.querySelectorAll('.sidebar .group-toggle').forEach(function (g) {
    g.tabIndex = 0; g.setAttribute('role', 'button');
    g.addEventListener('keydown', function (e) { if (e.target === g && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); g.click(); } });
  });

  // ---- Roi phieu dang nhap do ----
  if (coDong() && document.querySelector('#lines-body, #lines')) {
    var dau = LOI ? '[]' : tomTat();
    window.addEventListener('beforeunload', function (e) {
      if (dangRoi || window.qlbhDaGui || !lines.length || tomTat() === dau) return;
      e.preventDefault(); e.returnValue = '';
    });
  }
  function tomTat() { return JSON.stringify(lines.map(function (l) { return [l.id, l.variantId, l.qty, l.counted, l.cost, l.price]; })); }
})();
</script>
