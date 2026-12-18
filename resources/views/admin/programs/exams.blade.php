@extends('layouts.app', ['active' => 'programs'])

@section('title', 'Bài thi · '.$program->title)

@push('styles-late')
    <link rel="stylesheet" href="{{ asset('assets/css/admin-programs-figma.css') }}?v=3">
@endpush

@php
    $formatWindow = static function ($exam): array {
        $slots = $exam->completeSlots()->sortBy(static fn ($slot) => $slot->dateForInput().' '.$slot->start_time)->values();
        $first = $slots->first();
        $last = $slots->last();
        $openDate = $first?->dateForInput() ?: $exam->dateForInput();
        $closeDate = $last?->dateForInput() ?: $openDate;
        $openTime = $first ? substr((string) $first->start_time, 0, 5) : $exam->timeForInput($exam->start_time);
        $closeTime = $last ? substr((string) $last->end_time, 0, 5) : $exam->timeForInput($exam->end_time);
        if ($openDate === '' || $openTime === '') return ['', 'Chưa đặt lịch', ''];
        $label = $openTime.' · '.date('d/m', strtotime($openDate)).' → '.$closeTime.' · '.date('d/m/Y', strtotime($closeDate ?: $openDate));
        $phase = $exam->timePhase();
        return [$label, match ($phase) { 'open' => 'Đang mở', 'closed' => 'Đã tổ chức', default => 'Sắp diễn ra' }, $phase];
    };
    $openDrawer = session('open_exam_drawer') || $errors->any();
    $footnote = 'Mỗi lớp tối đa 3 bài thi · bài đã tổ chức chỉ sửa được tên · học viên chỉ làm bài trong khung giờ mở – đóng.';
@endphp

@section('content')
<div class="sn-pg-page" id="snProgramExamsPage">
    <section class="sn-pg-card sn-pg-exam-page">
        <header class="sn-pg-exam-page-head">
            <div>
                <div class="sn-pg-exam-page-title-row">
                    <a href="{{ route('admin.programs.show', $program->id) }}" class="sn-pg-back-btn" title="Về chương trình" aria-label="Về chương trình">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M9.57 5.93L3.5 12L9.57 18.07M20.5 12H3.67" stroke="#171C22" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </a>
                    <div>
                        <h1 class="sn-pg-exam-page-title">Bài thi</h1>
                        <p class="sn-pg-exam-page-subtitle">{{ $program->title }} · mỗi lớp có bài thi và lịch thi riêng</p>
                    </div>
                </div>
            </div>
            @if ($selectedCourse && ! $program->isArchived())
                <button type="button" class="sn-pg-btn sn-pg-btn--orange" data-pg-open-course-exam @disabled($exams->count() >= $maxExams)>
                    <span>Tạo bài thi</span>
                    <svg width="20" height="20" viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="10" cy="10" r="9" fill="#FFFFFF"/><path d="M10 6V14M6 10H14" stroke="#FF7614" stroke-width="2" stroke-linecap="round"/></svg>
                </button>
            @endif
        </header>

        <div class="sn-pg-exam-page-body">
            <div class="sn-pg-exam-toolbar">
                <button type="button" class="sn-pg-course-picker {{ $selectedCourse ? '' : 'is-placeholder' }}" id="snPgCoursePicker" aria-expanded="false" aria-controls="snPgCourseMenu">
                    <span class="sn-pg-course-picker-copy"><small>Lớp học</small><strong>{{ $selectedChoice['label'] ?? 'Chọn lớp để tạo bài thi' }}</strong></span>
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m6 9 6 6 6-6" stroke="#313B47" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
                <div id="snPgCourseMenu" class="sn-pg-course-menu" hidden>
                    <p class="sn-pg-course-menu-label">Lớp đang áp dụng {{ $program->title }}</p>
                    @foreach ($courseChoices as $choice)
                        <a href="{{ route('admin.programs.exams.page', ['id' => $program->id, 'lop' => $choice['course']->id]) }}" class="sn-pg-course-option {{ $selectedCourse && (int) $selectedCourse->id === (int) $choice['course']->id ? 'is-selected' : '' }}">
                            <span>{{ $choice['label'] }}</span>
                            @if ($selectedCourse && (int) $selectedCourse->id === (int) $choice['course']->id)
                                <svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><circle cx="8" cy="8" r="6.5" stroke="#0364C6"/><path d="m5 8 2 2 4-4" stroke="#0364C6" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            @endif
                        </a>
                    @endforeach
                </div>
            </div>

            <div class="sn-pg-exam-content">
                @if (! $selectedCourse)
                    <div class="sn-pg-exam-empty"><div class="sn-pg-exam-empty-inner">
                        <div class="sn-pg-exam-empty-art" aria-hidden="true"><svg width="80" height="80" viewBox="0 0 52 52" fill="none"><path d="M13 12.5a5 5 0 0 1 5-5h16a5 5 0 0 1 5 5v27a5 5 0 0 1-5 5H18a5 5 0 0 1-5-5v-27Z" fill="#FFF"/><circle cx="26" cy="25" r="12" fill="#4383F4"/><path d="m22.5 21.5 7 7m0-7-7 7" stroke="#FFF" stroke-width="2.4" stroke-linecap="round"/><path d="M20 39h12" stroke="#D5E3FF" stroke-width="3" stroke-linecap="round"/></svg></div>
                        <div class="sn-pg-exam-empty-copy"><h2>Chọn lớp trước khi tạo bài thi</h2><p>Bài thi thuộc về từng lớp. Chọn lớp để xem bài thi hiện có hoặc tạo bài thi mới.</p></div>
                    </div></div>
                    <p class="sn-pg-exam-footnote">{{ $footnote }}</p>
                @elseif ($exams->isEmpty())
                    <div class="sn-pg-exam-empty"><div class="sn-pg-exam-empty-inner">
                        <div class="sn-pg-exam-empty-art" aria-hidden="true"><svg width="48" height="48" viewBox="0 0 24 24" fill="none"><rect x="4" y="3" width="16" height="18" rx="3" fill="#FFF" stroke="#4383F4" stroke-width="1.6"/><path d="M8 8h8M8 12h5M8 16h8" stroke="#4383F4" stroke-width="1.6" stroke-linecap="round"/></svg></div>
                        <div class="sn-pg-exam-empty-copy"><h2>Lớp chưa có bài thi</h2><p>Tạo bài thi để soạn câu hỏi và đặt lịch riêng cho {{ $selectedCourse->publicCode() }}.</p></div>
                    </div></div>
                    <p class="sn-pg-exam-footnote">{{ $footnote }}</p>
                @else
                    @php $courseTitle = preg_replace('/^\s*[A-Z]{2,5}-\d{3,6}\s*[·|–—-]?\s*/u', '', (string) $selectedCourse->title) ?: $selectedCourse->title; @endphp
                    <div class="sn-pg-exam-list-head"><h2>{{ $selectedChoice['label'] }}</h2><span>{{ $exams->count() }}/{{ $maxExams }} bài thi</span></div>
                    <div class="sn-pg-exam-list">
                        @foreach ($exams as $exam)
                            @php [$windowLabel, $statusLabel, $phase] = $formatWindow($exam); @endphp
                            @php $editorUrl = $exam->program_assessment_id ? route('admin.programs.assessments.show', [$program->id, $exam->program_assessment_id]) : route('admin.courses.show', ['id' => $selectedCourse->id, 'tab' => 'exams']); @endphp
                            <div class="sn-pg-exam-row">
                                <svg class="sn-pg-exam-row-icon" viewBox="0 0 20 20" fill="none" aria-hidden="true"><rect x="3" y="2.5" width="14" height="15" rx="3" stroke="currentColor" stroke-width="1.6"/><path d="m7 10 2 2 4-4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                <div class="sn-pg-exam-row-main"><strong>{{ $exam->title }}</strong><small>{{ (int) ($exam->questions_count ?? 0) }} câu · {{ (int) ($exam->duration_minutes ?? 0) }} phút</small></div>
                                @if ($windowLabel !== '') <span class="sn-pg-exam-window">{{ $windowLabel }}</span> @endif
                                <span class="sn-pg-exam-status {{ $phase === 'open' ? 'sn-pg-exam-status--open' : ($phase === 'upcoming' ? 'sn-pg-exam-status--upcoming' : '') }}">{{ $statusLabel }}</span>
                                <a href="{{ $editorUrl }}" class="sn-pg-exam-row-edit" title="Sửa bài thi" aria-label="Sửa bài thi"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M15.5 5.5 18.5 8.5M4 20l4.3-1 11-11a2.1 2.1 0 0 0-3-3l-11 11L4 20Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
                            </div>
                        @endforeach
                    </div>
                    <p class="sn-pg-exam-footnote">{{ $footnote }}</p>
                @endif
            </div>
        </div>
    </section>
</div>

<div id="snPgCourseExamOverlay" class="sn-pg-drawer-overlay" @if ($openDrawer) aria-hidden="false" @else hidden aria-hidden="true" @endif>
    <div class="sn-pg-backdrop" data-pg-close-course-exam></div>
    <aside class="sn-pg-drawer sn-pg-drawer--520" role="dialog" aria-modal="true" aria-labelledby="snPgCourseExamTitle">
        <header class="sn-pg-drawer-head"><div class="sn-pg-drawer-head-text"><h2 id="snPgCourseExamTitle" class="sn-pg-drawer-title">Tạo bài thi · {{ $selectedCourse?->publicCode() }}</h2></div>
            <button type="button" class="sn-pg-close-btn" data-pg-close-course-exam aria-label="Đóng"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9.25" stroke="#313B47" stroke-width="1.8"/><path d="m9.2 9.2 5.6 5.6m0-5.6-5.6 5.6" stroke="#313B47" stroke-width="1.8" stroke-linecap="round"/></svg></button>
        </header>
        <form id="snPgCourseExamForm" method="post" action="{{ route('admin.programs.exams.page.store', $program->id) }}" class="sn-pg-drawer-form">
            @csrf<input type="hidden" name="course_id" value="{{ $selectedCourse?->id }}">
            <div class="sn-pg-drawer-body">
                <div class="sn-pg-field"><label for="snPgCourseExamName" class="sn-pg-label">Tên bài thi *</label><input id="snPgCourseExamName" name="title" type="text" required maxlength="255" placeholder="VD: Thi cuối kỳ {{ $program->title }}" value="{{ old('title') }}" class="sn-pg-input @error('title') is-error @enderror">@error('title')<p class="sn-pg-error-msg">{{ $message }}</p>@enderror</div>
                <div class="sn-pg-field"><label for="snPgCourseExamDuration" class="sn-pg-label">Thời gian làm bài (phút) *</label><input id="snPgCourseExamDuration" name="duration_minutes" type="number" min="1" max="600" required placeholder="VD: 90" value="{{ old('duration_minutes') }}" class="sn-pg-input @error('duration_minutes') is-error @enderror">@error('duration_minutes')<p class="sn-pg-error-msg">{{ $message }}</p>@enderror</div>
                <p class="sn-pg-exam-section-label">Lịch thi của lớp {{ $selectedCourse?->publicCode() }}</p>
                <div class="sn-pg-exam-schedule-grid">
                    <div class="sn-pg-field"><label for="snPgExamOpenDate" class="sn-pg-label">Ngày mở *</label><input id="snPgExamOpenDate" name="open_date" type="date" required value="{{ old('open_date') }}" class="sn-pg-input @error('open_date') is-error @enderror">@error('open_date')<p class="sn-pg-error-msg">{{ $message }}</p>@enderror</div>
                    <div class="sn-pg-field"><label for="snPgExamOpenTime" class="sn-pg-label">Giờ mở *</label><input id="snPgExamOpenTime" name="open_time" type="time" required value="{{ old('open_time') }}" class="sn-pg-input @error('open_time') is-error @enderror">@error('open_time')<p class="sn-pg-error-msg">{{ $message }}</p>@enderror</div>
                    <div class="sn-pg-field"><label for="snPgExamCloseDate" class="sn-pg-label">Ngày đóng *</label><input id="snPgExamCloseDate" name="close_date" type="date" required value="{{ old('close_date') }}" class="sn-pg-input @error('close_date') is-error @enderror">@error('close_date')<p class="sn-pg-error-msg">{{ $message }}</p>@enderror</div>
                    <div class="sn-pg-field"><label for="snPgExamCloseTime" class="sn-pg-label">Giờ đóng *</label><input id="snPgExamCloseTime" name="close_time" type="time" required value="{{ old('close_time') }}" class="sn-pg-input @error('close_time') is-error @enderror">@error('close_time')<p class="sn-pg-error-msg">{{ $message }}</p>@enderror</div>
                </div>
                <p class="sn-pg-exam-drawer-note">Học viên của lớp chỉ làm bài trong khung giờ mở – đóng · giờ 24h · sửa lại được ở Khóa học › Thi.</p>
            </div>
            <footer class="sn-pg-drawer-foot"><button type="button" class="sn-pg-btn sn-pg-btn--white" data-pg-close-course-exam>Hủy</button><button type="submit" id="snPgCourseExamSubmit" class="sn-pg-btn sn-pg-btn--orange" disabled>Tiếp tục soạn câu hỏi</button></footer>
        </form>
    </aside>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const picker = document.getElementById('snPgCoursePicker');
    const menu = document.getElementById('snPgCourseMenu');
    if (picker && menu) {
        picker.addEventListener('click', () => { const open = picker.getAttribute('aria-expanded') === 'true'; picker.setAttribute('aria-expanded', open ? 'false' : 'true'); menu.hidden = open; });
        document.addEventListener('click', (event) => { if (!event.target.closest('#snPgCoursePicker, #snPgCourseMenu')) { picker.setAttribute('aria-expanded', 'false'); menu.hidden = true; } });
        document.addEventListener('keydown', (event) => { if (event.key === 'Escape') { picker.setAttribute('aria-expanded', 'false'); menu.hidden = true; } });
    }
    const overlay = document.getElementById('snPgCourseExamOverlay');
    const close = () => { if (!overlay) return; overlay.hidden = true; overlay.setAttribute('aria-hidden', 'true'); document.body.classList.remove('sn-pg-drawer-open'); };
    document.querySelector('[data-pg-open-course-exam]')?.addEventListener('click', () => { if (!overlay) return; overlay.hidden = false; overlay.setAttribute('aria-hidden', 'false'); document.body.classList.add('sn-pg-drawer-open'); document.getElementById('snPgCourseExamName')?.focus(); });
    document.querySelectorAll('[data-pg-close-course-exam]').forEach((el) => el.addEventListener('click', close));
    const form = document.getElementById('snPgCourseExamForm'), submit = document.getElementById('snPgCourseExamSubmit');
    const required = form ? [...form.querySelectorAll('[required]')] : [];
    const update = () => { if (submit) submit.disabled = required.some((field) => !String(field.value || '').trim()); };
    required.forEach((field) => { field.addEventListener('input', update); field.addEventListener('change', update); });
    update();
    if (overlay && !overlay.hidden) document.body.classList.add('sn-pg-drawer-open');
})();
</script>
@endsection
