<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';
$currentUser = requireLogin();
require_once __DIR__ . '/inc_header.php';
?>

<h1 style="font-size:24px;font-weight:600;margin-bottom:4px;">Hướng dẫn sử dụng QLBH-CLOUD</h1>
<p class="muted" style="margin:0 0 20px;font-size:13.5px;">Tài liệu hướng dẫn chi tiết từng tính năng — bấm vào mục bên dưới để đi nhanh tới phần cần xem.</p>

<div class="card" style="margin-bottom:24px;">
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:6px 20px;">
    <a href="#bat-dau">1. Bắt đầu nhanh</a>
    <a href="#nhap-du-lieu">2. Nhập dữ liệu có sẵn từ Excel</a>
    <a href="#pos">3. Bán hàng (POS)</a>
    <a href="#don-hang">4. Đơn hàng &amp; vận chuyển</a>
    <a href="#san-pham-kho">5. Sản phẩm &amp; kho</a>
    <a href="#nhap-hang">6. Nhập hàng &amp; nhà cung cấp</a>
    <a href="#khach-hang">7. Khách hàng</a>
    <a href="#khuyen-mai">8. Khuyến mại &amp; marketing</a>
    <a href="#bao-hanh">9. Bảo hành</a>
    <a href="#so-quy-bao-cao">10. Sổ quỹ &amp; báo cáo</a>
    <a href="#ke-toan">11. Kế toán &amp; thuế</a>
    <a href="#nhan-su">12. Nhân sự (chấm công, lương)</a>
    <a href="#dieu-kien">13. Chức năng cần chuẩn bị thêm</a>
    <a href="#cau-hinh">14. Cấu hình &amp; tài khoản</a>
    <a href="#faq">15. Câu hỏi thường gặp</a>
  </div>
</div>

<div class="card" id="bat-dau" style="margin-bottom:24px;">
  <h2 style="font-size:16px;font-weight:700;margin:0 0 10px;">1. Bắt đầu nhanh</h2>
  <ol style="margin:0;padding-left:20px;line-height:1.9;">
    <li>Vào <b>Cấu hình → Cấu hình</b> để đặt tên cửa hàng, logo, thông tin in hóa đơn trước khi bán hàng.</li>
    <li>Vào <b>Sản phẩm → Danh mục / Nhãn hiệu</b> tạo trước các nhóm hàng bạn đang bán.</li>
    <li>Vào <b>Sản phẩm → Danh sách sản phẩm</b> thêm sản phẩm (giá bán, giá vốn, mã vạch nếu có) — hoặc xem mục <a href="#nhap-du-lieu">2. Nhập dữ liệu có sẵn từ Excel</a> nếu bạn đã có sẵn danh sách hàng trăm sản phẩm trong file Excel, không cần gõ tay từng dòng.</li>
    <li>Khai hàng đang có sẵn: điền ô <b>Tồn kho ban đầu</b> khi thêm sản phẩm, hoặc nhập cả loạt từ file (mục 2 bên dưới). Hàng mua thêm về sau thì lập phiếu ở <b>Sản phẩm → Nhập hàng</b> để sổ quỹ và nợ nhà cung cấp tính đúng.</li>
    <li>Vào <b>Bán hàng (POS)</b> và bắt đầu bán — đơn hàng, tồn kho, sổ quỹ sẽ tự động cập nhật theo nhau.</li>
  </ol>
</div>

<div class="card" id="nhap-du-lieu" style="margin-bottom:24px;">
  <h2 style="font-size:16px;font-weight:700;margin:0 0 10px;">2. Nhập dữ liệu có sẵn từ Excel</h2>
  <p>Nếu bạn đang quản lý sản phẩm/khách hàng bằng file Excel có sẵn, không cần gõ tay lại — tải thẳng file lên để phần mềm tự nhập vào.</p>
  <ul style="line-height:1.9;">
    <li><b>Nhập sản phẩm</b>: vào <b>Sản phẩm → Danh sách sản phẩm → Nhập file</b>. Chỉ cần cột
      <b>Tên sản phẩm</b> (hoặc "Tên hàng") là bắt buộc; các cột khác như Mã hàng, Mã vạch, Đơn vị
      tính, Giá vốn, Giá bán có thì tốt, không có cũng được. Nếu file không có cột mã hàng, hệ
      thống tự sinh mã. Sản phẩm trùng mã hàng sẽ được cập nhật thay vì tạo trùng.</li>
    <li><b>Nhập tồn kho</b>: sau khi đã có sản phẩm, vào <b>Sản phẩm → Kho → Nhập tồn kho
      từ file</b>, chọn chi nhánh rồi tải file có cột <b>Mã hàng</b> và <b>Số lượng tồn</b>. Số
      lượng nhập vào sẽ <b>thay thế</b> số tồn hiện có, không cộng dồn.</li>
    <li><b>Nhập khách hàng</b>: vào <b>Khách hàng → Danh sách khách hàng → Nhập file</b>. Chỉ cần
      cột <b>Tên khách hàng</b> là bắt buộc; Số điện thoại, Địa chỉ, Mã khách, Nợ cũ có thì thêm vào.
      Khách trùng số điện thoại sẽ được cập nhật thay vì tạo trùng.</li>
    <li><b>Thứ tự cột trong file không quan trọng</b> — hệ thống tự nhận cột theo <b>tên tiếng
      Việt ở dòng tiêu đề</b> (dòng đầu tiên). Không cần đổi tên cột sang tiếng Anh, không cần
      sắp xếp lại cột.</li>
    <li><b>Luôn có bước xem trước</b>: sau khi chọn file, hệ thống hiện 5 dòng đầu đã đọc được để
      bạn kiểm tra các cột đã vào đúng chỗ chưa — dữ liệu chỉ được ghi vào sau khi bạn bấm
      "Xác nhận".</li>
    <li>Cả 3 màn hình chỉ nhận <b>file Excel (.xlsx)</b> — file tải thẳng xuống từ Excel/Google Sheets đều dùng được ngay. Dòng đầu tiên của file phải là dòng tiêu đề (tên cột), dữ liệu bắt đầu từ dòng thứ 2.</li>
    <li>Sau khi nhập sản phẩm và tồn kho xong mới bán được tại POS — mặc định hệ thống không cho
      bán sản phẩm đang hết hàng (có thể đổi trong <b>Cấu hình</b> nếu cửa hàng muốn cho bán cả
      khi chưa kịp cập nhật tồn).</li>
    <li>Các nút <b>Xuất file</b> ở danh sách sản phẩm/khách hàng/sổ quỹ cũng xuất ra file Excel (.xlsx) — có thể dùng ngay làm file mẫu để chỉnh sửa rồi nhập lại.</li>
    <li>Nhập xong, màn hình sẽ báo rõ: đã thêm mới bao nhiêu, cập nhật bao nhiêu, bỏ qua bao nhiêu dòng không hợp lệ — kiểm tra lại số liệu này để chắc chắn không sót dòng nào.</li>
  </ul>
</div>

<div class="card" id="pos" style="margin-bottom:24px;">
  <h2 style="font-size:16px;font-weight:700;margin:0 0 10px;">3. Bán hàng (POS)</h2>
  <p>Màn hình bán hàng chính, dùng hàng ngày tại quầy.</p>
  <ul style="line-height:1.9;">
    <li><b>Thêm sản phẩm vào giỏ</b>: gõ tên/SKU vào ô tìm kiếm rồi chọn, hoặc <b>quét mã vạch</b> — máy quét USB/Bluetooth hoạt động như bàn phím, quét xong sản phẩm tự thêm vào giỏ nếu khớp đúng 1 kết quả.</li>
    <li><b>Nhiều đơn cùng lúc</b>: mở nhiều tab đơn hàng song song ở đầu màn hình khi có khách chờ xử lý riêng (giữ đơn 1 lại, bán tiếp đơn 2).</li>
    <li><b>Bán offline</b>: nếu mất mạng giữa lúc bán, đơn vẫn được lưu tạm trên máy và tự động đồng bộ lên hệ thống khi có mạng trở lại — có banner báo khi đang offline.</li>
    <li><b>Combo</b>: sản phẩm loại combo khi bán sẽ tự trừ kho của từng sản phẩm thành phần bên trong.</li>
    <li><b>Bán theo lô (FEFO)</b>: nếu sản phẩm có khai báo lô/hạn dùng, hệ thống tự trừ lô hết hạn sớm nhất trước. Chuyển kho thì lô đi theo hàng sang chi nhánh nhận; trả nhà cung cấp trừ đúng lô của phiếu nhập; sản xuất trừ lô nguyên liệu.</li>
    <li><b>Chiết khấu</b>: có thể chiết khấu tay theo % hoặc số tiền (F6), áp mã giảm giá, và tự động cộng chiết khấu hạng khách hàng thân thiết — tổng chiết khấu cộng dồn được giới hạn tối đa 50% giá trị đơn để tránh nhập nhầm.</li>
    <li><b>Công nợ một phần</b>: chọn khách hàng (theo SĐT) thì có thể cho khách trả một phần, phần còn lại ghi nợ.</li>
    <li><b>Đổi điểm tích lũy</b>: khách hàng thân thiết tích điểm theo doanh số, đổi được quà trong phần Quà tặng.</li>
    <li><b>Màn hình phụ cho khách</b>: có thể mở 1 cửa sổ riêng hiển thị giỏ hàng/tổng tiền cho khách xem trong lúc thanh toán.</li>
  </ul>
  <div style="overflow-x:auto;">
    <table style="margin-top:8px;">
      <thead><tr><th>Phím tắt</th><th>Chức năng</th></tr></thead>
      <tbody>
        <tr><td><code>F1</code></td><td>Thanh toán</td></tr>
        <tr><td><code>F2</code></td><td>Nhập tiền khách đưa</td></tr>
        <tr><td><code>F3</code></td><td>Focus vào ô tìm sản phẩm</td></tr>
        <tr><td><code>F4</code></td><td>Nhập SĐT khách hàng</td></tr>
        <tr><td><code>F6</code></td><td>Chiết khấu đơn</td></tr>
        <tr><td><code>F7</code></td><td>Đổi hình thức thanh toán</td></tr>
        <tr><td><code>F8</code></td><td>Áp khuyến mại</td></tr>
        <tr><td><code>F9</code></td><td>Thêm dịch vụ</td></tr>
        <tr><td><code>Alt+1</code></td><td>In lại đơn gần nhất</td></tr>
      </tbody>
    </table>
  </div>
</div>

<div class="card" id="don-hang" style="margin-bottom:24px;">
  <h2 style="font-size:16px;font-weight:700;margin:0 0 10px;">4. Đơn hàng &amp; vận chuyển</h2>
  <ul style="line-height:1.9;">
    <li><b>Danh sách đơn hàng</b>: xem/lọc mọi đơn theo trạng thái (chờ duyệt, chờ đóng gói, đang giao, hoàn thành, đã hủy), theo chi nhánh, theo khách hàng.</li>
    <li><b>Xử lý đơn</b>: mở 1 đơn để duyệt, cập nhật trạng thái đóng gói/giao hàng, ghi nhận thanh toán bổ sung, hoặc hủy đơn (bắt buộc chọn lý do).</li>
    <li><b>Đơn trả hàng</b>: tạo phiếu trả hàng cho 1 đơn đã bán, hệ thống tự hoàn tồn kho. Khách còn thiếu tiền của đơn thì hàng trả trừ vào số thiếu trước, phần vượt quá mới hoàn tiền.</li>
    <li><b>Đơn đặt trước</b>: thu tiền dần ở trang đơn. Đến bước Hoàn thành mà khách chưa trả đủ thì phần thiếu tự ghi vào công nợ của khách.</li>
    <li><b>Vận chuyển</b>: theo dõi trạng thái giao hàng nội bộ (chưa gọi API hãng vận chuyển thật — nhập tay tên đơn vị, mã vận đơn), đối soát COD khi hàng giao xong.</li>
  </ul>
</div>

<div class="card" id="san-pham-kho" style="margin-bottom:24px;">
  <h2 style="font-size:16px;font-weight:700;margin:0 0 10px;">5. Sản phẩm &amp; kho</h2>
  <ul style="line-height:1.9;">
    <li><b>Danh sách sản phẩm</b>: thêm/sửa sản phẩm, có thể tạo biến thể (màu/size...), phân loại thường/dịch vụ/combo, gắn danh mục và nhãn hiệu, đăng nhiều ảnh. Có sẵn hàng loạt sản phẩm trong file Excel? Xem mục <a href="#nhap-du-lieu">2. Nhập dữ liệu có sẵn từ Excel</a> để nhập nhanh thay vì gõ tay.</li>
    <li><b>Quản lý kho</b>: xem tồn kho theo từng chi nhánh, cảnh báo sản phẩm dưới định mức tồn tối thiểu, có nút <b>Nhập tồn kho từ file</b> để khai báo nhanh tồn kho ban đầu (xem mục 2).</li>
    <li><b>Kiểm hàng</b>: tạo phiếu kiểm kê, nhập số đếm thực tế (gõ tay hoặc <b>quét mã vạch</b> để tự thêm) — hệ thống tự tính chênh lệch và điều chỉnh tồn kho khi cân bằng phiếu.</li>
    <li><b>Chuyển hàng</b>: chuyển sản phẩm giữa các chi nhánh (chọn sản phẩm bằng gõ tay hoặc <b>quét mã vạch</b>), cần xác nhận đã nhận hàng ở chi nhánh đích mới cộng tồn.</li>
    <li><b>Điều chỉnh giá vốn</b>: sửa giá vốn khi giá nhập thay đổi — không ảnh hưởng đến lãi gộp của các đơn đã bán trước đó (giá vốn được chốt lại ngay lúc bán).</li>
  </ul>
</div>

<div class="card" id="nhap-hang" style="margin-bottom:24px;">
  <h2 style="font-size:16px;font-weight:700;margin:0 0 10px;">6. Nhập hàng &amp; nhà cung cấp</h2>
  <ul style="line-height:1.9;">
    <li><b>Đặt hàng nhập</b>: tạo đơn đặt hàng gửi nhà cung cấp trước khi hàng về kho (tùy chọn, không bắt buộc).</li>
    <li><b>Nhập hàng</b>: ghi nhận phiếu nhập kho thực tế — có thể tạo từ đơn đặt hàng có sẵn hoặc nhập trực tiếp (chọn sản phẩm bằng gõ tay hoặc <b>quét mã vạch</b> để tự thêm vào phiếu), tự cộng tồn kho và cập nhật công nợ phải trả nhà cung cấp.</li>
    <li><b>Nhà cung cấp</b>: quản lý danh sách NCC, theo dõi công nợ phải trả, ghi nhận thanh toán cho NCC. Nợ có từ trước khi dùng phần mềm thì ghi ở khung <b>Nợ cũ và điều chỉnh</b> trong trang nhà cung cấp.</li>
    <li><b>Trả hàng NCC</b>: tạo phiếu trả hàng khi hàng nhập bị lỗi/không đạt, tự trừ tồn kho và giảm công nợ.</li>
  </ul>
</div>

<div class="card" id="khach-hang" style="margin-bottom:24px;">
  <h2 style="font-size:16px;font-weight:700;margin:0 0 10px;">7. Khách hàng</h2>
  <ul style="line-height:1.9;">
    <li><b>Danh sách khách hàng</b>: xem lịch sử mua hàng, công nợ, điểm tích lũy của từng khách. Có sẵn danh sách khách trong file Excel? Xem mục <a href="#nhap-du-lieu">2. Nhập dữ liệu có sẵn từ Excel</a> để nhập nhanh cả danh sách.</li>
    <li><b>Thu nợ khách</b>: thu ở trang khách hàng hoặc trang <a href="cong_no.php">Công nợ</a>, tiền trừ vào đơn cũ nhất trước. Khách muốn trả đúng một đơn thì mở đơn đó để thu.</li>
    <li><b>Nợ cũ</b>: khách nợ từ trước khi dùng phần mềm thì mở trang khách hàng, khung <b>Nợ cũ và điều chỉnh</b>, hoặc thêm cột "Nợ cũ" khi nhập danh sách từ Excel.</li>
    <li><b>Nhóm khách hàng</b>: phân nhóm để chạy chiến dịch/khuyến mại riêng.</li>
    <li><b>Hạng khách hàng thân thiết</b>: đặt ngưỡng chi tiêu để tự động lên hạng, mỗi hạng có % chiết khấu riêng khi bán hàng.</li>
  </ul>
</div>

<div class="card" id="khuyen-mai" style="margin-bottom:24px;">
  <h2 style="font-size:16px;font-weight:700;margin:0 0 10px;">8. Khuyến mại &amp; marketing</h2>
  <ul style="line-height:1.9;">
    <li><b>Mã giảm giá (coupon)</b>: tạo mã, đặt % hoặc số tiền giảm, điều kiện đơn tối thiểu, hạn dùng, số lượt sử dụng tối đa — nhập mã tại màn hình POS lúc thanh toán.</li>
    <li><b>Quản lý khuyến mại</b>: chương trình giảm giá tự động áp dụng khi đơn đạt điều kiện, không cần khách nhập mã.</li>
    <li><b>Chiến dịch</b>: ghi nhận các đợt gửi SMS/Email marketing tới nhóm khách hàng (phần mềm chưa gửi tin thật, dùng để lên kế hoạch/theo dõi).</li>
  </ul>
</div>

<div class="card" id="bao-hanh" style="margin-bottom:24px;">
  <h2 style="font-size:16px;font-weight:700;margin:0 0 10px;">9. Bảo hành</h2>
  <ul style="line-height:1.9;">
    <li><b>Chính sách bảo hành</b>: khai báo thời hạn bảo hành theo từng sản phẩm/nhóm sản phẩm.</li>
    <li><b>Phiếu bảo hành</b>: tự động tạo khi bán sản phẩm có bật bảo hành; tra cứu theo mã phiếu/SĐT khách khi khách mang hàng tới bảo hành, ghi nhận yêu cầu xử lý.</li>
  </ul>
</div>

<div class="card" id="so-quy-bao-cao" style="margin-bottom:24px;">
  <h2 style="font-size:16px;font-weight:700;margin:0 0 10px;">10. Sổ quỹ &amp; báo cáo</h2>
  <ul style="line-height:1.9;">
    <li><b>Sổ quỹ</b>: mọi khoản thu/chi từ bán hàng, thu nợ, trả nợ NCC được tự động ghi vào đây; có thể ghi thêm khoản thu/chi tay (ví dụ tiền điện nước, thuê mặt bằng). Nộp tiền mặt vào ngân hàng hoặc rút về thì chọn loại <b>Nộp tiền mặt vào tài khoản</b> hoặc <b>Rút tài khoản về tiền mặt</b>, đừng ghi thành khoản thu, khoản chi.</li>
    <li><b>Hủy phiếu ghi nhầm</b>: bấm vào mã phiếu trong sổ quỹ, đọc phần "Hủy phiếu thì", nhập lý do rồi hủy. Phiếu gốc vẫn còn trong sổ, kèm một phiếu ghi số âm; nợ của khách hay nhà cung cấp tự trở lại như trước.</li>
    <li><b>Báo cáo</b>: doanh thu theo ngày/kênh/nhân viên, top sản phẩm bán chạy, top khách hàng, giá trị tồn kho, lãi gộp ước tính theo khoảng thời gian tùy chọn.</li>
  </ul>
</div>

<div class="card" id="ke-toan" style="margin-bottom:24px;">
  <h2 style="font-size:16px;font-weight:700;margin:0 0 10px;">11. Kế toán &amp; thuế</h2>
  <ul style="line-height:1.9;">
    <li><b>Ước tính thuế</b> (<a href="accounting.php">Kế toán và Thuế</a>): tự tính GTGT, TNCN theo doanh thu năm và ngành nghề. Hàng bán lại tính 1% + 0,5%, dịch vụ 5% + 2%; cửa hàng tự sản xuất, cho thuê đồ... thì đặt ngành nghề riêng cho nhóm hàng ở khung "Ngành nghề tính thuế".</li>
    <li><b>Giảm 20% thuế GTGT</b> (áp dụng đến hết 31/12/2026): chỉ khi hóa đơn bán hàng có ghi phần giảm. Bật ở khung <a href="accounting.php?nam=2026#giam-gtgt">Giảm 20% thuế GTGT</a> và đánh dấu nhóm hàng không được giảm như rượu bia, thuốc lá, sắt thép, sim thẻ.</li>
    <li><b>Cách nộp TNCN</b>: doanh thu trên 1 tỷ/năm thì chọn theo % doanh thu hoặc theo thu nhập (doanh thu trừ chi phí). Trang này so sánh sẵn hai cách.</li>
    <li><b>Sổ kế toán theo Thông tư 152/2025/TT-BTC</b> (<a href="so_ke_toan.php">Sổ kế toán</a>): đủ mẫu S1a, S2a, S2b, S2c, S2d, S2e, S3a theo tháng, quý, năm; sổ cần lập có nhãn "Cần lập". Bấm "In / lưu PDF" để in ký, hoặc xuất Excel.</li>
    <li><b>Tờ khai điền sẵn</b> (<a href="to_khai_thue.php">Kê khai thuế</a>): tờ khai quý 01/CNKD, quyết toán, thông báo doanh thu năm, phụ lục giảm thuế, bảng kê thu mua. Trang tự mở kỳ đang phải khai; trang chủ nhắc trước hạn 20 ngày cho tới khi bạn bấm "Đã nộp" ở <a href="accounting.php#han-nop">lịch hạn</a>. Phần mềm không gửi thay, bạn nhập vào ứng dụng của cơ quan thuế.</li>
    <li>Muốn sổ chi phí đúng: phiếu nhập ghi đủ chiết khấu và chi phí nhập hàng, phiếu chi ở Sổ quỹ chọn loại chi phí và đánh dấu "được trừ" ở <a href="chi_phi.php">Chi phí kinh doanh</a>.</li>
    <li>Đây là số liệu <b>ước tính tham khảo</b>, luôn đối chiếu lại với cơ quan thuế/kế toán viên trước khi kê khai chính thức.</li>
  </ul>
</div>

<div class="card" id="nhan-su" style="margin-bottom:24px;">
  <h2 style="font-size:16px;font-weight:700;margin:0 0 10px;">12. Nhân sự (chấm công, lương)</h2>
  <ul style="line-height:1.9;">
    <li><b>Thiết lập lương</b>: vào <b>Nhân sự → Nhân viên &amp; phân quyền</b> đặt Lương theo giờ và Tỷ lệ hoa hồng (% doanh số) cho từng nhân viên.</li>
    <li><b>Chấm công</b>: chọn nhân viên + ngày, nhập giờ vào/giờ ra — hỗ trợ ca làm qua đêm (giờ ra nhỏ hơn giờ vào). Mỗi nhân viên chỉ có 1 bản ghi/ngày, ghi lại lần sau sẽ cập nhật đè lên.</li>
    <li><b>Lịch làm việc</b>: xếp lịch ca làm cho từng nhân viên theo ngày (chỉ để theo dõi, không ảnh hưởng tính lương).</li>
    <li><b>Hồ sơ nhân sự</b>: khai loại hợp đồng, lương đóng bảo hiểm, người phụ thuộc để bảng lương tự trừ bảo hiểm và thuế TNCN. Chưa khai thì chưa trừ.</li>
    <li><b>Bảng lương</b>: chọn tháng, hệ thống tự tính cho từng nhân viên: <b>Tổng thu nhập = giờ công × lương/giờ + (tiền hàng bán trong tháng − hàng khách trả) × % hoa hồng</b>, không tính phí giao hàng; <b>Thực lĩnh = tổng thu nhập − bảo hiểm − thuế TNCN</b>. Không có lương cứng, ngày nào không chấm công thì tính 0 giờ. Trả lương xong bấm nút ghi phiếu chi ngay dưới bảng để vào sổ quỹ và sổ chi phí.</li>
  </ul>
</div>

<div class="card" id="dieu-kien" style="margin-bottom:24px;">
  <h2 style="font-size:16px;font-weight:700;margin:0 0 10px;">13. Chức năng cần chuẩn bị thêm mới chạy thật được</h2>
  <p class="muted" style="margin:0 0 10px;">
    Nói trước để bạn khỏi bất ngờ giữa chừng. Mấy chức năng dưới đây <b>đã có sẵn trong phần mềm</b>
    và dùng được ngay theo cách nhập tay — nhưng muốn <b>tự động</b> thì phải có thêm thứ ở bên
    ngoài (hợp đồng, tài khoản dịch vụ), không phải cứ bật là chạy. Mỗi trang đều có ghi rõ lại.
  </p>
  <div style="overflow-x:auto;">
  <table class="xep-dt" data-ten="0">
    <thead><tr><th>Chức năng</th><th>Hiện dùng được gì</th><th>Cần thêm gì để tự động</th></tr></thead>
    <tbody>
      <tr>
        <td><b>Vận chuyển</b></td>
        <td>Ghi mã vận đơn, trạng thái giao, đối soát COD — nhập tay</td>
        <td>Hợp đồng + API key của hãng vận chuyển (GHN, GHTK, ViettelPost...) và lập trình phần kết nối</td>
      </tr>
      <tr>
        <td><b>Hóa đơn điện tử</b></td>
        <td>Ghi số hóa đơn đã phát hành vào Sổ hóa đơn, nhắc đơn chưa có hóa đơn; số hóa đơn hiện trong sổ doanh thu</td>
        <td>Tài khoản nhà cung cấp hóa đơn điện tử được cơ quan thuế công nhận + lập trình kết nối</td>
      </tr>
      <tr>
        <td><b>Marketing (SMS/Email)</b></td>
        <td>Lưu nội dung chiến dịch và tệp khách hàng mục tiêu</td>
        <td>SMS: brandname đăng ký với nhà mạng. Email: tên miền riêng đã cấu hình SPF/DKIM</td>
      </tr>
      <tr>
        <td><b>Sàn TMĐT</b> (Shopee, Lazada, TikTok)</td>
        <td>Thống kê doanh thu theo kênh — đơn nhập tay hoặc nhập từ file</td>
        <td>Tài khoản người bán + quyền truy cập API của từng sàn (mỗi sàn duyệt riêng)</td>
      </tr>
      <tr>
        <td><b>Đặt hàng online</b></td>
        <td><b>Chạy thật ngay</b> — bật lên là có đường dẫn gửi khách</td>
        <td>Muốn khách trả trước bằng mã QR: khai tài khoản ở Cấu hình → Thanh toán. Muốn tiền về tự ghi thu: kết nối SePay hoặc Casso ở Đối soát chuyển khoản</td>
      </tr>
    </tbody>
  </table>
  </div>
  <p class="muted" style="margin:10px 0 0;">
    Cần hỗ trợ đấu nối những phần trên, liên hệ KT-SOFT: <b>0945289666</b>.
  </p>
</div>

<div class="card" id="cau-hinh" style="margin-bottom:24px;">
  <h2 style="font-size:16px;font-weight:700;margin:0 0 10px;">14. Cấu hình &amp; tài khoản</h2>
  <ul style="line-height:1.9;">
    <li><b>Cấu hình</b>: tên cửa hàng, logo, màu thương hiệu, mẫu in hóa đơn, bật/tắt bán hàng online, cho phép tồn kho âm hay không.</li>
    <li><b>Quản lý chi nhánh</b>, <b>Nhân viên và phân quyền</b> (trong trang Cấu hình): thêm chi nhánh mới, tạo tài khoản nhân viên và phân quyền Quản trị viên, Quản lý, Thu ngân theo từng chi nhánh.</li>
    <li><b>Xuất dữ liệu của tôi</b>: tự tải về toàn bộ dữ liệu cửa hàng bạn dưới dạng file <code>.sql.gz</code> để lưu trữ riêng.</li>
    <li><b>Yêu cầu gia hạn</b>: gửi yêu cầu gia hạn/nâng cấp gói khi sắp/đã hết hạn dùng thử.</li>
    <li><b>Khóa màn hình</b>: tạm khóa máy khi rời quầy mà không cần đăng xuất hẳn.</li>
  </ul>
</div>

<div class="card" id="faq" style="margin-bottom:24px;">
  <h2 style="font-size:16px;font-weight:700;margin:0 0 10px;">15. Câu hỏi thường gặp</h2>
  <div style="display:grid;gap:14px;">
    <div>
      <b>Mất mạng giữa lúc bán hàng thì sao?</b>
      <p class="muted" style="margin:4px 0 0;">Đơn vẫn được lưu tạm trên máy đang bán, có banner báo "đang offline", tự động đồng bộ lên hệ thống khi có mạng trở lại — không cần làm gì thêm.</p>
    </div>
    <div>
      <b>Lỡ thu nợ nhầm khách hoặc gõ nhầm số tiền thì sửa thế nào?</b>
      <p class="muted" style="margin:4px 0 0;">Quản lý mở <a href="cashbook.php">Sổ quỹ</a>, bấm vào mã phiếu đó và hủy, rồi ghi lại phiếu đúng. Tiền thu lúc bán hàng thì hủy đơn hoặc tạo đơn trả hàng, không hủy ở sổ quỹ.</p>
    </div>
    <div>
      <b>Thu ngân có thấy được số liệu của chi nhánh khác không?</b>
      <p class="muted" style="margin:4px 0 0;">Không. Thu ngân chỉ thấy đúng dữ liệu của chi nhánh mình đang gán. Quản trị viên và Quản lý có thể chọn xem "Tất cả chi nhánh" hoặc từng chi nhánh riêng.</p>
    </div>
    <div>
      <b>Đổi giá vốn sản phẩm có ảnh hưởng đến báo cáo lãi của các đơn cũ không?</b>
      <p class="muted" style="margin:4px 0 0;">Không — giá vốn được chốt lại ngay tại thời điểm bán, đổi giá vốn sau này chỉ ảnh hưởng đơn hàng mới.</p>
    </div>
    <div>
      <b>Hết hạn dùng thử thì dữ liệu có bị mất không?</b>
      <p class="muted" style="margin:4px 0 0;">Không — dữ liệu được giữ nguyên, chỉ tạm khóa truy cập cho tới khi gia hạn/nâng cấp.</p>
    </div>
    <div>
      <b>Quên mật khẩu thì làm sao?</b>
      <p class="muted" style="margin:4px 0 0;">Bấm "Quên mật khẩu?" ở trang đăng nhập để nhận liên kết đặt lại qua email. Nhân viên cũng có thể nhờ Quản trị viên đặt lại ở trang Nhân viên và phân quyền.</p>
    </div>
  </div>
</div>

<div class="card" style="margin-bottom:16px;">
  <h2 style="font-size:16px;font-weight:700;margin:0 0 10px;">Tính năng mới: đặt hàng qua QR, đối soát chuyển khoản, dữ liệu mẫu</h2>
  <ul style="margin:0 0 0 18px;padding:0;font-size:14px;line-height:1.7;">
    <li><b>Khách quét QR chọn hàng:</b> Cấu hình → Đặt hàng Online → in poster QR (chung hoặc riêng từng bàn/quầy). Khách quét, chọn hàng, đặt; đơn về mục <a href="orders.php?status=DRAFT">Đặt hàng (chờ xử lý)</a> của trang Đơn hàng. Khách có thể theo dõi đơn bằng mã đơn + số điện thoại. Đơn chưa duyệt và chưa trả tiền sau 48 giờ sẽ tự hủy để nhả hàng; đổi số giờ hoặc tắt ở cùng trang.</li>
    <li><b>Thanh toán QR ngân hàng:</b> khai báo tài khoản ở Cấu hình → Thanh toán. Sau khi đặt, khách thấy mã QR đúng số tiền, nội dung là mã đơn.</li>
    <li><b>Tự đối soát chuyển khoản:</b> Tài chính &amp; Báo cáo → Kiểm soát số liệu → <a href="bank_reconcile.php">Đối soát chuyển khoản</a>. Kết nối dịch vụ thông báo biến động số dư (SePay/Casso) bằng địa chỉ và khóa trên trang; tiền về là đơn tự được ghi thu. Giao dịch chưa khớp thì gán tay vào đơn.</li>
    <li><b>QR tại quầy POS:</b> bấm "QR thanh toán" khi khách chuyển khoản; màn hình tự báo "đã nhận tiền" nếu đã kết nối đối soát tự động. Có thể hiện QR cho khách trên "Màn hình khách".</li>
    <li><b>Nhắc khách chưa trả:</b> Bán hàng → Đơn hàng → <a href="don_cho_thanh_toan.php">Đơn online chờ thanh toán</a> (quá 1 giờ): gọi, nhắn SMS soạn sẵn hoặc Zalo.</li>
    <li><b>Chia nhiều hình thức thanh toán</b> trong một đơn ngay ở POS (tiền mặt + chuyển khoản…).</li>
    <li><b>Dữ liệu mẫu:</b> Cấu hình → Dữ liệu mẫu để xem thử 1 tuần bán hàng; xong thì xóa sạch để bắt đầu dùng chính thức (xóa luôn cả dữ liệu bạn nhập thêm).</li>
    <li><b>Sơ đồ chức năng</b> (menu Chức năng) cho thấy toàn bộ luồng làm việc theo 4 bước và chỉ những chức năng bạn được dùng.</li>
  </ul>
</div>

<?php require_once __DIR__ . '/inc_footer.php'; ?>
