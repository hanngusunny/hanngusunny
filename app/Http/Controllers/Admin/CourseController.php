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

    public function index(Request $request): View|RedirectResponse
    {
        if ($request->query('view') === 'schedule') {
            return redirect()->route('admin.courses.index');
        }

        $filters = [
            'search' => trim((string) $request->query('q', '')),
            'status' => trim((string) $request->query('status', '')),
            'program_id' => (int) $request->query('program_id', 0),
            'visibility' => trim((string) $request->query('visibility', '')),
        ];

        $today = now()->toDateString();
        $courses = Course::query()
            ->forAdmin($filters)
            ->with(['teacher', 'program'])
            ->withCount([
                'activeMembers as active_members_count',
                'members as members_count',
                'sessions',
                'sessions as ended_sessions_count' => static function ($q) use ($today) {
                    $q->where(static function ($inner) use ($today) {
                        $inner->where('course_sessions.status', 'completed')
                            ->orWhereDate('course_sessions.session_date', '<', $today);
                    });
                },
            ])
            ->withMin('sessions as first_session_date', 'session_date')
            ->orderByRaw("CASE status WHEN 'active' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $programs = \App\Models\StudyProgram::query()
            ->where('status', 'active')
            ->withCount('sessions')
            ->orderBy('title')
            ->get();

        return view('admin.courses.index', [
            'courses' => $courses,
            'filters' => $filters,
            'programFilters' => \App\Models\StudyProgram::query()->orderBy('title')->get(['id', 'title']),
            'teachers' => $this->teacherOptions(),
            'programs' => $programs,
            'programExamsMap' => $this->programExamsMap($programs),
            'weekdayOptions' => $this->schedule->weekdayOptions(),
            'selectedDays' => old('weekly_days', []),
            'scheduleService' => $this->schedule,
        ]);
    }

    public function create(): View
    {
        $programs = \App\Models\StudyProgram::query()
            ->where('status', 'active')
            ->withCount('sessions')
            ->orderBy('title')
            ->get();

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

    public function store(StoreCourseRequest $request): RedirectResponse|\Illuminate\Http\JsonResponse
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

        $freshCourse = $course->fresh(['program']) ?? $course;
        $applied = $this->schedule->applyIfConfigured($freshCourse, $scheduleFields);
        $totalCreated = $freshCourse->sessions()->count();
        $code = $freshCourse->publicCode();
        $progTitle = (string) ($freshCourse->program?->title ?? '');

        if ($programId > 0 && $progTitle !== '') {
            $countTxt = $applied > 0 ? $applied : $totalCreated;
            $message = "Đã tạo khóa {$code} · hệ thống tạo {$countTxt} buổi theo chương trình {$progTitle}.";
        } else {
            $message = "Đã tạo khóa {$code}.";
        }

        $redirectUrl = route('admin.courses.show', ['id' => $course->id, 'tab' => 'info']);

        if ($request->expectsJson() || $request->ajax()) {
            session()->flash('success', $message);

            return response()->json([
                'ok' => true,
                'message' => $message,
                'redirect_url' => $redirectUrl,
            ]);
        }

        return redirect()->to($redirectUrl)->with('success', $message);
    }

    public function show(Request $request, int $id): View|RedirectResponse
    {
        $course = $this->findCourse($id);
        if (! $course) {
            return redirect()->route('admin.courses.index')->with('error', 'Không tìm thấy khóa học.');
        }

        $tab = (string) $request->query('tab', 'info');
        $allowed = array_merge(['info', 'members', 'schedule', 'exams', 'records'], $this->extras->extraTabs());
        if (! in_array($tab, $allowed, true)) {
            $tab = 'info';
        }

        if ($course->isCancelled() && $tab !== 'info') {
            return redirect()->route('admin.courses.show', ['id' => $course->id, 'tab' => 'info']);
        }

        if (in_array($tab, ['schedule', 'exams', 'records'], true) && ! $course->program_id) {
            return redirect()
                ->route('admin.courses.show', ['id' => $course->id, 'tab' => 'info'])
                ->with('error', 'Khóa học chưa gắn chương trình — không thể quản lý lịch học, bài thi hoặc video record.');
        }

        $course->load(['teacher', 'program', 'room']);
        $course->loadCount(['activeMembers as active_members_count', 'sessions', 'assessments']);

        $programs = \App\Models\StudyProgram::query()
            ->where(function ($q) use ($course) {
                $q->where('status', 'active');
                if ($course->program_id) {
                    $q->orWhere('id', (int) $course->program_id);
                }
            })
            ->withCount('sessions')
            ->orderBy('title')
            ->get();

        $allCourseSessions = $course->program_id
            ? $course->sessions()->select(CourseSession::scheduleListColumns())->get()->values()
            : collect();

        $learnedCount = 0;
        $firstDateStr = '';
        $lastDateStr = '';
        $nextSessionNo = null;
        $nextSessionLabel = '';

        foreach ($allCourseSessions as $idx => $sItem) {
            $d = $sItem->dateForInput();
            if ($d !== '') {
                if ($firstDateStr === '' || $d < $firstDateStr) {
                    $firstDateStr = $d;
                }
                if ($lastDateStr === '' || $d > $lastDateStr) {
                    $lastDateStr = $d;
                }
            }
            if ($sItem->livePhase() === 'ended') {
                $learnedCount++;
            } elseif ($nextSessionNo === null) {
                $nextSessionNo = $idx + 1;
                if ($d !== '') {
                    $ts = strtotime($d);
                    $shortDays = ['CN', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7'];
                    $nextSessionLabel = ($shortDays[(int) date('w', $ts)] ?? '').' · '.date('d/m/Y', $ts);
                }
            }
        }

        if ($firstDateStr === '' && $course->schedule_start_date) {
            $firstDateStr = $course->schedule_start_date->format('Y-m-d');
        }

        $courseStats = [
            'learned_count' => $learnedCount,
            'total_sessions' => $allCourseSessions->count(),
            'start_date_label' => $firstDateStr !== '' ? date('d/m/Y', strtotime($firstDateStr)) : '—',
            'end_date_label' => $lastDateStr !== '' ? date('d/m/Y', strtotime($lastDateStr)) : '—',
            'next_session_no' => $nextSessionNo,
            'next_session_label' => $nextSessionLabel,
        ];

        $data = [
            'course' => $course,
            'tab' => $tab,
            'courseStats' => $courseStats,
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
            $activeMembers = $course->activeMembers()->with('user')->get()->sortBy(fn ($row) => mb_strtolower($row->user?->name ?? ''))->values();
            $pastMembers = $course->members()
                ->with('user')
                ->whereIn('status', [CourseMember::STATUS_LEFT, CourseMember::STATUS_COMPLETED])
                ->orderByRaw('COALESCE(completed_at, left_at, updated_at) DESC')
                ->get();

            $memberUserIds = $activeMembers->pluck('user_id')
                ->merge($pastMembers->pluck('user_id'))
                ->map(static fn ($uid): int => (int) $uid)
                ->unique()
                ->values();

            $otherMembershipsByUser = collect();
            if ($memberUserIds->isNotEmpty()) {
                $otherMembershipsByUser = CourseMember::query()
                    ->with('course.program')
                    ->whereIn('user_id', $memberUserIds)
                    ->orderBy('joined_at')
                    ->orderBy('id')
                    ->get()
                    ->groupBy('user_id');
            }

            $transferCourses = Course::query()
                ->with('program')
                ->where('status', Course::STATUS_ACTIVE)
                ->where('id', '!=', $course->id)
                ->orderBy('title')
                ->get();

            $data['activeMembers'] = $activeMembers;
            $data['pastMembers'] = $pastMembers;
            $data['otherMembershipsByUser'] = $otherMembershipsByUser;
            $data['transferCourses'] = $transferCourses;
        }

        if (in_array($tab, ['schedule', 'exams'], true)) {
            $this->sync->ensureMissingSessionsForCourse((int) $course->id, (int) $course->program_id);
            $this->sync->ensureMissingAssessmentsForCourse((int) $course->id, (int) $course->program_id);
            $course->unsetRelation('sessions');
            $course->unsetRelation('assessments');
            $assessments = $course->assessments()->with('slots')->withCount('questions')->get();
            $data['assessments'] = $assessments;
            $data['examAssessments'] = $assessments->filter(static fn (CourseAssessment $a): bool => $a->isExam())->values();
            $data['testAssessments'] = $assessments->filter(static fn (CourseAssessment $a): bool => ! $a->isExam())->values();
            $data['allCourseSessions'] = $course->sessions()->select(CourseSession::scheduleListColumns())->get()->values();
            $weekdaysForCourse = $this->schedule->resolveWeekdaysForCourse($course, $data['allCourseSessions']->all());
            $data['weekdayLabels'] = $weekdaysForCourse !== [] ? $this->schedule->formatWeekdayLabels($weekdaysForCourse) : '';
        }

        if ($tab === 'records') {
            $this->sync->ensureMissingSessionsForCourse((int) $course->id, (int) $course->program_id);
            $course->unsetRelation('sessions');
            $recordSessions = $course->sessions()->where('status', '!=', 'cancelled')->get()->values();
            $recordRows = [];
            foreach ($recordSessions as $idx => $cs) {
                $display = $cs->studentDisplay();
                $phase = $cs->livePhase();
                $hasSchedule = (bool) ($display['hasSchedule'] ?? false);
                $videos = $cs->decodedRecordVideos();
                $locked = ! $hasSchedule || $phase !== 'ended';
                $date = $hasSchedule ? (string) ($display['dateLabel'] ?? '') : '';
                $time = (string) ($display['timeLabel'] ?? '');
                $recordRows[] = [
                    'session_id' => (int) $cs->id,
                    'number' => $idx + 1,
                    'title' => (string) $cs->title,
                    'date' => $date !== '' ? $date : 'Chưa lên lịch',
                    'time' => $time !== '' ? $time : '—',
                    'url' => (string) ($videos[0]['url'] ?? ''),
                    'locked' => $locked,
                    'lock_hint' => 'Mở khi buổi học kết thúc',
                ];
            }
            $data['recordRows'] = array_reverse($recordRows);
        }

        if ($tab === 'schedule') {
            $sessionChunk = 100;
            $sessionSearch = trim((string) $request->query('q', ''));
            $allForOrder = $data['allCourseSessions'] ?? $course->sessions()->select(CourseSession::scheduleListColumns())->get()->values();
            $sessionGlobalNos = [];
            foreach ($allForOrder as $gIdx => $gRow) {
                $sessionGlobalNos[(int) $gRow->id] = $gIdx + 1;
            }
            $data['sessionGlobalNos'] = $sessionGlobalNos;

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
                $matchingIdsByGlobalNo = [];
                if ($numericSearch > 0) {
                    foreach ($sessionGlobalNos as $sid => $gno) {
                        if ($gno === $numericSearch) {
                            $matchingIdsByGlobalNo[] = $sid;
                        }
                    }
                }
                $scheduleQuery->where(static function ($query) use ($sessionSearch, $numericSearch, $matchingIdsByGlobalNo): void {
                    $query->where('title', 'like', "%{$sessionSearch}%");
                    if ($numericSearch > 0) {
                        $query->orWhere('sort_order', $numericSearch);
                    }
                    if ($matchingIdsByGlobalNo !== []) {
                        $query->orWhereIn('course_sessions.id', $matchingIdsByGlobalNo);
                    }
                });
            }
            $sessionTotal = (clone $scheduleQuery)->count();
            $sessions = $scheduleQuery
                ->select(CourseSession::scheduleListColumns())
                ->limit($sessionChunk)
                ->get();
            $shiftSessions = $course->sessions()
                ->select(['course_sessions.id', 'course_sessions.title'])
                ->get();
            $weekdays = $this->schedule->resolveWeekdaysForCourse($course, $allForOrder->all());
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

    public function saveRecordVideos(Request $request, int $id): \Illuminate\Http\JsonResponse
    {
        $course = $this->findCourse($id);
        if (! $course || $course->isCancelled()) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy khóa học.'], 404);
        }

        $data = $request->validate([
            'videos' => ['required', 'array', 'min:1'],
            'videos.*.session_id' => ['required', 'integer', 'min:1'],
            'videos.*.url' => ['nullable', 'string', 'max:2048'],
        ]);

        $orderedIds = $course->sessions()->where('status', '!=', 'cancelled')->pluck('id')->map(static fn ($v) => (int) $v)->all();
        $numberById = [];
        foreach ($orderedIds as $idx => $sid) {
            $numberById[$sid] = $idx + 1;
        }

        $updates = [];
        foreach ($data['videos'] as $item) {
            $courseSession = CourseSession::query()
                ->where('course_id', $course->id)
                ->whereKey((int) $item['session_id'])
                ->where('status', '!=', 'cancelled')
                ->first();
            if (! $courseSession) {
                return response()->json(['ok' => false, 'message' => 'Không tìm thấy buổi học trong lớp này.'], 422);
            }

            $url = trim((string) ($item['url'] ?? ''));
            if ($url !== '' && (! str_starts_with(strtolower($url), 'https://') || filter_var($url, FILTER_VALIDATE_URL) === false)) {
                return response()->json(['ok' => false, 'message' => 'Link video phải là URL hợp lệ bắt đầu bằng https://.'], 422);
            }
            if ($url !== '' && (! $courseSession->isTimed() || $courseSession->livePhase() !== 'ended')) {
                return response()->json(['ok' => false, 'message' => 'Chỉ có thể dán link sau khi buổi học kết thúc.'], 422);
            }

            $updates[] = [$courseSession, $url];
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($updates, $numberById): void {
            foreach ($updates as [$courseSession, $url]) {
                if ($url === '') {
                    $courseSession->update(['record_videos' => null, 'record_video_url' => null]);
                    continue;
                }
                $num = $numberById[(int) $courseSession->id] ?? 1;
                $courseSession->update([
                    'record_videos' => json_encode([[
                        'id' => 'rec_'.$courseSession->id,
                        'title' => 'Video record · Buổi '.$num,
                        'url' => $url,
                        'source_type' => 'link',
                        'duration' => '',
                    ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'record_video_url' => $url,
                ]);
            }
        });

        $singleCleared = count($updates) === 1 && $updates[0][1] === '';

        return response()->json([
            'ok' => true,
            'message' => $singleCleared ? 'Đã xóa link video record.' : 'Đã lưu các link video record.',
        ]);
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
            $applied = $this->schedule->applyUpcomingIfConfigured($course->fresh() ?? $course, $scheduleFields);
        }

        $teacherChanged = (int) $course->teacher_id !== $oldTeacherId;
        if ($teacherChanged && $course->online_room_id) {
            $this->rooms->syncSchedule($course->fresh(['sessions']) ?? $course);
        }

        $message = ($applied > 0 || $teacherChanged)
            ? 'Đã lưu thay đổi · đã thông báo đổi lịch cho học viên và giáo viên.'
            : 'Đã lưu thay đổi thông tin khóa học.';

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
        $code = $course->publicCode();

        return redirect()->route('admin.courses.index', array_filter([
            'q' => trim((string) $request->input('q', '')),
            'status' => trim((string) $request->input('status', '')),
            'program_id' => (int) $request->input('program_id', 0) ?: null,
            'visibility' => trim((string) $request->input('visibility', '')) ?: null,
            'view' => $request->input('view') === 'schedule' ? 'schedule' : null,
        ]))->with(
            'success',
            $course->isHidden()
                ? "Đã ẩn lớp {$code} · học viên và giáo viên không còn thấy lớp này."
                : "Đã hiển thị lại lớp {$code}."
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

        $code = $course->publicCode();
        $this->deleteCourse($course);

        return redirect()->route('admin.courses.index')->with('success', "Đã xóa lớp {$code}.");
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
        CourseMember::clearMemberCache();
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
