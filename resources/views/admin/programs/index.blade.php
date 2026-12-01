@extends('layouts.app', ['active' => 'programs'])

@section('title', 'Chương trình')

@push('styles-late')
    <link rel="stylesheet" href="{{ asset('assets/css/admin-programs-figma.css') }}?v=1">
@endpush

@section('content')
<div class="sn-pg-page" id="snProgramIndexPage">
    <section class="sn-pg-card">
        {{-- Header chuẩn Figma #901:120387 --}}
        <header class="sn-pg-head">
            <div class="sn-pg-head-text">
                <h1 class="sn-pg-title">Chương trình</h1>
                <p class="sn-pg-subtitle">Giáo trình mẫu theo trình độ. Soạn một lần, dùng lại cho nhiều khóa học.</p>
            </div>
            <div class="sn-pg-head-actions">
                @if ($stats['archived'] > 0 || $filters['status'] === 'archived')
                    <a
                        href="{{ $filters['status'] === 'archived' ? route('admin.programs.index') : route('admin.programs.index', ['status' => 'archived']) }}"
                        class="sn-pg-btn sn-pg-btn--white sn-pg-btn--sm"
                        title="{{ $filters['status'] === 'archived' ? 'Xem chương trình đang dùng' : 'Xem chương trình đã lưu trữ' }}"
                    >
                        @if ($filters['status'] === 'archived')
                            <span>Đang dùng ({{ $stats['active'] }})</span>
                        @else
                            <span>Đã lưu trữ ({{ $stats['archived'] }})</span>
                        @endif
                    </a>
                @endif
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
                    $updatedLabel = optional($program->updated_at ?: $program->created_at)->format('d/m/Y') ?: '—';
                    $coursePart = $coursesCount > 0 ? "Dùng cho {$coursesCount} khóa" : 'Chưa áp dụng cho khóa nào';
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
                            @if ($program->isArchived())
                                <span class="sn-pg-pill sn-pg-pill--gray">Đã lưu trữ</span>
                            @endif
                        </div>
                        <p class="sn-pg-row-meta">{{ $sessionsCount }} buổi · {{ $coursePart }} · Cập nhật {{ $updatedLabel }}</p>
                    </div>
                    <div class="sn-pg-row-actions">
                        <a href="{{ route('admin.programs.show', $program->id) }}" class="sn-pg-btn sn-pg-btn--white">
                            Mở chương trình
                        </a>
                        <details class="sn-pg-more-drop">
                            <summary class="sn-pg-icon-circle sn-pg-icon-circle--ghost" title="Thao tác khác" aria-label="Thao tác khác">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <circle cx="6" cy="12" r="1.75" fill="#63758D"/>
                                    <circle cx="12" cy="12" r="1.75" fill="#63758D"/>
                                    <circle cx="18" cy="12" r="1.75" fill="#63758D"/>
                                </svg>
                            </summary>
                            <div class="sn-pg-more-menu" role="menu">
                                <form method="post" action="{{ route('admin.programs.copy', $program->id) }}" onsubmit="return confirm('Tạo bản sao chương trình này? Bản mới sẽ có đủ trình độ, buổi học, câu hỏi và bài thi.');">
                                    @csrf
                                    <button type="submit" class="sn-pg-more-item" role="menuitem">
                                        <i class="fa-regular fa-copy"></i>
                                        <span>Sao chép chương trình</span>
                                    </button>
                                </form>
                                @if ($program->isActive())
                                    <form method="post" action="{{ route('admin.programs.archive', $program->id) }}" onsubmit="return confirm('Lưu trữ chương trình này? Sau khi lưu trữ sẽ chỉ xem và không chỉnh sửa được.');">
                                        @csrf
                                        <button type="submit" class="sn-pg-more-item sn-pg-more-item--danger" role="menuitem">
                                            <i class="fa-solid fa-box-archive"></i>
                                            <span>Lưu trữ chương trình</span>
                                        </button>
                                    </form>
                                @endif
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
                    <h2 class="sn-pg-empty-title">
                        {{ $filters['status'] === 'archived' ? 'Không có chương trình đã lưu trữ' : 'Chưa có chương trình nào' }}
                    </h2>
                    <p class="sn-pg-empty-desc">
                        {{ $filters['status'] === 'archived'
                            ? 'Các chương trình bạn lưu trữ sẽ xuất hiện tại đây.'
                            : 'Tạo chương trình đầu tiên để xây dựng lộ trình buổi học, tài liệu và bài tập dùng chung cho nhiều khóa.' }}
                    </p>
                    @if ($filters['status'] !== 'archived')
                        <button type="button" class="sn-pg-btn sn-pg-btn--orange" data-pg-open-create>
                            <span>Thêm chương trình</span>
                            <svg class="sn-pg-ico-24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle cx="12" cy="12" r="9.25" fill="#FFFFFF"/>
                                <path d="M12 8.25V15.75M8.25 12H15.75" stroke="#FF7614" stroke-width="2.1" stroke-linecap="round"/>
                            </svg>
                        </button>
                    @endif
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
<div id="snPgCreateOverlay" class="sn-pg-drawer-overlay" @if (! $errors->any()) hidden aria-hidden="true" @endif>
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

                <div class="sn-pg-field">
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
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/admin-programs-figma.js') }}?v=1"></script>
@endpush
