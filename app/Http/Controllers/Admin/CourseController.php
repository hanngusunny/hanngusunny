<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\ManagesCourses;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCourseRequest;
use App\Http\Requests\Admin\UpdateCourseRequest;
use App\Models\Course;
use App\Models\CourseAssessment;
use App\Models\CourseMember;
use App\Models\CourseSession;
use App\Models\CourseMonthlyEvaluation;
use App\Models\StudyProgramAssessment;
use App\Services\CourseAdminExtrasService;
use App\Services\CourseMemberService;
use App\Services\CourseScheduleService;
use App\Services\OnlineRoomService;
use App\Services\ProgramCourseSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class CourseController extends Controller
{
    use ManagesCourses;

    public function __construct(
        private ProgramCourseSyncService $sync,
        private CourseScheduleService $schedule,
        private CourseMemberService $members,
        private OnlineRoomService $rooms,
        private CourseAdminExtrasService $extras,
    ) {
    }

    public function index(Request $request): View
    {
        $scheduleMode = $request->query('view') === 'schedule';
        $filters = [
            'search' => trim((string) $request->query('q', '')),
            'status' => trim((string) $request->query('status', '')),
            'program_id' => (int) $request->query('program_id', 0),
            'visibility' => trim((string) $request->query('visibility', '')),
        ];

        $courses = Course::query()
            ->forAdmin($filters)
            ->with(['teacher', 'program'])
            ->withCount([
                'activeMembers as active_members_count',
                'members as members_count',
                'sessions',
            ])
            ->orderByRaw("CASE status WHEN 'active' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('admin.courses.index', [
            'courses' => $courses,
            'filters' => $filters,
            'programFilters' => \App\Models\StudyProgram::query()->orderBy('title')->get(['id', 'title']),
            'scheduleService' => $this->schedule,
            'scheduleMode' => $scheduleMode,
        ]);
    }

    public function create(): View
    {
        $programs = $this->programOptions();

        return view('admin.courses.create', [
            'teachers' => $this->teacherOptions(),
            'programs' => $programs,
            'programExamsMap' => $this->programExamsMap($programs),
            'selectedProgramExamIds' => old('has_exam_selection')
                ? array_map('intval', (array) old('selected_exam_ids', []))
                : null,
            'weekdayOptions' => $this->schedule->weekdayOptions(),
            'selectedDays' => old('weekly_days', []),
            'scheduleService' => $this->schedule,
        ]);
    }

    public function store(StoreCourseRequest $request): RedirectResponse
    {
        $scheduleFields = $this->schedule->collectFields($request->all());
        $programId = (int) ($request->validated('program_id') ?: 0);

        $course = Course::query()->create(array_merge([
            'title' => $request->validated('title'),
            'description' => $request->validated('description'),
            'teacher_id' => (int) $request->validated('teacher_id'),
            'program_id' => $programId > 0 ? $programId : null,
            'status' => Course::STATUS_ACTIVE,
        ], $scheduleFields));

        if ($programId > 0) {
            $this->sync->syncProgramToCourse($programId);
            if ($request->boolean('has_exam_selection')) {
                $this->sync->syncCourseExamSelectionByProgramIds(
                    (int) $course->id,
                    array_map('intval', (array) $request->validated('selected_exam_ids', []))
                );
            }
        }

        $applied = $this->schedule->applyIfConfigured($course->fresh() ?? $course, $scheduleFields);
        $message = $programId > 0
            ? 'Đã tạo khóa học. Tiếp theo: kiểm tra thời gian học và thêm học viên.'
            : 'Đã tạo khóa học. Tiếp theo: thêm học viên.';

        if ($applied > 0) {
            $message .= ' Đã xếp lịch '.$applied.' buổi học theo lịch tuần.';
        }

        return redirect()
            ->route('admin.courses.show', ['id' => $course->id, 'tab' => $programId > 0 ? 'schedule' : 'members'])
            ->with('success', $message);
    }

    public function show(Request $request, int $id): View|RedirectResponse
    {
        $course = $this->findCourse($id);
        if (! $course) {
            return redirect()->route('admin.courses.index')->with('error', 'Không tìm thấy khóa học.');
        }

        $tab = (string) $request->query('tab', 'info');
        $allowed = array_merge(['info', 'members', 'schedule', 'exams'], $this->extras->extraTabs());
        if (! in_array($tab, $allowed, true)) {
            $tab = 'info';
        }

        if ($course->isCancelled() && $tab !== 'info') {
            return redirect()->route('admin.courses.show', ['id' => $course->id, 'tab' => 'info']);
        }

        if (in_array($tab, ['schedule', 'exams'], true) && ! $course->program_id) {
            return redirect()
                ->route('admin.courses.show', ['id' => $course->id, 'tab' => 'info'])
                ->with('error', 'Khóa học chưa gắn chương trình — không thể quản lý lịch học hoặc bài thi.');
        }

        $course->load(['teacher', 'program', 'room']);
        $course->loadCount(['activeMembers as active_members_count', 'sessions', 'assessments']);

        $programs = $this->programOptions($course->program_id ? (int) $course->program_id : null);
        $data = [
            'course' => $course,
            'tab' => $tab,
            'teachers' => $this->teacherOptions(),
            'programs' => $programs,
            'programExamsMap' => $this->programExamsMap($programs),
            'selectedProgramExamIds' => old('has_exam_selection')
                ? array_map('intval', (array) old('selected_exam_ids', []))
                : $this->selectedProgramExamIdsForCourse($course),
            'weekdayOptions' => $this->schedule->weekdayOptions(),
            'selectedDays' => old('weekly_days', $this->schedule->decodeWeekdaysForForm($course->weekly_schedule_days)),
            'scheduleService' => $this->schedule,
        ];

        if ($tab === 'members') {
            $data['activeMembers'] = $course->activeMembers()->with('user')->get()->sortBy(fn ($row) => mb_strtolower($row->user?->name ?? ''));
            $data['pastMembers'] = $course->members()
                ->with('user')
                ->whereIn('status', [CourseMember::STATUS_LEFT, CourseMember::STATUS_COMPLETED])
                ->orderByRaw('COALESCE(completed_at, left_at, updated_at) DESC')
                ->get();
            $data['transferCourses'] = Course::query()
                ->where('status', Course::STATUS_ACTIVE)
                ->where('id', '!=', $course->id)
                ->orderBy('title')
                ->get();
        }

        if (in_array($tab, ['schedule', 'exams'], true)) {
            $this->sync->ensureMissingSessionsForCourse((int) $course->id, (int) $course->program_id);
            $this->sync->ensureMissingAssessmentsForCourse((int) $course->id, (int) $course->program_id);
            $course->unsetRelation('sessions');
            $course->unsetRelation('assessments');
            $assessments = $course->assessments()->with('slots')->get();
            $data['assessments'] = $assessments;
            $data['examAssessments'] = $assessments->filter(static fn (CourseAssessment $a): bool => $a->isExam())->values();
            $data['testAssessments'] = $assessments->filter(static fn (CourseAssessment $a): bool => ! $a->isExam())->values();
        }

        if ($tab === 'schedule') {
            $sessionChunk = 30;
            $sessionSearch = trim((string) $request->query('q', ''));
            $scheduleMonths = CourseSession::query()
                ->where('course_id', $course->id)
                ->where('status', '!=', 'cancelled')
                ->whereNotNull('session_date')
                ->select('session_date')
                ->distinct()
                ->orderByDesc('session_date')
                ->pluck('session_date')
                ->map(static fn ($date): string => substr((string) $date, 0, 7))
                ->unique()
                ->values();
            $scheduleMonth = (string) $request->query('month', '');
            if (! preg_match('/^\d{4}-\d{2}$/', $scheduleMonth)) {
                $nextDate = CourseSession::query()
                    ->where('course_id', $course->id)
                    ->where('status', '!=', 'cancelled')
                    ->whereDate('session_date', '>=', now()->toDateString())
                    ->orderBy('session_date')
                    ->value('session_date');
                $scheduleMonth = $nextDate
                    ? substr((string) $nextDate, 0, 7)
                    : (string) ($scheduleMonths->first() ?? now()->format('Y-m'));
            }

            $scheduleQuery = $course->sessions()->whereYear('session_date', (int) substr($scheduleMonth, 0, 4))
                ->whereMonth('session_date', (int) substr($scheduleMonth, 5, 2));
            if ($sessionSearch !== '') {
                $numericSearch = (int) preg_replace('/^buổi\s*/iu', '', $sessionSearch);
                $scheduleQuery->where(static function ($query) use ($sessionSearch, $numericSearch): void {
                    $query->where('title', 'like', "%{$sessionSearch}%");
                    if ($numericSearch > 0) {
                        $query->orWhere('sort_order', $numericSearch);
                    }
                });
            }
            $sessionTotal = (int) CourseSession::query()
                ->where('course_id', $course->id)
                ->where('status', '!=', 'cancelled')
                ->whereYear('session_date', (int) substr($scheduleMonth, 0, 4))
                ->whereMonth('session_date', (int) substr($scheduleMonth, 5, 2))
                ->when($sessionSearch !== '', static function ($query) use ($sessionSearch): void {
                    $numericSearch = (int) preg_replace('/^buổi\s*/iu', '', $sessionSearch);
                    $query->where(static function ($inner) use ($sessionSearch, $numericSearch): void {
                        $inner->where('title', 'like', "%{$sessionSearch}%");
                        if ($numericSearch > 0) {
                            $inner->orWhere('sort_order', $numericSearch);
                        }
                    });
                })
                ->count();
            $sessions = $scheduleQuery
                ->select(CourseSession::scheduleListColumns())
                ->limit($sessionChunk)
                ->get();
            $shiftSessions = $course->sessions()
                ->select(['course_sessions.id', 'course_sessions.title'])
                ->get();
            $weekdays = $this->schedule->resolveWeekdaysForCourse($course, $sessions->all());
            $data['course'] = $course;
            $data['sessions'] = $sessions;
            $data['shiftSessions'] = $shiftSessions;
            $data['sessionTotal'] = $sessionTotal;
            $data['sessionChunk'] = $sessionChunk;
            $data['sessionRowsUrl'] = route('admin.courses.schedule.sessions', [
                'id' => $course->id,
                'month' => $scheduleMonth,
                'q' => $sessionSearch,
            ]);
            $data['onlineRoom'] = $course->room;
            $data['weekdayLabels'] = $weekdays !== [] ? $this->schedule->formatWeekdayLabels($weekdays) : '';
            $data['scheduleMonth'] = $scheduleMonth;
            $data['scheduleMonths'] = $scheduleMonths;
            $data['scheduleSearch'] = $sessionSearch;
        }

        if ($tab === 'evaluations') {
            $data = array_merge($data, $this->extras->evaluations(
                $course,
                (string) ($request->query('tuan') ?: CourseMonthlyEvaluation::currentWeekKey())
            ));
        }

        if ($tab === 'practice') {
            $data = array_merge($data, $this->extras->practiceStats($course, max(0, (int) $request->query('buoi', 0))));
        }

        if ($tab === 'assessments') {
            $data = array_merge($data, $this->extras->assessmentResults($course, max(0, (int) $request->query('bai', 0))));
        }

        if ($tab === 'leave-requests') {
            $data = array_merge($data, $this->extras->leaveRequests($course));
        }

        if ($tab === 'homework') {
            $data = array_merge($data, $this->extras->homework($course));
        }

        return view('admin.courses.workspace', $data);
    }

    public function update(UpdateCourseRequest $request, int $id): RedirectResponse
    {
        $course = $this->findCourse($id);
        if (! $course) {
            return redirect()->route('admin.courses.index')->with('error', 'Không tìm thấy khóa học.');
        }
        if ($course->isCancelled()) {
            return $this->cancelledRedirect($course);
        }

        $oldProgramId = (int) ($course->program_id ?: 0);
        $oldTeacherId = (int) $course->teacher_id;
        $oldSchedule = [
            'schedule_start_date' => optional($course->schedule_start_date)?->format('Y-m-d'),
            'default_start_time' => $course->default_start_time,
            'default_end_time' => $course->default_end_time,
            'weekly_schedule_days' => $course->weekly_schedule_days,
        ];

        $scheduleFields = $this->schedule->collectFields($request->all());
        $programId = (int) ($request->validated('program_id') ?: 0);

        $course->fill(array_merge([
            'title' => $request->validated('title'),
            'description' => $request->validated('description'),
            'teacher_id' => (int) $request->validated('teacher_id'),
            'program_id' => $programId > 0 ? $programId : null,
        ], $scheduleFields));
        $course->save();

        if ($programId > 0) {
            if ($programId !== $oldProgramId) {
                $this->sync->syncProgramToCourse($programId);
            } else {
                $this->sync->ensureMissingAssessmentsForCourse((int) $course->id, $programId);
            }

            if ($request->boolean('has_exam_selection')) {
                $this->sync->syncCourseExamSelectionByProgramIds(
                    (int) $course->id,
                    array_map('intval', (array) $request->validated('selected_exam_ids', []))
                );
            }
        }

        $scheduleChanged = $oldSchedule !== [
            'schedule_start_date' => $scheduleFields['schedule_start_date'],
            'default_start_time' => $scheduleFields['default_start_time'],
            'default_end_time' => $scheduleFields['default_end_time'],
            'weekly_schedule_days' => $scheduleFields['weekly_schedule_days'],
        ];

        $applied = 0;
        if ($scheduleChanged) {
            $applied = $this->schedule->applyIfConfigured($course->fresh() ?? $course, $scheduleFields);
        }

        if ((int) $course->teacher_id !== $oldTeacherId && $course->online_room_id) {
            $this->rooms->syncSchedule($course->fresh(['sessions']) ?? $course);
        }

        $message = 'Đã cập nhật thông tin khóa học.';
        if ($applied > 0) {
            $message .= ' Đã xếp lịch '.$applied.' buổi học theo lịch tuần.';
        }

        return redirect()
            ->route('admin.courses.show', ['id' => $course->id, 'tab' => 'info'])
            ->with('success', $message);
    }

    public function cancel(int $id): RedirectResponse
    {
        $course = $this->findCourse($id);
        if (! $course) {
            return redirect()->route('admin.courses.index')->with('error', 'Không tìm thấy khóa học.');
        }
        if ($course->isCancelled()) {
            return redirect()->route('admin.courses.index')->with('error', 'Khóa học đã hủy trước đó.');
        }

        $course->update(['status' => Course::STATUS_CANCELLED]);
        $this->members->releaseActiveMembers($course);

        return redirect()->route('admin.courses.index')->with('success', 'Đã hủy khóa học. Học viên có thể tham gia khóa khác.');
    }

    public function toggleHidden(Request $request, int $id): RedirectResponse
    {
        $course = $this->findCourse($id);
        if (! $course) {
            return redirect()->route('admin.courses.index')->with('error', 'Không tìm thấy khóa học.');
        }
        if ($course->isCancelled()) {
            return redirect()->route('admin.courses.index')->with('error', 'Không thể ẩn hoặc hiện khóa học đã hủy.');
        }

        $course->update(['is_hidden' => ! $course->isHidden()]);
        CourseMember::clearMemberCache();

        return redirect()->route('admin.courses.index', array_filter([
            'q' => trim((string) $request->input('q', '')),
            'status' => trim((string) $request->input('status', '')),
            'program_id' => (int) $request->input('program_id', 0) ?: null,
            'visibility' => $course->isHidden() ? 'hidden' : 'visible',
            'view' => $request->input('view') === 'schedule' ? 'schedule' : null,
        ]))->with(
            'success',
            $course->isHidden()
                ? 'Đã ẩn lớp. Giáo viên và học viên không còn thấy lớp; dữ liệu được giữ nguyên.'
                : 'Đã hiện lại lớp.'
        );
    }

    public function destroy(int $id): RedirectResponse
    {
        $course = $this->findCourse($id);
        if (! $course) {
            return redirect()->route('admin.courses.index')->with('error', 'Không tìm thấy khóa học.');
        }
        if (! $course->canBeDeleted()) {
            return redirect()->route('admin.courses.index')->with('error', 'Chỉ xóa được khóa đã hủy hoặc khóa không có học viên.');
        }

        $this->deleteCourse($course);

        return redirect()->route('admin.courses.index')->with('success', 'Đã xóa khóa học.');
    }

    public function destroyEmpty(): RedirectResponse
    {
        $courses = Course::query()->withoutMembers()->get();

        if ($courses->isEmpty()) {
            return redirect()->route('admin.courses.index')->with('error', 'Không có khóa học nào thiếu học viên để xóa.');
        }

        $deleted = 0;

        DB::transaction(function () use ($courses, &$deleted) {
            foreach ($courses as $course) {
                $this->deleteCourse($course);
                $deleted++;
            }
        });

        return redirect()->route('admin.courses.index')->with('success', 'Đã xóa '.$deleted.' khóa học không có học viên.');
    }

    private function deleteCourse(Course $course): void
    {
        $roomId = $course->online_room_id ? (int) $course->online_room_id : null;
        $course->delete();
        $this->rooms->deleteIfUnused($roomId);
    }

    /**
     * @param  iterable<int, mixed>  $programs
     * @return array<string, list<array<string, mixed>>>
     */
    private function programExamsMap(iterable $programs): array
    {
        $programIds = [];
        foreach ($programs as $program) {
            $pid = (int) ($program->id ?? 0);
            if ($pid > 0) {
                $programIds[] = $pid;
            }
        }

        if ($programIds === []) {
            return [];
        }

        $query = StudyProgramAssessment::query()
            ->whereIn('program_id', $programIds)
            ->withCount('questions')
            ->orderBy('sort_order')
            ->orderBy('id');

        if (Schema::hasColumn('study_program_assessments', 'assessment_kind')) {
            $query->where('assessment_kind', StudyProgramAssessment::KIND_EXAM);
        }

        $map = [];
        foreach ($query->get() as $item) {
            $pid = (string) $item->program_id;
            $map[$pid][] = [
                'id' => (int) $item->id,
                'title' => (string) $item->title,
                'exam_type_label' => $item->examTypeLabel(),
                'duration_label' => $item->durationLabel(),
                'questions_count' => (int) ($item->questions_count ?? 0),
            ];
        }

        return $map;
    }

    /**
     * @return list<int>|null
     */
    private function selectedProgramExamIdsForCourse(Course $course): ?array
    {
        if (! $course->program_id) {
            return null;
        }

        $query = CourseAssessment::query()
            ->where('course_id', $course->id)
            ->where('status', '!=', 'cancelled');

        if (Schema::hasColumn('course_assessments', 'assessment_kind')) {
            $query->where('assessment_kind', StudyProgramAssessment::KIND_EXAM);
        }

        $rows = $query->get();
        if ($rows->isEmpty()) {
            return null;
        }

        $selected = [];
        foreach ($rows as $row) {
            $progId = (int) ($row->program_assessment_id ?? 0);
            if ($progId > 0 && $row->isSelected()) {
                $selected[] = $progId;
            }
        }

        return array_values(array_unique($selected));
    }
}
