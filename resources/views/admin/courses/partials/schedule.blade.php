@php
    $sessions = $sessions ?? collect();
    $assessments = $assessments ?? collect();
    $sessionTotal = (int) ($sessionTotal ?? $sessions->count());
    $examAssessments = $examAssessments ?? $assessments->filter(static fn ($a) => $a->isExam())->values();
    $testAssessments = $testAssessments ?? $assessments->filter(static fn ($a) => ! $a->isExam())->values();
    $allCourseSessions = $allCourseSessions ?? collect();
    $code = $course->publicCode();
    $defStart = $course->default_start_time ? substr((string) $course->default_start_time, 0, 5) : '19:30';
    $defEnd = $course->default_end_time ? substr((string) $course->default_end_time, 0, 5) : '21:30';

    $calSessions = $allCourseSessions->map(static function ($s, $i) {
        return [
            'no' => $i + 1,
            'date' => $s->dateForInput(),
            'start' => $s->timeForInput($s->start_time),
            'end' => $s->timeForInput($s->end_time),
            'title' => (string) $s->title,
        ];
    })->filter(static fn ($r) => $r['date'] !== '')->values();
@endphp

@if ($tab === 'schedule')
    @php
        $monthLabel = static fn (string $m): string => 'Tháng '.substr($m, 5, 2).'/'.substr($m, 0, 4);
        $curMonth = $scheduleMonth ?? now()->format('Y-m');
        $nos = $sessions->map(fn ($s) => $sessionGlobalNos[(int) $s->id] ?? null)->filter();
    @endphp
    <div id="acSchedule"
        data-check-url="{{ route('admin.courses.schedule.session.check', $course->id) }}"
        data-shift-preview-url="{{ route('admin.courses.schedule.shift.preview', $course->id) }}"
        data-shift-url="{{ route('admin.courses.schedule.shift', $course->id) }}"
        data-makeup-preview-url="{{ route('admin.courses.schedule.makeup.preview', $course->id) }}"
        data-makeup-url="{{ route('admin.courses.schedule.makeup', $course->id) }}"
        data-def-start="{{ $defStart }}" data-def-end="{{ $defEnd }}"
        style="display:flex;flex-direction:column;gap:16px">
        <form class="ac-toolbar" method="get" action="{{ route('admin.courses.show', $course->id) }}">
            <input type="hidden" name="tab" value="schedule">
            <input type="hidden" name="month" value="{{ $curMonth }}">
            <label class="ac-search-box">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <input type="search" name="q" class="ac-search-input" value="{{ $scheduleSearch ?? '' }}" placeholder="Tìm buổi số hoặc tên bài…" autocomplete="off">
            </label>
            <div class="ac-dd" data-ac-dd>
                <button type="button" class="ac-dd-btn" data-ac-dd-btn>
                    <span class="ac-dd-copy"><small>Tháng</small><strong>{{ $monthLabel($curMonth) }}</strong></span>
                    <svg class="ac-dd-chev" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="m6 9 6 6 6-6"/></svg>
                </button>
                <div class="ac-dd-menu" hidden>
                    @foreach (($scheduleMonths ?? collect())->sort()->values() as $m)
                        <a class="ac-dd-opt {{ $m === $curMonth ? 'is-selected' : '' }}" href="{{ route('admin.courses.show', array_filter(['id' => $course->id, 'tab' => 'schedule', 'month' => $m, 'q' => $scheduleSearch ?: null])) }}">{{ $monthLabel($m) }}</a>
                    @endforeach
                </div>
            </div>
            <button type="button" class="ac-btn ac-btn-blue ac-btn--lg" id="acMakeupToggle">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                Thêm buổi bù
            </button>
        </form>

        @if ($sessions->isEmpty())
            <div class="ac-empty">
                <span class="ac-empty-ico"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg></span>
                <strong>Không tìm thấy buổi học</strong>
                <p>{{ ($scheduleSearch ?? '') !== '' ? 'Không có buổi nào khớp "'.$scheduleSearch.'" trong '.mb_strtolower($monthLabel($curMonth)).'. Thử tìm theo số buổi hoặc tên bài.' : mb_convert_case($monthLabel($curMonth), MB_CASE_TITLE).' chưa có buổi học.' }}</p>
            </div>
        @else
            <h3 class="ac-schedule-group-title">{{ $monthLabel($curMonth) }}{{ $nos->isNotEmpty() ? ' · Buổi '.$nos->min().' – '.$nos->max() : '' }}</h3>
        @endif

        <div class="ac-session-list" id="acSessionList">
            @include('admin.courses.partials.schedule-session-rows', ['sessions' => $sessions, 'course' => $course, 'sessionGlobalNos' => $sessionGlobalNos ?? []])
        </div>
    </div>
@endif

@if ($tab === 'exams')
    @php
        $phaseMap = [
            'closed' => ['Đã tổ chức', 'neutral'],
            'open' => ['Đang mở', 'success'],
            'upcoming' => ['Đã đặt lịch', 'info'],
        ];
        $examEvents = [];
    @endphp
    <div id="acExams" data-sessions='@json($calSessions)' data-code="{{ $code }}" data-title="{{ $course->title }}" style="display:flex;flex-direction:column;gap:16px">
        <div class="ac-notice-banner">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/></svg>
            <span>Bài thi riêng của lớp này, soạn và đặt lịch ở Chương trình › Bài thi. Học viên chỉ làm bài trong khung giờ mở – đóng (24 giờ).</span>
        </div>

        <div class="ac-info-head">
            <h3 class="ac-section-title">Bài thi · {{ $examAssessments->count() }}</h3>
            <button type="button" class="ac-btn ac-btn-outline ac-btn--sm" data-ac-fullcal-toggle>📅 Xem lịch lớp</button>
        </div>

        <div class="ac-fullcal" id="acFullCal" hidden></div>

        @if ($examAssessments->isEmpty())
            <div class="ac-empty">
                <span class="ac-empty-ico"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/></svg></span>
                <strong>Lớp chưa có bài thi</strong>
                <p>Soạn bài thi trong chương trình học, sau đó quay lại đây để đặt lịch mở – đóng.</p>
                <a href="{{ route('admin.programs.show', $course->program_id) }}" class="ac-btn ac-btn-primary">Tạo bài thi</a>
            </div>
        @else
            <div class="ac-exam-list">
                @foreach ($examAssessments as $assessment)
                    @php
                        $slots = $assessment->completeSlots()->sortBy(fn ($s) => $s->dateForInput().' '.$s->start_time)->values();
                        $first = $slots->first();
                        $last = $slots->last();
                        $openDate = $first?->dateForInput() ?: '';
                        $openTime = $first ? substr((string) $first->start_time, 0, 5) : $defStart;
                        $closeDate = $last?->dateForInput() ?: '';
                        $closeTime = $last ? substr((string) $last->end_time, 0, 5) : '23:59';
                        $scheduled = $openDate !== '';
                        [$pLabel, $pTone] = $scheduled ? ($phaseMap[$assessment->timePhase()] ?? ['Đã đặt lịch', 'info']) : ['Chưa đặt lịch', 'warning'];
                        $windowLabel = $scheduled
                            ? $openTime.' · '.date('d/m', strtotime($openDate)).' → '.$closeTime.' · '.date('d/m/Y', strtotime($closeDate))
                            : 'Chưa có khung giờ mở – đóng';
                        if ($scheduled) {
                            $examEvents[] = ['title' => (string) $assessment->title, 'open' => $openDate, 'close' => $closeDate, 'open_time' => $openTime, 'close_time' => $closeTime];
                        }
                    @endphp
                    <div class="ac-exam-card" data-ac-exam>
                        <div class="ac-exam-main">
                            <span class="ac-exam-ico"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M9 15l2 2 4-4"/></svg></span>
                            <div class="ac-exam-info">
                                <strong>{{ $assessment->title }}</strong>
                                <span>{{ (int) ($assessment->questions_count ?? 0) }} câu · {{ (int) ($assessment->duration_minutes ?? 0) }} phút</span>
                            </div>
                            <span class="ac-exam-window-txt">{{ $windowLabel }}</span>
                            <span class="ac-pill ac-pill--{{ $pTone }}">{{ $pLabel }}</span>
                            @if ($scheduled)
                                <button type="button" class="ac-icon-btn" data-ac-exam-edit title="Sửa lịch" aria-label="Sửa lịch">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.85 2.85 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/></svg>
                                </button>
                            @else
                                <button type="button" class="ac-btn ac-btn-blue ac-btn--sm" data-ac-exam-edit>Đặt lịch</button>
                            @endif
                        </div>
                        <form class="ac-inline-row" data-ac-exam-form action="{{ route('admin.courses.schedule.assessment.window', [$course->id, $assessment->id]) }}" hidden>
                            <label class="ac-inline-field"><small>Ngày mở</small><input type="date" name="open_date" class="ac-inline-input ac-inline-input--date" value="{{ $openDate }}"></label>
                            <label class="ac-inline-field"><small>Giờ mở</small><input type="text" name="open_time" class="ac-inline-input ac-inline-input--time" value="{{ $openTime }}" data-ac-time maxlength="5" placeholder="19:30"></label>
                            <label class="ac-inline-field"><small>Ngày đóng</small><input type="date" name="close_date" class="ac-inline-input ac-inline-input--date" value="{{ $closeDate }}"></label>
                            <label class="ac-inline-field"><small>Đóng lúc</small><input type="text" name="close_time" class="ac-inline-input ac-inline-input--time" value="{{ $closeTime }}" data-ac-time maxlength="5" placeholder="23:59"></label>
                            <span class="ac-inline-spacer"></span>
                            <div class="ac-inline-actions">
                                <button type="button" class="ac-btn ac-btn-outline ac-btn--sm" data-ac-exam-cancel>Hủy</button>
                                <button type="submit" class="ac-btn ac-btn-primary ac-btn--sm">Lưu lịch</button>
                            </div>
                            <div style="flex-basis:100%">
                                <p class="ac-mini-cal-warn" data-ac-exam-warn hidden></p>
                                <p class="ac-inline-note is-error" data-ac-exam-error hidden></p>
                            </div>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif
        <script type="application/json" id="acExamEvents">@json($examEvents)</script>

        @if ($testAssessments->isNotEmpty())
            <div class="ac-divider"></div>
            <h3 class="ac-section-title">Bài kiểm tra trong khóa · {{ $testAssessments->count() }}</h3>
            <div class="ac-table-wrap">
                <table class="ac-table">
                    <thead><tr><th>Bài kiểm tra</th><th>Khung giờ làm bài</th></tr></thead>
                    <tbody>
                        @foreach ($testAssessments as $assessment)
                            <tr>
                                <td style="vertical-align:top">
                                    <div class="ac-cell-primary">
                                        <strong>{{ $assessment->title }}</strong>
                                        <span class="ac-cell-code">{{ $assessment->assessmentKindLabel() }}</span>
                                    </div>
                                </td>
                                <td>
                                    <div class="js-assessment-slots" style="display:flex;flex-direction:column;gap:8px">
                                        @foreach ($assessment->slotModels() as $slot)
                                            @include('admin.courses.partials.schedule-assessment-slot-row', ['course' => $course, 'assessment' => $assessment, 'slot' => $slot])
                                        @endforeach
                                    </div>
                                    <button type="button" class="js-assessment-slot-add ac-btn ac-btn-ghost ac-btn--sm" style="margin-top:8px" data-url="{{ route('admin.courses.schedule.assessmentSlots.store', [$course->id, $assessment->id]) }}">+ Thêm khung giờ</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endif
