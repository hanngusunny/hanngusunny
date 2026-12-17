@extends('layouts.app', ['active' => 'courses'])

@section('title', $course->title)

@push('styles-late')
    <link rel="stylesheet" href="{{ asset('assets/css/admin-courses-figma.css') }}?v={{ @filemtime(public_path('assets/css/admin-courses-figma.css')) }}">
@endpush

@php
    $code = $course->publicCode();
    $lockProgram = (int) ($courseStats['learned_count'] ?? 0) > 0 && $course->program_id;
    $tabs = [['info', 'Thông tin chung']];
    if ($course->isActive()) {
        if ($course->program_id) {
            $tabs[] = ['schedule', 'Lịch học'];
            $tabs[] = ['exams', 'Thi'];
        }
        $tabs[] = ['members', 'Học sinh'];
    }
@endphp

@section('content')
<div class="ac-page" id="acWorkspace" data-tab="{{ $tab }}">
    <div class="ac-card">
        <div class="ac-detail-head">
            <div class="ac-detail-title-row">
                <a href="{{ route('admin.courses.index') }}" class="ac-back-btn" title="Về danh sách khóa học" aria-label="Về danh sách khóa học">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
                </a>
                <div class="ac-header-copy">
                    <h1 class="ac-title">{{ $course->title }}</h1>
                    <p class="ac-subtitle">{{ $code }} · {{ $course->program?->title ?: 'Chưa gắn chương trình' }} · {{ $course->teacher?->name ?: '—' }}</p>
                </div>
                <span class="ac-pill ac-pill--{{ $course->lifecycleTone() }}">{{ $course->lifecycleLabel() }}</span>
            </div>
        </div>

        <nav class="ac-tabs-bar" aria-label="Khóa học">
            @foreach ($tabs as [$key, $label])
                <a href="{{ route('admin.courses.show', ['id' => $course->id, 'tab' => $key]) }}" class="ac-tab-item {{ $tab === $key ? 'is-active' : '' }}">{{ $label }}</a>
            @endforeach
        </nav>

        @if ($tab === 'info')
            <form method="post" action="{{ route('admin.courses.update', $course->id) }}" class="ac-info-card is-readonly" id="acInfoForm" novalidate data-ac-start-edit="{{ $errors->any() ? '1' : '0' }}">
                @csrf
                <div class="ac-info-head">
                    <div class="ac-info-head-left">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#FF7614" stroke-width="2" stroke-linecap="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V3H6.5A2.5 2.5 0 0 0 4 5.5v14Z"/><path d="M4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5"/></svg>
                        <h2>Thông tin khóa học</h2>
                    </div>
                    @unless ($course->isCancelled())
                        <button type="button" class="ac-icon-btn" id="acInfoEditBtn" title="Sửa" aria-label="Sửa thông tin">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.85 2.85 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/></svg>
                        </button>
                    @endunless
                </div>

                @include('admin.courses.partials.ac-course-form', ['course' => $course, 'readonly' => true, 'lockProgram' => $lockProgram])

                <div class="ac-form-actions" data-ac-edit-only hidden>
                    @if ($course->hasNoMembers())
                        <button type="button" class="ac-btn ac-btn-ghost" data-ac-modal-open="acCourseDeleteModal" style="margin-right:auto">Xóa khóa</button>
                    @else
                        <button type="button" class="ac-btn ac-btn-ghost" data-ac-modal-open="acCourseCancelModal" style="margin-right:auto">Hủy khóa</button>
                    @endif
                    <button type="button" class="ac-btn ac-btn-outline" id="acInfoCancelBtn">Hủy</button>
                    <button type="submit" class="ac-btn ac-btn-primary">Lưu thay đổi</button>
                </div>
            </form>
            @if ($course->isCancelled())
                <form method="post" action="{{ route('admin.courses.destroy', $course->id) }}" onsubmit="return confirm('Xóa vĩnh viễn khóa học đã hủy?');">
                    @csrf
                    <button type="submit" class="ac-btn ac-btn-danger ac-btn--sm">Xóa khóa</button>
                </form>
            @endif
        @elseif ($tab === 'members')
            @include('admin.courses.partials.members')
        @elseif ($tab === 'schedule' || $tab === 'exams')
            @include('admin.courses.partials.schedule')
        @elseif ($tab === 'evaluations')
            @include('admin.courses.partials.evaluations')
        @elseif ($tab === 'practice')
            @include('admin.courses.partials.practice')
        @elseif ($tab === 'assessments')
            @include('admin.courses.partials.assessment-results')
        @elseif ($tab === 'leave-requests')
            @include('admin.courses.partials.leave-requests')
        @elseif ($tab === 'homework')
            @include('admin.courses.partials.homework')
        @endif
    </div>
</div>

@if ($tab === 'info' && ! $course->isCancelled())
    {{-- E09 --}}
    <div class="ac-overlay" id="acDiscardModal" hidden>
        <div class="ac-backdrop" data-ac-close></div>
        <div class="ac-modal">
            <h3 class="ac-modal-title">Hủy các thay đổi?</h3>
            <p class="ac-modal-desc">Những thay đổi bạn vừa nhập sẽ không được lưu.</p>
            <div class="ac-modal-actions">
                <button type="button" class="ac-btn ac-btn-outline" data-ac-close>Tiếp tục sửa</button>
                <button type="button" class="ac-btn ac-btn-danger" id="acDiscardConfirm">Hủy thay đổi</button>
            </div>
        </div>
    </div>
    <div class="ac-overlay" id="acCourseCancelModal" hidden>
        <div class="ac-backdrop" data-ac-close></div>
        <form class="ac-modal" method="post" action="{{ route('admin.courses.cancel', $course->id) }}">
            @csrf
            <h3 class="ac-modal-title">Hủy khóa {{ $code }}?</h3>
            <p class="ac-modal-desc">Học viên sẽ được gỡ khỏi khóa và có thể tham gia khóa khác. Dữ liệu học tập vẫn được lưu.</p>
            <div class="ac-modal-actions">
                <button type="button" class="ac-btn ac-btn-outline" data-ac-close>Quay lại</button>
                <button type="submit" class="ac-btn ac-btn-danger">Hủy khóa</button>
            </div>
        </form>
    </div>
    @if ($course->hasNoMembers())
        <div class="ac-overlay" id="acCourseDeleteModal" hidden>
            <div class="ac-backdrop" data-ac-close></div>
            <form class="ac-modal" method="post" action="{{ route('admin.courses.destroy', $course->id) }}">
                @csrf
                <h3 class="ac-modal-title">Xóa lớp {{ $code }}?</h3>
                <p class="ac-modal-desc">Lớp chưa có học viên. Sau khi xóa, lịch học, bài thi đã đặt lịch và phòng học online của lớp bị xóa vĩnh viễn, không khôi phục được.</p>
                <div class="ac-modal-actions">
                    <button type="button" class="ac-btn ac-btn-outline" data-ac-close>Hủy</button>
                    <button type="submit" class="ac-btn ac-btn-danger">Xóa lớp</button>
                </div>
            </form>
        </div>
    @endif
@endif

{{-- Modal xác nhận dùng chung (B07, B13, B18) --}}
<div class="ac-overlay" id="acConfirmModal" hidden>
    <div class="ac-backdrop" data-ac-close></div>
    <div class="ac-modal">
        <h3 class="ac-modal-title" data-confirm-title></h3>
        <div class="ac-modal-desc" data-confirm-body></div>
        <div class="ac-modal-actions">
            <button type="button" class="ac-btn ac-btn-outline" data-ac-close>Quay lại</button>
            <button type="button" class="ac-btn ac-btn-primary" data-confirm-ok>Xác nhận</button>
        </div>
    </div>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/admin-courses-figma.js') }}?v={{ @filemtime(public_path('assets/js/admin-courses-figma.js')) }}"></script>
@if ($tab === 'exams')
<script>
    (() => {
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const post = (url, body) => fetch(url, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body,
        }).then((res) => res.json().then((data) => ({ res, data })));
        const toast = (ok, msg) => window.TemplateUI?.toast?.(ok ? 'success' : 'error', msg);

        document.addEventListener('change', (event) => {
            const examToggle = event.target.closest('.js-course-exam-toggle');
            if (examToggle) {
                const container = examToggle.closest('.js-course-exam-selector');
                if (!container?.dataset.examSelectionUrl) return;
                const body = new URLSearchParams({ _token: csrf });
                container.querySelectorAll('.js-course-exam-toggle:checked').forEach((cb) => body.append('selected_exam_ids[]', cb.value));
                post(container.dataset.examSelectionUrl, body).then(({ res, data }) => toast(res.ok && data.ok !== false, data.message || 'Đã lưu.'));
                return;
            }
            const input = event.target.closest('.js-schedule-autosave input[data-field]');
            if (!input) return;
            const row = input.closest('.js-schedule-autosave');
            const body = new URLSearchParams({ _token: csrf });
            row.querySelectorAll('input[data-field]').forEach((i) => body.set(i.dataset.field, i.value || ''));
            post(row.dataset.autosaveUrl, body).then(({ res, data }) => toast(res.ok && data.ok !== false, data.message || 'Đã lưu.'));
        });

        document.addEventListener('click', (event) => {
            const addBtn = event.target.closest('.js-assessment-slot-add');
            if (addBtn) {
                event.preventDefault();
                const wrap = addBtn.closest('td')?.querySelector('.js-assessment-slots');
                post(addBtn.dataset.url, new URLSearchParams({ _token: csrf })).then(({ res, data }) => {
                    if (res.ok && data.ok !== false && wrap) wrap.insertAdjacentHTML('beforeend', data.html || '');
                    toast(res.ok && data.ok !== false, data.message || '');
                });
                return;
            }
            const delBtn = event.target.closest('.js-assessment-slot-delete');
            if (delBtn) {
                event.preventDefault();
                post(delBtn.dataset.url, new URLSearchParams({ _token: csrf })).then(({ res, data }) => {
                    if (res.ok && data.ok !== false) delBtn.closest('.js-schedule-autosave')?.remove();
                    toast(res.ok && data.ok !== false, data.message || '');
                });
            }
        });
    })();
</script>
@endif
@endpush
