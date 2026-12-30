# Phan don online, don dat truoc va hoa hong cua regression_test.sh, tinh bang mot cua hang thu rieng ('ZZTEST Reg', bo test tu xoa):
#   python tools/don_duyet_test.py https://app.kt-soft.vn [dia chi tep probe kem khoa, de lui gio tao don]
# Moi dong in ra: ten <TAB> mong doi <TAB> thuc te.
import http.cookiejar
import json
import random
import re
import sys
import urllib.request

sys.dont_write_bytecode = True
import thu_web
from thu_web import NAY, ban, chu, gui, hang, in_ra, lap_cua_hang, mot_tra, tim, trang

lap_cua_hang('ZZ Duyet')
AO, TUI, COC, NON = hang('Ao dv', 'DVAO', 100000, 40000, 100), hang('Tui dv', 'DVTUI', 1000, 200, 50), hang('Coc dv', 'DVCOC', 20000, 5000, 20), hang('Non dv', 'DVNON', 50000, 9000, 20)
gui('vat_tu_qua.php?tab=consumable', {'action': 'add', 'kind': 'CONSUMABLE', 'product_id': TUI, 'qty': 1, 'min_total': 0})
for sp, moc in ((COC, 200000), (NON, 500000)):
    gui('vat_tu_qua.php?tab=gift', {'action': 'add', 'kind': 'GIFT', 'product_id': sp, 'qty': 1, 'min_total': moc})


def ton():
    """ton cua: ao tui coc non"""
    return ' '.join('%g' % float(tim(m)[0]['qty']) for m in ('DVAO', 'DVTUI', 'DVCOC', 'DVNON'))


def don(trang_dich, ma, **k):
    return gui(trang_dich, {'order_id': ma, **k}, f'order_view.php?id={ma}')


def sua_don(ma, sl):
    u = f'order_edit_items.php?id={ma}'
    gui('order_edit_items.php', {'id': ma, re.search(r'name="(qty\[\d+\])"', trang(u))[1]: sl}, u)


in_ra('ton dau', '100 50 20 20', ton())
ban(AO, 2, 100000, paid_amount=200000)
in_ra('ban tai quay 200.000: tru 1 tui, 1 coc', '98 49 19 20', ton())
d = ban(AO, 3, 100000, draft=True)['order_id']
in_ra('don dat truoc chua duyet: chi giu hang, chua xuat vat tu, qua', '95 49 19 20', ton())
don('order_advance.php', d)
in_ra('duyet don: tru vat tu, qua nhu don tai quay', '95 48 18 20', ton())
don('order_advance.php', d)
in_ra('dong goi: khong tru them lan nua', '95 48 18 20', ton())
sua_don(d, 5)
in_ra('sua don len 500.000: doi sang qua moc cao hon', '93 48 19 19', ton())
don('order_revert.php', d)
in_ra('lui ve Da duyet: vat tu giu nguyen', '93 48 19 19', ton())
don('order_revert.php', d)
in_ra('lui ve Dat hang: hoan vat tu, qua', '93 49 19 20', ton())
sua_don(d, 1)
in_ra('sua don chua duyet: khong dung toi vat tu', '97 49 19 20', ton())
don('order_advance.php', d)
in_ra('duyet lai 100.000: chi tru tui', '97 48 19 20', ton())
don('order_cancel.php', d, reason='thu')
in_ra('huy don da duyet: hoan du', '98 49 19 20', ton())

# Don tu trang ban online cua cua hang
gui('batches.php', {'action': 'create', 'product_id': AO, 'branch_id': re.search(r'name="branch_id".*?<option value="(\d+)"', trang('batches.php'), re.S)[1], 'lot_number': 'DV1', 'expiry_date': '', 'quantity': 98})




SLUG = re.search(r'name="shop_slug" value="([^"]+)"', trang('online_shop_settings.php'))[1]
gui('shop_order.php', {'s': SLUG, 'customer_name': 'Khach dv', 'customer_phone': '0912000777', 'customer_address': 'HN', f'qty[{AO}]': 2}, f'shop.php?s={SLUG}')
o = re.search(r'order_view\.php\?id=(\d+)', trang('orders.php?status=DRAFT'))[1]
in_ra('khach dat online 2 ao: giu hang va tru lo, chua xuat qua', '96 49 19 20', ton())

in_ra('... lo con 96', 1, len(re.findall(r'DV1\D+96\b', chu(trang('batches.php')))))
don('order_advance.php', o)
in_ra('duyet don online: tru vat tu, qua', '96 48 18 20', ton())
don('order_cancel.php', o, reason='thu')
in_ra('huy don online: hoan hang, vat tu, qua', '98 49 19 20', ton())
in_ra('... hoan ca lo', 1, len(re.findall(r'DV1\D+98\b', chu(trang('batches.php')))))

# Hoa hong: chi tinh tren tien hang, khong tinh phi giao hang
TH = f'{NAY:%Y-%m}'
chinh = re.search(r'name="id" value="(\d+)"', next(x for x in re.findall(r'<tr[^>]*>.*?</tr>', trang('users.php'), re.S) if 'ZZ Duyet' in x and 'commission_percent' in x))[1]
gui('users.php', {'action': 'update_pay', 'id': chinh, 'hourly_wage': 0, 'commission_percent': 10})


def hoa_hong():
    """bang luong: doanh so|hoa hong; trang cua nhan vien: doanh so|hoa hong"""
    d_ = next(x for x in re.findall(r'<tr[^>]*>(.*?)</tr>', trang('payroll.php?thang=' + TH), re.S) if 'ZZ Duyet' in x)
    o_ = [chu(x).strip() for x in re.findall(r'<td[^>]*>(.*?)</td>', d_, re.S)]
    c = chu(trang('cham_cong_cua_toi.php?thang=' + TH))
    return '|'.join([o_[4], o_[6], re.search(r'Doanh số bán: ([\d.]+)', c)[1], re.search(r'Hoa hồng \(10%\): ([\d.]+)', c)[1]])


in_ra('hoa hong 10% cua don 200.000', '200.000|20.000|200.000|20.000', hoa_hong())
g = ban(AO, 3, 100000, is_delivery=True, delivery_address='HN', shipping_fee=30000, paid_amount=330000)
in_ra('don giao hang 300.000 + ship 30.000: hoa hong khong tinh ship', '500.000|50.000|500.000|50.000', hoa_hong())
mot_tra(g, 1)
in_ra('khach tra 1 ao: tru 100.000 tien hang', '400.000|40.000|400.000|40.000', hoa_hong())

# Don khach dat online bo quen: tu huy, nha hang. Don da co nguoi xu ly, da thu tien hay do nhan vien lap thi khong dong toi.
def dat_online(sdt):
    gui('shop_order.php', {'s': SLUG, 'customer_name': 'Khach ' + sdt, 'customer_phone': sdt, 'customer_address': 'HN', f'qty[{NON}]': 1}, f'shop.php?s={SLUG}')
    return re.search(r'order_view\.php\?id=(\d+)', trang('orders.php?status=DRAFT'))[1]


def tt(ma):
    h = chu(trang(f'order_view.php?id={ma}'))
    return 'huy' if 'Tự hủy: quá 1 giờ chưa duyệt' in h else 'con'


def dat_gio(n):
    gui('online_shop_settings.php', {'enabled': 1, 'shop_slug': SLUG, 'online_hold_hours': n})
    return re.search(r'name="online_hold_hours" value="(\d+)"', trang('online_shop_settings.php'))[1]


in_ra('gio giu hang: mac dinh 48', '48', re.search(r'name="online_hold_hours" value="(\d+)"', trang('online_shop_settings.php'))[1])
if len(sys.argv) > 2:
    quen, tra, lui = (dat_online(f'09120008{n:02d}') for n in range(3))
    tay = ban(NON, 1, 50000, draft=True, source='ONLINE')['order_id']
    khoa = re.search(r'\b[a-f0-9]{40}\b', trang('bank_reconcile.php'))[0]
    ma_don = re.search(r'\bDH[A-Z0-9]{6,}', chu(trang(f'order_view.php?id={tra}')))[0]
    trang(f'bank_webhook.php?key={khoa}', {'id': random.randint(1, 10**9), 'transferType': 'in', 'transferAmount': 10000, 'content': ma_don, 'accountNumber': '1', 'transactionDate': f'{NAY} 08:00:00'})
    don('order_advance.php', lui)
    don('order_revert.php', lui)
    ton_giu = ton()
    urllib.request.urlopen(sys.argv[2] + '&a=backdate', timeout=60).read()
    trang(f'shop.php?s={SLUG}')
    in_ra('don 2 gio, giu 48 gio: chua huy', 'con ' + ton_giu, tt(quen) + ' ' + ton())
    in_ra('dat giu hang 0 gio la tat', '0 con', dat_gio(0) + ' ' + (trang(f'shop.php?s={SLUG}') and tt(quen)))
    dat_gio(1)
    trang(f'shop.php?s={SLUG}')
    a_, b_, c_, n_ = ton_giu.split()
    in_ra('giu 1 gio: don bo quen tu huy, nha dung 1 mon', f'huy {a_} {b_} {c_} {int(n_) + 1}', tt(quen) + ' ' + ton())
    in_ra('... don khach da chuyen khoan, don da duyet roi lui, don nhan vien lap: giu nguyen', 'con con con', ' '.join(map(tt, (tra, lui, tay))))
    trang('orders.php')
    in_ra('... mo lai cac trang: khong nha hang lan hai', f'{a_} {b_} {c_} {int(n_) + 1}', ton())
    in_ra('... nhat ky ghi nguoi huy la He thong', 1, sum('Hệ thống' in chu(x) and 'Tự hủy' in x for x in re.findall(r'<tr[^>]*>.*?</tr>', trang('activity_log.php?action=ORDER_CANCEL'), re.S)))

# Nhom gia si va so ton theo chi nhanh: thu ngan, quan ly
gui('branches.php', {'action': 'create', 'name': 'Kho 2', 'phone': '', 'address': ''})
CN = {chu(t).strip(): i for i, t in re.findall(r'<option value="(\d+)"[^>]*>([^<]+)</option>', trang('inventory_import.php'))}
K2 = CN.pop('Kho 2')
K1 = next(iter(CN.values()))
gui('price_lists.php', {'action': 'create', 'name': 'Gia si dv'})
for ten in ('Nhom si dv', 'Nhom thuong dv'):
    gui('groups.php', {'action': 'create', 'name': ten, 'code': '', 'description': ''})
h = trang('groups.php')
BG = re.search(r'<option value="(\d+)"[^>]*>Gia si dv', h)[1]
NHOM = {}
for ten in ('Nhom si dv', 'Nhom thuong dv'):
    NHOM[ten] = re.search(r'<option value="(\d+)"[^>]*>\s*' + ten, trang('customer_form.php'))[1]
SI, THUONG = NHOM.values()
gui('groups.php', {'action': 'assign_price_list', 'group_id': SI, 'price_list_id': BG})
gui('customer_form.php', {'name': 'Khach si dv', 'phone': '0912000901', 'group_id': SI, 'discount_percent': 0})
gui('customer_form.php', {'name': 'Khach le dv', 'phone': '0912000902', 'group_id': '', 'discount_percent': 0})
KH = {sdt: re.search(r'customer_view\.php\?id=(\d+)', trang('customers.php?q=' + sdt))[1] for sdt in ('0912000901', '0912000902')}
duoi = random.randint(1, 10**9)
for vai in ('CASHIER', 'MANAGER'):
    gui('users.php', {'action': 'create', 'name': 'ZZ ' + vai, 'email': f'zzreg_{vai.lower()}{duoi}@example.com', 'password': 'Test1234', 'role': vai, 'branch_id': K1, 'hourly_wage': 0, 'commission_percent': 0})
chu_ch = thu_web.web


def vao(vai=None):
    thu_web.web = chu_ch
    if vai:
        thu_web.web = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        gui('login.php', {'email': f'zzreg_{vai.lower()}{duoi}@example.com', 'password': 'Test1234'})


def nhom(sdt):
    m = re.search(r'<option value="(\d+)" selected', trang('customer_form.php?id=' + KH[sdt]).split('id="f-group"')[1].split('</select>')[0])
    return {SI: 'si', THUONG: 'thuong'}.get(m and m[1], '-')


def doi_nhom(sdt, g):
    u = 'customer_form.php?id=' + KH[sdt]
    return chu(gui(u, {'name': 'Khach dv ' + sdt, 'phone': sdt, 'group_id': g, 'discount_percent': 0}))


def dat_ton(cn, sl):
    return chu(gui('inventory_save.php', {'product_id': NON, 'branch_id': cn, 'quantity': sl, 'min_stock': 0, 'redirect': 'inventory.php'}, 'inventory.php'))


vao('CASHIER')
h = doi_nhom('0912000902', SI)
in_ra('thu ngan dua khach vao nhom gia si: bi chan', '1', str(h.count('nhờ Quản lý chọn nhóm')))
doi_nhom('0912000902', THUONG)
doi_nhom('0912000901', '')
in_ra('thu ngan chon nhom thuong duoc; sua khach si thi nhom giu nguyen', 'thuong si', nhom('0912000902') + ' ' + nhom('0912000901'))
in_ra('... o chon nhom cua thu ngan khong co nhom gia si', 0, trang('customer_form.php').split('id="f-group"')[1].split('</select>')[0].count('Nhom si dv'))
vao('MANAGER')
doi_nhom('0912000902', SI)
in_ra('quan ly dua khach vao nhom gia si duoc', 'si', nhom('0912000902'))
h = dat_ton(K2, 77)
in_ra('quan ly chi nhanh 1 sua ton chi nhanh 2: bi chan', 1, h.count('chỉ sửa được tồn kho của chi nhánh mình'))
dat_ton(K1, 33)
gui('pos_switch_branch.php', {'branch_id': K2}, 'pos.php')
h = dat_ton(K2, 88)
in_ra('... doi noi ban sang chi nhanh 2 van bi chan', 1, h.count('chỉ sửa được tồn kho của chi nhánh mình'))
h = trang(f'product_form.php?id={NON}')
in_ra('... trang san pham chi co 1 o sua ton, chi nhanh kia chi xem', '1|1', f"{h.count('action="inventory_save.php"')}|{chu(h).count('Kho 2 SL: 0')}")
in_ra('... nhap ton tu file chi chon duoc chi nhanh minh', '1|0', '|'.join(str(len(re.findall(rf'<option value="{x}"', trang('inventory_import.php')))) for x in (K1, K2)))
vao()
dat_ton(K2, 5)
h = trang('inventory.php?q=DVNON')
in_ra('chu cua hang sua ton moi chi nhanh; quan ly da sua duoc chi nhanh minh', '33 5', ' '.join(re.search(rf'name="branch_id" value="{x}".*?name="quantity"[^>]*value="([\d.]+)"', h, re.S)[1] for x in (K1, K2)))
in_ra('doi chieu don duyet: khong bao lech', 1, int('Không phát hiện chỗ nào lệch' in trang('doi_chieu.php')))
