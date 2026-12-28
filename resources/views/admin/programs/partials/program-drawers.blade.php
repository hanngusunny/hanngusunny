{{-- =======================================================================
     BỘ DRAWER, POPOVER & MODAL CHUẨN FIGMA CHO MÀN CHI TIẾT CHƯƠNG TRÌNH
     ======================================================================= --}}

{{-- 1. Drawer Thêm buổi học (560px) — Figma #1035:27033 & #1035:27380 --}}
<div id="snPgAddSessionOverlay" class="sn-pg-drawer-overlay" hidden aria-hidden="true">
    <div class="sn-pg-backdrop" data-pg-close-drawer="addSession"></div>
    <aside class="sn-pg-drawer sn-pg-drawer--520" role="dialog" aria-modal="true" aria-labelledby="snPgAddSessionTitle">
        <header class="sn-pg-drawer-head">
            <div class="sn-pg-drawer-head-text">
                <h2 id="snPgAddSessionTitle" class="sn-pg-drawer-title">Thêm buổi · {{ $program->title }}</h2>
            </div>
            <button type="button" class="sn-pg-close-btn" data-pg-close-drawer="addSession" aria-label="Đóng">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="9.25" stroke="#313B47" stroke-width="1.8"/>
                    <path d="M9.2 9.2L14.8 14.8M14.8 9.2L9.2 14.8" stroke="#313B47" stroke-width="1.8" stroke-linecap="round"/>
                </svg>
            </button>
        </header>
        <form id="snPgAddSessionForm" class="sn-pg-drawer-form" novalidate>
            <div class="sn-pg-drawer-body">
                @if (count($levelsData) > 1)
                    <div class="sn-pg-field">
                        <label for="snPgAddSessionLevel" class="sn-pg-label">Trình độ *</label>
                        <select id="snPgAddSessionLevel" name="level_id" class="sn-pg-select">
                            @foreach ($levelsData as $lv)
                                <option value="{{ $lv['id'] }}">{{ $lv['title'] }} ({{ $lv['sessions_count'] }} buổi)</option>
                            @endforeach
                        </select>
                    </div>
                @else
                    <input type="hidden" id="snPgAddSessionLevel" name="level_id" value="{{ $levelsData[0]['id'] ?? '' }}">
                @endif

                <div class="sn-pg-field">
                    <label for="snPgAddSessionName" class="sn-pg-label">Tên bài học *</label>
                    <input
                        id="snPgAddSessionName"
                        name="title"
                        type="text"
                        maxlength="255"
                        placeholder="Ví dụ: Bài 1: 자기소개 (Giới thiệu bản thân)"
                        class="sn-pg-input"
                    >
                    <p class="sn-pg-error-msg" id="snPgAddSessionErr" hidden></p>
                </div>

                <div class="sn-pg-field sn-pg-field--textarea">
                    <label for="snPgAddSessionDesc" class="sn-pg-label">Mục tiêu buổi học</label>
                    <textarea
                        id="snPgAddSessionDesc"
                        name="description"
                        rows="4"
                        placeholder="Ví dụ: Giới thiệu tên, quốc tịch và nghề nghiệp"
                        class="sn-pg-textarea"
                    ></textarea>
                </div>

                <div class="sn-pg-info-banner" id="snPgAddSessionHint">
                    <span>Đây là buổi đầu tiên của {{ $program->title }}. Buổi mới sẽ là Buổi 1.</span>
                </div>
            </div>
            <footer class="sn-pg-drawer-foot">
                <button type="button" class="sn-pg-btn sn-pg-btn--white" data-pg-close-drawer="addSession">Hủy</button>
                <button type="submit" id="snPgAddSessionSubmit" class="sn-pg-btn sn-pg-btn--orange" disabled>Thêm buổi</button>
            </footer>
        </form>
    </aside>
</div>

{{-- 2. Drawer Thêm video · Trước buổi học (600px) — Figma #1060:99460..#1081:56266 --}}
<div id="snPgVideoOverlay" class="sn-pg-drawer-overlay" hidden aria-hidden="true">
    <div class="sn-pg-backdrop" data-pg-close-drawer="video"></div>
    <aside class="sn-pg-drawer sn-pg-drawer--600" role="dialog" aria-modal="true" aria-labelledby="snPgVideoDrawerTitle">
        <header class="sn-pg-drawer-head">
            <div class="sn-pg-drawer-head-text">
                <h2 id="snPgVideoDrawerTitle" class="sn-pg-drawer-title">Thêm video · Trước buổi học</h2>
                <p id="snPgVideoDrawerSub" class="sn-pg-drawer-sub"></p>
            </div>
            <button type="button" class="sn-pg-close-btn" data-pg-close-drawer="video" aria-label="Đóng">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="9.25" stroke="#313B47" stroke-width="1.8"/>
                    <path d="M9.2 9.2L14.8 14.8M14.8 9.2L9.2 14.8" stroke="#313B47" stroke-width="1.8" stroke-linecap="round"/>
                </svg>
            </button>
        </header>

        <div class="sn-pg-drawer-body">
            <div class="sn-pg-info-banner">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true" style="flex-shrink:0">
                    <circle cx="12" cy="12" r="9.25" stroke="#0364C6" stroke-width="1.8"/>
                    <path d="M12 11V16M12 8H12.01" stroke="#0364C6" stroke-width="2" stroke-linecap="round"/>
                </svg>
                <span>Bấm “Thêm liên kết video” để thêm từng video. Tiêu đề tự lấy từ liên kết, có thể sửa lại; số thứ tự 1, 2, 3… tự đánh, kéo để đổi thứ tự.</span>
            </div>

            <div class="sn-pg-list-head">
                <strong>Danh sách video</strong>
                <span id="snPgVideoCountLabel">0 video</span>
            </div>
            <div id="snPgVideoListContainer" class="sn-pg-video-list"></div>

            <button type="button" class="sn-pg-btn sn-pg-btn--blue sn-pg-btn--full" id="snPgVideoAddLink">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M12 5v14M5 12h14" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round"/>
                </svg>
                <span>Thêm liên kết video</span>
            </button>
        </div>

        <footer class="sn-pg-drawer-foot">
            <button type="button" class="sn-pg-btn sn-pg-btn--white" data-pg-close-drawer="video">Hủy</button>
            <button type="button" id="snPgVideoSaveBtn" class="sn-pg-btn sn-pg-btn--orange" disabled>Lưu video</button>
        </footer>
    </aside>
</div>

{{-- 4. Drawer Bài thi của chương trình (3 stage: List 0/3..3/3 -> Form Tạo/Sửa -> Theo phần) — Figma #1457:82389..#1457:85818 & #1463:93485 --}}
<div id="snPgExamOverlay" class="sn-pg-drawer-overlay" hidden aria-hidden="true">
    <div class="sn-pg-backdrop" data-pg-close-drawer="exam"></div>
    <aside class="sn-pg-drawer sn-pg-drawer--560" role="dialog" aria-modal="true" aria-labelledby="snPgExamDrawerTitle">
        <header class="sn-pg-drawer-head">
            <div class="sn-pg-drawer-head-text">
                <h2 id="snPgExamDrawerTitle" class="sn-pg-drawer-title">Bài thi của chương trình</h2>
                <p id="snPgExamDrawerSub" class="sn-pg-drawer-sub"></p>
            </div>
            <button type="button" class="sn-pg-close-btn" data-pg-close-drawer="exam" aria-label="Đóng">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="9.25" stroke="#313B47" stroke-width="1.8"/>
                    <path d="M9.2 9.2L14.8 14.8M14.8 9.2L9.2 14.8" stroke="#313B47" stroke-width="1.8" stroke-linecap="round"/>
                </svg>
            </button>
        </header>

        <div id="snPgExamDrawerBody" class="sn-pg-drawer-body"></div>

        <footer id="snPgExamDrawerFoot" class="sn-pg-drawer-foot"></footer>
    </aside>
</div>

{{-- 5. Drawer Cài đặt Chương trình, Trình độ & Ôn tập kiến thức (bảo toàn 100% chức năng cũ) --}}
<div id="snPgSettingsOverlay" class="sn-pg-drawer-overlay" hidden aria-hidden="true">
    <div class="sn-pg-backdrop" data-pg-close-drawer="settings"></div>
    <aside class="sn-pg-drawer sn-pg-drawer--560" role="dialog" aria-modal="true" aria-labelledby="snPgSettingsTitle">
        <header class="sn-pg-drawer-head">
            <div class="sn-pg-drawer-head-text">
                <h2 id="snPgSettingsTitle" class="sn-pg-drawer-title">Cài đặt chương trình</h2>
                <p class="sn-pg-drawer-sub">{{ $program->title }} · Quản lý thông tin &amp; trình độ</p>
            </div>
            <button type="button" class="sn-pg-close-btn" data-pg-close-drawer="settings" aria-label="Đóng">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="9.25" stroke="#313B47" stroke-width="1.8"/>
                    <path d="M9.2 9.2L14.8 14.8M14.8 9.2L9.2 14.8" stroke="#313B47" stroke-width="1.8" stroke-linecap="round"/>
                </svg>
            </button>
        </header>

        <div class="sn-pg-drawer-body">
            <section class="sn-pg-settings-sec">
                <h3>Thông tin chung</h3>
                <form method="post" action="{{ route('admin.programs.update', $program->id) }}" class="sn-pg-stack">
                    @csrf
                    <div class="sn-pg-field">
                        <label for="snPgSetTitle" class="sn-pg-label">Tên chương trình *</label>
                        <input id="snPgSetTitle" name="title" type="text" required minlength="3" maxlength="255" value="{{ $program->title }}" class="sn-pg-input" @disabled($isArchived)>
                    </div>
                    <div class="sn-pg-field sn-pg-field--textarea">
                        <label for="snPgSetDesc" class="sn-pg-label">Mô tả</label>
                        <textarea id="snPgSetDesc" name="description" rows="3" class="sn-pg-textarea" @disabled($isArchived)>{{ $program->description }}</textarea>
                    </div>
                    @unless ($isArchived)
                        <div class="sn-pg-inline-end">
                            <button type="submit" class="sn-pg-btn sn-pg-btn--orange sn-pg-btn--sm">Lưu thông tin</button>
                        </div>
                    @endunless
                </form>
            </section>

            <section class="sn-pg-settings-sec">
                <div class="sn-pg-list-head">
                    <h3>Trình độ ({{ count($levelsData) }})</h3>
                </div>
                <div class="sn-pg-stack-sm">
                    @foreach ($levelsData as $lv)
                        <div class="sn-pg-mini-row">
                            <div class="sn-pg-mini-row-info">
                                <strong>{{ $lv['title'] }}</strong>
                                <small>{{ $lv['sessions_count'] }} buổi học</small>
                            </div>
                            @unless ($isArchived)
                                <div class="sn-pg-mini-row-actions">
                                    @if (count($levelsData) > 1)
                                        <form method="post" action="{{ route('admin.programs.levels.destroy', [$program->id, $lv['id']]) }}" onsubmit="return confirm('Xóa trình độ này? Tất cả buổi học trong trình độ này cũng sẽ bị xóa.');">
                                            @csrf
                                            <button type="submit" class="sn-pg-sq-btn sn-pg-sq-btn--danger" title="Xóa trình độ">
                                                <i class="fa-regular fa-trash-can"></i>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            @endunless
                        </div>
                    @endforeach
                </div>
                @unless ($isArchived)
                    <form method="post" action="{{ route('admin.programs.levels.save', $program->id) }}" class="sn-pg-inline-add">
                        @csrf
                        <input name="title" type="text" required maxlength="255" placeholder="Thêm trình độ mới (VD: Sơ cấp 2)..." class="sn-pg-input">
                        <button type="submit" class="sn-pg-btn sn-pg-btn--white sn-pg-btn--sm">+ Thêm</button>
                    </form>
                @endunless
            </section>

            <section class="sn-pg-settings-sec">
                <div class="sn-pg-list-head">
                    <h3>Ôn tập kiến thức ({{ $program->knowledgeReviews->count() }})</h3>
                    <a href="{{ route('admin.exercises.index', ['program' => $program->id, 'mode' => 'review']) }}" class="sn-pg-ghost-blue">Mở trang Ôn tập →</a>
                </div>
                @forelse ($program->knowledgeReviews->take(6) as $rev)
                    <div class="sn-pg-mini-row">
                        <div class="sn-pg-mini-row-info">
                            <strong>{{ $rev->title }}</strong>
                            <small>{{ (int) ($rev->questions_count ?? 0) }} câu hỏi</small>
                        </div>
                        <a href="{{ route('admin.programs.reviews.show', [$program->id, $rev->id]) }}" class="sn-pg-sq-btn" title="Mở ôn tập">
                            <i class="fa-solid fa-pen"></i>
                        </a>
                    </div>
                @empty
                    <p class="sn-pg-muted-sm">Chưa có bài ôn tập kiến thức nào.</p>
                @endforelse
            </section>
        </div>

        <footer class="sn-pg-drawer-foot">
            <button type="button" class="sn-pg-btn sn-pg-btn--white" data-pg-close-drawer="settings">Đóng</button>
        </footer>
    </aside>
</div>

{{-- 6. Modal Xác nhận xóa buổi (480px) — Figma #1471:91064 --}}
<div id="snPgDeleteModal" class="sn-pg-modal-overlay" hidden aria-hidden="true">
    <div class="sn-pg-modal-backdrop" data-pg-del-cancel></div>
    <div class="sn-pg-confirm-modal" role="dialog" aria-modal="true" aria-labelledby="snPgDelTitle">
        <div class="sn-pg-confirm-body">
            <h3 id="snPgDelTitle" class="sn-pg-confirm-title">Xóa Buổi?</h3>
            <p id="snPgDelDesc" class="sn-pg-confirm-desc">Tài liệu, bài tập và video record của buổi này sẽ bị xóa. Các buổi sau tự lùi số thứ tự. Không thể hoàn tác.</p>
        </div>
        <div class="sn-pg-confirm-actions">
            <button type="button" class="sn-pg-btn sn-pg-btn--white" data-pg-del-cancel>Hủy</button>
            <button type="button" class="sn-pg-btn sn-pg-btn--danger" id="snPgDelConfirmBtn">Xóa buổi</button>
        </div>
    </div>
</div>

{{-- 7. Modal Xem trước Video (nhấn icon mắt xem video record / tài liệu) --}}
<div id="snPgPreviewModal" class="sn-pg-modal-overlay" hidden aria-hidden="true">
    <div class="sn-pg-modal-backdrop" data-pg-preview-close></div>
    <div class="sn-pg-preview-modal" role="dialog" aria-modal="true" aria-labelledby="snPgPreviewTitle">
        <header class="sn-pg-preview-head">
            <h3 id="snPgPreviewTitle" class="sn-pg-pop-title">Xem trước video</h3>
            <button type="button" class="sn-pg-close-btn" data-pg-preview-close aria-label="Đóng">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="9.25" stroke="#313B47" stroke-width="1.8"/>
                    <path d="M9.2 9.2L14.8 14.8M14.8 9.2L9.2 14.8" stroke="#313B47" stroke-width="1.8" stroke-linecap="round"/>
                </svg>
            </button>
        </header>
        <div id="snPgPreviewBody" class="sn-pg-preview-body"></div>
    </div>
</div>

{{-- 8. Drawer Gắn khoá học (560px) — Figma GK-02..GK-05 (#2627:3703, #2627:5663) --}}
<div id="snPgAttachCoursesOverlay" class="sn-pg-drawer-overlay" hidden aria-hidden="true">
    <div class="sn-pg-backdrop" data-pg-close-drawer="attachCourses"></div>
    <aside class="sn-pg-drawer sn-pg-drawer--560" role="dialog" aria-modal="true" aria-labelledby="snPgAttachCoursesTitle">
        <header class="sn-pg-drawer-head">
            <div class="sn-pg-drawer-head-text">
                <h2 id="snPgAttachCoursesTitle" class="sn-pg-drawer-title">Gắn khoá học · {{ $program->title }}</h2>
            </div>
            <button type="button" class="sn-pg-close-btn" data-pg-close-drawer="attachCourses" aria-label="Đóng">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="9.25" stroke="#313B47" stroke-width="1.8"/>
                    <path d="M9.2 9.2L14.8 14.8M14.8 9.2L9.2 14.8" stroke="#313B47" stroke-width="1.8" stroke-linecap="round"/>
                </svg>
            </button>
        </header>

        <div class="sn-pg-drawer-body sn-pg-attach-body">
            <div class="sn-pg-attach-toolbar">
                <div class="sn-pg-attach-search">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="11.5" cy="11.5" r="8.25" stroke="#313B47" stroke-width="1.8"/>
                        <path d="M20.5 20.5L17.6 17.6" stroke="#313B47" stroke-width="1.8" stroke-linecap="round"/>
                    </svg>
                    <input
                        type="search"
                        id="snPgAttachSearch"
                        class="sn-pg-attach-search-input sn-search-input-bare"
                        placeholder="Tìm tên lớp, mã khóa..."
                        autocomplete="off"
                    >
                </div>
            </div>

            <div id="snPgAttachCoursesList" class="sn-pg-attach-list">
                <p class="sn-pg-muted-sm">Đang tải danh sách khóa học...</p>
            </div>
        </div>

        <footer class="sn-pg-drawer-foot">
            <button type="button" class="sn-pg-btn sn-pg-btn--white" data-pg-close-drawer="attachCourses">Hủy</button>
            <button type="button" id="snPgAttachCoursesSubmit" class="sn-pg-btn sn-pg-btn--orange" disabled>Gắn khóa</button>
        </footer>
    </aside>
</div>

{{-- 9. Drawer Tạo bài thi · Chương trình (560px) — Figma BT-A 02..03a (#2625:2, #2625:387, #2625:636, #2625:885) --}}
<div id="snPgCreateExamOverlay" class="sn-pg-drawer-overlay" hidden aria-hidden="true">
    <div class="sn-pg-backdrop" data-pg-close-drawer="createExam"></div>
    <aside class="sn-pg-drawer sn-pg-drawer--520" role="dialog" aria-modal="true" aria-labelledby="snPgCreateExamTitle">
        <header class="sn-pg-drawer-head">
            <div class="sn-pg-drawer-head-text sn-pg-drawer-head-with-ico">
                <span class="sn-pg-block-ico" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                        <rect x="4" y="3" width="16" height="18" rx="3" stroke="#FF7614" stroke-width="1.8"/>
                        <path d="M8 8.5H16M8 12.5H16M8 16.5H12.5" stroke="#FF7614" stroke-width="1.8" stroke-linecap="round"/>
                    </svg>
                </span>
                <h2 id="snPgCreateExamTitle" class="sn-pg-drawer-title">Tạo bài thi · {{ $program->title }}</h2>
            </div>
            <button type="button" class="sn-pg-close-btn" data-pg-close-drawer="createExam" aria-label="Đóng">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="9.25" stroke="#313B47" stroke-width="1.8"/>
                    <path d="M9.2 9.2L14.8 14.8M14.8 9.2L9.2 14.8" stroke="#313B47" stroke-width="1.8" stroke-linecap="round"/>
                </svg>
            </button>
        </header>

        <form id="snPgCreateExamForm" method="post" action="{{ route('admin.programs.exams.page.store', $program->id) }}" class="sn-pg-drawer-form" novalidate>
            @csrf
            <div class="sn-pg-drawer-body">
                <div class="sn-pg-field">
                    <label for="snPgCeTitle" class="sn-pg-label">Tên bài thi *</label>
                    <input id="snPgCeTitle" name="title" type="text" required maxlength="255" placeholder="VD: Thi cuối kỳ {{ $program->title }}" value="{{ old('title') }}" class="sn-pg-input @error('title') is-error @enderror">
                    <p id="snPgCeErrTitle" class="sn-pg-error-msg" @unless($errors->has('title')) hidden @endunless>{{ $errors->first('title') }}</p>
                </div>

                <div class="sn-pg-field">
                    <label for="snPgCeDuration" class="sn-pg-label">Thời gian làm bài (phút) *</label>
                    <input id="snPgCeDuration" name="duration_minutes" type="number" min="1" max="600" required placeholder="VD: 90" value="{{ old('duration_minutes') }}" class="sn-pg-input @error('duration_minutes') is-error @enderror">
                    <p id="snPgCeErrDuration" class="sn-pg-error-msg" @unless($errors->has('duration_minutes')) hidden @endunless>{{ $errors->first('duration_minutes') }}</p>
                </div>

                <div class="sn-pg-field">
                    <label for="snPgCeClassSearch" class="sn-pg-label">Gắn với lớp <span style="font-weight:500;color:#8092A8;">(tùy chọn — có thể gắn sau)</span></label>
                    <div class="sn-pg-ce-picker" id="snPgCeClassPicker">
                        <div class="sn-pg-ce-picker-wrap" id="snPgCeClassWrap">
                            <input type="text" id="snPgCeClassSearch" class="sn-pg-ce-picker-input sn-search-input-bare" placeholder="Tìm và chọn lớp (chọn được nhiều lớp)" autocomplete="off" aria-expanded="false">
                            <button type="button" id="snPgCeClassToggle" class="sn-pg-ce-picker-toggle" aria-label="Mở danh sách lớp" aria-expanded="false">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                        </div>
                        <div id="snPgCeClassPanel" class="sn-pg-ce-picker-panel" hidden></div>
                        <div id="snPgCeClassChips" class="sn-pg-ce-chips" hidden></div>
                    </div>
                    <div id="snPgCeNoCourseHint" class="sn-pg-info-banner" hidden style="margin-top:8px;justify-content:space-between;align-items:center;gap:10px;">
                        <span>Chương trình chưa có lớp nào. Bạn vẫn có thể soạn câu hỏi trước rồi gắn lớp sau, hoặc gắn khóa học ngay bây giờ.</span>
                        <button type="button" class="sn-pg-ghost-blue" id="snPgCeQuickAttach" style="white-space:nowrap;">Gắn khoá học</button>
                    </div>
                    <p id="snPgCeErrClasses" class="sn-pg-error-msg" @unless($errors->has('schedules')) hidden @endunless>{{ $errors->first('schedules') }}</p>
                </div>

                <div id="snPgCeSchedSection" hidden>
                    <p class="sn-pg-exam-section-label">Lịch thi từng lớp (định dạng 24 giờ)</p>
                    <div id="snPgCeSchedList" class="sn-pg-ce-sched-list"></div>
                </div>

                <div class="sn-pg-ce-rules-box">
                    <p class="sn-pg-exam-section-label">Quy định bài thi</p>
                    <div class="sn-pg-field sn-pg-field--textarea">
                        <label for="snPgCePrepNotes" class="sn-pg-label">Chuẩn bị trước khi bắt đầu</label>
                        <textarea
                            id="snPgCePrepNotes"
                            name="preparation_notes"
                            rows="4"
                            maxlength="2000"
                            class="sn-pg-textarea"
                            placeholder="Mỗi dòng là một quy định ngắn gọn cho học viên..."
                        >{{ old('preparation_notes', $defaultPrepNotes ?? \App\Services\AdminProgramWorkspaceService::DEFAULT_PREPARATION_NOTES) }}</textarea>
                    </div>
                    <div class="sn-pg-field sn-pg-field--textarea">
                        <label for="snPgCeImportantNotes" class="sn-pg-label">Lưu ý quan trọng</label>
                        <textarea
                            id="snPgCeImportantNotes"
                            name="important_notes"
                            rows="2"
                            maxlength="500"
                            class="sn-pg-textarea"
                            placeholder="VD: Thoát toàn màn hình quá 10 giây hệ thống sẽ tự động nộp bài."
                        >{{ old('important_notes', $defaultImportantNotes ?? \App\Services\AdminProgramWorkspaceService::DEFAULT_IMPORTANT_NOTES) }}</textarea>
                    </div>
                </div>

                <datalist id="sn-exam-time-24h-list">
                    @for ($h = 0; $h < 24; $h++)
                        <option value="{{ sprintf('%02d:00', $h) }}"></option>
                        <option value="{{ sprintf('%02d:30', $h) }}"></option>
                    @endfor
                    <option value="23:59"></option>
                </datalist>
            </div>
            <footer class="sn-pg-drawer-foot">
                <button type="button" class="sn-pg-btn sn-pg-btn--white" data-pg-close-drawer="createExam">Hủy</button>
                <button type="submit" id="snPgCeSubmit" class="sn-pg-btn sn-pg-btn--orange" disabled>Tiếp tục soạn câu hỏi</button>
            </footer>
        </form>
    </aside>
</div>
