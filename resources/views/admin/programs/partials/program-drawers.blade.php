{{-- =======================================================================
     BỘ DRAWER, POPOVER & MODAL CHUẨN FIGMA CHO MÀN CHI TIẾT CHƯƠNG TRÌNH
     ======================================================================= --}}

{{-- 1. Drawer Thêm buổi học (560px) — Figma #1035:27033 & #1035:27380 --}}
<div id="snPgAddSessionOverlay" class="sn-pg-drawer-overlay" hidden aria-hidden="true">
    <div class="sn-pg-backdrop" data-pg-close-drawer="addSession"></div>
    <aside class="sn-pg-drawer sn-pg-drawer--560" role="dialog" aria-modal="true" aria-labelledby="snPgAddSessionTitle">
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

                <div class="sn-pg-field">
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
                <span>Số thứ tự 1.1, 1.2… (Từ vựng) và 2.1, 2.2… (Ngữ pháp) được tạo tự động theo thứ tự trong danh sách. Kéo để đổi thứ tự.</span>
            </div>

            <div class="sn-pg-seg-tabs" role="tablist" aria-label="Nhóm video trước buổi">
                <button type="button" class="sn-pg-seg-tab is-active" role="tab" aria-selected="true" data-pg-video-cat="vocab">Từ vựng</button>
                <button type="button" class="sn-pg-seg-tab" role="tab" aria-selected="false" data-pg-video-cat="grammar">Ngữ pháp</button>
            </div>

            <div class="sn-pg-dropzone" id="snPgVideoDropzone">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M12 15V4M12 4L7.5 8.5M12 4L16.5 8.5M4 17V18.5C4 19.33 4.67 20 5.5 20H18.5C19.33 20 20 19.33 20 18.5V17" stroke="#313B47" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <p class="sn-pg-dropzone-title">Kéo thả nhiều video vào đây</p>
                <p class="sn-pg-dropzone-sub">MP4, MOV, WEBM · tối đa 200 MB mỗi tệp · chọn được nhiều tệp cùng lúc</p>
                <div class="sn-pg-dropzone-actions">
                    <input type="file" id="snPgVideoFileInput" accept="video/mp4,video/webm,video/quicktime,.m4v,.ogg" multiple hidden>
                    <button type="button" class="sn-pg-btn sn-pg-btn--blue" id="snPgVideoPickFile">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M12 15V4M12 4L7.5 8.5M12 4L16.5 8.5M4 17V18.5C4 19.33 4.67 20 5.5 20H18.5C19.33 20 20 19.33 20 18.5V17" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                        <span>Chọn video từ máy</span>
                    </button>
                    <button type="button" class="sn-pg-btn sn-pg-btn--white" id="snPgVideoOpenLinkPop">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M10 13a5 5 0 007.54.54l2-2a5 5 0 00-7.07-7.07l-1.15 1.15M14 11a5 5 0 00-7.54-.54l-2 2a5 5 0 007.07 7.07l1.15-1.15" stroke="#0D99FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                        <span>Dán liên kết</span>
                    </button>
                </div>
            </div>

            <div class="sn-pg-list-head">
                <strong>Danh sách video</strong>
                <span id="snPgVideoCountLabel">0 video</span>
            </div>

            <div id="snPgVideoListContainer" class="sn-pg-video-list"></div>
        </div>

        <footer class="sn-pg-drawer-foot">
            <button type="button" class="sn-pg-btn sn-pg-btn--white" data-pg-close-drawer="video">Hủy</button>
            <button type="button" id="snPgVideoSaveBtn" class="sn-pg-btn sn-pg-btn--orange" disabled>Lưu video</button>
        </footer>
    </aside>
</div>

{{-- Popover Chèn liên kết video (dùng chung cho Trước buổi & Video record) — Figma #1081:47344..#1081:54997 --}}
<div id="snPgLinkPopoverOverlay" class="sn-pg-modal-overlay" hidden aria-hidden="true">
    <div class="sn-pg-modal-backdrop" data-pg-close-link-pop></div>
    <div class="sn-pg-link-popover" role="dialog" aria-modal="true" aria-labelledby="snPgLinkPopTitle">
        <h3 id="snPgLinkPopTitle" class="sn-pg-pop-title">Chèn liên kết video</h3>
        <div id="snPgLinkPopRows" class="sn-pg-pop-rows"></div>
        <button type="button" class="sn-pg-ghost-blue" id="snPgLinkPopAddRow">+ Thêm liên kết khác</button>
        <div class="sn-pg-pop-actions">
            <button type="button" class="sn-pg-btn sn-pg-btn--white" data-pg-close-link-pop>Hủy</button>
            <button type="button" class="sn-pg-btn sn-pg-btn--orange" id="snPgLinkPopInsertBtn" disabled>Chèn liên kết</button>
        </div>
    </div>
</div>

{{-- 3. Drawer Thêm video record (600px) — Figma #1451:82328..#1451:85593 --}}
<div id="snPgRecordOverlay" class="sn-pg-drawer-overlay" hidden aria-hidden="true">
    <div class="sn-pg-backdrop" data-pg-close-drawer="record"></div>
    <aside class="sn-pg-drawer sn-pg-drawer--600" role="dialog" aria-modal="true" aria-labelledby="snPgRecordDrawerTitle">
        <header class="sn-pg-drawer-head">
            <div class="sn-pg-drawer-head-text">
                <h2 id="snPgRecordDrawerTitle" class="sn-pg-drawer-title">Thêm video record</h2>
                <p id="snPgRecordDrawerSub" class="sn-pg-drawer-sub"></p>
            </div>
            <button type="button" class="sn-pg-close-btn" data-pg-close-drawer="record" aria-label="Đóng">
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
                <span>Mỗi video record gắn với một khóa học. Thời gian buổi lấy theo lịch của khóa; chỉ tải được khi buổi đã kết thúc.</span>
            </div>

            <div class="sn-pg-two-col">
                <div class="sn-pg-float-select">
                    <label for="snPgRecordCourseSelect">Khóa học *</label>
                    <select id="snPgRecordCourseSelect"></select>
                </div>
                <div class="sn-pg-float-select">
                    <label for="snPgRecordSessionSelect">Buổi *</label>
                    <select id="snPgRecordSessionSelect"></select>
                </div>
            </div>

            <div id="snPgRecordScheduleStrip" class="sn-pg-schedule-strip" hidden>
                <span class="sn-pg-schedule-ico" aria-hidden="true"><i class="fa-regular fa-calendar"></i></span>
                <span id="snPgRecordScheduleText" class="sn-pg-schedule-text"></span>
                <span id="snPgRecordSchedulePill" class="sn-pg-pill"></span>
            </div>

            <p id="snPgRecordBlockedWarn" class="sn-pg-error-msg" hidden></p>

            <div class="sn-pg-dropzone" id="snPgRecordDropzone">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M12 15V4M12 4L7.5 8.5M12 4L16.5 8.5M4 17V18.5C4 19.33 4.67 20 5.5 20H18.5C19.33 20 20 19.33 20 18.5V17" stroke="#313B47" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <p class="sn-pg-dropzone-title">Kéo thả các phần ghi hình vào đây</p>
                <p class="sn-pg-dropzone-sub">MP4, MOV, WEBM · tối đa 200 MB mỗi tệp · chọn được nhiều tệp cùng lúc</p>
                <div class="sn-pg-dropzone-actions">
                    <input type="file" id="snPgRecordFileInput" accept="video/mp4,video/webm,video/quicktime,.m4v,.ogg" multiple hidden>
                    <button type="button" class="sn-pg-btn sn-pg-btn--blue" id="snPgRecordPickFile">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M12 15V4M12 4L7.5 8.5M12 4L16.5 8.5M4 17V18.5C4 19.33 4.67 20 5.5 20H18.5C19.33 20 20 19.33 20 18.5V17" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                        <span>Chọn video từ máy</span>
                    </button>
                    <button type="button" class="sn-pg-btn sn-pg-btn--white" id="snPgRecordOpenLinkPop">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M10 13a5 5 0 007.54.54l2-2a5 5 0 00-7.07-7.07l-1.15 1.15M14 11a5 5 0 00-7.54-.54l-2 2a5 5 0 007.07 7.07l1.15-1.15" stroke="#0D99FF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                        <span>Dán liên kết</span>
                    </button>
                </div>
            </div>

            <div class="sn-pg-list-head">
                <strong>Danh sách video</strong>
                <span id="snPgRecordCountLabel">0 video</span>
            </div>

            <div id="snPgRecordListContainer" class="sn-pg-video-list"></div>
        </div>

        <footer class="sn-pg-drawer-foot">
            <button type="button" class="sn-pg-btn sn-pg-btn--white" data-pg-close-drawer="record">Hủy</button>
            <button type="button" id="snPgRecordSaveBtn" class="sn-pg-btn sn-pg-btn--orange" disabled>Lưu video</button>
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
                <p class="sn-pg-drawer-sub">{{ $program->title }} · Quản lý thông tin, trình độ &amp; đồng bộ khóa học</p>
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
                    <div class="sn-pg-field">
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

            <section class="sn-pg-settings-sec">
                <h3>Đồng bộ &amp; Lưu trữ</h3>
                <div class="sn-pg-settings-actions">
                    @unless ($isArchived)
                        <form method="post" action="{{ route('admin.programs.refresh', $program->id) }}" onsubmit="return confirm('Đồng bộ lại cấu trúc buổi học xuống toàn bộ khóa đang dùng chương trình này?');">
                            @csrf
                            <button type="submit" class="sn-pg-btn sn-pg-btn--white sn-pg-btn--sm">
                                <i class="fa-solid fa-arrows-rotate"></i> Đồng bộ lại khóa học
                            </button>
                        </form>
                    @endunless
                    <form method="post" action="{{ route('admin.programs.copy', $program->id) }}" onsubmit="return confirm('Tạo bản sao toàn bộ chương trình này?');">
                        @csrf
                        <button type="submit" class="sn-pg-btn sn-pg-btn--white sn-pg-btn--sm">
                            <i class="fa-regular fa-copy"></i> Nhân bản chương trình
                        </button>
                    </form>
                    @unless ($isArchived)
                        <form method="post" action="{{ route('admin.programs.archive', $program->id) }}" onsubmit="return confirm('Lưu trữ chương trình này? Sau khi lưu trữ sẽ chỉ xem và không chỉnh sửa được.');">
                            @csrf
                            <button type="submit" class="sn-pg-btn sn-pg-btn--danger sn-pg-btn--sm">
                                <i class="fa-solid fa-box-archive"></i> Lưu trữ
                            </button>
                        </form>
                    @endunless
                </div>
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
