@extends('layouts.app', ['active' => !empty($scheduleMode) ? 'schedule' : 'courses'])

@section('title', !empty($scheduleMode) ? 'Quản lý lịch dạy' : 'Khóa học')

@push('styles-late')
    <link rel="stylesheet" href="{{ asset('assets/css/admin-courses-figma.css') }}?v={{ @filemtime(public_path('assets/css/admin-courses-figma.css')) }}">
@endpush

@php
    $statusOptions = [
        '' => 'Tất cả trạng thái',
        'upcoming' => 'Sắp khai giảng',
        'learning' => 'Đang học',
        'ended' => 'Đã kết thúc',
        'cancelled' => 'Đã hủy',
        'hidden' => 'Đã ẩn',
    ];
    $currentStatus = array_key_exists($filters['status'], $statusOptions) ? $filters['status'] : '';
    $currentProgram = $programFilters->firstWhere('id', (int) $filters['program_id']);
    $baseQuery = array_filter([
        'q' => $filters['search'] ?: null,
        'status' => $currentStatus ?: null,
        'program_id' => $filters['program_id'] ?: null,
        'view' => !empty($scheduleMode) ? 'schedule' : null,
    ]);
    $hasFilter = $filters['search'] !== '' || $currentStatus !== '' || (int) $filters['program_id'] > 0;
@endphp

@section('content')
<div class="ac-page" id="acIndexPage">
    <div class="ac-card">
        <div class="ac-header">
            <div class="ac-header-copy">
                <h1 class="ac-title">{{ !empty($scheduleMode) ? 'Quản lý lịch dạy' : 'Khóa học' }}</h1>
                <p class="ac-subtitle">Lớp học thực tế: học sinh, giáo viên, lịch học và chương trình áp dụng.</p>
            </div>
            @if (empty($scheduleMode))
                <button type="button" class="ac-btn ac-btn-primary ac-btn--lg" data-ac-open-drawer="acCreateDrawer">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                    Tạo khóa học
                </button>
            @endif
        </div>

        <form class="ac-toolbar" method="get" action="{{ route('admin.courses.index') }}" id="acFilterForm">
            @if (!empty($scheduleMode))
                <input type="hidden" name="view" value="schedule">
            @endif
            <input type="hidden" name="program_id" value="{{ (int) $filters['program_id'] ?: '' }}">
            <input type="hidden" name="status" value="{{ $currentStatus }}">
            <label class="ac-search-box">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <input type="search" name="q" class="ac-search-input" value="{{ $filters['search'] }}" placeholder="Tìm tên lớp, mã khóa, giáo viên…" autocomplete="off">
                @if ($filters['search'] !== '')
                    <a class="ac-search-clear" href="{{ route('admin.courses.index', array_diff_key($baseQuery, ['q' => 1])) }}" aria-label="Xóa tìm kiếm">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 6 6 18M6 6l12 12"/></svg>
                    </a>
                @endif
            </label>

            <div class="ac-dd" data-ac-dd>
                <button type="button" class="ac-dd-btn" data-ac-dd-btn>
                    <span class="ac-dd-copy"><small>Chương trình</small><strong>{{ $currentProgram?->title ?? 'Tất cả chương trình' }}</strong></span>
                    <svg class="ac-dd-chev" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="m6 9 6 6 6-6"/></svg>
                </button>
                <div class="ac-dd-menu" hidden>
                    <a class="ac-dd-opt {{ !$currentProgram ? 'is-selected' : '' }}" href="{{ route('admin.courses.index', array_diff_key($baseQuery, ['program_id' => 1])) }}">Tất cả chương trình</a>
                    @foreach ($programFilters as $pf)
                        <a class="ac-dd-opt {{ $currentProgram && (int) $currentProgram->id === (int) $pf->id ? 'is-selected' : '' }}" href="{{ route('admin.courses.index', array_merge($baseQuery, ['program_id' => $pf->id])) }}">{{ $pf->title }}</a>
                    @endforeach
                </div>
            </div>

            <div class="ac-dd" data-ac-dd>
                <button type="button" class="ac-dd-btn" data-ac-dd-btn>
                    <span class="ac-dd-copy"><small>Trạng thái</small><strong>{{ $statusOptions[$currentStatus] }}</strong></span>
                    <svg class="ac-dd-chev" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="m6 9 6 6 6-6"/></svg>
                </button>
                <div class="ac-dd-menu" hidden>
                    @foreach ($statusOptions as $key => $label)
                        <a class="ac-dd-opt {{ $currentStatus === $key ? 'is-selected' : '' }}" href="{{ route('admin.courses.index', array_filter(array_merge($baseQuery, ['status' => $key ?: null]))) }}">{{ $label }}</a>
                    @endforeach
                </div>
            </div>
        </form>

        @if ($courses->isEmpty())
            <div class="ac-empty">
                <span class="ac-empty-ico">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                </span>
                <strong>Không tìm thấy khóa học</strong>
                @if ($filters['search'] !== '')
                    <p>Không có khóa học nào khớp "{{ $filters['search'] }}". Thử tìm theo tên lớp, mã khóa hoặc giáo viên.</p>
                @elseif ($hasFilter)
                    <p>Không có khóa học nào khớp bộ lọc đã chọn.</p>
                @else
                    <p>Chưa có khóa học nào. Bấm "Tạo khóa học" để bắt đầu.</p>
                @endif
            </div>
        @else
            <div class="ac-table-wrap">
                <table class="ac-table">
                    <thead>
                        <tr>
                            <th>Khóa học</th>
                            <th>Chương trình</th>
                            <th>Giáo viên</th>
                            <th>Lịch học</th>
                            <th>Học sinh</th>
                            <th>Trạng thái</th>
                            <th style="text-align:right">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($courses as $course)
                            @php
                                $code = $course->publicCode();
                                $showUrl = route('admin.courses.show', ['id' => $course->id, 'tab' => !empty($scheduleMode) && $course->isActive() && $course->program_id ? 'schedule' : 'info']);
                                $days = $course->weekly_schedule_days ? $scheduleService->formatWeekdayLabels($scheduleService->decodeWeekdays($course->weekly_schedule_days)) : '';
                                $st = $course->default_start_time ? substr((string) $course->default_start_time, 0, 5) : '';
                                $et = $course->default_end_time ? substr((string) $course->default_end_time, 0, 5) : '';
                            @endphp
                            <tr>
                                <td>
                                    <div class="ac-cell-primary">
                                        <a href="{{ $showUrl }}" class="ac-course-link">{{ $course->title }}</a>
                                        <span class="ac-cell-code">{{ $code }}</span>
                                    </div>
                                </td>
                                <td>{{ $course->program?->title ?: '—' }}</td>
                                <td>{{ $course->teacher?->name ?: '—' }}</td>
                                <td style="white-space:nowrap">{{ $days !== '' ? $days.($st ? ' · '.$st.'–'.$et : '') : '—' }}</td>
                                <td>{{ (int) $course->active_members_count }}</td>
                                <td><span class="ac-pill ac-pill--{{ $course->lifecycleTone() }}">{{ $course->lifecycleLabel() }}</span></td>
                                <td>
                                    <div class="ac-row-actions">
                                        <a href="{{ $showUrl }}" class="ac-icon-btn" title="Sửa lớp" aria-label="Sửa lớp">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.85 2.85 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/></svg>
                                        </a>
                                        @if (!$course->isCancelled())
                                            <button type="button" class="ac-icon-btn" title="{{ $course->isHidden() ? 'Hiển thị lớp' : 'Ẩn lớp' }}"
                                                data-ac-modal-open="{{ $course->isHidden() ? 'acShowModal' : 'acHideModal' }}"
                                                data-action="{{ route('admin.courses.visibility.toggle', $course->id) }}"
                                                data-code="{{ $code }}"
                                                data-members="{{ (int) $course->active_members_count }}"
                                                data-teacher="{{ $course->teacher?->name ?: '—' }}">
                                                @if ($course->isHidden())
                                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M9.9 4.2A10 10 0 0 1 12 4c7 0 10 8 10 8a17 17 0 0 1-2.2 3.3M6.6 6.6C3.7 8.6 2 12 2 12s3 8 10 8a9.8 9.8 0 0 0 5.4-1.6M2 2l20 20M14.1 14.1a3 3 0 0 1-4.2-4.2"/></svg>
                                                @else
                                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 12s3-8 10-8 10 8 10 8-3 8-10 8-10-8-10-8Z"/><circle cx="12" cy="12" r="3"/></svg>
                                                @endif
                                            </button>
                                        @endif
                                        <button type="button" class="ac-icon-btn ac-icon-btn--danger" title="Xóa lớp"
                                            data-ac-modal-open="{{ $course->canBeDeleted() ? 'acDeleteModal' : 'acCannotDeleteModal' }}"
                                            data-action="{{ route('admin.courses.destroy', $course->id) }}"
                                            data-code="{{ $code }}"
                                            data-members="{{ (int) $course->active_members_count }}"
                                            data-members-url="{{ route('admin.courses.show', ['id' => $course->id, 'tab' => 'members']) }}">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/></svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($courses->hasPages())
                <div class="os-pager">{{ $courses->onEachSide(1)->links('pagination.office') }}</div>
            @endif
        @endif

        <p class="ac-foot-note">Ẩn lớp: học viên và giáo viên không thấy lớp, dữ liệu giữ nguyên, hiện lại bất cứ lúc nào · Chỉ xóa được lớp chưa có học viên.</p>
    </div>
</div>

{{-- Drawer Tạo khóa học --}}
@if (empty($scheduleMode))
<div class="ac-drawer-overlay" id="acCreateDrawer" hidden @if ($errors->any()) data-ac-autopen @endif>
    <div class="ac-backdrop" data-ac-close></div>
    <form class="ac-drawer" method="post" action="{{ route('admin.courses.store') }}" id="acCreateForm" novalidate>
        @csrf
        <div class="ac-drawer-head">
            <h2>Tạo khóa học</h2>
            <button type="button" class="ac-close-circle" data-ac-close aria-label="Đóng">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="ac-drawer-body">
            @include('admin.courses.partials.ac-course-form', ['course' => null, 'readonly' => false, 'lockProgram' => false])
        </div>
        <div class="ac-drawer-foot">
            <button type="button" class="ac-btn ac-btn-outline" data-ac-close>Hủy</button>
            <button type="submit" class="ac-btn ac-btn-primary">Tạo khóa học</button>
        </div>
    </form>
</div>
@endif

{{-- A06 Ẩn lớp --}}
<div class="ac-overlay" id="acHideModal" hidden>
    <div class="ac-backdrop" data-ac-close></div>
    <form class="ac-modal" method="post" data-ac-form>
        @csrf
        <h3 class="ac-modal-title">Ẩn lớp <span data-fill="code"></span>?</h3>
        <p class="ac-modal-desc">Lớp sẽ ẩn với <span data-fill="members"></span> học viên và giáo viên <span data-fill="teacher"></span>. Dữ liệu lịch học, bài thi và kết quả giữ nguyên, có thể hiển thị lại bất cứ lúc nào.</p>
        <div class="ac-modal-actions">
            <button type="button" class="ac-btn ac-btn-outline" data-ac-close>Hủy</button>
            <button type="submit" class="ac-btn ac-btn-primary">Ẩn lớp</button>
        </div>
    </form>
</div>

{{-- A08 Hiển thị lớp --}}
<div class="ac-overlay" id="acShowModal" hidden>
    <div class="ac-backdrop" data-ac-close></div>
    <form class="ac-modal" method="post" data-ac-form>
        @csrf
        <h3 class="ac-modal-title">Hiển thị lớp <span data-fill="code"></span>?</h3>
        <p class="ac-modal-desc">Học viên và giáo viên <span data-fill="teacher"></span> sẽ thấy lại lớp này cùng toàn bộ dữ liệu đã lưu.</p>
        <div class="ac-modal-actions">
            <button type="button" class="ac-btn ac-btn-outline" data-ac-close>Hủy</button>
            <button type="submit" class="ac-btn ac-btn-primary">Hiển thị</button>
        </div>
    </form>
</div>

{{-- A09 Xóa lớp --}}
<div class="ac-overlay" id="acDeleteModal" hidden>
    <div class="ac-backdrop" data-ac-close></div>
    <form class="ac-modal" method="post" data-ac-form>
        @csrf
        <h3 class="ac-modal-title">Xóa lớp <span data-fill="code"></span>?</h3>
        <p class="ac-modal-desc">Lớp chưa có học viên. Sau khi xóa, lịch học, bài thi đã đặt lịch và phòng học online của lớp bị xóa vĩnh viễn, không khôi phục được.</p>
        <div class="ac-modal-actions">
            <button type="button" class="ac-btn ac-btn-outline" data-ac-close>Hủy</button>
            <button type="submit" class="ac-btn ac-btn-danger">Xóa lớp</button>
        </div>
    </form>
</div>

{{-- A10 Không thể xóa --}}
<div class="ac-overlay" id="acCannotDeleteModal" hidden>
    <div class="ac-backdrop" data-ac-close></div>
    <div class="ac-modal">
        <h3 class="ac-modal-title">Không thể xóa lớp <span data-fill="code"></span></h3>
        <p class="ac-modal-desc">Lớp đang có <span data-fill="members"></span> học viên. Hãy chuyển học viên sang lớp khác trước khi xóa, hoặc ẩn lớp nếu chỉ muốn ngừng hiển thị.</p>
        <div class="ac-modal-actions">
            <button type="button" class="ac-btn ac-btn-outline" data-ac-close>Đóng</button>
            <a href="#" class="ac-btn ac-btn-primary" data-fill-href="members-url">Xem học sinh</a>
        </div>
    </div>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/admin-courses-figma.js') }}?v={{ @filemtime(public_path('assets/js/admin-courses-figma.js')) }}"></script>
@endpush
