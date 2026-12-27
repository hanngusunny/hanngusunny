<?php

namespace App\Services;

use App\Models\CourseAssessment;
use App\Models\CourseAssessmentAttempt;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Session;

class AssessmentAttemptService
{
    public const SUBMIT_GRACE_SECONDS = 30;

    public function getDurationMinutes(array $assessment): int
    {
        return max(0, min(600, (int) ($assessment['duration_minutes'] ?? 0)));
    }

    public function hasTimeLimit(array $assessment): bool
    {
        return $this->getDurationMinutes($assessment) > 0;
    }

    public function isQuizStarted(int $assessmentId, int $userId, bool $hasTimeLimit): bool
    {
        if ($assessmentId <= 0 || $userId <= 0) {
            return false;
        }

        if (CourseAssessmentAttempt::findActive($assessmentId, $userId) !== null) {
            return true;
        }

        if ($hasTimeLimit) {
            return false;
        }

        return (bool) Session::get($this->startedKey($assessmentId, $userId));
    }

    public function startQuiz(int $assessmentId, int $userId, array $assessment, bool $resetExisting = false): bool
    {
        if ($assessmentId <= 0 || $userId <= 0) {
            return false;
        }

        if ($resetExisting) {
            $this->resetAttempt($assessmentId, $userId);
            Session::forget($this->startedKey($assessmentId, $userId));
        }

        $durationMinutes = $this->getDurationMinutes($assessment);

        if ($durationMinutes > 0) {
            return $this->ensureActiveAttempt($assessmentId, $userId, $durationMinutes) !== null;
        }

        Session::put($this->startedKey($assessmentId, $userId), (string) time());
        $this->ensureOpenAttempt($assessmentId, $userId);

        return true;
    }

    public function ensureActiveAttempt(int $assessmentId, int $userId, int $durationMinutes): ?CourseAssessmentAttempt
    {
        if ($assessmentId <= 0 || $userId <= 0 || $durationMinutes <= 0) {
            return null;
        }

        $existing = CourseAssessmentAttempt::findActive($assessmentId, $userId);

        if ($existing !== null) {
            return $existing;
        }

        $startedAt = now();
        $expiresAt = $startedAt->copy()->addMinutes($durationMinutes);

        $model = CourseAssessment::query()->with('slots')->find($assessmentId);

        if ($model !== null && $model->isScheduled()) {
            $window = $model->window();
            $windowEnd = (int) ($window['end'] ?? 0);

            if ($windowEnd > $startedAt->getTimestamp() && $windowEnd < $expiresAt->getTimestamp()) {
                $expiresAt = Carbon::createFromTimestamp($windowEnd);
            }
        }

        return CourseAssessmentAttempt::query()->create([
            'course_assessment_id' => $assessmentId,
            'user_id' => $userId,
            'started_at' => $startedAt,
            'expires_at' => $expiresAt,
        ]);
    }

    public function ensureOpenAttempt(int $assessmentId, int $userId): void
    {
        if ($assessmentId <= 0 || $userId <= 0 || CourseAssessmentAttempt::findActive($assessmentId, $userId) !== null) {
            return;
        }

        CourseAssessmentAttempt::query()->create([
            'course_assessment_id' => $assessmentId,
            'user_id' => $userId,
            'started_at' => now(),
            'expires_at' => '2099-12-31 23:59:59',
        ]);
    }

    public function getExpiresTimestamp(CourseAssessmentAttempt $attempt): int
    {
        return $attempt->expires_at?->getTimestamp() ?: time();
    }

    public function getRemainingSeconds(CourseAssessmentAttempt $attempt): int
    {
        return max(0, $this->getExpiresTimestamp($attempt) - time());
    }

    public function isExpired(CourseAssessmentAttempt $attempt, bool $allowGrace = false): bool
    {
        $grace = $allowGrace ? self::SUBMIT_GRACE_SECONDS : 0;

        return time() > ($this->getExpiresTimestamp($attempt) + $grace);
    }

    public function resetAttempt(int $assessmentId, int $userId): void
    {
        CourseAssessmentAttempt::deleteActive($assessmentId, $userId);
    }

    public function clearQuizStarted(int $assessmentId, int $userId): void
    {
        Session::forget($this->startedKey($assessmentId, $userId));
        $this->resetAttempt($assessmentId, $userId);
    }

    public function shouldTreatAsTimedOut(array $assessment, bool $timedOut): bool
    {
        // Tuyệt đối không coi là hết giờ / tự nộp nếu học viên chưa từng bắt đầu phiên thi.
        if (empty($assessment['quiz_started'])) {
            return false;
        }

        if (! empty($assessment['is_expired'])) {
            return true;
        }

        return $timedOut;
    }

    public function isSubmitWindowClosed(array $assessment, bool $timedOut): bool
    {
        if (! empty($assessment['is_takeable'])) {
            return false;
        }

        return ! $this->shouldTreatAsTimedOut($assessment, $timedOut);
    }

    /**
     * @param  array<string, mixed>  $assessment
     * @return array<string, mixed>
     */
    public function enrichAssessmentTimer(
        array $assessment,
        int $userId,
        bool $hasSubmitted,
        bool $allowRetake,
        bool $canRetakeByLimit = false
    ): array {
        $durationMinutes = $this->getDurationMinutes($assessment);
        $assessmentId = (int) ($assessment['id'] ?? 0);
        $hasTimeLimit = $durationMinutes > 0;

        $assessment['duration_minutes'] = $hasTimeLimit ? $durationMinutes : null;
        $assessment['has_time_limit'] = $hasTimeLimit;
        $assessment['expires_ts'] = 0;
        $assessment['remaining_seconds'] = 0;
        $assessment['is_expired'] = false;
        $assessment['timer_label'] = $hasTimeLimit ? ($durationMinutes.' phút') : '';
        $assessment['quiz_started'] = $this->isQuizStarted($assessmentId, $userId, $hasTimeLimit);

        if ($hasSubmitted && ! $allowRetake && ! $canRetakeByLimit) {
            $assessment['is_takeable'] = false;

            return $assessment;
        }

        if (! $assessment['quiz_started']) {
            if ($hasSubmitted && $canRetakeByLimit && ! $allowRetake) {
                $assessment['is_takeable'] = false;
            }

            return $assessment;
        }

        $model = CourseAssessment::query()->with('slots')->find($assessmentId);
        $scheduleOpen = $model?->isScheduleOpen() ?? false;

        if (! $hasTimeLimit) {
            $assessment['offline_attempt_key'] = (string) (Session::get($this->startedKey($assessmentId, $userId)) ?: '');
            if (! $scheduleOpen) {
                $assessment['is_expired'] = true;
                $assessment['is_takeable'] = false;
            }

            return $assessment;
        }

        $attempt = CourseAssessmentAttempt::findActive($assessmentId, $userId);

        if ($attempt === null) {
            $assessment['quiz_started'] = false;

            return $assessment;
        }

        $effectiveExpiresTs = $this->getExpiresTimestamp($attempt);

        if ($model !== null && $model->isScheduled()) {
            $windowEnd = (int) ($model->window()['end'] ?? 0);
            if ($windowEnd > 0 && $windowEnd < $effectiveExpiresTs) {
                $effectiveExpiresTs = $windowEnd;
            }
        }

        $remainingSeconds = $scheduleOpen ? max(0, $effectiveExpiresTs - time()) : 0;
        $isExpired = ! $scheduleOpen || time() > $effectiveExpiresTs;

        $assessment['expires_ts'] = $effectiveExpiresTs;
        $assessment['remaining_seconds'] = $remainingSeconds;
        $assessment['is_expired'] = $isExpired;
        $assessment['is_takeable'] = ! $isExpired && $scheduleOpen;
        $assessment['offline_attempt_key'] = (string) (int) $effectiveExpiresTs;

        return $assessment;
    }

    /**
     * @param  array<string, mixed>  $assessment
     */
    public function validateSubmit(
        int $assessmentId,
        int $userId,
        array $assessment,
        bool $timedOut = false,
        bool $fullscreenViolated = false
    ): ?string {
        $hasTimeLimit = $this->hasTimeLimit($assessment);

        if (! $this->isQuizStarted($assessmentId, $userId, $hasTimeLimit)) {
            return 'Bạn chưa bắt đầu làm bài. Vui lòng bấm «Bắt đầu làm bài» trước.';
        }

        return $this->validateSubmitTiming($assessmentId, $userId, $assessment, $timedOut, $fullscreenViolated);
    }

    public function validateSubmitTiming(
        int $assessmentId,
        int $userId,
        array $assessment,
        bool $timedOut = false,
        bool $fullscreenViolated = false
    ): ?string {
        $model = CourseAssessment::query()->with('slots')->find($assessmentId);
        $scheduleOpen = $model?->isScheduleOpen() ?? false;
        $attempt = CourseAssessmentAttempt::findActive($assessmentId, $userId);

        if ($this->hasTimeLimit($assessment)) {
            if ($attempt === null) {
                return 'Không tìm thấy phiên làm bài. Vui lòng tải lại trang và bấm «Bắt đầu làm bài».';
            }

            if ($fullscreenViolated || $timedOut) {
                return null;
            }

            if (! $scheduleOpen) {
                return 'Đã hết thời gian làm bài theo lịch khóa học. Không thể nộp bài.';
            }

            if ($this->isExpired($attempt, false)) {
                return 'Đã hết thời gian làm bài. Hệ thống không nhận bài nộp muộn.';
            }

            return null;
        }

        // Bài không giới hạn thời gian: nếu có phiên đang mở (attempt tồn tại), cho phép tự nộp khi hết khung lịch hoặc vi phạm toàn màn hình.
        if (! $scheduleOpen) {
            if (($timedOut || $fullscreenViolated) && $attempt !== null) {
                return null;
            }

            return 'Đã hết thời gian làm bài theo lịch khóa học. Không thể nộp bài.';
        }

        return null;
    }

    public function clearAfterSubmit(int $assessmentId, int $userId): void
    {
        $this->clearQuizStarted($assessmentId, $userId);
    }

    private function startedKey(int $assessmentId, int $userId): string
    {
        return 'assessment_quiz_started_'.$assessmentId.'_'.$userId;
    }
}
