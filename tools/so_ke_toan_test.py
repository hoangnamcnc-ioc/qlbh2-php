# Phan so ke toan / quy / bien the / bang luong cua regression_test.sh, tinh bang mot cua hang thu rieng ('ZZTEST Reg', bo test tu xoa):
#   python tools/so_ke_toan_test.py https://app.kt-soft.vn
# Moi dong in ra: ten <TAB> mong doi <TAB> thuc te. So mong doi deu tinh tay tu cac chung tu tao trong kich ban nay.
import datetime
import html
import http.cookiejar
import io
import json
import random
import re
import sys
import urllib.parse
import urllib.request
import zipfile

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


def bang(**k):
    """cac dong cua mot so ke toan: danh sach (loai dong, [cac o])"""
    h = trang('so_ke_toan.php?' + urllib.parse.urlencode({'nam': NAM, 'ky': 'N', **k}))
    i = h.index('class="skt-bang"')
    t = h[i:h.index('</table>', i)]
    return [(m[1], [html.unescape(re.sub('<[^>]+>', '', x)).strip() for x in re.findall(r'<td[^>]*>(.*?)</td>', m[2], re.S)])
            for m in re.finditer(r'<tr class="skt-(\w+)">(.*?)</tr>', t[t.index('<tbody>'):], re.S)]


def o_so(b, dau):
    return next((so(d[-1]) for _, d in b if any(dau in x for x in d)), None)


def the(h, ten):
    m = re.search(re.escape(ten) + r' [+-]?([\d.]+)', chu(h))
    return m[1] if m else '?'


# ---- cua hang thu, 3 mat hang
gui('dang-ky.php', {'company_name': 'ZZTEST Reg', 'admin_name': 'ZZ So', 'email': f'zzreg_so{random.randint(1, 10**9)}@example.com', 'phone': '',
                    'password': 'Test1234', 'accept_terms': 1})


def hang(ten, ma, ban, von, ton, **k):
    gui('product_form.php', {'name': ten, 'sku': ma, 'product_type': 'PRODUCT', 'unit': 'cai', 'sell_price': ban, 'cost_price': von, 'initial_qty': ton, 'is_active': 1, **k})
    return tim(ma)[0]['id']


def tim(ma):
    return [x for x in json.loads(trang('pos_search.php?q=' + ma)) if x['sku'].startswith(ma)]


TRA = hang('Tra sua so', 'SOTRA', 20000, 12000, 100)
MAY = hang('May cong nghiep so', 'SOMAY', 1500000000, 1000000000, 2)
ma_pos = re.search(r'csrfToken = "([^"]+)"', trang('pos.php'))[1]


def ban(sp, sl, gia, **k):
    d = dict(csrf=ma_pos, payment_method='CASH', confirm_duplicate=True, items=[dict(product_id=sp, variant_id=k.pop('bt', None), quantity=sl, unit_price=gia)], **k)
    return json.loads(tai('pos_checkout.php', json.dumps(d).encode(), {'Content-Type': 'application/json'})[0])


def mot_tra(don, sl):
    h = trang('order_return_form.php?q=' + don['code'])
    gui('order_return_form.php', {'order_id': don['order_id'], re.search(r'qty\[\d+\]', h)[0]: sl, 'reason': 'reg'}, 'order_return_form.php?q=' + don['code'])


# ---- ban 5, khach tra 1: doanh thu 80.000, lai gop 32.000, moi trang mot so
mot_tra(ban(TRA, 5, 20000), 1)
r, ix = chu(trang(f'reports.php?from={D}&to={D}')), chu(trang('index.php'))
in_ra('doanh thu thuan: Bao cao = 80.000', '80.000', the(r, 'Doanh thu'))
in_ra('lai gop: Bao cao = 32.000', '32.000', the(r, 'Lãi gộp ước tính'))
in_ra('lai gop: Tong quan = 32.000', '32.000', the(ix, 'Lãi gộp hôm nay'))
in_ra('so S1a: tong doanh thu da tru hang tra', 80000, int(so(bang(so='S1a')[-1][1][-1])))

# ---- chuyen quy: tong khong doi, khong thanh chi phi
gui('cashbook.php', {'type': 'TO_BANK', 'amount': 50000, 'reason': '', 'payment_method': 'CASH'})
in_ra('nop tien vao tai khoan: ton quy chung giu nguyen', '80.000', the(trang('cashbook.php'), 'Tồn cuối kỳ'))
in_ra('... tien mat con 30.000, tai khoan 50.000', '30.000|50.000',
      '|'.join(the(trang('cashbook.php?payment_method=' + m), 'Tồn cuối kỳ') for m in ('CASH', 'BANK_TRANSFER')))
e = bang(so='S2e')
in_ra('... so S2e: tien mat 30.000, tien gui 50.000', '30000|50000', f"{o_so(e, 'Tiền mặt tồn cuối kỳ'):.0f}|{o_so(e, 'Tiền gửi cuối kỳ'):.0f}")
in_ra('... khong nam trong Chi phi', 0, chu(trang('chi_phi.php')).count('Nộp tiền mặt vào tài khoản'))

# ---- sua thang so ton cua hang da ban: co phieu kiem, S2d can (dau 100, khach tra lai 1 ghi cot nhap, xuat 5 + 6, cuoi 90)
cn = re.search(r'name="branch_id" value="(\d+)"', trang('inventory.php'))[1]
gui('inventory_save.php', {'product_id': TRA, 'branch_id': cn, 'quantity': 90, 'min_stock': 5, 'redirect': 'inventory.php'}, 'inventory.php')
d = next(x for l, x in bang(so='S2d') if l == 'dong' and 'Tra sua so' in x[1])
in_ra('sua ton hang da ban: S2d dau 100, nhap 1, xuat 11, cuoi 90', '100|1|11|90', '|'.join(f'{so(d[i]):.0f}' for i in (3, 5, 7, 9)))
in_ra('... co phieu kiem ghi ly do', 1, int('Sửa số tồn trực tiếp' in chu(trang(re.search(r'stock_take_view\.php\?id=\d+', trang('stock_takes.php'))[0]))))

# ---- hang co san roi moi tach bien the: chuyen ton chung sang bien the, khong nhan doi
AO = hang('Ao so', 'SOAO', 90000, 50000, 8)
gui('variant_save.php', {'product_id': AO, 'sku': 'SOAO-M', 'name': 'Size M', 'cost_price': 50000, 'sell_price': 90000, 'initial_qty': 0}, f'product_form.php?id={AO}')
h = trang(f'product_form.php?id={AO}')
in_ra('bien the: trang hang bao con 8 chua chia', 1, int('chưa chia theo biến thể' in chu(h)))
bt = next(x['variant_id'] for x in tim('SOAO') if x['variant_id'])
gui('variant_update.php', {'action': 'split', 'product_id': AO, 'variant_id': bt, 'branch_id': cn, 'quantity': 8}, f'product_form.php?id={AO}')
ban(AO, 1, 90000, bt=bt)
d = [x for l, x in bang(so='S2d') if l == 'dong' and 'Ao so' in x[1]]
in_ra('... chia xong ban 1: S2d dau 8, xuat 1, cuoi 7', '8|1|7', '|'.join(f'{sum(so(x[i]) for x in d):.0f}' for i in (3, 7, 9)))
in_ra('... bam chia lan nua khong duoc', 1, int('variant_error' in tai('variant_update.php', {
    'csrf': re.search(r'name="csrf" value="([^"]+)', h)[1], 'action': 'split', 'product_id': AO, 'variant_id': bt, 'branch_id': cn, 'quantity': 8})[1]))

# ---- doanh thu 1,5 ty: GTGT 1%, TNCN 0,5% phan vuot 1 ty; so, to khai va uoc tinh thue khop nhau
ban(MAY, 1, 1500000000)
dt = 1500000000 + 80000 + 90000
gt, tn = round(dt * .01), round((dt - 10**9) * .005)
trang('accounting.php')
gui('accounting.php', {'action': 'nhom', 'nhom': 2})
Q = (NAY.month + 2) // 3
a = bang(so='S2a', ky=f'Q{Q}')
in_ra('so S2a: thue GTGT, TNCN', f'{gt}|{tn}', f"{o_so(a, 'Tổng số thuế GTGT'):.0f}|{o_so(a, 'Tổng số thuế TNCN'):.0f}")
k = chu(trang(f'to_khai_thue.php?mau=01cnkd&quy={Q}&nam={NAM}'))
in_ra('to khai 01/CNKD khop so S2a', 1, int(tien(gt) in k and tien(tn) in k))
ac = chu(trang('accounting.php'))
in_ra('uoc tinh thue: doanh thu nam khop so', tien(dt), the(ac, f'Doanh thu năm {NAM}'))
in_ra('uoc tinh thue: GTGT, TNCN khop so S2a', 1, int(tien(gt) in ac and tien(tn) in ac))

# ---- giam 20% muc ty le GTGT (ND 174/2025, het 31/12/2026): chi khi chu cua hang bat, nhom hang danh dau khong duoc giam van tinh du
if NAM <= 2026:
    gui('categories.php', {'action': 'create', 'name': 'Bia so', 'parent_id': ''})
    nhom = re.search(r'name="khong_giam\[\]" value="(\d+)"( checked)?> Bia so', trang('accounting.php'))
    in_ra('giam 20% GTGT: chua bat thi khong tinh giam, danh dau san nhom bia', '1|1', f"{int('Chưa tính khoản giảm 20%' in ac)}|{int(bool(nhom[2]))}")
    ban(hang('Bia so', 'SOBIA', 100000000, 90000000, 5, category_id=nhom[1]), 1, 100000000)
    dt += 100000000
    gui('accounting.php', {'action': 'giam_gtgt', 'giam': 1, 'khong_giam[]': nhom[1]})
    giam = round((dt - 100000000) * .01 * .2)
    gt, tn = round(dt * .01) - giam, round((dt - 10**9) * .005)
    k, pl = (chu(trang(f'to_khai_thue.php?mau={m}&quy={Q}&nam={NAM}')) for m in ('01cnkd', 'giam20'))
    in_ra('... so S2a va to khai 01/CNKD: GTGT sau giam, bia van 1%', f'{gt}|1', f"{o_so(bang(so='S2a', ky=f'Q{Q}'), 'Tổng số thuế GTGT'):.0f}|{int(tien(gt) in k and tien(tn) in k)}")
    in_ra('... phu luc giam thue: doanh thu duoc giam, so thue giam', '1|1', f'{int(tien(dt - 100000000) in pl)}|{int(tien(giam) in pl)}')
    in_ra('... uoc tinh thue khop to khai', 1, int(tien(gt) in chu(trang('accounting.php'))))
    gui('accounting.php', {'action': 'giam_gtgt', 'khong_giam[]': nhom[1]})

# ---- S3a: thue nhap khau 10% tren 10 trieu, thue bao ve moi truong 50.000 (muc tuyet doi); phi khong vao so nay
for loai, goc, nop in (('XNK', 10000000, 1000000), ('BVMT', 0, 50000), ('PHI', 0, 7000)):
    gui('thue_khac.php', {'action': 'add', 'entry_date': D, 'tax_type': loai, 'description': 'Dong ' + loai, 'tax_base': goc, 'amount_payable': nop, 'amount_paid': 0})
s3 = bang(so='S3a')
in_ra('so S3a: dong nhap khau co gia tinh thue, thue suat, cot 5 va 7', '10.000.000|10%|1.000.000|1.000.000', '|'.join(s3[0][1][i] for i in (4, 5, 6, 8)))
in_ra('... tong cot 7, cot 8; khong co phi', '1.000.000|50.000|3', '|'.join([s3[-1][1][8], s3[-1][1][9], str(len(s3))]))

# ---- 7 mau so mo duoc, dung ten mau, xuat Excel doc duoc
sai = []
for s in ('S1a', 'S2a', 'S2b', 'S2c', 'S2d', 'S2e', 'S3a'):
    h = chu(trang(f'so_ke_toan.php?so={s}&ky=N&nam={NAM}&in=1'))
    if f'Mẫu số {s}-HKD' not in h:
        sai.append(s)
    x = zipfile.ZipFile(io.BytesIO(tai(f'so_ke_toan.php?so={s}&ky=N&nam={NAM}&export=1')[0]))
    if x.testzip() or not any('sheet1' in n for n in x.namelist()):
        sai.append(s + ' excel')
in_ra('7 mau so S1a..S3a: mo duoc, xuat Excel doc duoc', '', ' '.join(sai))

# ---- bang luong: thang khong co cong thi khong dong bao hiem; thoi vu khau tru 10% tu 2 trieu, tu 7/2026 la 5 trieu
gui('users.php', {'action': 'create', 'name': 'ZZ Thoi vu', 'email': f'zzreg_tv{random.randint(1, 10**9)}@example.com', 'password': 'Test1234', 'role': 'CASHIER',
                  'hourly_wage': 100000, 'commission_percent': 0})
nv = dict((b, a) for a, b in re.findall(r'<option value="(\d+)"[^>]*>([^<]+)<', trang('attendance.php')))
tv, chinh = nv.get('ZZ Thoi vu'), nv.get('ZZ So')
gui(f'nhan_su.php?id={tv}', {'user_id': tv, 'contract_type': 'SEASONAL', 'insured': 0, 'insured_salary': 0, 'region': 1, 'dependents': 0, 'annual_leave_days': 0})
gui(f'nhan_su.php?id={chinh}', {'user_id': chinh, 'contract_type': 'INDEFINITE', 'insured': 1, 'insured_salary': 10000000, 'region': 1, 'dependents': 0, 'annual_leave_days': 12})
for th in ('2026-06', '2026-07'):
    for ng in (1, 2, 3):
        gui('attendance.php', {'action': 'save', 'user_id': tv, 'work_date': f'{th}-0{ng}', 'time_in': '08:00', 'time_out': '16:00', 'thang': th})


def luong(th, ten):
    h = trang('payroll.php?thang=' + th)
    d = next((x for x in re.findall(r'<tr[^>]*>(.*?)</tr>', h, re.S) if ten in x), '')
    return [chu(x).strip() for x in re.findall(r'<td[^>]*>(.*?)</td>', d, re.S)]


in_ra('thoi vu 2.400.000 thang 6/2026: khau tru 10%, linh 2.160.000', '− 240.000|2.160.000', '|'.join(luong('2026-06', 'ZZ Thoi vu')[-2:]))
in_ra('thoi vu 2.400.000 thang 7/2026: chua toi 5 trieu, khong khau tru', '—|2.400.000', '|'.join(luong('2026-07', 'ZZ Thoi vu')[-2:]))
in_ra('khong co cong ca thang: khong tru bao hiem, khong am luong', 'không có công|0', '|'.join(luong('2026-07', 'ZZ So')[i] for i in (-3, -1)))
in_ra('thang khong hop le: ve thang hien tai', f'{NAM}-{NAY.month:02d}', re.search(r'name="thang" value="([^"]*)"', trang('payroll.php?thang=2026-13'))[1])

# ---- ma so thue 12 so (so can cuoc) cua ca nhan, ho kinh doanh; mua khong hoa don cua ca nhan vao bang ke 02/TNDN voi gia da tru chiet khau
h = gui('suppliers.php', {'name': 'NCC so sai', 'tax_code': '00109901234', 'address': 'HN', 'phone': ''})
in_ra('ma so thue 11 so: bao loi, khong tao nha cung cap', '1|0', f"{int('số căn cước 12 số' in chu(h))}|{chu(trang('suppliers.php')).count('NCC so sai')}")
gui('suppliers.php', {'name': 'Ba Tu trong ca phe', 'tax_code': '001099012345', 'address': 'Lam Dong', 'phone': '0900111222'})
ncc = re.search(r'<option value="(\d+)"[^>]*>\s*Ba Tu trong ca phe', trang('stock_receipt_form.php'))[1]
CF1, CF2 = hang('Ca phe hat', 'SOCFA', 150000, 0, 0), hang('Ca phe chon', 'SOCFB', 300000, 0, 0)
for hd, giam, cuoc in (('', 200000, 100000), ('HD001', 0, 0)):
    gui('stock_receipt_form.php', [('supplier_id', ncc), ('reference_no', hd), ('discount_amount', giam), ('extra_cost', cuoc), ('paid_amount', 0)]
        + [x for sp, sl, gia in ((CF1, 10, 100000), (CF2, 5, 200000)) for x in (('product_id[]', sp), ('variant_id[]', ''), ('quantity[]', sl), ('cost_price[]', gia))])
    if not hd:
        d = [x for l, x in bang(so='S2d') if l == 'dong' and 'Ca phe' in x[1]]
        in_ra('nhap 2.000.000, bot 200.000, cuoc 100.000: S2d chia deu vao gia von', '950.000|950.000', '|'.join(x[6] for x in d))
k = chu(trang(f'to_khai_thue.php?mau=thumua&nam={NAM}'))
in_ra('bang ke thu mua: co so can cuoc, gia da tru chiet khau, chi phieu khong hoa don', '2|2|1', f"{k.count('001099012345')}|{k.count(' 900.000 ')}|{k.count(' 1.800.000 ')}")
gui('hoa_don.php?tab=purchase', {'action': 'add', 'direction': 'PURCHASE', 'symbol': 'C26TAA', 'number': '77', 'issue_date': D, 'partner_name': 'Ho kinh doanh Tu',
                                 'partner_tax_code': '001099012345', 'amount_before_tax': 1000000, 'vat_rate': 0, 'vat_amount': '', 'note': ''})
in_ra('so hoa don mua vao: nhan ma so thue 12 so', 1, int('001099012345' in chu(trang(f'hoa_don.php?tab=purchase&nam={NAM}'))))
gui(f'nhan_su.php?id={tv}', {'user_id': tv, 'contract_type': 'SEASONAL', 'insured': 0, 'insured_salary': 0, 'region': 1, 'dependents': 0, 'annual_leave_days': 0, 'tax_code': '079200001234'})
in_ra('ho so nhan vien: nhan ma so thue 12 so', 1, int('079200001234' in trang(f'nhan_su.php?id={tv}')))

in_ra('doi chieu so lieu: khong bao lech', 1, int('Không phát hiện chỗ nào lệch' in trang('doi_chieu.php')))
