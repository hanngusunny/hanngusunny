# Figma-to-Code: bắt buộc tuân thủ

Áp dụng cho mọi yêu cầu dùng Figma để tạo mới, sửa hoặc nghiệm thu UI/UX và luồng chức năng của hanngusunny. Thực hiện đúng thứ tự dưới đây. Không viết code trước khi hoàn tất Bước 3 và nhận xác nhận chính xác **“Duyệt”** từ người dùng.

## 1. Nguyên tắc cấm đoán (Strict Guardrails)

- **CẤM đoán** kích thước, tọa độ, spacing, màu, font, cỡ/chữ đậm, line-height, radius, border, shadow, opacity, breakpoint, icon hoặc nội dung. Lấy từng giá trị từ Figma node, computed style/design token hoặc asset gốc.
- **CẤM tự thêm, thay thế hoặc giản lược** component, trạng thái, nội dung, tương tác, màn hình hay edge case. Không lấy “gần giống” làm chuẩn.
- Dùng Figma MCP để mở đúng file/node, đọc metadata, design context, biến, ảnh chụp, component/variant và prototype. Ghi lại node ID, URL và nguồn của thông số quan trọng.
- Khi node/variant/style/flow không đọc được, Figma thiếu dữ liệu hoặc MCP không khả dụng: nêu chính xác phần thiếu, đánh dấu **BLOCKED/UNKNOWN**, hỏi người dùng hoặc đề xuất cách bổ sung. **Không suy diễn, không code phần phụ thuộc và không tuyên bố pixel-perfect.**
- Giữ nguyên hành vi, dữ liệu và thay đổi sẵn có của repo ngoài phạm vi được duyệt. Trước khi sửa, đọc hướng dẫn repo và lần theo route → controller/service → model/database → view/JS.
- Không báo “100% giống” nếu chưa đối chiếu trực quan và định lượng trên các frame/state liên quan. Ghi rõ sai khác còn lại và nguyên nhân.

## 2. Quy trình 4 bước bắt buộc khi nhận link Figma

### Bước 1 — Quét cấu trúc (Deep Inspection)

1. Mở link và xác nhận file, page, node ID, frame đích; kiểm tra link có trỏ đúng màn hình dự kiến.
2. Dùng Figma MCP duyệt toàn bộ cây node liên quan: Frame/Section, Auto-layout, nested component, component set, variant, instance, text, vector/image, overlay và prototype. Mở các frame con và trạng thái; không chỉ dựa vào screenshot hoặc tên layer.
3. Lập inventory có thể kiểm tra lại:
   - Màn hình, frame size, breakpoint/viewport và quan hệ giữa chúng.
   - Design tokens: màu, typography, spacing, kích thước, radius, border, shadow, grid, opacity; ghi tên token/giá trị và node nguồn.
   - Component/variant/asset: tên, node ID, kích thước, constraints, trạng thái và cách dùng.
   - Trạng thái thể hiện hoặc được đặc tả: Default, Hover, Focus, Active/Selected, Disabled, Loading, Empty, Error, Success; trạng thái nào không có trong Figma phải ghi **chưa được thiết kế**, không tự tạo.
4. Phân biệt rõ thông số đọc từ Figma với thông số chưa xác định. Kiểm tra clip, overflow, z-index/layer, responsive constraints và nội dung dài.

### Bước 2 — Giải mã luồng & chức năng (Flow & Logic Mapping)

1. Truy vết mọi prototype connection, hotspot, overlay, back action, tab, menu và ghi chú; lập sơ đồ luồng từ entry đến success/error/empty/cancel.
2. Với mỗi tương tác, ghi: **điểm bắt đầu → thao tác → UI/state kế tiếp → route/action/API → dữ liệu gửi/nhận → validation → lỗi/loading/success → điều hướng hoặc cập nhật dữ liệu**.
3. Đối chiếu flow với hanngusunny: route, middleware/role, controller, request validation, service, model/DB, event/job nếu có, view/JS và response/redirect. Xác định quyền Student/Teacher/Admin và tác động dữ liệu.
4. Liệt kê edge case: input rỗng/sai/biên, submit lặp, dữ liệu rỗng hoặc tải lỗi, không quyền, record không tồn tại, mạng/API lỗi, hủy/back, phân trang/lọc và trạng thái cạnh tranh. Nếu Figma không xác định phản hồi, đánh dấu cần quyết định; không tự chọn UI.

### Bước 3 — Xuất bản checklist đối chiếu (Audit Plan)

Tạo file kế hoạch trong repo hoặc phản hồi chi tiết trước khi code. Bao gồm từng màn hình, component con, token/asset, state, viewport, flow, role, dữ liệu, edge case và cách xác minh; gắn Figma node ID/link và vị trí code hiện hữu dự kiến. Đánh dấu mọi thiếu hụt/blocker. **Dừng và chờ người dùng xác nhận “Duyệt”.** Không sửa code, schema, seed hoặc cấu hình trong lúc chờ. Nếu người dùng chỉnh checklist, cập nhật và xin duyệt lại.

### Bước 4 — Thực thi & tự kiểm tra (Implementation & Self-Verify)

1. Chỉ triển khai phạm vi trong checklist đã duyệt. Tái sử dụng cấu trúc/component phù hợp và ánh xạ Figma variants thành props/states rõ ràng; không refactor ngoài phạm vi.
2. Dùng đúng token/asset gốc; triển khai đầy đủ component, state, validation, quyền, API/action và luồng dữ liệu đã duyệt. Không để nút/form giả hoạt động.
3. Mở ứng dụng và kiểm tra từng frame/state/viewport với Figma: bố cục, kích thước, typography, màu, spacing, asset, responsive, focus/keyboard, overflow, loading/empty/error/success và mọi transition. Kiểm tra dữ liệu qua tầng hệ thống phù hợp; không chỉ kiểm tra screenshot.
4. Đối chiếu lại từng dòng checklist, đánh dấu **PASS / FAIL / BLOCKED**, ghi evidence (URL/node, ảnh/screenshot, route hoặc kết quả quan sát). Sửa các mục FAIL trong phạm vi duyệt; mục còn blocked phải nêu rõ, không gọi là hoàn tất.

## 3. Quy chuẩn Pixel-Perfect UI/UX

- Ánh xạ Auto-layout sang Flexbox/Grid theo đúng direction, wrap, padding, gap, alignment, sizing, constraints và clipping của node. Đo theo frame/viewport tương ứng.
- Đưa màu, typography, spacing và token Figma vào CSS variables hoặc cấu hình thiết kế tập trung; tham chiếu token, tránh hard-code lặp. Chỉ tạo alias khi ghi rõ ánh xạ token nguồn.
- Dùng đúng font, weight, line-height, letter-spacing, text style và nội dung. Kiểm tra font đã tải; nếu thiếu, báo blocker, không tự thay font.
- Dùng đúng asset/vector/icon từ Figma khi có; giữ tỷ lệ, crop, stroke, fill và kích thước. Không thay icon bằng emoji/thư viện khác nếu chưa được duyệt.
- Khớp breakpoint và responsive constraints được thiết kế. Không tự bịa breakpoint hay cách co giãn; nếu Figma không có thông tin, yêu cầu quyết định trước khi triển khai phần đó.
- Đối chiếu trực tiếp screenshot ở cùng kích thước viewport; kiểm tra cả vùng fold, overlay và trạng thái tương tác. Ghi sai số thực tế thay vì nhận xét chung “trông ổn”.

## 4. Quy chuẩn không bỏ sót luồng chức năng

- Lập danh sách tương tác cho **mọi** form, button, link, dropdown, select, tab, menu, modal/drawer, search/filter, sort, pagination và upload. Mỗi mục phải có action, điều kiện, state trước/sau và kết quả.
- Mỗi form phải map field → rule validation → lỗi hiển thị → payload → server validation → success/error response. Chống submit lặp và giữ dữ liệu nhập khi flow yêu cầu.
- Mỗi thao tác bất đồng bộ phải xử lý Loading, Empty (khi phù hợp), Error/retry và Success theo đúng thiết kế; không để vùng im lặng hoặc spinner vô hạn.
- Kiểm tra trạng thái Enabled/Disabled, hover/focus/active/selected, keyboard/accessibility cơ bản và phân quyền đúng role. Không hiển thị action trái quyền.
- Theo dõi tính nhất quán dữ liệu xuyên suốt UI → request → backend → DB → response/UI. Không thay đổi schema/data contract nếu chưa có trong checklist được duyệt.

## 5. Báo cáo hoàn thành (Definition of Done)

Sau mỗi màn hình, gửi bảng nghiệm thu:

| Tên Component/Flow | Trạng thái UI so với Figma | Trạng thái Logic/Flow |
|---|---|---|
| [Tên + node/flow] | PASS/FAIL/BLOCKED; viewport/state và sai khác/evidence | PASS/FAIL/BLOCKED; action, dữ liệu, validation và kết quả |

Chỉ đánh dấu hoàn thành khi mọi dòng checklist đã duyệt đều PASS hoặc người dùng chấp thuận rõ các ngoại lệ. Kèm danh sách file đã sửa, các kiểm tra đã thực hiện, link/node Figma đối chiếu và blocker/sai khác còn lại. Không che giấu mục chưa kiểm tra, không tự tuyên bố hoàn tất 100%.
