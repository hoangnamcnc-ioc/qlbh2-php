# Phan lo hang va nut thu doi soat cua regression_test.sh, tinh bang mot cua hang thu rieng ('ZZTEST Reg', bo test tu xoa):
#   python tools/lo_hang_test.py https://app.kt-soft.vn
# Moi dong in ra: ten <TAB> mong doi <TAB> thuc te. Lo doc tu trang Lo hang: "A" la kho dau, "B" la kho nhan.
import datetime
import json
import re
import sys

sys.dont_write_bytecode = True
from thu_web import D, NAY, ban, chu, gui, hang, in_ra, lap_cua_hang, tim, trang

lap_cua_hang('ZZ Lo')
SUA, BOT, BANH = hang('Sua lo', 'LOSUA', 30000, 0, 0), hang('Bot lo', 'LOBOT', 20000, 5000, 100), hang('Banh lo', 'LOBANH', 50000, 0, 0)
gui('branches.php', {'action': 'create', 'name': 'Kho B', 'phone': '', 'address': ''})
gui('suppliers.php', {'name': 'NCC lo', 'tax_code': '0312345678', 'address': 'HCM', 'phone': ''})
NCC = re.search(r'<option value="(\d+)"[^>]*>\s*NCC lo', trang('stock_receipt_form.php'))[1]
CN = {t.strip(): i for i, t in re.findall(r'<option value="(\d+)">([^<]+)</option>', trang('stock_transfer_form.php').split('id="from-branch"')[1].split('</select>')[0])}
KB = CN.pop('Kho B')
(TEN_A, KA), = CN.items()


def ngay(n):
    return (NAY + datetime.timedelta(n)).isoformat()


def nhap(sl, lo='', han='', sp=SUA, bt=''):
    h = gui('stock_receipt_form.php', [('supplier_id', NCC), ('product_id[]', sp), ('variant_id[]', bt), ('quantity[]', sl), ('cost_price[]', 10000), ('lot_number[]', lo), ('expiry_date[]', han),
                                       ('discount_amount', 0), ('extra_cost', 0), ('paid_amount', 0)])
    return re.search(r'\bPN\d+', chu(h))[0]


def lo(ten='Sua lo'):
    """cac lo con hang: 'A:L1=10 B:L1=2'"""
    kq = []
    for d in re.findall(r'<tr>(.*?)</tr>', trang('batches.php'), re.S):
        o = [chu(x).strip() for x in re.findall(r'<td[^>]*>(.*?)</td>', d, re.S)]
        if len(o) > 4 and o[0].startswith(ten):
            kq.append(f"{'B' if o[1] == 'Kho B' else 'A'}:{re.sub(r'^SX[0-9]+$', 'SX', o[2])}={o[4]}")
    return ' '.join(sorted(kq))


def chuyen(sl, tu=KA, den=KB, sp=SUA, bt=''):
    h = gui('stock_transfer_form.php', {'from_branch_id': tu, 'to_branch_id': den, 'note': '', 'product_id[]': sp, 'variant_id[]': bt, 'quantity[]': sl})
    return re.search(r'name="transfer_id" value="(\d+)"', h)[1], h


def xu_ly(ma, viec):
    return gui('stock_transfer_receive.php', {'transfer_id': ma, 'action': viec}, f'stock_transfer_view.php?id={ma}')


def tra_ncc(ma, sl):
    u = 'supplier_return_form.php?q=' + ma
    h = trang(u)
    gui('supplier_return_form.php', {'receipt_id': re.search(r'name="receipt_id" value="(\d+)"', h)[1], re.search(r'name="(qty\[\d+\])"', h)[1]: sl, 'reason': 'thu'}, u)


P1, P2 = nhap(10, 'L1', ngay(100)), nhap(5, 'L2', ngay(50))
in_ra('nhap hang mo hai lo', 'A:L1=10 A:L2=5', lo())
m, h = chuyen(7)
in_ra('gui 7 cai: tru lo het han truoc o kho gui', 'A:L1=8', lo())
in_ra('phieu chuyen ghi ro lo di theo hang', '1|1', f"{chu(h).count('lô L2, hạn')}|{chu(h).count('lô L1, hạn')}")
xu_ly(m, 'cancel')
in_ra('huy phieu chuyen: hang ve dung lo cu', 'A:L1=10 A:L2=5', lo())
m, h = chuyen(7)
xu_ly(m, 'receive')
in_ra('nhan hang: kho nhan co dung so lo, so luong', 'A:L1=8 B:L1=2 B:L2=5', lo())
xu_ly_lai = trang(f'stock_transfer_view.php?id={m}')
in_ra('phieu da nhan khong nhan lai duoc', 0, xu_ly_lai.count('value="receive"'))
m, h = chuyen(1)
xu_ly(m, 'receive')
in_ra('chuyen them cung lo: gop vao lo dang co', 'A:L1=7 B:L1=3 B:L2=5', lo())
m, h = chuyen(6, KB, KA)
xu_ly(m, 'receive')
in_ra('chuyen nguoc ve kho dau', 'A:L1=8 A:L2=5 B:L1=2', lo())

P3 = nhap(4, 'L0', ngay(10))
tra_ncc(P1, 3)
in_ra('tra NCC 3 cai cua phieu 1: tru lo cua chinh phieu do, khong tru lo het han truoc', 'A:L0=4 A:L1=5 A:L2=5 B:L1=2', lo())
P4 = nhap(6)
tra_ncc(P4, 2)
in_ra('tra NCC hang khong ghi lo: cac lo giu nguyen', 'A:L0=4 A:L1=5 A:L2=5 B:L1=2', lo())

gui('san_xuat.php?tab=recipe', {'action': 'save_recipe', 'product_id': BANH, 'lines_json': json.dumps([{'id': SUA, 'qty': 1}, {'id': BOT, 'qty': 2}])})
sx = {'action': 'produce', 'product_id': BANH, 'qty': 5, 'extra_cost': 0, 'prod_date': D, 'note': '', 'lines_json': json.dumps([{'id': SUA, 'qty': 5}, {'id': BOT, 'qty': 10}])}
h = gui('san_xuat.php', {**sx, 'han_dung': ngay(-1)})
in_ra('san xuat: han dung truoc ngay san xuat bi tu choi, khong tru lo', '1|A:L0=4 A:L1=5 A:L2=5 B:L1=2', f"{chu(h).count('Hạn dùng của thành phẩm phải từ')}|{lo()}")
gui('san_xuat.php', {**sx, 'han_dung': ngay(7)})
in_ra('san xuat dung 5 sua: tru lo nguyen lieu het han truoc', 'A:L1=5 A:L2=4 B:L1=2', lo())
in_ra('... thanh pham co han thanh mot lo moi', 'A:SX=5', lo('Banh lo'))
gui('san_xuat.php', {**sx, 'han_dung': ''})
in_ra('san xuat khong ghi han: khong mo lo thanh pham', 'A:SX=5|A:L1=4 B:L1=2', f"{lo('Banh lo')}|{lo()}")

d = ban(SUA, 1, 30000, customer_phone='0912345001', paid_amount=0)
h = chu(gui('bank_reconcile.php', {'action': 'simulate', 'amount': 50000, 'content': 'CK ' + d['code']}))
in_ra('thu doi soat: nhan ra don, noi ro se ghi thu bao nhieu', 1, h.count(f"Khớp đơn {d['code']}. Nếu là tiền thật sẽ ghi thu 30.000, dư 20.000"))
in_ra('... khong ghi giao dich, don van con thieu 30.000', '1|1', f"{h.count('Chưa nhận giao dịch nào')}|{int(bool(re.search('Còn phải trả 30.000', chu(trang('order_view.php?id=%s' % d['order_id'])))))}")
in_ra('doi chieu lo hang: khong bao lech', 1, int('Không phát hiện chỗ nào lệch' in trang('doi_chieu.php')))

# Hang co bien the: moi bien the co lo rieng. Hang nhap truoc khi tach bien the co lo, chia ton thi lo di theo.
AO = hang('Kem lo', 'LOKEM', 40000, 0, 0)
nhap(6, 'K0', ngay(20), AO)
for m_ in 'MN':
    gui('variant_save.php', {'product_id': AO, 'sku': f'LOKEM-{m_}', 'name': f'Vi {m_}', 'cost_price': 10000, 'sell_price': 40000, 'initial_qty': 0}, f'product_form.php?id={AO}')
VM, VN = (next(x['variant_id'] for x in tim('LOKEM') if x['sku'] == f'LOKEM-{m_}') for m_ in 'MN')
gui('variant_update.php', {'action': 'split', 'product_id': AO, 'variant_id': VM, 'branch_id': KA, 'quantity': 4}, f'product_form.php?id={AO}')
in_ra('chia ton cho bien the: lo di theo so hang duoc chia', 'A:K0=4|-|1', f"{lo('Kem lo - Vi M')}|{lo('Kem lo - Vi N') or '-'}|{trang('batches.php').count('Lô chưa ghi biến thể')}")
gui('variant_update.php', {'action': 'split', 'product_id': AO, 'variant_id': VN, 'branch_id': KA, 'quantity': 2}, f'product_form.php?id={AO}')
P5 = nhap(5, 'K1', ngay(9), AO, VN)
P6 = nhap(3, 'K2', ngay(5), AO, VM)
in_ra('nhap hang bien the: lo ghi dung bien the', 'A:K0=4 A:K2=3|A:K0=2 A:K1=5', f"{lo('Kem lo - Vi M')}|{lo('Kem lo - Vi N')}")
lo_pos = [(x['variant_id'], x['lot_number']) for x in json.loads(trang(f'pos_batches.php?product_ids={AO}'))]
in_ra('POS xem lo truoc khi ban: lo gan han cua tung bien the', 'K2 K1', ' '.join(next(l for v, l in lo_pos if int(v) == int(x)) for x in (VM, VN)))
d = ban(AO, 4, 40000, bt=VM, paid_amount=160000)
in_ra('ban 4 vi M: chi tru lo cua vi M, het han truoc', 'A:K0=3|A:K0=2 A:K1=5', f"{lo('Kem lo - Vi M')}|{lo('Kem lo - Vi N')}")
gui('order_cancel.php', {'order_id': d['order_id'], 'reason': 'thu'}, 'order_view.php?id=%s' % d['order_id'])
in_ra('huy don: hang ve dung lo', 'A:K0=4 A:K2=3', lo('Kem lo - Vi M'))
d = ban(AO, 1, 40000, bt=VM, draft=True)
u = 'order_edit_items.php?id=%s' % d['order_id']


def sua_don(sl):
    gui('order_edit_items.php', {'id': d['order_id'], re.search(r'name="(qty\[\d+\])"', trang(u))[1]: sl}, u)
    return lo('Kem lo - Vi M')


in_ra('sua don cua bien the 1 len 4, xuong 2, huy don: lo tru va hoan dung', 'A:K0=3|A:K0=3 A:K2=2|A:K0=4 A:K2=3', '|'.join(sua_don(n) for n in (4, 2)) + '|' + (gui('order_cancel.php', {'order_id': d['order_id'], 'reason': 'thu'}, 'order_view.php?id=%s' % d['order_id']) and lo('Kem lo - Vi M')))
m, h = chuyen(6, sp=AO, bt=VN)
xu_ly(m, 'receive')
in_ra('chuyen kho bien the: kho nhan co dung lo', 'A:K0=1 B:K0=1 B:K1=5', lo('Kem lo - Vi N'))
tra_ncc(P6, 1)
in_ra('tra NCC hang bien the: tru lo cua chinh phieu do', 'A:K0=4 A:K2=2', lo('Kem lo - Vi M'))
gui('xuat_huy.php', {'branch_id': KA, 'item': f'{AO}:{VM}', 'batch_id': '', 'quantity': 3, 'reason': 'EXPIRED', 'note': ''})
in_ra('xuat huy khong chon lo: tru lo het han truoc cua bien the', 'A:K0=3', lo('Kem lo - Vi M'))
ma_lo = re.search(r'xuat_huy\.php\?batch_id=(\d+)', next(x for x in re.findall(r'<tr>.*?</tr>', trang('batches.php'), re.S) if 'Vi M' in x))[1]
in_ra('nut Xuat huy o trang Lo hang chon san dung bien the', 1, len(re.findall(rf'<option value="{AO}:{VM}" selected', trang(f'xuat_huy.php?batch_id={ma_lo}'))))
gui('xuat_huy.php', {'branch_id': KA, 'item': f'{AO}:{VN}', 'batch_id': ma_lo, 'quantity': 1, 'reason': 'OTHER', 'note': ''})
in_ra('khong xuat huy duoc lo cua bien the khac', 'A:K0=3|A:K0=1 B:K0=1 B:K1=5', f"{lo('Kem lo - Vi M')}|{lo('Kem lo - Vi N')}")
them = {'action': 'create', 'branch_id': KA, 'lot_number': 'K9', 'expiry_date': ngay(3), 'quantity': 1}
h = gui('batches.php', {**them, 'product_id': AO})
in_ra('them lo ma khong chon bien the: bi tu choi', 1, chu(h).count('chọn đúng biến thể'))
gui('batches.php', {**them, 'product_id': f'{AO}:{VN}'})
in_ra('them lo cho dung bien the', 'A:K0=1 A:K9=1 B:K0=1 B:K1=5', lo('Kem lo - Vi N'))
