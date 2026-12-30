@php
    $course = $course ?? null;
    $disabled = ! empty($disabled);
    $selectedDays = collect($selectedDays ?? []);
    $startDate = old('schedule_start_date', $course?->schedule_start_date?->format('Y-m-d'));
    $startTime = old('default_start_time', $scheduleService->formatTimeForInput($course?->default_start_time));
    $endTime = old('default_end_time', $scheduleService->formatTimeForInput($course?->default_end_time));
    $initialProgramId = (int) old('program_id', $course?->program_id ?? 0);
    $programExamsMap = $programExamsMap ?? [];
    $selectedProgramExamIds = $selectedProgramExamIds ?? null;
@endphp
<div class="grid gap-4 sm:grid-cols-2">
    <div class="sn-form-group">
        <label class="sn-label">Giáo viên đứng lớp <span class="required">*</span></label>
        <select name="teacher_id" required class="sn-select" @disabled($disabled)>
            @foreach ($teachers as $teacher)
                <option value="{{ $teacher->id }}" @selected((int) old('teacher_id', $course?->teacher_id ?? auth()->id()) === (int) $teacher->id)>{{ $teacher->name }}</option>
            @endforeach
        </select>
        <span class="sn-hint">Một giáo viên có thể phụ trách nhiều khóa cùng lúc.</span>
    </div>
    <div class="sn-form-group">
        <label class="sn-label">Chương trình học</label>
        <select name="program_id" class="sn-select js-course-program-select" @disabled($disabled)>
            <option value="">— Không chọn —</option>
            @foreach ($programs as $program)
                <option value="{{ $program->id }}" @selected($initialProgramId === (int) $program->id)>{{ $program->title }}</option>
            @endforeach
        </select>
        <span class="sn-hint">Gắn chương trình để sao chép buổi học, rồi đặt lịch tuần.</span>
    </div>
    <div class="sn-form-group sm:col-span-2">
        <x-sunny.input name="title" label="Tên khóa học" :required="true" minlength="3" maxlength="255" :value="$course?->title ?? ''" :disabled="$disabled" />
    </div>
    <div class="sn-form-group sm:col-span-2">
        <x-sunny.textarea name="description" label="Mô tả" :rows="3" :value="$course?->description ?? ''" :disabled="$disabled" />
    </div>
</div>

{{-- Chọn bài thi áp dụng cho khóa học --}}
<div class="mt-6 rounded-xl border border-slate-200 bg-slate-50/70 p-4 js-course-exam-picker">
    @unless ($disabled)
        <input type="hidden" name="has_exam_selection" value="1">
    @endunless
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <p class="text-sm font-semibold text-slate-900">
                Chọn bài thi áp dụng cho khóa học
                <span class="ml-1.5 inline-flex items-center rounded-full bg-orange-100 px-2 py-0.5 text-xs font-semibold text-orange-700 js-course-exam-picker-count"></span>
            </p>
            <p class="mt-0.5 text-xs text-slate-500">Chỉ các bài thi được tích chọn mới hiển thị tại trang <strong>Bài thi</strong> của học viên trong khóa này.</p>
        </div>
        <a
            href="{{ route('admin.exercises.index', array_filter(['program' => $initialProgramId > 0 ? $initialProgramId : null, 'mode' => 'exam'])) }}"
            class="text-xs font-semibold text-orange-600 hover:underline js-course-exam-manage-link"
        >
            Quản lý bài thi →
        </a>
    </div>
    <div class="mt-3 space-y-2 js-course-exam-picker-list"></div>
</div>

<script>
    (() => {
        const picker = document.querySelector('.js-course-exam-picker');
        const programSelect = document.querySelector('.js-course-program-select');
        if (!picker || !programSelect) return;

        const listEl = picker.querySelector('.js-course-exam-picker-list');
        const countEl = picker.querySelector('.js-course-exam-picker-count');
        const manageLink = picker.querySelector('.js-course-exam-manage-link');
        const examsMap = @json($programExamsMap);
        const initialProgramId = String(@json($initialProgramId));
        const initialSelectedIds = @json($selectedProgramExamIds);
        const isDisabled = @json($disabled);
        const exerciseBaseUrl = @json(route('admin.exercises.index'));

        const esc = (v) => String(v ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');

        const updateCountBadge = (total) => {
            if (!countEl) return;
            if (!total) {
                countEl.textContent = '0 bài thi';
                return;
            }
            const checked = listEl.querySelectorAll('input[name="selected_exam_ids[]"]:checked').length;
            countEl.textContent = checked + '/' + total + ' đã chọn';
        };

        const renderForProgram = (programId) => {
            const pid = String(programId || '');
            if (manageLink) {
                manageLink.href = pid && pid !== '0'
                    ? exerciseBaseUrl + '?program=' + encodeURIComponent(pid) + '&mode=exam'
                    : exerciseBaseUrl + '?mode=exam';
            }

            if (!pid || pid === '0') {
                listEl.innerHTML = '<p class="rounded-lg border border-dashed border-slate-200 bg-white px-3 py-2.5 text-xs text-slate-500">Chọn <strong>Chương trình học</strong> ở trên để xem và tích chọn bài thi áp dụng cho khóa học.</p>';
                updateCountBadge(0);
                return;
            }

            const exams = Array.isArray(examsMap[pid]) ? examsMap[pid] : [];
            if (!exams.length) {
                listEl.innerHTML = '<p class="rounded-lg border border-dashed border-slate-200 bg-white px-3 py-2.5 text-xs text-slate-500">Chương trình này chưa có bài thi nào. Tạo mới trong mục <strong>Nhập bài tập → Bài thi</strong>.</p>';
                updateCountBadge(0);
                return;
            }

            const useSaved = pid === initialProgramId && Array.isArray(initialSelectedIds);
            const savedSet = new Set(useSaved ? initialSelectedIds.map(Number) : []);

            listEl.innerHTML = exams.map((exam) => {
                const checked = useSaved ? savedSet.has(Number(exam.id)) : true;
                return `
                    <label class="flex items-start gap-3 rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm ${isDisabled ? 'opacity-60' : 'cursor-pointer hover:border-orange-300'}">
                        <input
                            type="checkbox"
                            name="selected_exam_ids[]"
                            value="${Number(exam.id)}"
                            class="mt-0.5 h-4 w-4 rounded border-slate-300 text-orange-600 focus:ring-orange-500 js-course-exam-picker-cb"
                            ${checked ? 'checked' : ''}
                            ${isDisabled ? 'disabled' : ''}
                        >
                        <span class="min-w-0 flex-1">
                            <span class="flex flex-wrap items-center gap-1.5 font-medium text-slate-900">
                                <span>${esc(exam.title)}</span>
                                <span class="inline-flex items-center rounded-full bg-orange-100 px-2 py-0.5 text-xs font-semibold text-orange-700">${esc(exam.exam_type_label || 'Bài thi')}</span>
                            </span>
                            <span class="mt-0.5 block text-xs text-slate-500">
                                ${Number(exam.questions_count || 0)} câu hỏi · ${esc(exam.duration_label || 'Không giới hạn')}
                            </span>
                        </span>
                    </label>
                `;
            }).join('');

            updateCountBadge(exams.length);
        };

        listEl.addEventListener('change', (e) => {
            if (e.target.matches('.js-course-exam-picker-cb')) {
                const pid = String(programSelect.value || '');
                const total = Array.isArray(examsMap[pid]) ? examsMap[pid].length : 0;
                updateCountBadge(total);
            }
        });

        programSelect.addEventListener('change', () => renderForProgram(programSelect.value));
        renderForProgram(programSelect.value);
    })();
</script>

<div class="mt-6">
    <p class="text-sm font-semibold text-slate-900">Lịch học mặc định</p>
    <p class="mt-0.5 text-xs text-slate-500">Dùng để xếp ngày cho các buổi sau khi gắn chương trình. Có thể chỉnh từng buổi ở tab Thời gian học.</p>
    <div class="mt-3 grid gap-4 sm:grid-cols-3">
        <x-sunny.input type="date" name="schedule_start_date" label="Ngày bắt đầu" :value="$startDate" :disabled="$disabled" />
        <x-sunny.input type="text" name="default_start_time" label="Giờ bắt đầu (24h)" :value="$startTime" placeholder="19:30" inputmode="numeric" maxlength="5" list="ac-course-time-24h-list" :disabled="$disabled" />
        <x-sunny.input type="text" name="default_end_time" label="Giờ kết thúc (24h)" :value="$endTime" placeholder="21:30" inputmode="numeric" maxlength="5" list="ac-course-time-24h-list" :disabled="$disabled" />
        @once
            <datalist id="ac-course-time-24h-list">
                @for ($h = 0; $h < 24; $h++)
                    <option value="{{ sprintf('%02d:00', $h) }}"></option>
                    <option value="{{ sprintf('%02d:30', $h) }}"></option>
                @endfor
            </datalist>
        @endonce
    </div>
    <div class="mt-3">
        <label class="sn-label">Ngày học trong tuần</label>
        <div class="mt-2 flex flex-wrap gap-2">
            @foreach ($weekdayOptions as $key => $label)
                <label class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-slate-50 px-3 py-1.5 text-sm {{ $disabled ? 'opacity-60' : 'cursor-pointer hover:border-orange-200' }}">
                    <input type="checkbox" name="weekly_days[]" value="{{ $key }}" @checked($selectedDays->contains((string) $key) || $selectedDays->contains((int) $key)) @disabled($disabled)>
                    {{ $label }}
                </label>
            @endforeach
        </div>
    </div>
</div>
