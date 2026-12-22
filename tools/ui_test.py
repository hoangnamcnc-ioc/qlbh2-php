"""Kiem thu giao dien QLBH-CLOUD bang Chrome that (Playwright): bam, go, in, xuat file nhu nguoi dung.
Chay qua tools/ui_test.sh (tao probe de don cua hang thu 'ZZTEST Reg' sau khi xong).
Doi so: thu muc luu anh chup."""
import sys, os, re, zipfile, io
from playwright.sync_api import sync_playwright

A = os.environ.get('SITE_URL', 'https://app.kt-soft.vn')
OUT = sys.argv[1]
os.makedirs(OUT, exist_ok=True)
P = F = 0
loi_js = []


def ok(m):
    global P; P += 1; print('  dat   ' + m)


def fail(m, chi_tiet=''):
    global F; F += 1; print('  HONG  ' + m + ('  (' + chi_tiet + ')' if chi_tiet else ''))


def check(cond, m, chi_tiet=''):
    ok(m) if cond else fail(m, chi_tiet)


def theo_doi(pg, ten):
    pg.on('pageerror', lambda e: loi_js.append(f'{ten}: {e}'))
    pg.on('console', lambda c: c.type == 'error' and 'favicon' not in c.text and loi_js.append(f'{ten}: console {c.text[:160]}'))
    pg.on('dialog', lambda d: d.accept())
    pg.on('response', lambda r: r.status >= 400 and loi_js.append(f'{ten}: HTTP {r.status} {r.url}'))


def chup(pg, ten):
    pg.screenshot(path=os.path.join(OUT, ten + '.png'), full_page=False)


def khong_loi_php(pg, ten):
    t = pg.content()
    bad = re.search(r'(Fatal error|Warning</b>|Notice</b>|Uncaught|SQLSTATE|Stack trace)', t)
    check(not bad, f'{ten}: khong co loi PHP tren trang', bad.group(0) if bad else '')


with sync_playwright() as p:
    b = p.chromium.launch(channel='chrome')
    ctx = b.new_context(viewport={'width': 1366, 'height': 820}, accept_downloads=True, locale='vi-VN')
    ctx.on('response', lambda r: r.status >= 400 and loi_js.append(f'HTTP {r.status} {r.url}'))
    pg = ctx.new_page(); theo_doi(pg, 'may tinh')

    print('== 1. Dang ky cua hang bang form')
    pg.goto(A + '/dang-ky.php')
    pg.fill('input[name=company_name]', 'ZZTEST Reg')
    pg.fill('input[name=admin_name]', 'Nguoi Thu UI')
    pg.fill('input[name=email]', 'zzreg_ui@example.com')
    pg.fill('input[name=password]', 'Test1234')
    pg.check('input[name=accept_terms]')
    pg.click('form button[type=submit], form input[type=submit]')
    pg.wait_for_load_state('networkidle')
    check('dang-ky' not in pg.url and 'login' not in pg.url, 'dang ky xong vao thang ung dung', pg.url)
    chup(pg, '01-sau-dang-ky'); khong_loi_php(pg, 'trang dau')

    print('== 2. Them hang hoa bang form')
    pg.goto(A + '/product_form.php')
    pg.fill('#f-name', 'Nuoc suoi UI 500ml')
    pg.fill('#f-sku', 'UI500')
    pg.fill('#f-cost-price', '4000')
    pg.fill('#f-sell-price', '7000')
    pg.fill('#f-initial-qty', '50')
    pg.locator('form:has(#f-name) button[type=submit]').first.click()
    pg.wait_for_load_state('networkidle')
    pg.goto(A + '/products.php?q=UI500')
    check(pg.locator('text=Nuoc suoi UI 500ml').count() > 0, 'hang moi hien trong danh sach')
    chup(pg, '02-hang-hoa')

    print('== 3. Them khach hang bang form')
    pg.goto(A + '/customer_form.php')
    pg.fill('input[name=name]', 'Khach UI')
    pg.fill('input[name=phone]', '0933000777')
    pg.locator('form:has(input[name=phone]) button[type=submit]').first.click()
    pg.wait_for_load_state('networkidle')
    pg.goto(A + '/customers.php?q=0933000777')
    check(pg.locator('text=Khach UI').count() > 0, 'khach moi hien trong danh sach')

    print('== 4. Ban hang tai quay (POS) bang chuot va ban phim')
    pg.goto(A + '/pos.php'); pg.wait_for_load_state('networkidle')
    khong_loi_php(pg, 'POS')
    pg.fill('#search-input', 'UI500')
    pg.wait_for_selector('#search-results :text("Nuoc suoi UI 500ml")', timeout=8000)
    pg.locator('#search-results :text("Nuoc suoi UI 500ml")').first.click()
    check(pg.locator('#cart-body tr, #cart-body .cart-row, #cart-body > *').count() >= 1, 'bam goi y -> hang vao gio')
    # them lan 2 bang phim Enter
    pg.fill('#search-input', 'UI500'); pg.wait_for_timeout(900); pg.press('#search-input', 'Enter'); pg.wait_for_timeout(500)
    tong = pg.inner_text('#cart-total')
    check(re.sub(r'\D', '', tong) == '14000', 'gio 2 chai = 14.000', tong)
    pg.fill('#customer-phone', '0933000777'); pg.wait_for_timeout(1200)
    if pg.locator('#cash-given').is_visible():
        pg.fill('#cash-given', '20000'); pg.wait_for_timeout(300)
        check(re.sub(r'\D', '', pg.inner_text('#cash-change')) == '6000', 'tien thoi 6.000', pg.inner_text('#cash-change'))
    chup(pg, '04-pos-gio-hang')
    pg.click('#checkout-btn')
    pg.wait_for_selector('#pos-message .alert-success', timeout=15000)
    msg = pg.inner_text('#pos-message')
    check('thành công' in msg, 'thanh toan tao don thanh cong', msg[:80])
    check(pg.locator('#cart-body tr').count() == 0 or pg.locator('#cart-empty').is_visible(), 'gio hang duoc xoa sau thanh toan')
    chup(pg, '05-pos-da-thanh-toan')

    print('== 5. In hoa don (mo tu link sau thanh toan)')
    with ctx.expect_page() as nw:
        pg.locator('#pos-message a:has-text("In hóa đơn")').click()
    inp = nw.value; theo_doi(inp, 'in hoa don'); inp.wait_for_load_state('networkidle')
    t = inp.inner_text('body')
    check('Nuoc suoi UI 500ml' in t and re.search(r'14[.,]000', t), 'hoa don co ten hang va tong 14.000')
    check('Khach UI' in t or '0933000777' in t, 'hoa don co ten/SDT khach')
    inp.emulate_media(media='print'); chup(inp, '06-hoa-don-in')
    an = inp.evaluate("[...document.querySelectorAll('button,.no-print,nav,.topbar')].filter(e=>getComputedStyle(e).display!=='none' && e.offsetParent!==null).length")
    check(an == 0, 'che do in: an nut bam/menu, chi con hoa don', f'{an} phan tu con hien')
    order_id = re.search(r'id=(\d+)', inp.url).group(1)
    inp.close()

    print('== 6. Xem don, huy don qua giao dien')
    pg.goto(A + f'/order_view.php?id={order_id}'); khong_loi_php(pg, 'xem don')
    form = pg.locator('form[action*="order_cancel"]')
    if form.count():
        sel = form.locator('select[name=reason]')
        if sel.count():
            opts = sel.locator('option').all()
            sel.select_option(index=1 if len(opts) > 1 else 0)
        other = form.locator('[name=reason_other]')
        if other.count() and other.is_visible(): other.fill('kiem thu giao dien')
        form.locator('button').first.click(); pg.wait_for_load_state('networkidle')
        pg.goto(A + f'/order_view.php?id={order_id}')
        check(re.search(r'(Đã hủy|ĐÃ HỦY|CANCELLED)', pg.inner_text('body')), 'don chuyen sang da huy')
    else:
        fail('tim thay nut huy don tren trang xem don')
    pg.goto(A + '/products.php?q=UI500')
    check(re.search(r'\b50\b', pg.inner_text('body')), 'ton kho tra lai 50 sau khi huy')

    print('== 7. Xuat file Excel/CSV tu cac danh sach')
    for ten, trang, link in [('hang hoa', '/products.php', 'products_export.php'), ('khach hang', '/customers.php', 'customers_export.php'),
                             ('don hang', '/orders.php', 'orders_export.php'), ('so quy', '/cashbook.php', 'cashbook_export.php')]:
        pg.goto(A + trang)
        try:
            with pg.expect_download(timeout=20000) as dl:
                pg.locator(f'a[href*="{link}"]').first.click()
            d = dl.value; path = os.path.join(OUT, d.suggested_filename); d.save_as(path)
            data = open(path, 'rb').read()
            if data[:2] == b'PK':
                z = zipfile.ZipFile(io.BytesIO(data)); good = any(n.startswith('xl/') for n in z.namelist())
            else:
                good = len(data) > 20 and b'<html' not in data[:200].lower()
            check(good, f'xuat {ten}: file {d.suggested_filename} mo duoc ({len(data)} byte)')
        except Exception as e:
            fail(f'xuat {ten}', str(e)[:120])

    print('== 8. Dien thoai 375px: POS ban hang + menu')
    m = b.new_context(viewport={'width': 375, 'height': 760}, is_mobile=True, has_touch=True, storage_state=ctx.storage_state())
    mp = m.new_page(); theo_doi(mp, 'dien thoai')
    mp.goto(A + '/pos.php'); mp.wait_for_load_state('networkidle')
    if os.environ.get('THU_CSS'):  # thu ban sua CSS chua dua len may chu
        mp.add_style_tag(content='#pos-app{grid-template-columns:minmax(0,1fr)!important}#pos-app>*{min-width:0}#cart-view{overflow-x:auto}#cart-view th,#cart-view td{padding:8px 5px;white-space:normal}#cart-view .price-input{width:68px!important}#cart-view .qty-input{width:46px!important}')
    check(mp.evaluate('document.documentElement.scrollWidth') <= 380, 'POS khong tran ngang tren dien thoai',
          str(mp.evaluate('document.documentElement.scrollWidth')))
    mp.fill('#search-input', 'UI500')
    mp.wait_for_selector('#search-results :text("Nuoc suoi UI 500ml")', timeout=8000)
    mp.locator('#search-results :text("Nuoc suoi UI 500ml")').first.tap()
    chup(mp, '08-dt-pos')
    diag = mp.evaluate('''()=>{
      const wide=[];document.querySelectorAll('body *').forEach(e=>{const b=e.getBoundingClientRect(); if(b.right>377 && b.width>0) wide.push(e.tagName+'#'+e.id+'.'+String(e.className).slice(0,30)+' '+Math.round(b.left)+'..'+Math.round(b.right))});
      const cuon=[...document.querySelectorAll('*')].filter(e=>e.scrollWidth>e.clientWidth+2 && getComputedStyle(e).overflowX!=='visible').map(e=>e.tagName+'#'+e.id+'.'+String(e.className).slice(0,25)+' '+e.scrollWidth+'/'+e.clientWidth);
      const b=document.getElementById('checkout-btn').getBoundingClientRect();
      const t=document.elementFromPoint(b.left+b.width/2,b.top+b.height/2);
      return {sx:scrollX, wide:wide.slice(0,10), cuon:cuon.slice(0,6), tren_nut:t?(t.tagName+'#'+t.id+'.'+String(t.className).slice(0,30)+' '+(t.closest('#pos-pay-bar')?'(trong thanh toan)':'(NGOAI thanh toan)')):null}
    }''')
    print('    chan doan:', diag)
    nut_bi_de = diag['tren_nut'] and 'NGOAI' in diag['tren_nut']
    check(not nut_bi_de, 'nut Thanh toan tren dien thoai khong bi phan tu khac de len', str(diag['tren_nut']))
    check(diag['sx'] == 0 and not diag['wide'], 'POS dien thoai khong co phan tu tran ra ngoai man hinh', str(diag['wide'][:3]))
    if nut_bi_de: mp.evaluate("document.getElementById('checkout-btn').click()")
    else: mp.locator('#checkout-btn').tap()
    mp.wait_for_selector('#pos-message .alert-success', timeout=15000)
    ok('ban hang tren dien thoai thanh cong')
    tg = mp.locator('.nav-toggle, .menu-toggle, #menu-toggle, button[aria-label*="enu"]').first
    if tg.count():
        tg.tap(); mp.wait_for_timeout(400); chup(mp, '09-dt-menu')
        check(mp.locator('a[href="orders.php"], a[href*="orders.php"]').first.is_visible(), 'mo menu dien thoai thay muc Don hang')
    m.close()

    print('== 9. Khoa man hinh va dang xuat bang nut')
    pg.goto(A + '/so_do_chuc_nang.php')
    pg.locator('form[action="lock.php"] button').first.click(); pg.wait_for_load_state('networkidle')
    check('lock' in pg.url or pg.locator('input[type=password]').count() > 0, 'bam Khoa man hinh -> hien man khoa')
    pg.fill('input[type=password]', 'Test1234'); pg.locator('form button').first.click(); pg.wait_for_load_state('networkidle')
    check(pg.locator('input[type=password]').count() == 0, 'nhap dung mat khau mo khoa')
    out = pg.locator('a[href*="logout"], form[action*="logout"] button').first
    out.click(); pg.wait_for_load_state('networkidle')
    pg.goto(A + '/orders.php')
    check('login' in pg.url, 'dang xuat xong vao trang noi bo bi day ve dang nhap', pg.url)

    print('== 10. Loi JavaScript tren trinh duyet')
    check(not loi_js, 'khong co loi JavaScript', ' | '.join(loi_js[:5]))
    b.close()

print(f'\nKET QUA GIAO DIEN: {P} dat, {F} hong  (anh chup: {OUT})')
sys.exit(1 if F else 0)
