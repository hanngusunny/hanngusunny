# Kế hoạch chuẩn hóa Màn Lịch dạy Giáo viên (Figma `#909:126002`)

> Tham chiếu Figma: **SUNNY Design Website 1.0** (`sYb0uSNxD7B2ZdPOaYM6MF`) — Section **`LỊCH DẠY`** (`#909:126002`):
> - `#602:68769`: `Lịch dạy · Ngày · Chi tiết buổi đã kết thúc`
> - `#602:68841`: `Lịch dạy · Tuần · Chi tiết buổi sắp diễn ra`
> - `#602:68948`: `Lịch dạy · Tháng · Chi tiết buổi đang diễn ra`
> - Component Sets: `#549:2516` (`Tabs · Calendar View`), `#549:2538` (`Calendar Event Compact`), `#549:2897` (`Calendar Event Popover`), `#556:2599` (`Session Time Status` 5 trạng thái), `#556:2663` (`Session CTA`).

---

## 1. Hạng mục chỉnh sửa UI & Chức năng

### 1.1. Backend — Bổ sung dữ liệu realtime & ngữ cảnh vào lớp (`TeacherScheduleCalendarService`, `ScheduleController`)
1. Bổ sung vào từng phần tử `sessions`:
   - `start_ts`, `end_ts`, `early_ts`: mốc Unix timestamp chính xác để client cập nhật đếm ngược, tự chuyển 5 trạng thái và tự mở khóa nút `Vào lớp` đúng trước 15 phút mà không cần tải lại trang.
   - `room_id`: ID phòng học online của khóa để truyền vào Modal Kiểm tra thiết bị (`data-room-id`).
   - Đảm bảo khởi tạo phòng (`$this->rooms->ensure($course)`) cho cả khóa có buổi `live` hoặc `upcoming` trong ngày hôm nay để `room_lobby_url` & `room_id` luôn sẵn sàng khi tới mốc 15 phút.
   - `ui_state` chuẩn 5 trạng thái Figma (`scheduled`, `approaching`, `join_available`, `ongoing`, `ended`).
2. Bổ sung `server_now` và `teacherMeta` (`name`, `initials`) vào payload từ `ScheduleController` / `TeacherScheduleCalendarService` để hiển thị trong Modal `"Kiểm tra thiết bị trước khi vào lớp"`.

### 1.2. Frontend — Chuẩn hóa UI 3 chế độ Ngày / Tuần / Tháng (`schedule.blade.php`, `teacher-schedule.css`, `teacher-schedule.js`)
1. **Thanh Segmented Tabs `Ngày / Tuần / Tháng` (`#549:2516`)**:
   - Container `padding: 8px; gap: 8px; border-radius: 999px; background: #F4F5F7`.
   - Mỗi tab `height: 48px; padding: 12px 20px; font-size: 18px; line-height: 24px; font-weight: 600` (cân bằng chiều cao với nút `Hôm nay` `48px`).
2. **Tiêu đề thứ chế độ Tuần (`#602:68841`) & Tháng (`#602:68948`)**:
   - Đổi từ `T2..CN` sang tên đầy đủ chuẩn Figma: **`Thứ 2`, `Thứ 3`, `Thứ 4`, `Thứ 5`, `Thứ 6`, `Thứ 7`, `Chủ nhật`**.
   - Header cột ngày Tuần dùng `12px Medium`; header thứ Tháng cao `36px`, `13px Bold`.
3. **Chế độ xem Tháng (`#602:68948`)**:
   - Hàng đầu mỗi ô ngày (`.sn-ts-month-cell-head`): số ngày `24px × 24px` (`border-radius: 12px`, hôm nay nền `#FF7614` chữ trắng; ô hôm nay trong lịch Tháng giữ nền `#FFFFFF` như Figma, ô tháng khác `#FAFBFC`).
   - Giới hạn hiển thị **tối đa 2 buổi/ô ngày**; ưu tiên giữ buổi `LIVE` / sắp diễn ra nằm trong 2 buổi hiển thị; khi có `> 2` buổi hiển thị badge **`+N buổi`** (`#F4F5F7`, chữ `#0364C6`, `11px Bold`, `padding: 2px 8px`, `border-radius: 8px`) ở góc phải hàng đầu ô ngày — bấm vào chuyển sang chế độ **Ngày** của ngày đó.
   - Thẻ Compact (`#549:2538` & `#602:69046`):
     - Dòng 1: **`{short_title} · {course_title}`** (`11px Bold`, cắt gọn ellipsis đẹp trên 1 dòng).
     - Dòng 2: **`HH:MM–HH:MM`** (`11px Medium`) + badge đỏ **`LIVE`** nằm cùng dòng 2 bên phải khi đang diễn ra.
4. **Popover Chi tiết buổi dạy — 5 trạng thái & Luồng nút chuẩn Figma (`#549:2897`, `#556:2599`, `#556:2663`)**:
   - Bổ sung trạng thái **`Approaching`** (`15 phút < t <= 2 giờ`): nền `#FFF1E5`, viền `2px #FF7614`, chữ `#A84A00`, icon đồng hồ báo thức.
   - **`Join Available`** (`0 < t <= 15 phút`): nền `#E6F6EC`, viền `2px #10B266`, chữ `#0D8A4F`, icon **`tick-circle`**.
   - **`Ongoing`**: nền **trắng `#FFFFFF`**, viền `2px #E01F1F`, chữ `#E01F1F`, icon sóng live `24px`, dòng chân `"Buổi học đang diễn ra"`.
   - **`Completed`**: nền `#F4F5F7`, viền `2px #98A2B3`, chữ `#6B7785`, icon `tick-circle`, nhãn **`Đã kết thúc`**, dòng chân `"Buổi học đã kết thúc lúc HH:MM"`, **ẩn nút CTA** theo đúng Figma `#602:68769` & `#556:2663`.
   - **`Scheduled` / `Approaching`**: hiển thị nút Tertiary trắng **`Xem chi tiết`** đi tới `/giao-vien/khoa-hoc/{courseId}?buoi={sessionId}`.
   - **`Join Available` / `Ongoing`**: hiển thị nút Primary 3D cam **`Vào lớp`** có icon mũi tên tròn phải (`#556:2631`) → mở **Modal `"Kiểm tra thiết bị trước khi vào lớp"`** (`teacher/partials/join-device-modal.blade.php`), kèm nút **`Xem chi tiết`** để truy cập nhanh điểm danh/bài tập buổi đó.
5. **Tích hợp Modal Kiểm tra thiết bị & Cập nhật Realtime**:
   - Nhúng `teacher.partials.join-device-modal`, `teacher-overview.css` và `teacher-overview.js` vào `resources/views/teacher/schedule.blade.php`.
   - Chuyển listener `[data-open-join-modal]` trong `public/assets/js/teacher-overview.js` sang event delegation (`document.addEventListener('click', ...)`) để bắt được nút `Vào lớp` tạo động trong Popover (và đóng Popover ngay khi mở Modal).
   - Timer mỗi 30 giây trong `teacher-schedule.js`: cập nhật vị trí vạch đỏ **Giờ hiện tại** (`sn-ts-now-line`), tự tính lại `ui_state` / nhãn đếm ngược theo `server_now`, tự chuyển thẻ sự kiện & Popover sang trạng thái `Join Available` / `Ongoing` / `Ended` mà không cần F5.

---

## 2. Target Files
1. `app/Services/TeacherScheduleCalendarService.php`
2. `app/Http/Controllers/Teacher/ScheduleController.php`
3. `resources/views/teacher/schedule.blade.php`
4. `public/assets/css/teacher-schedule.css`
5. `public/assets/js/teacher-schedule.js`
6. `public/assets/js/teacher-overview.js`

---

## 3. Kế hoạch kiểm thử sau triển khai
1. `php -l` trên các file PHP sửa đổi, `node --check` trên `teacher-schedule.js` & `teacher-overview.js`, kiểm tra cân bằng ngoặc CSS trên `teacher-schedule.css`, `php artisan view:cache` / `view:clear`.
2. Render thực tế `/lich-day` trên DB thật của GV `#76` (và kiểm thử với tập dữ liệu mô phỏng nhiều buổi trong 1 ngày / đủ 5 trạng thái trong transaction rollback):
   - Xác nhận payload JSON có `start_ts`, `end_ts`, `early_ts`, `room_id`, `ui_state`, `server_now`, `teacherMeta`.
   - Xác nhận `schedule.blade.php` nhúng `#snTdJoinDeviceModal` và `teacher-overview.js`.
   - Xác nhận giao diện Ngày / Tuần / Tháng, nhãn `Thứ 2..Chủ nhật`, giới hạn 2 buổi + badge `+N buổi`, thẻ compact `Buổi X · Khóa`, và 5 trạng thái Popover khớp Figma.
