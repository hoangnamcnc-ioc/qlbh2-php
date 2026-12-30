# Phan don online, don dat truoc va hoa hong cua regression_test.sh, tinh bang mot cua hang thu rieng ('ZZTEST Reg', bo test tu xoa):
#   python tools/don_duyet_test.py https://app.kt-soft.vn
# Moi dong in ra: ten <TAB> mong doi <TAB> thuc te.
import re
import sys

sys.dont_write_bytecode = True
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
in_ra('doi chieu don duyet: khong bao lech', 1, int('Không phát hiện chỗ nào lệch' in trang('doi_chieu.php')))
