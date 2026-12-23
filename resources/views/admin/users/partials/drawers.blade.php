{{-- 1. Teacher Weekly Evaluation Detail Drawer (#1303:120572, #1303:120609, #1303:120646) --}}
<div class="mb-overlay" id="mb-teacher-drawer" hidden aria-hidden="true">
    <div class="mb-backdrop" data-mb-close="teacher"></div>
    <aside class="mb-drawer mb-drawer--wide" role="dialog" aria-modal="true" aria-labelledby="mb-td-name">
        <div class="mb-drawer-head mb-drawer-head--teacher">
            <div class="mb-td-profile">
                <span class="mb-avatar mb-avatar--lg mb-avatar--blue" id="mb-td-avatar">GV</span>
                <div class="mb-td-profile-text">
                    <h2 class="mb-td-name" id="mb-td-name">Đang tải...</h2>
                    <p class="mb-td-sub" id="mb-td-sub">Giáo viên</p>
                </div>
            </div>
            <button type="button" class="mb-close-btn" data-mb-close="teacher" aria-label="Đóng">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                    <circle cx="12" cy="12" r="9.5"/>
                    <line x1="15" y1="9" x2="9" y2="15"/>
                    <line x1="9" y1="9" x2="15" y2="15"/>
                </svg>
            </button>
        </div>

        <div class="mb-td-scroll">
            <div class="mb-td-content">
                <div class="mb-td-top">
                    {{-- Week Picker inside Drawer --}}
                    <div class="mb-td-week-wrap">
                        <button type="button" class="mb-td-week-btn" id="mb-td-week-trigger" aria-expanded="false">
                            <span class="mb-td-week-text">
                                <span class="mb-filter-caption" id="mb-td-week-caption">{{ $selectedWeek['caption'] }}</span>
                                <span class="mb-filter-value" id="mb-td-week-label">{{ $selectedWeek['full_label'] }}</span>
                            </span>
                            <span class="mb-filter-chevron" aria-hidden="true">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <polyline points="6 9 12 15 18 9"/>
                                </svg>
                            </span>
                        </button>
                        <div class="mb-popover mb-popover--drawer-week" id="mb-td-week-menu" hidden>
                            <div class="mb-popover-head">Chọn tuần xem đánh giá</div>
                            <div class="mb-week-list" id="mb-td-week-list">
                                @foreach ($weekOptions as $wk)
                                    <button
                                        type="button"
                                        class="mb-week-item {{ $wk['key'] === $selectedWeek['key'] ? 'is-selected' : '' }}"
                                        data-mb-td-pick-week="{{ $wk['key'] }}"
                                    >
                                        <span class="mb-week-item-sub">Tuần{{ $wk['is_current'] ? ' · Hiện tại' : '' }}</span>
                                        <span class="mb-week-item-main">{{ $wk['is_current'] ? "Tuần {$wk['week_num']} ({$wk['range_short']})" : $wk['full_label'] }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    {{-- 2 KPI Summary Cards --}}
                    <div class="mb-td-kpis">
                        <div class="mb-td-kpi">
                            <span class="mb-td-kpi-label">Bài đã đánh giá</span>
                            <strong class="mb-td-kpi-val" id="mb-td-eval-count">0</strong>
                            <span class="mb-td-kpi-sub" id="mb-td-students-sub">0 học sinh được đánh giá</span>
                        </div>
                        <div class="mb-td-kpi">
                            <span class="mb-td-kpi-label">Bài kiểm tra đã chấm</span>
                            <strong class="mb-td-kpi-val" id="mb-td-assess-count">0</strong>
                            <span class="mb-td-kpi-sub">Tính riêng, không cộng vào bài đã đánh giá</span>
                        </div>
                    </div>
                </div>

                <div class="mb-td-body" id="mb-td-body">
                    {{-- Rendered dynamically by admin-members-figma.js --}}
                </div>
            </div>
        </div>
    </aside>
</div>

{{-- 2. Add / Edit Member Drawer (#1328:70025, #1328:71373, #1328:73111, #1328:73649, #1328:73955) --}}
<div class="mb-overlay" id="mb-member-drawer" hidden aria-hidden="true">
    <div class="mb-backdrop" data-mb-close="member"></div>
    <aside class="mb-drawer" role="dialog" aria-modal="true" aria-labelledby="mb-form-title">
        <div class="mb-drawer-head">
            <div class="mb-drawer-title-group">
                <span class="mb-drawer-ico" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                        <circle cx="12" cy="7" r="4"/>
                    </svg>
                </span>
                <h2 class="mb-drawer-title" id="mb-form-title">Thêm thành viên</h2>
            </div>
            <button type="button" class="mb-close-btn" data-mb-close="member" aria-label="Đóng">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                    <circle cx="12" cy="12" r="9.5"/>
                    <line x1="15" y1="9" x2="9" y2="15"/>
                    <line x1="9" y1="9" x2="15" y2="15"/>
                </svg>
            </button>
        </div>

        <form id="mb-member-form" class="mb-form" method="post" action="{{ route('admin.users.store') }}" novalidate>
            @csrf
            <input type="hidden" name="current_week" value="{{ $selectedWeek['key'] }}">

            <div class="mb-drawer-body mb-form-body">
                <div class="mb-field-grid" id="mb-role-status-grid">
                    <div class="mb-field" data-field="role">
                        <label class="mb-label" for="mb-f-role">Vai trò <span class="mb-req">*</span></label>
                        <div class="mb-select-wrap">
                            <select id="mb-f-role" name="role" class="mb-select" required>
                                @foreach ($roles as $rKey => $rLabel)
                                    <option value="{{ $rKey }}">{{ $rLabel }}</option>
                                @endforeach
                            </select>
                            <span class="mb-select-arrow" aria-hidden="true">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <polyline points="6 9 12 15 18 9"/>
                                </svg>
                            </span>
                        </div>
                        <p class="mb-field-error" data-error-for="role" hidden></p>
                    </div>

                    <div class="mb-field" data-field="status">
                        <label class="mb-label" for="mb-f-status">Trạng thái <span class="mb-req">*</span></label>
                        <div class="mb-select-wrap">
                            <select id="mb-f-status" name="status" class="mb-select" required>
                                @foreach ($statuses as $sKey => $sLabel)
                                    <option value="{{ $sKey }}">{{ $sLabel }}</option>
                                @endforeach
                            </select>
                            <span class="mb-select-arrow" aria-hidden="true">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <polyline points="6 9 12 15 18 9"/>
                                </svg>
                            </span>
                        </div>
                        <p class="mb-field-error" data-error-for="status" hidden></p>
                    </div>
                </div>

                <div class="mb-field" data-field="full_name">
                    <label class="mb-label" for="mb-f-fullname">Họ tên <span class="mb-req">*</span></label>
                    <input id="mb-f-fullname" name="full_name" type="text" class="mb-input" placeholder="Nhập họ và tên" maxlength="120" required>
                    <p class="mb-field-error" data-error-for="full_name" hidden></p>
                </div>

                <div class="mb-field" data-field="phone">
                    <label class="mb-label" for="mb-f-phone">Số điện thoại <span class="mb-req">*</span></label>
                    <input id="mb-f-phone" name="phone" type="tel" class="mb-input" placeholder="0912345678" maxlength="20" required>
                    <p class="mb-field-error" data-error-for="phone" hidden></p>
                </div>

                <div class="mb-field" data-field="username">
                    <label class="mb-label" for="mb-f-username">Tên đăng nhập</label>
                    <input id="mb-f-username" name="username" type="text" class="mb-input" placeholder="Để trống sẽ tạo từ SĐT" maxlength="50">
                    <p class="mb-field-error" data-error-for="username" hidden></p>
                </div>

                <div class="mb-field" data-field="email">
                    <label class="mb-label" for="mb-f-email">Email <span class="mb-req">*</span></label>
                    <input id="mb-f-email" name="email" type="email" class="mb-input" placeholder="ten@duhocsunny.edu.vn" maxlength="120" required>
                    <p class="mb-field-error" data-error-for="email" hidden></p>
                </div>

                <div class="mb-field" data-field="password">
                    <label class="mb-label" for="mb-f-password" id="mb-f-password-label">Mật khẩu <span class="mb-req">*</span></label>
                    <input id="mb-f-password" name="password" type="password" class="mb-input" placeholder="Tối thiểu 6 ký tự" autocomplete="new-password">
                    <p class="mb-field-error" data-error-for="password" hidden></p>
                </div>

                {{-- Teacher-only: Searchable Multi-select Classes (#2315:9416 / #2554:95463) --}}
                <div class="mb-field" id="mb-courses-field" data-field="course_ids" hidden>
                    <label class="mb-label" for="mb-teacher-course-search">Lớp học</label>
                    <div class="mb-searchable-select" id="mb-course-multiselect">
                        <div class="mb-searchable-input-wrap" id="mb-teacher-course-wrap">
                            <input
                                type="text"
                                id="mb-teacher-course-search"
                                class="mb-searchable-input"
                                placeholder="Tìm và chọn lớp (chọn được nhiều lớp)"
                                autocomplete="off"
                                aria-expanded="false"
                                aria-controls="mb-course-panel"
                            >
                            <button type="button" class="mb-searchable-toggle" id="mb-teacher-course-toggle" aria-label="Mở danh sách lớp học" aria-expanded="false">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <polyline points="6 9 12 15 18 9"/>
                                </svg>
                            </button>
                        </div>
                        <div class="mb-multiselect-panel mb-searchable-panel" id="mb-course-panel" hidden>
                            @forelse ($activeCourses as $c)
                                @php $courseLabel = trim((string) ($c['title'] ?? '')) !== '' ? (string) $c['title'] : (string) $c['code']; @endphp
                                <label class="mb-course-option" data-teacher-course-option data-search-text="{{ mb_strtolower($courseLabel.' '.$c['code'].' '.$c['program_title'], 'UTF-8') }}">
                                    <input type="checkbox" name="course_ids[]" value="{{ $c['id'] }}" data-course-title="{{ $courseLabel }}">
                                    <span class="mb-course-opt-body">
                                        <span class="mb-course-opt-title">{{ $courseLabel }}</span>
                                    </span>
                                </label>
                            @empty
                                <p class="mb-course-empty">Chưa có lớp học nào đang hoạt động.</p>
                            @endforelse
                            <p class="mb-course-empty" id="mb-teacher-course-no-match" hidden>Không tìm thấy lớp học phù hợp.</p>
                        </div>
                        <div class="mb-selected-chips" id="mb-teacher-course-chips" hidden></div>
                    </div>
                    <p class="mb-field-hint" id="mb-teacher-course-hint">Chọn các lớp giáo viên phụ trách để hiện trong Lịch dạy và Chấm điểm. Có thể để trống, rồi chọn giáo viên khi tạo khóa học.</p>
                    <p class="mb-field-error" data-error-for="course_ids" hidden></p>
                </div>

                {{-- Student-only: Searchable Multi-select Classes (#2315:12988 / #2554:95408) --}}
                <div class="mb-field" id="mb-student-course-field" data-field="course_ids" hidden>
                    <label class="mb-label" for="mb-student-course-search">Lớp học</label>
                    <div class="mb-searchable-select" id="mb-student-course-multiselect">
                        <div class="mb-searchable-input-wrap" id="mb-student-course-wrap">
                            <input
                                type="text"
                                id="mb-student-course-search"
                                class="mb-searchable-input"
                                placeholder="Tìm và chọn lớp (chọn được nhiều lớp)"
                                autocomplete="off"
                                aria-expanded="false"
                                aria-controls="mb-student-course-panel"
                            >
                            <button type="button" class="mb-searchable-toggle" id="mb-student-course-toggle" aria-label="Mở danh sách lớp học" aria-expanded="false">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <polyline points="6 9 12 15 18 9"/>
                                </svg>
                            </button>
                        </div>
                        <div class="mb-multiselect-panel mb-searchable-panel" id="mb-student-course-panel" hidden>
                            @forelse ($activeCourses as $c)
                                @php $courseLabel = trim((string) ($c['title'] ?? '')) !== '' ? (string) $c['title'] : (string) $c['code']; @endphp
                                <label class="mb-course-option" data-student-course-option data-search-text="{{ mb_strtolower($courseLabel.' '.$c['code'].' '.$c['program_title'], 'UTF-8') }}">
                                    <input type="checkbox" name="course_ids[]" value="{{ $c['id'] }}" data-course-title="{{ $courseLabel }}">
                                    <span class="mb-course-opt-body">
                                        <span class="mb-course-opt-title">{{ $courseLabel }}</span>
                                    </span>
                                </label>
                            @empty
                                <p class="mb-course-empty">Chưa có lớp học nào đang hoạt động.</p>
                            @endforelse
                            <p class="mb-course-empty" id="mb-student-course-no-match" hidden>Không tìm thấy lớp học phù hợp.</p>
                        </div>
                        <div class="mb-selected-chips" id="mb-student-course-chips" hidden></div>
                    </div>
                    <p class="mb-field-error" data-error-for="course_ids" hidden></p>
                </div>

                <div class="mb-field" id="mb-student-code-field" data-field="student_code" hidden>
                    <label class="mb-label" for="mb-f-student-code">Mã học viên</label>
                    <input
                        id="mb-f-student-code"
                        name="student_code"
                        type="text"
                        class="mb-input mb-input--readonly"
                        placeholder="Tự tạo khi lưu · VD: {{ $nextStudentCode }}"
                        maxlength="32"
                        readonly
                    >
                    <p class="mb-field-error" data-error-for="student_code" hidden></p>
                </div>
                <p class="mb-field-hint mb-student-course-hint" id="mb-student-course-hint" hidden>
                    Có thể chọn nhiều lớp hoặc để trống, rồi thêm học sinh khi tạo khóa học. Mã học viên tự tạo khi lưu.
                </p>
                <p class="mb-field-hint mb-admin-note" id="mb-admin-note" hidden>
                    Quản trị viên có quyền quản lý chương trình, khóa học và thành viên.
                </p>
            </div>

            <div class="mb-drawer-foot">
                <button type="button" class="mb-btn mb-btn--secondary" data-mb-close="member">Hủy</button>
                <button type="submit" class="mb-btn mb-btn--primary" id="mb-form-submit">Tạo tài khoản</button>
            </div>
        </form>
    </aside>
</div>

{{-- 3. Delete Confirmation Modal --}}
<div class="mb-overlay mb-overlay--modal" id="mb-delete-modal" hidden aria-hidden="true">
    <div class="mb-backdrop" data-mb-close="delete"></div>
    <div class="mb-modal" role="dialog" aria-modal="true" aria-labelledby="mb-delete-title">
        <div class="mb-modal-ico" aria-hidden="true">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="3 6 5 6 21 6"/>
                <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>
                <path d="M10 11v6"/>
                <path d="M14 11v6"/>
                <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>
            </svg>
        </div>
        <h3 class="mb-modal-title" id="mb-delete-title">Xóa tài khoản thành viên?</h3>
        <p class="mb-modal-desc" id="mb-delete-desc">
            Tài khoản sẽ bị xóa vĩnh viễn và không thể khôi phục.
        </p>
        <div class="mb-modal-actions">
            <button type="button" class="mb-btn mb-btn--secondary" data-mb-close="delete">Hủy</button>
            <button type="button" class="mb-btn mb-btn--danger" id="mb-delete-confirm">Xóa tài khoản</button>
        </div>
    </div>
</div>

{{-- 3b. Course Change Confirmation Modal --}}
<div class="mb-overlay mb-overlay--modal" id="mb-course-change-modal" hidden aria-hidden="true">
    <div class="mb-backdrop" data-mb-close="course-change"></div>
    <div class="mb-modal" role="dialog" aria-modal="true" aria-labelledby="mb-course-change-title">
        <div class="mb-modal-ico" style="background:#FFF4E8;color:#FF7614;" aria-hidden="true">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
                <line x1="12" y1="9" x2="12" y2="13"/>
                <line x1="12" y1="17" x2="12.01" y2="17"/>
            </svg>
        </div>
        <h3 class="mb-modal-title" id="mb-course-change-title">Xác nhận đổi khóa học?</h3>
        <p class="mb-modal-desc" id="mb-course-change-desc">
            Bạn có chắc chắn muốn đổi khóa học không?
        </p>
        <div class="mb-modal-actions">
            <button type="button" class="mb-btn mb-btn--secondary" data-mb-close="course-change">Hủy</button>
            <button type="button" class="mb-btn mb-btn--primary" id="mb-course-change-confirm">Xác nhận đổi</button>
        </div>
    </div>
</div>

{{-- 4. Toast Feedback (#1328:70564, #1328:71995, #1328:74261) --}}
<div class="mb-toast-root" id="mb-toast-root" aria-live="polite"></div>
