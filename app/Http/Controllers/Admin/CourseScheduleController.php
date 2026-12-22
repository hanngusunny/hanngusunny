<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\ManagesCourses;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateCourseExamSelectionRequest;
use App\Models\Course;
use App\Models\CourseAssessment;
use App\Models\CourseAssessmentSlot;
use App\Models\CourseSession;
use App\Services\CourseScheduleService;
use App\Services\OnlineRoomService;
use App\Services\ProgramCourseSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CourseScheduleController extends Controller
{
    use ManagesCourses;

    public function __construct(
        private CourseScheduleService $schedule,
        private OnlineRoomService $rooms,
        private ProgramCourseSyncService $sync,
    ) {
    }

    public function save(Request $request, int $id): RedirectResponse
    {
        $course = $this->guardActiveCourse($id);
        if ($course instanceof RedirectResponse || $course instanceof JsonResponse) {
            return $course;
        }

        $sessionError = $this->saveSessions($course, $request->input('sessions'));
        if ($sessionError !== null) {
            return $this->scheduleReply($request, $id, $sessionError, false);
        }
        $this->saveAssessments($course, $request->input('assessments'));
        if ($request->boolean('has_exam_selection')) {
            $this->sync->syncCourseExamSelectionByCourseIds(
                (int) $course->id,
                array_map('intval', (array) $request->input('selected_exam_ids', []))
            );
        }
        $this->rooms->ensure($course->fresh() ?? $course);
        $returnTab = in_array((string) $request->input('return_tab'), ['schedule', 'exams'], true)
            ? (string) $request->input('return_tab')
            : 'schedule';

        return redirect()
            ->route('admin.courses.show', ['id' => $id, 'tab' => $returnTab])
            ->with('success', 'Đã lưu thời gian học, bài kiểm tra và bài thi.');
    }

    public function updateExamSelection(UpdateCourseExamSelectionRequest $request, int $id): JsonResponse|RedirectResponse
    {
        $course = $this->guardActiveCourse($id);
        if ($course instanceof RedirectResponse || $course instanceof JsonResponse) {
            return $course;
        }

        $stats = $this->sync->syncCourseExamSelectionByCourseIds(
            (int) $course->id,
            array_map('intval', (array) $request->validated('selected_exam_ids', []))
        );

        $message = $stats['total'] > 0
            ? 'Đã cập nhật chọn bài thi ('.$stats['selected'].'/'.$stats['total'].' bài đang áp dụng).'
            : 'Khóa học chưa có bài thi nào để chọn.';

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'selected' => $stats['selected'],
                'total' => $stats['total'],
            ]);
        }

        return redirect()
            ->route('admin.courses.show', ['id' => $id, 'tab' => 'schedule'])
            ->with('success', $message);
    }

    public function sessionRows(Request $request, int $id): JsonResponse
    {
        $course = $this->findCourse($id);

        if ($course === null || ! $course->program_id || $course->isCancelled()) {
            return response()->json(['ok' => false, 'message' => 'Không tải được buổi học.'], 404);
        }

        $limit = min(50, max(10, (int) $request->query('limit', 30)));
        $offset = max(0, (int) $request->query('offset', 0));
        $month = trim((string) $request->query('month', ''));
        $search = trim((string) $request->query('q', ''));
        $query = $course->sessions();
        if (preg_match('/^\d{4}-\d{2}$/', $month)) {
            $query->whereYear('session_date', (int) substr($month, 0, 4))
                ->whereMonth('session_date', (int) substr($month, 5, 2));
        }
        if ($search !== '') {
            $numericSearch = (int) preg_replace('/^buổi\s*/iu', '', $search);
            $query->where(static function ($inner) use ($search, $numericSearch): void {
                $inner->where('title', 'like', "%{$search}%");
                if ($numericSearch > 0) {
                    $inner->orWhere('sort_order', $numericSearch);
                }
            });
        }
        $total = (clone $query)->count();
        $sessions = $query
            ->select(CourseSession::scheduleListColumns())
            ->skip($offset)
            ->take($limit)
            ->get();

        return response()->json([
            'ok' => true,
            'html' => view('admin.courses.partials.schedule-session-rows', [
                'sessions' => $sessions,
                'course' => $course,
                'indexStart' => $offset,
            ])->render(),
            'nextOffset' => $offset + $sessions->count(),
            'done' => ($offset + $sessions->count()) >= $total,
            'total' => $total,
        ]);
    }

    public function checkSessionConflict(Request $request, int $id): JsonResponse
    {
        $course = $this->guardActiveCourse($id);
        if ($course instanceof RedirectResponse || $course instanceof JsonResponse) {
            return response()->json(['ok' => false, 'message' => 'Không thể kiểm tra lịch cho khóa học này.'], 422);
        }

        $sessionId = (int) $request->query('session_id', 0);
        $date = trim((string) $request->query('session_date', ''));
        $startRaw = trim((string) $request->query('start_time', ''));
        $endRaw = trim((string) $request->query('end_time', ''));

        if ($date === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return response()->json(['ok' => false, 'field' => 'session_date', 'message' => 'Vui lòng chọn ngày học hợp lệ.'], 422);
        }

        $start = $this->schedule->normalizeClock($startRaw);
        $end = $this->schedule->normalizeClock($endRaw);
        if ($start === null) {
            return response()->json(['ok' => false, 'field' => 'start_time', 'message' => 'Nhập giờ bắt đầu theo định dạng 24h (HH:mm).'], 422);
        }
        if ($end === null) {
            return response()->json(['ok' => false, 'field' => 'end_time', 'message' => 'Nhập giờ kết thúc theo định dạng 24h (HH:mm).'], 422);
        }

        $startShort = substr($start, 0, 5);
        $endShort = substr($end, 0, 5);
        if ($end <= $start) {
            return response()->json([
                'ok' => false,
                'field' => 'end_time',
                'message' => "Giờ kết thúc phải sau giờ bắt đầu ({$startShort}).",
            ], 422);
        }

        $conflict = $this->schedule->findTeacherConflict($course, $date, $start, $end);
        if ($conflict !== null) {
            return response()->json([
                'ok' => false,
                'field' => 'session_date',
                'message' => $conflict['message'],
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'session_id' => $sessionId,
            'formatted_date' => $this->schedule->formatVietnameseDateLabel($date, true),
            'time_range' => "{$startShort} – {$endShort}",
        ]);
    }

    public function previewShift(Request $request, int $id): JsonResponse
    {
        $course = $this->guardActiveCourse($id);
        if ($course instanceof RedirectResponse || $course instanceof JsonResponse) {
            return response()->json(['ok' => false, 'message' => 'Không thể lùi lịch cho khóa học này.'], 422);
        }

        $fromSessionId = (int) $request->query('from_session_id', 0);
        $shiftDate = trim((string) $request->query('shift_date', ''));
        if ($fromSessionId <= 0 || $shiftDate === '') {
            return response()->json(['ok' => false, 'message' => 'Vui lòng chọn buổi học và ngày mới.'], 422);
        }

        $preview = $this->schedule->previewShiftSessionsFrom($course, $fromSessionId, $shiftDate);
        if (! $preview['ok']) {
            return response()->json([
                'ok' => false,
                'message' => $preview['error'] ?? 'Không thể xếp lịch với ngày đã chọn.',
            ], 422);
        }

        return response()->json($preview);
    }

    public function shift(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $course = $this->guardActiveCourse($id);
        if ($course instanceof RedirectResponse || $course instanceof JsonResponse) {
            return $course;
        }

        $fromSessionId = (int) $request->input('from_session_id', 0);
        $shiftDate = trim((string) $request->input('shift_date', ''));
        if ($fromSessionId <= 0) {
            return $this->scheduleReply($request, $id, 'Vui lòng chọn buổi học bắt đầu lùi.', false);
        }

        $result = $this->schedule->shiftSessionsFrom($course, $fromSessionId, $shiftDate);
        if (isset($result['error'])) {
            return $this->scheduleReply($request, $id, $result['error'], false);
        }

        $updated = (int) ($result['updated'] ?? 0);
        if ($updated <= 0) {
            return $this->scheduleReply($request, $id, 'Không có buổi học nào được cập nhật.', false);
        }

        $msg = 'Đã lùi lịch từ Buổi '.($result['from_session_no'] ?? '').' · '.$updated.' buổi học đã dời theo lịch tuần.';
        $firstNewMonth = isset($result['changes'][0]['date']) ? substr((string) $result['changes'][0]['date'], 0, 7) : null;

        if ($request->expectsJson() || $request->ajax()) {
            session()->flash('success', $msg);

            return response()->json([
                'ok' => true,
                'message' => $msg,
                'redirect_url' => route('admin.courses.show', array_filter([
                    'id' => $id,
                    'tab' => 'schedule',
                    'month' => $firstNewMonth,
                ])),
            ]);
        }

        return redirect()->route('admin.courses.show', array_filter([
            'id' => $id,
            'tab' => 'schedule',
            'month' => $firstNewMonth,
        ]))->with('success', $msg);
    }

    public function previewMakeup(Request $request, int $id): JsonResponse
    {
        $course = $this->guardActiveCourse($id);
        if ($course instanceof RedirectResponse || $course instanceof JsonResponse) {
            return response()->json(['ok' => false, 'message' => 'Không thể thêm buổi bù cho khóa học này.'], 422);
        }

        $date = trim((string) $request->query('date', ''));
        $startRaw = trim((string) $request->query('start_time', ''));
        $endRaw = trim((string) $request->query('end_time', ''));

        if ($date === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return response()->json(['ok' => false, 'field' => 'date', 'message' => 'Vui lòng chọn ngày học bù hợp lệ.'], 422);
        }
        $startNorm = $this->schedule->normalizeClock($startRaw);
        $endNorm = $this->schedule->normalizeClock($endRaw);
        if ($startNorm === null || $endNorm === null) {
            return response()->json(['ok' => false, 'field' => 'start_time', 'message' => 'Nhập giờ theo định dạng 24h (HH:mm).'], 422);
        }
        $startShort = substr($startNorm, 0, 5);
        $endShort = substr($endNorm, 0, 5);
        if ($endNorm <= $startNorm) {
            return response()->json([
                'ok' => false,
                'field' => 'end_time',
                'message' => "Giờ kết thúc phải sau giờ bắt đầu ({$startShort}).",
            ], 422);
        }

        $plan = $this->makeupPlan($course, $date, $startShort, $endShort);
        if (isset($plan['error'])) {
            return response()->json(['ok' => false, 'field' => 'date', 'message' => $plan['error']], 422);
        }

        return response()->json(array_merge(['ok' => true], $plan));
    }

    public function makeup(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $course = $this->guardActiveCourse($id);
        if ($course instanceof RedirectResponse || $course instanceof JsonResponse) {
            return $course;
        }

        $date = trim((string) $request->input('date', ''));
        $startNorm = $this->schedule->normalizeClock((string) $request->input('start_time', ''));
        $endNorm = $this->schedule->normalizeClock((string) $request->input('end_time', ''));

        if ($date === '' || $startNorm === null || $endNorm === null || $endNorm <= $startNorm) {
            $errMsg = ($startNorm !== null && $endNorm !== null && $endNorm <= $startNorm)
                ? 'Giờ kết thúc phải sau giờ bắt đầu ('.substr($startNorm, 0, 5).').'
                : 'Thông tin ngày giờ buổi bù chưa hợp lệ.';

            return $this->scheduleReply($request, $id, $errMsg, false);
        }

        $startShort = substr($startNorm, 0, 5);
        $endShort = substr($endNorm, 0, 5);
        $plan = $this->makeupPlan($course, $date, $startShort, $endShort);

        if (isset($plan['error'])) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['ok' => false, 'message' => $plan['error']], 422);
            }

            return redirect()->route('admin.courses.show', [
                'id' => $id,
                'tab' => 'schedule',
                'month' => substr($date, 0, 7),
            ])->withInput()->with('error', $plan['error']);
        }

        DB::transaction(function () use ($plan, $startShort, $endShort): void {
            foreach ($plan['changes'] as $index => $change) {
                $session = CourseSession::query()->findOrFail($change['id']);
                $payload = ['session_date' => $change['date']];
                if ($index === 0) {
                    $payload['start_time'] = $startShort.':00';
                    $payload['end_time'] = $endShort.':00';
                    $payload['is_makeup'] = true;
                }
                $session->update($payload);
            }
        });

        $this->rooms->ensure($course->fresh() ?? $course);
        $redirectUrl = route('admin.courses.show', [
            'id' => $id,
            'tab' => 'schedule',
            'month' => substr($date, 0, 7),
        ]);

        if ($request->expectsJson() || $request->ajax()) {
            session()->flash('success', $plan['message']);

            return response()->json([
                'ok' => true,
                'message' => $plan['message'],
                'redirect_url' => $redirectUrl,
            ]);
        }

        return redirect()->to($redirectUrl)->with('success', $plan['message']);
    }

    /** @return array<string, mixed> */
    private function makeupPlan(Course $course, string $date, string $startTime, string $endTime): array
    {
        $allOrdered = $course->sessions()->get()->values();
        $globalNos = [];
        foreach ($allOrdered as $gIdx => $gRow) {
            $globalNos[(int) $gRow->id] = $gIdx + 1;
        }

        $sessions = $allOrdered->filter(static fn (CourseSession $s): bool => $s->dateForInput() !== '')
            ->sortBy(static fn (CourseSession $session): string => $session->dateForInput())
            ->values();

        if ($sessions->isEmpty()) {
            return ['error' => 'Khóa học chưa có lịch buổi học để thêm buổi bù.'];
        }

        $weekdays = $this->schedule->resolveWeekdaysForCourse($course, $sessions->all());
        $emptyPhpDays = array_values(array_diff([1, 2, 3, 4, 5, 6, 0], $weekdays));
        $emptyLabels = $emptyPhpDays !== [] ? $this->schedule->formatWeekdayLabels($emptyPhpDays) : 'ngày khác';
        $pickedShort = $this->schedule->formatVietnameseDateLabel($date, false);

        $sameDay = $sessions->first(static fn (CourseSession $session): bool => $session->dateForInput() === $date);
        if ($sameDay) {
            return ['error' => "{$pickedShort} đã có lịch học của lớp · hãy chọn ngày trống trong tuần ({$emptyLabels})."];
        }

        $dateObject = new \DateTimeImmutable($date);
        if (in_array((int) $dateObject->format('w'), $weekdays, true)) {
            return ['error' => "{$pickedShort} đã có lịch học của lớp · hãy chọn ngày trống trong tuần ({$emptyLabels})."];
        }

        $lastEnded = $sessions->filter(static fn (CourseSession $s): bool => $s->livePhase() === 'ended')->last();
        if ($lastEnded && $date <= $lastEnded->dateForInput()) {
            $lastNo = $globalNos[(int) $lastEnded->id] ?? '';
            $lastLbl = $this->schedule->formatVietnameseDateLabel($lastEnded->dateForInput(), true);

            return ['error' => "Ngày bù phải sau Buổi {$lastNo} ({$lastLbl}) đã học."];
        }

        $targetIndex = $sessions->search(static fn (CourseSession $session): bool => $session->livePhase() !== 'ended' && $session->dateForInput() > $date);
        if ($targetIndex === false) {
            return ['error' => 'Không còn buổi học sắp tới phía sau ngày này để dồn lên buổi bù.'];
        }
        if ($weekdays === []) {
            return ['error' => 'Chưa có lịch học tuần cố định để dồn các buổi sau.'];
        }

        $oldLastDate = $sessions->last()->dateForInput();
        $target = $sessions[$targetIndex];
        $targetDate = $target->dateForInput();
        $targetNo = $globalNos[(int) $target->id] ?? ($targetIndex + 1);

        $changes = [[
            'id' => (int) $target->id,
            'session_no' => $targetNo,
            'title' => (string) $target->title,
            'old_date' => $targetDate,
            'date' => $date,
            'old_short_label' => $this->schedule->formatVietnameseDateLabel($targetDate, false),
            'new_full_label' => $this->schedule->formatVietnameseDateLabel($date, true).' (bù)',
            'makeup' => true,
        ]];

        $previousDate = $date;
        foreach ($sessions->slice($targetIndex + 1) as $session) {
            $nextDate = $this->nextScheduledDate($previousDate, $weekdays);
            $sNo = $globalNos[(int) $session->id] ?? 0;
            $changes[] = [
                'id' => (int) $session->id,
                'session_no' => $sNo,
                'title' => (string) $session->title,
                'old_date' => $session->dateForInput(),
                'date' => $nextDate,
                'old_short_label' => $this->schedule->formatVietnameseDateLabel($session->dateForInput(), false),
                'new_full_label' => $this->schedule->formatVietnameseDateLabel($nextDate, true),
                'makeup' => false,
            ];
            $previousDate = $nextDate;
        }

        foreach ($changes as $index => $change) {
            $session = $sessions->firstWhere('id', $change['id']);
            $sessionStart = $index === 0 ? $startTime : ($session?->timeForInput($session->start_time) ?: $startTime);
            $sessionEnd = $index === 0 ? $endTime : ($session?->timeForInput($session->end_time) ?: $endTime);
            $conflict = $this->schedule->findTeacherConflict($course, $change['date'], $sessionStart, $sessionEnd);
            if ($conflict !== null) {
                return ['error' => 'Buổi '.$change['session_no'].' ('.$this->schedule->formatVietnameseDateLabel($change['date'], true).'): '.$conflict['message']];
            }
        }

        $lastDate = $changes[count($changes) - 1]['date'];
        $endDateFormatted = date('d/m/Y', strtotime($lastDate));
        $oldEndDdMm = $oldLastDate !== '' ? date('d/m', strtotime($oldLastDate)) : '';
        $newEndDdMm = date('d/m', strtotime($lastDate));
        $movedNos = array_map(static fn (array $c): int => (int) $c['session_no'], $changes);
        $movedNosText = count($movedNos) > 3
            ? ('Buổi '.$movedNos[0].' – '.end($movedNos))
            : ('Buổi '.implode(', ', $movedNos));

        $previewNote = "Buổi bù {$pickedShort} nhận nội dung Buổi {$targetNo} · {$target->title} + BTVN"
            .(count($changes) > 1 ? ' · '.(count($changes) - 1).' buổi sau dồn lên' : '')
            .($oldEndDdMm !== '' ? " · ngày kết thúc khóa {$oldEndDdMm} → {$newEndDdMm}." : '.');

        $message = "Đã thêm buổi bù {$pickedShort} · {$movedNosText} dồn lên · khóa kết thúc {$endDateFormatted}.";

        return [
            'changes' => $changes,
            'makeup_short_label' => $pickedShort,
            'time_range' => "{$startTime} – {$endTime}",
            'old_end_date' => $oldLastDate,
            'end_date' => $lastDate,
            'end_date_formatted' => $endDateFormatted,
            'preview_note' => $previewNote,
            'message' => $message,
        ];
    }

    /** @param list<int> $weekdays */
    private function nextScheduledDate(string $date, array $weekdays): string
    {
        $candidate = new \DateTimeImmutable($date);
        for ($day = 0; $day < 14; $day++) {
            $candidate = $candidate->modify('+1 day');
            if (in_array((int) $candidate->format('w'), $weekdays, true)) {
                return $candidate->format('Y-m-d');
            }
        }

        return $candidate->format('Y-m-d');
    }

    private function teacherHasScheduleConflict(Course $course, string $date, string $start, string $end): bool
    {
        if ($start === '' || $end === '') {
            return false;
        }
        $teacherId = (int) $course->teacher_id;

        return CourseSession::query()
            ->whereDate('session_date', $date)
            ->where('status', '!=', 'cancelled')
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start)
            ->where('course_id', '!=', $course->id)
            ->whereHas('course', static function ($query) use ($teacherId): void {
                $query->where('teacher_id', $teacherId)
                    ->where('status', Course::STATUS_ACTIVE)
                    ->where('is_hidden', false);
            })
            ->exists();
    }

    public function updateSession(Request $request, int $id, int $sessionId): RedirectResponse|JsonResponse
    {
        $course = $this->guardActiveCourse($id);
        if ($course instanceof RedirectResponse || $course instanceof JsonResponse) {
            return $course;
        }

        $sessionData = $request->only(['session_date', 'start_time', 'end_time', 'record_video_url']);
        $sessionError = $this->sessionScheduleError($course, $sessionId, $sessionData);
        if ($sessionError !== null) {
            return $this->scheduleReply($request, $id, $sessionError, false);
        }
        if (! $this->applySessionUpdate($course, $sessionId, $sessionData)) {
            return $this->scheduleReply($request, $id, 'Không tìm thấy buổi học.', false);
        }

        $this->rooms->ensure($course->fresh() ?? $course);
        $orderedIds = $course->sessions()->pluck('course_sessions.id')->map(static fn ($v): int => (int) $v)->values()->all();
        $pos = array_search($sessionId, $orderedIds, true);
        $sessionNo = $pos !== false ? ($pos + 1) : '';
        $msg = $sessionNo !== ''
            ? "Đã lưu lịch buổi {$sessionNo} · đã thông báo cho học viên và giáo viên."
            : 'Đã lưu thời gian buổi học.';

        return $this->scheduleReply($request, $id, $msg);
    }

    public function saveAssessmentWindow(Request $request, int $id, int $assessmentId): RedirectResponse|JsonResponse
    {
        $course = $this->guardActiveCourse($id);
        if ($course instanceof RedirectResponse || $course instanceof JsonResponse) {
            return $course;
        }

        $assessment = $this->findCourseAssessment($course, $assessmentId);
        if (! $assessment) {
            return $this->scheduleReply($request, $id, 'Không tìm thấy bài thi.', false);
        }

        $openDate = trim((string) $request->input('open_date', ''));
        $openTimeNorm = $this->schedule->normalizeClock((string) $request->input('open_time', ''));
        $closeDate = trim((string) $request->input('close_date', '')) ?: $openDate;
        $closeTimeNorm = $this->schedule->normalizeClock((string) $request->input('close_time', ''));

        if ($openDate === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $openDate) !== 1 || $openTimeNorm === null) {
            return $this->scheduleReply($request, $id, 'Vui lòng nhập đầy đủ ngày mở và giờ mở (24h).', false);
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $closeDate) !== 1 || $closeTimeNorm === null) {
            return $this->scheduleReply($request, $id, 'Vui lòng nhập đầy đủ ngày đóng và giờ đóng (24h).', false);
        }

        $openShort = substr($openTimeNorm, 0, 5);
        $closeShort = substr($closeTimeNorm, 0, 5);
        $openTs = strtotime($openDate.' '.$openTimeNorm);
        $closeTs = strtotime($closeDate.' '.$closeTimeNorm);

        if ($openTs === false || $closeTs === false || $closeTs <= $openTs) {
            return $this->scheduleReply($request, $id, 'Thời gian đóng bài thi phải sau thời gian mở.', false);
        }

        $startDay = new \DateTimeImmutable($openDate);
        $endDay = new \DateTimeImmutable($closeDate);
        $diffDays = (int) $startDay->diff($endDay)->format('%a');
        if ($diffDays > 30) {
            return $this->scheduleReply($request, $id, 'Khung giờ mở bài thi tối đa 30 ngày.', false);
        }

        DB::transaction(function () use ($assessment, $startDay, $diffDays, $openTimeNorm, $closeTimeNorm): void {
            $assessment->slots()->delete();

            if ($diffDays === 0) {
                $assessment->slots()->create([
                    'slot_date' => $startDay->format('Y-m-d'),
                    'start_time' => $openTimeNorm,
                    'end_time' => $closeTimeNorm,
                    'sort_order' => 1,
                ]);
            } else {
                for ($d = 0; $d <= $diffDays; $d++) {
                    $cur = $startDay->modify("+{$d} day")->format('Y-m-d');
                    $sTime = $d === 0 ? $openTimeNorm : '00:00:00';
                    $eTime = $d === $diffDays ? $closeTimeNorm : '23:59:00';
                    $assessment->slots()->create([
                        'slot_date' => $cur,
                        'start_time' => $sTime,
                        'end_time' => $eTime,
                        'sort_order' => $d + 1,
                    ]);
                }
            }

            $assessment->update(['is_selected' => true]);
            $assessment->unsetRelation('slots');
            $assessment->syncScheduleFromSlots();
        });

        $openDm = date('d/m', $openTs);
        $closeDmy = date('d/m/Y', $closeTs);
        $windowLabel = $openDate === $closeDate
            ? "{$openShort} → {$closeShort} · {$closeDmy}"
            : "{$openShort} · {$openDm} → {$closeShort} · {$closeDmy}";

        $msg = "Đã đặt lịch {$assessment->title} · mở {$windowLabel}.";

        if ($request->expectsJson() || $request->ajax()) {
            session()->flash('success', $msg);

            return response()->json([
                'ok' => true,
                'message' => $msg,
                'window_label' => $windowLabel,
                'redirect_url' => route('admin.courses.show', ['id' => $id, 'tab' => 'exams']),
            ]);
        }

        return redirect()
            ->route('admin.courses.show', ['id' => $id, 'tab' => 'exams'])
            ->with('success', $msg);
    }

    public function updateAssessment(Request $request, int $id, int $assessmentId): RedirectResponse|JsonResponse
    {
        $course = $this->guardActiveCourse($id);
        if ($course instanceof RedirectResponse || $course instanceof JsonResponse) {
            return $course;
        }

        if (! $this->applyAssessmentUpdate($course, $assessmentId, $request->only(['assessment_date', 'start_time', 'end_time']))) {
            return $this->scheduleReply($request, $id, 'Không tìm thấy bài kiểm tra.', false);
        }

        return $this->scheduleReply($request, $id, 'Đã lưu thời gian bài kiểm tra.');
    }

    public function storeAssessmentSlot(Request $request, int $id, int $assessmentId): JsonResponse
    {
        $course = $this->guardActiveCourse($id);
        if ($course instanceof RedirectResponse || $course instanceof JsonResponse) {
            return $course instanceof JsonResponse
                ? $course
                : response()->json(['ok' => false, 'message' => 'Không tìm thấy khóa học.'], 422);
        }

        $assessment = $this->findCourseAssessment($course, $assessmentId);
        if (! $assessment) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy bài kiểm tra.'], 422);
        }

        $slot = $assessment->slots()->create([
            'slot_date' => null,
            'start_time' => null,
            'end_time' => null,
            'sort_order' => ((int) $assessment->slots()->max('sort_order')) + 1,
        ]);
        $assessment->unsetRelation('slots');
        $assessment->syncScheduleFromSlots();

        return response()->json([
            'ok' => true,
            'message' => 'Đã thêm khung giờ.',
            'html' => view('admin.courses.partials.schedule-assessment-slot-row', [
                'course' => $course,
                'assessment' => $assessment,
                'slot' => $slot,
            ])->render(),
        ]);
    }

    public function updateAssessmentSlot(Request $request, int $id, int $assessmentId, int $slotId): RedirectResponse|JsonResponse
    {
        $course = $this->guardActiveCourse($id);
        if ($course instanceof RedirectResponse || $course instanceof JsonResponse) {
            return $course;
        }

        $slot = $this->findCourseAssessmentSlot($course, $assessmentId, $slotId);
        if (! $slot) {
            return $this->scheduleReply($request, $id, 'Không tìm thấy khung giờ.', false);
        }

        $this->applySlotUpdate($slot, $request->only(['slot_date', 'start_time', 'end_time']));
        $slot->assessment?->unsetRelation('slots');
        $slot->assessment?->syncScheduleFromSlots();

        return $this->scheduleReply($request, $id, 'Đã lưu khung giờ bài kiểm tra.');
    }

    public function destroyAssessmentSlot(Request $request, int $id, int $assessmentId, int $slotId): JsonResponse
    {
        $course = $this->guardActiveCourse($id);
        if ($course instanceof RedirectResponse || $course instanceof JsonResponse) {
            return $course instanceof JsonResponse
                ? $course
                : response()->json(['ok' => false, 'message' => 'Không tìm thấy khóa học.'], 422);
        }

        $slot = $this->findCourseAssessmentSlot($course, $assessmentId, $slotId);
        if (! $slot) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy khung giờ.'], 422);
        }

        $assessment = $slot->assessment;
        $slot->delete();
        $assessment?->unsetRelation('slots');
        $assessment?->syncScheduleFromSlots();

        return response()->json(['ok' => true, 'message' => 'Đã xóa khung giờ.']);
    }

    private function guardActiveCourse(int $id): Course|RedirectResponse|JsonResponse
    {
        $course = $this->findCourse($id);
        if (! $course) {
            return $this->scheduleGuardFail(request(), 'Không tìm thấy khóa học.', route('admin.courses.index'));
        }
        if (! $course->program_id) {
            return $this->scheduleGuardFail(
                request(),
                'Khóa học chưa gắn chương trình.',
                route('admin.courses.show', ['id' => $id, 'tab' => 'info'])
            );
        }
        if ($course->isCancelled()) {
            if (request()->expectsJson() || request()->ajax()) {
                return response()->json(['ok' => false, 'message' => 'Khóa học đã hủy.'], 422);
            }

            return $this->cancelledRedirect($course);
        }

        return $course;
    }

    private function scheduleGuardFail(Request $request, string $message, string $redirectUrl): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['ok' => false, 'message' => $message], 422);
        }

        return redirect()->to($redirectUrl)->with('error', $message);
    }

    private function scheduleReply(Request $request, int $courseId, string $message, bool $ok = true): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['ok' => $ok, 'message' => $message], $ok ? 200 : 422);
        }

        $redirect = redirect()->route('admin.courses.show', ['id' => $courseId, 'tab' => 'schedule']);

        return $ok ? $redirect->with('success', $message) : $redirect->with('error', $message);
    }

    private function saveSessions(Course $course, mixed $rows): ?string
    {
        if (! is_array($rows)) {
            return null;
        }

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $sessionId = (int) ($row['id'] ?? 0);
            if ($sessionId > 0) {
                $error = $this->sessionScheduleError($course, $sessionId, $row);
                if ($error !== null) {
                    return $error;
                }
            }
        }

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $sessionId = (int) ($row['id'] ?? 0);
            if ($sessionId > 0) {
                $this->applySessionUpdate($course, $sessionId, $row);
            }
        }

        return null;
    }

    /** @param array<string, mixed> $data */
    private function sessionScheduleError(Course $course, int $sessionId, array $data): ?string
    {
        $session = CourseSession::query()
            ->where('course_id', $course->id)
            ->whereKey($sessionId)
            ->where('status', '!=', 'cancelled')
            ->first();
        if (! $session) {
            return 'Không tìm thấy buổi học.';
        }

        $date = trim((string) ($data['session_date'] ?? ''));
        $start = $this->schedule->normalizeClock((string) ($data['start_time'] ?? ''));
        $end = $this->schedule->normalizeClock((string) ($data['end_time'] ?? ''));
        if ($date === '' || $start === null || $end === null) {
            return null;
        }
        if ($date === $session->dateForInput()
            && substr($start, 0, 5) === $session->timeForInput($session->start_time)
            && substr($end, 0, 5) === $session->timeForInput($session->end_time)) {
            return null;
        }
        if ($session->livePhase() === 'ended') {
            return 'Buổi đã học bị khóa · không thể sửa thời gian.';
        }
        if ($end <= $start) {
            return 'Giờ kết thúc phải sau giờ bắt đầu ('.substr($start, 0, 5).').';
        }
        $conflict = $this->schedule->findTeacherConflict($course, $date, $start, $end);
        if ($conflict !== null) {
            return $conflict['message'];
        }

        return null;
    }

    private function saveAssessments(Course $course, mixed $rows): void
    {
        if (! is_array($rows)) {
            return;
        }

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $assessmentId = (int) ($row['id'] ?? 0);
            if ($assessmentId > 0) {
                $this->applyAssessmentUpdate($course, $assessmentId, $row);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function applySessionUpdate(Course $course, int $sessionId, array $data): bool
    {
        $session = CourseSession::query()
            ->where('course_id', $course->id)
            ->whereKey($sessionId)
            ->where('status', '!=', 'cancelled')
            ->first();

        if (! $session) {
            return false;
        }

        $date = trim((string) ($data['session_date'] ?? ''));
        $record = trim((string) ($data['record_video_url'] ?? ''));
        $payload = [
            'record_video_url' => $record !== '' ? $record : null,
            'record_videos' => $record !== ''
                ? json_encode([[
                    'id' => 'rec_'.$session->id,
                    'title' => 'Video record · '.$session->title,
                    'url' => $record,
                    'source_type' => 'link',
                    'duration' => '',
                ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null,
        ];

        if ($date === '') {
            $session->update(array_merge($payload, [
                'session_date' => null,
                'start_time' => null,
                'end_time' => null,
            ]));

            return true;
        }

        $startTime = $this->schedule->normalizeClock((string) ($data['start_time'] ?? ''));
        if ($startTime === null) {
            $session->update($payload);

            return true;
        }

        $session->update(array_merge($payload, [
            'session_date' => $date,
            'start_time' => $startTime,
            'end_time' => $this->schedule->normalizeClock((string) ($data['end_time'] ?? '')),
        ]));

        return true;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function applyAssessmentUpdate(Course $course, int $assessmentId, array $data): bool
    {
        $assessment = CourseAssessment::query()
            ->where('course_id', $course->id)
            ->whereKey($assessmentId)
            ->where('status', '!=', 'cancelled')
            ->first();

        if (! $assessment) {
            return false;
        }

        if (! array_key_exists('assessment_date', $data)) {
            return true;
        }

        if ($assessment->slots()->exists()) {
            return true;
        }

        $date = trim((string) ($data['assessment_date'] ?? ''));
        if ($date === '') {
            $assessment->update([
                'assessment_date' => null,
                'start_time' => null,
                'end_time' => null,
            ]);

            return true;
        }

        $startTime = $this->schedule->normalizeClock((string) ($data['start_time'] ?? ''));
        if ($startTime === null) {
            return true;
        }

        $assessment->slots()->create([
            'slot_date' => $date,
            'start_time' => $startTime,
            'end_time' => $this->schedule->normalizeClock((string) ($data['end_time'] ?? '')),
            'sort_order' => 1,
        ]);
        $assessment->unsetRelation('slots');
        $assessment->syncScheduleFromSlots();

        return true;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function applySlotUpdate(CourseAssessmentSlot $slot, array $data): void
    {
        $date = trim((string) ($data['slot_date'] ?? ''));
        if ($date === '') {
            $slot->update([
                'slot_date' => null,
                'start_time' => null,
                'end_time' => null,
            ]);

            return;
        }

        $startTime = $this->schedule->normalizeClock((string) ($data['start_time'] ?? ''));
        $slot->update([
            'slot_date' => $date,
            'start_time' => $startTime,
            'end_time' => $this->schedule->normalizeClock((string) ($data['end_time'] ?? '')),
        ]);
    }

    private function findCourseAssessment(Course $course, int $assessmentId): ?CourseAssessment
    {
        return CourseAssessment::query()
            ->where('course_id', $course->id)
            ->whereKey($assessmentId)
            ->where('status', '!=', 'cancelled')
            ->first();
    }

    private function findCourseAssessmentSlot(Course $course, int $assessmentId, int $slotId): ?CourseAssessmentSlot
    {
        return CourseAssessmentSlot::query()
            ->whereKey($slotId)
            ->where('course_assessment_id', $assessmentId)
            ->whereHas('assessment', function ($query) use ($course) {
                $query->where('course_id', $course->id)->where('status', '!=', 'cancelled');
            })
            ->first();
    }
}
