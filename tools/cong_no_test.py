# Phan cong no khach, nha cung cap, huy phieu thu chi cua regression_test.sh, tinh bang mot cua hang thu rieng ('ZZTEST Reg', bo test tu xoa):
#   python tools/cong_no_test.py https://app.kt-soft.vn
# Moi dong in ra: ten <TAB> mong doi <TAB> thuc te. So mong doi deu tinh tay tu cac chung tu tao trong kich ban nay.
import io
import random
import re
import sys
import uuid
import zipfile

sys.dont_write_bytecode = True
from thu_web import D, NAM, ban, chu, gui, hang, in_ra, lap_cua_hang, mot_tra, so, tai, the, tien, trang

lap_cua_hang('ZZ No')
GAO = hang('Gao cong no', 'CNGAO', 100000, 60000, 500)


def khach(ten):
    sdt = f'09{random.randint(10**7, 10**8 - 1)}'
    gui('customer_form.php', {'name': ten, 'phone': sdt})
    return re.search(r'customer_view\.php\?id=(\d+)', trang('customers.php?q=' + sdt))[1], sdt


def chiu(k, sl, tra=0, **t):
    return ban(GAO, sl, 100000, customer_phone=k[1], paid_amount=tra, **t)


def no(k):
    return the(trang('customer_view.php?id=' + k[0]), 'Công nợ hiện tại')


def con(d):
    m = re.search(r'Còn phải trả ([\d.]+)', chu(trang(f"order_view.php?id={d['order_id']}")))
    return m[1] if m else '0'


def quy():
    return so(the(trang('cashbook.php'), 'Tồn cuối kỳ'))


def ma_phieu(h):
    """ma phieu trong thong bao vua thu, vua tra"""
    m = re.search(r'alert-success">[^<]*<a href="cashbook\.php\?phieu=(\w+)"', h)
    return m[1] if m else '?'


def thu(k, x):
    return ma_phieu(gui(f'customer_view.php?id={k[0]}', {'amount': x, 'method': 'CASH'}))


def thu_don(d, x):
    return gui('order_pay.php', {'order_id': d['order_id'], 'amount': x, 'method': 'CASH'}, 'orders.php')


def huy(ma, ly_do='thu huy'):
    u = 'cashbook.php?phieu=' + ma
    return chu(gui(u, {'action': 'huy', 'phieu': ma, 'ly_do_huy': ly_do}))


def buoc(d, n, u='order_advance.php'):
    for _ in range(n):
        gui(u, {'order_id': d['order_id']}, 'orders.php')


gui('cashbook.php', {'type': 'OWNER_DEPOSIT', 'amount': 5000000, 'reason': 'Tien co san', 'payment_method': 'CASH'})

# ---- thu no o trang khach phai tru vao don: don khong doi tien lan nua, thu tiep khong vao quy
k = khach('Khach mot')
d = chiu(k, 1)
q = quy()
thu(k, 100000)
in_ra('thu no o trang khach: no 0, don cung het no, quy +100.000', '0|0|100000', f'{no(k)}|{con(d)}|{quy() - q:.0f}')
h = chu(thu_don(d, 100000))
in_ra('... thu tiep o don: bao da du, quy khong doi', '1|100000', f"{int('đã thanh toán đủ' in h)}|{quy() - q:.0f}")
gui('order_cancel.php', {'order_id': d['order_id'], 'reason': 'x'}, 'orders.php')
in_ra('... huy don do: hoan lai du 100.000 khach da tra', '0|0', f'{no(k)}|{quy() - q:.0f}')

# ---- tra hang: khach con thieu tien thi tru vao so thieu truoc, da tra du thi hoan tien
d = chiu(k, 2)
q = quy()
thu(k, 200000)
mot_tra(d, 1)
in_ra('da thu 200.000 roi tra 1: hoan 100.000, khong con no', '0|0|100000', f'{no(k)}|{con(d)}|{quy() - q:.0f}')
d = chiu(k, 2)
mot_tra(d, 1)
in_ra('mua chiu 200.000, tra 1: no va don cung con 100.000, quy khong doi', '100.000|100.000|100000', f'{no(k)}|{con(d)}|{quy() - q:.0f}')
thu_don(d, 200000)
in_ra('... thu 200.000 o don chi ghi 100.000 con thieu', '0|0|200000', f'{no(k)}|{con(d)}|{quy() - q:.0f}')

# ---- no cu: ghi bang tay, thu tru vao khoan cu nhat truoc, huy phieu thu thi no tro lai
k = khach('Khach no cu')
dieu = {'action': 'dieu_chinh_no', 'ngay': f'{NAM - 1}-01-15', 'ly_do': 'So tay'}
gui(f'customer_view.php?id={k[0]}', {**dieu, 'chieu': 'tang', 'so_tien': 50000})
d = chiu(k, 1)
in_ra('no cu 50.000 + don 100.000', '150.000|15/01/%d' % (NAM - 1), f"{no(k)}|{'15/01/%d' % (NAM - 1) if '15/01/%d' % (NAM - 1) in chu(trang('customer_view.php?id=' + k[0])) else '-'}")
q = quy()
p = thu(k, 70000)
in_ra('... thu 70.000: tru no cu 50.000, don 20.000', '80.000|80.000|70000', f'{no(k)}|{con(d)}|{quy() - q:.0f}')
h = gui(f'customer_view.php?id={k[0]}', {**dieu, 'chieu': 'giam', 'so_tien': 10000})
in_ra('... no cu da het: khong giam duoc no cua don o day', '1|80.000', f"{int('Khách không có nợ cũ' in chu(h))}|{no(k)}")
in_ra('... huy phieu phai co ly do', '1|80.000', f"{int('nhập lý do' in huy(p, ''))}|{no(k)}")
huy(p)
in_ra('... huy phieu thu: khach no lai 150.000, don 100.000, quy nhu cu', '150.000|100.000|0', f'{no(k)}|{con(d)}|{quy() - q:.0f}')
in_ra('... huy lan nua: khong duoc', '1|150.000', f"{int('Phiếu này đã được hủy' in huy(p) if 'name=\"ly_do_huy\"' in trang('cashbook.php?phieu=' + p) else 'Phiếu hủy: ' + p + '-H' in chu(trang('cashbook.php?phieu=' + p)))}|{no(k)}")
thu_don(d, 30000)
p = re.search(r'Mở phiếu để hủy:\s*<a href="cashbook\.php\?phieu=(\w+)', trang(f"order_view.php?id={d['order_id']}"))[1]
huy(p)
in_ra('thu 30.000 o don roi huy phieu do: no 150.000, don 100.000', '150.000|100.000|0', f'{no(k)}|{con(d)}|{quy() - q:.0f}')
thu(k, 150000)

# ---- don dat truoc: hoan thanh con thieu tien thi vao cong no, lui buoc thi bo ra; khong gan khach van thu duoc tien
k = khach('Khach dat truoc')
d = chiu(k, 1, draft=True)
h = chu(thu_don(d, 10000))
in_ra('don chua duyet: khong thu tien, bao ro', '1', int('Đơn chưa duyệt' in h))
buoc(d, 1)
thu_don(d, 60000)
in_ra('dat truoc 100.000, da thu 60.000: chua ghi no', '0|40.000', f'{no(k)}|{con(d)}')
buoc(d, 3)
in_ra('... giao xong con thieu 40.000: vao cong no khach', '40.000|40.000', f'{no(k)}|{con(d)}')
buoc(d, 1, 'order_revert.php')
in_ra('... lui khoi buoc Hoan thanh: bo khoi cong no', '0|40.000', f'{no(k)}|{con(d)}')
buoc(d, 1)
p = re.search(r'Mở phiếu để hủy:\s*<a href="cashbook\.php\?phieu=(\w+)', trang(f"order_view.php?id={d['order_id']}"))[1]
huy(p)
in_ra('... huy phieu thu 60.000: ca 100.000 nam trong cong no', '100.000|100.000', f'{no(k)}|{con(d)}')
thu(k, 100000)
d = ban(GAO, 1, 100000, draft=True)
buoc(d, 4)
in_ra('don khong gan khach giao xong chua thu tien: doi chieu bao', 1, int(d['code'] in trang('doi_chieu.php')))
thu_don(d, 100000)
in_ra('... van ghi thu duoc o trang don', '0', con(d))

# ---- phieu nhap tay va chuyen quy: huy thi quy, chi phi tro lai nhu truoc
q = quy()


def phieu_dau():
    return re.search(r'href="cashbook\.php\?phieu=(P[CT]\d+)"', trang('cashbook.php'))[1]


gui('cashbook.php', {'type': 'PAYMENT', 'amount': 700000, 'reason': 'Tien dien go nham', 'payment_method': 'CASH'})
co = chu(trang('chi_phi.php')).count('Tien dien go nham')
h = huy(phieu_dau())
in_ra('huy phieu chi tay: quy nhu cu, khong con trong Chi phi', '1|0|0', f"{min(co, 1)}|{quy() - q:.0f}|{chu(trang('chi_phi.php')).count('Tien dien go nham')}")
gui('cashbook.php', {'type': 'TO_BANK', 'amount': 300000, 'reason': '', 'payment_method': 'CASH'})
tm = the(trang('cashbook.php?payment_method=CASH'), 'Tồn cuối kỳ')
huy(phieu_dau())
in_ra('huy lan chuyen quy: ca hai phieu, tien mat tro lai', '300000|0', f"{so(the(trang('cashbook.php?payment_method=CASH'), 'Tồn cuối kỳ')) - so(tm):.0f}|{quy() - q:.0f}")
d = chiu(k, 1, 100000)
p = re.search(r'phieu=(\w+)"[^>]*>\w+</a></td>\s*<td>\s*<span class="badge badge-green">.{0,900}?' + d['code'], trang('cashbook.php'), re.S)[1]
in_ra('tien thu luc ban hang: khong huy o so quy, chi cach huy don', '0|1', f"{trang('cashbook.php?phieu=' + p).count('ly_do_huy')}|{int('không hủy ở sổ quỹ' in chu(trang('cashbook.php?phieu=' + p)))}")

# ---- nha cung cap: tra no tru vao phieu nhap, huy phieu chi thi no lai; no cu ghi bang tay
gui('suppliers.php', {'name': 'NCC cong no', 'tax_code': '001099012346', 'address': 'HN', 'phone': ''})
n = re.search(r'<option value="(\d+)"[^>]*>\s*NCC cong no', trang('stock_receipt_form.php'))[1]
cn = re.search(r'name="branch_id" value="(\d+)"', trang('inventory.php'))[1]


def nhap(sl):
    gui('stock_receipt_form.php', [('supplier_id', n), ('reference_no', ''), ('discount_amount', 0), ('extra_cost', 0), ('paid_amount', 0),
                                   ('product_id[]', GAO), ('variant_id[]', ''), ('quantity[]', sl), ('cost_price[]', 60000)])


def tra_ncc(sl):
    ma = re.search(r'stock_receipt_view\.php\?id=\d+"[^>]*>(PN\w+)<', trang('supplier_view.php?id=' + n))[1]
    h = trang('supplier_return_form.php?q=' + ma)
    return gui('supplier_return_form.php', {'receipt_id': re.search(r'name="receipt_id" value="(\d+)"', h)[1], re.search(r'qty\[\d+\]', h)[0]: sl, 'reason': 'loi'}, 'supplier_return_form.php?q=' + ma)


nhap(10)


def no_ncc():
    h = trang('supplier_view.php?id=' + n)
    m = re.search(r'stock_receipt_view\.php\?id=(\d+)', h)[1]
    x = re.search(r'Còn phải trả ([\d.]+)', chu(trang('stock_receipt_view.php?id=' + m)))
    return the(h, 'Công nợ phải trả') + '|' + (x[1] if x else '0')


in_ra('nhap chiu 600.000: no nha cung cap va phieu nhap', '600.000|600.000', no_ncc())
q = quy()
p = ma_phieu(gui('supplier_view.php?id=' + n, {'amount': 400000, 'method': 'CASH', 'branch_id': cn}))
in_ra('... tra 400.000: ca hai con 200.000', '200.000|200.000|-400000', f'{no_ncc()}|{quy() - q:.0f}')
huy(p)
in_ra('... huy phieu chi: no lai 600.000, quy nhu cu', '600.000|600.000|0', f'{no_ncc()}|{quy() - q:.0f}')
dieu = {'action': 'dieu_chinh_no', 'ly_do': 'So tay'}
gui('supplier_view.php?id=' + n, {**dieu, 'chieu': 'tang', 'so_tien': 200000})
h = chu(gui('supplier_view.php?id=' + n, {**dieu, 'chieu': 'giam', 'so_tien': 900000}))
in_ra('... ghi them no cu 200.000; giam qua so no thi bao loi', '1|800.000|600.000', f"{int('không giảm quá số đó' in h)}|{no_ncc()}")
gui('supplier_view.php?id=' + n, {**dieu, 'chieu': 'giam', 'so_tien': 300000})
in_ra('... giam 300.000: het no cu 200.000, phieu nhap con 500.000', '500.000|500.000|0', f'{no_ncc()}|{quy() - q:.0f}')

gui('supplier_view.php?id=' + n, {'amount': 500000, 'method': 'BANK_TRANSFER', 'branch_id': cn})
h = chu(tra_ncc(2))
in_ra('tra 2 x 60.000 khi da tra du tien: nha cung cap con phai tra lai 120.000', '1|120.000', f"{int('còn phải trả lại cửa hàng 120.000' in h)}|{the(trang('supplier_view.php?id=' + n), 'NCC phải trả lại cửa hàng')}")
q = quy()
p = ma_phieu(gui('supplier_view.php?id=' + n, {'action': 'nhan_lai', 'amount': 50000, 'method': 'CASH'}))
in_ra('... nhan lai 50.000: quy tang, con 70.000', '70.000|50000', f"{the(trang('supplier_view.php?id=' + n), 'NCC phải trả lại cửa hàng')}|{quy() - q:.0f}")
nhap(3)
in_ra('... nhap tiep 180.000: tu tru 70.000, con no 110.000', '110.000|110.000', no_ncc())
huy(p)
in_ra('... huy phieu nhan lai 50.000: chi con no 60.000', '60.000|60.000|0', f'{no_ncc()}|{quy() - q:.0f}')

# ---- nhap khach tu Excel co cot No cu: chi ghi cho khach moi
s1, s2 = f'08{random.randint(10**7, 10**8 - 1)}', k[1]
dong = ''.join(f'<row r="{i}">' + ''.join(f'<c r="{c}{i}" t="inlineStr"><is><t>{x}</t></is></c>' for c, x in zip('ABC', r)) + '</row>' for i, r in enumerate((('Tên khách hàng', 'Số điện thoại', 'Nợ cũ'), ('Khach Excel', s1, '70.000'), ('Khach dat truoc', s2, '99000')), 1))
b = io.BytesIO()
with zipfile.ZipFile(b, 'w') as z:
    z.writestr('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>')
    z.writestr('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>')
    z.writestr('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="S" sheetId="1" r:id="rId1"/></sheets></workbook>')
    z.writestr('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>')
    z.writestr('xl/worksheets/sheet1.xml', f'<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>{dong}</sheetData></worksheet>')
gx = uuid.uuid4().hex
csrf = re.search(r'name="csrf" value="([^"]+)', trang('customers_import.php'))[1]
than = (f'--{gx}\r\nContent-Disposition: form-data; name="csrf"\r\n\r\n{csrf}\r\n--{gx}\r\nContent-Disposition: form-data; name="file"; filename="k.xlsx"\r\n'
        'Content-Type: application/octet-stream\r\n\r\n').encode() + b.getvalue() + f'\r\n--{gx}--\r\n'.encode()
h = tai('customers_import.php', than, {'Content-Type': 'multipart/form-data; boundary=' + gx})[0].decode()
h = chu(trang('customers_import.php', {'csrf': re.findall(r'name="csrf" value="([^"]+)', h)[-1], 'action': 'confirm'}))
ex = re.search(r'customer_view\.php\?id=(\d+)', trang('customers.php?q=' + s1))
in_ra('nhap Excel cot No cu: khach moi no 70.000, khach da co giu nguyen', '1|70.000|0', f"{int('Ghi nợ cũ cho 1 khách, tổng 70.000' in h)}|{no((ex[1], s1)) if ex else '?'}|{no(k)}")

in_ra('doi chieu cong no: khong bao lech', 1, int('Không phát hiện chỗ nào lệch' in trang('doi_chieu.php')))
