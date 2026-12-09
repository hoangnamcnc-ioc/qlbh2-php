#!/usr/bin/env python3
"""
Kiem thu THAO TAC NGUOI DUNG theo tung vai tro tren QLBH-CLOUD (bo sung cho roles_matrix.py chi mo trang):
moi vai tro (ADMIN, MANAGER, CASHIER, 4 vai tro tuy chinh) THUC SU gui bieu mau ghi du lieu:
  - dung quyen thi ghi duoc va thay lai ket qua; sai quyen thi bi chan (403) va KHONG tao ra du lieu
  - quyen ben trong file (vd quan ly gui action them nhan vien, thu ngan tu duyet nghi phep) bi chan
  - nhap bay (XSS, dau nhay SQL, so am, chuoi dai, thieu csrf) khong gay loi 500 va duoc thoat/chan
  - hanh trinh thu ngan (mo ca, ban, tra hang, cham cong, xin nghi -> quan ly duyet), doi mat khau, dang xuat
Goi boi tools/roles_ops_test.sh:  roles_ops.py <A> <cookie_dir_khong_dung> <repo_dir>
"""
import re, sys, os, time, uuid
from html.parser import HTMLParser
import requests

A, _CK, REPO = sys.argv[1].rstrip('/'), sys.argv[2], sys.argv[3]
PW = 'Test1234'
RUN = uuid.uuid4().hex[:6]
passed, failed = 0, []


def ok(name):
    global passed
    passed += 1
    print(f'  dat   {name}')


def bad(name, want, got):
    failed.append(name)
    print(f'  HONG  {name}  (mong doi: {want} | thuc te: {got})')


def eq(name, want, got):
    ok(name) if want == got else bad(name, want, got)


def true(name, cond, detail=''):
    ok(name) if cond else bad(name, 'dung', detail or 'sai')


# ---------- doc quyen ky vong tu source (giong roles_matrix.py) ----------
src = open(os.path.join(REPO, 'inc_functions.php'), encoding='utf-8').read()
groups = {}
m = re.search(r"const PERMISSION_GROUP_FILES = \[(.*?)\n\];", src, re.S)
for g, body in re.findall(r"'(\w+)' => \[(.*?)\],", m.group(1), re.S):
    groups[g] = set(re.findall(r"'([\w\-]+\.php)'", body))


def guard(f):
    t = open(os.path.join(REPO, f), encoding='utf-8', errors='ignore').read()
    t = re.sub(r'/\*.*?\*/', '', t, flags=re.S)
    t = re.sub(r'(?m)^\s*(//|#).*$', '', t)
    r = re.search(r"requireRole\(([^)]*)\)", t)
    if r:
        return tuple(sorted(re.findall(r"'(\w+)'", r.group(1))))
    return ('LOGIN',) if 'requireLogin' in t else ('PUBLIC',)


ROLES = {  # ten -> (base, nhom quyen tuy chinh)
    'admin': ('ADMIN', []), 'manager': ('MANAGER', []), 'cashier': ('CASHIER', []),
    'c_products': ('CASHIER', ['products']), 'c_finance': ('CASHIER', ['finance']),
    'c_hr': ('CASHIER', ['hr']), 'c_marketing': ('CASHIER', ['marketing']),
}


def may(role, f):
    base, perms = ROLES[role]
    g = guard(f)
    if g[0] in ('PUBLIC', 'LOGIN') or base in g:
        return True
    return bool(perms) and 'MANAGER' in g and any(f in groups.get(p, ()) for p in perms)


# ---------- phien lam viec ----------
class HP(HTMLParser):
    def __init__(self):
        super().__init__()
        self.forms, self.cur, self.sel = [], None, None

    def handle_starttag(self, t, a):
        a = dict(a)
        if t == 'form':
            self.cur = {'action': a.get('action', ''), 'method': (a.get('method') or 'get').lower(), 'f': [], 'names': set()}
            self.forms.append(self.cur)
        elif self.cur is not None and t in ('input', 'textarea', 'select'):
            n = a.get('name')
            if t == 'select':
                self.sel = [n, None, False]
            elif n:
                ty = (a.get('type') or 'text').lower()
                if ty in ('checkbox', 'radio') and 'checked' not in a:
                    self.cur['names'].add(n)
                    return
                if ty in ('submit', 'button', 'file', 'image'):
                    return
                self.cur['f'].append((n, a.get('value', '')))
                self.cur['names'].add(n)
        elif t == 'option' and self.sel is not None:
            v = a.get('value', '')
            if self.sel[1] is None or ('selected' in a and not self.sel[2]):
                self.sel[1] = v
                self.sel[2] = 'selected' in a

    def handle_endtag(self, t):
        if t == 'select' and self.sel is not None:
            if self.sel[0] and self.sel[1] is not None and self.cur is not None:
                self.cur['f'].append((self.sel[0], self.sel[1]))
                self.cur['names'].add(self.sel[0])
            self.sel = None
        elif t == 'form':
            self.cur = None


def forms(html):
    p = HP()
    p.feed(html)
    return p.forms


class U:
    def __init__(self, name):
        self.name = name
        self.s = requests.Session()
        self.s.headers['User-Agent'] = 'qlbh-roles-ops-test'

    def get(self, path, **kw):
        return self.s.get(f'{A}/{path}', timeout=40, **kw)

    def csrf(self, path):
        h = self.get(path).text
        m = re.search(r'name="csrf" value="([^"]*)"', h)
        return m.group(1) if m else ''

    def post(self, path, data, **kw):
        return self.s.post(f'{A}/{path}', data=data, timeout=40, allow_redirects=True, **kw)

    def submit(self, page, need, over=None, post_to=None):
        """Mo trang, tim bieu mau co day du cac truong `need`, dien san gia tri mac dinh roi ghi de bang `over`."""
        r = self.get(page)
        if r.status_code == 403:
            return r
        for fm in forms(r.text):
            if fm['method'] == 'post' and all(n in fm['names'] for n in need):
                d = {}
                for n, v in fm['f']:
                    d[n] = v
                d.update(over or {})
                tgt = post_to or (fm['action'] or page)
                return self.post(tgt, d)
        class R:  # khong tim thay bieu mau
            status_code, text, url = 0, '', ''
        return R


def code(r):
    return r.status_code


def login(u, email):
    h = u.get('login.php').text
    t = re.search(r'name="csrf" value="([^"]*)"', h).group(1)
    return u.post('login.php', {'csrf': t, 'email': email, 'password': PW})


# ---------- dung cua hang thu ----------
admin = U('admin')
ten = f'ZZTEST Reg'
t = admin.csrf('dang-ky.php')
r = admin.post('dang-ky.php', {'csrf': t, 'accept_terms': '1', 'company_name': ten, 'admin_name': 'Admin', 'email': 'zzreg_admin@example.com', 'password': PW})
if 'so_do_chuc_nang' not in r.url and r.status_code != 200:
    print('Khong tao duoc cua hang thu - dung'); sys.exit(2)
h = admin.get('stock_take_form.php').text
BR = (re.search(r'option value="(\d+)" selected', h) or re.search(r'option value="(\d+)"', h)).group(1)
T = admin.csrf('users.php')
for n in ('products', 'finance', 'hr', 'marketing'):
    admin.post('custom_roles.php', {'csrf': T, 'action': 'create', 'name': f'VT_{n}', 'permissions[]': n})
uh = admin.get('users.php').text


def mk(nm, role):
    admin.post('users.php', {'csrf': T, 'action': 'create', 'name': nm, 'email': f'zzreg_{nm}@example.com', 'password': PW, 'role': role, 'branch_id': BR})


mk('manager', 'MANAGER'); mk('cashier', 'CASHIER')
for n in ('products', 'finance', 'hr', 'marketing'):
    rid = re.search(r'value="(custom_\d+)"[^>]*>\s*VT_' + n + r'\b', admin.get('users.php').text)
    if not rid:
        print(f'Khong thay vai tro VT_{n} - dung'); sys.exit(2)
    mk(f'c_{n}', rid.group(1))

U_ = {'admin': admin}
for n in ROLES:
    if n == 'admin':
        continue
    u = U(n)
    login(u, f'zzreg_{n}@example.com')
    U_[n] = u
true('7 vai tro dang nhap duoc', all('Đăng xuất' in U_[n].get('so_do_chuc_nang.php').text for n in ROLES))

# ---------- A. ghi du lieu dung/sai quyen ----------
print('== A. Gui bieu mau ghi du lieu theo tung vai tro')
MARK = f'ZZ{RUN}'


def count_in(page, needle):
    return admin.get(page).text.count(needle)


def gate(label, page, need, make_over, check_page, marker_of, file_guard, **kw):
    """Moi vai tro gui bieu mau; so sanh ket qua voi quyen ky vong tu source."""
    for n in ROLES:
        mark = marker_of(n)
        r = U_[n].submit(page, need, make_over(n, mark), **kw)
        allowed = may(n, file_guard)
        saved = count_in(check_page, mark) > 0
        if allowed:
            true(f'{label}: {n} duoc ghi va thay lai du lieu', saved, f'HTTP {code(r)}, khong thay "{mark}"')
        else:
            true(f'{label}: {n} bi chan (403) va khong tao du lieu', code(r) == 403 and not saved, f'HTTP {code(r)}, du lieu co={saved}')


gate('Tao san pham', 'product_form.php', ['name', 'sell_price'],
     lambda n, k: {'name': k, 'sku': k[:12], 'unit': 'cai', 'product_type': 'NORMAL', 'cost_price': '1000', 'sell_price': '2000', 'initial_qty': '3', 'min_stock': '0'},
     'products.php', lambda n: f'{MARK}P{n}'[:30], 'product_form.php')
gate('Tao nha cung cap', 'suppliers.php', ['name', 'tax_code', 'address'],
     lambda n, k: {'name': k, 'tax_code': '0312345678', 'address': 'Ha Noi', 'phone': '0900000000'},
     'suppliers.php', lambda n: f'{MARK}S{n}', 'suppliers.php')
gate('Tao ma giam gia', 'coupons.php', ['code'],
     lambda n, k: {'code': k.upper()[:14], 'discount_type': 'PERCENT', 'discount_value': '10', 'min_order_amount': '0', 'max_uses': '5', 'start_date': '2026-01-01', 'end_date': '2027-12-31'},
     'coupons.php', lambda n: f'{MARK}C{n}'.upper()[:14], 'coupons.php')

# khoan chi: chi quan ly tro len (chi_phi.php)
for n in ROLES:
    r = U_[n].submit('chi_phi.php', ['amount', 'reason'], {'action': 'add', 'amount': '12345', 'reason': f'{MARK}E{n}', 'expense_group': 'OTHER', 'payment_method': 'CASH'})
    allowed = may(n, 'chi_phi.php')
    saved = count_in('chi_phi.php', f'{MARK}E{n}') > 0
    true(f'Khoan chi: {n} ' + ('ghi duoc' if allowed else 'bi chan 403, khong tao'), saved if allowed else (code(r) == 403 and not saved), f'HTTP {code(r)} saved={saved}')

# khach hang: moi vai tro (ca thu ngan) deu them duoc
for n in ROLES:
    r = U_[n].submit('customer_form.php', ['name'], {'name': f'{MARK}K{n}', 'phone': '09' + str(abs(hash(n + RUN)) % 10**8).zfill(8)})
    true(f'Them khach hang: {n} duoc', count_in('customers.php', f'{MARK}K{n}') > 0, f'HTTP {code(r)} {re.sub(chr(60)+"[^>]+>", " ", getattr(r, "text", ""))[:200]!r}')

# ---------- B. quyen ben trong file ----------
print('== B. Quyen ben trong file (khong chi chan o cua trang)')
for n in ('manager', 'c_hr'):
    tk = U_[n].csrf('nhan_su.php')
    em = f'zzreg_{MARK.lower()}{n}@example.com'
    resp = U_[n].post('nhan_su.php', {'csrf': tk, 'action': 'add_employee', 'name': f'{MARK}NV{n}', 'email': em, 'password': PW, 'role': 'CASHIER', 'branch_id': BR, 'contract_type': 'INDEFINITE', 'contract_start': '2026-01-01', 'region': '1', 'dependents': '0', 'annual_leave_days': '12'})
    existed = count_in('users.php', em) > 0
    true(f'{n} KHONG tu them nhan vien qua action add_employee (chi ADMIN)', not existed, f'HTTP {code(resp)}, tai khoan da duoc tao')
rA = admin.submit('nhan_su.php?them=1', ['name', 'email', 'password'], {'name': f'{MARK}NVAdmin', 'email': f'zzreg_{MARK.lower()}admin@example.com', 'password': PW, 'role': 'CASHIER'})
true('ADMIN them duoc nhan vien kem ho so', count_in('users.php', f'zzreg_{MARK.lower()}admin@example.com') > 0, f'HTTP {code(rA)}')
for n in ROLES:
    if n == 'admin':
        continue
    resp = U_[n].post('users.php', {'csrf': U_[n].csrf('so_do_chuc_nang.php'), 'action': 'create', 'name': 'x', 'email': f'zzreg_{n}{RUN}@example.com', 'password': PW, 'role': 'ADMIN'})
    true(f'{n} khong tu tao tai khoan ADMIN qua users.php', code(resp) == 403 and count_in('users.php', f'zzreg_{n}{RUN}@example.com') == 0, f'HTTP {code(resp)} url={resp.url} text={re.sub(chr(60)+"[^>]+>", " ", resp.text)[:160]!r}')
    resp = U_[n].post('store_settings.php', {'csrf': U_[n].csrf('so_do_chuc_nang.php'), 'store_name': 'HACK'})
    true(f'{n} khong doi duoc thong tin cua hang (store_settings)', code(resp) == 403, f'HTTP {code(resp)} url={resp.url}')

# ---------- C. nhap bay / bao mat bieu mau ----------
print('== C. Nhap bay va bao mat bieu mau')
xss = f'<script>alert("{RUN}")</script>'
admin.submit('product_form.php', ['name', 'sell_price'], {'name': xss + f'A{RUN}', 'sku': f'XSS{RUN}', 'unit': 'cai', 'product_type': 'NORMAL', 'cost_price': '1', 'sell_price': '2', 'initial_qty': '1', 'min_stock': '0'})
pg = admin.get('products.php').text
true('Ten san pham co <script> duoc thoat, khong chay duoc', f'alert("{RUN}")' not in pg.replace('&quot;', '"').replace('&lt;', '<') or '<script>alert(' not in pg, 'script nguyen van trong HTML')
true('...va ten van hien (da thoat) trong danh sach', '&lt;script&gt;' in pg or 'XSS' + RUN in pg)
r = admin.submit('product_form.php', ['name', 'sell_price'], {'name': f"Tom'); DROP TABLE products;-- {RUN}", 'sku': f'SQL{RUN}', 'unit': 'cai', 'product_type': 'NORMAL', 'cost_price': '1', 'sell_price': '2', 'initial_qty': '1', 'min_stock': '0'})
true('Dau nhay SQL trong ten khong gay loi 500 va bang van con', code(r) < 500 and admin.get('products.php').status_code == 200, f'HTTP {code(r)}')
r = admin.submit('product_form.php', ['name', 'sell_price'], {'name': f'Gia am {RUN}', 'sku': f'NEG{RUN}', 'unit': 'cai', 'product_type': 'NORMAL', 'cost_price': '-5', 'sell_price': '-100', 'initial_qty': '-3', 'min_stock': '0'})
neg = admin.get('products.php').text
row = re.search(r'<tr[^>]*>(?:(?!</tr>).)*NEG' + RUN + r'(?:(?!</tr>).)*</tr>', neg, re.S)
cells = re.sub(r'<[^>]+>', ' ', row.group(0)) if row else ''
true('Gia ban / ton am khong duoc luu thanh so am', code(r) < 500 and '-' not in re.sub(r'NEG' + RUN, '', cells), f'dong san pham: {cells[:120]!r}')
r = admin.submit('product_form.php', ['name', 'sell_price'], {'name': 'L' * 5000, 'sku': f'LNG{RUN}', 'unit': 'cai', 'product_type': 'NORMAL', 'cost_price': '1', 'sell_price': '2', 'initial_qty': '1', 'min_stock': '0'})
true('Ten san pham 5000 ky tu khong lam loi 500', code(r) < 500, f'HTTP {code(r)}')
r = admin.submit('product_form.php', ['name', 'sell_price'], {'name': f'Ca phe sua da ☕ {RUN}', 'sku': f'VN{RUN}', 'unit': 'ly', 'product_type': 'NORMAL', 'cost_price': '1', 'sell_price': '2', 'initial_qty': '1', 'min_stock': '0'})
true('Tieng Viet + emoji luu va hien dung', 'Ca phe sua da ☕' in admin.get('products.php').text, f'HTTP {code(r)}')
r = admin.submit('product_form.php', ['name', 'sell_price'], {'name': '', 'sku': f'EMP{RUN}', 'sell_price': '1'})
true('Thieu ten san pham: khong tao, khong loi 500', code(r) < 500 and count_in('products.php', f'EMP{RUN}') == 0)
no = admin.post('product_form.php', {'name': f'NoCsrf{RUN}', 'sku': f'NC{RUN}', 'sell_price': '1'})
true('Gui bieu mau KHONG co csrf bi chan (403)', code(no) == 403 and count_in('products.php', f'NoCsrf{RUN}') == 0, f'HTTP {code(no)}')
no = admin.post('product_form.php', {'csrf': 'sai-sai-sai', 'name': f'BadCsrf{RUN}', 'sku': f'BC{RUN}', 'sell_price': '1'})
true('csrf sai bi chan (403)', code(no) == 403, f'HTTP {code(no)}')
r = U('anon').get('products.php', allow_redirects=False)
true('Chua dang nhap: vao trang noi bo bi dua ve dang nhap', r.status_code in (301, 302, 303) and 'login' in r.headers.get('Location', ''), f'HTTP {r.status_code}')

# ---------- D. hanh trinh thu ngan + quan ly ----------
print('== D. Hanh trinh thu ngan / quan ly')
cash, mgr = U_['cashier'], U_['manager']
pid = None
j = admin.get(f'pos_search.php?q={MARK}Padmin'[:60]).json() if admin.get(f'pos_search.php?q={MARK}Padmin'[:60]).status_code == 200 else []
if j:
    pid = j[0]['id']
true('Co san pham de ban (tu buoc A)', pid is not None)
if pid:
    r = cash.submit('ca_ban_hang.php', ['action', 'opening_cash'], {'action': 'open', 'opening_cash': '100000'})
    true('Thu ngan mo ca ban hang', 'ca_ban_hang' in (r.url or '') and code(r) == 200, f'HTTP {code(r)}')
    pt = re.search(r'csrfToken = "([^"]*)"', cash.get('pos.php').text)
    body = {'csrf': pt.group(1) if pt else '', 'payment_method': 'CASH', 'paid_amount': 2000, 'idem_key': f'ops-{RUN}', 'items': [{'product_id': int(pid), 'variant_id': None, 'quantity': 1, 'unit_price': 2000}]}
    rr = cash.s.post(f'{A}/pos_checkout.php', json=body, timeout=40)
    jj = rr.json() if rr.headers.get('content-type', '').startswith('application/json') else {}
    true('Thu ngan ban hang qua POS', rr.status_code == 200 and (jj.get('ok') or jj.get('order_id') or jj.get('code')), f'HTTP {rr.status_code} {str(jj)[:120]}')
    oid = jj.get('order_id')
    rr = cash.s.post(f'{A}/pos_checkout.php', json={**body, 'idem_key': f'ops2-{RUN}', 'items': [{'product_id': int(pid), 'variant_id': None, 'quantity': 1, 'unit_price': -5}]}, timeout=40)
    true('POS tu choi don gia am', rr.status_code in (200, 400, 422) and not (rr.json().get('ok') if rr.headers.get('content-type', '').startswith('application/json') else False), f'HTTP {rr.status_code}')
    if oid:
        c1 = cash.post('order_cancel.php', {'csrf': cash.csrf('pos.php'), 'order_id': oid, 'reason': '__OTHER__', 'reason_other': 'ops'})
        true('Thu ngan KHONG huy duoc don (403)', code(c1) == 403, f'HTTP {code(c1)}')
        c2 = mgr.post('order_cancel.php', {'csrf': mgr.csrf('orders.php'), 'order_id': oid, 'reason': '__OTHER__', 'reason_other': 'ops'})
        true('Quan ly huy duoc don', code(c2) == 200 and re.search(r'Đã hủy|CANCELLED|Hủy đơn', mgr.get(f'order_view.php?id={oid}').text) is not None and 'Đã hủy' in mgr.get(f'order_view.php?id={oid}').text, f'HTTP {code(c2)}')

for n in ('cashier', 'c_hr', 'manager'):
    u = U_[n]
    u.post('cham_cong_cua_toi.php', {'csrf': u.csrf('cham_cong_cua_toi.php'), 'action': 'in'})
    r2 = u.post('cham_cong_cua_toi.php', {'csrf': u.csrf('cham_cong_cua_toi.php'), 'action': 'in'})
    true(f'{n}: cham cong vao ca lan 2 bi bao da cham', 'đã chấm công vào ca rồi' in r2.text, f'HTTP {code(r2)}')

# xin nghi -> thu ngan khong tu duyet -> quan ly duyet
cash.post('nghi_phep.php', {'csrf': cash.csrf('nghi_phep.php'), 'action': 'request', 'leave_type': 'ANNUAL', 'from_date': '2027-03-01', 'to_date': '2027-03-01', 'reason': f'{MARK}L'})
pg = cash.get('nghi_phep.php').text
true('Thu ngan gui duoc don xin nghi', '01/03/2027' in pg, 'khong thay don')
ids = re.findall(r'name="id" value="(\d+)"', mgr.get('nghi_phep.php').text)
true('Quan ly thay don cho duyet', len(ids) > 0)
if ids:
    lid = ids[0]
    cash.post('nghi_phep.php', {'csrf': cash.csrf('nghi_phep.php'), 'action': 'approve', 'id': lid})
    true('Thu ngan KHONG tu duyet don cua minh', 'Đã duyệt' not in cash.get('nghi_phep.php').text.split(MARK + 'L')[-1][:600], 'don bi duyet')
    mgr.post('nghi_phep.php', {'csrf': mgr.csrf('nghi_phep.php'), 'action': 'approve', 'id': lid, 'note': 'ok'})
    true('Quan ly duyet duoc', 'Đã duyệt' in cash.get('nghi_phep.php').text or 'APPROVED' in cash.get('nghi_phep.php').text or 'Đã duyệt' in mgr.get('nghi_phep.php').text, 'chua duyet')

# ---------- E. hien thi du lieu nhay cam theo vai tro ----------
print('== E. Du lieu nhay cam theo vai tro')
true('Thu ngan khong thay cot Gia von', 'Giá vốn' not in U_['cashier'].get('products.php').text)
true('Quan tri thay cot Gia von', 'Giá vốn' in admin.get('products.php').text)
for n in ('cashier', 'c_hr', 'c_marketing'):
    ix = U_[n].get('index.php').text
    true(f'{n}: trang chu khong lo Lai gop / so quy', 'Lãi gộp' not in ix and 'Tiền trong sổ quỹ' not in ix)
true('Thu ngan khong xuat duoc Excel bao cao (403)', U_['cashier'].get('reports.php?export=1').status_code == 403)
true('c_finance mo duoc Ke khai thue', U_['c_finance'].get('to_khai_thue.php').status_code == 200)
_r = U_['c_hr'].get('to_khai_thue.php'); true('c_hr khong mo duoc Ke khai thue (403)', _r.status_code == 403, f'HTTP {_r.status_code} url={_r.url}')

# ---------- F. phien lam viec / mat khau ----------
print('== F. Phien lam viec va mat khau')
c = U_['cashier']
tk = c.csrf('change_password.php')
r = c.post('change_password.php', {'csrf': tk, 'current_password': 'sai-mat-khau', 'new_password': 'Moi12345', 'confirm_password': 'Moi12345', 'old_password': 'sai-mat-khau'})
c2 = U('cashier2'); login(c2, 'zzreg_cashier@example.com')
true('Doi mat khau voi mat khau cu SAI: khong doi', 'Đăng xuất' in c2.get('so_do_chuc_nang.php').text, 'dang nhap lai bang mat khau cu that bai')
tk = c.csrf('lock.php') if False else c.csrf('so_do_chuc_nang.php')
c.post('lock.php', {'csrf': tk, 'action': 'lock'})
true('Khoa man hinh: trang khac bi chuyen ve lock', 'lock.php' in c.get('chi_phi.php', allow_redirects=True).url or c.get('index.php').url.endswith('lock.php'))
tl = c.csrf('lock.php')
c.post('lock.php', {'csrf': tl, 'password': 'sai'})
true('Mo khoa sai mat khau van bi khoa', c.get('index.php').url.endswith('lock.php'))
c.post('lock.php', {'csrf': c.csrf('lock.php'), 'password': PW})
true('Mo khoa dung mat khau vao lai binh thuong', not c.get('index.php').url.endswith('lock.php'))
lo = U_['c_marketing'].get('logout.php')
true('Dang xuat xong: trang noi bo khong mo duoc nua', U_['c_marketing'].get('products.php', allow_redirects=False).status_code in (301, 302, 303))

print(f'\nKET QUA: {passed} dat, {len(failed)} hong')
for f in failed:
    print('  -', f)
sys.exit(1 if failed else 0)
