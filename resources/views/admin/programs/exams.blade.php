@extends('layouts.app', ['active' => 'programs'])

@section('title', 'Bài thi · '.$program->title)

@push('styles-late')
    <link rel="stylesheet" href="{{ asset('assets/css/admin-programs-figma.css') }}?v=17">
    <style>
        .sn-ex-multi-list{display:flex;flex-direction:column;gap:12px;padding:16px;border-radius:16px;background:#F4F5F7}
        .sn-ex-multi-card{border:1px solid #E4E8ED;border-radius:14px;padding:16px 18px;background:#fff;display:flex;flex-direction:column;gap:12px}
        .sn-ex-multi-head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
        .sn-ex-multi-title{display:flex;align-items:center;gap:12px;min-width:0}
        .sn-ex-multi-title strong{font-size:16px;font-weight:700;color:#171C22;display:block;line-height:22px}
        .sn-ex-multi-title small{font-size:13px;color:#62758D;line-height:18px}
        .sn-ex-multi-classes{display:flex;flex-direction:column;gap:8px;padding-top:10px;border-top:1px solid #EEF1F5}
        .sn-ex-multi-class-row{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;font-size:13px;padding:9px 12px;border-radius:10px;background:#F8FAFC}
        .sn-ex-multi-class-code{font-weight:700;color:#171C22}
        .sn-ex-multi-class-win{color:#313B47;font-weight:600}
        .sn-pg-exam-status--unscheduled{background:#FFF7ED;color:#C2410C}
        .sn-ex-picker{position:relative}
        .sn-ex-picker-wrap{display:flex;align-items:center;gap:8px;min-height:48px;padding:0 10px 0 14px;border:2px solid #E4E8ED;border-radius:12px;background:#FAFAFA;transition:border-color .15s ease,background-color .15s ease,box-shadow .15s ease}
        .sn-ex-picker-wrap:focus-within,.sn-ex-picker-wrap.is-open{border-color:#0D99FF;background:#fff;box-shadow:0 0 0 3px rgba(13,153,255,.12)}
        .sn-ex-picker-input,.sn-ex-picker-input:hover,.sn-ex-picker-input:focus,.sn-ex-picker-input:focus-visible{flex:1 1 auto;min-width:0;width:100%;height:42px!important;min-height:42px!important;border:0!important;outline:0!important;box-shadow:none!important;background:transparent!important;border-radius:0!important;padding:0!important;margin:0!important;font-size:15px!important;color:#313B47!important}
        .sn-ex-picker-input::placeholder{color:#8092A8}
        .sn-ex-picker-toggle{flex:0 0 auto;border:0;background:transparent;color:#62758D;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;width:30px;height:30px;padding:0;border-radius:8px;transition:background-color .15s ease,color .15s ease}
        .sn-ex-picker-toggle:hover{background:#EFF5FD;color:#0D99FF}
        .sn-ex-picker-toggle svg{transition:transform .15s ease}
        .sn-ex-picker-toggle[aria-expanded="true"] svg{transform:rotate(180deg)}
        .sn-ex-picker-panel{position:absolute;z-index:30;left:0;right:0;top:calc(100% + 6px);max-height:220px;overflow-y:auto;background:#fff;border:1px solid #E4E8ED;border-radius:12px;padding:6px;box-shadow:0 10px 28px rgba(15,23,42,.12)}
        .sn-ex-picker-opt{display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:8px;cursor:pointer;font-size:14px;color:#171C22}
        .sn-ex-picker-opt:hover{background:#EFF5FD}
        .sn-ex-picker-opt input{width:16px;height:16px;accent-color:#0D99FF}
        .sn-ex-chips{display:flex;flex-wrap:wrap;gap:8px;margin-top:8px}
        .sn-ex-chip{display:inline-flex;align-items:center;gap:6px;padding:5px 10px 5px 12px;border-radius:999px;background:#EFF5FD;border:1px solid #B5D6FA;color:#0D63B8;font-size:13px;font-weight:700}
        .sn-ex-chip button{border:0;background:transparent;color:#0D63B8;cursor:pointer;font-size:15px;line-height:1;padding:0 2px}
        .sn-ex-sched-list{display:flex;flex-direction:column;gap:12px;margin-top:6px}
        .sn-ex-sched-card{border:1px solid #E4E8ED;border-radius:12px;padding:12px 14px;background:#F8FAFC;display:flex;flex-direction:column;gap:10px}
        .sn-ex-sched-card.is-error{border-color:#FA553C;background:#FFF7F6}
        .sn-ex-sched-card-head{display:flex;align-items:center;justify-content:space-between;gap:8px}
        .sn-ex-sched-card-head strong{font-size:14px;font-weight:700;color:#171C22}
        .sn-ex-sched-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:10px}
        .sn-ex-sched-grid .sn-pg-field{min-width:0}
        .sn-ex-sched-err{margin:0;font-size:12.5px;font-weight:600;color:#DC2626}
    </style>
@endpush

@php
    $isArchived = $program->isArchived();
    $hasCourses = $courseChoices->isNotEmpty();
    $canCreate = ! $isArchived && $examsList->count() < $maxExams;
    $openDrawer = session('open_exam_drawer') || $errors->any() || (request()->boolean('create') && $canCreate);
    $oldSchedules = old('schedules', []);
    $toastMsg = session('success') ?: (request()->query('saved') === '1' ? 'Đã lưu bài thi.' : '');
    $footnote = 'Bài thi tạo ở Chương trình, chọn nhiều lớp và đặt khung giờ mở – đóng riêng cho từng lớp · tối đa '.$maxExams.' bài thi/chương trình.';
@endphp

@section('content')
<div class="sn-pg-page" id="snProgramExamsPage">
    @if ($toastMsg !== '')
        <div id="snExPageToast" role="status" aria-live="polite" style="position:fixed;z-index:1000;right:28px;top:24px;padding:14px 18px;border-radius:12px;background:#24834A;color:#fff;font-size:14px;font-weight:700;box-shadow:0 8px 24px rgba(0,0,0,.16);">
            {{ $toastMsg }}
        </div>
    @endif
    <section class="sn-pg-card sn-pg-exam-page">
        <header class="sn-pg-exam-page-head">
            <div>
                <div class="sn-pg-exam-page-title-row">
                    <a href="{{ route('admin.programs.show', $program->id) }}" class="sn-pg-back-btn" title="Về chương trình" aria-label="Về chương trình">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M9.57 5.93L3.5 12L9.57 18.07M20.5 12H3.67" stroke="#171C22" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </a>
                    <div>
                        <h1 class="sn-pg-exam-page-title">Bài thi</h1>
                        <p class="sn-pg-exam-page-subtitle">{{ $program->title }} · {{ $examsList->count() }}/{{ $maxExams }} bài thi · dùng cho {{ $courseChoices->count() }} lớp</p>
                    </div>
                </div>
            </div>
            @unless ($isArchived)
                <button type="button" class="sn-pg-btn sn-pg-btn--orange" data-pg-open-course-exam @disabled(! $canCreate) title="{{ $canCreate ? 'Tạo bài thi mới' : 'Chương trình đã đạt tối đa '.$maxExams.' bài thi' }}">
                    <span>Tạo bài thi</span>
                    <svg width="20" height="20" viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="10" cy="10" r="9" fill="#FFFFFF"/><path d="M10 6V14M6 10H14" stroke="#FF7614" stroke-width="2" stroke-linecap="round"/></svg>
                </button>
            @endunless
        </header>

        <div class="sn-pg-exam-page-body">
            <div class="sn-pg-exam-content">
                @if ($examsList->isEmpty())
                    <div class="sn-pg-exam-empty">
                        <div class="sn-pg-exam-empty-inner">
                            <div class="sn-pg-exam-empty-art" aria-hidden="true">
                                <svg width="64" height="64" viewBox="0 0 52 52" fill="none">
                                    <path d="M13 12.5a5 5 0 0 1 5-5h16a5 5 0 0 1 5 5v27a5 5 0 0 1-5 5H18a5 5 0 0 1-5-5v-27Z" fill="#FFF" stroke="#CBD5E1" stroke-width="1.5"/>
                                    <circle cx="26" cy="25" r="11" fill="#4383F4"/>
                                    <path d="m21.5 25 3 3 6-6" stroke="#FFF" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </div>
                            <div class="sn-pg-exam-empty-copy">
                                <h2>Chương trình chưa có bài thi</h2>
                                <p>Tạo bài thi, chọn các lớp áp dụng và đặt khung giờ mở – đóng riêng cho từng lớp.</p>
                            </div>
                            @if ($canCreate)
                                <button type="button" class="sn-pg-btn sn-pg-btn--orange" data-pg-open-course-exam>Tạo bài thi đầu tiên</button>
                            @endif
                        </div>
                    </div>
                    <p class="sn-pg-exam-footnote">{{ $footnote }}</p>
                @else
                    <div class="sn-ex-multi-list">
                        @foreach ($examsList as $exam)
                            <article class="sn-ex-multi-card">
                                <div class="sn-ex-multi-head">
                                    <div class="sn-ex-multi-title">
                                        <svg class="sn-pg-exam-row-icon" viewBox="0 0 20 20" fill="none" aria-hidden="true"><rect x="3" y="2.5" width="14" height="15" rx="3" stroke="currentColor" stroke-width="1.6"/><path d="m7 10 2 2 4-4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                        <div>
                                            <strong>{{ $exam['title'] }}</strong>
                                            <small>{{ $exam['questions_count'] }} câu · {{ $exam['duration_minutes'] }} phút · {{ count($exam['classes']) }} lớp áp dụng</small>
                                        </div>
                                    </div>
                                    <div style="display:flex;align-items:center;gap:8px;">
                                        <a href="{{ route('admin.programs.assessments.show', [$program->id, $exam['id']]) }}" class="sn-pg-btn sn-pg-btn--white" style="height:38px;padding:0 14px;font-size:14px;">
                                            <span>Sửa bài thi</span>
                                        </a>
                                        @unless ($isArchived)
                                            <button
                                                type="button"
                                                class="sn-pg-ex-del-btn"
                                                style="width:38px;height:38px;border:1px solid #FECACA;border-radius:10px;background:#FFF5F5;"
                                                data-pg-page-del-exam="{{ $exam['id'] }}"
                                                data-pg-page-del-title="{{ $exam['title'] }}"
                                                data-pg-page-del-url="{{ route('admin.programs.exams.destroy', [$program->id, $exam['id']]) }}"
                                                title="Xóa bài thi {{ $exam['title'] }}"
                                                aria-label="Xóa bài thi {{ $exam['title'] }}"
                                            >
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                                    <path d="M4 7H20M9 7V4.75C9 4.34 9.34 4 9.75 4H14.25C14.66 4 15 4.34 15 4.75V7M6.5 7L7.35 19.15C7.42 20.19 8.29 21 9.34 21H14.66C15.71 21 16.58 20.19 16.65 19.15L17.5 7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                                    <path d="M10 11.5V16.5M14 11.5V16.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                                                </svg>
                                            </button>
                                        @endunless
                                    </div>
                                </div>

                                @if ($exam['classes'] !== [])
                                    <div class="sn-ex-multi-classes">
                                        @foreach ($exam['classes'] as $cls)
                                            @php
                                                $statusCls = $cls['phase'] === 'open'
                                                    ? 'sn-pg-exam-status--open'
                                                    : ($cls['is_taken']
                                                        ? ''
                                                        : (! empty($cls['is_scheduled']) ? 'sn-pg-exam-status--upcoming' : 'sn-pg-exam-status--unscheduled'));
                                            @endphp
                                            <div class="sn-ex-multi-class-row">
                                                <span class="sn-ex-multi-class-code">{{ $cls['code'] }} · {{ $cls['title'] }}</span>
                                                <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                                                    @if ($cls['window_label'] !== '')
                                                        <span class="sn-ex-multi-class-win">{{ $cls['window_label'] }}</span>
                                                    @endif
                                                    <span class="sn-pg-exam-status {{ $statusCls }}">{{ $cls['status_label'] }}</span>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @else
                                    <p style="margin:0;font-size:13px;color:#8092A8;">Chưa gắn lớp nào — bấm Sửa bài thi để chọn lớp và đặt lịch thi.</p>
                                @endif
                            </article>
                        @endforeach
                    </div>
                    <p class="sn-pg-exam-footnote">{{ $footnote }}</p>
                @endif
            </div>
        </div>
    </section>
</div>

{{-- Drawer · Tạo bài thi (#2584:572, #2584:1201, #2584:1931, #2584:2565) --}}
<div id="snPgCourseExamOverlay" class="sn-pg-drawer-overlay" @if ($openDrawer) aria-hidden="false" @else hidden aria-hidden="true" @endif>
    <div class="sn-pg-backdrop" data-pg-close-course-exam></div>
    <aside class="sn-pg-drawer sn-pg-drawer--520" role="dialog" aria-modal="true" aria-labelledby="snPgCourseExamTitle">
        <header class="sn-pg-drawer-head">
            <div class="sn-pg-drawer-head-text">
                <h2 id="snPgCourseExamTitle" class="sn-pg-drawer-title">Tạo bài thi · {{ $program->title }}</h2>
            </div>
            <button type="button" class="sn-pg-close-btn" data-pg-close-course-exam aria-label="Đóng">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9.25" stroke="#313B47" stroke-width="1.8"/><path d="m9.2 9.2 5.6 5.6m0-5.6-5.6 5.6" stroke="#313B47" stroke-width="1.8" stroke-linecap="round"/></svg>
            </button>
        </header>

        <form id="snPgCourseExamForm" method="post" action="{{ route('admin.programs.exams.page.store', $program->id) }}" class="sn-pg-drawer-form" novalidate>
            @csrf
            <div class="sn-pg-drawer-body">
                <div class="sn-pg-field">
                    <label for="snPgCourseExamName" class="sn-pg-label">Tên bài thi *</label>
                    <input id="snPgCourseExamName" name="title" type="text" required maxlength="255" placeholder="VD: Thi cuối kỳ {{ $program->title }}" value="{{ old('title') }}" class="sn-pg-input @error('title') is-error @enderror">
                    <p id="snExErrTitle" class="sn-pg-error-msg" @unless($errors->has('title')) hidden @endunless>{{ $errors->first('title') }}</p>
                </div>

                <div class="sn-pg-field">
                    <label for="snPgCourseExamDuration" class="sn-pg-label">Thời gian làm bài (phút) *</label>
                    <input id="snPgCourseExamDuration" name="duration_minutes" type="number" min="1" max="600" required placeholder="VD: 90" value="{{ old('duration_minutes') }}" class="sn-pg-input @error('duration_minutes') is-error @enderror">
                    <p id="snExErrDuration" class="sn-pg-error-msg" @unless($errors->has('duration_minutes')) hidden @endunless>{{ $errors->first('duration_minutes') }}</p>
                </div>

                <div class="sn-pg-field">
                    <label for="snExClassSearch" class="sn-pg-label">Gắn với lớp <span style="font-weight:500;color:#8092A8;">(tùy chọn — có thể gắn sau)</span></label>
                    @if ($hasCourses)
                        <div class="sn-ex-picker" id="snExClassPicker">
                            <div class="sn-ex-picker-wrap" id="snExClassWrap">
                                <input type="text" id="snExClassSearch" class="sn-ex-picker-input" placeholder="Tìm và chọn lớp (chọn được nhiều lớp)" autocomplete="off" aria-expanded="false">
                                <button type="button" id="snExClassToggle" class="sn-ex-picker-toggle" aria-label="Mở danh sách lớp" aria-expanded="false">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                                </button>
                            </div>
                            <div id="snExClassPanel" class="sn-ex-picker-panel" hidden>
                                @foreach ($courseChoices as $choice)
                                    <label class="sn-ex-picker-opt" data-ex-class-opt data-search="{{ mb_strtolower($choice['label'].' '.$choice['code'], 'UTF-8') }}">
                                        <input type="checkbox" value="{{ $choice['id'] }}" data-code="{{ $choice['code'] }}" data-label="{{ $choice['label'] }}">
                                        <span>{{ $choice['label'] }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <div id="snExClassChips" class="sn-ex-chips" hidden></div>
                        </div>
                    @else
                        <div class="sn-pg-info-banner" style="justify-content:space-between;align-items:center;gap:10px;">
                            <span>Chương trình chưa có lớp nào. Bạn vẫn có thể soạn câu hỏi trước rồi gắn lớp sau.</span>
                        </div>
                    @endif
                    <p id="snExErrClasses" class="sn-pg-error-msg" @unless($errors->has('schedules')) hidden @endunless>{{ $errors->first('schedules') }}</p>
                </div>

                <div id="snExSchedSection" hidden>
                    <p class="sn-pg-exam-section-label">Lịch thi từng lớp (định dạng 24 giờ)</p>
                    <div id="snExSchedList" class="sn-ex-sched-list"></div>
                </div>

                <div class="sn-pg-ce-rules-box">
                    <p class="sn-pg-exam-section-label">Quy định bài thi</p>
                    <div class="sn-pg-field sn-pg-field--textarea">
                        <label for="snPgCourseExamPrep" class="sn-pg-label">Chuẩn bị trước khi bắt đầu</label>
                        <textarea id="snPgCourseExamPrep" name="preparation_notes" rows="4" maxlength="2000" class="sn-pg-textarea" placeholder="Mỗi dòng là một quy định ngắn gọn cho học viên...">{{ old('preparation_notes', \App\Services\AdminProgramWorkspaceService::DEFAULT_PREPARATION_NOTES) }}</textarea>
                    </div>
                    <div class="sn-pg-field sn-pg-field--textarea">
                        <label for="snPgCourseExamImp" class="sn-pg-label">Lưu ý quan trọng</label>
                        <textarea id="snPgCourseExamImp" name="important_notes" rows="2" maxlength="500" class="sn-pg-textarea" placeholder="VD: Thoát toàn màn hình quá 10 giây hệ thống sẽ tự động nộp bài.">{{ old('important_notes', \App\Services\AdminProgramWorkspaceService::DEFAULT_IMPORTANT_NOTES) }}</textarea>
                    </div>
                </div>

                <datalist id="sn-exam-time-24h-list">
                    @for ($h = 0; $h < 24; $h++)
                        <option value="{{ sprintf('%02d:00', $h) }}"></option>
                        <option value="{{ sprintf('%02d:30', $h) }}"></option>
                    @endfor
                    <option value="23:59"></option>
                </datalist>

                <p class="sn-pg-exam-drawer-note">Mỗi lớp có khung giờ mở – đóng riêng (định dạng 24 giờ, tối đa 30 ngày) · sửa lại được ở Sửa thông tin hoặc Khóa học › Thi.</p>
            </div>
            <footer class="sn-pg-drawer-foot">
                <button type="button" class="sn-pg-btn sn-pg-btn--white" data-pg-close-course-exam>Hủy</button>
                <button type="submit" id="snPgCourseExamSubmit" class="sn-pg-btn sn-pg-btn--orange">Tiếp tục soạn câu hỏi</button>
            </footer>
        </form>
    </aside>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const overlay = document.getElementById('snPgCourseExamOverlay');
    const form = document.getElementById('snPgCourseExamForm');
    const openBtns = document.querySelectorAll('[data-pg-open-course-exam]');
    const closeBtns = document.querySelectorAll('[data-pg-close-course-exam]');
    const setOpen = (open) => {
        if (!overlay) return;
        overlay.hidden = !open;
        overlay.setAttribute('aria-hidden', open ? 'false' : 'true');
        if (open) document.getElementById('snPgCourseExamName')?.focus();
    };
    openBtns.forEach((b) => b.addEventListener('click', () => setOpen(true)));
    closeBtns.forEach((b) => b.addEventListener('click', () => setOpen(false)));

    if (!form) return;

    const pickerWrap = document.getElementById('snExClassWrap');
    const searchInput = document.getElementById('snExClassSearch');
    const toggleBtn = document.getElementById('snExClassToggle');
    const panel = document.getElementById('snExClassPanel');
    const chipsEl = document.getElementById('snExClassChips');
    const schedSection = document.getElementById('snExSchedSection');
    const schedList = document.getElementById('snExSchedList');

    const toastEl = document.getElementById('snExPageToast');
    if (toastEl) {
        setTimeout(() => { toastEl.style.transition = 'opacity .25s'; toastEl.style.opacity = '0'; setTimeout(() => toastEl.remove(), 260); }, 3600);
    }

    const oldSchedules = @json($oldSchedules);
    const scheduleState = new Map();
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const norm = (s) => String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd').trim();
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const pad2 = (n) => String(n).padStart(2, '0');
    const normTime24 = (raw) => {
        const clean = String(raw || '').trim().replace(/[^\d:]/g, '');
        let h;
        let m;
        if (/^\d{1,2}:\d{1,2}$/.test(clean)) {
            [h, m] = clean.split(':').map(Number);
        } else if (/^\d{3,4}$/.test(clean)) {
            h = Number(clean.slice(0, clean.length - 2));
            m = Number(clean.slice(-2));
        } else if (/^\d{1,2}$/.test(clean)) {
            h = Number(clean);
            m = 0;
        } else {
            return null;
        }
        if (Number.isNaN(h) || Number.isNaN(m) || h < 0 || h > 23 || m < 0 || m > 59) return null;
        return `${pad2(h)}:${pad2(m)}`;
    };

    document.querySelectorAll('[data-pg-page-del-exam]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const title = btn.dataset.pgPageDelTitle || 'bài thi này';
            const url = btn.dataset.pgPageDelUrl || '';
            if (!url || !window.confirm(`Xóa bài thi “${title}”? Bài làm học viên đã nộp vẫn được giữ lại.`)) return;
            btn.disabled = true;
            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                });
                const json = await res.json().catch(() => ({}));
                if (!res.ok || !json.ok) throw new Error(json.message || 'Không thể xóa bài thi.');
                window.location.reload();
            } catch (err) {
                btn.disabled = false;
                window.alert(err.message || 'Không thể xóa bài thi.');
            }
        });
    });

    const setFieldErr = (id, msg) => {
        const el = document.getElementById(id);
        if (!el) return;
        el.textContent = msg || '';
        el.hidden = !msg;
    };
    const setPanelOpen = (open) => {
        if (!panel) return;
        panel.hidden = !open;
        pickerWrap?.classList.toggle('is-open', open);
        searchInput?.setAttribute('aria-expanded', open ? 'true' : 'false');
        toggleBtn?.setAttribute('aria-expanded', open ? 'true' : 'false');
    };

    const filterOpts = () => {
        const q = norm(searchInput?.value);
        panel?.querySelectorAll('[data-ex-class-opt]').forEach((el) => {
            el.hidden = q !== '' && !norm(el.dataset.search).includes(q);
        });
    };

    const renderSelected = () => {
        const checked = Array.from(panel?.querySelectorAll('input[type="checkbox"]:checked') || []);
        if (chipsEl) {
            chipsEl.hidden = checked.length === 0;
            chipsEl.innerHTML = checked.map((cb) => `<span class="sn-ex-chip"><span>${esc(cb.dataset.code || cb.dataset.label)}</span><button type="button" data-uncheck="${esc(cb.value)}" aria-label="Bỏ lớp">×</button></span>`).join('');
        }
        if (schedSection) schedSection.hidden = checked.length === 0;
        if (schedList) {
            schedList.innerHTML = checked.map((cb, idx) => {
                const cid = String(cb.value);
                const st = scheduleState.get(cid) || { open_date: '', open_time: '', close_date: '', close_time: '', error: '' };
                scheduleState.set(cid, st);
                return `<div class="sn-ex-sched-card${st.error ? ' is-error' : ''}" data-sched-cid="${esc(cid)}">
                    <div class="sn-ex-sched-card-head">
                        <strong>${esc(cb.dataset.label)}</strong>
                    </div>
                    <input type="hidden" name="schedules[${idx}][course_id]" value="${esc(cid)}">
                    <input type="hidden" name="schedules[${idx}][open_date]" data-sh="open_date" value="${esc(st.open_date)}">
                    <input type="hidden" name="schedules[${idx}][open_time]" data-sh="open_time" value="${esc(st.open_time)}">
                    <input type="hidden" name="schedules[${idx}][close_date]" data-sh="close_date" value="${esc(st.close_date)}">
                    <input type="hidden" name="schedules[${idx}][close_time]" data-sh="close_time" value="${esc(st.close_time)}">
                    <div class="sn-pg-ce-sched-stack">
                        <div class="sn-pg-field">
                            <label class="sn-pg-label">Mở bài *</label>
                            <div class="sn-dt24-group">
                                <input class="sn-pg-input sn-dt24-date" type="date" data-sf="open_date" value="${esc(st.open_date)}" required>
                                <div class="sn-dt24-time-wrap">
                                    <input class="sn-pg-input sn-dt24-time" type="text" inputmode="numeric" maxlength="5" autocomplete="off" list="sn-exam-time-24h-list" placeholder="08:00" data-sf="open_time" value="${esc(st.open_time)}" required>
                                    <span class="sn-dt24-badge" aria-hidden="true">24h</span>
                                </div>
                            </div>
                        </div>
                        <div class="sn-pg-field">
                            <label class="sn-pg-label">Đóng bài *</label>
                            <div class="sn-dt24-group">
                                <input class="sn-pg-input sn-dt24-date" type="date" data-sf="close_date" value="${esc(st.close_date)}" required>
                                <div class="sn-dt24-time-wrap">
                                    <input class="sn-pg-input sn-dt24-time" type="text" inputmode="numeric" maxlength="5" autocomplete="off" list="sn-exam-time-24h-list" placeholder="23:59" data-sf="close_time" value="${esc(st.close_time)}" required>
                                    <span class="sn-dt24-badge" aria-hidden="true">24h</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    ${st.error ? `<p class="sn-ex-sched-err">${esc(st.error)}</p>` : ''}
                </div>`;
            }).join('');
        }
    };

    searchInput?.addEventListener('focus', () => { setPanelOpen(true); filterOpts(); });
    searchInput?.addEventListener('click', (e) => { e.stopPropagation(); setPanelOpen(true); filterOpts(); });
    searchInput?.addEventListener('input', () => { setPanelOpen(true); filterOpts(); });
    toggleBtn?.addEventListener('click', (e) => { e.stopPropagation(); const next = Boolean(panel?.hidden); setPanelOpen(next); if (next) { filterOpts(); searchInput?.focus(); } });
    document.addEventListener('click', (e) => { if (panel && !panel.hidden && !e.target.closest('#snExClassPicker')) setPanelOpen(false); });

    panel?.addEventListener('change', renderSelected);
    chipsEl?.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-uncheck]');
        if (!btn) return;
        const cb = panel?.querySelector(`input[type="checkbox"][value="${CSS.escape(btn.dataset.uncheck)}"]`);
        if (cb) { cb.checked = false; renderSelected(); }
    });
    const syncCardFromDom = (card, normalizeDisplay = false) => {
        if (!card) return;
        const cid = card.dataset.schedCid;
        const st = scheduleState.get(cid) || { open_date: '', open_time: '', close_date: '', close_time: '', error: '' };
        const od = card.querySelector('[data-sf="open_date"]');
        const ot = card.querySelector('[data-sf="open_time"]');
        const cd = card.querySelector('[data-sf="close_date"]');
        const ct = card.querySelector('[data-sf="close_time"]');
        if (od) st.open_date = od.value.trim();
        if (ot) {
            const n = normalizeDisplay ? normTime24(ot.value) : null;
            if (n) { ot.value = n; st.open_time = n; } else { st.open_time = ot.value.trim(); }
        }
        if (cd) st.close_date = cd.value.trim();
        if (ct) {
            const n = normalizeDisplay ? normTime24(ct.value) : null;
            if (n) { ct.value = n; st.close_time = n; } else { st.close_time = ct.value.trim(); }
        }
        scheduleState.set(cid, st);
        const setH = (k, v) => { const el = card.querySelector(`[data-sh="${k}"]`); if (el) el.value = v; };
        setH('open_date', st.open_date);
        setH('open_time', normTime24(st.open_time) || st.open_time);
        setH('close_date', st.close_date);
        setH('close_time', normTime24(st.close_time) || st.close_time);
    };

    const onSchedInput = (e) => {
        const inp = e.target.closest('[data-sf]');
        const card = inp?.closest('[data-sched-cid]');
        if (!inp || !card) return;
        if (inp.dataset.sf === 'open_time' || inp.dataset.sf === 'close_time') {
            inp.value = inp.value.replace(/[^\d:]/g, '').slice(0, 5);
        }
        if (inp.dataset.sf === 'open_date' && inp.value) {
            const cd = card.querySelector('[data-sf="close_date"]');
            if (cd && !cd.value) cd.value = inp.value;
        }
        syncCardFromDom(card, false);
        const st = scheduleState.get(card.dataset.schedCid);
        if (st) st.error = '';
        card.classList.remove('is-error');
        card.querySelector('.sn-ex-sched-err')?.remove();
    };
    schedList?.addEventListener('input', onSchedInput);
    schedList?.addEventListener('change', onSchedInput);
    schedList?.addEventListener('focusout', (e) => {
        const inp = e.target.closest('[data-sf="open_time"], [data-sf="close_time"]');
        const card = inp?.closest('[data-sched-cid]');
        if (inp && card) syncCardFromDom(card, true);
    });

    document.getElementById('snPgCourseExamName')?.addEventListener('input', () => setFieldErr('snExErrTitle', ''));
    document.getElementById('snPgCourseExamDuration')?.addEventListener('input', () => setFieldErr('snExErrDuration', ''));
    panel?.addEventListener('change', () => setFieldErr('snExErrClasses', ''));

    // Restore old('schedules') after server validation error
    if (Array.isArray(oldSchedules) && oldSchedules.length > 0 && panel) {
        oldSchedules.forEach((row) => {
            const cid = String(row?.course_id || '');
            if (!cid) return;
            const cb = panel.querySelector(`input[type="checkbox"][value="${CSS.escape(cid)}"]`);
            if (cb) cb.checked = true;
            scheduleState.set(cid, {
                open_date: String(row.open_date || ''),
                open_time: String(row.open_time || '').slice(0, 5),
                close_date: String(row.close_date || ''),
                close_time: String(row.close_time || '').slice(0, 5),
                error: '',
            });
        });
        renderSelected();
    }

    form.addEventListener('submit', (e) => {
        schedList?.querySelectorAll('[data-sched-cid]').forEach((card) => syncCardFromDom(card, true));

        const title = (document.getElementById('snPgCourseExamName')?.value || '').trim();
        const dur = Number(document.getElementById('snPgCourseExamDuration')?.value || 0);
        const checked = Array.from(panel?.querySelectorAll('input[type="checkbox"]:checked') || []);

        let hasError = false;
        setFieldErr('snExErrTitle', '');
        setFieldErr('snExErrDuration', '');
        setFieldErr('snExErrClasses', '');

        if (title.length < 3) {
            setFieldErr('snExErrTitle', 'Vui lòng nhập tên bài thi (tối thiểu 3 ký tự).');
            hasError = true;
        }
        if (dur < 1 || dur > 600) {
            setFieldErr('snExErrDuration', 'Thời gian làm bài từ 1 đến 600 phút.');
            hasError = true;
        }

        checked.forEach((cb) => {
            const cid = String(cb.value);
            const st = scheduleState.get(cid) || {};
            const ot = normTime24(st.open_time);
            const ct = normTime24(st.close_time);
            if (!st.open_date || !ot || !st.close_date || !ct) {
                st.error = 'Vui lòng chọn đủ ngày và giờ (24h, VD: 08:00) cho lớp này.';
                hasError = true;
            } else {
                st.open_time = ot;
                st.close_time = ct;
                if (`${st.close_date} ${st.close_time}` <= `${st.open_date} ${st.open_time}`) {
                    st.error = 'Thời gian đóng bài phải sau thời gian mở bài.';
                    hasError = true;
                } else {
                    const diffDays = (new Date(`${st.close_date}T00:00:00`) - new Date(`${st.open_date}T00:00:00`)) / 86400000;
                    if (diffDays > 30) {
                        st.error = 'Khung giờ mở bài thi tối đa 30 ngày.';
                        hasError = true;
                    } else {
                        st.error = '';
                    }
                }
            }
            scheduleState.set(cid, st);
        });
        if (hasError) {
            e.preventDefault();
            renderSelected();
        }
    });
})();
</script>
@endpush
