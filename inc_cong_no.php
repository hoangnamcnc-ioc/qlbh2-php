<?php
/**
 * Cong no khach va nha cung cap: thu no tru vao tung don, no cu (truoc khi dung phan mem), huy phieu thu chi ghi nham.
 * Thu tu khoa trong moi giao dich: don hang (theo id) -> khach hang; nha cung cap -> phieu nhap. Giu dung thu tu nay de 2 nguoi khong cho khoa lan nhau.
 */

const THU_NO_TRUC_TIEP = 'Thu nợ trực tiếp';   // khach tra no chung, khong chi ro don
const HUY_THU_NO = 'Hủy thu nợ';
const HUY_THU_NO_TRUC_TIEP = 'Hủy thu nợ trực tiếp';
const THU_CHUYEN_KHOAN = 'Thu chuyển khoản đơn hàng ';   // dau ly do phieu thu do doi soat ngan hang ghi (bank_reconcile.php, inc_bank.php)

/** Id cac don khach con no (co dong ghi no, chua huy). Doc TRUOC khi mo giao dich de khoa theo id. */
function donKhachConNo(PDO $pdo, int $khachId): array
{
    $st = $pdo->prepare(
        "SELECT o.id FROM customer_debt_entries e JOIN orders o ON o.id = e.order_id
         WHERE e.customer_id = ? AND o.status NOT IN ('CANCELLED','DRAFT') GROUP BY o.id HAVING SUM(e.amount) > 0 ORDER BY o.id"
    );
    $st->execute([$khachId]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

/** Khoa cac don roi khoa khach; tra ve dong khach (name, debt) cua cua hang dang dang nhap, khong co thi null. */
function khoaDonVaKhach(PDO $pdo, array $donIds, int $khachId, int $tenantId): ?array
{
    if ($donIds) {
        sort($donIds);
        $pdo->query('SELECT id FROM orders WHERE id IN (' . implode(',', array_map('intval', $donIds)) . ') ORDER BY id FOR UPDATE')->fetchAll();
    }
    $st = $pdo->prepare('SELECT name, debt FROM customers WHERE id = ? AND tenant_id = ? FOR UPDATE');
    $st->execute([$khachId, $tenantId]);
    return $st->fetch() ?: null;
}

/**
 * Cac khoan khach con no, cu nhat truoc: [['order_id' => id|null, 'code' => ma don|null, 'tu' => ngay phat sinh, 'no' => so tien], ...].
 * order_id null: no cu khong gan don nao = tong no cua khach ($no) tru phan no cua cac don.
 */
function khoanNoCuaKhach(PDO $pdo, int $khachId, float $no): array
{
    $st = $pdo->prepare(
        'SELECT o.id AS order_id, o.code, SUM(e.amount) AS ghi, MIN(e.created_at) AS tu, ' . sqlConPhaiThu() . " AS con
         FROM customer_debt_entries e JOIN orders o ON o.id = e.order_id
         WHERE e.customer_id = ? AND o.status NOT IN ('CANCELLED','DRAFT') GROUP BY o.id HAVING ghi > 0 AND con > 0"
    );
    $st->execute([$khachId]);
    $ds = [];
    foreach ($st->fetchAll() as $r) {
        $ds[] = ['order_id' => (int) $r['order_id'], 'code' => $r['code'], 'tu' => $r['tu'], 'no' => min((float) $r['ghi'], (float) $r['con'])];
    }
    $noCu = round($no - array_sum(array_column($ds, 'no')), 2);
    if ($noCu > 0) {
        $st = $pdo->prepare("SELECT MIN(created_at) FROM customer_debt_entries WHERE customer_id = ? AND order_id IS NULL AND amount > 0 AND COALESCE(note, '') NOT LIKE '" . HUY_THU_NO . "%'");
        $st->execute([$khachId]);
        $ds[] = ['order_id' => null, 'code' => null, 'tu' => (string) $st->fetchColumn(), 'no' => $noCu];
    }
    usort($ds, static fn(array $a, array $b): int => [$a['tu'], (int) $a['order_id']] <=> [$b['tu'], (int) $b['order_id']]);
    return $ds;
}

/** "đơn DH1 100.000, nợ cũ 50.000" tu danh sach [ma don ('' = no cu) => so tien]. */
function keKhoanNo(array $khoan): string
{
    $s = [];
    foreach ($khoan as $ma => $tien) $s[] = ($ma === '' ? 'nợ cũ' : 'đơn ' . $ma) . ' ' . money($tien);
    return implode(', ', array_slice($s, 0, 5)) . (count($s) > 5 ? ' và ' . (count($s) - 5) . ' khoản khác' : '');
}

/** Ma cac phieu thu them (chua huy) da tru vao mot don, de quan ly mo ra huy khi thu nham. */
function phieuThuNoCuaDon(PDO $pdo, int $orderId): array
{
    $st = $pdo->prepare("SELECT code FROM cashbook_entries WHERE order_id = ? AND type = 'RECEIPT' AND amount > 0 AND (reason LIKE 'Thu nợ đơn hàng %' OR reason LIKE ?)");
    $st->execute([$orderId, THU_CHUYEN_KHOAN . '%']);
    $ma = $st->fetchAll(PDO::FETCH_COLUMN);
    $st = $pdo->prepare('SELECT note FROM customer_debt_entries WHERE order_id = ? AND amount < 0 AND note LIKE ?');
    $st->execute([$orderId, THU_NO_TRUC_TIEP . ', phiếu %']);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $note) $ma[] = mb_substr($note, mb_strlen(THU_NO_TRUC_TIEP . ', phiếu '));
    if (!$ma = array_values(array_unique($ma))) return [];
    $st = $pdo->prepare('SELECT code FROM cashbook_entries WHERE code IN (' . implode(',', array_fill(0, count($ma), '?')) . ')');
    $st->execute(array_map(static fn($m) => $m . '-H', $ma));
    $daHuy = $st->fetchAll(PDO::FETCH_COLUMN);
    return array_values(array_filter($ma, static fn($m) => !in_array($m . '-H', $daHuy, true)));
}

/** Ghi chu cong no cho nguoi xem; quan ly bam duoc ma phieu de xem hoac huy phieu thu. */
function ghiChuNo(?string $note): string
{
    $s = e((string) $note);
    return isManagerTier() ? preg_replace('/(, phiếu )(PT[0-9A-Z]+)$/u', '$1<a href="cashbook.php?phieu=$2">$2</a>', $s) : $s;
}

/** Thong bao sau khi thu no: "Đã thu 100.000 của A, phiếu PT1: đơn DH1 60.000, nợ cũ 40.000." (da thoat ky tu HTML) */
function thongBaoThuNo(float $soTien, string $ten, string $ma, array $tru): string
{
    return 'Đã thu ' . money($soTien) . ' của ' . e($ten) . ($tru ? ', trừ vào ' . e(keKhoanNo($tru)) : '') . '. Phiếu thu '
        . (isManagerTier() ? '<a href="cashbook.php?phieu=' . urlencode($ma) . '">' . e($ma) . '</a>.' : e($ma) . '.');
}

/**
 * Khach tra no, khong chi ro don: mot phieu thu, tien tru vao khoan no cu nhat truoc. Don nao duoc tru thi ghi luon la khach da tra cho don do;
 * neu khong, trang don van doi tien lan nua, con huy don hay tra hang thi khong hoan lai tien khach da dua.
 * Tra ve ['loi' => cau bao loi] hoac ['ma' => ma phieu thu, 'tru' => [ma don ('' = no cu) => so tien]].
 */
function thuNoKhach(PDO $pdo, int $khachId, float $soTien, string $hinhThuc, int $chiNhanh, int $userId): array
{
    if (!$chiNhanh) return ['loi' => LOI_CHUA_CO_CHI_NHANH];
    $soTien = round($soTien, 2);
    $tenantId = (int) currentTenantId();
    canDoiNoKhach($pdo, $tenantId, $khachId);
    $donIds = donKhachConNo($pdo, $khachId);
    $pdo->beginTransaction();
    try {
        // Doc lai so no sau khi khoa: bam 2 lan lien tiep khong cung vuot qua kiem tra "so thu <= so no" roi cung tru no.
        $kh = khoaDonVaKhach($pdo, $donIds, $khachId, $tenantId);
        if (!$kh || $soTien <= 0 || $soTien > (float) $kh['debt']) {
            $pdo->rollBack();
            return ['loi' => 'Số tiền phải lớn hơn 0 và không vượt quá số đang nợ.'];
        }
        $ma = recordCashbookEntry($chiNhanh, 'RECEIPT', $soTien, THU_NO_TRUC_TIEP . ' KH ' . $kh['name'], $hinhThuc, $userId);
        $ghiChu = THU_NO_TRUC_TIEP . ', phiếu ' . $ma;
        $con = $soTien;
        $tru = [];
        foreach (khoanNoCuaKhach($pdo, $khachId, (float) $kh['debt']) as $k) {
            $x = round(min($con, $k['no']), 2);
            if ($x <= 0 || ($k['order_id'] && !in_array($k['order_id'], $donIds, true))) continue;   // don vua lap sau khi khoa: de lan sau
            ghiNoKhach($pdo, $khachId, $k['order_id'], -$x, $ghiChu, $userId);
            if ($k['order_id']) congTienVaoDon($pdo, $k['order_id'], $x, $hinhThuc);
            $tru[(string) $k['code']] = $x;
            $con = round($con - $x, 2);
        }
        if ($con > 0) ghiNoKhach($pdo, $khachId, null, -$con, $ghiChu, $userId);
        logActivity('CUSTOMER_DEBT_PAY', "customer_id=$khachId amount=$soTien phieu=$ma");
        $pdo->commit();
        return ['ma' => $ma, 'tru' => $tru];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('thuNoKhach: ' . $e->getMessage());
        return ['loi' => 'Không ghi nhận được khoản thu, vui lòng thử lại.'];
    }
}

/**
 * Cac lan thu no truoc day chi tru vao no chung cua khach, khong tru vao don nao. Khach nao co tong no cua cac don lon hon no thuc te thi gan cac lan thu do
 * vao don cu nhat truoc. Khong doi so no cua khach, khong doi so quy. $tenantId = 0: moi cua hang; $khachId > 0: chi khach do. Tra ve so khach da can doi.
 * Goi tu trang web thi lam toi da 3 giay, con lai de lan mo trang sau hoac daily_cron.php.
 */
function canDoiNoKhach(PDO $pdo, int $tenantId = 0, int $khachId = 0): int
{
    $st = $pdo->prepare(
        'SELECT c.id, c.debt, c.tenant_id, SUM(e.amount) AS ghi, ' . sqlConPhaiThu() . " AS con
         FROM customer_debt_entries e JOIN customers c ON c.id = e.customer_id JOIN orders o ON o.id = e.order_id
         WHERE " . ($khachId ? 'c.id = ' . $khachId . ' AND ' : '') . "(? = 0 OR c.tenant_id = ?) AND o.status NOT IN ('CANCELLED','DRAFT')
         GROUP BY o.id, c.id, c.debt, c.tenant_id HAVING ghi > 0 AND con > 0"
    );
    $st->execute([$tenantId, $tenantId]);
    $khach = [];
    foreach ($st->fetchAll() as $r) {
        $khach[(int) $r['id']] ??= ['debt' => (float) $r['debt'], 'tenant' => (int) $r['tenant_id'], 'don' => 0.0];
        $khach[(int) $r['id']]['don'] += min((float) $r['ghi'], (float) $r['con']);
    }
    $n = 0;
    $han = $tenantId ? microtime(true) + 3 : INF;
    foreach ($khach as $id => $k) {
        if (microtime(true) > $han) break;
        if ($k['don'] > $k['debt'] + 0.01 && ganThuNoVaoDon($pdo, $id, $k['tenant'])) $n++;
    }
    // Don ban chiu da duoc tra lai hang den het phan con thieu: khong con la don cho thanh toan.
    if (!$khachId) {
        $pdo->prepare(
            "UPDATE orders o JOIN branches b ON b.id = o.branch_id JOIN (SELECT DISTINCT order_id FROM order_returns) r ON r.order_id = o.id
             SET o.payment_status = 'PAID' WHERE (? = 0 OR b.tenant_id = ?) AND o.payment_status <> 'PAID' AND o.status NOT IN ('CANCELLED','DRAFT') AND " . sqlConPhaiThu() . ' = 0'
        )->execute([$tenantId, $tenantId]);
    }
    return $n;
}

function ganThuNoVaoDon(PDO $pdo, int $khachId, int $tenantId): bool
{
    $donIds = donKhachConNo($pdo, $khachId);
    $pdo->beginTransaction();
    try {
        $kh = khoaDonVaKhach($pdo, $donIds, $khachId, $tenantId);
        $don = $kh ? array_values(array_filter(khoanNoCuaKhach($pdo, $khachId, (float) $kh['debt']), static fn($k) => in_array($k['order_id'], $donIds, true))) : [];
        $du = round(array_sum(array_column($don, 'no')) - (float) ($kh['debt'] ?? 0), 2);
        $st = $pdo->prepare('SELECT * FROM customer_debt_entries WHERE customer_id = ? AND order_id IS NULL AND amount < 0 AND note LIKE ? ORDER BY created_at, id');
        $st->execute([$khachId, THU_NO_TRUC_TIEP . '%']);
        $sua = $pdo->prepare('UPDATE customer_debt_entries SET order_id = ?, amount = ?, note = ? WHERE id = ?');
        $them = $pdo->prepare('INSERT INTO customer_debt_entries (customer_id, order_id, amount, note, created_by_id, created_at) VALUES (?,?,?,?,?,?)');
        foreach ($don && $du > 0 ? $st->fetchAll() : [] as $e) {
            if ($du < 0.01) break;
            $x = round(min($du, -(float) $e['amount']), 2);
            $du = round($du - $x, 2);
            [$ma, $hinhThuc] = phieuCuaLanThuNo($pdo, $e, $tenantId);
            $ghiChu = $ma ? THU_NO_TRUC_TIEP . ', phiếu ' . $ma : $e['note'];
            $giu = round(-(float) $e['amount'] - $x, 2);   // phan van la tra no cu, khong gan don
            $dungDongCu = $giu < 0.01;
            if (!$dungDongCu) $sua->execute([null, -$giu, $ghiChu, $e['id']]);
            foreach ($don as &$d) {
                $p = round(min($x, $d['no']), 2);
                if ($p <= 0) continue;
                if ($dungDongCu) $sua->execute([$d['order_id'], -$p, $ghiChu, $e['id']]);
                else $them->execute([$khachId, $d['order_id'], -$p, $ghiChu, $e['created_by_id'], $e['created_at']]);
                $dungDongCu = false;
                congTienVaoDon($pdo, $d['order_id'], $p, $hinhThuc, $e['created_at']);
                $d['no'] = round($d['no'] - $p, 2);
                $x = round($x - $p, 2);
            }
            unset($d);
        }
        $pdo->commit();
        return true;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('ganThuNoVaoDon: ' . $ex->getMessage());
        return false;
    }
}

/** Phieu thu ung voi mot dong "Thu nợ trực tiếp" cu (chua ghi ma phieu): cung so tien, nguoi ghi, lech toi da 5 giay. Tra ve [ma phieu|null, hinh thuc]. */
function phieuCuaLanThuNo(PDO $pdo, array $e, int $tenantId): array
{
    static $chiNhanh = [];   // liet ke thang id chi nhanh thi MySQL moi dung duoc chi muc (branch_id, created_at)
    if (!isset($chiNhanh[$tenantId])) {
        $st = $pdo->prepare('SELECT id FROM branches WHERE tenant_id = ?');
        $st->execute([$tenantId]);
        $chiNhanh[$tenantId] = implode(',', array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN))) ?: '0';
    }
    $st = $pdo->prepare(
        "SELECT code, payment_method FROM cashbook_entries
         WHERE branch_id IN ({$chiNhanh[$tenantId]}) AND created_at BETWEEN DATE_SUB(?, INTERVAL 5 SECOND) AND DATE_ADD(?, INTERVAL 5 SECOND)
           AND type = 'RECEIPT' AND order_id IS NULL AND auto_generated = 1 AND amount = ? AND created_by_id = ? AND reason LIKE ?
         ORDER BY ABS(TIMESTAMPDIFF(SECOND, created_at, ?)), id LIMIT 1"
    );
    $st->execute([$e['created_at'], $e['created_at'], -(float) $e['amount'], $e['created_by_id'], THU_NO_TRUC_TIEP . ' KH %', $e['created_at']]);
    $p = $st->fetch();
    return $p ? [$p['code'], $p['payment_method']] : [null, 'CASH'];
}

/**
 * No cu cua khach khong qua don hang (no tu truoc khi dung phan mem, no quen ghi) hoac giam bot khoan do. Khong phai thu chi nen khong ghi so quy,
 * khong tinh doanh thu. No cua don hang khong giam o day: sua chiet khau, tra hang hoac huy don de doanh thu dung theo. Tra ve cau bao loi, null la xong.
 */
function dieuChinhNoKhach(PDO $pdo, int $khachId, bool $tang, float $soTien, string $ngay, string $lyDo, int $userId): ?string
{
    $soTien = round($soTien, 2);
    if ($soTien <= 0) return 'Số tiền phải lớn hơn 0.';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ngay) || !strtotime($ngay) || $ngay > date('Y-m-d')) return 'Ngày phát sinh không hợp lệ (không được sau hôm nay).';
    if ($lyDo === '') return 'Vui lòng nhập lý do để sau này xem lại còn nhớ.';
    $pdo->beginTransaction();
    try {
        $kh = khoaDonVaKhach($pdo, [], $khachId, (int) currentTenantId());
        if (!$kh) throw new RuntimeException('Không tìm thấy khách hàng.');
        if (!$tang) {
            $noCu = array_sum(array_column(array_filter(khoanNoCuaKhach($pdo, $khachId, (float) $kh['debt']), static fn($k) => !$k['order_id']), 'no'));
            if ($soTien > $noCu + 0.005) {
                throw new RuntimeException(($noCu > 0 ? 'Nợ cũ của khách chỉ còn ' . money($noCu) . '.' : 'Khách không có nợ cũ.') . ' Nợ của đơn hàng thì mở đơn để sửa chiết khấu, trả hàng hoặc hủy đơn.');
            }
        }
        ghiNoKhach($pdo, $khachId, null, $tang ? $soTien : -$soTien, ($tang ? 'Nợ cũ: ' : 'Giảm nợ cũ: ') . $lyDo, $userId, $ngay === date('Y-m-d') ? null : $ngay . ' 00:00:00');
        logActivity('CUSTOMER_DEBT_ADJUST', "customer_id=$khachId " . ($tang ? 'ghi thêm nợ' : 'giảm nợ') . ' ' . money($soTien) . ', ' . $lyDo);
        $pdo->commit();
        return null;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return $e instanceof RuntimeException ? loiDeHieu($e) : 'Không lưu được, vui lòng thử lại.';
    }
}

/** Tra no nha cung cap, khong chi ro phieu nhap: tru vao phieu nhap cu nhat truoc. Tra ve ['loi' => ...] hoac ['ma' => ma phieu chi, 'phieu' => [ma phieu nhap da tru]]. */
function traNoNcc(PDO $pdo, int $nccId, float $soTien, string $hinhThuc, int $chiNhanh, int $userId): array
{
    if (!$chiNhanh) return ['loi' => LOI_CHUA_CO_CHI_NHANH];
    $soTien = round($soTien, 2);
    $pdo->beginTransaction();
    try {
        // Khoa roi doc lai so no: 2 nguoi cung tra khong lam no am va chi quy 2 lan.
        $st = $pdo->prepare('SELECT name, debt FROM suppliers WHERE id = ? AND tenant_id = ? FOR UPDATE');
        $st->execute([$nccId, currentTenantId()]);
        $ncc = $st->fetch();
        if (!$ncc || $soTien <= 0 || $soTien > (float) $ncc['debt']) {
            $pdo->rollBack();
            return ['loi' => 'Số tiền phải lớn hơn 0 và không vượt quá số đang nợ.'];
        }
        $pdo->prepare('UPDATE suppliers SET debt = debt - ? WHERE id = ?')->execute([$soTien, $nccId]);
        $phieu = truNoVaoPhieuNhap($pdo, $nccId, $soTien);
        $ma = recordCashbookEntry($chiNhanh, 'PAYMENT', $soTien, 'Trả nợ NCC ' . $ncc['name'] . ($phieu ? ' (phiếu ' . implode(', ', $phieu) . ')' : ''), $hinhThuc, $userId, null, null, null, 'NCC:' . $nccId);
        logActivity('SUPPLIER_DEBT_PAY', "supplier_id=$nccId amount=$soTien phieu=$ma");
        $pdo->commit();
        return ['ma' => $ma, 'phieu' => $phieu];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('traNoNcc: ' . $e->getMessage());
        return ['loi' => 'Không ghi nhận được khoản trả, vui lòng thử lại.'];
    }
}

/** Nha cung cap tra lai tien (hang tra lai vuot so no nen suppliers.debt am): ghi phieu thu. Tra ve ['loi' => ...] hoac ['ma' => ma phieu thu]. */
function nhanLaiTienNcc(PDO $pdo, int $nccId, float $soTien, string $hinhThuc, int $chiNhanh, int $userId): array
{
    if (!$chiNhanh) return ['loi' => LOI_CHUA_CO_CHI_NHANH];
    $soTien = round($soTien, 2);
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT name, debt FROM suppliers WHERE id = ? AND tenant_id = ? FOR UPDATE');
        $st->execute([$nccId, currentTenantId()]);
        $ncc = $st->fetch();
        if (!$ncc || $soTien <= 0 || $soTien > -(float) $ncc['debt']) {
            $pdo->rollBack();
            return ['loi' => 'Số tiền phải lớn hơn 0 và không vượt quá số nhà cung cấp phải trả lại.'];
        }
        $pdo->prepare('UPDATE suppliers SET debt = debt + ? WHERE id = ?')->execute([$soTien, $nccId]);
        $ma = recordCashbookEntry($chiNhanh, 'RECEIPT', $soTien, 'Nhận lại tiền hàng đã trả NCC ' . $ncc['name'], $hinhThuc, $userId, null, null, null, 'NCC:' . $nccId);
        logActivity('SUPPLIER_DEBT_PAY', "supplier_id=$nccId nhận lại " . money($soTien) . " phieu=$ma");
        $pdo->commit();
        return ['ma' => $ma];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('nhanLaiTienNcc: ' . $e->getMessage());
        return ['loi' => 'Không ghi nhận được, vui lòng thử lại.'];
    }
}

/** Thong bao sau khi tra nha cung cap (da thoat ky tu HTML). */
function thongBaoTraNcc(float $soTien, string $ten, string $ma, array $phieu): string
{
    return 'Đã trả ' . money($soTien) . ' cho ' . e($ten) . ($phieu ? ', trừ vào phiếu nhập ' . e(implode(', ', $phieu)) : '') . '. Phiếu chi <a href="cashbook.php?phieu=' . urlencode($ma) . '">' . e($ma) . '</a>.';
}

/** Cac lan tra tien cho nha cung cap va nhan lai tien tu ho (moi nhat truoc), kem da_huy. Phieu cu khong ghi dau NCC:<id> thi nhan theo ten hoac ma phieu nhap trong ly do. */
function lanTraNcc(PDO $pdo, int $nccId, string $ten, int $gioiHan = 50): array
{
    $st = $pdo->prepare(
        "SELECT ce.code, ce.type, ce.amount, ce.reason, ce.payment_method, ce.created_at, u.name AS nguoi,
                EXISTS (SELECT 1 FROM cashbook_entries h WHERE h.code = CONCAT(ce.code, '-H')) AS da_huy
         FROM cashbook_entries ce JOIN branches b ON b.id = ce.branch_id JOIN users u ON u.id = ce.created_by_id
         WHERE b.tenant_id = ? AND ce.auto_generated = 1 AND ce.amount > 0 AND ce.order_id IS NULL
           AND (ce.category = ? OR ce.type = 'PAYMENT' AND (ce.receipt_id IN (SELECT r.id FROM stock_receipts r WHERE r.supplier_id = ?)
                OR (ce.category IS NULL AND ce.receipt_id IS NULL AND (ce.reason = ? OR ce.reason LIKE ?))))
         ORDER BY ce.created_at DESC, ce.id DESC LIMIT " . $gioiHan
    );
    $st->execute([currentTenantId(), 'NCC:' . $nccId, $nccId, 'Trả nợ NCC ' . $ten, addcslashes('Trả nợ NCC ' . $ten . ' (phiếu ', '%_\\') . '%']);
    return $st->fetchAll();
}

/** Lich su cong no cua khach thieu dong so voi ho so (no mang tu phan mem truoc sang...): them 1 dong bu cho khop, so no tren ho so giu nguyen. */
function khopLichSuCongNo(PDO $pdo, int $khachId, int $userId): void
{
    $pdo->beginTransaction();
    if ($kh = khoaDonVaKhach($pdo, [], $khachId, (int) currentTenantId())) {
        $st = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM customer_debt_entries WHERE customer_id = ?');
        $st->execute([$khachId]);
        $lech = round((float) $kh['debt'] - (float) $st->fetchColumn(), 2);
        if (abs($lech) > 0.5) {
            $pdo->prepare('INSERT INTO customer_debt_entries (customer_id, order_id, amount, note, created_by_id, created_at) SELECT id, NULL, ?, ?, ?, created_at FROM customers WHERE id = ?')
                ->execute([$lech, $lech > 0 ? 'Nợ cũ: ghi bổ sung cho khớp hồ sơ' : 'Điều chỉnh lịch sử cho khớp hồ sơ', $userId, $khachId]);
            logActivity('CUSTOMER_DEBT_ADJUST', "customer_id=$khachId khớp lịch sử công nợ với hồ sơ, chênh " . money($lech));
        }
    }
    $pdo->commit();
}

/** Nhu dieuChinhNoKhach nhung cho nha cung cap. Giam no: tru no cu truoc, het no cu moi tru vao cac phieu nhap (vd nha cung cap bot tien le). */
function dieuChinhNoNcc(PDO $pdo, int $nccId, bool $tang, float $soTien, string $lyDo): ?string
{
    $soTien = round($soTien, 2);
    if ($soTien <= 0) return 'Số tiền phải lớn hơn 0.';
    if ($lyDo === '') return 'Vui lòng nhập lý do để sau này xem lại còn nhớ.';
    $pdo->beginTransaction();
    try {
        $no = max(0.0, (float) khoaNhaCungCap($pdo, $nccId));
        if (!$tang && $soTien > $no) throw new RuntimeException('Đang nợ nhà cung cấp này ' . money($no) . ', không giảm quá số đó.');
        $pdo->prepare('UPDATE suppliers SET debt = debt + ? WHERE id = ?')->execute([$tang ? $soTien : -$soTien, $nccId]);
        if (!$tang) truNoVaoPhieuNhap($pdo, $nccId);
        logActivity('SUPPLIER_DEBT_ADJUST', "supplier_id=$nccId " . ($tang ? 'ghi thêm nợ' : 'giảm nợ') . ' ' . money($soTien) . ', ' . $lyDo);
        $pdo->commit();
        return null;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return $e instanceof RuntimeException ? loiDeHieu($e) : 'Không lưu được, vui lòng thử lại.';
    }
}

// ---------- Huy phieu thu chi ----------

/** Mot phieu thu chi cua cua hang dang dang nhap, kem da_huy (da co phieu huy). */
function phieuThuChi(PDO $pdo, string $ma): ?array
{
    $st = $pdo->prepare(
        "SELECT ce.*, b.name AS branch_name, u.name AS created_by_name, o.code AS order_code, r.code AS receipt_code, r.supplier_id,
                EXISTS (SELECT 1 FROM cashbook_entries h WHERE h.code = CONCAT(ce.code, '-H')) AS da_huy
         FROM cashbook_entries ce JOIN branches b ON b.id = ce.branch_id JOIN users u ON u.id = ce.created_by_id
         LEFT JOIN orders o ON o.id = ce.order_id LEFT JOIN stock_receipts r ON r.id = ce.receipt_id WHERE ce.code = ? AND b.tenant_id = ?"
    );
    $st->execute([$ma, currentTenantId()]);
    return $st->fetch() ?: null;
}

/**
 * Loai phieu huy duoc o so quy: TAY (nhap tay), CHUYEN (chuyen quy), NO_KHACH (thu no chung), NO_DON (thu them cua mot don), PHIEU_NHAP, NCC (tra nha cung cap), NCC_NHAN (nha cung cap tra lai tien).
 * null: khong huy o day. Tien thu luc ban hang, tien hoan, COD di theo don: huy don hoac tra hang.
 */
function loaiPhieuHuy(array $p): ?string
{
    if ((float) $p['amount'] <= 0 || ($p['category'] ?? '') === 'HUY') return null;
    $lyDo = (string) $p['reason'];
    if (!$p['auto_generated'] && !$p['order_id'] && !$p['receipt_id']) return ($p['category'] ?? '') === 'TRANSFER' ? 'CHUYEN' : 'TAY';
    if ($p['type'] === 'RECEIPT') {
        if (!$p['order_id']) return str_starts_with($lyDo, THU_NO_TRUC_TIEP . ' KH ') ? 'NO_KHACH' : (str_starts_with((string) $p['category'], 'NCC:') ? 'NCC_NHAN' : null);
        return str_starts_with($lyDo, 'Thu nợ đơn hàng ') || str_starts_with($lyDo, THU_CHUYEN_KHOAN) ? 'NO_DON' : null;
    }
    if ($p['receipt_id']) return 'PHIEU_NHAP';
    return !$p['order_id'] && str_starts_with($lyDo, 'Trả nợ NCC ') ? 'NCC' : null;
}

/** Vi sao phieu khong huy duoc; null la huy duoc. */
function loiHuyPhieu(?array $p, array $user): ?string
{
    if (!$p) return 'Không tìm thấy phiếu này.';
    if (str_ends_with($p['code'], '-H')) return 'Đây là phiếu hủy. Muốn ghi lại khoản tiền thì lập phiếu mới.';
    if ($p['da_huy']) return 'Phiếu này đã được hủy.';
    if (!loaiPhieuHuy($p)) return 'Phiếu này đi theo ' . ($p['order_code'] ? 'đơn ' . $p['order_code'] : 'chứng từ khác') . ' nên không hủy ở sổ quỹ. Hãy mở đơn để hủy đơn hoặc trả hàng, tiền sẽ tự ghi lại.';
    if (!hasRole('ADMIN') && (int) $p['branch_id'] !== effectiveBranchId($user)) return 'Bạn chỉ hủy được phiếu của chi nhánh đang làm việc.';
    return null;
}

/** Phieu con lai cua mot lan chuyen quy (PC... va PT... cung so). */
function phieuChuyenDoi(PDO $pdo, array $p): ?array
{
    $doi = phieuThuChi($pdo, ($p['type'] === 'RECEIPT' ? 'PC' : 'PT') . substr($p['code'], 2));
    return $doi && $doi['category'] === 'TRANSFER' && $doi['type'] !== $p['type'] && abs($doi['amount'] - $p['amount']) < 0.01 && !$doi['da_huy'] ? $doi : null;
}

/** Cac khoan no khach duoc tru boi mot phieu thu: [['customer_id', 'order_id', 'no' => phan da tru vao cong no], ...]. */
function khoanTruCuaPhieuThu(PDO $pdo, array $p): array
{
    $doc = static function (string $dk, array $ts) use ($pdo): array {
        $st = $pdo->prepare('SELECT e.id, e.customer_id, e.order_id, -e.amount AS no, e.note FROM customer_debt_entries e JOIN customers c ON c.id = e.customer_id WHERE c.tenant_id = ? AND e.amount < 0 AND ' . $dk . ' ORDER BY e.id');
        $st->execute([currentTenantId(), ...$ts]);
        return $st->fetchAll();
    };
    $gan = 'e.created_by_id = ? AND e.created_at BETWEEN DATE_SUB(?, INTERVAL 5 SECOND) AND DATE_ADD(?, INTERVAL 5 SECOND)';   // dong ghi truoc 12/2026 chua co ma phieu
    $luc = [$p['created_by_id'], $p['created_at'], $p['created_at']];
    if ($p['order_id']) {
        return $doc('e.order_id = ? AND e.note LIKE ?', [$p['order_id'], '%, phiếu ' . $p['code']])
            ?: array_slice($doc("e.order_id = ? AND e.note IN ('Thu nợ đơn hàng', 'Thu nợ đơn hàng (chuyển khoản)') AND e.amount >= ? AND $gan", [$p['order_id'], -(float) $p['amount'], ...$luc]), 0, 1);
    }
    $ds = $doc('e.note = ?', [THU_NO_TRUC_TIEP . ', phiếu ' . $p['code']]);
    if ($ds) return $ds;
    $ds = $doc("e.order_id IS NULL AND e.note = ? AND e.amount = ? AND $gan", [THU_NO_TRUC_TIEP, -(float) $p['amount'], ...$luc]);
    return count($ds) === 1 ? $ds : [];
}

/** Huy phieu thu no: khach no lai, don bot phan da tra. Goi trong giao dich, sau khi da khoa cac don $daKhoa va khach. */
function traLaiNoKhach(PDO $pdo, array $p, array $daKhoa, int $userId): void
{
    $khoan = khoanTruCuaPhieuThu($pdo, $p);
    if ($p['order_id']) {
        $tra = [(int) $p['order_id'] => (float) $p['amount']];   // don dat truoc chua ghi no: tien thu lon hon phan tru cong no
    } else {
        if (!$khoan) throw new RuntimeException('Không xác định được khách của phiếu thu cũ này. Mở trang khách hàng, mục "Nợ cũ và điều chỉnh", ghi thêm nợ; rồi lập phiếu chi cùng số tiền ở sổ quỹ.');
        $tra = [];
        foreach ($khoan as $k) if ($k['order_id']) $tra[(int) $k['order_id']] = (float) $k['no'];
    }
    $donIds = array_keys($tra);
    if (array_diff($donIds, $daKhoa)) throw new RuntimeException('Công nợ của khách vừa thay đổi, vui lòng thử lại.');
    foreach ($tra as $don => $tien) {
        $st = $pdo->prepare('SELECT code, status, paid_amount FROM orders WHERE id = ?');
        $st->execute([$don]);
        $o = $st->fetch();
        if ($o['status'] === 'CANCELLED') throw new RuntimeException('Đơn ' . $o['code'] . ' đã hủy và đã hoàn tiền cho khách, không hủy phiếu thu này nữa.');
        $xoa = $pdo->prepare('DELETE FROM payments WHERE order_id = ? AND method = ? AND amount = ? ORDER BY ABS(TIMESTAMPDIFF(SECOND, paid_at, ?)) LIMIT 1');
        $xoa->execute([$don, $p['payment_method'], $tien, $p['created_at']]);
        if ($xoa->rowCount() !== 1 || (float) $o['paid_amount'] < $tien - 0.01) throw new RuntimeException('Tiền đã trả của đơn ' . $o['code'] . ' không khớp với phiếu này. Hãy xem lại đơn hoặc liên hệ hỗ trợ.');
        $pdo->prepare('UPDATE orders SET paid_amount = GREATEST(0, paid_amount - ?) WHERE id = ?')->execute([$tien, $don]);
        capNhatTrangThaiThanhToan($pdo, $don);
    }
    foreach ($khoan as $k) {
        ghiNoKhach($pdo, (int) $k['customer_id'], $k['order_id'] ? (int) $k['order_id'] : null, (float) $k['no'], ($p['order_id'] ? HUY_THU_NO : HUY_THU_NO_TRUC_TIEP) . ', phiếu ' . $p['code'], $userId);
    }
    foreach ($donIds as $don) ghiNoDonHoanThanh($pdo, $don, $userId);   // thu tu luc don con dat truoc: luc do chua ghi no, gio hang da giao thi phan thieu phai nam trong cong no
    // Chuyen khoan gan nham don: giao dich ngan hang tro lai "Chưa khớp" de gan cho don khac.
    if ($p['order_id'] && str_starts_with($p['reason'], THU_CHUYEN_KHOAN)) {
        $pdo->prepare("UPDATE bank_transactions SET status = 'UNMATCHED', order_id = NULL, applied_amount = 0 WHERE tenant_id = ? AND order_id = ? AND status = 'MATCHED' AND applied_amount = ? ORDER BY id DESC LIMIT 1")
            ->execute([currentTenantId(), $p['order_id'], $p['amount']]);
    }
}

/** Nha cung cap cua mot phieu tra no khong gan phieu nhap: theo dau NCC:<id>, phieu cu thi theo ma phieu nhap hoac ten ghi trong ly do. */
function nccCuaPhieuChi(PDO $pdo, array $p): int
{
    $tenantId = (int) currentTenantId();
    if (preg_match('/^NCC:(\d+)$/', (string) $p['category'], $m)) {
        $st = $pdo->prepare('SELECT id FROM suppliers WHERE id = ? AND tenant_id = ?');
        $st->execute([(int) $m[1], $tenantId]);
    } elseif ($ma = maPhieuNhapTrongLyDo($p['reason'])) {
        $st = $pdo->prepare('SELECT DISTINCT r.supplier_id FROM stock_receipts r JOIN branches b ON b.id = r.branch_id WHERE b.tenant_id = ? AND r.supplier_id IS NOT NULL AND r.code IN (' . implode(',', array_fill(0, count($ma), '?')) . ')');
        $st->execute([$tenantId, ...$ma]);
    } else {
        $st = $pdo->prepare('SELECT id FROM suppliers WHERE tenant_id = ? AND name = ?');
        $st->execute([$tenantId, mb_substr($p['reason'], mb_strlen('Trả nợ NCC '))]);
    }
    $ids = $st->fetchAll(PDO::FETCH_COLUMN);
    return count($ids) === 1 ? (int) $ids[0] : 0;
}

/** Cac ma phieu nhap trong ly do "Trả nợ NCC Ten (phiếu PN1, PN2)". */
function maPhieuNhapTrongLyDo(string $lyDo): array
{
    return preg_match('/ \(phiếu ([^()]+)\)?$/u', $lyDo, $m) ? array_values(array_filter(array_map('trim', explode(',', $m[1])))) : [];
}

/** Huy phieu tra nha cung cap: no nha cung cap va cac phieu nhap no lai. Goi trong giao dich, sau khi da khoa nha cung cap $ncc (0: khong co). */
function traLaiNoNcc(PDO $pdo, array $p, int $ncc): void
{
    $tien = (float) $p['amount'];
    $bot = $pdo->prepare('UPDATE stock_receipts SET paid_amount = GREATEST(0, paid_amount - ?) WHERE id = ? AND paid_amount >= ?');
    if ($p['receipt_id']) {
        $bot->execute([$tien, $p['receipt_id'], $tien - 0.01]);
        if ($bot->rowCount() !== 1) throw new RuntimeException('Số đã trả của phiếu nhập ' . $p['receipt_code'] . ' nhỏ hơn phiếu chi này. Hãy xem lại phiếu nhập hoặc liên hệ hỗ trợ.');
    } else {
        if (!$ncc) throw new RuntimeException('Không xác định được nhà cung cấp của phiếu chi cũ này. Mở trang nhà cung cấp, mục "Nợ cũ và điều chỉnh", ghi thêm nợ; rồi lập phiếu thu cùng số tiền ở sổ quỹ.');
        $ma = maPhieuNhapTrongLyDo($p['reason']);
        // Phan tra truc tiep cua tung phieu nhap = da tra - cac phieu chi ghi thang cho phieu do; lay lai tu phieu duoc tru sau cung.
        $st = $pdo->prepare(
            'SELECT r.id, r.code, ' . sqlConNoPhieuNhap() . ' AS con_no, r.paid_amount - COALESCE((SELECT SUM(c.amount) FROM cashbook_entries c WHERE c.receipt_id = r.id AND c.type = \'PAYMENT\'), 0) AS truc_tiep
             FROM stock_receipts r WHERE r.supplier_id = ? ORDER BY r.created_at DESC, r.id DESC FOR UPDATE'
        );
        $st->execute([$ncc]);
        $ds = $st->fetchAll();
        $con = $tien;
        $moiPhieu = mb_strlen($p['reason']) >= 255;   // ly do dai bi cat bot ma phieu
        if (!$ma && !$p['category']) {   // phieu truoc 12/2026 khong ghi ma phieu nhap: lay lai toi da phan no khong nam trong phieu nao
            $con = round(min($tien, (float) khoaNhaCungCap($pdo, $ncc) + $tien - array_sum(array_column($ds, 'con_no'))), 2);
            $moiPhieu = true;
        }
        foreach ($ma || $moiPhieu ? $ds : [] as $r) {
            $x = round(min($con, (float) $r['truc_tiep']), 2);
            if ($x <= 0 || (!in_array($r['code'], $ma, true) && !$moiPhieu)) continue;
            $bot->execute([$x, $r['id'], $x - 0.01]);
            $con = round($con - $x, 2);
        }
    }
    if ($ncc) $pdo->prepare('UPDATE suppliers SET debt = debt + ? WHERE id = ?')->execute([$tien, $ncc]);
}

/**
 * Huy phieu thu chi ghi nham theo cach ghi so am cua ke toan: giu phieu goc, them phieu <ma>-H cung loai, cung hinh thuc voi so tien am. Phieu huy ghi cung ngay
 * voi phieu goc; ky do da khoa so thi ghi ngay hom nay de so cua ky da khoa giu nguyen. Tra ve cau bao loi, null la xong.
 */
function huyPhieuThuChi(PDO $pdo, string $ma, string $lyDo, array $user): ?string
{
    $p = phieuThuChi($pdo, $ma);
    if ($loi = loiHuyPhieu($p, $user)) return $loi;
    if ($lyDo === '') return 'Vui lòng nhập lý do hủy phiếu.';
    $loai = loaiPhieuHuy($p);
    $phieu = [$p];
    if ($loai === 'CHUYEN') {
        if (!$doi = phieuChuyenDoi($pdo, $p)) return 'Không tìm thấy phiếu còn lại của lần chuyển quỹ này.';
        $phieu[] = $doi;
    }
    $khoa = kyDaKhoa($p['created_at']);
    $khoan = in_array($loai, ['NO_KHACH', 'NO_DON'], true) ? khoanTruCuaPhieuThu($pdo, $p) : [];
    $donIds = array_values(array_unique(array_filter([(int) $p['order_id'], ...array_map('intval', array_column($khoan, 'order_id'))])));
    $ncc = in_array($loai, ['PHIEU_NHAP', 'NCC', 'NCC_NHAN'], true) ? ((int) $p['supplier_id'] ?: ($p['receipt_id'] ? 0 : nccCuaPhieuChi($pdo, $p))) : 0;
    $pdo->beginTransaction();
    try {
        // Khoa het don, khach, nha cung cap, phieu goc roi moi doc: cau doc dau tien cua giao dich chot luon so lieu nhin thay, khoa sau do thi khong biet nguoi khac vua huy don.
        if ($khoan) khoaDonVaKhach($pdo, $donIds, (int) $khoan[0]['customer_id'], (int) currentTenantId());
        elseif ($donIds) $pdo->query('SELECT id FROM orders WHERE id IN (' . implode(',', $donIds) . ') ORDER BY id FOR UPDATE')->fetchAll();
        if ($ncc) khoaNhaCungCap($pdo, $ncc);
        // Hai nguoi cung bam huy mot phieu thi nguoi sau chi nhan thong bao, khong tra no lai lan hai.
        $pdo->query('SELECT id FROM cashbook_entries WHERE id IN (' . implode(',', array_map(static fn($x) => (int) $x['id'], $phieu)) . ') ORDER BY id FOR UPDATE')->fetchAll();
        if (phieuThuChi($pdo, $ma)['da_huy']) throw new RuntimeException('Phiếu này vừa được hủy ở máy khác.');
        if ($loai === 'NO_KHACH' || $loai === 'NO_DON') traLaiNoKhach($pdo, $p, $donIds, (int) $user['id']);
        elseif ($loai === 'PHIEU_NHAP' || $loai === 'NCC') traLaiNoNcc($pdo, $p, $ncc);
        elseif ($loai === 'NCC_NHAN') {
            if (!$ncc) throw new RuntimeException('Không tìm thấy nhà cung cấp của phiếu này.');
            $pdo->prepare('UPDATE suppliers SET debt = debt - ? WHERE id = ?')->execute([$p['amount'], $ncc]);
            truNoVaoPhieuNhap($pdo, $ncc);   // da nhap them hang chiu sau khi nhan tien: so phai tra lai tru vao cac phieu do
        }
        foreach ($phieu as $x) {
            // Phieu nhap tay trong ky chua khoa: danh dau ca hai de khong con nam trong chi phi, goi y ly do, chu rut von...
            $nhom = !$x['auto_generated'] && !$khoa ? 'HUY' : $x['category'];
            $pdo->prepare(
                'INSERT INTO cashbook_entries (code, branch_id, type, amount, reason, payment_method, created_by_id, created_at, order_id, receipt_id, auto_generated, category, expense_group, deductible, has_document)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            )->execute([$x['code'] . '-H', $x['branch_id'], $x['type'], -(float) $x['amount'], mb_substr('Hủy phiếu ' . $x['code'] . ': ' . $lyDo, 0, 255), $x['payment_method'], $user['id'],
                $khoa ? date('Y-m-d H:i:s') : $x['created_at'], $x['order_id'], $x['receipt_id'], $x['auto_generated'], $nhom, $x['expense_group'], $x['deductible'], $x['has_document']]);
            if ($nhom === 'HUY') $pdo->prepare("UPDATE cashbook_entries SET category = 'HUY' WHERE id = ?")->execute([$x['id']]);
            $pdo->prepare('DELETE FROM recurring_runs WHERE cashbook_code = ?')->execute([$x['code']]);   // khoan chi dinh ky: tao lai duoc trong thang
        }
        logActivity('CASHBOOK_VOID', implode(', ', array_column($phieu, 'code')) . ': ' . money((float) $p['amount']) . ', ' . $p['reason'] . '. Lý do hủy: ' . $lyDo);
        $pdo->commit();
        return null;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e instanceof RuntimeException && !$e instanceof PDOException) return $e->getMessage();
        error_log('huyPhieuThuChi: ' . $e->getMessage());
        return 'Không hủy được phiếu, vui lòng thử lại.';
    }
}

/** Huy phieu thi nhung so nao doi: hien truoc khi nguoi dung bam huy. */
function heQuaHuyPhieu(PDO $pdo, array $p): array
{
    $tien = money((float) $p['amount']);
    $ds = [];
    switch (loaiPhieuHuy($p)) {
        case 'NO_KHACH':
            $khoan = [];
            foreach (khoanTruCuaPhieuThu($pdo, $p) as $k) {
                $ma = '';
                if ($k['order_id']) {
                    $st = $pdo->prepare('SELECT code FROM orders WHERE id = ?');
                    $st->execute([$k['order_id']]);
                    $ma = (string) $st->fetchColumn();
                }
                $khoan[$ma] = ($khoan[$ma] ?? 0.0) + (float) $k['no'];
            }
            $ds[] = 'Khách nợ lại ' . $tien . ($khoan ? ': ' . keKhoanNo($khoan) : '') . '.';
            break;
        case 'NO_DON':
            $ds[] = 'Đơn ' . $p['order_code'] . ' còn phải trả thêm ' . $tien . (khoanTruCuaPhieuThu($pdo, $p) ? ', nợ của khách tăng lại.' : '.');
            if (str_starts_with($p['reason'], THU_CHUYEN_KHOAN)) $ds[] = 'Giao dịch ngân hàng trở lại "Chưa khớp" ở trang Đối soát chuyển khoản để gán cho đơn khác.';
            break;
        case 'PHIEU_NHAP':
            $ds[] = 'Phiếu nhập ' . $p['receipt_code'] . ($p['supplier_id'] ? ' còn nợ nhà cung cấp thêm ' . $tien : ' trở lại chưa trả ' . $tien) . '.';
            break;
        case 'NCC_NHAN':
            $ds[] = 'Nhà cung cấp lại còn phải trả cửa hàng ' . $tien . '.';
            break;
        case 'NCC':
            $ma = maPhieuNhapTrongLyDo($p['reason']);
            $ds[] = 'Cửa hàng nợ lại nhà cung cấp ' . $tien . ($ma ? ', trong đó có phiếu nhập ' . implode(', ', $ma) : '') . '.';
            break;
        case 'CHUYEN':
            $ds[] = 'Hủy cả phiếu chi và phiếu thu của lần chuyển quỹ này.';
            break;
        default:
            if ($p['type'] === 'PAYMENT' && !$p['category']) $ds[] = 'Khoản này không còn tính vào chi phí kinh doanh.';
    }
    $ds[] = kyDaKhoa($p['created_at'])
        ? 'Kỳ này đã khóa sổ đến ' . date('d/m/Y', strtotime(ngayKhoaSo())) . ' nên phiếu hủy ghi ngày hôm nay, số của kỳ đã khóa giữ nguyên.'
        : 'Phiếu gốc vẫn còn trong sổ, thêm một phiếu ' . $p['code'] . '-H ghi số âm cùng ngày ' . date('d/m/Y', strtotime($p['created_at'])) . '.';
    return $ds;
}
