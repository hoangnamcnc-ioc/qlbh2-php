# Ham dung chung cho cac kich ban Python cua regression_test.sh (so_ke_toan_test.py, cong_no_test.py): moi kich ban tu lap mot cua hang 'ZZTEST Reg'.
# Moi dong ket qua in ra: ten <TAB> mong doi <TAB> thuc te.
import datetime
import html
import http.cookiejar
import json
import random
import re
import sys
import urllib.parse
import urllib.request

A = sys.argv[1].rstrip('/') + '/'
web = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
NAY = datetime.date.today()
NAM, D = NAY.year, NAY.isoformat()


def in_ra(ten, mong, thuc):
    print(ten, *(str(x) if x != '' else '-' for x in (mong, thuc)), sep='\t')


def tai(u, d=None, dau=None):
    if isinstance(d, (dict, list)):
        d = urllib.parse.urlencode(d).encode()
    with web.open(urllib.request.Request(A + u, d, dau or {}), timeout=60) as r:
        return r.read(), r.geturl()


def trang(u, d=None):
    return tai(u, d)[0].decode('utf-8', 'replace')


def gui(u, d, tu=None):
    ma = re.search(r'name="csrf" value="([^"]+)', trang(tu or u))[1]
    return trang(u, [('csrf', ma)] + list(d.items() if isinstance(d, dict) else d))


def chu(h):
    h = re.sub(r'<(script|style).*?</\1>', '', h, flags=re.S)
    return re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', ' ', h)))


def tien(n):
    return f'{round(n):,}'.replace(',', '.')


def so(s):
    s = s.strip()
    v = float(s.strip('()').replace('.', '').replace(',', '.'))
    return -v if s.startswith('(') else v


def the(h, ten):
    m = re.search(re.escape(ten) + r' [+-]?([\d.]+)', chu(h))
    return m[1] if m else '?'


def lap_cua_hang(chu_hang):
    gui('dang-ky.php', {'company_name': 'ZZTEST Reg', 'admin_name': chu_hang, 'email': f'zzreg_{random.randint(1, 10**12)}@example.com', 'phone': '',
                        'password': 'Test1234', 'accept_terms': 1})


def hang(ten, ma, ban, von, ton, **k):
    gui('product_form.php', {'name': ten, 'sku': ma, 'product_type': 'PRODUCT', 'unit': 'cai', 'sell_price': ban, 'cost_price': von, 'initial_qty': ton, 'is_active': 1, **k})
    return tim(ma)[0]['id']


def tim(ma):
    return [x for x in json.loads(trang('pos_search.php?q=' + ma)) if x['sku'].startswith(ma)]


def ban(sp, sl, gia, **k):
    global ma_pos
    ma_pos = globals().get('ma_pos') or re.search(r'csrfToken = "([^"]+)"', trang('pos.php'))[1]
    d = dict(csrf=ma_pos, payment_method='CASH', confirm_duplicate=True, items=[dict(product_id=sp, variant_id=k.pop('bt', None), quantity=sl, unit_price=gia)], **k)
    return json.loads(tai('pos_checkout.php', json.dumps(d).encode(), {'Content-Type': 'application/json'})[0])


def mot_tra(don, sl):
    h = trang('order_return_form.php?q=' + don['code'])
    gui('order_return_form.php', {'order_id': don['order_id'], re.search(r'qty\[\d+\]', h)[0]: sl, 'reason': 'reg'}, 'order_return_form.php?q=' + don['code'])
