<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseMember;
use App\Models\CourseMonthlyEvaluation;
use App\Models\CourseSession;
use App\Models\OnlineRoomParticipant;
use App\Models\StudyProgram;
use App\Models\User;
use App\Support\ClassroomConfig;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TeacherDashboardService
{
    private readonly TeacherGradingService $grading;

    private readonly ClassroomConfig $classroomConfig;

    public function __construct(
        private OnlineRoomService $rooms,
        private ClassroomService $classroom,
        private StudentSessionCatalogService $catalog,
        ?TeacherGradingService $grading = null,
        ?ClassroomConfig $classroomConfig = null,
    ) {
        $this->grading = $grading ?? app(TeacherGradingService::class);
        $this->classroomConfig = $classroomConfig ?? app(ClassroomConfig::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function build(int $teacherId): array
    {
        $courses = Course::activeForTeacher($teacherId);
        $courses->load([
            'teacher',
            'room',
            'program.levels' => static fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
        ]);
        $courses->loadCount([
            'activeMembers as member_count',
            'sessions as session_count',
        ]);

        $courseIds = $courses->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $courseById = $courses->keyBy('id');
        $programsTotal = StudyProgram::query()->where('teacher_id', $teacherId)->count();
        $teacherUser = $courses->first()?->teacher ?? User::query()->find($teacherId);
        $teacherMeta = $this->buildTeacherMeta($teacherUser);

        // Single batched load of all non-cancelled sessions in program order for teacher's active courses
        $sessionsByCourse = $this->loadCourseSessionsGrouped($courseIds, $courseById);
        $pendingGradingByCourse = $this->countPendingGradingByCourse($courseIds);

        $sessionOrdinals = [];
        $liveSessions = [];
        $upcomingSessions = [];
        $endedTodaySessions = [];
        $courseCards = [];
        $studentsTotal = 0;
        $todayYmd = date('Y-m-d');

        foreach ($courses as $course) {
            $courseId = (int) $course->id;
            $memberCount = (int) ($course->member_count ?? 0);
            $sessionCount = (int) ($course->session_count ?? 0);
            $studentsTotal += $memberCount;

            if ($sessionCount > 0) {
                try {
                    $room = $this->rooms->ensure($course);
                    if ($room !== null) {
                        $course->setRelation('room', $room);
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            /** @var Collection<int, CourseSession> $courseSessions */
            $courseSessions = $sessionsByCourse->get($courseId, collect());
            $currentSessionNo = 0;
            $endedCount = 0;
            $courseLevelTitle = '';

            foreach ($courseSessions->values() as $idx => $session) {
                $ordinal = $idx + 1;
                $sessionOrdinals[(int) $session->id] = $ordinal;
                $phase = $session->livePhase();

                if ($phase === 'ended') {
                    $endedCount++;
                } elseif ($currentSessionNo === 0 && ($phase === 'live' || $phase === 'upcoming')) {
                    $currentSessionNo = $ordinal;
                    $courseLevelTitle = trim((string) ($session->programSession?->level?->title ?? ''));
                }

                if ($phase === 'live') {
                    $liveSessions[] = $this->sessionCardBase(
                        $session,
                        $ordinal,
                        $memberCount,
                        (int) ($pendingGradingByCourse[$courseId] ?? 0)
                    );
                } elseif ($phase === 'upcoming' && $session->isTimed()) {
                    $upcomingSessions[] = $this->sessionCardBase(
                        $session,
                        $ordinal,
                        $memberCount,
                        (int) ($pendingGradingByCourse[$courseId] ?? 0)
                    );
                } elseif ($phase === 'ended' && $session->isTimed() && $session->dateForInput() === $todayYmd) {
                    $endedTodaySessions[] = $this->sessionCardBase(
                        $session,
                        $ordinal,
                        $memberCount,
                        (int) ($pendingGradingByCourse[$courseId] ?? 0)
                    );
                }
            }

            if ($currentSessionNo === 0 && $sessionCount > 0) {
                $currentSessionNo = min($sessionCount, max(1, $endedCount));
            }

            if ($courseLevelTitle === '') {
                $courseLevelTitle = trim((string) ($course->program?->levels?->first()?->title ?? ''));
            }

            $courseCards[] = [
                'id' => $courseId,
                'title' => (string) $course->title,
                'status' => (string) $course->status,
                'level_title' => $courseLevelTitle,
                'member_count' => $memberCount,
                'session_count' => $sessionCount,
                'current_session_number' => $currentSessionNo,
                'pending_grading_count' => (int) ($pendingGradingByCourse[$courseId] ?? 0),
                'manage_url' => route('teacher.course.show', ['id' => $courseId]),
            ];
        }

        usort($liveSessions, static fn (array $a, array $b): int => strcmp((string) ($a['start_at'] ?? ''), (string) ($b['start_at'] ?? '')));
        usort($upcomingSessions, static fn (array $a, array $b): int => strcmp((string) ($a['start_at'] ?? ''), (string) ($b['start_at'] ?? '')));
        usort($endedTodaySessions, static fn (array $a, array $b): int => ((int) ($b['end_ts'] ?? 0)) <=> ((int) ($a['end_ts'] ?? 0)));
        $upcomingSessions = array_slice($upcomingSessions, 0, 12);

        // Đồng bộ chính xác 100% số bài chưa chấm của khóa nổi bật với trang Chấm điểm & Quản lý khóa học
        $featureCourseId = (int) ($liveSessions[0]['course_id'] ?? $upcomingSessions[0]['course_id'] ?? $endedTodaySessions[0]['course_id'] ?? 0);
        if ($featureCourseId > 0) {
            $exactPending = $this->exactPendingGradingCount($teacherId, $featureCourseId);
            if ($exactPending !== null) {
                $pendingGradingByCourse[$featureCourseId] = $exactPending;

                foreach ($liveSessions as &$item) {
                    if ((int) ($item['course_id'] ?? 0) === $featureCourseId) {
                        $item['pending_grading_count'] = $exactPending;
                    }
                }
                unset($item);

                foreach ($upcomingSessions as &$item) {
                    if ((int) ($item['course_id'] ?? 0) === $featureCourseId) {
                        $item['pending_grading_count'] = $exactPending;
                    }
                }
                unset($item);

                foreach ($endedTodaySessions as &$item) {
                    if ((int) ($item['course_id'] ?? 0) === $featureCourseId) {
                        $item['pending_grading_count'] = $exactPending;
                    }
                }
                unset($item);

                foreach ($courseCards as &$card) {
                    if ((int) ($card['id'] ?? 0) === $featureCourseId) {
                        $card['pending_grading_count'] = $exactPending;
                    }
                }
                unset($card);
            }
        }

        $joinableSessions = array_map(
            fn (array $session): array => $this->enrichSessionCard($session, $courseById, $teacherId, $teacherMeta),
            $liveSessions
        );
        $upcomingSessions = array_map(
            fn (array $session): array => $this->enrichSessionCard($session, $courseById, $teacherId, $teacherMeta),
            $upcomingSessions
        );
        $recentEndedSession = $endedTodaySessions !== []
            ? $this->enrichSessionCard($endedTodaySessions[0], $courseById, $teacherId, $teacherMeta)
            : null;

        // Nếu giáo viên vừa bấm "Kết thúc" buổi học trong phòng (Figma #1591:40211 -> #1594:150346),
        // hiển thị thẻ buổi học ở trạng thái "Đã kết thúc" ngay lần quay về Tổng quan này.
        $justEndedSessionId = (int) session('just_ended_session_id', 0);
        $justEndedCard = null;
        if ($justEndedSessionId > 0 && $joinableSessions === []) {
            foreach ($endedTodaySessions as $endedRow) {
                if ((int) ($endedRow['id'] ?? 0) === $justEndedSessionId) {
                    $justEndedCard = $this->enrichSessionCard($endedRow, $courseById, $teacherId, $teacherMeta);
                    break;
                }
            }
        }

        $evalMonth = CourseMonthlyEvaluation::currentWeekKey();
        $pendingEvals = $this->countPendingEvaluations($courses, $evalMonth);

        return [
            'stats' => [
                'courses_total' => count($courseCards),
                'courses_active' => count($courseCards),
                'students_total' => $studentsTotal,
                'programs_total' => $programsTotal,
                'sessions_this_week' => CourseSession::countScheduledThisWeekForTeacher($teacherId),
                'upcoming_sessions' => count($upcomingSessions),
                'live_sessions' => count($liveSessions),
                'pending_evaluations' => $pendingEvals,
            ],
            'teacherMeta' => $teacherMeta,
            'courses' => $courseCards,
            'joinableSessions' => $joinableSessions,
            'featureLiveSession' => $joinableSessions[0] ?? null,
            'nearestUpcomingSession' => $justEndedCard ?? ($upcomingSessions[0] ?? null),
            'recentEndedSession' => $justEndedCard ?? $recentEndedSession,
            'otherLiveSessions' => array_slice($joinableSessions, 1),
            'upcomingSessions' => $upcomingSessions,
            'evalMonth' => $evalMonth,
            'evalMonthLabel' => CourseMonthlyEvaluation::formatPeriodLabel($evalMonth),
            'phaseLabels' => CourseSession::phaseLabels(),
        ];
    }

    /**
     * @param  list<int>  $courseIds
     * @param  Collection<int, Course>  $courseById
     * @return Collection<int, Collection<int, CourseSession>>
     */
    private function loadCourseSessionsGrouped(array $courseIds, Collection $courseById): Collection
    {
        if ($courseIds === []) {
            return collect();
        }

        $sessions = CourseSession::query()
            ->whereIn('course_sessions.course_id', $courseIds)
            ->where('course_sessions.status', '!=', 'cancelled')
            ->with(['programSession.level'])
            ->inProgramOrder()
            ->get();

        foreach ($sessions as $session) {
            $course = $courseById->get((int) $session->course_id);
            if ($course !== null) {
                $session->setRelation('course', $course);
            }
        }

        return $sessions->groupBy('course_id');
    }

    /**
     * Đếm số bài nộp chờ chấm theo từng khóa (đồng bộ định nghĩa bài nộp = học viên × bài làm + bài thi).
     *
     * @param  list<int>  $courseIds
     * @return array<int, int>
     */
    private function countPendingGradingByCourse(array $courseIds): array
    {
        if ($courseIds === []) {
            return [];
        }

        $counts = [];

        try {
            $quizRows = DB::table('course_session_quiz_answers as a')
                ->join('course_session_questions as q', 'q.id', '=', 'a.question_id')
                ->join('course_sessions as s', 's.id', '=', 'a.course_session_id')
                ->whereIn('s.course_id', $courseIds)
                ->whereIn('q.question_group', ['pre', 'post_practice'])
                ->where(function ($inner): void {
                    $inner->whereIn('q.question_type', ['fill', 'listening', 'phat_am'])
                        ->orWhere('q.options_json', 'like', '%"phat_am"%')
                        ->orWhere('q.options_json', 'like', '%"listening"%')
                        ->orWhere('a.selected_answer', 'like', '%"recording":%');
                })
                ->whereNotNull('a.selected_answer')
                ->whereRaw('TRIM(a.selected_answer) != ?', [''])
                ->whereNull('a.teacher_graded_at')
                ->groupBy('s.course_id', 'q.question_group')
                ->selectRaw('s.course_id, q.question_group, COUNT(DISTINCT CONCAT(a.course_session_id, "-", a.user_id)) as total')
                ->get();

            foreach ($quizRows as $row) {
                $cid = (int) $row->course_id;
                $counts[$cid] = ($counts[$cid] ?? 0) + (int) $row->total;
            }
        } catch (\Throwable $e) {
            report($e);
        }

        try {
            if (Schema::hasTable('course_knowledge_review_answers') && Schema::hasColumn('course_knowledge_review_answers', 'teacher_graded_at')) {
                $krRows = DB::table('course_knowledge_review_answers as a')
                    ->join('course_knowledge_review_questions as q', 'q.id', '=', 'a.question_id')
                    ->join('course_knowledge_reviews as kr', 'kr.id', '=', 'a.course_knowledge_review_id')
                    ->whereIn('kr.course_id', $courseIds)
                    ->where(function ($inner): void {
                        $inner->whereIn('q.question_type', ['fill', 'listening', 'phat_am'])
                            ->orWhere('q.options_json', 'like', '%"phat_am"%')
                            ->orWhere('q.options_json', 'like', '%"listening"%')
                            ->orWhere('a.selected_answer', 'like', '%"recording":%');
                    })
                    ->whereNotNull('a.selected_answer')
                    ->whereRaw('TRIM(a.selected_answer) != ?', [''])
                    ->whereNull('a.teacher_graded_at')
                    ->groupBy('kr.course_id')
                    ->selectRaw('kr.course_id, COUNT(DISTINCT CONCAT(a.course_knowledge_review_id, "-", a.user_id)) as total')
                    ->get();

                foreach ($krRows as $row) {
                    $cid = (int) $row->course_id;
                    $counts[$cid] = ($counts[$cid] ?? 0) + (int) $row->total;
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        try {
            if (Schema::hasTable('course_assessment_submissions') && Schema::hasTable('course_assessments')) {
                $assRows = DB::table('course_assessment_submissions as sub')
                    ->join('course_assessments as ca', 'ca.id', '=', 'sub.course_assessment_id')
                    ->whereIn('ca.course_id', $courseIds)
                    ->where('sub.status', '!=', 'graded')
                    ->groupBy('ca.course_id')
                    ->selectRaw('ca.course_id, COUNT(*) as total')
                    ->get();

                foreach ($assRows as $row) {
                    $cid = (int) $row->course_id;
                    $counts[$cid] = ($counts[$cid] ?? 0) + (int) $row->total;
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $counts;
    }

    private function exactPendingGradingCount(int $teacherId, int $courseId): ?int
    {
        if ($teacherId <= 0 || $courseId <= 0) {
            return null;
        }

        try {
            $payload = $this->grading->build(
                $teacherId,
                $courseId,
                TeacherGradingService::TAB_ALL,
                '',
                '',
                'pending',
                'priority',
                1
            );

            if ($payload === null) {
                return null;
            }

            return (int) ($payload['pagination']['total'] ?? 0);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionCardBase(CourseSession $session, int $ordinal, int $memberCount, int $pendingGradingCount): array
    {
        $course = $session->course;
        $display = $session->studentDisplay();
        $row = $this->catalog->toStudentRow($session, 0);
        $rawTitle = trim((string) ($session->title ?: 'Buổi học'));
        $sessionNumber = $ordinal;
        $lessonTitle = $rawTitle;

        if (preg_match('/^Buổi\s+(\d+)\s*[:\-·–]\s*(.+)$/u', $rawTitle, $matches) === 1) {
            $sessionNumber = (int) $matches[1];
            $lessonTitle = trim($matches[2]);
        }

        $levelTitle = trim((string) ($session->programSession?->level?->title ?? ''));
        if ($levelTitle === '') {
            $levelTitle = trim((string) ($course?->program?->levels?->first()?->title ?? ''));
        }

        $phase = $session->livePhase();
        $isOngoing = false;
        $startsInMinutes = null;
        $startTs = null;
        $endTs = null;
        $earlyTs = null;
        $now = time();
        $countdownLabel = '';
        $weekdayWords = '';

        if ($session->isTimed()) {
            $window = $session->window();
            $startTs = (int) ($window['start'] ?? 0) ?: null;
            $endTs = (int) ($window['end'] ?? 0) ?: null;
            $earlyTs = (int) ($window['early'] ?? 0) ?: null;

            if ($startTs !== null) {
                $weekdayWords = $this->vietnameseWeekdayFull($startTs);
                $isOngoing = $phase === 'live' && $endTs !== null && $now >= $startTs && $now <= $endTs;

                if ($now < $startTs) {
                    $diffToStart = $startTs - $now;
                    $countdownLabel = $this->formatCountdownToStart($diffToStart);
                    if ($phase === 'live') {
                        $startsInMinutes = max(1, (int) ceil($diffToStart / 60));
                    }
                }
            }
        }

        if ($phase === 'ended') {
            $uiState = 'ended';
        } elseif ($isOngoing) {
            $uiState = 'ongoing';
        } elseif ($phase === 'live') {
            $uiState = 'join_available';
        } elseif ($startTs !== null && ($startTs - $now) <= 3600) {
            $uiState = 'approaching';
        } else {
            $uiState = 'scheduled';
        }

        $canReopenRoom = $phase === 'ended'
            && $session->status === 'completed'
            && $startTs !== null
            && $endTs !== null
            && $now >= ($earlyTs ?? $startTs)
            && $now <= $endTs;

        return [
            'id' => (int) $session->id,
            'course_id' => (int) $session->course_id,
            'public_code' => (string) $session->public_code,
            'title' => $rawTitle,
            'lesson_title' => $lessonTitle,
            'session_number' => $sessionNumber,
            'level_title' => $levelTitle,
            'course_title' => (string) ($course?->title ?? ''),
            'member_count' => $memberCount,
            'pending_grading_count' => $pendingGradingCount,
            'phase' => $phase,
            'ui_state' => $uiState,
            'is_joinable' => $session->isJoinable(),
            'can_reopen_room' => $canReopenRoom,
            'is_ongoing' => $isOngoing,
            'starts_in_minutes' => $startsInMinutes,
            'countdown_label' => $countdownLabel,
            'weekday_full_words' => $weekdayWords,
            'start_ts' => $startTs,
            'end_ts' => $endTs,
            'early_ts' => $earlyTs,
            'server_now_ts' => $now,
            'display' => $display,
            'start_at' => $session->dateForInput().' '.$session->timeForInput($session->start_time),
            'waiting_teacher' => ! empty($row['waiting_teacher']),
            'teacher_in_room' => ! empty($row['teacher_in_room']),
            'description' => (string) ($session->description ?? ''),
        ];
    }

    /**
     * @param  array<string, mixed>  $session
     * @param  Collection<int, Course>  $courseById
     * @param  array{name: string, initials: string, avatar: ?string}  $teacherMeta
     * @return array<string, mixed>
     */
    private function enrichSessionCard(array $session, Collection $courseById, int $teacherId, array $teacherMeta): array
    {
        $courseId = (int) ($session['course_id'] ?? 0);
        $session['manage_url'] = $courseId > 0
            ? route('teacher.course.show', ['id' => $courseId]).'?buoi='.(int) ($session['id'] ?? 0)
            : route('dashboard');
        $session['grading_url'] = $courseId > 0
            ? route('teacher.grading', ['khoa' => $courseId, 'trang_thai' => 'pending'])
            : route('teacher.grading', ['trang_thai' => 'pending']);
        $session['room_lobby_url'] = null;
        $session['room_id'] = 0;
        $session['joined_student_count'] = 0;
        $session['has_teacher_joined'] = ! empty($session['teacher_in_room']);
        $session['teacher_name'] = $teacherMeta['name'];
        $session['teacher_initials'] = $teacherMeta['initials'];
        $session['teacher_avatar'] = $teacherMeta['avatar'];

        if ($courseId > 0) {
            /** @var Course|null $course */
            $course = $courseById->get($courseId) ?? Course::query()->find($courseId);

            if ($course !== null) {
                try {
                    $room = $course->relationLoaded('room')
                        && $course->room !== null
                        && ! $this->rooms->isExpiredQuickRoom($course->room)
                        ? $course->room
                        : $this->rooms->ensure($course);

                    if ($room !== null) {
                        $course->setRelation('room', $room);
                        $roomId = (int) $room->id;
                        $session['room_lobby_url'] = $this->classroom->lobbyUrl($roomId);
                        $session['room_id'] = $roomId;
                        $session['room_code'] = (string) $room->room_code;

                        if (! empty($session['is_ongoing']) || ($session['ui_state'] ?? '') === 'join_available') {
                            $participants = app(OnlineRoomParticipant::class);
                            $timeout = $this->classroomConfig->presenceTimeout();
                            $onlineRows = $participants->onlineList($roomId, $timeout);
                            $studentOnline = 0;

                            foreach ($onlineRows as $pRow) {
                                $pRole = strtolower((string) ($pRow['role'] ?? 'participant'));
                                $uRole = strtolower((string) ($pRow['userRole'] ?? 'student'));
                                if (in_array($pRole, ['host', 'moderator'], true) || in_array($uRole, ['teacher', 'instructor', 'admin', 'staff'], true)) {
                                    continue;
                                }
                                $studentOnline++;
                            }

                            $session['joined_student_count'] = $studentOnline;

                            if (! $session['has_teacher_joined'] && $teacherId > 0 && ! empty($session['early_ts'])) {
                                $teacherParticipant = $participants->findForRoom($roomId, $teacherId);
                                if ($teacherParticipant?->joined_at !== null && $teacherParticipant->joined_at->getTimestamp() >= (int) $session['early_ts']) {
                                    $session['has_teacher_joined'] = true;
                                }
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        return $session;
    }

    /**
     * @return array{name: string, initials: string, avatar: ?string}
     */
    private function buildTeacherMeta(?User $user): array
    {
        $name = trim((string) ($user?->name ?: $user?->username ?: 'Giáo viên'));
        $parts = preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = 'GV';

        if (count($parts) >= 2) {
            $prev = $parts[count($parts) - 2];
            $last = $parts[count($parts) - 1];
            $initials = mb_strtoupper(mb_substr($prev, 0, 1).mb_substr($last, 0, 1));
        } elseif (count($parts) === 1) {
            $initials = mb_strtoupper(mb_substr($parts[0], 0, 2));
        }

        return [
            'name' => $name,
            'initials' => $initials,
            'avatar' => $user?->avatarUrl(),
        ];
    }

    private function vietnameseWeekdayFull(int $timestamp): string
    {
        return match ((int) date('N', $timestamp)) {
            1 => 'Thứ Hai',
            2 => 'Thứ Ba',
            3 => 'Thứ Tư',
            4 => 'Thứ Năm',
            5 => 'Thứ Sáu',
            6 => 'Thứ Bảy',
            default => 'Chủ Nhật',
        };
    }

    private function formatCountdownToStart(int $diffSeconds): string
    {
        if ($diffSeconds <= 0) {
            return 'Sắp bắt đầu';
        }

        if ($diffSeconds >= 86400) {
            $days = intdiv($diffSeconds, 86400);

            return "Còn {$days} ngày";
        }

        if ($diffSeconds >= 3600) {
            $hours = intdiv($diffSeconds, 3600);
            $minutes = intdiv($diffSeconds % 3600, 60);

            return $minutes > 0 ? "Còn {$hours} giờ {$minutes} phút" : "Còn {$hours} giờ";
        }

        $minutes = max(1, (int) ceil($diffSeconds / 60));

        return "Còn {$minutes} phút";
    }

    public function pendingEvaluationCount(int $teacherId): int
    {
        if ($teacherId <= 0) {
            return 0;
        }

        try {
            return $this->countPendingEvaluations(
                Course::activeForTeacher($teacherId),
                CourseMonthlyEvaluation::currentWeekKey()
            );
        } catch (\Throwable $e) {
            report($e);

            return 0;
        }
    }

    /**
     * @param  Collection<int, Course>  $courses
     */
    private function countPendingEvaluations($courses, string $evalWeek): int
    {
        if (! Schema::hasTable('course_monthly_evaluations')) {
            return 0;
        }

        $pending = 0;

        foreach ($courses as $course) {
            $courseId = (int) $course->id;
            $evalMap = CourseMonthlyEvaluation::mapForCoursePeriod($courseId, $evalWeek);

            foreach (CourseMember::activeMembersForCourse($courseId) as $member) {
                $eval = $evalMap[(int) $member->user_id] ?? null;

                if ($eval === null || ! $eval->isFilled()) {
                    $pending++;
                }
            }
        }

        return $pending;
    }
}
