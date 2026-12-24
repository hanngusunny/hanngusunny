@extends('layouts.app', ['active' => 'programs'])

@section('title', 'Chương trình')

@push('styles-late')
    <link rel="stylesheet" href="{{ asset('assets/css/admin-programs-figma.css') }}?v=13">
@endpush

@section('content')
<div class="sn-pg-page" id="snProgramIndexPage">
    @if (session('success') || session('error'))
        <div
            id="snPgIndexToast"
            class="sn-pg-toast{{ session('error') ? ' is-error' : '' }}"
            role="status"
            aria-live="polite"
        >
            <span class="sn-pg-toast-ico">
                <i class="fa-solid {{ session('error') ? 'fa-circle-exclamation' : 'fa-circle-check' }}"></i>
            </span>
            <span class="sn-pg-toast-msg">{{ session('error') ?: session('success') }}</span>
        </div>
    @endif

    <section class="sn-pg-card">
        {{-- Header chuẩn Figma #901:120387 --}}
        <header class="sn-pg-head">
            <div class="sn-pg-head-text">
                <h1 class="sn-pg-title">Chương trình</h1>
                <p class="sn-pg-subtitle">Giáo trình mẫu theo trình độ. Soạn một lần, dùng lại cho nhiều khóa học.</p>
            </div>
            <div class="sn-pg-head-actions">
                <button type="button" class="sn-pg-btn sn-pg-btn--orange" data-pg-open-create>
                    <span>Thêm chương trình</span>
                    <svg class="sn-pg-ico-24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="12" cy="12" r="9.25" fill="#FFFFFF"/>
                        <path d="M12 8.25V15.75M8.25 12H15.75" stroke="#FF7614" stroke-width="2.1" stroke-linecap="round"/>
                    </svg>
                </button>
            </div>
        </header>

        {{-- Danh sách chương trình (#F4F5F7) --}}
        <div class="sn-pg-list-wrap">
            @forelse ($programs as $program)
                @php
                    $sessionsCount = (int) ($program->sessions_count ?? 0);
                    $coursesCount = (int) ($program->courses_count ?? 0);
                    $examsCount = (int) ($program->assessments_count ?? 0);
                    $isJustCreated = $program->created_at && $program->created_at->diffInMinutes(now()) < 5 && (! $program->updated_at || $program->updated_at->eq($program->created_at));
                    $updatedLabel = $isJustCreated
                        ? 'Vừa tạo'
                        : ('Cập nhật '.(optional($program->updated_at ?: $program->created_at)->format('d/m/Y') ?: '—'));
                    $coursePart = $coursesCount > 0 ? "Dùng cho {$coursesCount} khóa" : 'Chưa dùng cho khóa nào';
                @endphp
                <article class="sn-pg-row">
                    <div class="sn-pg-row-ico" aria-hidden="true">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none">
                            <path d="M12 3.5L3.5 8L12 12.5L20.5 8L12 3.5Z" stroke="#FF7614" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M3.5 12.25L12 16.75L20.5 12.25" stroke="#FF7614" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M3.5 16.5L12 21L20.5 16.5" stroke="#FF7614" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </div>
                    <div class="sn-pg-row-info">
                        <div class="sn-pg-row-title-line">
                            <a href="{{ route('admin.programs.show', $program->id) }}" class="sn-pg-row-title">{{ $program->title }}</a>
                        </div>
                        <p class="sn-pg-row-meta">{{ $sessionsCount }} buổi · {{ $coursePart }} · {{ $updatedLabel }}</p>
                    </div>
                    <div class="sn-pg-row-actions">
                        <a href="{{ route('admin.programs.show', $program->id) }}" class="sn-pg-btn sn-pg-btn--white">
                            Mở chương trình
                        </a>
                        <details class="sn-pg-more-drop">
                            <summary class="sn-pg-more-trigger" aria-label="Thao tác khác cho {{ $program->title }}" title="Thao tác khác">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <circle cx="6" cy="12" r="1.8" fill="#313B47"/>
                                    <circle cx="12" cy="12" r="1.8" fill="#313B47"/>
                                    <circle cx="18" cy="12" r="1.8" fill="#313B47"/>
                                </svg>
                            </summary>
                            <div class="sn-pg-more-menu" role="menu">
                                <button
                                    type="button"
                                    class="sn-pg-more-menu-item"
                                    role="menuitem"
                                    data-pg-open-copy
                                    data-program-id="{{ $program->id }}"
                                    data-program-title="{{ $program->title }}"
                                    data-sessions-count="{{ $sessionsCount }}"
                                    data-exams-count="{{ $examsCount }}"
                                    data-copy-url="{{ route('admin.programs.copy', $program->id) }}"
                                >
                                    Sao chép chương trình
                                </button>
                                <button
                                    type="button"
                                    class="sn-pg-more-menu-item sn-pg-more-menu-item--danger"
                                    role="menuitem"
                                    data-pg-open-delete-program
                                    data-program-id="{{ $program->id }}"
                                    data-program-title="{{ $program->title }}"
                                    data-sessions-count="{{ $sessionsCount }}"
                                    data-courses-count="{{ $coursesCount }}"
                                    data-delete-url="{{ route('admin.programs.destroy', $program->id) }}"
                                >
                                    Xóa chương trình
                                </button>
                            </div>
                        </details>
                    </div>
                </article>
            @empty
                <div class="sn-pg-empty-box">
                    <div class="sn-pg-empty-art" aria-hidden="true">
                        <svg width="100" height="100" viewBox="0 0 100 100" fill="none">
                            <circle cx="50" cy="50" r="46" fill="#E9F0FA"/>
                            <rect x="29" y="23" width="42" height="54" rx="8" fill="#FFFFFF"/>
                            <circle cx="50" cy="46" r="13" fill="#2A7BF6"/>
                            <path d="M45 41L55 51M55 41L45 51" stroke="#FFFFFF" stroke-width="2.6" stroke-linecap="round"/>
                            <rect x="38" y="65" width="24" height="3.5" rx="1.75" fill="#DCE4F0"/>
                        </svg>
                    </div>
                    <h2 class="sn-pg-empty-title">Chưa có chương trình nào</h2>
                    <p class="sn-pg-empty-desc">
                        Tạo chương trình đầu tiên để xây dựng lộ trình buổi học, tài liệu và bài tập dùng chung cho nhiều khóa.
                    </p>
                    <button type="button" class="sn-pg-btn sn-pg-btn--orange" data-pg-open-create>
                        <span>Thêm chương trình</span>
                        <svg class="sn-pg-ico-24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <circle cx="12" cy="12" r="9.25" fill="#FFFFFF"/>
                            <path d="M12 8.25V15.75M8.25 12H15.75" stroke="#FF7614" stroke-width="2.1" stroke-linecap="round"/>
                        </svg>
                    </button>
                </div>
            @endforelse

            {{-- Ghi chú chuẩn Figma #901:120174 --}}
            <div class="sn-pg-info-banner">
                <span>Thay đổi trong chương trình áp dụng cho các khóa đang dùng chương trình đó. Lịch học và giờ bài kiểm tra được đặt riêng ở từng khóa học.</span>
            </div>
        </div>
    </section>
</div>

{{-- Drawer Thêm chương trình (560px) chuẩn Figma #901:120636 & #1026:91860 --}}
<div id="snPgCreateOverlay" class="sn-pg-drawer-overlay" @if ($errors->any()) aria-hidden="false" @else hidden aria-hidden="true" @endif>
    <div class="sn-pg-backdrop" data-pg-close-create></div>
    <aside class="sn-pg-drawer sn-pg-drawer--560" role="dialog" aria-modal="true" aria-labelledby="snPgCreateTitle">
        <header class="sn-pg-drawer-head">
            <div class="sn-pg-drawer-head-text">
                <h2 id="snPgCreateTitle" class="sn-pg-drawer-title">Thêm chương trình</h2>
            </div>
            <button type="button" class="sn-pg-close-btn" data-pg-close-create aria-label="Đóng">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="9.25" stroke="#313B47" stroke-width="1.8"/>
                    <path d="M9.2 9.2L14.8 14.8M14.8 9.2L9.2 14.8" stroke="#313B47" stroke-width="1.8" stroke-linecap="round"/>
                </svg>
            </button>
        </header>

        <form id="snPgCreateForm" class="sn-pg-drawer-form" method="post" action="{{ route('admin.programs.store') }}" novalidate>
            @csrf
            <div class="sn-pg-drawer-body">
                <div class="sn-pg-field">
                    <label for="snPgCreateName" class="sn-pg-label">Tên chương trình *</label>
                    <input
                        id="snPgCreateName"
                        name="title"
                        type="text"
                        required
                        minlength="3"
                        maxlength="255"
                        value="{{ old('title') }}"
                        placeholder="Ví dụ: Chương trình Topik 3-4"
                        class="sn-pg-input @error('title') is-error @enderror"
                    >
                    @error('title')
                        <p class="sn-pg-error-msg">{{ $message }}</p>
                    @enderror
                </div>

                <div class="sn-pg-field sn-pg-field--textarea">
                    <label for="snPgCreateDesc" class="sn-pg-label">Mô tả</label>
                    <textarea
                        id="snPgCreateDesc"
                        name="description"
                        rows="4"
                        placeholder="Đối tượng, mục tiêu của chương trình"
                        class="sn-pg-textarea @error('description') is-error @enderror"
                    >{{ old('description') }}</textarea>
                    @error('description')
                        <p class="sn-pg-error-msg">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <footer class="sn-pg-drawer-foot">
                <button type="button" class="sn-pg-btn sn-pg-btn--white" data-pg-close-create>Hủy</button>
                <button type="submit" id="snPgCreateSubmit" class="sn-pg-btn sn-pg-btn--orange">Tạo chương trình</button>
            </footer>
        </form>
    </aside>
</div>

{{-- Modal Sao chép chương trình — Figma #2652:21700 --}}
<div id="snPgCopyModal" class="sn-pg-modal-overlay" hidden aria-hidden="true">
    <div class="sn-pg-modal-backdrop" data-pg-copy-close></div>
    <div class="sn-pg-confirm-modal sn-pg-copy-modal" role="dialog" aria-modal="true" aria-labelledby="snPgCopyTitle">
        <form id="snPgCopyForm" method="post" action="" novalidate>
            @csrf
            <div class="sn-pg-confirm-body sn-pg-copy-body">
                <h3 id="snPgCopyTitle" class="sn-pg-confirm-title">Sao chép chương trình</h3>

                <div class="sn-pg-field">
                    <label for="snPgCopyName" class="sn-pg-label">Tên chương trình mới *</label>
                    <input
                        id="snPgCopyName"
                        name="title"
                        type="text"
                        required
                        minlength="3"
                        maxlength="255"
                        class="sn-pg-input"
                        placeholder="Nhập tên bản sao..."
                    >
                    <p id="snPgCopyErr" class="sn-pg-error-msg" hidden></p>
                </div>

                <div class="sn-pg-copy-checks">
                    <input type="hidden" name="include_sessions" value="0">
                    <label class="sn-pg-copy-check-row">
                        <input type="checkbox" id="snPgCopySessions" name="include_sessions" value="1" checked>
                        <span id="snPgCopySessionsLabel">Buổi học, tài liệu và bài tập (0 buổi)</span>
                    </label>

                    <input type="hidden" name="include_exams" value="0">
                    <label class="sn-pg-copy-check-row">
                        <input type="checkbox" id="snPgCopyExams" name="include_exams" value="1" checked>
                        <span id="snPgCopyExamsLabel">Bài thi (0 bài thi · không gồm lớp và giờ thi)</span>
                    </label>
                </div>

                <p class="sn-pg-copy-note">Bản sao chưa gắn khóa học nào.</p>
            </div>

            <div class="sn-pg-confirm-actions">
                <button type="button" class="sn-pg-btn sn-pg-btn--white" data-pg-copy-close>Hủy</button>
                <button type="submit" id="snPgCopySubmit" class="sn-pg-btn sn-pg-btn--orange">Sao chép</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Xác nhận xóa chương trình (chưa gắn khóa) — Figma #2652:21946 --}}
<div id="snPgDeleteProgramModal" class="sn-pg-modal-overlay" hidden aria-hidden="true">
    <div class="sn-pg-modal-backdrop" data-pg-delprog-close></div>
    <div class="sn-pg-confirm-modal" role="dialog" aria-modal="true" aria-labelledby="snPgDelProgTitle">
        <form id="snPgDelProgForm" method="post" action="">
            @csrf
            <div class="sn-pg-confirm-body">
                <h3 id="snPgDelProgTitle" class="sn-pg-confirm-title">Xóa chương trình?</h3>
                <p id="snPgDelProgDesc" class="sn-pg-confirm-desc"></p>
            </div>
            <div class="sn-pg-confirm-actions">
                <button type="button" class="sn-pg-btn sn-pg-btn--white" data-pg-delprog-close>Hủy</button>
                <button type="submit" class="sn-pg-btn sn-pg-btn--danger">Xóa chương trình</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Không thể xóa chương trình (đang dùng cho khóa) — Figma #2652:22104 --}}
<div id="snPgDeleteBlockedModal" class="sn-pg-modal-overlay" hidden aria-hidden="true">
    <div class="sn-pg-modal-backdrop" data-pg-delblk-close></div>
    <div class="sn-pg-confirm-modal" role="dialog" aria-modal="true" aria-labelledby="snPgDelBlkTitle">
        <div class="sn-pg-confirm-body">
            <h3 id="snPgDelBlkTitle" class="sn-pg-confirm-title">Không thể xóa</h3>
            <p id="snPgDelBlkDesc" class="sn-pg-confirm-desc"></p>
        </div>
        <div class="sn-pg-confirm-actions">
            <button type="button" class="sn-pg-btn sn-pg-btn--orange" data-pg-delblk-close>Đã hiểu</button>
        </div>
    </div>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/admin-programs-figma.js') }}?v=15"></script>
@endpush
