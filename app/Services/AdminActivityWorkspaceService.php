<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseMember;
use App\Models\CourseMonthlyEvaluation;
use App\Models\CourseSession;
use App\Models\CourseSessionAttendance;
use App\Models\CourseSessionReflection;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserActivityLog;
use App\Models\UserLoginSession;
use App\Support\AdminPermission;
use App\Support\UserRole;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AdminActivityWorkspaceService
{
    public const TAB_ACCESS = 'access';
    public const TAB_COMMENTS = 'comments';
    public const TAB_REFLECTIONS = 'reflections';
    public const TAB_ATTENDANCE = 'attendance';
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
     * @return array<string, array{key: string, label: string, route_name: string}>
     */
    public function tabDefinitions(?User $viewer = null): array
    {
        $all = [
            self::TAB_ACCESS => [
                'key' => self::TAB_ACCESS,
                'label' => 'Lịch sử truy cập',
                'route_name' => 'activity-logs.index',
                'permission' => AdminPermission::ACTIVITY_ACCESS,
            ],
            self::TAB_COMMENTS => [
                'key' => self::TAB_COMMENTS,
                'label' => 'Nhận xét giáo viên',
                'route_name' => 'activity-comments.index',
                'permission' => AdminPermission::ACTIVITY_COMMENTS,
            ],
            self::TAB_REFLECTIONS => [
                'key' => self::TAB_REFLECTIONS,
                'label' => 'Phản hồi học sinh',
                'route_name' => 'activity-reflections.index',
                'permission' => AdminPermission::ACTIVITY_REFLECTIONS,
            ],
            self::TAB_ATTENDANCE => [
                'key' => self::TAB_ATTENDANCE,
                'label' => 'Điểm danh',
                'route_name' => 'activity-attendance.index',
                'permission' => AdminPermission::ACTIVITY_ATTENDANCE_VIEW,
            ],
        ];

        $viewer ??= auth()->user();
        if (! $viewer instanceof User) {
            return $all;
        }

        return array_filter(
            $all,
            static fn (array $tab): bool => $viewer->canAdmin($tab['permission'])
        );
    }

    /**
     * @return array<string, string>
     */
    public function roleFilterOptions(): array
    {
        return [
            '' => 'Tất cả vai trò',
            'admin' => 'Quản trị viên',
            'teacher' => 'Giáo viên',
            'student' => 'Học sinh',
        ];
    }

    public function avatarTone(int $userId): string
    {
        return self::AVATAR_TONES[abs($userId) % count(self::AVATAR_TONES)];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function buildWeekOptions(): array
    {
        $currentKey = CourseMonthlyEvaluation::currentWeekKey();
        $weeks = CourseMonthlyEvaluation::weekOptions(24);

        if (Schema::hasTable('user_login_sessions')) {
            $loginWeeks = DB::table('user_login_sessions')
                ->whereNotNull('login_at')
                ->selectRaw("DISTINCT DATE_FORMAT(login_at, '%x-W%v') as wk")
                ->orderByDesc('wk')
                ->limit(24)
                ->pluck('wk')
                ->all();
            foreach ($loginWeeks as $wk) {
                if (is_string($wk) && CourseMonthlyEvaluation::isWeeklyPeriod($wk)) {
                    $weeks[] = $wk;
                }
            }
        }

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

        $weeks = array_values(array_unique(array_filter(
            $weeks,
            static fn ($w): bool => is_string($w)
                && CourseMonthlyEvaluation::isWeeklyPeriod($w)
                && CourseMonthlyEvaluation::compareWeeklyPeriods($w, $currentKey) <= 0
        )));

        usort($weeks, static fn (string $a, string $b): int => CourseMonthlyEvaluation::compareWeeklyPeriods($b, $a));
        $weeks = array_slice($weeks, 0, 32);

        return array_map(fn (string $wk): array => $this->formatWeekMeta($wk), $weeks);
    }

    public function resolveWeekKey(?string $requested): string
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
        $isCurrent = $norm === CourseMonthlyEvaluation::currentWeekKey();

        return [
            'key' => $norm,
            'week_num' => $weekNum,
            'year' => $isoYear,
            'week_year' => "{$weekNum}/{$isoYear}",
            'is_current' => $isCurrent,
            'caption' => $isCurrent ? 'Số liệu theo tuần hiện tại' : 'Số liệu theo tuần đã chọn',
            'short_label' => "Tuần {$weekNum} · {$startShort}–{$endShort}",
            'picker_label' => "Tuần {$weekNum} · {$startShort}–{$endShort}".($isCurrent ? ' (hiện tại)' : ''),
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $endExclusive->format('Y-m-d'),
            'start_at' => $start->format('Y-m-d').' 00:00:00',
            'end_at' => $endExclusive->format('Y-m-d').' 00:00:00',
        ];
    }

    /**
     * @return list<array{id: int, title: string, program_title: string, teacher_name: string}>
     */
    public function activeCourses(int $programId = 0): array
    {
        return Course::query()
            ->with(['program:id,title', 'teacher:id,full_name,username'])
            ->where('status', '!=', Course::STATUS_CANCELLED)
            ->when($programId > 0, static fn ($query) => $query->where('program_id', $programId))
            ->orderBy('title')
            ->orderBy('id')
            ->get()
            ->map(static fn (Course $course): array => [
                'id' => (int) $course->id,
                'title' => (string) $course->title,
                'program_title' => (string) ($course->program?->title ?? ''),
                'teacher_name' => (string) ($course->teacher?->name ?? ''),
            ])
            ->values()
            ->all();
    }

    /**
     * Programs shown in the activity filters. Keep programs with historical
     * classes so admins can still search activity from completed cohorts.
     *
     * @return list<array{id: int, title: string}>
     */
    public function activityPrograms(): array
    {
        return StudyProgram::query()
            ->whereHas('courses', static fn ($query) => $query->where('status', '!=', Course::STATUS_CANCELLED))
            ->orderBy('title')
            ->orderBy('id')
            ->get(['id', 'title'])
            ->map(static fn (StudyProgram $program): array => [
                'id' => (int) $program->id,
                'title' => (string) $program->title,
            ])
            ->values()
            ->all();
    }

    private function normalizeActivityClassId(int $programId, int $courseId): int
    {
        if ($programId <= 0 || $courseId <= 0) {
            return $courseId;
        }

        return Course::query()->whereKey($courseId)->where('program_id', $programId)->exists()
            ? $courseId
            : 0;
    }

    /* ======================================================================
     * TAB 1: LỊCH SỬ TRUY CẬP (#1335:87451, #1337:79918)
     * ==================================================================== */

    /**
     * @param  array{q?: ?string, role?: ?string, week?: ?string, page?: int}  $params
     * @return array<string, mixed>
     */
    public function buildAccessTab(array $params): array
    {
        $weekOptions = $this->buildWeekOptions();
        $weekKey = $this->resolveWeekKey($params['week'] ?? null);
        $selectedWeek = $this->formatWeekMeta($weekKey);
        $search = trim((string) ($params['q'] ?? ''));
        $roleFilter = $this->normalizeRoleFilter($params['role'] ?? null);

        $roleGroupMap = [
            'admin' => UserRole::adminRoles(),
            'teacher' => [UserRole::TEACHER, UserRole::LECTURER],
            'student' => [UserRole::STUDENT, UserRole::STUDY_ABROAD_STUDENT],
        ];

        $accessStart = $selectedWeek['is_current'] ? now()->subDays(7) : $selectedWeek['start_at'];
        $accessEnd = $selectedWeek['is_current'] ? now()->addSecond() : $selectedWeek['end_at'];

        $query = DB::table('user_login_sessions as s')
            ->join('users as u', 'u.id', '=', 's.user_id')
            ->where('u.role', '!=', UserRole::GUEST)
            ->where(function ($w) use ($accessStart, $accessEnd) {
                $w->where(function ($in) use ($accessStart, $accessEnd) {
                    $in->where('s.login_at', '>=', $accessStart)
                        ->where('s.login_at', '<', $accessEnd);
                })->orWhere(function ($out) use ($accessStart, $accessEnd) {
                    $out->whereNotNull('s.logout_at')
                        ->where('s.logout_at', '>=', $accessStart)
                        ->where('s.logout_at', '<', $accessEnd);
                });
            });

        if ($roleFilter !== '' && isset($roleGroupMap[$roleFilter])) {
            $query->whereIn('u.role', $roleGroupMap[$roleFilter]);
        }

        if ($search !== '') {
            $query->where(function ($inner) use ($search) {
                $inner->where('u.full_name', 'like', "%{$search}%")
                    ->orWhere('u.username', 'like', "%{$search}%")
                    ->orWhere('u.phone', 'like', "%{$search}%")
                    ->orWhere('u.email', 'like', "%{$search}%")
                    ->orWhere('u.student_code', 'like', "%{$search}%");
            });
        }

        $paginator = $query
            ->select([
                's.id as session_id',
                's.user_id',
                's.login_at',
                's.logout_at',
                's.last_seen_at',
                'u.full_name',
                'u.username',
                'u.role',
                'u.avatar',
            ])
            ->orderByRaw('COALESCE(s.logout_at, s.login_at) DESC')
            ->orderByDesc('s.id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $rows = [];
        foreach ($paginator->items() as $item) {
            $uid = (int) $item->user_id;
            $name = trim((string) ($item->full_name ?: $item->username ?: 'Tài khoản #'.$uid));
            $isLogout = ! empty($item->logout_at);
            $tsRaw = (string) ($isLogout ? $item->logout_at : $item->login_at);
            $dt = Carbon::parse($tsRaw);
            $roleGroup = $this->roleGroupKey((string) $item->role);

            $userObj = new User(['avatar' => $item->avatar, 'full_name' => $item->full_name, 'username' => $item->username]);

            $rows[] = [
                'session_id' => (int) $item->session_id,
                'user_id' => $uid,
                'full_name' => $name,
                'initials' => User::initialsFrom($name),
                'avatar_url' => $userObj->avatarUrl(),
                'avatar_tone' => $this->avatarTone($uid),
                'role_group' => $roleGroup,
                'role_label' => UserRole::label((string) $item->role),
                'action_type' => $isLogout ? 'logout' : 'login',
                'action_label' => $isLogout ? 'Đăng xuất' : 'Đăng nhập',
                'time_label' => $dt->format('H:i · d/m/Y'),
            ];
        }

        $total = $paginator->total();
        $countSummary = $total > 0
            ? ($selectedWeek['is_current']
                ? "{$total} lượt truy cập trong 7 ngày qua"
                : "{$total} lượt truy cập trong tuần {$selectedWeek['week_year']}")
            : '0 lượt truy cập';

        return $this->basePayload(self::TAB_ACCESS, [
            'paginator' => $paginator,
            'rows' => $rows,
            'weekOptions' => $weekOptions,
            'selectedWeek' => $selectedWeek,
            'roleOptions' => $this->roleFilterOptions(),
            'courses' => [],
            'filters' => [
                'q' => $search,
                'role' => $roleFilter,
                'course_id' => 0,
                'week' => $selectedWeek['key'],
            ],
            'searchPlaceholder' => 'Tìm kiếm học viên',
            'countSummary' => $countSummary,
            'unitLabel' => 'lượt',
            'emptyTitle' => 'Chưa có lượt truy cập nào',
            'emptyDesc' => $search !== ''
                ? "Không có lượt truy cập nào khớp với “{$search}” trong tuần {$selectedWeek['week_year']}. Thử chọn tuần khác hoặc xóa từ khóa."
                : "Chưa có lượt truy cập nào trong tuần {$selectedWeek['week_year']}. Thử chọn tuần khác hoặc đổi bộ lọc Vai trò.",
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buildAccessDetail(int $sessionId): ?array
    {
        $session = UserLoginSession::query()->with('user')->find($sessionId);
        if (! $session || ! $session->user) {
            return null;
        }

        $user = $session->user;
        $isLogout = $session->logout_at !== null;
        $mainTime = $isLogout ? $session->logout_at : $session->login_at;
        $userTitle = trim($user->name.($user->student_code ? ' · '.$user->student_code : ''));

        $logs = UserActivityLog::query()
            ->where('login_session_id', $session->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(35)
            ->get();

        $events = [];

        // 1. Opening login event
        if ($session->login_at) {
            $loginDetail = $user->phone
                ? 'Đăng nhập bằng SĐT '.$user->phone
                : 'Đăng nhập bằng tài khoản @'.$user->username;
            if ($session->ip_address) {
                $loginDetail .= ' · IP '.$session->ip_address;
            }
            $events[] = [
                'title' => 'Đăng nhập',
                'time' => $session->login_at->format('H:i'),
                'detail' => $loginDetail,
            ];
        }

        // 2. Meaningful actions during the session (deduplicated consecutive labels)
        $prevSig = '';
        foreach ($logs as $log) {
            if (in_array((string) $log->action_type, ['login', 'logout'], true)) {
                continue;
            }
            $label = trim((string) ($log->action_label ?: 'Thao tác hệ thống'));
            $timeStr = $log->created_at ? $log->created_at->format('H:i') : '';
            $sig = $label.'|'.$timeStr;
            if ($sig === $prevSig) {
                continue;
            }
            $prevSig = $sig;

            $detailParts = [];
            if ($log->route_path) {
                $detailParts[] = '/'.ltrim((string) $log->route_path, '/');
            }
            if ($log->http_method && strtoupper((string) $log->http_method) !== 'GET') {
                $detailParts[] = 'Gửi thao tác ('.strtoupper((string) $log->http_method).')';
            }

            $events[] = [
                'title' => $label,
                'time' => $timeStr,
                'detail' => $detailParts !== [] ? implode(' · ', $detailParts) : 'Truy cập hệ thống',
            ];
            if (count($events) >= 18) {
                break;
            }
        }

        // 3. Closing logout or last seen summary
        $durationMins = 0;
        if ($session->login_at && ($session->logout_at || $session->last_seen_at)) {
            $endRef = $session->logout_at ?: $session->last_seen_at;
            $durationMins = max(0, (int) round($session->login_at->diffInSeconds($endRef) / 60));
        }
        if ($durationMins === 0 && (int) $session->active_seconds > 0) {
            $durationMins = max(1, (int) round(((int) $session->active_seconds) / 60));
        }

        if ($session->logout_at) {
            $events[] = [
                'title' => 'Đăng xuất',
                'time' => $session->logout_at->format('H:i'),
                'detail' => $durationMins > 0 ? "Phiên kéo dài {$durationMins} phút" : 'Đã đăng xuất khỏi hệ thống',
            ];
        } elseif ($session->last_seen_at && $session->login_at && $session->last_seen_at->gt($session->login_at)) {
            $events[] = [
                'title' => 'Hoạt động gần nhất',
                'time' => $session->last_seen_at->format('H:i'),
                'detail' => $durationMins > 0 ? "Thời lượng hoạt động ~{$durationMins} phút" : 'Phiên đang mở',
            ];
        }

        return [
            'ok' => true,
            'drawer_type' => 'access',
            'title' => 'Chi tiết truy cập',
            'footer_note' => 'Admin chỉ xem lịch sử truy cập, không chỉnh sửa.',
            'info' => [
                ['label' => 'Tài khoản', 'value' => $userTitle, 'pill' => false],
                ['label' => 'Vai trò', 'value' => $user->role_label, 'pill' => false],
                ['label' => 'Hoạt động', 'value' => $isLogout ? 'Đăng xuất' : 'Đăng nhập', 'pill' => false],
                ['label' => 'Thời gian', 'value' => $mainTime ? $mainTime->format('H:i · d/m/Y') : '—', 'pill' => true],
                ['label' => 'Thiết bị', 'value' => $this->parseUserAgent((string) ($session->user_agent ?? '')), 'pill' => false],
            ],
            'events' => $events,
            'legacy_url' => route('activity-logs.show', $user->id),
        ];
    }

    /* ======================================================================
     * TAB 2: NHẬN XÉT GIÁO VIÊN (#1335:87790, #1335:89543)
     * ==================================================================== */

    /**
     * @param  array{q?: ?string, program_id?: int, course_id?: int, week?: ?string, page?: int}  $params
     * @return array<string, mixed>
     */
    public function buildTeacherCommentsTab(array $params): array
    {
        $weekOptions = $this->buildWeekOptions();
        $weekKey = $this->resolveWeekKey($params['week'] ?? null);
        $selectedWeek = $this->formatWeekMeta($weekKey);
        $search = trim((string) ($params['q'] ?? ''));
        $programId = max(0, (int) ($params['program_id'] ?? 0));
        $courseId = $this->normalizeActivityClassId($programId, max(0, (int) ($params['course_id'] ?? 0)));
        $page = max(1, (int) ($params['page'] ?? 1));
        $programs = $this->activityPrograms();
        $courses = $this->activeCourses($programId);

        $allItems = [];

        // 1. Weekly evaluations (course_monthly_evaluations)
        if (Schema::hasTable('course_monthly_evaluations')) {
            $hasDraft = CourseMonthlyEvaluation::supportsDraftColumn();
            $q = DB::table('course_monthly_evaluations as e')
                ->join('courses as c', 'c.id', '=', 'e.course_id')
                ->join('users as stu', 'stu.id', '=', 'e.user_id')
                ->leftJoin('users as tch', 'tch.id', '=', DB::raw('COALESCE(e.teacher_id, c.teacher_id)'))
                ->where('e.eval_month', $weekKey)
                ->when($hasDraft, static fn ($qb) => $qb->where(static function ($w) {
                    $w->where('e.is_draft', 0)->orWhereNull('e.is_draft');
                }))
                ->where(static function ($w) {
                    $w->where('e.score_attitude', '>', 0)
                        ->orWhere('e.score_progress', '>', 0)
                        ->orWhere('e.score_participation', '>', 0)
                        ->orWhere(static function ($c) {
                            $c->whereNotNull('e.comment')->where('e.comment', '!=', '');
                        });
                });

            if ($courseId > 0) {
                $q->where('e.course_id', $courseId);
            }
            if ($programId > 0) {
                $q->where('c.program_id', $programId);
            }
            if ($search !== '') {
                $q->where(function ($w) use ($search) {
                    $w->where('e.comment', 'like', "%{$search}%")
                        ->orWhere('stu.full_name', 'like', "%{$search}%")
                        ->orWhere('stu.username', 'like', "%{$search}%")
                        ->orWhere('stu.student_code', 'like', "%{$search}%")
                        ->orWhere('tch.full_name', 'like', "%{$search}%")
                        ->orWhere('tch.username', 'like', "%{$search}%")
                        ->orWhere('c.title', 'like', "%{$search}%");
                });
            }

            foreach ($q->select([
                'e.id',
                'e.user_id as student_id',
                'e.comment',
                'e.score_attitude',
                'e.score_progress',
                'e.score_participation',
                'e.updated_at',
                'e.created_at',
                'c.title as course_title',
                'stu.full_name as student_name',
                'stu.username as student_username',
                'stu.avatar as student_avatar',
                'stu.student_code',
                'tch.id as teacher_id',
                'tch.full_name as teacher_name',
                'tch.username as teacher_username',
                'tch.avatar as teacher_avatar',
            ])->get() as $r) {
                $ts = Carbon::parse((string) ($r->updated_at ?: $r->created_at ?: now()));
                $plain = $this->cleanText((string) ($r->comment ?? ''));
                if ($plain === '') {
                    $avg = $this->averageScores([$r->score_attitude, $r->score_progress, $r->score_participation]);
                    $plain = $avg !== null ? "Điểm đánh giá tuần: {$avg}/5." : 'Đã gửi đánh giá tuần.';
                }
                $allItems[] = $this->makeCommentRow(
                    'weekly',
                    (int) $r->id,
                    (int) ($r->teacher_id ?? 0),
                    (string) ($r->teacher_name ?: $r->teacher_username ?: 'Giáo viên'),
                    $r->teacher_avatar,
                    (int) $r->student_id,
                    (string) ($r->student_name ?: $r->student_username ?: 'Học sinh'),
                    $r->student_avatar,
                    (string) $r->course_title,
                    "Đánh giá tuần {$selectedWeek['week_num']}",
                    $plain,
                    $ts,
                    $r->student_code
                );
            }
        }

        // 2. Session exercise comments
        if (Schema::hasTable('course_session_quiz_answers')) {
            $q = DB::table('course_session_quiz_answers as a')
                ->join('course_sessions as cs', 'cs.id', '=', 'a.course_session_id')
                ->join('courses as c', 'c.id', '=', 'cs.course_id')
                ->join('users as stu', 'stu.id', '=', 'a.user_id')
                ->leftJoin('users as tch', 'tch.id', '=', 'c.teacher_id')
                ->whereNotNull('a.teacher_graded_at')
                ->where('a.teacher_graded_at', '>=', $selectedWeek['start_at'])
                ->where('a.teacher_graded_at', '<', $selectedWeek['end_at'])
                ->whereNotNull('a.teacher_comment')
                ->where('a.teacher_comment', '!=', '');

            if ($courseId > 0) {
                $q->where('cs.course_id', $courseId);
            }
            if ($programId > 0) {
                $q->where('c.program_id', $programId);
            }
            if ($search !== '') {
                $q->where(function ($w) use ($search) {
                    $w->where('a.teacher_comment', 'like', "%{$search}%")
                        ->orWhere('stu.full_name', 'like', "%{$search}%")
                        ->orWhere('stu.student_code', 'like', "%{$search}%")
                        ->orWhere('tch.full_name', 'like', "%{$search}%")
                        ->orWhere('c.title', 'like', "%{$search}%");
                });
            }

            foreach ($q->select([
                'a.id',
                'a.user_id as student_id',
                'a.teacher_comment',
                'a.teacher_graded_at',
                'a.is_correct',
                'c.title as course_title',
                'stu.full_name as student_name',
                'stu.username as student_username',
                'stu.avatar as student_avatar',
                'stu.student_code',
                'tch.id as teacher_id',
                'tch.full_name as teacher_name',
                'tch.username as teacher_username',
                'tch.avatar as teacher_avatar',
            ])->get() as $r) {
                $ts = Carbon::parse((string) $r->teacher_graded_at);
                $plain = $this->formatTeacherComment((string) $r->teacher_comment, $r->is_correct);
                $allItems[] = $this->makeCommentRow(
                    'session',
                    (int) $r->id,
                    (int) ($r->teacher_id ?? 0),
                    (string) ($r->teacher_name ?: $r->teacher_username ?: 'Giáo viên'),
                    $r->teacher_avatar,
                    (int) $r->student_id,
                    (string) ($r->student_name ?: $r->student_username ?: 'Học sinh'),
                    $r->student_avatar,
                    (string) $r->course_title,
                    'Chấm bài tập',
                    $plain,
                    $ts,
                    $r->student_code
                );
            }
        }

        // 3. Knowledge review exercise comments
        if (Schema::hasTable('course_knowledge_review_answers')) {
            $q = DB::table('course_knowledge_review_answers as a')
                ->join('course_knowledge_reviews as kr', 'kr.id', '=', 'a.course_knowledge_review_id')
                ->join('courses as c', 'c.id', '=', 'kr.course_id')
                ->join('users as stu', 'stu.id', '=', 'a.user_id')
                ->leftJoin('users as tch', 'tch.id', '=', 'c.teacher_id')
                ->whereNotNull('a.teacher_graded_at')
                ->where('a.teacher_graded_at', '>=', $selectedWeek['start_at'])
                ->where('a.teacher_graded_at', '<', $selectedWeek['end_at'])
                ->whereNotNull('a.teacher_comment')
                ->where('a.teacher_comment', '!=', '');

            if ($courseId > 0) {
                $q->where('kr.course_id', $courseId);
            }
            if ($programId > 0) {
                $q->where('c.program_id', $programId);
            }
            if ($search !== '') {
                $q->where(function ($w) use ($search) {
                    $w->where('a.teacher_comment', 'like', "%{$search}%")
                        ->orWhere('stu.full_name', 'like', "%{$search}%")
                        ->orWhere('stu.student_code', 'like', "%{$search}%")
                        ->orWhere('tch.full_name', 'like', "%{$search}%")
                        ->orWhere('c.title', 'like', "%{$search}%");
                });
            }

            foreach ($q->select([
                'a.id',
                'a.user_id as student_id',
                'a.teacher_comment',
                'a.teacher_graded_at',
                'a.is_correct',
                'c.title as course_title',
                'stu.full_name as student_name',
                'stu.username as student_username',
                'stu.avatar as student_avatar',
                'stu.student_code',
                'tch.id as teacher_id',
                'tch.full_name as teacher_name',
                'tch.username as teacher_username',
                'tch.avatar as teacher_avatar',
            ])->get() as $r) {
                $ts = Carbon::parse((string) $r->teacher_graded_at);
                $plain = $this->formatTeacherComment((string) $r->teacher_comment, $r->is_correct);
                $allItems[] = $this->makeCommentRow(
                    'kr',
                    (int) $r->id,
                    (int) ($r->teacher_id ?? 0),
                    (string) ($r->teacher_name ?: $r->teacher_username ?: 'Giáo viên'),
                    $r->teacher_avatar,
                    (int) $r->student_id,
                    (string) ($r->student_name ?: $r->student_username ?: 'Học sinh'),
                    $r->student_avatar,
                    (string) $r->course_title,
                    'Chấm bài tập',
                    $plain,
                    $ts,
                    $r->student_code
                );
            }
        }

        // 4. Assessment comments (Bài kiểm tra)
        if (Schema::hasTable('course_assessment_answers')) {
            $q = DB::table('course_assessment_answers as a')
                ->join('course_assessments as ca', 'ca.id', '=', 'a.course_assessment_id')
                ->join('courses as c', 'c.id', '=', 'ca.course_id')
                ->join('users as stu', 'stu.id', '=', 'a.user_id')
                ->leftJoin('users as tch', 'tch.id', '=', 'c.teacher_id')
                ->whereNotNull('a.teacher_graded_at')
                ->where('a.teacher_graded_at', '>=', $selectedWeek['start_at'])
                ->where('a.teacher_graded_at', '<', $selectedWeek['end_at'])
                ->whereNotNull('a.teacher_comment')
                ->where('a.teacher_comment', '!=', '');

            if ($courseId > 0) {
                $q->where('ca.course_id', $courseId);
            }
            if ($programId > 0) {
                $q->where('c.program_id', $programId);
            }
            if ($search !== '') {
                $q->where(function ($w) use ($search) {
                    $w->where('a.teacher_comment', 'like', "%{$search}%")
                        ->orWhere('stu.full_name', 'like', "%{$search}%")
                        ->orWhere('stu.student_code', 'like', "%{$search}%")
                        ->orWhere('tch.full_name', 'like', "%{$search}%")
                        ->orWhere('c.title', 'like', "%{$search}%");
                });
            }

            foreach ($q->select([
                'a.id',
                'a.user_id as student_id',
                'a.teacher_comment',
                'a.teacher_graded_at',
                'a.is_correct',
                'c.title as course_title',
                'stu.full_name as student_name',
                'stu.username as student_username',
                'stu.avatar as student_avatar',
                'stu.student_code',
                'tch.id as teacher_id',
                'tch.full_name as teacher_name',
                'tch.username as teacher_username',
                'tch.avatar as teacher_avatar',
            ])->get() as $r) {
                $ts = Carbon::parse((string) $r->teacher_graded_at);
                $plain = $this->formatTeacherComment((string) $r->teacher_comment, $r->is_correct);
                $allItems[] = $this->makeCommentRow(
                    'assessment',
                    (int) $r->id,
                    (int) ($r->teacher_id ?? 0),
                    (string) ($r->teacher_name ?: $r->teacher_username ?: 'Giáo viên'),
                    $r->teacher_avatar,
                    (int) $r->student_id,
                    (string) ($r->student_name ?: $r->student_username ?: 'Học sinh'),
                    $r->student_avatar,
                    (string) $r->course_title,
                    'Bài kiểm tra',
                    $plain,
                    $ts,
                    $r->student_code
                );
            }
        }

        usort($allItems, static fn (array $a, array $b): int => $b['sort_ts'] <=> $a['sort_ts']);

        $total = count($allItems);
        $perPage = self::PER_PAGE;
        $slice = array_slice($allItems, ($page - 1) * $perPage, $perPage);
        $paginator = new LengthAwarePaginator(
            $slice,
            $total,
            $perPage,
            $page,
            [
                'path' => route('activity-comments.index'),
                'query' => array_filter([
                    'q' => $search !== '' ? $search : null,
                    'program_id' => $programId > 0 ? $programId : null,
                    'course_id' => $courseId > 0 ? $courseId : null,
                    'week' => $selectedWeek['key'],
                ]),
            ]
        );

        $countSummary = $total > 0
            ? "{$total} nhận xét trong tuần {$selectedWeek['week_year']}"
            : '0 nhận xét';

        return $this->basePayload(self::TAB_COMMENTS, [
            'paginator' => $paginator,
            'rows' => $slice,
            'weekOptions' => $weekOptions,
            'selectedWeek' => $selectedWeek,
            'roleOptions' => [],
            'programs' => $programs,
            'courses' => $courses,
            'filters' => [
                'q' => $search,
                'role' => '',
                'program_id' => $programId,
                'course_id' => $courseId,
                'week' => $selectedWeek['key'],
            ],
            'searchPlaceholder' => 'Tìm giáo viên hoặc học sinh…',
            'countSummary' => $countSummary,
            'unitLabel' => 'nhận xét',
            'emptyTitle' => 'Chưa có nhận xét nào',
            'emptyDesc' => $search !== ''
                ? "Không có nhận xét nào khớp với “{$search}” trong tuần {$selectedWeek['week_year']}. Thử chọn tuần khác hoặc xóa từ khóa."
                : "Chưa có nhận xét giáo viên nào trong tuần {$selectedWeek['week_year']}. Thử chọn tuần khác hoặc đổi bộ lọc Khóa học, Lớp học.",
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buildTeacherCommentDetail(string $kind, int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        if ($kind === 'weekly') {
            $eval = CourseMonthlyEvaluation::query()
                ->with(['course.program', 'course.teacher', 'student', 'teacher'])
                ->find($id);
            if (! $eval) {
                return null;
            }

            $teacher = $eval->teacher ?? $eval->course?->teacher;
            $student = $eval->student;
            $course = $eval->course;
            $parsed = CourseMonthlyEvaluation::parseEvalWeek((string) $eval->eval_month);
            $weekLabel = CourseMonthlyEvaluation::isWeeklyPeriod((string) $eval->eval_month)
                ? 'Đánh giá tuần '.$parsed['week']
                : CourseMonthlyEvaluation::formatPeriodLabel((string) $eval->eval_month);

            $scoreLabels = CourseMonthlyEvaluation::scoreLabels();
            $sAtt = (int) ($eval->score_attitude ?? 0);
            $sProg = (int) ($eval->score_progress ?? 0);
            $sPart = (int) ($eval->score_participation ?? 0);
            $avg = $this->averageScores([$sAtt, $sProg, $sPart]);
            $avgFormatted = $avg !== null ? str_replace('.', ',', number_format($avg, 1)) : '—';

            $recordedAt = $eval->updated_at ?? $eval->created_at;

            return [
                'ok' => true,
                'drawer_type' => 'comment_weekly',
                'title' => 'Chi tiết nhận xét',
                'footer_note' => 'Admin chỉ xem, không chỉnh sửa nhận xét',
                'info' => [
                    ['label' => 'Giáo viên', 'value' => $teacher?->name ?? 'Giáo viên', 'pill' => false],
                    ['label' => 'Học sinh', 'value' => trim(($student?->name ?? 'Học sinh').($student?->student_code ? ' · '.$student->student_code : '')), 'pill' => false],
                    ['label' => 'Khóa học', 'value' => $this->formatCourseLabel($course?->title ?? '', $course?->program?->title ?? '', $course?->id), 'pill' => false],
                    ['label' => 'Loại', 'value' => $weekLabel, 'pill' => true],
                    ['label' => 'Ghi nhận lúc', 'value' => $recordedAt ? $recordedAt->format('H:i · d/m/Y') : '—', 'pill' => false],
                ],
                'section_title' => $weekLabel,
                'overall_score' => $avg !== null ? "{$avgFormatted} / 5" : 'Chưa chấm điểm',
                'criteria' => [
                    [
                        'tone' => 'orange',
                        'icon' => 'heart',
                        'label' => 'Thái độ học tập',
                        'level' => $scoreLabels[$sAtt] ?? 'Chưa chấm',
                        'score' => $sAtt,
                        'pct' => min(100, max(0, $sAtt * 20)),
                    ],
                    [
                        'tone' => 'blue',
                        'icon' => 'book',
                        'label' => 'Bài tập',
                        'level' => $scoreLabels[$sProg] ?? 'Chưa chấm',
                        'score' => $sProg,
                        'pct' => min(100, max(0, $sProg * 20)),
                    ],
                    [
                        'tone' => 'purple',
                        'icon' => 'user',
                        'label' => 'Chuyên cần',
                        'level' => $scoreLabels[$sPart] ?? 'Chưa chấm',
                        'score' => $sPart,
                        'pct' => min(100, max(0, $sPart * 20)),
                    ],
                ],
                'comment' => $this->cleanText((string) ($eval->comment ?? '')) ?: 'Không có ghi chú bổ sung.',
            ];
        }

        if ($kind === 'session') {
            $row = DB::table('course_session_quiz_answers as a')
                ->join('course_sessions as cs', 'cs.id', '=', 'a.course_session_id')
                ->join('courses as c', 'c.id', '=', 'cs.course_id')
                ->join('users as stu', 'stu.id', '=', 'a.user_id')
                ->leftJoin('users as tch', 'tch.id', '=', 'c.teacher_id')
                ->leftJoin('study_programs as sp', 'sp.id', '=', 'c.program_id')
                ->leftJoin('course_session_questions as q', 'q.id', '=', 'a.question_id')
                ->where('a.id', $id)
                ->select([
                    'a.teacher_comment',
                    'a.teacher_graded_at',
                    'a.is_correct',
                    'cs.sort_order as session_order',
                    'cs.title as session_title',
                    'q.sort_order as question_order',
                    'q.question_type',
                    'c.title as course_title',
                    'sp.title as program_title',
                    'stu.full_name as student_name',
                    'stu.username as student_username',
                    'stu.student_code',
                    'tch.full_name as teacher_name',
                    'tch.username as teacher_username',
                ])
                ->first();

            if (! $row) {
                return null;
            }

            $dt = $row->teacher_graded_at ? Carbon::parse((string) $row->teacher_graded_at) : null;
            $typeLabel = self::QUESTION_TYPE_LABELS[(string) ($row->question_type ?? '')] ?? 'Bài tập';
            $src = 'Buổi '.max(1, (int) ($row->session_order ?? 1)).' · Câu '.max(1, (int) ($row->question_order ?? 1)).' · '.$typeLabel;

            return $this->makeExerciseCommentDetail(
                (string) ($row->teacher_name ?: $row->teacher_username ?: 'Giáo viên'),
                trim((string) ($row->student_name ?: $row->student_username).($row->student_code ? ' · '.$row->student_code : '')),
                $this->formatCourseLabel((string) $row->course_title, (string) ($row->program_title ?? '')),
                'Chấm bài tập',
                $dt ? $dt->format('H:i · d/m/Y') : '—',
                $src,
                $row->is_correct,
                $this->formatTeacherComment((string) ($row->teacher_comment ?? ''), $row->is_correct)
            );
        }

        if ($kind === 'kr') {
            $row = DB::table('course_knowledge_review_answers as a')
                ->join('course_knowledge_reviews as kr', 'kr.id', '=', 'a.course_knowledge_review_id')
                ->join('courses as c', 'c.id', '=', 'kr.course_id')
                ->join('users as stu', 'stu.id', '=', 'a.user_id')
                ->leftJoin('users as tch', 'tch.id', '=', 'c.teacher_id')
                ->leftJoin('study_programs as sp', 'sp.id', '=', 'c.program_id')
                ->leftJoin('course_knowledge_review_questions as q', 'q.id', '=', 'a.question_id')
                ->where('a.id', $id)
                ->select([
                    'a.teacher_comment',
                    'a.teacher_graded_at',
                    'a.is_correct',
                    'kr.title as kr_title',
                    'q.sort_order as question_order',
                    'q.question_type',
                    'c.title as course_title',
                    'sp.title as program_title',
                    'stu.full_name as student_name',
                    'stu.username as student_username',
                    'stu.student_code',
                    'tch.full_name as teacher_name',
                    'tch.username as teacher_username',
                ])
                ->first();

            if (! $row) {
                return null;
            }

            $dt = $row->teacher_graded_at ? Carbon::parse((string) $row->teacher_graded_at) : null;
            $typeLabel = self::QUESTION_TYPE_LABELS[(string) ($row->question_type ?? '')] ?? 'Ôn tập';
            $src = trim((string) ($row->kr_title ?: 'Ôn tập kiến thức')).' · Câu '.max(1, (int) ($row->question_order ?? 1)).' · '.$typeLabel;

            return $this->makeExerciseCommentDetail(
                (string) ($row->teacher_name ?: $row->teacher_username ?: 'Giáo viên'),
                trim((string) ($row->student_name ?: $row->student_username).($row->student_code ? ' · '.$row->student_code : '')),
                $this->formatCourseLabel((string) $row->course_title, (string) ($row->program_title ?? '')),
                'Chấm bài tập',
                $dt ? $dt->format('H:i · d/m/Y') : '—',
                $src,
                $row->is_correct,
                $this->formatTeacherComment((string) ($row->teacher_comment ?? ''), $row->is_correct)
            );
        }

        if ($kind === 'assessment') {
            $row = DB::table('course_assessment_answers as a')
                ->join('course_assessments as ca', 'ca.id', '=', 'a.course_assessment_id')
                ->join('courses as c', 'c.id', '=', 'ca.course_id')
                ->join('users as stu', 'stu.id', '=', 'a.user_id')
                ->leftJoin('users as tch', 'tch.id', '=', 'c.teacher_id')
                ->leftJoin('study_programs as sp', 'sp.id', '=', 'c.program_id')
                ->where('a.id', $id)
                ->select([
                    'a.teacher_comment',
                    'a.teacher_graded_at',
                    'a.is_correct',
                    'ca.title as assessment_title',
                    'c.title as course_title',
                    'sp.title as program_title',
                    'stu.full_name as student_name',
                    'stu.username as student_username',
                    'stu.student_code',
                    'tch.full_name as teacher_name',
                    'tch.username as teacher_username',
                ])
                ->first();

            if (! $row) {
                return null;
            }

            $dt = $row->teacher_graded_at ? Carbon::parse((string) $row->teacher_graded_at) : null;

            return $this->makeExerciseCommentDetail(
                (string) ($row->teacher_name ?: $row->teacher_username ?: 'Giáo viên'),
                trim((string) ($row->student_name ?: $row->student_username).($row->student_code ? ' · '.$row->student_code : '')),
                $this->formatCourseLabel((string) $row->course_title, (string) ($row->program_title ?? '')),
                'Bài kiểm tra',
                $dt ? $dt->format('H:i · d/m/Y') : '—',
                trim((string) ($row->assessment_title ?: 'Bài kiểm tra')),
                $row->is_correct,
                $this->formatTeacherComment((string) ($row->teacher_comment ?? ''), $row->is_correct)
            );
        }

        return null;
    }

    /* ======================================================================
     * TAB 3: PHẢN HỒI HỌC SINH (#1335:88487, #1337:80333)
     * ==================================================================== */

    /**
     * @param  array{q?: ?string, program_id?: int, course_id?: int, week?: ?string}  $params
     * @return array<string, mixed>
     */
    public function buildStudentFeedbackTab(array $params): array
    {
        $weekOptions = $this->buildWeekOptions();
        $weekKey = $this->resolveWeekKey($params['week'] ?? null);
        $selectedWeek = $this->formatWeekMeta($weekKey);
        $search = trim((string) ($params['q'] ?? ''));
        $programId = max(0, (int) ($params['program_id'] ?? 0));
        $courseId = $this->normalizeActivityClassId($programId, max(0, (int) ($params['course_id'] ?? 0)));
        $programs = $this->activityPrograms();
        $courses = $this->activeCourses($programId);

        $query = CourseSessionReflection::query()
            ->with([
                'user:id,full_name,username,avatar,student_code',
                'session:id,course_id,title,sort_order,session_date,status',
                'session.course:id,title',
            ])
            ->where(function ($w) {
                $w->where(function ($c) {
                    $c->whereNotNull('student_comment')->where('student_comment', '!=', '');
                })->orWhere('session_rating', '>', 0);
            })
            ->whereHas('session', static fn ($s) => $s->where('status', '!=', 'cancelled'))
            ->where('updated_at', '>=', $selectedWeek['start_at'])
            ->where('updated_at', '<', $selectedWeek['end_at']);

        if ($courseId > 0) {
            $query->whereHas('session', static fn ($s) => $s->where('course_id', $courseId));
        }
        if ($programId > 0) {
            $query->whereHas('session.course', static fn ($c) => $c->where('program_id', $programId));
        }

        if ($search !== '') {
            $query->where(function ($inner) use ($search) {
                $inner->where('student_comment', 'like', "%{$search}%")
                    ->orWhereHas('user', static function ($u) use ($search) {
                        $u->where('full_name', 'like', "%{$search}%")
                            ->orWhere('username', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    })
                    ->orWhereHas('session', static function ($s) use ($search) {
                        $s->where('title', 'like', "%{$search}%")
                            ->orWhereHas('course', static fn ($c) => $c->where('title', 'like', "%{$search}%"));
                    });
            });
        }

        $paginator = $query
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $rows = [];
        foreach ($paginator->items() as $ref) {
            $stu = $ref->user;
            $uid = (int) ($stu?->id ?? $ref->user_id);
            $stuName = (string) ($stu?->name ?: 'Học sinh #'.$uid);
            $rating = (int) ($ref->session_rating ?? 0);
            $highlights = $ref->normalizedHighlights();
            $text = $this->cleanText((string) ($ref->student_comment ?? ''));
            $parts = [];
            if ($rating > 0) {
                $parts[] = "★ {$rating}/5";
                $parts[] = CourseSessionReflection::ratingLabel($rating);
            }
            if ($text !== '') {
                $parts[] = $text;
            } elseif ($highlights !== []) {
                $parts[] = implode(' · ', $highlights);
            }
            $text = implode(' · ', array_filter($parts)) ?: 'Đã gửi phản hồi buổi học.';
            $dt = $ref->updated_at ?? $ref->created_at ?? now();

            $rows[] = [
                'id' => (int) $ref->id,
                'user_id' => $uid,
                'student_name' => $stuName,
                'initials' => User::initialsFrom($stuName),
                'avatar_url' => $stu?->avatarUrl(),
                'avatar_tone' => $this->avatarTone($uid),
                'course_title' => $ref->session?->course?->publicCode() ?? '—',
                'content' => Str::limit($text, 120),
                'date_label' => $dt->format('d/m/Y'),
            ];
        }

        $total = $paginator->total();
        $countSummary = $total > 0
            ? "{$total} phản hồi trong tuần {$selectedWeek['week_year']}"
            : '0 phản hồi';

        return $this->basePayload(self::TAB_REFLECTIONS, [
            'paginator' => $paginator,
            'rows' => $rows,
            'weekOptions' => $weekOptions,
            'selectedWeek' => $selectedWeek,
            'roleOptions' => [],
            'programs' => $programs,
            'courses' => $courses,
            'filters' => [
                'q' => $search,
                'role' => '',
                'program_id' => $programId,
                'course_id' => $courseId,
                'week' => $selectedWeek['key'],
            ],
            'searchPlaceholder' => 'Tìm học sinh hoặc nội dung…',
            'countSummary' => $countSummary,
            'unitLabel' => 'phản hồi',
            'emptyTitle' => 'Chưa có phản hồi nào',
            'emptyDesc' => $search !== ''
                ? "Không có phản hồi nào khớp với “{$search}” trong tuần {$selectedWeek['week_year']}. Thử chọn tuần khác hoặc xóa từ khóa."
                : "Chưa có phản hồi học sinh nào trong tuần {$selectedWeek['week_year']}. Thử chọn tuần khác hoặc đổi bộ lọc Khóa học, Lớp học.",
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buildStudentFeedbackDetail(int $reflectionId): ?array
    {
        $ref = CourseSessionReflection::query()
            ->with(['user', 'session.course.program'])
            ->find($reflectionId);
        if (! $ref) {
            return null;
        }

        $stu = $ref->user;
        $session = $ref->session;
        $course = $session?->course;
        $rating = (int) ($ref->session_rating ?? 0);
        $highlights = $ref->normalizedHighlights();
        $ratingLabel = CourseSessionReflection::ratingLabel($rating);
        $dt = $ref->updated_at ?? $ref->created_at;
        $sessionOrder = max(1, (int) ($session?->sort_order ?? 1));
        $sessionTitle = trim((string) ($session?->title ?? ''));
        $heading = 'Buổi '.$sessionOrder.($sessionTitle !== '' ? ' · '.$sessionTitle : '');
        $comment = $this->cleanText((string) ($ref->student_comment ?? ''));
        if ($comment === '') {
            $comment = $rating > 0
                ? "Học sinh đánh giá buổi học {$rating}/5 sao (không kèm ghi chú thêm)."
                : 'Không có nội dung ghi chú.';
        }

        return [
            'ok' => true,
            'drawer_type' => 'feedback',
            'title' => 'Chi tiết phản hồi',
            'footer_note' => 'Admin chỉ xem phản hồi; phản hồi được chuyển tới giáo viên phụ trách.',
            'info' => [
                ['label' => 'Học sinh', 'value' => trim(($stu?->name ?? 'Học sinh').($stu?->student_code ? ' · '.$stu->student_code : '')), 'pill' => false],
                ['label' => 'Khóa học', 'value' => $this->formatCourseLabel($course?->title ?? '', $course?->program?->title ?? '', $course?->id), 'pill' => false],
                ['label' => 'Loại', 'value' => 'Góp ý bài học', 'pill' => false],
                ['label' => 'Gửi lúc', 'value' => $dt ? $dt->format('H:i · d/m/Y') : '—', 'pill' => true],
                ['label' => 'Trạng thái', 'value' => 'Đã xem', 'pill' => false],
            ],
            'heading' => $heading,
            'rating' => $rating,
            'rating_label' => $ratingLabel,
            'rating_badge' => $rating > 0
                ? 'Đánh giá: '.($ratingLabel !== '' ? "{$ratingLabel} ({$rating}/5)" : "{$rating}/5")
                : 'Chưa chấm sao',
            'highlights' => $highlights,
            'comment' => $comment,
        ];
    }

    /* ======================================================================
     * TAB 4: ĐIỂM DANH (#1335:89184, #1337:80587)
     * ==================================================================== */

    /**
     * @param  array{q?: ?string, program_id?: int, course_id?: int, week?: ?string}  $params
     * @return array<string, mixed>
     */
    public function buildAttendanceTab(array $params): array
    {
        $weekOptions = $this->buildWeekOptions();
        $weekKey = $this->resolveWeekKey($params['week'] ?? null);
        $selectedWeek = $this->formatWeekMeta($weekKey);
        $search = trim((string) ($params['q'] ?? ''));
        $programId = max(0, (int) ($params['program_id'] ?? 0));
        $courseId = $this->normalizeActivityClassId($programId, max(0, (int) ($params['course_id'] ?? 0)));
        $programs = $this->activityPrograms();
        $courses = $this->activeCourses($programId);

        $query = DB::table('course_sessions as cs')
            ->join('courses as c', 'c.id', '=', 'cs.course_id')
            ->leftJoin('users as tch', 'tch.id', '=', 'c.teacher_id')
            ->where('cs.status', '!=', 'cancelled')
            ->where('c.status', '!=', Course::STATUS_CANCELLED)
            ->whereExists(function ($ex) {
                $ex->select(DB::raw(1))
                    ->from('course_session_attendance as a')
                    ->whereColumn('a.session_id', 'cs.id');
            })
            ->where(function ($w) use ($selectedWeek) {
                $w->where(function ($d) use ($selectedWeek) {
                    $d->whereNotNull('cs.session_date')
                        ->whereDate('cs.session_date', '>=', $selectedWeek['start_date'])
                        ->whereDate('cs.session_date', '<', $selectedWeek['end_date']);
                })->orWhere(function ($fb) use ($selectedWeek) {
                    $fb->whereNull('cs.session_date')
                        ->whereExists(function ($ex) use ($selectedWeek) {
                            $ex->select(DB::raw(1))
                                ->from('course_session_attendance as a2')
                                ->whereColumn('a2.session_id', 'cs.id')
                                ->where('a2.joined_at', '>=', $selectedWeek['start_at'])
                                ->where('a2.joined_at', '<', $selectedWeek['end_at']);
                        });
                });
            });

        if ($courseId > 0) {
            $query->where('cs.course_id', $courseId);
        }
        if ($programId > 0) {
            $query->where('c.program_id', $programId);
        }

        if ($search !== '') {
            $courseCodeId = preg_match('/^DH-(\d+)$/i', $search, $matches) === 1 ? (int) $matches[1] : 0;
            $query->where(function ($w) use ($search, $courseCodeId) {
                $w->where('c.title', 'like', "%{$search}%")
                    ->orWhere('cs.title', 'like', "%{$search}%")
                    ->orWhere('tch.full_name', 'like', "%{$search}%")
                    ->orWhere('tch.username', 'like', "%{$search}%");
                if ($courseCodeId > 0) {
                    $w->orWhere('c.id', $courseCodeId);
                }
            });
        }

        $paginator = $query
            ->select([
                'cs.id as session_id',
                'cs.course_id',
                'cs.title as session_title',
                'cs.sort_order as session_order',
                'cs.session_date',
                'cs.start_time',
                'c.title as course_title',
                'tch.full_name as teacher_name',
                'tch.username as teacher_username',
            ])
            ->orderByDesc('cs.session_date')
            ->orderByDesc('cs.start_time')
            ->orderByDesc('cs.id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $sessionIds = array_map(static fn ($r): int => (int) $r->session_id, $paginator->items());
        $courseIds = array_values(array_unique(array_map(static fn ($r): int => (int) $r->course_id, $paginator->items())));

        // Bulk load active member counts per course
        $memberCounts = [];
        if ($courseIds !== []) {
            foreach (DB::table('course_members')
                ->whereIn('course_id', $courseIds)
                ->where('status', CourseMember::STATUS_ACTIVE)
                ->selectRaw('course_id, COUNT(*) as cnt')
                ->groupBy('course_id')
                ->get() as $mc) {
                $memberCounts[(int) $mc->course_id] = (int) $mc->cnt;
            }
        }

        // Bulk load attendance present & late counts per session
        $attCounts = [];
        if ($sessionIds !== []) {
            $hasStatus = CourseSessionAttendance::supportsStatusColumn();
            $attRows = DB::table('course_session_attendance')
                ->whereIn('session_id', $sessionIds)
                ->select($hasStatus ? ['session_id', 'attendance_status', 'joined_at'] : ['session_id', 'joined_at'])
                ->get();

            foreach ($attRows as $ar) {
                $sid = (int) $ar->session_id;
                if (! isset($attCounts[$sid])) {
                    $attCounts[$sid] = ['present' => 0, 'late' => 0, 'latest_at' => null];
                }
                $st = $hasStatus ? strtolower(trim((string) ($ar->attendance_status ?? 'present'))) : 'present';
                if ($st === CourseSessionAttendance::STATUS_LATE) {
                    $attCounts[$sid]['late']++;
                } else {
                    $attCounts[$sid]['present']++;
                }
                if ($ar->joined_at && ($attCounts[$sid]['latest_at'] === null || $ar->joined_at > $attCounts[$sid]['latest_at'])) {
                    $attCounts[$sid]['latest_at'] = (string) $ar->joined_at;
                }
            }
        }

        $rows = [];
        foreach ($paginator->items() as $item) {
            $sid = (int) $item->session_id;
            $cid = (int) $item->course_id;
            $present = $attCounts[$sid]['present'] ?? 0;
            $late = $attCounts[$sid]['late'] ?? 0;
            $totalMembers = max($present + $late, $memberCounts[$cid] ?? 0);
            $absent = max(0, $totalMembers - $present - $late);

            $dateLabel = $item->session_date
                ? Carbon::parse((string) $item->session_date)->format('d/m/Y')
                : ($attCounts[$sid]['latest_at'] ? Carbon::parse($attCounts[$sid]['latest_at'])->format('d/m/Y') : '—');
            $timePart = $item->start_time
                ? substr((string) $item->start_time, 0, 5)
                : ($attCounts[$sid]['latest_at'] ? Carbon::parse($attCounts[$sid]['latest_at'])->format('H:i') : '');
            $timeLabel = $timePart !== '' ? "{$dateLabel} · {$timePart}" : $dateLabel;

            $rows[] = [
                'session_id' => $sid,
                'course_id' => $cid,
                'course_title' => $this->activityCourseCode((int) $item->course_id, (string) $item->course_title),
                'session_label' => 'Buổi '.max(1, (int) ($item->session_order ?? 1)),
                'time_label' => $timeLabel,
                'present_count' => $present + $late,
                'absent_count' => $absent,
                'late_count' => $late,
                'teacher_name' => trim((string) ($item->teacher_name ?: $item->teacher_username ?: '—')),
            ];
        }

        $total = $paginator->total();
        $countSummary = $total > 0
            ? "{$total} buổi đã điểm danh trong tuần {$selectedWeek['week_year']}"
            : '0 buổi đã điểm danh';

        return $this->basePayload(self::TAB_ATTENDANCE, [
            'paginator' => $paginator,
            'rows' => $rows,
            'weekOptions' => $weekOptions,
            'selectedWeek' => $selectedWeek,
            'roleOptions' => [],
            'programs' => $programs,
            'courses' => $courses,
            'filters' => [
                'q' => $search,
                'role' => '',
                'program_id' => $programId,
                'course_id' => $courseId,
                'week' => $selectedWeek['key'],
            ],
            'searchPlaceholder' => 'Tìm mã khóa hoặc giáo viên…',
            'countSummary' => $countSummary,
            'unitLabel' => 'buổi',
            'emptyTitle' => 'Chưa có buổi điểm danh nào',
            'emptyDesc' => $search !== ''
                ? "Không có buổi điểm danh nào khớp với “{$search}” trong tuần {$selectedWeek['week_year']}. Thử chọn tuần khác hoặc xóa từ khóa."
                : "Chưa có buổi học nào được điểm danh trong tuần {$selectedWeek['week_year']}. Thử chọn tuần khác hoặc đổi bộ lọc Khóa học, Lớp học.",
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buildAttendanceSessionDetail(int $sessionId): ?array
    {
        $session = CourseSession::query()
            ->with(['course.program', 'course.teacher'])
            ->find($sessionId);
        if (! $session || ! $session->course) {
            return null;
        }

        $course = $session->course;
        $members = CourseMember::query()
            ->with('user:id,full_name,username')
            ->where('course_id', $course->id)
            ->where('status', CourseMember::STATUS_ACTIVE)
            ->orderBy('id')
            ->get();

        $attRows = CourseSessionAttendance::query()
            ->with('user:id,full_name,username')
            ->where('session_id', $session->id)
            ->get();

        $attByUser = [];
        $latestJoined = null;
        $hasStatus = CourseSessionAttendance::supportsStatusColumn();
        foreach ($attRows as $ar) {
            $uid = (int) $ar->user_id;
            $st = $hasStatus ? strtolower(trim((string) ($ar->attendance_status ?? 'present'))) : 'present';
            $attByUser[$uid] = [
                'status' => $st === CourseSessionAttendance::STATUS_LATE ? 'late' : 'present',
                'joined_at' => $ar->joined_at,
                'user' => $ar->user,
            ];
            if ($ar->joined_at && ($latestJoined === null || $ar->joined_at->gt($latestJoined))) {
                $latestJoined = $ar->joined_at;
            }
        }

        $students = [];
        $seen = [];
        $presentOrLate = 0;

        foreach ($members as $m) {
            if (! $m->user) {
                continue;
            }
            $uid = (int) $m->user->id;
            $seen[$uid] = true;
            $att = $attByUser[$uid] ?? null;

            if ($att) {
                $presentOrLate++;
                $joinTime = $att['joined_at'] ? $att['joined_at']->format('H:i') : '';
                if ($att['status'] === 'late') {
                    $students[] = [
                        'name' => $m->user->name,
                        'status' => 'late',
                        'status_label' => 'Đi muộn',
                        'note' => ($joinTime !== '' ? "Vào lớp {$joinTime} · " : '').'2 lần đi muộn = 1 buổi vắng',
                        'order' => 2,
                    ];
                } else {
                    $students[] = [
                        'name' => $m->user->name,
                        'status' => 'present',
                        'status_label' => 'Có mặt',
                        'note' => $joinTime !== '' ? "Vào lớp {$joinTime}" : 'Đã ghi nhận có mặt',
                        'order' => 1,
                    ];
                }
            } else {
                $students[] = [
                    'name' => $m->user->name,
                    'status' => 'absent',
                    'status_label' => 'Vắng',
                    'note' => 'Không tham gia buổi học',
                    'order' => 3,
                ];
            }
        }

        // Include any attended student no longer active in course_members
        foreach ($attByUser as $uid => $att) {
            if (isset($seen[$uid]) || ! $att['user']) {
                continue;
            }
            $presentOrLate++;
            $joinTime = $att['joined_at'] ? $att['joined_at']->format('H:i') : '';
            $students[] = [
                'name' => $att['user']->name,
                'status' => $att['status'],
                'status_label' => $att['status'] === 'late' ? 'Đi muộn' : 'Có mặt',
                'note' => $joinTime !== '' ? "Vào lớp {$joinTime}" : 'Đã ghi nhận có mặt',
                'order' => $att['status'] === 'late' ? 2 : 1,
            ];
        }

        usort($students, static fn (array $a, array $b): int => ($a['order'] <=> $b['order']) ?: strcmp($a['name'], $b['name']));

        $totalStudents = count($students);
        $dateStr = $session->session_date ? $session->session_date->format('d/m/Y') : ($latestJoined ? $latestJoined->format('d/m/Y') : '—');
        $sessionNo = max(1, (int) ($session->sort_order ?? 1));

        return [
            'ok' => true,
            'drawer_type' => 'attendance',
            'title' => 'Chi tiết điểm danh',
            'footer_note' => 'Admin chỉ xem điểm danh; giáo viên sửa trong hồ sơ học viên.',
            'info' => [
                ['label' => 'Khóa học', 'value' => $this->formatCourseLabel((string) $course->title, (string) ($course->program?->title ?? ''), (int) $course->id), 'pill' => false],
                ['label' => 'Buổi', 'value' => "Buổi {$sessionNo} · {$dateStr}", 'pill' => false],
                ['label' => 'Giáo viên', 'value' => $course->teacher?->name ?? '—', 'pill' => false],
                ['label' => 'Sĩ số', 'value' => "{$presentOrLate}/{$totalStudents} có mặt", 'pill' => true],
                ['label' => 'Ghi nhận lúc', 'value' => $latestJoined ? $latestJoined->format('H:i · d/m/Y') : '—', 'pill' => false],
            ],
            'students' => $students,
            'legacy_url' => route('activity-attendance.show', $course->id),
        ];
    }

    /* ======================================================================
     * Helpers
     * ==================================================================== */

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function basePayload(string $activeTab, array $extra): array
    {
        return array_merge([
            'activeTab' => $activeTab,
            'tabs' => $this->tabDefinitions(),
        ], $extra);
    }

    private function normalizeRoleFilter(?string $raw): string
    {
        $val = trim((string) $raw);
        if (UserRole::isAdminRole($val)) {
            return 'admin';
        }
        if (in_array($val, ['teacher', UserRole::LECTURER], true)) {
            return 'teacher';
        }
        if (in_array($val, ['student', UserRole::STUDY_ABROAD_STUDENT], true)) {
            return 'student';
        }

        return '';
    }

    private function roleGroupKey(string $role): string
    {
        if (UserRole::isAdminRole($role)) {
            return 'admin';
        }
        if (in_array($role, [UserRole::TEACHER, UserRole::LECTURER], true)) {
            return 'teacher';
        }

        return 'student';
    }

    /**
     * @return array<string, mixed>
     */
    private function makeCommentRow(
        string $kind,
        int $id,
        int $teacherId,
        string $teacherName,
        ?string $teacherAvatar,
        int $studentId,
        string $studentName,
        ?string $studentAvatar,
        string $courseTitle,
        string $typeLabel,
        string $content,
        Carbon $timestamp,
        ?string $studentCode = null
    ): array {
        $tUser = new User(['avatar' => $teacherAvatar, 'full_name' => $teacherName]);
        $sUser = new User(['avatar' => $studentAvatar, 'full_name' => $studentName]);

        return [
            'kind' => $kind,
            'id' => $id,
            'teacher_name' => $teacherName,
            'teacher_initials' => User::initialsFrom($teacherName),
            'teacher_avatar' => $tUser->avatarUrl(),
            'teacher_tone' => $this->avatarTone($teacherId),
            'student_name' => $studentName,
            'student_initials' => User::initialsFrom($studentName),
            'student_avatar' => $sUser->avatarUrl(),
            'student_tone' => $this->avatarTone($studentId),
            'student_code' => $studentCode,
            'course_title' => $courseTitle,
            'type_label' => $typeLabel,
            'content' => Str::limit($content, 110),
            'date_label' => $timestamp->format('d/m/Y'),
            'sort_ts' => $timestamp->timestamp,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function makeExerciseCommentDetail(
        string $teacherName,
        string $studentLabel,
        string $courseLabel,
        string $typeLabel,
        string $recordedAt,
        string $sourceLabel,
        mixed $isCorrect,
        string $comment
    ): array {
        $resultLabel = 'Đã chấm';
        if ($isCorrect === 1 || $isCorrect === true || $isCorrect === '1') {
            $resultLabel = 'Đạt yêu cầu';
        } elseif ($isCorrect === 0 || $isCorrect === false || $isCorrect === '0') {
            $resultLabel = 'Cần chỉnh sửa';
        }

        return [
            'ok' => true,
            'drawer_type' => 'comment_exercise',
            'title' => 'Chi tiết nhận xét',
            'footer_note' => 'Admin chỉ xem, không chỉnh sửa nhận xét',
            'info' => [
                ['label' => 'Giáo viên', 'value' => $teacherName, 'pill' => false],
                ['label' => 'Học sinh', 'value' => $studentLabel, 'pill' => false],
                ['label' => 'Khóa học', 'value' => $courseLabel, 'pill' => false],
                ['label' => 'Loại', 'value' => $typeLabel, 'pill' => true],
                ['label' => 'Ghi nhận lúc', 'value' => $recordedAt, 'pill' => false],
            ],
            'source_label' => $sourceLabel,
            'result_label' => $resultLabel,
            'comment' => $comment,
        ];
    }

    /**
     * @param  list<mixed>  $scores
     */
    private function averageScores(array $scores): ?float
    {
        $valid = array_values(array_filter(array_map('intval', $scores), static fn (int $v): bool => $v > 0));

        return $valid !== [] ? round(array_sum($valid) / count($valid), 1) : null;
    }

    private function activityCourseCode(int $courseId, string $title): string
    {
        if (preg_match('/\b([A-Z]{2,5}-\d{3,6})\b/u', $title, $matches) === 1) {
            return strtoupper($matches[1]);
        }

        return $courseId > 0 ? 'DH-'.str_pad((string) $courseId, 4, '0', STR_PAD_LEFT) : '—';
    }

    private function formatCourseLabel(string $courseTitle, string $programTitle, ?int $courseId = null): string
    {
        $courseTitle = trim($courseTitle);
        $programTitle = trim($programTitle);

        if ($courseId !== null && $courseId > 0) {
            $code = $this->activityCourseCode($courseId, $courseTitle);
            $label = $programTitle ?: (str_contains($courseTitle, ' · ') ? Str::after($courseTitle, ' · ') : '');

            return $label !== '' ? "{$code} · {$label}" : $code;
        }

        if ($courseTitle === '') {
            return $programTitle ?: '—';
        }
        if ($programTitle === '' || str_contains(mb_strtolower($courseTitle, 'UTF-8'), mb_strtolower($programTitle, 'UTF-8'))) {
            return $courseTitle;
        }

        return "{$courseTitle} · {$programTitle}";
    }

    private function cleanText(string $raw): string
    {
        $plain = trim(html_entity_decode(strip_tags($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return preg_replace('/\s+/u', ' ', $plain) ?? $plain;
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

        $plain = $this->cleanText($raw);
        if ($plain !== '') {
            return $plain;
        }

        if ($isCorrect === 1 || $isCorrect === true || $isCorrect === '1') {
            return 'Đã chấm đạt yêu cầu.';
        }
        if ($isCorrect === 0 || $isCorrect === false || $isCorrect === '0') {
            return 'Đã chấm cần chỉnh sửa thêm.';
        }

        return 'Đã chấm nhận xét bài tập.';
    }

    private function parseUserAgent(string $ua): string
    {
        $ua = trim($ua);
        if ($ua === '') {
            return 'Không xác định';
        }

        $browser = 'Trình duyệt';
        if (str_contains($ua, 'Edg/')) {
            $browser = 'Edge';
        } elseif (str_contains($ua, 'OPR/') || str_contains($ua, 'Opera')) {
            $browser = 'Opera';
        } elseif (str_contains($ua, 'Chrome/') && ! str_contains($ua, 'Chromium')) {
            $browser = 'Chrome';
        } elseif (str_contains($ua, 'Firefox/')) {
            $browser = 'Firefox';
        } elseif (str_contains($ua, 'Safari/')) {
            $browser = 'Safari';
        } elseif (str_contains($ua, 'Symfony')) {
            $browser = 'Hệ thống';
        }

        $os = 'Thiết bị khác';
        if (str_contains($ua, 'Windows NT 10')) {
            $os = 'Windows 10/11';
        } elseif (str_contains($ua, 'Windows')) {
            $os = 'Windows';
        } elseif (str_contains($ua, 'iPhone')) {
            $os = 'iPhone (iOS)';
        } elseif (str_contains($ua, 'iPad')) {
            $os = 'iPad (iPadOS)';
        } elseif (str_contains($ua, 'Android')) {
            $os = 'Android';
        } elseif (str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh')) {
            $os = 'macOS';
        } elseif (str_contains($ua, 'Linux')) {
            $os = 'Linux';
        }

        return "{$browser} · {$os}";
    }
}
