<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseMember;
use App\Models\CourseMonthlyEvaluation;
use App\Models\User;
use App\Support\AdminPermission;
use App\Support\UserRole;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AdminMemberWorkspaceService
{
    public const TAB_ADMIN = 'admin';
    public const TAB_TEACHER = 'teacher';
    public const TAB_STUDENT = 'student';
    public const PER_PAGE = 10;

    /** @var list<string> */
    private const AVATAR_TONES = ['blue', 'orange', 'green', 'pink', 'purple'];

    /** @var array<string, string> */
    private const QUESTION_TYPE_LABELS = [
        'choice' => 'Trắc nghiệm (1 đáp án)',
        'multi_select' => 'Trắc nghiệm (Nhiều đáp án)',
        'fill' => 'Tự luận',
        'fill_blanks' => 'Điền chỗ trống',
        'listening' => 'Nghe và trả lời',
        'phat_am' => 'Đọc hiểu',
        'word_link' => 'Nối từ / Nối ảnh – từ',
        'word_order' => 'Sắp xếp câu',
        'word_translate' => 'Dịch từ',
        'category_sort' => 'Phân loại từ',
        'memory_match' => 'Lật thẻ ghép từ – ảnh',
    ];

    /**
     * @return array<string, array{key: string, label: string, unit: string, roles: list<string>, default_role: string, subtitle: string, search_placeholder: string, create_title: string, empty_title: string}>
     */
    public function tabDefinitions(?User $actor = null): array
    {
        return [
            self::TAB_ADMIN => [
                'key' => self::TAB_ADMIN,
                'label' => 'Quản trị viên',
                'unit' => 'quản trị viên',
                'roles' => UserRole::adminRoles(),
                'default_role' => $actor?->isFullAdmin() ? UserRole::ADMIN : UserRole::SALE,
                'subtitle' => 'Tạo và quản lý tài khoản quản trị viên, giáo viên, học sinh trên hệ thống.',
                'search_placeholder' => 'Tìm tên, SĐT, email quản trị viên…',
                'create_title' => 'Thêm quản trị viên',
                'empty_title' => 'Không tìm thấy quản trị viên',
            ],
            self::TAB_TEACHER => [
                'key' => self::TAB_TEACHER,
                'label' => 'Giáo viên',
                'unit' => 'giáo viên',
                'roles' => [UserRole::TEACHER, UserRole::LECTURER],
                'default_role' => UserRole::TEACHER,
                'subtitle' => 'Tạo và quản lý tài khoản quản trị viên, giáo viên, học sinh trên hệ thống.',
                'search_placeholder' => 'Tìm tên, SĐT, email giáo viên…',
                'create_title' => 'Thêm giáo viên',
                'empty_title' => 'Không tìm thấy giáo viên',
            ],
            self::TAB_STUDENT => [
                'key' => self::TAB_STUDENT,
                'label' => 'Học sinh',
                'unit' => 'học sinh',
                'roles' => [UserRole::STUDENT, UserRole::STUDY_ABROAD_STUDENT],
                'default_role' => UserRole::STUDENT,
                'subtitle' => 'Tạo và quản lý tài khoản quản trị viên, giáo viên, học sinh trên hệ thống.',
                'search_placeholder' => 'Tìm tên, SĐT, email học sinh…',
                'create_title' => 'Thêm học sinh',
                'empty_title' => 'Không tìm thấy học sinh',
            ],
        ];
    }

    public function resolveTab(?string $requestedTab, ?string $legacyRole = null): string
    {
        $tab = trim((string) $requestedTab);
        if (in_array($tab, [self::TAB_ADMIN, self::TAB_TEACHER, self::TAB_STUDENT], true)) {
            return $tab;
        }

        $role = trim((string) $legacyRole);
        if (in_array($role, [UserRole::TEACHER, UserRole::LECTURER], true)) {
            return self::TAB_TEACHER;
        }
        if (in_array($role, [UserRole::STUDENT, UserRole::STUDY_ABROAD_STUDENT], true)) {
            return self::TAB_STUDENT;
        }
        if (UserRole::isAdminRole($role)) {
            return self::TAB_ADMIN;
        }

        return self::TAB_ADMIN;
    }

    public function tabForRole(string $role): string
    {
        if (in_array($role, [UserRole::TEACHER, UserRole::LECTURER], true)) {
            return self::TAB_TEACHER;
        }
        if (in_array($role, [UserRole::STUDENT, UserRole::STUDY_ABROAD_STUDENT], true)) {
            return self::TAB_STUDENT;
        }

        return self::TAB_ADMIN;
    }

    /**
     * @param  array{tab?: ?string, role?: ?string, q?: ?string, status?: ?string, week?: ?string}  $params
     * @return array<string, mixed>
     */
    public function buildIndexPayload(array $params, ?User $actor = null): array
    {
        $tabs = $this->tabDefinitions($actor);
        $activeTab = $this->resolveTab($params['tab'] ?? null, $params['role'] ?? null);
        $tabMeta = $tabs[$activeTab];

        $search = trim((string) ($params['q'] ?? ''));
        $status = trim((string) ($params['status'] ?? ''));
        if (! in_array($status, ['active', 'inactive'], true)) {
            $status = '';
        }

        $weekOptions = $this->buildWeekOptions();
        $selectedWeekKey = $this->resolveWeekKey($params['week'] ?? null, $weekOptions);
        $selectedWeek = collect($weekOptions)->firstWhere('key', $selectedWeekKey)
            ?? $this->formatWeekMeta($selectedWeekKey);

        $query = User::query()->forAdminRoles($tabMeta['roles'], [
            'search' => $search,
            'status' => $status,
        ]);

        if ($activeTab === self::TAB_TEACHER) {
            $query->orderBy('full_name')->orderBy('id');
        } else {
            $query->orderByDesc('id');
        }

        $users = $query->paginate(self::PER_PAGE)->withQueryString();

        $teacherMetrics = [];
        $teacherCourseIdsMap = [];
        $studentCourseIdsMap = [];
        if ($activeTab === self::TAB_TEACHER) {
            $teacherIds = $users->getCollection()->pluck('id')->map(static fn ($id): int => (int) $id)->all();
            $teacherMetrics = $this->computeWeeklyMetricsForTeachers($teacherIds, $selectedWeek);
            $teacherCourseIdsMap = $this->courseIdsByTeacher($teacherIds);
        } elseif ($activeTab === self::TAB_STUDENT) {
            $studentIds = $users->getCollection()->pluck('id')->map(static fn ($id): int => (int) $id)->all();
            if ($studentIds !== []) {
                $memberRows = CourseMember::query()
                    ->whereIn('user_id', $studentIds)
                    ->where('status', CourseMember::STATUS_ACTIVE)
                    ->orderBy('id')
                    ->get(['user_id', 'course_id']);
                foreach ($memberRows as $mRow) {
                    $studentCourseIdsMap[(int) $mRow->user_id][] = (int) $mRow->course_id;
                }
            }
        }

        $activeCourses = Course::query()
            ->with(['teacher:id,full_name,username', 'program:id,title'])
            ->where('status', Course::STATUS_ACTIVE)
            ->where('is_hidden', false)
            ->orderBy('title')
            ->orderBy('id')
            ->get()
            ->map(static function (Course $course): array {
                return [
                    'id' => (int) $course->id,
                    'code' => $course->publicCode(),
                    'title' => (string) $course->title,
                    'program_title' => (string) ($course->program?->title ?? ''),
                    'teacher_id' => (int) ($course->teacher_id ?? 0),
                    'teacher_name' => (string) ($course->teacher?->name ?? ''),
                ];
            })
            ->values()
            ->all();

        $tabCounts = [
            self::TAB_ADMIN => User::query()->whereIn('role', $tabs[self::TAB_ADMIN]['roles'])->count(),
            self::TAB_TEACHER => User::query()->whereIn('role', $tabs[self::TAB_TEACHER]['roles'])->count(),
            self::TAB_STUDENT => User::query()->whereIn('role', $tabs[self::TAB_STUDENT]['roles'])->count(),
        ];

        $memberOverview = [];
        if ($activeTab === self::TAB_TEACHER && $users->total() === 0) {
            $memberRoles = array_values(array_unique(array_merge(...array_column($tabs, 'roles'))));
            $monthStart = Carbon::now()->startOfMonth();
            $monthEnd = Carbon::now()->endOfMonth();
            $memberOverview = [
                'total' => User::query()->whereIn('role', $memberRoles)->count(),
                'admins' => User::query()->whereIn('role', UserRole::adminRoles())->count(),
                'active' => User::query()->whereIn('role', $memberRoles)->where('status', 'active')->count(),
                'new' => User::query()->whereIn('role', $memberRoles)->whereBetween('created_at', [$monthStart, $monthEnd])->count(),
                'month' => $monthStart->format('m/Y'),
            ];
        }
        $formRoles = $actor !== null
            ? UserRole::assignableRolesFor($actor)
            : array_filter(UserRole::labels(), static fn (string $k): bool => $k !== UserRole::GUEST, ARRAY_FILTER_USE_KEY);

        return [
            'tabs' => $tabs,
            'activeTab' => $activeTab,
            'tabMeta' => $tabMeta,
            'tabCounts' => $tabCounts,
            'memberOverview' => $memberOverview,
            'users' => $users,
            'teacherMetrics' => $teacherMetrics,
            'teacherCourseIdsMap' => $teacherCourseIdsMap,
            'studentCourseIdsMap' => $studentCourseIdsMap,
            'weekOptions' => $weekOptions,
            'selectedWeek' => $selectedWeek,
            'activeCourses' => $activeCourses,
            'nextStudentCode' => User::nextStudentCode(),
            'filters' => [
                'search' => $search,
                'status' => $status,
                'week' => $selectedWeek['key'],
            ],
            'roles' => $formRoles,
            'statuses' => UserRole::statuses(),
            'canManageMembers' => $actor === null || $actor->canAdmin(AdminPermission::MEMBERS_MANAGE),
            'isFullAdmin' => $actor === null || $actor->isFullAdmin(),
        ];
    }

    public function avatarTone(int $userId): string
    {
        return self::AVATAR_TONES[abs($userId) % count(self::AVATAR_TONES)];
    }

    public function permissionLabel(User $user): string
    {
        return match ($user->role) {
            UserRole::ADMIN => 'Toàn quyền',
            UserRole::MANAGER_TEACHER => 'Chương trình · Khóa · TV · Phòng học',
            UserRole::SALE => 'Khóa · TV · Voucher · Phòng học',
            UserRole::ACCOUNTANT => 'Tra cứu TV · Điểm danh · Voucher',
            default => $user->role_label,
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function buildWeekOptions(): array
    {
        $weeks = CourseMonthlyEvaluation::weekOptions(24);

        if (Schema::hasTable('course_monthly_evaluations')) {
            $evalWeeks = DB::table('course_monthly_evaluations')
                ->where('eval_month', 'like', '%-W%')
                ->distinct()
                ->pluck('eval_month')
                ->all();
            foreach ($evalWeeks as $wk) {
                $norm = CourseMonthlyEvaluation::normalizePeriod((string) $wk);
                if (CourseMonthlyEvaluation::isWeeklyPeriod($norm)) {
                    $weeks[] = $norm;
                }
            }
        }

        if (Schema::hasTable('course_session_quiz_answers')) {
            $quizWeeks = DB::table('course_session_quiz_answers')
                ->whereNotNull('teacher_graded_at')
                ->selectRaw("DISTINCT DATE_FORMAT(teacher_graded_at, '%x-W%v') as wk")
                ->pluck('wk')
                ->all();
            foreach ($quizWeeks as $wk) {
                if (is_string($wk) && CourseMonthlyEvaluation::isWeeklyPeriod($wk)) {
                    $weeks[] = $wk;
                }
            }
        }

        if (Schema::hasTable('course_assessment_submissions')) {
            $assessWeeks = DB::table('course_assessment_submissions')
                ->whereNotNull('graded_at')
                ->selectRaw("DISTINCT DATE_FORMAT(graded_at, '%x-W%v') as wk")
                ->pluck('wk')
                ->all();
            foreach ($assessWeeks as $wk) {
                if (is_string($wk) && CourseMonthlyEvaluation::isWeeklyPeriod($wk)) {
                    $weeks[] = $wk;
                }
            }
        }

        $weeks = array_values(array_unique(array_filter(
            $weeks,
            static fn ($w): bool => is_string($w) && CourseMonthlyEvaluation::isWeeklyPeriod($w)
        )));

        usort($weeks, static fn (string $a, string $b): int => CourseMonthlyEvaluation::compareWeeklyPeriods($b, $a));

        $weeks = array_slice($weeks, 0, 32);
        $out = [];
        foreach ($weeks as $wk) {
            $out[] = $this->formatWeekMeta($wk);
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $options
     */
    public function resolveWeekKey(?string $requested, array $options = []): string
    {
        $raw = trim((string) $requested);
        if ($raw !== '' && CourseMonthlyEvaluation::isWeeklyPeriod($raw)) {
            return CourseMonthlyEvaluation::normalizePeriod($raw);
        }

        return CourseMonthlyEvaluation::currentWeekKey();
    }

    /**
     * @return array<string, mixed>
     */
    public function formatWeekMeta(string $weekKey): array
    {
        $norm = CourseMonthlyEvaluation::normalizePeriod($weekKey);
        $start = CourseMonthlyEvaluation::weekToDate($norm) ?? new \DateTime('monday this week');
        $endInclusive = (clone $start)->modify('+6 days');
        $endExclusive = (clone $start)->modify('+7 days');

        $weekNum = (int) $start->format('W');
        $isoYear = (int) $start->format('o');
        $startShort = $start->format('d/m');
        $endShort = $endInclusive->format('d/m');
        $endWithYear = $endInclusive->format('d/m/Y');
        $isCurrent = $norm === CourseMonthlyEvaluation::currentWeekKey();

        return [
            'key' => $norm,
            'week_num' => $weekNum,
            'year' => $isoYear,
            'is_current' => $isCurrent,
            'caption' => $isCurrent ? 'Số liệu theo tuần hiện tại' : 'Số liệu theo tuần đã chọn',
            'short_label' => "Tuần {$weekNum} · {$startShort}–{$endShort}",
            'full_label' => "Tuần {$weekNum}/{$isoYear} · {$startShort}–{$endWithYear}",
            'range_short' => "{$startShort} – {$endShort}",
            'summary_suffix' => "số liệu tuần {$weekNum}/{$isoYear}",
            'start_at' => $start->format('Y-m-d').' 00:00:00',
            'end_at' => $endExclusive->format('Y-m-d').' 00:00:00',
        ];
    }

    /**
     * @param  list<int>  $teacherIds
     * @param  array<string, mixed>  $weekMeta
     * @return array<int, array{evaluated: int, active_courses: int, assessments_graded: int}>
     */
    public function computeWeeklyMetricsForTeachers(array $teacherIds, array $weekMeta): array
    {
        $result = [];
        foreach ($teacherIds as $tid) {
            $result[$tid] = [
                'evaluated' => 0,
                'active_courses' => 0,
                'assessments_graded' => 0,
            ];
        }

        if ($teacherIds === []) {
            return $result;
        }

        $startAt = (string) $weekMeta['start_at'];
        $endAt = (string) $weekMeta['end_at'];
        $weekKey = (string) $weekMeta['key'];

        // 1. Active courses count per teacher
        $activeCoursesRows = DB::table('courses')
            ->selectRaw('teacher_id, COUNT(*) as cnt')
            ->whereIn('teacher_id', $teacherIds)
            ->where('status', Course::STATUS_ACTIVE)
            ->groupBy('teacher_id')
            ->get();
        foreach ($activeCoursesRows as $row) {
            $tid = (int) $row->teacher_id;
            if (isset($result[$tid])) {
                $result[$tid]['active_courses'] = (int) $row->cnt;
            }
        }

        // 2. Session exercise comments/grades in week
        if (Schema::hasTable('course_session_quiz_answers')) {
            $sessionGraded = DB::table('course_session_quiz_answers as a')
                ->join('course_sessions as cs', 'cs.id', '=', 'a.course_session_id')
                ->join('courses as c', 'c.id', '=', 'cs.course_id')
                ->whereIn('c.teacher_id', $teacherIds)
                ->where('c.status', '!=', Course::STATUS_CANCELLED)
                ->whereNotNull('a.teacher_graded_at')
                ->where('a.teacher_graded_at', '>=', $startAt)
                ->where('a.teacher_graded_at', '<', $endAt)
                ->selectRaw('c.teacher_id, COUNT(*) as cnt')
                ->groupBy('c.teacher_id')
                ->get();
            foreach ($sessionGraded as $row) {
                $tid = (int) $row->teacher_id;
                if (isset($result[$tid])) {
                    $result[$tid]['evaluated'] += (int) $row->cnt;
                }
            }
        }

        // 3. Knowledge review exercise comments/grades in week
        if (Schema::hasTable('course_knowledge_review_answers')) {
            $krGraded = DB::table('course_knowledge_review_answers as a')
                ->join('course_knowledge_reviews as kr', 'kr.id', '=', 'a.course_knowledge_review_id')
                ->join('courses as c', 'c.id', '=', 'kr.course_id')
                ->whereIn('c.teacher_id', $teacherIds)
                ->where('c.status', '!=', Course::STATUS_CANCELLED)
                ->whereNotNull('a.teacher_graded_at')
                ->where('a.teacher_graded_at', '>=', $startAt)
                ->where('a.teacher_graded_at', '<', $endAt)
                ->selectRaw('c.teacher_id, COUNT(*) as cnt')
                ->groupBy('c.teacher_id')
                ->get();
            foreach ($krGraded as $row) {
                $tid = (int) $row->teacher_id;
                if (isset($result[$tid])) {
                    $result[$tid]['evaluated'] += (int) $row->cnt;
                }
            }
        }

        // 4. Weekly evaluations in week (non-draft & filled)
        if (Schema::hasTable('course_monthly_evaluations')) {
            $hasDraft = CourseMonthlyEvaluation::supportsDraftColumn();
            $evalRows = DB::table('course_monthly_evaluations as e')
                ->join('courses as c', 'c.id', '=', 'e.course_id')
                ->where('e.eval_month', $weekKey)
                ->when($hasDraft, static fn ($q) => $q->where(static function ($w) {
                    $w->where('e.is_draft', 0)->orWhereNull('e.is_draft');
                }))
                ->where(static function ($w) {
                    $w->where('e.score_attitude', '>', 0)
                        ->orWhere('e.score_progress', '>', 0)
                        ->orWhere('e.score_participation', '>', 0)
                        ->orWhere(static function ($c) {
                            $c->whereNotNull('e.comment')->where('e.comment', '!=', '');
                        });
                })
                ->where(static function ($w) use ($teacherIds) {
                    $w->whereIn('e.teacher_id', $teacherIds)
                        ->orWhere(static function ($sub) use ($teacherIds) {
                            $sub->whereNull('e.teacher_id')->whereIn('c.teacher_id', $teacherIds);
                        });
                })
                ->selectRaw('COALESCE(e.teacher_id, c.teacher_id) as resolved_teacher_id, COUNT(*) as cnt')
                ->groupBy('resolved_teacher_id')
                ->get();

            foreach ($evalRows as $row) {
                $tid = (int) $row->resolved_teacher_id;
                if (isset($result[$tid])) {
                    $result[$tid]['evaluated'] += (int) $row->cnt;
                }
            }
        }

        // 5. Assessments graded in week (counted separately!)
        $gradedPairsByTeacher = [];
        if (Schema::hasTable('course_assessment_submissions')) {
            $subRows = DB::table('course_assessment_submissions as s')
                ->join('course_assessments as ca', 'ca.id', '=', 's.course_assessment_id')
                ->join('courses as c', 'c.id', '=', 'ca.course_id')
                ->where('s.status', 'graded')
                ->whereNotNull('s.graded_at')
                ->where('s.graded_at', '>=', $startAt)
                ->where('s.graded_at', '<', $endAt)
                ->where(static function ($w) use ($teacherIds) {
                    $w->whereIn('s.graded_by', $teacherIds)
                        ->orWhere(static function ($sub) use ($teacherIds) {
                            $sub->whereNull('s.graded_by')->whereIn('c.teacher_id', $teacherIds);
                        });
                })
                ->selectRaw('COALESCE(s.graded_by, c.teacher_id) as resolved_teacher_id, s.course_assessment_id, s.user_id')
                ->get();

            foreach ($subRows as $row) {
                $tid = (int) $row->resolved_teacher_id;
                if (isset($result[$tid])) {
                    $gradedPairsByTeacher[$tid][$row->course_assessment_id.':'.$row->user_id] = true;
                }
            }
        }

        if (Schema::hasTable('course_assessment_answers')) {
            $ansRows = DB::table('course_assessment_answers as aa')
                ->join('course_assessments as ca', 'ca.id', '=', 'aa.course_assessment_id')
                ->join('courses as c', 'c.id', '=', 'ca.course_id')
                ->whereIn('c.teacher_id', $teacherIds)
                ->whereNotNull('aa.teacher_graded_at')
                ->where('aa.teacher_graded_at', '>=', $startAt)
                ->where('aa.teacher_graded_at', '<', $endAt)
                ->selectRaw('DISTINCT c.teacher_id as resolved_teacher_id, aa.course_assessment_id, aa.user_id')
                ->get();

            foreach ($ansRows as $row) {
                $tid = (int) $row->resolved_teacher_id;
                if (isset($result[$tid])) {
                    $gradedPairsByTeacher[$tid][$row->course_assessment_id.':'.$row->user_id] = true;
                }
            }
        }

        foreach ($gradedPairsByTeacher as $tid => $pairs) {
            if (isset($result[$tid])) {
                $result[$tid]['assessments_graded'] = count($pairs);
            }
        }

        return $result;
    }

    /**
     * Detailed weekly payload for the Teacher Detail Drawer (#1303:120572, #1303:120609, #1303:120646).
     *
     * @return array<string, mixed>
     */
    public function buildTeacherWeeklyDetail(User $teacher, ?string $requestedWeek, int $viewerId): array
    {
        $weekOptions = $this->buildWeekOptions();
        $weekKey = $this->resolveWeekKey($requestedWeek, $weekOptions);
        $weekMeta = $this->formatWeekMeta($weekKey);
        $startAt = (string) $weekMeta['start_at'];
        $endAt = (string) $weekMeta['end_at'];
        $teacherId = (int) $teacher->id;

        $activeCourses = Course::query()
            ->with('program:id,title')
            ->where('teacher_id', $teacherId)
            ->where('status', Course::STATUS_ACTIVE)
            ->orderBy('title')
            ->get();

        $activeCourseIds = $activeCourses->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        $metricsMap = $this->computeWeeklyMetricsForTeachers([$teacherId], $weekMeta);
        $metrics = $metricsMap[$teacherId] ?? ['evaluated' => 0, 'active_courses' => count($activeCourseIds), 'assessments_graded' => 0];

        // Collect all detailed evaluation items grouped by student
        $studentBuckets = [];

        $pushItem = function (
            int $studentId,
            string $studentName,
            string $courseLabel,
            array $item
        ) use (&$studentBuckets): void {
            if (! isset($studentBuckets[$studentId])) {
                $studentBuckets[$studentId] = [
                    'user_id' => $studentId,
                    'full_name' => $studentName,
                    'initials' => User::initialsFrom($studentName),
                    'avatar_tone' => $this->avatarTone($studentId),
                    'course_label' => $courseLabel,
                    'latest_ts' => 0,
                    'items' => [],
                ];
            }
            if ($studentBuckets[$studentId]['course_label'] === '' && $courseLabel !== '') {
                $studentBuckets[$studentId]['course_label'] = $courseLabel;
            }
            $studentBuckets[$studentId]['items'][] = $item;
            if (($item['sort_ts'] ?? 0) > $studentBuckets[$studentId]['latest_ts']) {
                $studentBuckets[$studentId]['latest_ts'] = (int) ($item['sort_ts'] ?? 0);
            }
        };

        // 1. Session exercise reviews
        if (Schema::hasTable('course_session_quiz_answers')) {
            $sessionRows = DB::table('course_session_quiz_answers as a')
                ->join('course_sessions as cs', 'cs.id', '=', 'a.course_session_id')
                ->join('courses as c', 'c.id', '=', 'cs.course_id')
                ->join('users as u', 'u.id', '=', 'a.user_id')
                ->leftJoin('course_session_questions as q', 'q.id', '=', 'a.question_id')
                ->leftJoin('study_programs as sp', 'sp.id', '=', 'c.program_id')
                ->where('c.teacher_id', $teacherId)
                ->where('c.status', '!=', Course::STATUS_CANCELLED)
                ->whereNotNull('a.teacher_graded_at')
                ->where('a.teacher_graded_at', '>=', $startAt)
                ->where('a.teacher_graded_at', '<', $endAt)
                ->orderByDesc('a.teacher_graded_at')
                ->select([
                    'a.id',
                    'a.user_id',
                    'a.teacher_comment',
                    'a.teacher_graded_at',
                    'a.is_correct',
                    'u.full_name as student_name',
                    'u.username as student_username',
                    'c.title as course_title',
                    'sp.title as program_title',
                    'cs.sort_order as session_order',
                    'cs.title as session_title',
                    'q.sort_order as question_order',
                    'q.question_type',
                ])
                ->get();

            foreach ($sessionRows as $row) {
                $studentName = trim((string) ($row->student_name ?: $row->student_username ?: 'Học viên #'.$row->user_id));
                $courseLabel = $this->formatCourseSubtitle((string) $row->course_title, (string) ($row->program_title ?? ''));
                $sessionNo = max(1, (int) ($row->session_order ?? 1));
                $qNo = max(1, (int) ($row->question_order ?? 1));
                $typeLabel = self::QUESTION_TYPE_LABELS[(string) ($row->question_type ?? '')] ?? 'Bài tập';
                $commentText = $this->formatTeacherComment((string) ($row->teacher_comment ?? ''), $row->is_correct);
                $dt = Carbon::parse((string) $row->teacher_graded_at);

                $pushItem((int) $row->user_id, $studentName, $courseLabel, [
                    'kind' => 'exercise',
                    'kind_label' => 'Nhận xét bài tập',
                    'timestamp_label' => $dt->format('d/m/Y · H:i'),
                    'sort_ts' => $dt->timestamp,
                    'comment' => $commentText,
                    'source_label' => "Buổi {$sessionNo} · Bài {$qNo} · {$typeLabel}",
                ]);
            }
        }

        // 2. Knowledge review exercise reviews
        if (Schema::hasTable('course_knowledge_review_answers')) {
            $krRows = DB::table('course_knowledge_review_answers as a')
                ->join('course_knowledge_reviews as kr', 'kr.id', '=', 'a.course_knowledge_review_id')
                ->join('courses as c', 'c.id', '=', 'kr.course_id')
                ->join('users as u', 'u.id', '=', 'a.user_id')
                ->leftJoin('course_knowledge_review_questions as q', 'q.id', '=', 'a.question_id')
                ->leftJoin('study_programs as sp', 'sp.id', '=', 'c.program_id')
                ->where('c.teacher_id', $teacherId)
                ->where('c.status', '!=', Course::STATUS_CANCELLED)
                ->whereNotNull('a.teacher_graded_at')
                ->where('a.teacher_graded_at', '>=', $startAt)
                ->where('a.teacher_graded_at', '<', $endAt)
                ->orderByDesc('a.teacher_graded_at')
                ->select([
                    'a.id',
                    'a.user_id',
                    'a.teacher_comment',
                    'a.teacher_graded_at',
                    'a.is_correct',
                    'u.full_name as student_name',
                    'u.username as student_username',
                    'c.title as course_title',
                    'sp.title as program_title',
                    'kr.title as kr_title',
                    'q.sort_order as question_order',
                    'q.question_type',
                ])
                ->get();

            foreach ($krRows as $row) {
                $studentName = trim((string) ($row->student_name ?: $row->student_username ?: 'Học viên #'.$row->user_id));
                $courseLabel = $this->formatCourseSubtitle((string) $row->course_title, (string) ($row->program_title ?? ''));
                $qNo = max(1, (int) ($row->question_order ?? 1));
                $typeLabel = self::QUESTION_TYPE_LABELS[(string) ($row->question_type ?? '')] ?? 'Ôn tập';
                $krTitle = trim((string) ($row->kr_title ?: 'Ôn tập kiến thức'));
                $commentText = $this->formatTeacherComment((string) ($row->teacher_comment ?? ''), $row->is_correct);
                $dt = Carbon::parse((string) $row->teacher_graded_at);

                $pushItem((int) $row->user_id, $studentName, $courseLabel, [
                    'kind' => 'exercise',
                    'kind_label' => 'Nhận xét bài tập',
                    'timestamp_label' => $dt->format('d/m/Y · H:i'),
                    'sort_ts' => $dt->timestamp,
                    'comment' => $commentText,
                    'source_label' => "{$krTitle} · Bài {$qNo} · {$typeLabel}",
                ]);
            }
        }

        // 3. Weekly evaluations (course_monthly_evaluations)
        if (Schema::hasTable('course_monthly_evaluations')) {
            $hasDraft = CourseMonthlyEvaluation::supportsDraftColumn();
            $evalRows = DB::table('course_monthly_evaluations as e')
                ->join('courses as c', 'c.id', '=', 'e.course_id')
                ->join('users as u', 'u.id', '=', 'e.user_id')
                ->leftJoin('study_programs as sp', 'sp.id', '=', 'c.program_id')
                ->where('e.eval_month', $weekKey)
                ->when($hasDraft, static fn ($q) => $q->where(static function ($w) {
                    $w->where('e.is_draft', 0)->orWhereNull('e.is_draft');
                }))
                ->where(static function ($w) {
                    $w->where('e.score_attitude', '>', 0)
                        ->orWhere('e.score_progress', '>', 0)
                        ->orWhere('e.score_participation', '>', 0)
                        ->orWhere(static function ($c) {
                            $c->whereNotNull('e.comment')->where('e.comment', '!=', '');
                        });
                })
                ->where(static function ($w) use ($teacherId) {
                    $w->where('e.teacher_id', $teacherId)
                        ->orWhere(static function ($sub) use ($teacherId) {
                            $sub->whereNull('e.teacher_id')->where('c.teacher_id', $teacherId);
                        });
                })
                ->orderByDesc('e.updated_at')
                ->select([
                    'e.id',
                    'e.user_id',
                    'e.comment',
                    'e.score_attitude',
                    'e.score_progress',
                    'e.score_participation',
                    'e.updated_at',
                    'e.created_at',
                    'u.full_name as student_name',
                    'u.username as student_username',
                    'c.title as course_title',
                    'sp.title as program_title',
                ])
                ->get();

            foreach ($evalRows as $row) {
                $studentName = trim((string) ($row->student_name ?: $row->student_username ?: 'Học viên #'.$row->user_id));
                $courseLabel = $this->formatCourseSubtitle((string) $row->course_title, (string) ($row->program_title ?? ''));
                $rawComment = trim(html_entity_decode(strip_tags((string) ($row->comment ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $rawComment = preg_replace('/\s+/u', ' ', $rawComment) ?? $rawComment;

                if ($rawComment === '') {
                    $scores = array_filter([
                        (int) ($row->score_attitude ?? 0),
                        (int) ($row->score_progress ?? 0),
                        (int) ($row->score_participation ?? 0),
                    ], static fn (int $s): bool => $s > 0);
                    $avg = $scores !== [] ? round(array_sum($scores) / count($scores), 1) : 0;
                    $scoreLabels = CourseMonthlyEvaluation::scoreLabels();
                    $label = $scoreLabels[(int) round($avg)] ?? 'Đã đánh giá';
                    $rawComment = $avg > 0 ? "{$label} ({$avg}/5)." : 'Đã đánh giá tuần.';
                }

                $tsRaw = (string) ($row->updated_at ?: $row->created_at ?: now());
                $dt = Carbon::parse($tsRaw);

                $pushItem((int) $row->user_id, $studentName, $courseLabel, [
                    'kind' => 'weekly',
                    'kind_label' => 'Đánh giá tuần',
                    'timestamp_label' => $dt->format('d/m/Y · H:i'),
                    'sort_ts' => $dt->timestamp,
                    'comment' => Str::limit($rawComment, 420),
                    'source_label' => "Đánh giá tuần {$weekMeta['week_num']} ({$weekMeta['range_short']})",
                ]);
            }
        }

        // Load student avatars cleanly in 1 query
        $studentIds = array_keys($studentBuckets);
        $avatarMap = [];
        if ($studentIds !== []) {
            foreach (User::query()->whereIn('id', $studentIds)->get(['id', 'avatar', 'full_name', 'username']) as $stu) {
                $avatarMap[(int) $stu->id] = $stu->avatarUrl();
            }
        }

        $students = [];
        $totalItems = 0;
        foreach ($studentBuckets as $sid => $bucket) {
            usort($bucket['items'], static fn (array $a, array $b): int => ($b['sort_ts'] <=> $a['sort_ts']));
            $count = count($bucket['items']);
            $totalItems += $count;
            $students[] = [
                'user_id' => $sid,
                'full_name' => $bucket['full_name'],
                'initials' => $bucket['initials'],
                'avatar_url' => $avatarMap[$sid] ?? null,
                'avatar_tone' => $bucket['avatar_tone'],
                'course_label' => $bucket['course_label'],
                'items_count' => $count,
                'latest_ts' => $bucket['latest_ts'],
                'items' => $bucket['items'],
            ];
        }

        usort($students, static function (array $a, array $b): int {
            if ($b['items_count'] !== $a['items_count']) {
                return $b['items_count'] <=> $a['items_count'];
            }

            return $b['latest_ts'] <=> $a['latest_ts'];
        });

        $evaluatedCount = $totalItems;
        $evaluatedStudentsCount = count($students);

        return [
            'ok' => true,
            'teacher' => [
                'id' => $teacherId,
                'full_name' => (string) ($teacher->full_name ?: $teacher->username),
                'username' => (string) $teacher->username,
                'phone' => (string) ($teacher->phone ?? ''),
                'email' => (string) ($teacher->email ?? ''),
                'role' => (string) $teacher->role,
                'role_label' => $teacher->role_label,
                'status' => (string) $teacher->status,
                'student_code' => (string) ($teacher->student_code ?? ''),
                'initials' => $teacher->initials,
                'avatar_url' => $teacher->avatarUrl(),
                'avatar_tone' => $this->avatarTone($teacherId),
                'active_courses_count' => count($activeCourseIds),
                'course_ids' => $activeCourseIds,
                'can_manage' => $teacherId !== $viewerId,
            ],
            'week' => $weekMeta,
            'evaluated_count' => $evaluatedCount,
            'evaluated_students_count' => $evaluatedStudentsCount,
            'assessments_graded_count' => (int) $metrics['assessments_graded'],
            'students' => $students,
            'empty_title' => 'Tuần này chưa có bài đánh giá',
            'empty_message' => ($teacher->full_name ?: $teacher->username)
                ." chưa đánh giá học sinh nào trong tuần {$weekMeta['week_num']}. Chọn tuần khác để xem các đánh giá trước đó.",
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{ok: bool, user: User, message: string, tab: string}
     */
    public function createMember(array $data): array
    {
        $courseIds = is_array($data['course_ids'] ?? null) ? $data['course_ids'] : [];
        $courseId = (int) ($data['course_id'] ?? 0);
        unset($data['course_ids'], $data['course_id']);

        $user = DB::transaction(function () use ($data, $courseIds, $courseId): User {
            $user = new User;

            if (($data['username'] ?? '') === '' && ! empty($data['phone'])) {
                $data['username'] = $user->generateUsernameFromPhone((string) $data['phone']);
            }

            $user->fill($data);
            $user->syncStudentCode();
            $user->save();

            if (in_array((string) $user->role, [UserRole::TEACHER, UserRole::LECTURER], true) && $courseIds !== []) {
                Course::query()
                    ->whereIn('id', $courseIds)
                    ->where('status', Course::STATUS_ACTIVE)
                    ->update(['teacher_id' => (int) $user->id]);
            }

            if (in_array((string) $user->role, UserRole::learnerRoles(), true)) {
                $targetCourseIds = $courseIds !== []
                    ? array_values(array_unique(array_map('intval', $courseIds)))
                    : ($courseId > 0 ? [$courseId] : []);
                $now = now();
                foreach ($targetCourseIds as $cid) {
                    if ($cid <= 0) {
                        continue;
                    }
                    $membership = new CourseMember([
                        'course_id' => $cid,
                        'user_id' => (int) $user->id,
                        'status' => CourseMember::STATUS_ACTIVE,
                        'joined_at' => $now,
                    ]);
                    $membership->applyActiveUserKey();
                    $membership->save();
                }
            }

            return $user;
        });

        $tab = $this->tabForRole((string) $user->role);
        $message = match ($tab) {
            self::TAB_ADMIN => 'Đã tạo tài khoản quản trị viên mới.',
            self::TAB_TEACHER => 'Đã tạo tài khoản giáo viên mới.',
            default => 'Đã tạo tài khoản học sinh mới.',
        };

        return [
            'ok' => true,
            'user' => $user,
            'message' => $message,
            'tab' => $tab,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{ok: bool, user: User, message: string, tab: string}
     */
    public function updateMember(User $user, array $data): array
    {
        $courseIds = is_array($data['course_ids'] ?? null) ? $data['course_ids'] : [];
        $courseId = (int) ($data['course_id'] ?? 0);
        unset($data['course_ids'], $data['course_id']);

        DB::transaction(function () use ($user, $data, $courseIds, $courseId): void {
            if (($data['username'] ?? '') === '' && ! empty($data['phone'])) {
                $data['username'] = $user->generateUsernameFromPhone((string) $data['phone']);
            }

            if (empty($data['password'])) {
                unset($data['password']);
            }

            $user->fill($data);
            $user->syncStudentCode();
            $user->save();

            if (in_array((string) $user->role, [UserRole::TEACHER, UserRole::LECTURER], true) && $courseIds !== []) {
                Course::query()
                    ->whereIn('id', $courseIds)
                    ->where('status', Course::STATUS_ACTIVE)
                    ->update(['teacher_id' => (int) $user->id]);
            }

            if (in_array((string) $user->role, UserRole::learnerRoles(), true)) {
                $targetCourseIds = $courseIds !== []
                    ? array_values(array_unique(array_filter(array_map('intval', $courseIds), static fn (int $id): bool => $id > 0)))
                    : ($courseId > 0 ? [$courseId] : []);
                $now = now();

                $activeRows = CourseMember::query()
                    ->where('user_id', (int) $user->id)
                    ->where('status', CourseMember::STATUS_ACTIVE)
                    ->get();

                foreach ($activeRows as $row) {
                    if (! in_array((int) $row->course_id, $targetCourseIds, true)) {
                        $row->fill([
                            'status' => CourseMember::STATUS_LEFT,
                            'left_at' => $now,
                        ]);
                        $row->applyActiveUserKey();
                        $row->save();
                    }
                }

                $stillActiveIds = $activeRows
                    ->filter(static fn (CourseMember $r): bool => in_array((int) $r->course_id, $targetCourseIds, true))
                    ->pluck('course_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();

                foreach ($targetCourseIds as $cid) {
                    if (in_array($cid, $stillActiveIds, true)) {
                        continue;
                    }

                    $existing = CourseMember::query()
                        ->where('course_id', $cid)
                        ->where('user_id', (int) $user->id)
                        ->first();

                    if ($existing) {
                        $existing->fill([
                            'status' => CourseMember::STATUS_ACTIVE,
                            'joined_at' => $now,
                            'left_at' => null,
                            'completed_at' => null,
                        ]);
                        $existing->applyActiveUserKey();
                        $existing->save();
                    } else {
                        $membership = new CourseMember([
                            'course_id' => $cid,
                            'user_id' => (int) $user->id,
                            'status' => CourseMember::STATUS_ACTIVE,
                            'joined_at' => $now,
                        ]);
                        $membership->applyActiveUserKey();
                        $membership->save();
                    }
                }
            }
        });

        return [
            'ok' => true,
            'user' => $user->fresh() ?? $user,
            'message' => 'Đã lưu thay đổi thông tin thành viên.',
            'tab' => $this->tabForRole((string) $user->role),
        ];
    }

    /**
     * @return array{ok: bool, message: string, status?: string}
     */
    public function toggleStatus(User $actor, User $target): array
    {
        if (! AdminPermission::canManageAccount($actor, $target)) {
            return ['ok' => false, 'message' => 'Chỉ Quản trị viên toàn quyền mới được khóa/mở khóa tài khoản Quản trị viên.'];
        }

        if ((int) $actor->id === (int) $target->id) {
            return ['ok' => false, 'message' => 'Không thể khóa tài khoản đang đăng nhập.'];
        }

        $target->status = $target->status === 'active' ? 'inactive' : 'active';
        $target->save();

        return [
            'ok' => true,
            'status' => (string) $target->status,
            'message' => $target->status === 'inactive' ? 'Đã khóa tài khoản.' : 'Đã mở khóa tài khoản.',
        ];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function deleteMember(User $actor, User $target): array
    {
        if (! AdminPermission::canManageAccount($actor, $target)) {
            return ['ok' => false, 'message' => 'Chỉ Quản trị viên toàn quyền mới được xóa tài khoản Quản trị viên.'];
        }

        if ((int) $actor->id === (int) $target->id) {
            return ['ok' => false, 'message' => 'Không thể xóa tài khoản đang đăng nhập.'];
        }

        if ($target->teachingCourses()->where('status', Course::STATUS_ACTIVE)->exists()) {
            return [
                'ok' => false,
                'message' => 'Giáo viên đang phụ trách khóa học hoạt động. Vui lòng chuyển khóa học sang giáo viên khác trước khi xóa.',
            ];
        }

        try {
            $target->delete();
        } catch (QueryException) {
            return [
                'ok' => false,
                'message' => 'Tài khoản đang có dữ liệu liên kết trong hệ thống. Bạn có thể khóa tài khoản thay vì xóa.',
            ];
        }

        return [
            'ok' => true,
            'message' => 'Đã xóa tài khoản thành công.',
        ];
    }

    /**
     * @param  list<int>  $teacherIds
     * @return array<int, list<int>>
     */
    private function courseIdsByTeacher(array $teacherIds): array
    {
        if ($teacherIds === []) {
            return [];
        }

        $map = [];
        $rows = Course::query()
            ->whereIn('teacher_id', $teacherIds)
            ->where('status', Course::STATUS_ACTIVE)
            ->get(['id', 'teacher_id']);

        foreach ($rows as $row) {
            $map[(int) $row->teacher_id][] = (int) $row->id;
        }

        return $map;
    }

    private function formatCourseSubtitle(string $courseTitle, string $programTitle): string
    {
        $courseTitle = trim($courseTitle);
        $programTitle = trim($programTitle);

        if ($courseTitle === '') {
            return $programTitle;
        }
        if ($programTitle === '' || str_contains(mb_strtolower($courseTitle, 'UTF-8'), mb_strtolower($programTitle, 'UTF-8'))) {
            return $courseTitle;
        }

        return "{$courseTitle} · {$programTitle}";
    }

    private function formatTeacherComment(string $raw, mixed $isCorrect): string
    {
        $raw = trim($raw);
        if ($raw !== '' && str_starts_with($raw, '{')) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $type = (string) ($decoded['type'] ?? '');
                if ($type === 'composite_fill_review') {
                    $parts = [];
                    $main = trim((string) ($decoded['comment'] ?? ''));
                    if ($main !== '') {
                        $parts[] = $main;
                    }
                    foreach (($decoded['items'] ?? []) as $item) {
                        if (is_array($item)) {
                            $sub = trim((string) ($item['comment'] ?? ''));
                            if ($sub !== '') {
                                $parts[] = $sub;
                            }
                        }
                    }
                    $raw = implode(' · ', $parts);
                } elseif ($type === 'phat_am_review' || array_key_exists('text', $decoded) || array_key_exists('comment', $decoded)) {
                    $text = trim((string) ($decoded['text'] ?? $decoded['comment'] ?? ''));
                    if ($text === '' && ! empty($decoded['recording'])) {
                        $text = 'Đã gửi nhận xét bằng ghi âm.';
                    }
                    $raw = $text;
                }
            }
        }

        $plain = trim(html_entity_decode(strip_tags($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $plain = preg_replace('/\s+/u', ' ', $plain) ?? $plain;

        if ($plain === '') {
            if ($isCorrect === 1 || $isCorrect === true || $isCorrect === '1') {
                return 'Đã chấm đạt yêu cầu.';
            }
            if ($isCorrect === 0 || $isCorrect === false || $isCorrect === '0') {
                return 'Đã chấm cần chỉnh sửa thêm.';
            }

            return 'Đã chấm nhận xét bài tập.';
        }

        return Str::limit($plain, 420);
    }
}
