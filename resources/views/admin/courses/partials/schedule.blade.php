@php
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
    <div class="op-panel-head is-static">
        <span class="op-panel-ico"><i class="fa-solid fa-clock"></i></span>
        <span class="op-panel-title">Thời gian buổi học</span>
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
                                <td colspan="6" class="px-4 py-8 text-center text-slate-500">Chưa có buổi học. Gắn chương trình ở tab Thông tin.</td>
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

            {{-- Mục 1: Chọn Bài thi áp dụng cho khóa học & khung giờ thi --}}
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
                <button type="submit" class="op-btn">Lưu toàn bộ lịch</button>
            </div>
        </form>
    </div>
</section>
