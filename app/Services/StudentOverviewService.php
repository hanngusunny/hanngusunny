<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseMember;
use App\Models\CourseSession;
use App\Models\CourseSessionQuestion;
use App\Models\CourseSessionQuizAnswer;
use App\Models\StudyProgramLevel;
use App\Support\HtmlContent;

class StudentOverviewService
{
    public const JOIN_BEFORE_START_MINUTES = CourseSession::EARLY_JOIN_MINUTES;

    /**
     * @var array<int, array<string, mixed>>
     */
    private static array $buildCache = [];

    public function __construct(
        private StudentSessionCatalogService $catalog,
        private StudentCourseNavService $nav,
        private StudentWorkspaceService $workspace,
    ) {
    }

    /**
     * Clear memoized cache (useful in tests or when data changes).
     */
    public static function clearCache(): void
    {
        self::$buildCache = [];
    }

    /**
     * @return array{
     *   course: Course|null,
     *   levels: list<array<string, mixed>>,
     *   nextSchedule: array<string, mixed>
     * }
     */
    public function build(int $userId): array
    {
        if (isset(self::$buildCache[$userId])) {
            return self::$buildCache[$userId];
        }

        $course = CourseMember::activeCourseFor($userId);

        if ($course === null) {
            $data = [
                'course' => null,
                'levels' => [],
                'nextSchedule' => $this->emptyNextSchedule(),
                'hasPendingHomework' => false,
                'pendingHomeworkCount' => 0,
                'homeworkUrl' => route('dashboard'),
            ];

            return self::$buildCache[$userId] = $data;
        }

        $sessions = $this->catalog->forStudentCourse((int) $course->id, $userId);
        $levelsData = $this->levelCards($course, $sessions, $userId);
        $totalSessions = array_sum(array_column($levelsData, 'session_count'));
        $completedExercises = array_sum(array_column($levelsData, 'completed_exercises_count'));
        $firstIncomplete = $this->workspace->findFirstIncompleteTask((int) $course->id, $userId, $sessions);
        $hasPendingHomework = $firstIncomplete !== null || ($totalSessions > $completedExercises);

        if ($firstIncomplete !== null) {
            $targetLevelId = $firstIncomplete['level_id'] > 0
                ? $firstIncomplete['level_id']
                : $this->nav->resolveActiveLevelId($userId);
            $homeworkUrl = $this->nav->dashboardSessionUrl(
                $targetLevelId,
                $firstIncomplete['public_code'],
                $firstIncomplete['tab']
            );
        } else {
            $homeworkUrl = $this->nav->dashboardUrlForStudent($userId);
        }

        $data = [
            'course' => $course,
            'levels' => $levelsData,
            'nextSchedule' => $this->nextSchedule($sessions),
            'hasPendingHomework' => $hasPendingHomework,
            'pendingHomeworkCount' => max($firstIncomplete !== null ? 1 : 0, $totalSessions - $completedExercises),
            'homeworkUrl' => $homeworkUrl,
        ];

        return self::$buildCache[$userId] = $data;
    }

    /**
     * @param  list<array<string, mixed>>  $sessions
     * @return list<array<string, mixed>>
     */
    private function levelCards(Course $course, array $sessions, int $userId): array
    {
        $programId = (int) $course->program_id;

        if ($programId <= 0) {
            return [];
        }

        $levels = StudyProgramLevel::query()
            ->where('program_id', $programId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $allSessionIds = array_values(array_filter(array_map(
            static fn (array $session): int => (int) ($session['id'] ?? 0),
            $sessions
        )));

        $completedBySession = CourseSessionQuizAnswer::batchCountCompletedExercisesForUser($userId, $allSessionIds);
        $activeLevelId = $this->nav->resolveActiveLevelId($userId);

        $thumbnailMap = [
            1 => 'assets/images/figma-level-socap1.png',
            2 => 'assets/images/figma-level-socap2.png',
            3 => 'assets/images/figma-level-trungcap.png',
            4 => 'assets/images/figma-level-topik.png',
        ];

        $tones = ['blue', 'teal', 'violet', 'amber', 'rose'];
        $cards = [];

        foreach ($levels as $index => $level) {
            $levelSessions = $this->catalog->forProgramLevel($sessions, (int) $level->id);
            $stats = $this->catalog->summarize($levelSessions);
            $total = (int) $stats['total'];
            $attended = (int) $stats['attended'];
            $sessionIds = array_values(array_filter(array_map(
                static fn (array $session): int => (int) ($session['id'] ?? 0),
                $levelSessions
            )));

            $completedCount = 0;
            foreach ($sessionIds as $sId) {
                $completedCount += $completedBySession[$sId] ?? 0;
            }

            $isUnlocked = $index === 0 || $attended > 0 || ((int) $level->id === $activeLevelId && $activeLevelId > 0);

            $cards[] = [
                'id' => (int) $level->id,
                'title' => (string) $level->title,
                'display_title' => trim((string) $level->title) !== '' ? (string) $level->title : 'Trình độ học',
                'description' => (string) ($level->description ?? ''),
                'display_index' => $index + 1,
                'session_count' => $total,
                'attended_count' => $attended,
                'completed_exercises_count' => $completedCount,
                'live_count' => (int) $stats['live'],
                'ended_count' => (int) $stats['ended'],
                'progress_pct' => $total > 0 ? (int) round(($attended / $total) * 100) : 0,
                'url' => $this->nav->levelUrl((int) $level->id),
                'tone' => $tones[$index % count($tones)],
                'is_unlocked' => $isUnlocked,
                'thumbnail_path' => $thumbnailMap[$index + 1] ?? 'assets/images/figma-level-socap1.png',
            ];
        }

        return $cards;
    }

    /**
     * @param  list<array<string, mixed>>  $sessions
     * @return array<string, mixed>
     */
    private function nextSchedule(array $sessions): array
    {
        return $this->buildNextSchedule($sessions);
    }

    /**
     * Build overview schedule payload for the active student course.
     *
     * @param  list<array<string, mixed>>  $sessions
     * @return array<string, mixed>
     */
    public function buildNextSchedule(array $sessions, ?int $now = null): array
    {
        $nowTs = $now ?? time();
        $session = $this->resolveOverviewSession($sessions, $nowTs);

        if ($session === null) {
            return array_merge($this->emptyNextSchedule($nowTs), [
                'label' => 'Chưa có buổi học sắp tới',
                'detail' => 'Giáo viên sẽ cập nhật lịch học sớm nhất có thể.',
            ]);
        }

        $display = is_array($session['display'] ?? null) ? $session['display'] : [];
        $phase = (string) ($session['phase'] ?? 'upcoming');
        $title = trim((string) ($session['title'] ?? ''));
        $title = $title !== '' ? $title : 'Buổi học';
        $titleParts = $this->splitSessionTitle($title);
        $levelId = (int) ($session['level_id'] ?? 0);
        $publicCode = (string) ($session['public_code'] ?? '');
        $preTab = $phase === 'ended' ? StudentCourseNavService::TAB_POST : StudentCourseNavService::TAB_PRE;
        $sessionUrl = $publicCode !== ''
            ? $this->nav->dashboardSessionUrl($levelId, $publicCode, $preTab)
            : null;
        $preStudyUrl = $publicCode !== ''
            ? $this->nav->dashboardSessionUrl($levelId, $publicCode, StudentCourseNavService::TAB_PRE)
            : null;
        $timestamps = $this->sessionTimestamps($session);
        $hasSchedule = ! empty($display['hasSchedule']) || $timestamps['start'] !== null;
        $timeLabel = trim((string) ($display['timeLabel'] ?? ''));
        $scheduleWhen = '';

        if ($hasSchedule) {
            $scheduleWhen = trim(($display['weekdayFull'] ?? '').', '.($display['dateLabel'] ?? ''));
            if ($timeLabel !== '') {
                $scheduleWhen = $scheduleWhen !== '' ? $scheduleWhen.' · '.$timeLabel : $timeLabel;
            }
        }

        $materials = (string) ($session['pre_session_materials'] ?? '');
        $hasPreMaterials = HtmlContent::has($materials);
        $hasPreQuestions = CourseSessionQuestion::query()
            ->where('course_session_id', (int) ($session['id'] ?? 0))
            ->where('question_group', 'pre')
            ->exists();
        $hasPreStudy = $hasPreMaterials || $hasPreQuestions;
        $levelTitle = trim((string) ($session['level_title'] ?? ''));

        if ($levelTitle === '' && $levelId > 0) {
            $levelTitle = trim((string) (StudyProgramLevel::query()->find($levelId)?->title ?? ''));
        }

        $state = $this->resolveOverviewState($session, $timestamps, $hasSchedule, $nowTs);

        $base = [
            'hasSession' => true,
            'session' => $session,
            'sessionUrl' => $sessionUrl,
            'preStudyUrl' => $preStudyUrl,
            'sessionTitle' => $title,
            'sessionPrefix' => $titleParts['prefix'],
            'sessionTopic' => $titleParts['topic'],
            'title' => $title,
            'scheduleWhen' => $scheduleWhen,
            'timeLabel' => $timeLabel,
            'preSessionPreview' => $hasPreMaterials ? \Illuminate\Support\Str::limit(HtmlContent::plain($materials), 140) : '',
            'hasPreStudy' => $hasPreStudy,
            'preSessionHtml' => $hasPreMaterials ? HtmlContent::render($materials) : '',
            'levelTitle' => $levelTitle,
            'levelId' => $levelId,
            'levelUrl' => $levelId > 0 ? $this->nav->levelUrl($levelId) : null,
            'countdownLabel' => trim((string) ($display['countdownLabel'] ?? '')),
            'durationLabel' => trim((string) ($display['durationLabel'] ?? '')),
            'opensAtLabel' => trim((string) ($display['opensAtLabel'] ?? '')),
            'hasSchedule' => $hasSchedule,
            'phase' => $phase,
            'overviewStatus' => $state['status'],
            'overviewStatusLabel' => $state['label'],
            'canJoinClass' => $state['canJoin'],
            'startTs' => $timestamps['start'],
            'endTs' => $timestamps['end'],
            'serverNowTs' => $nowTs,
            'publicCode' => $publicCode,
            'url' => $sessionUrl ?: route('overview'),
            'isJoinable' => ! empty($session['is_joinable']),
        ];

        if ($state['status'] === 'live') {
            return array_merge($base, [
                'label' => 'Đang live',
                'detail' => $title.' · đang diễn ra',
            ]);
        }

        if ($state['status'] === 'ended') {
            return array_merge($base, [
                'label' => 'Đã kết thúc',
                'detail' => $title.' · đã kết thúc',
            ]);
        }

        if ($hasSchedule) {
            return array_merge($base, [
                'label' => 'Buổi học sắp tới',
                'detail' => $title.' · '.$scheduleWhen,
            ]);
        }

        return array_merge($base, [
            'label' => 'Buổi học sắp tới',
            'detail' => $title.' · chưa lên lịch cụ thể',
        ]);
    }

    /**
     * Pick the single most relevant session for the Student Overview card:
     * live -> <=15m early join -> upcoming today -> ended today -> next future upcoming -> latest ended -> unscheduled.
     *
     * @param  list<array<string, mixed>>  $sessions
     * @return array<string, mixed>|null
     */
    private function resolveOverviewSession(array $sessions, int $now): ?array
    {
        if ($sessions === []) {
            return null;
        }

        $today = date('Y-m-d', $now);
        $earlyWindow = self::JOIN_BEFORE_START_MINUTES * 60;

        $live = null;
        $liveStart = PHP_INT_MAX;
        $earlyJoin = null;
        $earlyJoinStart = PHP_INT_MAX;
        $todayUpcoming = null;
        $todayUpcomingStart = PHP_INT_MAX;
        $todayEnded = null;
        $todayEndedEnd = -1;
        $futureUpcoming = null;
        $futureUpcomingStart = PHP_INT_MAX;
        $latestEnded = null;
        $latestEndedEnd = -1;
        $firstUnscheduled = null;

        foreach ($sessions as $session) {
            $status = (string) ($session['status'] ?? '');
            $phase = (string) ($session['phase'] ?? '');

            if ($status === 'cancelled' || $phase === 'cancelled') {
                continue;
            }

            $ts = $this->sessionTimestamps($session);
            $start = $ts['start'];
            $end = $ts['end'];
            $sessionDate = substr(trim((string) ($session['session_date'] ?? '')), 0, 10);
            $isToday = $sessionDate !== '' && $sessionDate === $today;

            $isEnded = $status === 'completed'
                || $phase === 'ended'
                || ($end !== null && $now > $end);

            if ($isEnded) {
                $sortEnd = $end ?? 0;
                if ($isToday && $sortEnd >= $todayEndedEnd) {
                    $todayEndedEnd = $sortEnd;
                    $todayEnded = $session;
                }
                if ($sortEnd >= $latestEndedEnd) {
                    $latestEndedEnd = $sortEnd;
                    $latestEnded = $session;
                }
                continue;
            }

            if ($start === null || $end === null) {
                if ($firstUnscheduled === null) {
                    $firstUnscheduled = $session;
                }
                continue;
            }

            if ($now >= $start && $now <= $end) {
                if ($start < $liveStart) {
                    $liveStart = $start;
                    $live = $session;
                }
                continue;
            }

            if ($now < $start) {
                $secondsLeft = $start - $now;
                if ($secondsLeft <= $earlyWindow && $start < $earlyJoinStart) {
                    $earlyJoinStart = $start;
                    $earlyJoin = $session;
                }
                if ($isToday && $start < $todayUpcomingStart) {
                    $todayUpcomingStart = $start;
                    $todayUpcoming = $session;
                }
                if ($start < $futureUpcomingStart) {
                    $futureUpcomingStart = $start;
                    $futureUpcoming = $session;
                }
            }
        }

        return $live
            ?? $earlyJoin
            ?? $todayUpcoming
            ?? $todayEnded
            ?? $futureUpcoming
            ?? $latestEnded
            ?? $firstUnscheduled;
    }

    /**
     * @param  array<string, mixed>  $session
     * @return array{start: int|null, end: int|null}
     */
    private function sessionTimestamps(array $session): array
    {
        $date = substr(trim((string) ($session['session_date'] ?? '')), 0, 10);
        $startRaw = trim((string) ($session['start_time'] ?? ''));

        if ($date === '' || $startRaw === '') {
            return ['start' => null, 'end' => null];
        }

        $startClock = $this->normalizeClock($startRaw);
        $start = strtotime($date.' '.$startClock);

        if ($start === false) {
            return ['start' => null, 'end' => null];
        }

        $defaultEnd = $start + (CourseSession::DEFAULT_DURATION_HOURS * 3600);
        $endRaw = trim((string) ($session['end_time'] ?? ''));
        $end = $endRaw !== '' ? (strtotime($date.' '.$this->normalizeClock($endRaw)) ?: $defaultEnd) : $defaultEnd;

        if ($end <= $start) {
            $end = $defaultEnd;
        }

        return ['start' => $start, 'end' => $end];
    }

    private function normalizeClock(string $time): string
    {
        $time = trim($time);

        if (preg_match('/^\d{2}:\d{2}$/', $time) === 1) {
            return $time.':00';
        }

        return substr($time, 0, 8);
    }

    /**
     * @param  array<string, mixed>  $session
     * @param  array{start: int|null, end: int|null}  $timestamps
     * @return array{status: string, label: string, canJoin: bool}
     */
    private function resolveOverviewState(array $session, array $timestamps, bool $hasSchedule, int $now): array
    {
        $status = (string) ($session['status'] ?? '');
        $phase = (string) ($session['phase'] ?? 'upcoming');
        $publicCode = trim((string) ($session['public_code'] ?? ''));
        $startTs = $timestamps['start'];
        $endTs = $timestamps['end'];

        if ($status === 'completed' || $phase === 'ended' || ($hasSchedule && $endTs !== null && $now > $endTs)) {
            return [
                'status' => 'ended',
                'label' => 'Đã kết thúc',
                'canJoin' => false,
            ];
        }

        if ($hasSchedule && $startTs !== null && $endTs !== null && $now >= $startTs && $now <= $endTs) {
            return [
                'status' => 'live',
                'label' => 'Đang live',
                'canJoin' => $publicCode !== '',
            ];
        }

        if ($hasSchedule && $startTs !== null && $now < $startTs) {
            $secondsUntilStart = $startTs - $now;

            return [
                'status' => 'countdown',
                'label' => $this->formatCountdownLabel($secondsUntilStart),
                'canJoin' => $publicCode !== '' && $secondsUntilStart <= (self::JOIN_BEFORE_START_MINUTES * 60),
            ];
        }

        return [
            'status' => 'countdown',
            'label' => 'Chưa lên lịch',
            'canJoin' => false,
        ];
    }

    private function formatCountdownLabel(int $secondsUntilStart): string
    {
        if ($secondsUntilStart <= 0) {
            return 'Còn 1p';
        }

        if ($secondsUntilStart < 3600) {
            $mins = max(1, (int) ceil($secondsUntilStart / 60));

            return "Còn {$mins}p";
        }

        if ($secondsUntilStart < 86400) {
            $hours = intdiv($secondsUntilStart, 3600);
            $remMins = intdiv($secondsUntilStart % 3600, 60);

            return $remMins > 0 ? "Còn {$hours}h {$remMins}p" : "Còn {$hours}h";
        }

        $days = intdiv($secondsUntilStart, 86400);

        return "Còn {$days} ngày";
    }

    /**
     * Split "Buổi 49: Bài 7: ..." into ["prefix" => "Buổi 49", "topic" => "Bài 7: ..."].
     *
     * @return array{prefix: string, topic: string}
     */
    private function splitSessionTitle(string $title): array
    {
        $trimmed = trim($title);

        if (preg_match('/^(Buổi\s+\d+)\s*(?:[:\-·–]+\s*|\s+)(.+)$/iu', $trimmed, $matches) === 1) {
            return [
                'prefix' => trim($matches[1]),
                'topic' => trim($matches[2]),
            ];
        }

        return [
            'prefix' => $trimmed,
            'topic' => '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyNextSchedule(?int $nowTs = null): array
    {
        return [
            'hasSession' => false,
            'session' => null,
            'sessionUrl' => null,
            'preStudyUrl' => null,
            'sessionTitle' => '',
            'sessionPrefix' => '',
            'sessionTopic' => '',
            'title' => '',
            'scheduleWhen' => '',
            'timeLabel' => '',
            'preSessionPreview' => '',
            'hasPreStudy' => false,
            'preSessionHtml' => '',
            'levelTitle' => '',
            'levelId' => 0,
            'levelUrl' => null,
            'countdownLabel' => '',
            'durationLabel' => '',
            'opensAtLabel' => '',
            'hasSchedule' => false,
            'phase' => '',
            'overviewStatus' => '',
            'overviewStatusLabel' => '',
            'canJoinClass' => false,
            'startTs' => null,
            'endTs' => null,
            'serverNowTs' => $nowTs ?? time(),
            'publicCode' => '',
            'url' => route('overview'),
            'isJoinable' => false,
            'label' => '',
            'detail' => '',
        ];
    }
}
