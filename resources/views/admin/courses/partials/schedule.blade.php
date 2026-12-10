@php
    $sessions = $sessions ?? collect();
    $assessments = $assessments ?? collect();
    $room = $onlineRoom ?? null;
    $shiftSessions = $shiftSessions ?? $sessions;
    $sessionTotal = (int) ($sessionTotal ?? $sessions->count());
    $sessionChunk = (int) ($sessionChunk ?? $sessions->count());
    $sessionRowsUrl = (string) ($sessionRowsUrl ?? '');
    $examAssessments = $examAssessments ?? $assessments->filter(static fn ($a) => $a->isExam())->values();
    $testAssessments = $testAssessments ?? $assessments->filter(static fn ($a) => ! $a->isExam())->values();
    $selectedExamCount = $examAssessments->filter(static fn ($a) => $a->isSelected())->count();
@endphp
<section class="op-panel">
    @if ($tab === 'schedule')
    <div class="op-panel-head is-static">
        <span class="op-panel-ico"><i class="fa-solid fa-clock"></i></span>
        <span class="op-panel-title">Lịch học</span>
        @if ($weekdayLabels)
            <span class="text-sm text-slate-500">Lịch tuần: {{ $weekdayLabels }}</span>
        @endif
        <span class="js-schedule-save-status text-sm font-medium text-emerald-700" hidden>Đã lưu</span>
    </div>
    <div class="op-panel-body" style="padding:20px">
        @if ($room)
            <p class="mb-4 rounded-xl bg-slate-50 px-3 py-2 text-sm text-slate-600">
                Phòng online: <strong>{{ $room->title }}</strong>
                · {{ $room->statusLabel() }}
                @if ($room->room_code)
                    · mã <code>{{ $room->room_code }}</code>
                @endif
            </p>
        @endif

        <div class="mb-4 flex flex-wrap items-center gap-2">
            <form method="get" action="{{ route('admin.courses.show', $course->id) }}" class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
                <input type="hidden" name="tab" value="schedule">
                <input type="search" name="q" value="{{ $scheduleSearch ?? '' }}" placeholder="Tìm buổi số hoặc tên bài..." class="min-w-[14rem] flex-1 rounded-xl border border-slate-200 px-4 py-3 text-sm">
                <label class="sr-only" for="courseScheduleMonth">Tháng</label>
                <select id="courseScheduleMonth" name="month" onchange="this.form.submit()" class="rounded-xl border border-slate-200 px-3 py-3 text-sm">
                    @forelse ($scheduleMonths ?? [] as $monthOption)
                        <option value="{{ $monthOption }}" @selected(($scheduleMonth ?? '') === $monthOption)>Tháng {{ substr($monthOption, 5, 2) }}/{{ substr($monthOption, 0, 4) }}</option>
                    @empty
                        <option value="{{ $scheduleMonth ?? now()->format('Y-m') }}">Tháng {{ substr($scheduleMonth ?? now()->format('Y-m'), 5, 2) }}/{{ substr($scheduleMonth ?? now()->format('Y-m'), 0, 4) }}</option>
                    @endforelse
                </select>
                <button type="submit" class="op-btn"><i class="fa-solid fa-magnifying-glass"></i><span class="sr-only">Tìm buổi học</span></button>
            </form>
            <button type="button" class="op-btn" id="courseMakeupToggle"><i class="fa-solid fa-calendar-plus"></i> Thêm buổi bù</button>
        </div>

        <form id="courseMakeupForm" method="post" action="{{ route('admin.courses.schedule.makeup', $course->id) }}" class="mb-5 hidden rounded-xl border border-sky-200 bg-sky-50 p-4" data-preview-url="{{ route('admin.courses.schedule.makeup.preview', $course->id) }}" data-confirm-message="Bạn có chắc muốn thêm buổi bù và dồn các buổi sau lên sớm không?">
            @csrf
            <div class="flex flex-wrap items-end gap-3">
                <label class="min-w-[11rem] flex-1 text-sm font-semibold">Ngày học bù
                    <input type="date" name="date" min="{{ now()->format('Y-m-d') }}" value="{{ old('date') }}" required class="mt-1 block h-11 w-full rounded-xl border border-slate-200 bg-white px-3 font-normal">
                </label>
                <label class="w-28 text-sm font-semibold">Bắt đầu
                    <input type="time" name="start_time" value="{{ old('start_time', $course->default_start_time ? substr((string) $course->default_start_time, 0, 5) : '19:30') }}" required class="mt-1 block h-11 w-full rounded-xl border border-slate-200 bg-white px-3 font-normal">
                </label>
                <label class="w-28 text-sm font-semibold">Kết thúc
                    <input type="time" name="end_time" value="{{ old('end_time', $course->default_end_time ? substr((string) $course->default_end_time, 0, 5) : '21:30') }}" required class="mt-1 block h-11 w-full rounded-xl border border-slate-200 bg-white px-3 font-normal">
                </label>
                <button type="button" class="rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-sky-700" id="courseMakeupCancel">Hủy</button>
                <button type="submit" class="op-btn" id="courseMakeupSubmit" disabled>Thêm buổi bù</button>
            </div>
            <p class="mt-2 text-xs text-slate-500" id="courseMakeupPreview">Chọn ngày trống trong cùng tuần với buổi học sắp tới. Nội dung và bài tập của buổi tiếp theo sẽ chuyển sang ngày bù; các buổi sau được dồn lên.</p>
            <p class="mt-1 hidden text-sm text-red-600" id="courseMakeupError" role="alert"></p>
        </form>

        @if ($sessionTotal > 0)
            <form method="post" action="{{ route('admin.courses.schedule.shift', $course->id) }}" class="mb-5 flex flex-wrap items-end gap-2 rounded-xl border border-slate-100 p-3">
                @csrf
                <label class="text-sm">Lùi lịch từ buổi
                    <select name="from_session_id" class="mt-1 block rounded-lg bg-slate-100 px-3 py-2" required>
                        @foreach ($shiftSessions as $session)
                            <option value="{{ $session->id }}">{{ $session->title }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-sm">Ngày mới
                    <input type="date" name="shift_date" class="mt-1 block rounded-lg bg-slate-100 px-3 py-2" required>
                </label>
                <button class="op-btn" type="submit">Lùi lịch tuần</button>
            </form>
        @endif

        <form method="post" action="{{ route('admin.courses.schedule.save', $course->id) }}">
            @csrf
            <input type="hidden" name="return_tab" value="schedule">
            <p class="mb-2 text-xs font-semibold text-slate-500">Tháng {{ substr($scheduleMonth ?? now()->format('Y-m'), 5, 2) }}/{{ substr($scheduleMonth ?? now()->format('Y-m'), 0, 4) }} · {{ $sessionTotal }} buổi</p>
            <div class="overflow-x-auto rounded-xl border border-slate-100">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-3 py-3 font-medium">Buổi</th>
                            <th class="px-3 py-3 font-medium">Ngày</th>
                            <th class="px-3 py-3 font-medium">Bắt đầu</th>
                            <th class="px-3 py-3 font-medium">Kết thúc</th>
                            <th class="px-3 py-3 font-medium">Video ghi hình</th>
                            <th class="px-3 py-3 font-medium"></th>
                        </tr>
                    </thead>
                    <tbody
                        class="divide-y divide-slate-100 js-schedule-session-body"
                        data-rows-url="{{ $sessionRowsUrl }}"
                        data-offset="{{ $sessions->count() }}"
                        data-total="{{ $sessionTotal }}"
                        data-limit="{{ $sessionChunk }}"
                    >
                        @if ($sessions->isEmpty())
                            <tr class="js-schedule-empty">
                                <td colspan="6" class="px-4 py-8 text-center text-slate-500">{{ ($scheduleSearch ?? '') !== '' ? 'Không tìm thấy buổi học phù hợp trong tháng đã chọn.' : 'Tháng này chưa có buổi học.' }}</td>
                            </tr>
                        @else
                            @include('admin.courses.partials.schedule-session-rows', [
                                'sessions' => $sessions,
                                'course' => $course,
                                'indexStart' => 0,
                            ])
                        @endif
                    </tbody>
                </table>
            </div>
            <p class="js-schedule-more-status mt-2 text-sm text-slate-500" @if ($sessions->count() >= $sessionTotal) hidden @endif>
                Đang tải thêm buổi học… <span class="js-schedule-more-count">{{ $sessions->count() }}</span>/{{ $sessionTotal }}
            </p>
        </form>
    </div>
    @endif

    @if ($tab === 'exams')
        <div class="op-panel-head is-static">
            <span class="op-panel-ico"><i class="fa-solid fa-file-circle-check"></i></span>
            <span class="op-panel-title">Kiểm tra &amp; thi</span>
        </div>
        <div class="op-panel-body" style="padding:20px">
        <form method="post" action="{{ route('admin.courses.schedule.save', $course->id) }}">
            @csrf
            <input type="hidden" name="return_tab" value="exams">
    @endif
            {{-- Mục 1: Chọn Bài thi áp dụng cho khóa học & khung giờ thi --}}
    @if ($tab === 'exams')
            <div class="mt-6 js-course-exam-selector" data-exam-selection-url="{{ route('admin.courses.schedule.exams.selection', $course->id) }}">
                <input type="hidden" name="has_exam_selection" value="1">
                <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="text-sm font-semibold text-slate-900">Bài thi áp dụng cho khóa học</h3>
                        <span class="inline-flex items-center rounded-full bg-orange-100 px-2.5 py-0.5 text-xs font-semibold text-orange-700 js-course-exam-selected-badge">
                            {{ $selectedExamCount }}/{{ $examAssessments->count() }} đang áp dụng
                        </span>
                    </div>
                    <a
                        href="{{ route('admin.exercises.index', ['program' => $course->program_id, 'mode' => 'exam']) }}"
                        class="text-xs font-semibold text-orange-600 hover:underline"
                    >
                        + Quản lý bài thi chương trình
                    </a>
                </div>
                <p class="mb-2 text-xs text-slate-500">Tích chọn để bật/tắt bài thi hiển thị tại trang <strong>Bài thi</strong> của học viên. Thay đổi được lưu tự động.</p>
                <div class="overflow-x-auto rounded-xl border border-slate-100">
                    <table class="min-w-full text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="w-16 px-3 py-3 text-center font-medium">Chọn</th>
                                <th class="px-3 py-3 font-medium">Bài thi</th>
                                <th class="px-3 py-3 font-medium">Khung giờ thi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($examAssessments as $index => $assessment)
                                @php $isOn = $assessment->isSelected(); @endphp
                                <tr class="js-course-exam-row {{ $isOn ? '' : 'bg-slate-50/70 opacity-60' }}">
                                    <td class="px-3 py-3 text-center align-top">
                                        <input
                                            type="checkbox"
                                            name="selected_exam_ids[]"
                                            value="{{ $assessment->id }}"
                                            class="js-course-exam-toggle mt-1 h-4 w-4 cursor-pointer rounded border-slate-300 text-orange-600 focus:ring-orange-500"
                                            aria-label="Áp dụng bài thi {{ $assessment->title }}"
                                            @checked($isOn)
                                        >
                                    </td>
                                    <td class="px-3 py-2 align-top">
                                        <input type="hidden" name="assessments[exam_{{ $index }}][id]" value="{{ $assessment->id }}">
                                        <p class="font-medium text-slate-900">
                                            {{ $assessment->title }}
                                            <span class="ml-1 inline-flex items-center rounded-full bg-orange-100 px-2 py-0.5 text-xs font-semibold text-orange-700">
                                                Bài thi
                                            </span>
                                            <span class="js-exam-state-pill ml-1 inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold {{ $isOn ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600' }}">
                                                {{ $isOn ? 'Đang áp dụng' : 'Đã tắt' }}
                                            </span>
                                        </p>
                                        <p class="mt-1 text-xs text-slate-500">
                                            {{ $assessment->duration_minutes ? $assessment->duration_minutes.' phút · ' : '' }}Học viên vào thi toàn màn hình trong khung giờ mở.
                                        </p>
                                    </td>
                                    <td class="px-3 py-2">
                                        <div class="js-assessment-slots space-y-2">
                                            @foreach ($assessment->slotModels() as $slot)
                                                @include('admin.courses.partials.schedule-assessment-slot-row', [
                                                    'course' => $course,
                                                    'assessment' => $assessment,
                                                    'slot' => $slot,
                                                ])
                                            @endforeach
                                        </div>
                                        <button type="button"
                                            class="js-assessment-slot-add mt-2 text-sm font-medium text-orange-700"
                                            data-url="{{ route('admin.courses.schedule.assessmentSlots.store', [$course->id, $assessment->id]) }}">
                                            + Thêm khung giờ
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="px-4 py-6 text-center text-slate-500">
                                        Chương trình chưa có bài thi nào.
                                        <a href="{{ route('admin.exercises.index', ['program' => $course->program_id, 'mode' => 'exam']) }}" class="font-medium text-orange-600 hover:underline">Tạo bài thi ngay →</a>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Mục 2: Bài kiểm tra trong khóa học --}}
            <h3 class="mb-2 mt-6 text-sm font-semibold text-slate-900">Bài kiểm tra trong khóa học</h3>
            <div class="overflow-x-auto rounded-xl border border-slate-100">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-3 py-3 font-medium">Bài kiểm tra</th>
                            <th class="px-3 py-3 font-medium">Khung giờ làm bài</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($testAssessments as $index => $assessment)
                            <tr>
                                <td class="px-3 py-2 align-top">
                                    <input type="hidden" name="assessments[test_{{ $index }}][id]" value="{{ $assessment->id }}">
                                    <p class="font-medium">
                                        {{ $assessment->title }}
                                        <span class="ml-1 inline-flex items-center rounded-full bg-sky-100 px-2 py-0.5 text-xs font-semibold text-sky-700">
                                            {{ $assessment->assessmentKindLabel() }}
                                        </span>
                                    </p>
                                    <p class="mt-1 text-xs text-slate-500">Hiển thị trong màn Khóa học của học viên khi đang trong khung giờ.</p>
                                </td>
                                <td class="px-3 py-2">
                                    <div class="js-assessment-slots space-y-2">
                                        @foreach ($assessment->slotModels() as $slot)
                                            @include('admin.courses.partials.schedule-assessment-slot-row', [
                                                'course' => $course,
                                                'assessment' => $assessment,
                                                'slot' => $slot,
                                            ])
                                        @endforeach
                                    </div>
                                    <button type="button"
                                        class="js-assessment-slot-add mt-2 text-sm font-medium text-orange-700"
                                        data-url="{{ route('admin.courses.schedule.assessmentSlots.store', [$course->id, $assessment->id]) }}">
                                        + Thêm khung giờ
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="2" class="px-4 py-6 text-center text-slate-500">Chưa có bài kiểm tra trong khóa.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">
                <button type="submit" class="op-btn">Lưu lịch thi</button>
            </div>
        </form>
        </div>
    @endif
        <div id="courseMakeupConfirm" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/40 p-4" role="dialog" aria-modal="true" aria-labelledby="courseMakeupConfirmTitle">
            <div class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-xl">
                <h2 id="courseMakeupConfirmTitle" class="text-lg font-bold text-slate-900">Xác nhận thêm buổi bù</h2>
                <p class="mt-3 text-sm text-slate-600">Nội dung buổi tiếp theo sẽ chuyển sang ngày bù. Các buổi sau sẽ dồn lên:</p>
                <div id="courseMakeupConfirmRows" class="mt-3 space-y-2 rounded-xl bg-slate-50 p-3 text-sm"></div>
                <p id="courseMakeupConfirmEnd" class="mt-3 text-xs text-slate-500"></p>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" id="courseMakeupConfirmCancel" class="rounded-xl border border-slate-200 bg-white px-5 py-3 font-semibold text-sky-700">Quay lại</button>
                    <button type="button" id="courseMakeupConfirmSubmit" class="op-btn">Thêm buổi bù</button>
                </div>
            </div>
        </div>
        <script>
            (() => {
                const form = document.getElementById('courseMakeupForm');
                if (!form) return;
                const toggle = document.getElementById('courseMakeupToggle');
                const cancel = document.getElementById('courseMakeupCancel');
                const date = form.querySelector('[name="date"]');
                const start = form.querySelector('[name="start_time"]');
                const end = form.querySelector('[name="end_time"]');
                const submit = document.getElementById('courseMakeupSubmit');
                const preview = document.getElementById('courseMakeupPreview');
                const error = document.getElementById('courseMakeupError');
                const confirmDialog = document.getElementById('courseMakeupConfirm');
                const confirmRows = document.getElementById('courseMakeupConfirmRows');
                const confirmEnd = document.getElementById('courseMakeupConfirmEnd');
                const confirmCancel = document.getElementById('courseMakeupConfirmCancel');
                const confirmSubmit = document.getElementById('courseMakeupConfirmSubmit');
                let requestId = 0;
                let currentPlan = null;
                const formatDate = (value) => value ? new Date(`${value}T00:00:00`).toLocaleDateString('vi-VN') : '';
                const fetchPreview = async () => {
                    const currentRequest = ++requestId;
                    submit.disabled = true;
                    error.classList.add('hidden');
                    if (!date.value) return;
                    const url = new URL(form.dataset.previewUrl, window.location.origin);
                    url.searchParams.set('date', date.value);
                    url.searchParams.set('start_time', start.value);
                    url.searchParams.set('end_time', end.value);
                    try {
                        const response = await fetch(url, { headers: { Accept: 'application/json' } });
                        const data = await response.json();
                        if (currentRequest !== requestId) return;
                        const validationMessage = data.errors ? Object.values(data.errors).flat()[0] : null;
                        if (!response.ok || !data.ok) throw new Error(validationMessage || data.message || 'Không thể xem trước buổi bù.');
                        const changes = data.changes || [];
                        currentPlan = data;
                        preview.textContent = changes.map((change) => `${change.title}: ${formatDate(change.old_date)} → ${formatDate(change.date)}${change.makeup ? ' (buổi bù)' : ''}`).join(' · ') + ` · Khóa kết thúc ${formatDate(data.end_date)}.`;
                        form.dataset.confirmMessage = data.message;
                        submit.disabled = false;
                    } catch (err) {
                        if (currentRequest !== requestId) return;
                        error.textContent = err.message;
                        error.classList.remove('hidden');
                        preview.textContent = 'Ngày đã chọn chưa hợp lệ. Hãy chọn một ngày trống trong cùng tuần với buổi tiếp theo.';
                    }
                };
                toggle?.addEventListener('click', () => {
                    form.classList.toggle('hidden');
                    if (!form.classList.contains('hidden')) {
                        date.focus();
                        if (date.value) fetchPreview();
                    }
                });
                cancel?.addEventListener('click', () => {
                    form.classList.add('hidden');
                    date.value = '';
                    submit.disabled = true;
                    error.classList.add('hidden');
                });
                [date, start, end].forEach((input) => input?.addEventListener('change', fetchPreview));
                form.addEventListener('submit', (event) => {
                    event.preventDefault();
                    if (!currentPlan || submit.disabled) return;
                    confirmRows.replaceChildren();
                    (currentPlan.changes || []).forEach((change) => {
                        const row = document.createElement('p');
                        row.className = 'flex justify-between gap-3 border-b border-slate-200 py-1.5 last:border-0';
                        row.textContent = `${change.title} · ${formatDate(change.old_date)} → ${formatDate(change.date)}${change.makeup ? ' (buổi bù)' : ''}`;
                        confirmRows.appendChild(row);
                    });
                    confirmEnd.textContent = `Ngày kết thúc khóa: ${formatDate(currentPlan.end_date)}. Giờ học ${start.value}–${end.value}.`;
                    confirmDialog.classList.remove('hidden');
                    confirmDialog.classList.add('flex');
                });
                confirmCancel?.addEventListener('click', () => {
                    confirmDialog.classList.add('hidden');
                    confirmDialog.classList.remove('flex');
                });
                confirmDialog?.addEventListener('click', (event) => {
                    if (event.target === confirmDialog) confirmCancel?.click();
                });
                confirmSubmit?.addEventListener('click', () => HTMLFormElement.prototype.submit.call(form));
            })();
        </script>
</section>
