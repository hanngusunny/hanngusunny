<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseAssessment;
use App\Models\CourseAssessmentAnswer;
use App\Models\CourseAssessmentSubmission;
use App\Models\CourseKnowledgeReview;
use App\Models\CourseKnowledgeReviewAnswer;
use App\Models\CourseMember;
use App\Models\CourseMonthlyEvaluation;
use App\Models\CourseSession;
use App\Models\CourseSessionAttendance;
use App\Models\CourseSessionQuestion;
use App\Models\CourseSessionQuizAnswer;
use App\Models\CourseSessionRoomEvent;
use App\Models\User;
use App\Models\ZaloZnsLog;
use App\Support\HtmlContent;
use App\Support\RichContent;
use App\Support\StudentQuizGrader;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TeacherCourseManageService
{
    public const TAB_INFO = 'thong-tin';

    public const TAB_STUDENTS = 'hoc-sinh';

    public const FILTER_WEEK = 'week';

    public const FILTER_SESSION = 'session';

    public const PER_PAGE = 10;

    /** @var list<string> */
    private const AVATAR_TONES = ['blue', 'orange', 'green', 'purple', 'pink'];

    /**
     * 6 nhãn trình độ chuẩn hóa theo chốt nghiệp vụ (21/11).
     *
     * @var array<string, array{label: string, tone: string}>
     */
    public const CANONICAL_LEVELS = [
        'dinh-huong' => ['label' => 'Định hướng', 'tone' => 'slate'],
        'so-cap-1' => ['label' => 'Sơ cấp 1', 'tone' => 'blue'],
        'so-cap-2' => ['label' => 'Sơ cấp 2', 'tone' => 'teal'],
        'topik-2' => ['label' => 'Topik 2', 'tone' => 'orange'],
        'trung-cap' => ['label' => 'Trung cấp', 'tone' => 'green'],
        'topik-3-4' => ['label' => 'Topik 3-4', 'tone' => 'purple'],
    ];

    public function __construct(
        private ProgramCourseSyncService $sync,
        private OnlineRoomService $rooms,
        private ClassroomService $classroom,
        private StudentSessionCatalogService $catalog,
        private StudentQuizGrader $grader,
        private RichContent $richText,
        private ?TeacherGradingService $grading = null,
    ) {
        $this->grading = $grading ?? app(TeacherGradingService::class);
    }

    /**
     * Màn 1: Danh sách khóa học giáo viên phụ trách (#602:57584)
     *
     * @return array<string, mixed>
     */
    public function buildCourseList(int $teacherId, string $levelFilter = 'all', string $search = ''): array
    {
        $courses = Course::activeForTeacher($teacherId);
        $courses->load([
            'program.levels' => static fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
        ]);
        $courses->loadCount([
            'activeMembers as member_count',
            'sessions as session_count',
        ]);

        $courseIds = $courses->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $sessionsByCourse = $this->loadSessionsGrouped($courseIds);

        $allCards = [];
        $levelTabs = ['all' => 'Tất cả'];

        foreach ($courses as $course) {
            $cid = (int) $course->id;
            $memberCount = (int) ($course->member_count ?? 0);
            $courseSessions = $sessionsByCourse->get($cid, collect());
            $totalSessions = $courseSessions->count();
            $endedCount = 0;
            $currentSessionNo = 0;
            $levelTitle = '';

            foreach ($courseSessions->values() as $idx => $session) {
                $ordinal = $idx + 1;
                $phase = $session->livePhase();

                if ($phase === 'ended') {
                    $endedCount++;
                } elseif ($currentSessionNo === 0 && ($phase === 'live' || $phase === 'upcoming')) {
                    $currentSessionNo = $ordinal;
                    $levelTitle = trim((string) ($session->programSession?->level?->title ?? ''));
                }
            }

            if ($currentSessionNo === 0 && $totalSessions > 0) {
                $currentSessionNo = min($totalSessions, max(1, $endedCount));
            }

            if ($levelTitle === '') {
                $levelTitle = trim((string) ($course->program?->levels?->first()?->title ?? ''));
            }

            $tag = $this->resolveProgramTag($course, $levelTitle);
            $levelTabs[$tag['key']] = $tag['label'];

            $progressPct = $totalSessions > 0
                ? min(100, (int) round(($endedCount / $totalSessions) * 100))
                : 0;
            $isCompleted = $totalSessions > 0 && $endedCount >= $totalSessions;
            $progressText = $totalSessions === 0
                ? 'Chưa có buổi học'
                : ($isCompleted
                    ? 'Hoàn thành 100%'
                    : "Buổi {$endedCount}/{$totalSessions} · {$progressPct}%");

            $allCards[] = [
                'id' => $cid,
                'title' => (string) $course->title,
                'status' => (string) $course->status,
                'status_label' => $course->statusLabel(),
                'session_count' => $totalSessions,
                'completed_sessions' => $endedCount,
                'current_session_number' => $currentSessionNo,
                'member_count' => $memberCount,
                'progress_pct' => $progressPct,
                'is_completed' => $isCompleted,
                'progress_text' => $progressText,
                'level_key' => $tag['key'],
                'level_label' => $tag['label'],
                'level_tone' => $tag['tone'],
                'manage_url' => route('teacher.course.show', ['id' => $cid]),
            ];
        }

        $levelTabs = $this->orderOptionMap($levelTabs);

        $levelFilter = trim($levelFilter);
        if ($levelFilter === '' || ! isset($levelTabs[$levelFilter])) {
            $levelFilter = 'all';
        }

        $search = trim($search);
        $needle = mb_strtolower($search, 'UTF-8');

        $filteredCards = array_values(array_filter(
            $allCards,
            static function (array $card) use ($levelFilter, $needle): bool {
                if ($levelFilter !== 'all' && ($card['level_key'] ?? '') !== $levelFilter) {
                    return false;
                }

                if ($needle !== '') {
                    $hay = mb_strtolower(($card['title'] ?? '').' '.($card['level_label'] ?? ''), 'UTF-8');
                    if (! str_contains($hay, $needle)) {
                        return false;
                    }
                }

                return true;
            }
        ));

        return [
            'courses' => $filteredCards,
            'allCourses' => $allCards,
            'levelTabs' => $levelTabs,
            'activeLevel' => $levelFilter,
            'search' => $search,
            'totalCourses' => count($allCards),
        ];
    }

    /**
     * Màn 2: Chi tiết khóa học — Thông tin lớp (#570:47489) + Danh sách học sinh (#1443:35213 / #602:55351)
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>|null
     */
    public function build(int $courseId, int $teacherId, int $selectedSessionId = 0, array $options = []): ?array
    {
        $course = Course::query()
            ->where('id', $courseId)
            ->where('teacher_id', $teacherId)
            ->where('status', Course::STATUS_ACTIVE)
            ->where('is_hidden', false)
            ->with([
                'teacher',
                'program.levels' => static fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
            ])
            ->first();

        if ($course === null) {
            return null;
        }

        if ((int) $course->program_id > 0 && ! CourseSession::query()->where('course_id', $courseId)->exists()) {
            $this->sync->syncProgramToCourse((int) $course->program_id);
        }

        $members = CourseMember::activeMembersForCourse($courseId);
        $memberCount = $members->count();
        $memberIds = $members->pluck('user_id')->map(static fn ($id): int => (int) $id)->all();

        $rawSessions = CourseSession::query()
            ->where('course_id', $courseId)
            ->where('status', '!=', 'cancelled')
            ->with(['course.teacher', 'course.room', 'programSession.level'])
            ->inProgramOrder()
            ->get();

        $sessions = [];
        $sessionById = [];
        $endedCount = 0;
        $courseLevelTitle = '';
        $courseWeeksMap = [];
        $liveSessionModel = null;
        $liveSessionOrdinal = 0;
        $reopenableSessionModel = null;
        $reopenableSessionOrdinal = 0;
        $nowTs = time();

        foreach ($rawSessions as $index => $session) {
            $ordinal = $index + 1;
            $sessionId = (int) $session->id;
            $phase = $session->livePhase();
            $dateInput = $session->dateForInput();
            $weekKey = $this->dateToWeekKey($dateInput);
            $lvl = trim((string) ($session->programSession?->level?->title ?? ''));

            if ($phase === 'live' && $liveSessionModel === null) {
                $liveSessionModel = $session;
                $liveSessionOrdinal = $ordinal;
            } elseif (
                $phase === 'ended'
                && $session->status === 'completed'
                && $reopenableSessionModel === null
                && $session->isTimed()
            ) {
                $w = $session->window();
                if ($nowTs >= ($w['early'] ?? 0) && $nowTs <= ($w['end'] ?? 0)) {
                    $reopenableSessionModel = $session;
                    $reopenableSessionOrdinal = $ordinal;
                }
            }

            if ($phase === 'ended') {
                $endedCount++;
            } elseif ($courseLevelTitle === '' && $lvl !== '') {
                $courseLevelTitle = $lvl;
            }

            if ($weekKey !== '') {
                $courseWeeksMap[$weekKey] = true;
            }

            $dateLabel = $dateInput !== '' ? date('d/m/Y', strtotime($dateInput) ?: time()) : 'Chưa xếp ngày';
            $entry = [
                'id' => $sessionId,
                'ordinal' => $ordinal,
                'session_index' => $ordinal,
                'title' => (string) ($session->title ?: 'Buổi '.$ordinal),
                'short_label' => 'Buổi '.$ordinal.($dateInput !== '' ? ' · '.$dateLabel : ''),
                'date_input' => $dateInput,
                'date_label' => $dateLabel,
                'week_key' => $weekKey,
                'phase' => $phase,
                'program_knowledge_review_id' => (int) ($session->program_knowledge_review_id ?? 0),
                'level_title' => $lvl,
            ];

            $sessions[] = $entry;
            $sessionById[$sessionId] = $entry;
        }

        if ($courseLevelTitle === '') {
            $courseLevelTitle = trim((string) ($course->program?->levels?->first()?->title ?? ''));
        }

        $explicitSessionRequested = $selectedSessionId > 0 && isset($sessionById[$selectedSessionId]);
        if (! $explicitSessionRequested) {
            $selectedSessionId = $this->defaultSessionId($sessions);
        }

        $selectedSession = $selectedSessionId > 0 ? ($sessionById[$selectedSessionId] ?? null) : null;

        // Bản đồ thứ tự tuần tăng dần liên tục theo lộ trình khóa học: Tuần 1 -> Tuần N
        $courseWeekOrder = $this->buildCourseWeekOrderMap($sessions);

        // Xác định tuần đang lọc: ưu tiên ?tuan= -> tuần của ?buoi= được chọn -> tuần hiện tại (nếu có lịch) -> tuần buổi mặc định -> tuần gần nhất của khóa
        $requestedWeek = trim((string) ($options['week'] ?? ''));
        $currentWeekKey = CourseMonthlyEvaluation::currentWeekKey();
        if ($explicitSessionRequested && $selectedSession !== null && ($selectedSession['week_key'] ?? '') !== '') {
            $defaultWeek = (string) $selectedSession['week_key'];
        } elseif (isset($courseWeeksMap[$currentWeekKey])) {
            $defaultWeek = $currentWeekKey;
        } elseif ($selectedSession !== null && ($selectedSession['week_key'] ?? '') !== '') {
            $defaultWeek = (string) $selectedSession['week_key'];
        } else {
            $defaultWeek = $this->resolveDefaultCourseWeek($courseWeekOrder, $currentWeekKey);
        }

        $activeWeek = ($requestedWeek !== '' && CourseMonthlyEvaluation::isWeeklyPeriod($requestedWeek))
            ? CourseMonthlyEvaluation::normalizePeriod($requestedWeek)
            : $defaultWeek;

        // Danh sách tuần khả dụng: chỉ các tuần có buổi học của khóa, xếp tăng dần Tuần 1 -> Tuần N
        $orderedWeeks = array_keys($courseWeekOrder);
        if ($orderedWeeks === [] || ! isset($courseWeekOrder[$activeWeek])) {
            $orderedWeeks[] = $activeWeek;
            $orderedWeeks = array_values(array_unique($orderedWeeks));
            usort($orderedWeeks, static fn (string $a, string $b): int => CourseMonthlyEvaluation::compareWeeklyPeriods($a, $b));
        }

        $weekSessionCounts = [];
        foreach ($sessions as $s) {
            $sWk = (string) ($s['week_key'] ?? '');
            if ($sWk !== '') {
                $weekSessionCounts[$sWk] = ($weekSessionCounts[$sWk] ?? 0) + 1;
            }
        }

        $weekOptions = [];
        foreach ($orderedWeeks as $wk) {
            $weekNo = $courseWeekOrder[$wk] ?? null;
            $weekOptions[] = [
                'key' => $wk,
                'number' => $weekNo,
                'label' => $this->formatWeekDropdownLabel($wk, $weekNo),
                'short_label' => $this->formatWeekShortLabel($wk, $weekNo),
                'session_count' => (int) ($weekSessionCounts[$wk] ?? 0),
            ];
        }

        $activeWeekNo = $courseWeekOrder[$activeWeek] ?? null;

        $activeTab = (string) ($options['tab'] ?? self::TAB_INFO);
        if (! in_array($activeTab, [self::TAB_INFO, self::TAB_STUDENTS], true)) {
            $activeTab = self::TAB_INFO;
        }

        $filterMode = (string) ($options['filter_mode'] ?? self::FILTER_WEEK);
        if (! in_array($filterMode, [self::FILTER_WEEK, self::FILTER_SESSION], true)) {
            $filterMode = self::FILTER_WEEK;
        }
        if ($filterMode === self::FILTER_SESSION && $selectedSession === null) {
            $filterMode = self::FILTER_WEEK;
        }

        // Phòng học online & thống kê Tab 1 (chỉ chạy khi mở Tab Thông tin lớp để tối ưu tốc độ)
        $onlineRoom = null;
        $roomLobbyUrl = null;
        $canEnterRoom = false;
        $liveSessionModal = null;
        $sessionMetrics = [
            'has_session' => false,
            'attendance_recorded' => 0,
            'member_count' => $memberCount,
            'pre_submitted' => 0,
            'pre_has_questions' => false,
            'post_submitted' => 0,
            'post_has_questions' => false,
        ];
        $pendingGradingStats = ['count' => 0, 'subtitle' => 'Mở Chấm điểm để xử lý'];

        if ($activeTab === self::TAB_INFO) {
            if ($sessions !== []) {
                try {
                    $onlineRoom = $this->rooms->ensure($course->fresh(['sessions']) ?? $course);
                } catch (\Throwable $e) {
                    report($e);
                }
                if ($onlineRoom !== null) {
                    $roomLobbyUrl = $this->classroom->lobbyUrl((int) $onlineRoom->id);
                }
                if ($liveSessionModel === null && $reopenableSessionModel !== null) {
                    $liveSessionModel = $reopenableSessionModel;
                    $liveSessionOrdinal = $reopenableSessionOrdinal;
                }
                $canEnterRoom = $liveSessionModel !== null && $onlineRoom !== null && $roomLobbyUrl !== null;

                if ($canEnterRoom) {
                    $teacherUser = $course->teacher ?? $liveSessionModel->course?->teacher;
                    $teacherName = trim((string) ($teacherUser?->name ?: 'Giáo viên'));
                    $liveDisplay = $liveSessionModel->studentDisplay();
                    $liveTimeLabel = ! empty($liveDisplay['hasSchedule'])
                        ? trim((string) ($liveDisplay['timeLabel'] ?? ''))
                        : '';
                    $liveLevelTitle = trim((string) ($liveSessionModel->programSession?->level?->title ?? '')) ?: $courseLevelTitle;
                    $modalSubtitle = implode(' · ', array_values(array_filter([
                        trim((string) $course->title),
                        $liveLevelTitle !== '' ? $liveLevelTitle : null,
                        $liveSessionOrdinal > 0 ? "Buổi {$liveSessionOrdinal}" : null,
                        $liveTimeLabel !== '' ? $liveTimeLabel : null,
                    ])));

                    $liveSessionModal = [
                        'room_id' => (int) $onlineRoom->id,
                        'room_lobby_url' => (string) $roomLobbyUrl,
                        'modal_subtitle' => $modalSubtitle,
                        'teacher_name' => $teacherName,
                        'teacher_initials' => $this->initials($teacherName),
                        'teacher_avatar' => $teacherUser?->avatarUrl(),
                        'session_label' => $liveSessionOrdinal > 0
                            ? "Buổi {$liveSessionOrdinal}"
                            : (string) ($liveSessionModel->title ?: 'Buổi học'),
                    ];
                }
            }

            $sessionMetrics = $this->buildSelectedSessionMetrics($courseId, $selectedSession, $memberIds, $memberCount);
            $pendingGradingStats = $this->buildPendingGradingStats($teacherId, $courseId);
        }

        // Đánh giá tuần của khóa cho $activeWeek
        $evalMap = CourseMonthlyEvaluation::mapForCoursePeriod($courseId, $activeWeek);
        $evaluatedCount = 0;
        foreach ($members as $m) {
            $ev = $evalMap[(int) $m->user_id] ?? null;
            if ($ev !== null && $ev->isFilled()) {
                $evaluatedCount++;
            }
        }
        $pendingEvalCount = max(0, $memberCount - $evaluatedCount);

        // Dựng bảng học sinh (chỉ chạy khi ở Tab Danh sách học sinh hoặc cần mở nhanh Drawer)
        $openStudentId = max(0, (int) ($options['open_student'] ?? 0));
        $allStudentRows = [];
        $packageOptions = ['all' => 'Tất cả'];

        if ($activeTab === self::TAB_STUDENTS || $openStudentId > 0) {
            $scopeSessions = $filterMode === self::FILTER_SESSION && $selectedSession !== null
                ? [$selectedSession]
                : array_values(array_filter($sessions, static fn (array $s): bool => ($s['week_key'] ?? '') === $activeWeek));

            $drawerSessionId = $selectedSessionId;
            if ($filterMode === self::FILTER_WEEK && $scopeSessions !== []) {
                $inScope = false;
                foreach ($scopeSessions as $ss) {
                    if ((int) ($ss['id'] ?? 0) === $selectedSessionId) {
                        $inScope = true;
                        break;
                    }
                }
                if (! $inScope) {
                    $latestInWeek = end($scopeSessions);
                    $drawerSessionId = is_array($latestInWeek) ? (int) ($latestInWeek['id'] ?? $selectedSessionId) : $selectedSessionId;
                }
            }

            $rosterBundle = $this->buildStudentRoster(
                $course,
                $courseLevelTitle,
                $members,
                $sessions,
                $scopeSessions,
                $evalMap,
                $filterMode,
                $activeWeek,
                $drawerSessionId
            );

            $allStudentRows = $rosterBundle['rows'];
            $packageOptions = $rosterBundle['package_options'];
        }

        $packageFilter = trim((string) ($options['package_filter'] ?? 'all'));
        if ($packageFilter === '' || ! isset($packageOptions[$packageFilter])) {
            $packageFilter = 'all';
        }

        $search = trim((string) ($options['q'] ?? ''));
        $needle = mb_strtolower($search, 'UTF-8');

        $filteredStudents = array_values(array_filter(
            $allStudentRows,
            static function (array $row) use ($packageFilter, $needle): bool {
                if ($packageFilter !== 'all' && ($row['tag_key'] ?? '') !== $packageFilter) {
                    return false;
                }
                if ($needle !== '') {
                    $hay = mb_strtolower(
                        ($row['name'] ?? '').' '.($row['student_code'] ?? '').' '.($row['tag_label'] ?? ''),
                        'UTF-8'
                    );
                    if (! str_contains($hay, $needle)) {
                        return false;
                    }
                }

                return true;
            }
        ));

        $totalStudentsFiltered = count($filteredStudents);
        $lastPage = max(1, (int) ceil($totalStudentsFiltered / self::PER_PAGE));
        $currentPage = min($lastPage, max(1, (int) ($options['page'] ?? 1)));
        $offset = ($currentPage - 1) * self::PER_PAGE;
        $pageStudents = array_slice($filteredStudents, $offset, self::PER_PAGE);

        $pagination = [
            'total' => $totalStudentsFiltered,
            'per_page' => self::PER_PAGE,
            'current_page' => $currentPage,
            'last_page' => $lastPage,
            'from' => $totalStudentsFiltered > 0 ? $offset + 1 : 0,
            'to' => min($totalStudentsFiltered, $offset + count($pageStudents)),
            'pages' => $this->buildPageWindow($currentPage, $lastPage),
        ];

        return [
            'course' => $course,
            'courseLevelTitle' => $courseLevelTitle,
            'courseTag' => $this->resolveProgramTag($course, $courseLevelTitle),
            'activeTab' => $activeTab,
            'filterMode' => $filterMode,
            'sessions' => $sessions,
            'selectedSession' => $selectedSession,
            'selectedSessionId' => $selectedSessionId,
            'activeWeek' => $activeWeek,
            'activeWeekShort' => $this->formatWeekShortLabel($activeWeek, $activeWeekNo),
            'activeWeekFull' => $this->formatWeekDropdownLabel($activeWeek, $activeWeekNo),
            'weekOptions' => $weekOptions,
            'phaseLabels' => CourseSession::phaseLabels(),
            'members' => $members,
            'memberCount' => $memberCount,
            'kpis' => [
                'completed_sessions' => $endedCount,
                'total_sessions' => count($sessions),
                'member_count' => $memberCount,
                'pending_grading_count' => $pendingGradingStats['count'],
                'pending_grading_subtitle' => $pendingGradingStats['subtitle'],
                'pending_eval_count' => $pendingEvalCount,
                'eval_week_label' => $this->formatWeekShortLabel($activeWeek, $activeWeekNo),
                'eval_week_full_label' => $this->formatWeekFullRangeLabel($activeWeek, $activeWeekNo),
            ],
            'sessionMetrics' => $sessionMetrics,
            'onlineRoom' => $onlineRoom,
            'canEnterRoom' => $canEnterRoom,
            'roomLobbyUrl' => $roomLobbyUrl,
            'liveSessionModal' => $liveSessionModal,
            'sessionRoomEvents' => $selectedSessionId > 0
                ? CourseSessionRoomEvent::timelineForSession($selectedSessionId)
                : [],
            'allStudentRows' => $allStudentRows,
            'pageStudents' => $pageStudents,
            'pagination' => $pagination,
            'packageOptions' => $packageOptions,
            'packageFilter' => $packageFilter,
            'search' => $search,
            'openStudentId' => max(0, (int) ($options['open_student'] ?? 0)),
            'scoreLabels' => CourseMonthlyEvaluation::scoreLabels(),
            'gradingUrl' => route('teacher.grading', ['khoa' => $courseId, 'trang_thai' => 'pending']),
        ];
    }

    /**
     * Dữ liệu JSON cho Student Drawer (#602:56064, #953:136485, #953:136488, #1259:30826-34041)
     *
     * @return array<string, mixed>|null
     */
    public function buildStudentDrawer(
        int $courseId,
        int $teacherId,
        int $userId,
        string $evalWeek = '',
        int $selectedSessionId = 0
    ): ?array {
        $course = Course::query()
            ->where('id', $courseId)
            ->where('teacher_id', $teacherId)
            ->where('status', Course::STATUS_ACTIVE)
            ->where('is_hidden', false)
            ->with([
                'teacher',
                'program.levels' => static fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
            ])
            ->first();

        if ($course === null) {
            return null;
        }

        $member = CourseMember::query()
            ->where('course_id', $courseId)
            ->where('user_id', $userId)
            ->where('status', CourseMember::STATUS_ACTIVE)
            ->with('user')
            ->first();

        if ($member === null || $member->user === null) {
            return null;
        }

        $user = $member->user;
        $rawSessions = CourseSession::query()
            ->where('course_id', $courseId)
            ->where('status', '!=', 'cancelled')
            ->with('programSession.level')
            ->inProgramOrder()
            ->get();

        $sessions = [];
        $courseLevelTitle = '';
        $selectedSessionWeek = '';

        foreach ($rawSessions as $idx => $session) {
            $ordinal = $idx + 1;
            $sid = (int) $session->id;
            $dateInput = $session->dateForInput();
            $weekKey = $this->dateToWeekKey($dateInput);
            $phase = $session->livePhase();
            $lvl = trim((string) ($session->programSession?->level?->title ?? ''));

            if ($courseLevelTitle === '' && $phase !== 'ended' && $lvl !== '') {
                $courseLevelTitle = $lvl;
            }
            if ($sid === $selectedSessionId && $weekKey !== '') {
                $selectedSessionWeek = $weekKey;
            }

            $sessions[] = [
                'id' => $sid,
                'ordinal' => $ordinal,
                'title' => (string) ($session->title ?: 'Buổi '.$ordinal),
                'date_input' => $dateInput,
                'date_label' => $dateInput !== '' ? date('d/m/Y', strtotime($dateInput) ?: time()) : '—',
                'week_key' => $weekKey,
                'phase' => $phase,
            ];
        }

        if ($courseLevelTitle === '') {
            $courseLevelTitle = trim((string) ($course->program?->levels?->first()?->title ?? ''));
        }

        $courseWeekOrder = $this->buildCourseWeekOrderMap($sessions);
        if ($evalWeek === '' || ! CourseMonthlyEvaluation::isWeeklyPeriod($evalWeek)) {
            $evalWeek = $selectedSessionWeek !== ''
                ? $selectedSessionWeek
                : $this->resolveDefaultCourseWeek($courseWeekOrder, CourseMonthlyEvaluation::currentWeekKey());
        } else {
            $evalWeek = CourseMonthlyEvaluation::normalizePeriod($evalWeek);
        }

        $tag = $this->resolveMemberTag($course, $member, $courseLevelTitle, count($sessions));
        $commitment = $this->computeCommitmentSummary($course, $member, $sessions);

        // Danh sách buổi học trong tuần đang lọc cho tab Điểm danh
        $weekSessions = array_values(array_filter(
            $sessions,
            static fn (array $s): bool => ($s['week_key'] ?? '') === $evalWeek
        ));
        // Nếu tuần đang lọc không có buổi nào nhưng có buổi đang chọn, fallback hiển thị buổi đó
        if ($weekSessions === [] && $selectedSessionId > 0) {
            foreach ($sessions as $s) {
                if ((int) $s['id'] === $selectedSessionId) {
                    $weekSessions[] = $s;
                    break;
                }
            }
        }
        // Sắp xếp buổi mới nhất lên đầu giống Figma (Buổi 38 -> 37 -> 36)
        usort($weekSessions, static fn (array $a, array $b): int => ((int) $b['ordinal']) <=> ((int) $a['ordinal']));

        $weekSessionIds = array_map(static fn (array $s): int => (int) $s['id'], $weekSessions);
        $attMap = CourseSessionAttendance::statusMapForSessions($weekSessionIds, $userId)[$userId] ?? [];

        $attendanceItems = [];
        $presentCount = 0;
        foreach ($weekSessions as $ws) {
            $sid = (int) $ws['id'];
            $status = $attMap[$sid] ?? CourseSessionAttendance::STATUS_ABSENT;
            if ($status !== CourseSessionAttendance::STATUS_ABSENT) {
                $presentCount++;
            }
            $attendanceItems[] = [
                'session_id' => $sid,
                'ordinal' => (int) $ws['ordinal'],
                'label' => 'Buổi '.$ws['ordinal'],
                'title' => (string) $ws['title'],
                'date_label' => (string) $ws['date_label'],
                'phase' => (string) ($ws['phase'] ?? ''),
                'status' => $status,
                'status_label' => $this->attendanceStatusLabel($status),
                'update_url' => route('teacher.course.attendance', [
                    'id' => $courseId,
                    'sessionId' => $sid,
                    'userId' => $userId,
                ]),
            ];
        }

        // Đánh giá tuần
        $evalRow = CourseMonthlyEvaluation::forStudent($courseId, $userId, $evalWeek);
        $evalStatus = 'pending';
        if ($evalRow !== null) {
            if ($evalRow->isFilled()) {
                $evalStatus = 'evaluated';
            } elseif ($evalRow->isDraft() && $evalRow->hasAnyContent()) {
                $evalStatus = 'draft';
            }
        }

        $courseWeekNo = $courseWeekOrder[$evalWeek] ?? null;

        $scoreLabels = CourseMonthlyEvaluation::scoreLabels();
        $weekStart = CourseMonthlyEvaluation::weekToDate($evalWeek);
        $weekEnd = $weekStart !== null ? (clone $weekStart)->modify('+6 days') : null;
        $displayWeekNo = $courseWeekNo ?? ($weekStart !== null ? (int) $weekStart->format('W') : 0);
        $weekDateRangeText = ($weekStart !== null && $weekEnd !== null)
            ? $weekStart->format('d/m/Y').' - '.$weekEnd->format('d/m/Y')
            : $evalWeek;

        $anchorSessionId = $selectedSessionId > 0
            ? $selectedSessionId
            : (int) ($weekSessions[0]['id'] ?? ($sessions[0]['id'] ?? 0));

        $metaParts = array_values(array_filter([
            trim((string) ($user->student_code ?? '')),
            trim((string) $course->title),
            $courseLevelTitle,
        ]));

        return [
            'student' => [
                'id' => (int) $user->id,
                'name' => (string) ($user->name ?: 'Học viên'),
                'student_code' => (string) ($user->student_code ?? ''),
                'avatar' => $user->avatarUrl(),
                'initials' => $this->initials((string) ($user->name ?: 'HV')),
                'avatar_tone' => self::AVATAR_TONES[(int) $user->id % count(self::AVATAR_TONES)],
                'meta_line' => implode(' · ', $metaParts),
                'tag_key' => $tag['key'],
                'tag_label' => $tag['label'],
                'tag_tone' => $tag['tone'],
            ],
            'commitment' => $commitment,
            'week' => [
                'key' => $evalWeek,
                'number' => $displayWeekNo > 0 ? $displayWeekNo : null,
                'title' => $displayWeekNo > 0 ? 'Tuần '.$displayWeekNo : $evalWeek,
                'full_header' => $this->formatWeekFullRangeLabel($evalWeek, $courseWeekNo),
                'range_text' => $weekDateRangeText,
                'session_count' => count($attendanceItems),
                'attended_count' => $presentCount,
                'can_edit' => CourseMonthlyEvaluation::canEditPeriod($evalWeek),
            ],
            'attendance' => [
                'items' => $attendanceItems,
                'attended_count' => $presentCount,
                'total_count' => count($attendanceItems),
            ],
            'evaluation' => [
                'status' => $evalStatus,
                'score_attitude' => $evalRow?->score_attitude ? (int) $evalRow->score_attitude : null,
                'score_progress' => $evalRow?->score_progress ? (int) $evalRow->score_progress : null,
                'score_participation' => $evalRow?->score_participation ? (int) $evalRow->score_participation : null,
                'label_attitude' => $evalRow?->score_attitude ? ($scoreLabels[(int) $evalRow->score_attitude] ?? '') : '',
                'label_progress' => $evalRow?->score_progress ? ($scoreLabels[(int) $evalRow->score_progress] ?? '') : '',
                'label_participation' => $evalRow?->score_participation ? ($scoreLabels[(int) $evalRow->score_participation] ?? '') : '',
                'comment_html' => $evalRow !== null ? $evalRow->renderComment() : '',
                'comment_plain' => $evalRow !== null ? HtmlContent::plain((string) ($evalRow->comment ?? '')) : '',
                'save_url' => route('teacher.course.student.evaluation', [
                    'id' => $courseId,
                    'userId' => $userId,
                ]),
                'zalo_resend_url' => route('teacher.course.student.evaluation.zalo', [
                    'id' => $courseId,
                    'userId' => $userId,
                ]),
                'zalo' => ZaloZnsLog::latestForEvaluation($courseId, $userId, $evalWeek)?->toDrawerArray(),
            ],
            'commitment_url' => route('teacher.course.student.commitment', [
                'id' => $courseId,
                'userId' => $userId,
            ]),
            'detail_work_url' => $anchorSessionId > 0
                ? route('teacher.course.student', [
                    'id' => $courseId,
                    'sessionId' => $anchorSessionId,
                    'userId' => $userId,
                ])
                : null,
        ];
    }

    /**
     * Lưu đặc cách (−1 / +1) cho Vắng hoặc Thiếu bài tập
     *
     * @return array<string, mixed>|null
     */
    public function adjustCommitment(
        int $courseId,
        int $teacherId,
        int $userId,
        string $metric,
        int $delta,
        string $evalWeek = ''
    ): ?array {
        $course = Course::query()
            ->where('id', $courseId)
            ->where('teacher_id', $teacherId)
            ->first();

        if ($course === null) {
            return null;
        }

        $member = CourseMember::query()
            ->where('course_id', $courseId)
            ->where('user_id', $userId)
            ->where('status', CourseMember::STATUS_ACTIVE)
            ->first();

        if ($member === null) {
            return null;
        }

        $column = $metric === 'homework' ? 'homework_adjustment' : 'absence_adjustment';
        if (Schema::hasColumn('course_members', $column)) {
            $allowChange = true;
            if ($delta < 0) {
                $rawSessions = CourseSession::query()
                    ->where('course_id', $courseId)
                    ->where('status', '!=', 'cancelled')
                    ->inProgramOrder()
                    ->get();
                $sessionRows = [];
                foreach ($rawSessions as $s) {
                    $sessionRows[] = [
                        'id' => (int) $s->id,
                        'phase' => $s->livePhase(),
                    ];
                }
                $summary = $this->computeCommitmentSummary($course, $member, $sessionRows);
                $currentEffective = $metric === 'homework'
                    ? (int) ($summary['homework_count'] ?? 0)
                    : (int) ($summary['absence_count'] ?? 0);
                if ($currentEffective <= 0) {
                    $allowChange = false;
                }
            }

            if ($allowChange) {
                $current = (int) ($member->{$column} ?? 0);
                $next = max(-200, min(200, $current + $delta));
                $member->{$column} = $next;
                $member->save();
            }
        }

        return $this->buildStudentDrawer($courseId, $teacherId, $userId, $evalWeek);
    }

    /**
     * Cập nhật trạng thái điểm danh 3 mức (Có mặt / Đi muộn / Vắng) và trả payload mới
     *
     * @return array<string, mixed>|null
     */
    public function updateAttendanceStatus(
        int $courseId,
        int $teacherId,
        int $sessionId,
        int $userId,
        string $status,
        ?string $joinedAt = null,
        string $evalWeek = ''
    ): ?array {
        $course = Course::query()
            ->where('id', $courseId)
            ->where('teacher_id', $teacherId)
            ->first();

        if ($course === null || ! CourseMember::isMemberOf($courseId, $userId)) {
            return null;
        }

        $session = CourseSession::query()
            ->where('course_id', $courseId)
            ->where('id', $sessionId)
            ->first();

        if ($session === null) {
            return null;
        }

        CourseSessionAttendance::setStatus($sessionId, $userId, $status, $joinedAt);

        return $this->buildStudentDrawer($courseId, $teacherId, $userId, $evalWeek, $sessionId);
    }

    /**
     * Lưu nháp hoặc gửi đánh giá tuần ngay trong Student Drawer
     *
     * @param  array<string, mixed>  $data
     * @return array{ok: bool, message: string, drawer?: array<string, mixed>}
     */
    public function saveDrawerEvaluation(
        int $courseId,
        int $teacherId,
        int $userId,
        string $evalWeek,
        array $data,
        bool $isDraft
    ): array {
        $course = Course::query()
            ->where('id', $courseId)
            ->where('teacher_id', $teacherId)
            ->first();

        if ($course === null || ! CourseMember::isMemberOf($courseId, $userId)) {
            return ['ok' => false, 'message' => 'Không tìm thấy học viên trong khóa học.'];
        }

        $evalWeek = CourseMonthlyEvaluation::normalizePeriod($evalWeek);

        if (! CourseMonthlyEvaluation::canEditPeriod($evalWeek)) {
            return ['ok' => false, 'message' => 'Không thể đánh giá cho tuần tương lai.'];
        }

        $existing = CourseMonthlyEvaluation::forStudent($courseId, $userId, $evalWeek);
        $wasEvaluated = $existing !== null && $existing->isFilled();
        $oldSnapshot = $existing !== null ? [
            'attitude' => (int) ($existing->score_attitude ?? 0),
            'progress' => (int) ($existing->score_progress ?? 0),
            'participation' => (int) ($existing->score_participation ?? 0),
            'comment' => trim(HtmlContent::plain((string) ($existing->comment ?? ''))),
        ] : null;

        CourseMonthlyEvaluation::upsertEvaluation($courseId, $userId, $teacherId, $evalWeek, $data, $isDraft);

        $savedEval = CourseMonthlyEvaluation::forStudent($courseId, $userId, $evalWeek);
        $newSnapshot = $savedEval !== null ? [
            'attitude' => (int) ($savedEval->score_attitude ?? 0),
            'progress' => (int) ($savedEval->score_progress ?? 0),
            'participation' => (int) ($savedEval->score_participation ?? 0),
            'comment' => trim(HtmlContent::plain((string) ($savedEval->comment ?? ''))),
        ] : null;
        $contentChanged = $oldSnapshot !== $newSnapshot;

        $drawerBeforeZalo = $this->buildStudentDrawer($courseId, $teacherId, $userId, $evalWeek);
        $studentName = (string) ($drawerBeforeZalo['student']['name'] ?? 'học viên');
        $weekTitle = (string) ($drawerBeforeZalo['week']['title'] ?? $evalWeek);
        $weekRange = (string) ($drawerBeforeZalo['week']['range_text'] ?? '');

        $zaloResult = null;
        if (! $isDraft && $savedEval !== null && (! $wasEvaluated || $contentChanged)) {
            $studentUser = User::query()->find($userId);
            $teacherUser = User::query()->find($teacherId);
            if ($studentUser !== null) {
                $zaloResult = app(ZaloZnsEvaluationService::class)->sendWeeklyEvaluation(
                    $course,
                    $studentUser,
                    $teacherUser,
                    $savedEval,
                    $weekTitle,
                    $weekRange
                );
            }
        }

        $drawer = $zaloResult !== null
            ? $this->buildStudentDrawer($courseId, $teacherId, $userId, $evalWeek)
            : $drawerBeforeZalo;

        $baseMessage = $isDraft
            ? 'Đã lưu nháp thành công.'
            : ($wasEvaluated
                ? "Đã lưu thay đổi đánh giá {$weekTitle}."
                : "Đã gửi đánh giá {$weekTitle} cho {$studentName}.");

        $message = $baseMessage;
        if ($zaloResult !== null) {
            if ($zaloResult['status'] === ZaloZnsLog::STATUS_SENT) {
                $message = rtrim($baseMessage, '.').' · Đã gửi tin nhắn Zalo.';
            } elseif ($zaloResult['status'] === ZaloZnsLog::STATUS_FAILED) {
                $message = rtrim($baseMessage, '.').' · Gửi Zalo thất bại (có thể bấm gửi lại).';
            }
        }

        return [
            'ok' => true,
            'message' => $message,
            'zalo' => $zaloResult !== null ? [
                'status' => $zaloResult['status'],
                'message' => $zaloResult['message'],
            ] : null,
            'drawer' => $drawer ?? [],
        ];
    }

    /**
     * @return array{ok: bool, message: string, drawer?: array<string, mixed>, zalo?: array<string, mixed>}
     */
    public function resendEvaluationZalo(
        int $courseId,
        int $teacherId,
        int $userId,
        string $evalWeek
    ): array {
        $course = Course::query()
            ->where('id', $courseId)
            ->where('teacher_id', $teacherId)
            ->first();

        if ($course === null || ! CourseMember::isMemberOf($courseId, $userId)) {
            return ['ok' => false, 'message' => 'Không tìm thấy học viên trong khóa học.'];
        }

        $evalWeek = CourseMonthlyEvaluation::normalizePeriod($evalWeek);
        $evaluation = CourseMonthlyEvaluation::forStudent($courseId, $userId, $evalWeek);

        if ($evaluation === null || ! $evaluation->isFilled()) {
            return ['ok' => false, 'message' => 'Học viên chưa có đánh giá chính thức cho tuần này.'];
        }

        $studentUser = User::query()->find($userId);
        $teacherUser = User::query()->find($teacherId);
        if ($studentUser === null) {
            return ['ok' => false, 'message' => 'Không tìm thấy tài khoản học viên.'];
        }

        $drawerPreview = $this->buildStudentDrawer($courseId, $teacherId, $userId, $evalWeek);
        $weekTitle = (string) ($drawerPreview['week']['title'] ?? $evalWeek);
        $weekRange = (string) ($drawerPreview['week']['range_text'] ?? '');

        $zaloResult = app(ZaloZnsEvaluationService::class)->sendWeeklyEvaluation(
            $course,
            $studentUser,
            $teacherUser,
            $evaluation,
            $weekTitle,
            $weekRange
        );

        $drawer = $this->buildStudentDrawer($courseId, $teacherId, $userId, $evalWeek);
        $ok = $zaloResult['status'] === ZaloZnsLog::STATUS_SENT;

        return [
            'ok' => $ok,
            'message' => $zaloResult['message'],
            'zalo' => [
                'status' => $zaloResult['status'],
                'message' => $zaloResult['message'],
            ],
            'drawer' => $drawer ?? [],
        ];
    }

    /**
     * @param  list<int>  $courseIds
     * @return Collection<int, Collection<int, CourseSession>>
     */
    private function loadSessionsGrouped(array $courseIds): Collection
    {
        if ($courseIds === []) {
            return collect();
        }

        return CourseSession::query()
            ->whereIn('course_id', $courseIds)
            ->where('status', '!=', 'cancelled')
            ->with('programSession.level')
            ->inProgramOrder()
            ->get()
            ->groupBy('course_id');
    }

    /**
     * @param  array<string, mixed>|null  $selectedSession
     * @param  list<int>  $memberIds
     * @return array<string, mixed>
     */
    private function buildSelectedSessionMetrics(
        int $courseId,
        ?array $selectedSession,
        array $memberIds,
        int $memberCount
    ): array {
        if ($selectedSession === null) {
            return [
                'has_session' => false,
                'attendance_recorded' => 0,
                'member_count' => $memberCount,
                'pre_submitted' => 0,
                'pre_has_questions' => false,
                'post_submitted' => 0,
                'post_has_questions' => false,
            ];
        }

        $sessionId = (int) $selectedSession['id'];
        $attendanceRecorded = $memberIds !== []
            ? CourseSessionAttendance::query()
                ->where('session_id', $sessionId)
                ->whereIn('user_id', $memberIds)
                ->distinct('user_id')
                ->count('user_id')
            : 0;

        $preQIds = CourseSessionQuestion::query()
            ->where('course_session_id', $sessionId)
            ->where('question_group', 'pre')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $postQIds = CourseSessionQuestion::query()
            ->where('course_session_id', $sessionId)
            ->where('question_group', 'post_practice')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $preSubmitted = ($preQIds !== [] && $memberIds !== [])
            ? CourseSessionQuizAnswer::query()
                ->where('course_session_id', $sessionId)
                ->whereIn('question_id', $preQIds)
                ->whereIn('user_id', $memberIds)
                ->distinct('user_id')
                ->count('user_id')
            : 0;

        $postSubmitted = ($postQIds !== [] && $memberIds !== [])
            ? CourseSessionQuizAnswer::query()
                ->where('course_session_id', $sessionId)
                ->whereIn('question_id', $postQIds)
                ->whereIn('user_id', $memberIds)
                ->distinct('user_id')
                ->count('user_id')
            : 0;

        return [
            'has_session' => true,
            'session_id' => $sessionId,
            'attendance_recorded' => $attendanceRecorded,
            'member_count' => $memberCount,
            'pre_submitted' => $preSubmitted,
            'pre_has_questions' => $preQIds !== [],
            'post_submitted' => $postSubmitted,
            'post_has_questions' => $postQIds !== [],
        ];
    }

    /**
     * @return array{count: int, subtitle: string}
     */
    private function buildPendingGradingStats(int $teacherId, int $courseId): array
    {
        try {
            $payload = $this->grading?->build(
                $teacherId,
                $courseId,
                TeacherGradingService::TAB_ALL,
                '',
                '',
                'pending',
                'priority',
                1
            );

            $count = (int) ($payload['pagination']['total'] ?? 0);
            $firstRow = $payload['pageItems'][0] ?? null;
            $subtitle = is_array($firstRow)
                ? trim((string) ($firstRow['subtitle'] ?? ($firstRow['content_type_label'] ?? '')))
                : '';

            if ($subtitle !== '' && str_contains($subtitle, '·')) {
                $parts = array_values(array_filter(array_map('trim', explode('·', $subtitle))));
                if ($parts !== []) {
                    $subtitle = (string) end($parts);
                }
            }

            if ($subtitle === '') {
                $subtitle = $count > 0 ? 'Mở Chấm điểm để xử lý' : 'Tất cả bài đã được chấm';
            }

            return ['count' => $count, 'subtitle' => $subtitle];
        } catch (\Throwable $e) {
            report($e);

            return ['count' => 0, 'subtitle' => 'Mở Chấm điểm để xử lý'];
        }
    }

    /**
     * Dựng dữ liệu bảng Danh sách học sinh (hỗ trợ cả chế độ Tuần Phương án 1 #1443:35213 và Buổi #602:55351)
     *
     * @param  Collection<int, CourseMember>  $members
     * @param  list<array<string, mixed>>  $allSessions
     * @param  list<array<string, mixed>>  $scopeSessions
     * @param  array<int, CourseMonthlyEvaluation>  $evalMap
     * @return array{rows: list<array<string, mixed>>, package_options: array<string, string>}
     */
    private function buildStudentRoster(
        Course $course,
        string $courseLevelTitle,
        Collection $members,
        array $allSessions,
        array $scopeSessions,
        array $evalMap,
        string $filterMode,
        string $activeWeek,
        int $selectedSessionId
    ): array {
        $courseId = (int) $course->id;
        $memberIds = $members->pluck('user_id')->map(static fn ($id): int => (int) $id)->all();
        $scopeSessionIds = array_map(static fn (array $s): int => (int) $s['id'], $scopeSessions);

        // 1. Batched pre/post questions & answers cho $scopeSessionIds
        $preQuestionsBySession = [];
        $postQuestionsBySession = [];
        $preAnsweredByUserSession = [];
        $postAnsweredByUserSession = [];

        if ($scopeSessionIds !== []) {
            $qRows = CourseSessionQuestion::query()
                ->whereIn('course_session_id', $scopeSessionIds)
                ->whereIn('question_group', ['pre', 'post_practice'])
                ->get(['id', 'course_session_id', 'question_group']);

            $qGroupMap = [];
            foreach ($qRows as $qr) {
                $sid = (int) $qr->course_session_id;
                $qid = (int) $qr->id;
                $grp = (string) $qr->question_group;
                $qGroupMap[$qid] = [$sid, $grp];
                if ($grp === 'pre') {
                    $preQuestionsBySession[$sid] = true;
                } else {
                    $postQuestionsBySession[$sid] = true;
                }
            }

            if ($qGroupMap !== [] && $memberIds !== []) {
                $ansRows = CourseSessionQuizAnswer::query()
                    ->whereIn('course_session_id', $scopeSessionIds)
                    ->whereIn('user_id', $memberIds)
                    ->get(['course_session_id', 'user_id', 'question_id']);

                foreach ($ansRows as $ar) {
                    $qid = (int) $ar->question_id;
                    if (! isset($qGroupMap[$qid])) {
                        continue;
                    }
                    [$sid, $grp] = $qGroupMap[$qid];
                    $uid = (int) $ar->user_id;
                    if ($grp === 'pre') {
                        $preAnsweredByUserSession[$uid][$sid] = true;
                    } else {
                        $postAnsweredByUserSession[$uid][$sid] = true;
                    }
                }
            }
        }

        // 2. Batched Knowledge Reviews & Assessments trong scope
        $krByProgramId = CourseKnowledgeReview::query()
            ->where('course_id', $courseId)
            ->pluck('id', 'program_knowledge_review_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $scopeKrIds = [];
        foreach ($scopeSessions as $ss) {
            $pKrId = (int) ($ss['program_knowledge_review_id'] ?? 0);
            if ($pKrId > 0 && isset($krByProgramId[$pKrId])) {
                $scopeKrIds[$krByProgramId[$pKrId]] = true;
            }
        }
        $scopeKrIdList = array_keys($scopeKrIds);

        $krDoneByUser = [];
        if ($scopeKrIdList !== [] && $memberIds !== []) {
            $krAns = CourseKnowledgeReviewAnswer::query()
                ->whereIn('course_knowledge_review_id', $scopeKrIdList)
                ->whereIn('user_id', $memberIds)
                ->select('course_knowledge_review_id', 'user_id')
                ->distinct()
                ->get();

            foreach ($krAns as $ka) {
                $krDoneByUser[(int) $ka->user_id][(int) $ka->course_knowledge_review_id] = true;
            }
        }

        // Bài kiểm tra (CourseAssessment): gắn trực tiếp vào buổi học (cả chế độ Tuần & Buổi)
        // hoặc có lịch ngày kiểm tra nằm trong tuần đang chọn (loại trừ bài thi tổng cuối khóa).
        $scopeAssessmentIds = [];
        $hasAssessmentSessionCol = Schema::hasColumn('course_assessments', 'course_session_id');
        $hasAssessmentKindCol = Schema::hasColumn('course_assessments', 'assessment_kind');

        $applyTestFilter = static function ($query) use ($hasAssessmentKindCol): void {
            $query->where('status', '!=', 'cancelled');
            if ($hasAssessmentKindCol) {
                $query->where(static function ($q): void {
                    $q->whereNull('assessment_kind')
                        ->orWhere('assessment_kind', '!=', 'exam');
                });
            }
        };

        if ($hasAssessmentSessionCol && $scopeSessionIds !== []) {
            $sessionAssessmentQuery = CourseAssessment::query()
                ->where('course_id', $courseId)
                ->whereIn('course_session_id', $scopeSessionIds);
            $applyTestFilter($sessionAssessmentQuery);

            $scopeAssessmentIds = $sessionAssessmentQuery
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
        }

        if ($filterMode === self::FILTER_WEEK) {
            $range = CourseMonthlyEvaluation::weekDateRange($activeWeek);
            if ($range !== null) {
                $datedAssessmentQuery = CourseAssessment::query()
                    ->where('course_id', $courseId)
                    ->whereNotNull('assessment_date')
                    ->whereDate('assessment_date', '>=', $range['start'])
                    ->whereDate('assessment_date', '<', $range['end']);
                $applyTestFilter($datedAssessmentQuery);

                $datedIds = $datedAssessmentQuery
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();

                $scopeAssessmentIds = array_values(array_unique(array_merge($scopeAssessmentIds, $datedIds)));
            }
        }

        $assDoneByUser = [];
        if ($scopeAssessmentIds !== [] && $memberIds !== []) {
            $assAns = CourseAssessmentAnswer::query()
                ->whereIn('course_assessment_id', $scopeAssessmentIds)
                ->whereIn('user_id', $memberIds)
                ->select('course_assessment_id', 'user_id')
                ->distinct()
                ->get();

            foreach ($assAns as $aa) {
                $assDoneByUser[(int) $aa->user_id][(int) $aa->course_assessment_id] = true;
            }

            if (Schema::hasTable('course_assessment_submissions')) {
                $assSubs = CourseAssessmentSubmission::query()
                    ->whereIn('course_assessment_id', $scopeAssessmentIds)
                    ->whereIn('user_id', $memberIds)
                    ->select('course_assessment_id', 'user_id')
                    ->distinct()
                    ->get();

                foreach ($assSubs as $as) {
                    $assDoneByUser[(int) $as->user_id][(int) $as->course_assessment_id] = true;
                }
            }
        }

        // 3. Batched Attendance cho $scopeSessionIds
        $attMap = CourseSessionAttendance::statusMapForSessions($scopeSessionIds);

        $totalPreScope = count($preQuestionsBySession);
        $totalPostScope = count($postQuestionsBySession);
        $totalTestScope = count($scopeKrIdList) + count($scopeAssessmentIds);
        $totalAttScope = count($scopeSessionIds);

        $totalSessionsAll = count($allSessions);
        $resolvedTags = [];
        $kindsByBaseKey = [];

        foreach ($members as $member) {
            if ($member->user === null) {
                continue;
            }
            $uid = (int) $member->user->id;
            $tag = $this->resolveMemberTag($course, $member, $courseLevelTitle, $totalSessionsAll);
            $resolvedTags[$uid] = $tag;
            $kindsByBaseKey[$tag['key']][$tag['is_combo'] ? 'combo' : 'single'] = true;
        }

        $rows = [];
        $packageOptions = ['all' => 'Tất cả'];

        foreach ($members as $member) {
            $user = $member->user;
            if ($user === null) {
                continue;
            }

            $uid = (int) $user->id;
            $tag = $resolvedTags[$uid];
            $baseKey = $tag['key'];
            $hasCollision = count($kindsByBaseKey[$baseKey] ?? []) > 1;
            $filterKey = $hasCollision
                ? ($tag['is_combo'] ? 'combo-'.$baseKey : 'le-'.$baseKey)
                : $baseKey;
            $filterLabel = $hasCollision
                ? ($tag['is_combo'] ? 'Combo · '.$tag['label'] : 'Lẻ · '.$tag['label'])
                : $tag['label'];
            $packageOptions[$filterKey] = $filterLabel;

            $preDone = isset($preAnsweredByUserSession[$uid]) ? count($preAnsweredByUserSession[$uid]) : 0;
            $postDone = isset($postAnsweredByUserSession[$uid]) ? count($postAnsweredByUserSession[$uid]) : 0;
            $testDone = (isset($krDoneByUser[$uid]) ? count($krDoneByUser[$uid]) : 0)
                + (isset($assDoneByUser[$uid]) ? count($assDoneByUser[$uid]) : 0);

            $attDone = 0;
            $singleSessionAttStatus = CourseSessionAttendance::STATUS_ABSENT;
            foreach ($scopeSessionIds as $sid) {
                if (isset($attMap[$uid][$sid])) {
                    $attDone++;
                    $singleSessionAttStatus = $attMap[$uid][$sid];
                }
            }

            $evalRow = $evalMap[$uid] ?? null;
            $isEvaluated = $evalRow !== null && $evalRow->isFilled();

            $rows[] = [
                'user_id' => $uid,
                'name' => (string) ($user->name ?: 'Học viên'),
                'student_code' => (string) ($user->student_code ?? ''),
                'avatar' => $user->avatarUrl(),
                'initials' => $this->initials((string) ($user->name ?: 'HV')),
                'avatar_tone' => self::AVATAR_TONES[$uid % count(self::AVATAR_TONES)],
                'tag_key' => $filterKey,
                'tag_label' => $tag['label'],
                'tag_tone' => $tag['tone'],
                'pre' => $this->formatWorkCell($preDone, $totalPreScope, $filterMode),
                'post' => $this->formatWorkCell($postDone, $totalPostScope, $filterMode),
                'test' => $this->formatWorkCell($testDone, $totalTestScope, $filterMode),
                'attendance' => $this->formatAttendanceCell($attDone, $totalAttScope, $filterMode, $singleSessionAttStatus),
                'evaluated' => $isEvaluated,
                'eval_label' => $isEvaluated ? 'Đã đánh giá' : 'Chưa đánh giá',
                'drawer_url' => route('teacher.course.student.drawer', [
                    'id' => $courseId,
                    'userId' => $uid,
                    'tuan' => $activeWeek,
                    'buoi' => $selectedSessionId,
                ]),
            ];
        }

        return [
            'rows' => $rows,
            'package_options' => $this->orderOptionMap($packageOptions),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $sessions
     * @return array<string, mixed>
     */
    private function computeCommitmentSummary(Course $course, CourseMember $member, array $sessions): array
    {
        $userId = (int) $member->user_id;
        $totalSessions = count($sessions);
        $pkg = $this->resolvePackageConfig($course, $member, $totalSessions);

        // Chỉ tính các buổi đã kết thúc (ended) hoặc đã có điểm danh/bài nộp
        $pastSessionIds = [];
        foreach ($sessions as $s) {
            if (($s['phase'] ?? '') === 'ended') {
                $pastSessionIds[] = (int) $s['id'];
            }
        }

        $allSessionIds = array_map(static fn (array $s): int => (int) $s['id'], $sessions);
        $attMap = CourseSessionAttendance::statusMapForSessions($allSessionIds, $userId)[$userId] ?? [];

        $rawAbsent = 0;
        foreach ($pastSessionIds as $sid) {
            if (! isset($attMap[$sid])) {
                $rawAbsent++;
            }
        }

        $rawLate = 0;
        foreach ($attMap as $st) {
            if ($st === CourseSessionAttendance::STATUS_LATE) {
                $rawLate++;
            }
        }
        $lateAsAbsent = intdiv($rawLate, 2);

        // Thiếu bài tập trên các buổi đã kết thúc có câu hỏi pre hoặc post_practice
        $rawMissingHw = 0;
        if ($pastSessionIds !== []) {
            $sessionsWithHw = CourseSessionQuestion::query()
                ->whereIn('course_session_id', $pastSessionIds)
                ->whereIn('question_group', ['pre', 'post_practice'])
                ->select('course_session_id', 'question_group')
                ->distinct()
                ->get();

            if ($sessionsWithHw->isNotEmpty()) {
                $answeredGroups = DB::table('course_session_quiz_answers as a')
                    ->join('course_session_questions as q', 'q.id', '=', 'a.question_id')
                    ->whereIn('a.course_session_id', $pastSessionIds)
                    ->where('a.user_id', $userId)
                    ->whereIn('q.question_group', ['pre', 'post_practice'])
                    ->select('a.course_session_id', 'q.question_group')
                    ->distinct()
                    ->get();

                $doneSet = [];
                foreach ($answeredGroups as $ag) {
                    $doneSet[(int) $ag->course_session_id.':'.$ag->question_group] = true;
                }

                $missingSessions = [];
                foreach ($sessionsWithHw as $req) {
                    $key = (int) $req->course_session_id.':'.$req->question_group;
                    if (! isset($doneSet[$key])) {
                        $missingSessions[(int) $req->course_session_id] = true;
                    }
                }
                $rawMissingHw = count($missingSessions);
            }
        }

        $absAdj = Schema::hasColumn('course_members', 'absence_adjustment') ? (int) ($member->absence_adjustment ?? 0) : 0;
        $hwAdj = Schema::hasColumn('course_members', 'homework_adjustment') ? (int) ($member->homework_adjustment ?? 0) : 0;

        $effectiveAbsent = max(0, $rawAbsent + $lateAsAbsent + $absAdj);
        $effectiveMissingHw = max(0, $rawMissingHw + $hwAdj);

        $limit = $pkg['limit'];
        $absenceDisplay = $limit !== null
            ? "{$effectiveAbsent}/{$limit} buổi"
            : "{$effectiveAbsent} buổi";
        $homeworkDisplay = $limit !== null
            ? "{$effectiveMissingHw}/{$limit} buổi"
            : "{$effectiveMissingHw} lần";

        return [
            'type' => $pkg['type'],
            'title' => $pkg['title'],
            'subtitle' => $pkg['subtitle'],
            'limit' => $limit,
            'absence_count' => $effectiveAbsent,
            'absence_display' => $absenceDisplay,
            'absence_raw' => $rawAbsent,
            'late_count' => $rawLate,
            'absence_adjustment' => $absAdj,
            'homework_count' => $effectiveMissingHw,
            'homework_display' => $homeworkDisplay,
            'homework_raw' => $rawMissingHw,
            'homework_adjustment' => $hwAdj,
        ];
    }

    /** @var bool|null */
    private static ?bool $hasPackageTypeColumn = null;

    private function resolveEffectivePackageType(Course $course, CourseMember $member, int $totalSessions): string
    {
        $attrs = $member->getAttributes();
        if (array_key_exists('package_type', $attrs)) {
            $stored = strtolower(trim((string) ($attrs['package_type'] ?? '')));
        } else {
            if (self::$hasPackageTypeColumn === null) {
                self::$hasPackageTypeColumn = Schema::hasColumn('course_members', 'package_type');
            }
            $stored = self::$hasPackageTypeColumn
                ? strtolower(trim((string) ($member->package_type ?? '')))
                : '';
        }

        if ($stored !== '') {
            return match ($stored) {
                'combo_topik4', 'combo_topik2', 'single' => $stored,
                default => 'single',
            };
        }

        $titleLow = mb_strtolower(trim((string) $course->title), 'UTF-8');
        $programLow = mb_strtolower(trim((string) ($course->program?->title ?? '')), 'UTF-8');

        // Ưu tiên tên khóa học cụ thể trước (ví dụ KHOÁ SC12 dùng chung chương trình ĐỊNH HƯỚNG ONLINE)
        if (str_contains($titleLow, 'topik 2') || str_contains($titleLow, 'sc12')) {
            return 'combo_topik2';
        }

        if (str_contains($titleLow, 'topik 4') || str_contains($titleLow, 'topik 3') || str_contains($titleLow, 'định hướng') || str_contains($titleLow, 'dh-')) {
            return 'combo_topik4';
        }

        if (str_contains($programLow, 'topik 4') || str_contains($programLow, 'topik 3') || str_contains($programLow, 'định hướng')) {
            return 'combo_topik4';
        }

        if (str_contains($programLow, 'topik 2') || str_contains($programLow, 'sc12')) {
            return 'combo_topik2';
        }

        if ($totalSessions >= 100) {
            return 'combo_topik4';
        }

        if ($totalSessions >= 40) {
            return 'combo_topik2';
        }

        return 'single';
    }

    /**
     * @return array{type: string, title: string, subtitle: string, limit: int|null}
     */
    private function resolvePackageConfig(Course $course, CourseMember $member, int $totalSessions): array
    {
        $stored = $this->resolveEffectivePackageType($course, $member, $totalSessions);

        return match ($stored) {
            'combo_topik4' => [
                'type' => 'combo_topik4',
                'title' => 'Cam kết đầu ra',
                'subtitle' => '',
                'limit' => 16,
            ],
            'combo_topik2' => [
                'type' => 'combo_topik2',
                'title' => 'Cam kết đầu ra',
                'subtitle' => '',
                'limit' => 6,
            ],
            default => [
                'type' => 'single',
                'title' => 'Quỹ vi phạm',
                'subtitle' => 'Khóa lẻ không cam kết đầu ra · dùng để nhắc học sinh và báo phụ huynh',
                'limit' => null,
            ],
        };
    }

    /**
     * Chuẩn hóa nhãn trình độ theo 6 nhãn thống nhất:
     * Định hướng, Sơ cấp 1, Sơ cấp 2, Topik 2, Trung cấp, Topik 3-4.
     *
     * @return array{key: string, label: string, tone: string}
     */
    public function resolveProgramTag(Course $course, string $levelTitle = ''): array
    {
        $label = trim($levelTitle);
        if ($label === '') {
            $label = trim((string) ($course->program?->title ?? ''));
        }
        if ($label === '') {
            $label = 'Khóa học';
        }

        $low = mb_strtolower($label, 'UTF-8');
        $ascii = mb_strtolower($this->stripVietnamese($label), 'UTF-8');

        $canonicalKey = null;
        if (str_contains($ascii, 'topik 3') || str_contains($ascii, 'topik 4') || str_contains($ascii, 'topik3') || str_contains($ascii, 'topik4') || $ascii === 'topik') {
            $canonicalKey = 'topik-3-4';
        } elseif (str_contains($ascii, 'topik 2') || str_contains($ascii, 'topik2')) {
            $canonicalKey = 'topik-2';
        } elseif (str_contains($ascii, 'so cap 2') || preg_match('/\bsc\s*2\b/', $ascii) === 1) {
            $canonicalKey = 'so-cap-2';
        } elseif (str_contains($ascii, 'so cap 1') || preg_match('/\bsc\s*1\b/', $ascii) === 1) {
            $canonicalKey = 'so-cap-1';
        } elseif (str_contains($ascii, 'trung cap')) {
            $canonicalKey = 'trung-cap';
        } elseif (str_contains($ascii, 'dinh huong') || str_contains($low, 'định hướng')) {
            $canonicalKey = 'dinh-huong';
        }

        if ($canonicalKey !== null && isset(self::CANONICAL_LEVELS[$canonicalKey])) {
            return [
                'key' => $canonicalKey,
                'label' => self::CANONICAL_LEVELS[$canonicalKey]['label'],
                'tone' => self::CANONICAL_LEVELS[$canonicalKey]['tone'],
            ];
        }

        $key = preg_replace('/[^a-z0-9]+/u', '-', $ascii) ?: 'other';
        $key = trim($key, '-') ?: 'other';

        return [
            'key' => $key,
            'label' => $label,
            'tone' => 'blue',
        ];
    }

    /**
     * @return array{key: string, label: string, tone: string, is_combo: bool}
     */
    public function resolveMemberTag(Course $course, CourseMember $member, string $courseLevelTitle, int $totalSessions = 0): array
    {
        $pkg = $this->resolveEffectivePackageType($course, $member, $totalSessions);

        if ($pkg === 'combo_topik4') {
            return [
                'key' => 'topik-3-4',
                'label' => self::CANONICAL_LEVELS['topik-3-4']['label'],
                'tone' => self::CANONICAL_LEVELS['topik-3-4']['tone'],
                'is_combo' => true,
            ];
        }
        if ($pkg === 'combo_topik2') {
            return [
                'key' => 'topik-2',
                'label' => self::CANONICAL_LEVELS['topik-2']['label'],
                'tone' => self::CANONICAL_LEVELS['topik-2']['tone'],
                'is_combo' => true,
            ];
        }

        $tag = $this->resolveProgramTag($course, $courseLevelTitle);

        return [
            'key' => $tag['key'],
            'label' => $tag['label'],
            'tone' => $tag['tone'],
            'is_combo' => false,
        ];
    }

    /**
     * Sắp xếp danh sách tab/option theo thứ tự chuẩn của 6 trình độ (không trùng lặp).
     *
     * @param  array<string, string>  $options
     * @return array<string, string>
     */
    public function orderOptionMap(array $options): array
    {
        $ordered = [];
        if (isset($options['all'])) {
            $ordered['all'] = $options['all'];
            unset($options['all']);
        }

        foreach (array_keys(self::CANONICAL_LEVELS) as $baseKey) {
            foreach ([$baseKey, 'combo-'.$baseKey, 'le-'.$baseKey] as $candidate) {
                if (isset($options[$candidate])) {
                    $ordered[$candidate] = $options[$candidate];
                    unset($options[$candidate]);
                }
            }
        }

        foreach ($options as $key => $label) {
            $ordered[$key] = $label;
        }

        return $ordered;
    }

    /**
     * Format ô BTVN trước / BTVN sau / Bài kiểm tra theo Phương án 1 (#1443:35213) hoặc theo Buổi (#602:55351)
     *
     * @return array{mode: string, text: string, tone: string, done: int, total: int}
     */
    private function formatWorkCell(int $done, int $total, string $filterMode): array
    {
        if ($total <= 0) {
            return [
                'mode' => $filterMode,
                'text' => '—',
                'tone' => 'muted',
                'done' => 0,
                'total' => 0,
            ];
        }

        if ($filterMode === self::FILTER_SESSION) {
            $ok = $done >= 1;

            return [
                'mode' => self::FILTER_SESSION,
                'text' => $ok ? 'Đã làm' : 'Chưa làm',
                'tone' => $ok ? 'done-text' : 'missing-text',
                'done' => $done,
                'total' => $total,
            ];
        }

        // Chế độ Tuần — Phương án 1 (#1443:35213): pill màu giống cột Chuyên cần
        $ratio = $done / $total;
        if ($done === 0) {
            $tone = 'gray';
        } elseif ($done >= $total) {
            $tone = 'green';
        } elseif ($ratio >= 0.5) {
            $tone = 'yellow';
        } else {
            $tone = 'red';
        }

        return [
            'mode' => self::FILTER_WEEK,
            'text' => "{$done}/{$total} bài",
            'tone' => $tone,
            'done' => $done,
            'total' => $total,
        ];
    }

    /**
     * @return array{mode: string, text: string, tone: string, done: int, total: int}
     */
    private function formatAttendanceCell(int $done, int $total, string $filterMode, string $singleStatus): array
    {
        if ($total <= 0) {
            return [
                'mode' => $filterMode,
                'text' => '—',
                'tone' => 'gray',
                'done' => 0,
                'total' => 0,
            ];
        }

        if ($filterMode === self::FILTER_SESSION) {
            return match ($singleStatus) {
                CourseSessionAttendance::STATUS_PRESENT => [
                    'mode' => self::FILTER_SESSION,
                    'text' => 'Có mặt',
                    'tone' => 'green',
                    'done' => 1,
                    'total' => 1,
                ],
                CourseSessionAttendance::STATUS_LATE => [
                    'mode' => self::FILTER_SESSION,
                    'text' => 'Đi muộn',
                    'tone' => 'yellow',
                    'done' => 1,
                    'total' => 1,
                ],
                default => [
                    'mode' => self::FILTER_SESSION,
                    'text' => 'Vắng',
                    'tone' => 'red',
                    'done' => 0,
                    'total' => 1,
                ],
            };
        }

        $ratio = $done / $total;
        if ($done >= $total) {
            $tone = 'green';
        } elseif ($ratio >= 0.5) {
            $tone = 'yellow';
        } else {
            $tone = 'red';
        }

        return [
            'mode' => self::FILTER_WEEK,
            'text' => "{$done}/{$total} buổi",
            'tone' => $tone,
            'done' => $done,
            'total' => $total,
        ];
    }

    private function attendanceStatusLabel(string $status): string
    {
        return match ($status) {
            CourseSessionAttendance::STATUS_LATE => 'Đi muộn',
            CourseSessionAttendance::STATUS_ABSENT => 'Vắng',
            default => 'Có mặt',
        };
    }

    private function dateToWeekKey(string $dateYmd): string
    {
        $ts = $dateYmd !== '' ? strtotime($dateYmd) : false;

        return $ts ? date('o', $ts).'-W'.date('W', $ts) : '';
    }

    /**
     * Đánh số tuần tăng dần liên tục từ 1 -> N theo các tuần thực tế có buổi học của khóa
     * (không tách theo cấp độ và không lặp lại theo năm lịch 1..52).
     *
     * @param  list<array<string, mixed>>  $sessions
     * @return array<string, int> [week_key => ordinal_1_based]
     */
    public function buildCourseWeekOrderMap(array $sessions): array
    {
        $weekKeys = [];
        foreach ($sessions as $session) {
            $wk = trim((string) ($session['week_key'] ?? ''));
            if ($wk !== '' && CourseMonthlyEvaluation::isWeeklyPeriod($wk)) {
                $weekKeys[$wk] = true;
            }
        }

        $ordered = array_keys($weekKeys);
        usort($ordered, static fn (string $a, string $b): int => CourseMonthlyEvaluation::compareWeeklyPeriods($a, $b));

        $map = [];
        foreach ($ordered as $idx => $wk) {
            $map[$wk] = $idx + 1;
        }

        return $map;
    }

    /**
     * Chọn tuần mặc định thuộc lộ trình khóa học khi không có ?tuan= hoặc buổi đang chọn chưa xếp ngày.
     *
     * @param  array<string, int>  $courseWeekOrder
     */
    private function resolveDefaultCourseWeek(array $courseWeekOrder, string $currentWeekKey): string
    {
        if ($courseWeekOrder === []) {
            return $currentWeekKey;
        }

        if (isset($courseWeekOrder[$currentWeekKey])) {
            return $currentWeekKey;
        }

        $latestPastOrCurrent = null;
        foreach (array_keys($courseWeekOrder) as $wk) {
            if (CourseMonthlyEvaluation::compareWeeklyPeriods($wk, $currentWeekKey) <= 0) {
                $latestPastOrCurrent = $wk;
            }
        }

        return $latestPastOrCurrent ?? (string) array_key_first($courseWeekOrder);
    }

    private function formatWeekDropdownLabel(string $evalWeek, ?int $courseWeekNumber = null): string
    {
        $start = CourseMonthlyEvaluation::weekToDate($evalWeek);
        if ($start === null) {
            return $courseWeekNumber !== null ? 'Tuần '.$courseWeekNumber : $evalWeek;
        }
        $end = (clone $start)->modify('+6 days');
        $num = $courseWeekNumber ?? (int) $start->format('W');

        return sprintf(
            'Tuần %d (%s – %s)',
            $num,
            $start->format('d/m'),
            $end->format('d/m')
        );
    }

    private function formatWeekShortLabel(string $evalWeek, ?int $courseWeekNumber = null): string
    {
        $start = CourseMonthlyEvaluation::weekToDate($evalWeek);
        if ($start === null) {
            return $courseWeekNumber !== null ? 'Tuần '.$courseWeekNumber : $evalWeek;
        }
        $end = (clone $start)->modify('+6 days');
        $num = $courseWeekNumber ?? (int) $start->format('W');

        return sprintf(
            'Tuần %d · %s – %s',
            $num,
            $start->format('d/m'),
            $end->format('d/m')
        );
    }

    private function formatWeekFullRangeLabel(string $evalWeek, ?int $courseWeekNumber = null): string
    {
        $start = CourseMonthlyEvaluation::weekToDate($evalWeek);
        if ($start === null) {
            return $courseWeekNumber !== null ? 'Tuần '.$courseWeekNumber : $evalWeek;
        }
        $end = (clone $start)->modify('+6 days');
        $num = $courseWeekNumber ?? (int) $start->format('W');

        return sprintf(
            'Tuần %d · %s – %s',
            $num,
            $start->format('d/m'),
            $end->format('d/m/Y')
        );
    }

    /**
     * @param  list<array<string, mixed>>  $sessions
     */
    private function defaultSessionId(array $sessions): int
    {
        if ($sessions === []) {
            return 0;
        }

        foreach ($sessions as $session) {
            if (($session['phase'] ?? '') === 'live') {
                return (int) ($session['id'] ?? 0);
            }
        }

        foreach (array_reverse($sessions) as $session) {
            if (($session['phase'] ?? '') === 'ended') {
                return (int) ($session['id'] ?? 0);
            }
        }

        foreach ($sessions as $session) {
            if (($session['phase'] ?? '') === 'upcoming') {
                return (int) ($session['id'] ?? 0);
            }
        }

        return (int) ($sessions[0]['id'] ?? 0);
    }

    /**
     * @return list<int|string>
     */
    private function buildPageWindow(int $current, int $last): array
    {
        if ($last <= 5) {
            return range(1, $last);
        }

        $pages = [1];
        if ($current > 3) {
            $pages[] = '...';
        }

        $start = max(2, $current - 1);
        $end = min($last - 1, $current + 1);
        for ($p = $start; $p <= $end; $p++) {
            $pages[] = $p;
        }

        if ($current < $last - 2) {
            $pages[] = '...';
        }
        $pages[] = $last;

        return $pages;
    }

    private function initials(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($parts === []) {
            return 'HV';
        }
        if (count($parts) === 1) {
            return mb_strtoupper(mb_substr($parts[0], 0, 2, 'UTF-8'), 'UTF-8');
        }

        $first = mb_substr($parts[0], 0, 1, 'UTF-8');
        $last = mb_substr($parts[count($parts) - 1], 0, 1, 'UTF-8');

        return mb_strtoupper($first.$last, 'UTF-8');
    }

    private function stripVietnamese(string $str): string
    {
        $map = [
            'à' => 'a', 'á' => 'a', 'ạ' => 'a', 'ả' => 'a', 'ã' => 'a',
            'â' => 'a', 'ầ' => 'a', 'ấ' => 'a', 'ậ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a',
            'ă' => 'a', 'ằ' => 'a', 'ắ' => 'a', 'ặ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a',
            'è' => 'e', 'é' => 'e', 'ẹ' => 'e', 'ẻ' => 'e', 'ẽ' => 'e',
            'ê' => 'e', 'ề' => 'e', 'ế' => 'e', 'ệ' => 'e', 'ể' => 'e', 'ễ' => 'e',
            'ì' => 'i', 'í' => 'i', 'ị' => 'i', 'ỉ' => 'i', 'ĩ' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ọ' => 'o', 'ỏ' => 'o', 'õ' => 'o',
            'ô' => 'o', 'ồ' => 'o', 'ố' => 'o', 'ộ' => 'o', 'ổ' => 'o', 'ỗ' => 'o',
            'ơ' => 'o', 'ờ' => 'o', 'ớ' => 'o', 'ợ' => 'o', 'ở' => 'o', 'ỡ' => 'o',
            'ù' => 'u', 'ú' => 'u', 'ụ' => 'u', 'ủ' => 'u', 'ũ' => 'u',
            'ư' => 'u', 'ừ' => 'u', 'ứ' => 'u', 'ự' => 'u', 'ử' => 'u', 'ữ' => 'u',
            'ỳ' => 'y', 'ý' => 'y', 'ỵ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y',
            'đ' => 'd',
            'À' => 'A', 'Á' => 'A', 'Ạ' => 'A', 'Ả' => 'A', 'Ã' => 'A',
            'Â' => 'A', 'Ầ' => 'A', 'Ấ' => 'A', 'Ậ' => 'A', 'Ẩ' => 'A', 'Ẫ' => 'A',
            'Ă' => 'A', 'Ằ' => 'A', 'Ắ' => 'A', 'Ặ' => 'A', 'Ẳ' => 'A', 'Ẵ' => 'A',
            'È' => 'E', 'É' => 'E', 'Ẹ' => 'E', 'Ẻ' => 'E', 'Ẽ' => 'E',
            'Ê' => 'E', 'Ề' => 'E', 'Ế' => 'E', 'Ệ' => 'E', 'Ể' => 'E', 'Ễ' => 'E',
            'Ì' => 'I', 'Í' => 'I', 'Ị' => 'I', 'Ỉ' => 'I', 'Ĩ' => 'I',
            'Ò' => 'O', 'Ó' => 'O', 'Ọ' => 'O', 'Ỏ' => 'O', 'Õ' => 'O',
            'Ô' => 'O', 'Ồ' => 'O', 'Ố' => 'O', 'Ộ' => 'O', 'Ổ' => 'O', 'Ỗ' => 'O',
            'Ơ' => 'O', 'Ờ' => 'O', 'Ớ' => 'O', 'Ợ' => 'O', 'Ở' => 'O', 'Ỡ' => 'O',
            'Ù' => 'U', 'Ú' => 'U', 'Ụ' => 'U', 'Ủ' => 'U', 'Ũ' => 'U',
            'Ư' => 'U', 'Ừ' => 'U', 'Ứ' => 'U', 'Ự' => 'U', 'Ử' => 'U', 'Ữ' => 'U',
            'Ỳ' => 'Y', 'Ý' => 'Y', 'Ỵ' => 'Y', 'Ỷ' => 'Y', 'Ỹ' => 'Y',
            'Đ' => 'D',
        ];

        return strtr($str, $map);
    }
}
