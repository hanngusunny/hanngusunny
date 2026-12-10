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

    public function shift(Request $request, int $id): RedirectResponse
    {
        $course = $this->guardActiveCourse($id);
        if ($course instanceof RedirectResponse || $course instanceof JsonResponse) {
            return $course;
        }

        $fromSessionId = (int) $request->input('from_session_id', 0);
        $shiftDate = trim((string) $request->input('shift_date', ''));
        if ($fromSessionId <= 0) {
            return redirect()->route('admin.courses.show', ['id' => $id, 'tab' => 'schedule'])
                ->with('error', 'Vui lòng chọn buổi học bắt đầu lùi.');
        }

        $result = $this->schedule->shiftSessionsFrom($course, $fromSessionId, $shiftDate);
        if (isset($result['error'])) {
            return redirect()->route('admin.courses.show', ['id' => $id, 'tab' => 'schedule'])
                ->with('error', $result['error']);
        }

        $updated = (int) ($result['updated'] ?? 0);
        if ($updated <= 0) {
            return redirect()->route('admin.courses.show', ['id' => $id, 'tab' => 'schedule'])
                ->with('error', 'Không có buổi học nào được cập nhật.');
        }

        return redirect()->route('admin.courses.show', ['id' => $id, 'tab' => 'schedule'])
            ->with('success', 'Đã lùi lịch từ buổi '.($result['from_session_no'] ?? '').' — cập nhật '.$updated.' buổi học theo lịch tuần.');
    }

    public function previewMakeup(Request $request, int $id): JsonResponse
    {
        $course = $this->guardActiveCourse($id);
        if ($course instanceof RedirectResponse || $course instanceof JsonResponse) {
            return response()->json(['ok' => false, 'message' => 'Không thể thêm buổi bù cho khóa học này.'], 422);
        }

        $data = $request->validate([
            'date' => ['required', 'date', 'after_or_equal:today'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
        ], [
            'date.after_or_equal' => 'Chỉ chọn ngày hôm nay trở đi.',
            'end_time.after' => 'Giờ kết thúc phải sau giờ bắt đầu.',
        ]);
        $plan = $this->makeupPlan($course, $data['date'], $data['start_time'], $data['end_time']);

        if (isset($plan['error'])) {
            return response()->json(['ok' => false, 'message' => $plan['error']], 422);
        }

        return response()->json([
            'ok' => true,
            'message' => $plan['message'],
            'changes' => $plan['changes'],
            'end_date' => $plan['end_date'],
        ]);
    }

    public function makeup(Request $request, int $id): RedirectResponse
    {
        $course = $this->guardActiveCourse($id);
        if ($course instanceof RedirectResponse || $course instanceof JsonResponse) {
            return redirect()->route('admin.courses.index')->with('error', 'Không thể thêm buổi bù cho khóa học này.');
        }

        $data = $request->validate([
            'date' => ['required', 'date', 'after_or_equal:today'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
        ], [
            'date.after_or_equal' => 'Chỉ chọn ngày hôm nay trở đi.',
            'end_time.after' => 'Giờ kết thúc phải sau giờ bắt đầu.',
        ]);
        $plan = $this->makeupPlan($course, $data['date'], $data['start_time'], $data['end_time']);

        if (isset($plan['error'])) {
            return redirect()->route('admin.courses.show', [
                'id' => $id,
                'tab' => 'schedule',
                'month' => substr($data['date'], 0, 7),
            ])->withInput()->with('error', $plan['error']);
        }

        DB::transaction(function () use ($plan, $data): void {
            foreach ($plan['changes'] as $index => $change) {
                $session = CourseSession::query()->findOrFail($change['id']);
                $payload = ['session_date' => $change['date']];
                if ($index === 0) {
                    $payload['start_time'] = $data['start_time'];
                    $payload['end_time'] = $data['end_time'];
                    $payload['is_makeup'] = true;
                }
                $session->update($payload);
            }
        });

        $this->rooms->ensure($course->fresh() ?? $course);

        return redirect()->route('admin.courses.show', [
            'id' => $id,
            'tab' => 'schedule',
            'month' => substr($data['date'], 0, 7),
        ])->with('success', $plan['message']);
    }

    /** @return array{error?: string, changes?: list<array{id: int, title: string, old_date: string, date: string, makeup: bool}>, end_date?: string, message?: string} */
    private function makeupPlan(Course $course, string $date, string $startTime, string $endTime): array
    {
        $sessions = $course->sessions()->whereNotNull('session_date')->get()
            ->sortBy(static fn (CourseSession $session): string => $session->dateForInput())
            ->values();
        $sameDay = $sessions->first(static fn (CourseSession $session): bool => $session->dateForInput() === $date);
        if ($sameDay) {
            return ['error' => 'Ngày này đã có buổi học. Hãy chọn một ngày trống trong tuần.'];
        }

        $weekdays = $this->schedule->resolveWeekdaysForCourse($course, $sessions->all());
        $dateObject = new \DateTimeImmutable($date);
        if (in_array((int) $dateObject->format('w'), $weekdays, true)) {
            $labels = $this->schedule->formatWeekdayLabels($weekdays);
            return ['error' => "Ngày đã chọn trùng lịch học của lớp ({$labels}). Hãy chọn ngày trống trong tuần."];
        }

        $targetIndex = $sessions->search(static fn (CourseSession $session): bool => $session->dateForInput() > $date);
        if ($targetIndex === false) {
            return ['error' => 'Không còn buổi học sắp tới để chuyển sang ngày bù.'];
        }
        $target = $sessions[$targetIndex];
        $targetDate = $target->dateForInput();
        $targetWeek = (new \DateTimeImmutable($targetDate))->format('o-W');
        if ($dateObject->format('o-W') !== $targetWeek) {
            return ['error' => 'Chọn ngày trống trong cùng tuần với buổi học sắp tới.'];
        }

        if ($weekdays === []) {
            return ['error' => 'Chưa có lịch học tuần cố định để dồn các buổi sau.'];
        }

        $changes = [[
            'id' => (int) $target->id,
            'title' => (string) $target->title,
            'old_date' => $targetDate,
            'date' => $date,
            'makeup' => true,
        ]];
        $previousDate = $date;
        foreach ($sessions->slice($targetIndex + 1) as $session) {
            $nextDate = $this->nextScheduledDate($previousDate, $weekdays);
            $changes[] = [
                'id' => (int) $session->id,
                'title' => (string) $session->title,
                'old_date' => $session->dateForInput(),
                'date' => $nextDate,
                'makeup' => false,
            ];
            $previousDate = $nextDate;
        }

        foreach ($changes as $index => $change) {
            $session = $sessions->firstWhere('id', $change['id']);
            $sessionStart = $index === 0 ? $startTime : $session->timeForInput($session->start_time);
            $sessionEnd = $index === 0 ? $endTime : $session->timeForInput($session->end_time);
            if ($this->teacherHasScheduleConflict($course, $change['date'], $sessionStart, $sessionEnd)) {
                return ['error' => "Giáo viên đã có lớp khác vào ngày {$change['date']} trong khung giờ này."];
            }
        }

        $lastDate = $changes === [] ? $date : $changes[count($changes) - 1]['date'];
        $makeupDateLabel = $dateObject->format('d/m/Y');
        $movedCount = max(0, count($changes) - 1);
        $message = "Đã thêm buổi bù {$makeupDateLabel} · {$target->title}";
        if ($movedCount > 0) {
            $message .= " · {$movedCount} buổi sau đã dồn lên";
        }
        $message .= ' · khóa kết thúc '.date('d/m/Y', strtotime($lastDate)).'.';

        return [
            'changes' => $changes,
            'end_date' => $lastDate,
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

        return $this->scheduleReply($request, $id, 'Đã lưu thời gian buổi học.');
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
        if ($end <= $start) {
            return 'Giờ kết thúc phải sau giờ bắt đầu.';
        }
        if ($this->teacherHasScheduleConflict($course, $date, $start, $end)) {
            return 'Giáo viên đã có lớp khác trong khung giờ này. Hãy chọn ngày hoặc giờ khác.';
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
        $payload = ['record_video_url' => $record !== '' ? $record : null];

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
