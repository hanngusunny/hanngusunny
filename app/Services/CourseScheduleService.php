<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseSession;
use DateTimeImmutable;
use Throwable;

class CourseScheduleService
{
    /** @var array<int, string> 1=T2 .. 7=CN */
    public const WEEKDAY_OPTIONS = [
        1 => 'T2',
        2 => 'T3',
        3 => 'T4',
        4 => 'T5',
        5 => 'T6',
        6 => 'T7',
        7 => 'CN',
    ];

    public function __construct(private OnlineRoomService $rooms)
    {
    }

    /**
     * @return array<int, string>
     */
    public function weekdayOptions(): array
    {
        return self::WEEKDAY_OPTIONS;
    }

    /**
     * @param  list<mixed>  $raw
     * @return list<int> PHP date('w'): 0=CN, 1=T2, …, 6=T7
     */
    public function normalizeWeekdays(array $raw): array
    {
        $days = [];

        foreach ($raw as $value) {
            $key = (int) $value;
            if ($key >= 1 && $key <= 7) {
                $days[] = $key === 7 ? 0 : $key;
            }
        }

        $days = array_values(array_unique($days));
        sort($days);

        return $days;
    }

    /**
     * @param  list<int>  $phpWeekdays
     */
    public function encodeWeekdays(array $phpWeekdays): ?string
    {
        $phpWeekdays = $this->normalizeWeekdaysFromPhp($phpWeekdays);

        return $phpWeekdays === [] ? null : json_encode($phpWeekdays, JSON_THROW_ON_ERROR);
    }

    /**
     * @return list<int>
     */
    public function decodeWeekdays(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $this->normalizeWeekdaysFromPhp($decoded) : [];
    }

    /**
     * @return list<int> UI keys 1..7
     */
    public function decodeWeekdaysForForm(?string $raw): array
    {
        $keys = [];
        foreach ($this->decodeWeekdays($raw) as $phpDay) {
            $keys[] = $phpDay === 0 ? 7 : $phpDay;
        }
        sort($keys);

        return $keys;
    }

    /**
     * @param  list<mixed>|null  $posted
     * @return list<int>
     */
    public function parseWeekdaysFromPost(?array $posted): array
    {
        return is_array($posted) ? $this->normalizeWeekdays($posted) : [];
    }

    public function normalizeTime(?string $time): ?string
    {
        $time = trim((string) $time);
        if ($time === '') {
            return null;
        }
        if (preg_match('/^\d{2}:\d{2}$/', $time) === 1) {
            return $time.':00';
        }
        if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $time) === 1) {
            return $time;
        }

        return null;
    }

    public function formatTimeForInput(?string $time): string
    {
        $time = trim((string) $time);

        return $time === '' ? '' : (strlen($time) >= 5 ? substr($time, 0, 5) : $time);
    }

    /**
     * @param  list<int>  $weekdays
     * @return list<string>
     */
    public function buildSessionDates(string $startDate, array $weekdays, int $sessionCount): array
    {
        if ($sessionCount <= 0 || $weekdays === [] || $startDate === '') {
            return [];
        }

        $weekdays = $this->normalizeWeekdaysFromPhp($weekdays);

        try {
            $cursor = new DateTimeImmutable($startDate);
        } catch (Throwable) {
            return [];
        }

        $dates = [];
        for ($i = 0; $i < $sessionCount; $i++) {
            $guard = 0;
            while (! in_array((int) $cursor->format('w'), $weekdays, true)) {
                $cursor = $cursor->modify('+1 day');
                $guard++;
                if ($guard > 400) {
                    break 2;
                }
            }
            $dates[] = $cursor->format('Y-m-d');
            $cursor = $cursor->modify('+1 day');
        }

        return $dates;
    }

    /**
     * @param  list<int>  $weekdays
     */
    public function canAutoApply(?string $startDate, array $weekdays, ?string $startTime): bool
    {
        return trim((string) $startDate) !== ''
            && $weekdays !== []
            && $this->normalizeTime($startTime) !== null;
    }

    /**
     * @param  list<int>  $weekdays
     */
    public function applyToCourseSessions(
        Course $course,
        string $startDate,
        array $weekdays,
        string $startTime,
        ?string $endTime = null
    ): int {
        $startTime = $this->normalizeTime($startTime);
        $endTime = $this->normalizeTime($endTime);

        if ($startTime === null || ! $this->canAutoApply($startDate, $weekdays, $startTime)) {
            return 0;
        }

        $sessions = $course->sessions()->get()->values();
        if ($sessions->isEmpty()) {
            return 0;
        }

        $dates = $this->buildSessionDates($startDate, $weekdays, $sessions->count());
        $updated = 0;

        foreach ($sessions as $index => $session) {
            $date = $dates[$index] ?? null;
            if ($date === null) {
                continue;
            }
            $session->update([
                'session_date' => $date,
                'start_time' => $startTime,
                'end_time' => $endTime,
            ]);
            $updated++;
        }

        $this->rooms->syncSchedule($course->fresh(['sessions']) ?? $course);

        return $updated;
    }

    public function formatVietnameseWeekday(string $ymd): string
    {
        $ts = strtotime($ymd);
        if ($ts === false) {
            return '';
        }
        $names = ['Chủ nhật', 'Thứ 2', 'Thứ 3', 'Thứ 4', 'Thứ 5', 'Thứ 6', 'Thứ 7'];

        return $names[(int) date('w', $ts)] ?? '';
    }

    public function formatVietnameseDateLabel(string $ymd, bool $withYear = true): string
    {
        $ts = strtotime($ymd);
        if ($ts === false) {
            return $ymd;
        }
        $wd = $this->formatVietnameseWeekday($ymd);
        $d = date($withYear ? 'd/m/Y' : 'd/m', $ts);

        return $wd !== '' ? "{$wd}, {$d}" : $d;
    }

    /**
     * @return array{course_code: string, course_title: string, teacher_name: string, start_time: string, end_time: string, message: string}|null
     */
    public function findTeacherConflict(Course $course, string $date, string $start, string $end): ?array
    {
        $startNorm = $this->normalizeTime($start);
        $endNorm = $this->normalizeTime($end);
        if ($date === '' || $startNorm === null || $endNorm === null) {
            return null;
        }
        $teacherId = (int) ($course->teacher_id ?? 0);
        if ($teacherId <= 0) {
            return null;
        }

        $conflict = CourseSession::query()
            ->with('course.teacher')
            ->whereDate('session_date', $date)
            ->where('status', '!=', 'cancelled')
            ->where('start_time', '<', $endNorm)
            ->where('end_time', '>', $startNorm)
            ->where('course_id', '!=', $course->id)
            ->whereHas('course', static function ($query) use ($teacherId): void {
                $query->where('teacher_id', $teacherId)
                    ->where('status', Course::STATUS_ACTIVE)
                    ->where('is_hidden', false);
            })
            ->first();

        if (! $conflict || ! $conflict->course) {
            return null;
        }

        $otherCourse = $conflict->course;
        $teacherName = $otherCourse->teacher?->name ?: ($course->teacher?->name ?: 'Giáo viên');
        $code = $otherCourse->publicCode();
        $cStart = $conflict->timeForInput($conflict->start_time);
        $cEnd = $conflict->timeForInput($conflict->end_time);

        return [
            'course_code' => $code,
            'course_title' => (string) $otherCourse->title,
            'teacher_name' => (string) $teacherName,
            'start_time' => $cStart,
            'end_time' => $cEnd,
            'message' => "{$teacherName} đã có lớp {$code} lúc {$cStart} – {$cEnd} ngày này. Chọn ngày hoặc giờ khác.",
        ];
    }

    /**
     * @return array{
     *   ok: bool,
     *   error?: string,
     *   notice?: string,
     *   non_study_day?: bool,
     *   from_session_no: int,
     *   updated: int,
     *   weekday_labels?: string,
     *   time_range?: string,
     *   changes?: list<array{id: int, session_no: int, title: string, old_date: string, date: string, old_short_label: string, new_full_label: string, old_ddmm: string, new_ddmm: string}>
     * }
     */
    public function previewShiftSessionsFrom(Course $course, int $fromSessionId, string $newAnchorDate): array
    {
        $newAnchorDate = trim($newAnchorDate);
        if ($newAnchorDate === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $newAnchorDate) !== 1) {
            return ['ok' => false, 'updated' => 0, 'from_session_no' => 0, 'error' => 'Ngày lùi không hợp lệ.'];
        }

        try {
            $pickedObj = new DateTimeImmutable($newAnchorDate);
        } catch (Throwable) {
            return ['ok' => false, 'updated' => 0, 'from_session_no' => 0, 'error' => 'Ngày lùi không hợp lệ.'];
        }

        $sessions = $course->sessions()->get()->values();
        if ($sessions->isEmpty()) {
            return ['ok' => false, 'updated' => 0, 'from_session_no' => 0, 'error' => 'Khóa học chưa có buổi học.'];
        }

        $fromIndex = $sessions->search(fn (CourseSession $row) => (int) $row->id === $fromSessionId);
        if ($fromIndex === false) {
            return ['ok' => false, 'updated' => 0, 'from_session_no' => 0, 'error' => 'Không tìm thấy buổi học được chọn.'];
        }

        /** @var CourseSession $targetSession */
        $targetSession = $sessions[$fromIndex];
        $fromNo = $fromIndex + 1;

        if ($targetSession->livePhase() === 'ended') {
            return [
                'ok' => false,
                'updated' => 0,
                'from_session_no' => $fromNo,
                'error' => "Buổi {$fromNo} đã học · không thể lùi lịch.",
            ];
        }

        if ($fromIndex > 0) {
            /** @var CourseSession $prevSession */
            $prevSession = $sessions[$fromIndex - 1];
            $prevDate = $prevSession->dateForInput();
            if ($prevDate !== '' && $newAnchorDate <= $prevDate) {
                $prevNo = $fromIndex;
                $prevLabel = $this->formatVietnameseDateLabel($prevDate, true);

                return [
                    'ok' => false,
                    'updated' => 0,
                    'from_session_no' => $fromNo,
                    'error' => "Ngày mới phải sau Buổi {$prevNo} ({$prevLabel}) · buổi đã học không thể dời.",
                ];
            }
        }

        $weekdays = $this->resolveWeekdaysForCourse($course, $sessions->all());
        if ($weekdays === []) {
            return [
                'ok' => false,
                'updated' => 0,
                'from_session_no' => $fromNo,
                'error' => 'Khóa chưa có lịch học trong tuần. Hãy cấu hình tại phần Lịch học mặc định ở tab Thông tin chung.',
            ];
        }

        $remaining = $sessions->count() - $fromIndex;
        $dates = $this->buildSessionDates($newAnchorDate, $weekdays, $remaining);
        if ($dates === [] || count($dates) < $remaining) {
            return [
                'ok' => false,
                'updated' => 0,
                'from_session_no' => $fromNo,
                'error' => 'Không thể xếp lịch với ngày và các ngày học trong tuần đã chọn.',
            ];
        }

        $changes = [];
        for ($offset = 0; $offset < $remaining; $offset++) {
            /** @var CourseSession $session */
            $session = $sessions[$fromIndex + $offset];
            $newDate = $dates[$offset];
            $oldDate = $session->dateForInput();
            $sStart = $session->timeForInput($session->start_time) ?: $this->formatTimeForInput($course->default_start_time);
            $sEnd = $session->timeForInput($session->end_time) ?: $this->formatTimeForInput($course->default_end_time);

            if ($sStart !== '' && $sEnd !== '') {
                $conflict = $this->findTeacherConflict($course, $newDate, $sStart, $sEnd);
                if ($conflict !== null) {
                    $sNo = $fromIndex + $offset + 1;
                    $dLabel = $this->formatVietnameseDateLabel($newDate, true);

                    return [
                        'ok' => false,
                        'updated' => 0,
                        'from_session_no' => $fromNo,
                        'error' => "Buổi {$sNo} ({$dLabel}): ".$conflict['message'],
                    ];
                }
            }

            $changes[] = [
                'id' => (int) $session->id,
                'session_no' => $fromIndex + $offset + 1,
                'title' => (string) $session->title,
                'old_date' => $oldDate,
                'date' => $newDate,
                'old_short_label' => $oldDate !== '' ? $this->formatVietnameseDateLabel($oldDate, false) : 'Chưa xếp',
                'new_full_label' => $this->formatVietnameseDateLabel($newDate, true),
                'old_ddmm' => $oldDate !== '' ? date('d/m', strtotime($oldDate)) : '—',
                'new_ddmm' => date('d/m', strtotime($newDate)),
            ];
        }

        $weekdayLabels = $this->formatWeekdayLabels($weekdays);
        $nonStudyDay = $dates[0] !== $newAnchorDate;
        $previewPairs = array_map(
            static fn (array $c): string => 'Buổi '.$c['session_no'].' '.$c['old_ddmm'].' → '.$c['new_ddmm'],
            array_slice($changes, 0, 4)
        );
        if (count($changes) > 4) {
            $previewPairs[] = '…';
        }

        if ($nonStudyDay) {
            $pickedDdMm = $pickedObj->format('d/m');
            $pickedWd = $this->formatVietnameseWeekday($newAnchorDate);
            $firstFull = $this->formatVietnameseDateLabel($dates[0], true);
            $tailPairs = array_map(
                static fn (array $c): string => 'Buổi '.$c['session_no'].' → '.$c['new_ddmm'],
                array_slice($changes, 1, 3)
            );
            $notice = "{$pickedDdMm} ({$pickedWd}) không phải ngày học · Buổi {$fromNo} tự chuyển sang ngày học gần nhất: {$firstFull}"
                .($tailPairs !== [] ? ' · '.implode(' · ', $tailPairs) : '').'.';
        } else {
            $notice = 'Xem trước: '.implode(' · ', $previewPairs).' · '.count($changes)." buổi dời theo lịch tuần {$weekdayLabels}.";
        }

        $tStart = $targetSession->timeForInput($targetSession->start_time) ?: $this->formatTimeForInput($course->default_start_time);
        $tEnd = $targetSession->timeForInput($targetSession->end_time) ?: $this->formatTimeForInput($course->default_end_time);
        $timeRange = ($tStart !== '' && $tEnd !== '') ? "{$tStart} – {$tEnd}" : $tStart;

        return [
            'ok' => true,
            'updated' => count($changes),
            'from_session_no' => $fromNo,
            'non_study_day' => $nonStudyDay,
            'notice' => $notice,
            'weekday_labels' => $weekdayLabels,
            'time_range' => $timeRange,
            'changes' => $changes,
        ];
    }

    /**
     * @return array{updated: int, from_session_no: int, error?: string, changes?: list<array<string, mixed>>}
     */
    public function shiftSessionsFrom(Course $course, int $fromSessionId, string $newAnchorDate): array
    {
        $preview = $this->previewShiftSessionsFrom($course, $fromSessionId, $newAnchorDate);
        if (! $preview['ok']) {
            return [
                'updated' => 0,
                'from_session_no' => $preview['from_session_no'] ?? 0,
                'error' => $preview['error'] ?? 'Không thể lùi lịch.',
            ];
        }

        $changes = $preview['changes'] ?? [];
        $updated = 0;
        foreach ($changes as $change) {
            CourseSession::query()->whereKey($change['id'])->update(['session_date' => $change['date']]);
            $updated++;
        }

        if (($preview['from_session_no'] ?? 0) === 1 && isset($changes[0]['date'])) {
            $course->update(['schedule_start_date' => $changes[0]['date']]);
        }

        $this->rooms->syncSchedule($course->fresh(['sessions']) ?? $course);

        return [
            'updated' => $updated,
            'from_session_no' => $preview['from_session_no'],
            'changes' => $changes,
        ];
    }

    /**
     * @param  list<CourseSession>  $sessions
     * @return list<int>
     */
    public function resolveWeekdaysForCourse(Course $course, array $sessions): array
    {
        $weekdays = $this->decodeWeekdays($course->weekly_schedule_days);
        if ($weekdays !== []) {
            return $weekdays;
        }

        $inferred = [];
        foreach ($sessions as $session) {
            $date = $session->dateForInput();
            if ($date === '') {
                continue;
            }
            $ts = strtotime($date);
            if ($ts !== false) {
                $inferred[] = (int) date('w', $ts);
            }
        }

        return $this->normalizeWeekdaysFromPhp(array_values(array_unique($inferred)));
    }

    /**
     * @param  list<int>  $phpWeekdays
     */
    public function formatWeekdayLabels(array $phpWeekdays): string
    {
        $labels = [];
        foreach ($this->normalizeWeekdaysFromPhp($phpWeekdays) as $day) {
            $key = $day === 0 ? 7 : $day;
            $labels[] = self::WEEKDAY_OPTIONS[$key] ?? (string) $day;
        }

        return implode(', ', $labels);
    }

    /**
     * @return array<string, mixed>
     */
    public function collectFields(array $input): array
    {
        $startDate = trim((string) ($input['schedule_start_date'] ?? ''));
        $weekdays = $this->parseWeekdaysFromPost(isset($input['weekly_days']) && is_array($input['weekly_days']) ? $input['weekly_days'] : null);

        return [
            'schedule_start_date' => $startDate !== '' ? $startDate : null,
            'default_start_time' => $this->normalizeTime((string) ($input['default_start_time'] ?? '')),
            'default_end_time' => $this->normalizeTime((string) ($input['default_end_time'] ?? '')),
            'weekly_schedule_days' => $this->encodeWeekdays($weekdays),
        ];
    }

    public function applyIfConfigured(Course $course, array $scheduleFields): int
    {
        $startDate = (string) ($scheduleFields['schedule_start_date'] ?? '');
        $startTime = (string) ($scheduleFields['default_start_time'] ?? '');
        $endTime = isset($scheduleFields['default_end_time']) ? (string) $scheduleFields['default_end_time'] : null;
        $weekdays = $this->decodeWeekdays($scheduleFields['weekly_schedule_days'] ?? null);

        if (! $this->canAutoApply($startDate, $weekdays, $startTime)) {
            return 0;
        }

        return $this->applyToCourseSessions(
            $course,
            $startDate,
            $weekdays,
            $startTime,
            $endTime !== '' ? $endTime : null
        );
    }

    public function applyUpcomingIfConfigured(Course $course, array $scheduleFields): int
    {
        $startDate = (string) ($scheduleFields['schedule_start_date'] ?? '');
        $startTime = $this->normalizeTime((string) ($scheduleFields['default_start_time'] ?? ''));
        $endTime = $this->normalizeTime(isset($scheduleFields['default_end_time']) ? (string) $scheduleFields['default_end_time'] : null);
        $weekdays = $this->decodeWeekdays($scheduleFields['weekly_schedule_days'] ?? null);

        if ($startTime === null || ! $this->canAutoApply($startDate, $weekdays, $startTime)) {
            return 0;
        }

        $sessions = $course->sessions()->get()->values();
        if ($sessions->isEmpty()) {
            return 0;
        }

        $endedSessions = $sessions->filter(static fn (CourseSession $s): bool => $s->livePhase() === 'ended');
        if ($endedSessions->isEmpty()) {
            return $this->applyToCourseSessions($course, $startDate, $weekdays, $startTime, $endTime);
        }

        $upcomingSessions = $sessions->filter(static fn (CourseSession $s): bool => $s->livePhase() !== 'ended')->values();
        if ($upcomingSessions->isEmpty()) {
            return 0;
        }

        $lastEndedDate = (string) ($endedSessions->max(static fn (CourseSession $s): string => $s->dateForInput()) ?? '');
        $firstUpcomingDate = (string) ($upcomingSessions->first()?->dateForInput() ?? '');
        $anchor = $firstUpcomingDate !== '' ? $firstUpcomingDate : $startDate;
        if ($lastEndedDate !== '' && $anchor <= $lastEndedDate) {
            $anchor = date('Y-m-d', strtotime($lastEndedDate.' +1 day'));
        }
        $today = now()->toDateString();
        if ($anchor < $today) {
            $anchor = $today;
        }

        $dates = $this->buildSessionDates($anchor, $weekdays, $upcomingSessions->count());
        $updated = 0;
        foreach ($upcomingSessions as $index => $session) {
            $date = $dates[$index] ?? null;
            if ($date === null) {
                continue;
            }
            $session->update([
                'session_date' => $date,
                'start_time' => $startTime,
                'end_time' => $endTime,
            ]);
            $updated++;
        }

        $this->rooms->syncSchedule($course->fresh(['sessions']) ?? $course);

        return $updated;
    }

    public function normalizeClock(?string $time): ?string
    {
        return $this->normalizeTime($time);
    }

    /**
     * @param  list<int>  $days
     * @return list<int>
     */
    private function normalizeWeekdaysFromPhp(array $days): array
    {
        $normalized = [];
        foreach ($days as $day) {
            $day = (int) $day;
            if ($day >= 0 && $day <= 6) {
                $normalized[] = $day;
            }
        }
        $normalized = array_values(array_unique($normalized));
        sort($normalized);

        return $normalized;
    }
}
