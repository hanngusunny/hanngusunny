<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class CourseAssessmentSubmission extends Model
{
    private static ?bool $hasAttemptsCountColumn = null;

    private static ?bool $hasGeneralCommentCol = null;

    public static function hasGeneralCommentColumn(): bool
    {
        if (self::$hasGeneralCommentCol === null) {
            self::$hasGeneralCommentCol = Schema::hasTable('course_assessment_submissions')
                && Schema::hasColumn('course_assessment_submissions', 'general_comment');
        }

        return self::$hasGeneralCommentCol;
    }
    protected $fillable = [
        'course_assessment_id',
        'user_id',
        'status',
        'attempts_count',
        'submitted_at',
        'graded_at',
        'graded_by',
        'general_comment',
    ];

    protected $casts = [
        'attempts_count' => 'integer',
        'submitted_at' => 'datetime',
        'graded_at' => 'datetime',
    ];

    public static function hasAttemptsCountColumn(): bool
    {
        if (self::$hasAttemptsCountColumn === null) {
            self::$hasAttemptsCountColumn = Schema::hasColumn('course_assessment_submissions', 'attempts_count');
        }

        return self::$hasAttemptsCountColumn;
    }

    public static function attemptsUsed(int $assessmentId, int $userId): int
    {
        $row = self::getForStudent($assessmentId, $userId);

        if ($row === null) {
            return CourseAssessmentAnswer::hasSubmitted($assessmentId, $userId) ? 1 : 0;
        }

        if (self::hasAttemptsCountColumn()) {
            return max(1, (int) ($row->attempts_count ?? 1));
        }

        return 1;
    }

    public static function canRetakeByMaxAttempts(int $assessmentId, int $userId, ?CourseAssessment $assessment = null): bool
    {
        if ($assessmentId <= 0 || $userId <= 0) {
            return false;
        }

        $assessment ??= CourseAssessment::query()->find($assessmentId);

        if ($assessment === null || ! $assessment->isScheduleOpen()) {
            return false;
        }

        $maxAttempts = (int) ($assessment->max_attempts ?? 1);

        if ($maxAttempts === 1) {
            return false;
        }

        if ($maxAttempts <= 0) {
            return true;
        }

        return self::attemptsUsed($assessmentId, $userId) < $maxAttempts;
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(CourseAssessment::class, 'course_assessment_id');
    }

    public static function getForStudent(int $assessmentId, int $userId): ?self
    {
        if ($assessmentId <= 0 || $userId <= 0) {
            return null;
        }

        return static::query()
            ->where('course_assessment_id', $assessmentId)
            ->where('user_id', $userId)
            ->first();
    }

    public static function isGraded(int $assessmentId, int $userId): bool
    {
        $row = self::getForStudent($assessmentId, $userId);

        return $row !== null && $row->status === 'graded';
    }

    public static function markSubmitted(int $assessmentId, int $userId, bool $incrementAttempt = false): void
    {
        if ($assessmentId <= 0 || $userId <= 0) {
            return;
        }

        if (! CourseAssessmentAnswer::hasSubmitted($assessmentId, $userId)) {
            self::clearForStudent($assessmentId, $userId);

            return;
        }

        $row = self::getForStudent($assessmentId, $userId);
        $now = now();
        $hasAttemptsCol = self::hasAttemptsCountColumn();

        if ($row !== null) {
            $payload = [
                'status' => 'submitted',
                'submitted_at' => $now,
                'graded_at' => null,
                'graded_by' => null,
            ];

            if (self::hasGeneralCommentColumn()) {
                $payload['general_comment'] = null;
            }

            if ($hasAttemptsCol && $incrementAttempt) {
                $payload['attempts_count'] = max(1, (int) ($row->attempts_count ?? 1)) + 1;
            }
            $row->fill($payload)->save();

            return;
        }

        $createPayload = [
            'course_assessment_id' => $assessmentId,
            'user_id' => $userId,
            'status' => 'submitted',
            'submitted_at' => $now,
        ];

        if ($hasAttemptsCol) {
            $createPayload['attempts_count'] = 1;
        }

        static::query()->create($createPayload);
    }

    public static function clearForStudent(int $assessmentId, int $userId): void
    {
        if ($assessmentId <= 0 || $userId <= 0) {
            return;
        }

        static::query()
            ->where('course_assessment_id', $assessmentId)
            ->where('user_id', $userId)
            ->delete();
    }

    /**
     * @return array<int, self>
     */
    public static function mapForAssessment(int $assessmentId): array
    {
        if ($assessmentId <= 0) {
            return [];
        }

        $map = [];

        foreach (static::query()->where('course_assessment_id', $assessmentId)->get() as $row) {
            $map[(int) $row->user_id] = $row;
        }

        return $map;
    }

    /**
     * @param  array<int, array<string, mixed>>  $summaries
     * @return array<int, array<string, mixed>>
     */
    public static function mergeIntoSummaries(int $assessmentId, array $summaries): array
    {
        $statusMap = self::mapForAssessment($assessmentId);

        foreach ($summaries as $userId => &$summary) {
            $submission = $statusMap[$userId] ?? null;
            $summary['grading_status'] = (string) ($submission?->status ?? 'submitted');
            $summary['is_graded'] = $submission !== null && $submission->status === 'graded';
            $summary['graded_at'] = $submission?->graded_at;
        }
        unset($summary);

        return $summaries;
    }

    public static function markGraded(int $assessmentId, int $userId, int $graderId, bool $incrementAttempt = false): void
    {
        if ($assessmentId <= 0 || $userId <= 0) {
            return;
        }

        if (! CourseAssessmentAnswer::hasSubmitted($assessmentId, $userId)) {
            self::clearForStudent($assessmentId, $userId);

            return;
        }

        $now = now();
        $row = self::getForStudent($assessmentId, $userId);
        $hasAttemptsCol = self::hasAttemptsCountColumn();

        if ($row === null) {
            $createPayload = [
                'course_assessment_id' => $assessmentId,
                'user_id' => $userId,
                'status' => 'graded',
                'submitted_at' => $now,
                'graded_at' => $now,
                'graded_by' => $graderId > 0 ? $graderId : null,
            ];

            if ($hasAttemptsCol) {
                $createPayload['attempts_count'] = 1;
            }

            static::query()->create($createPayload);
        } else {
            $payload = [
                'status' => 'graded',
                'graded_at' => $now,
                'graded_by' => $graderId > 0 ? $graderId : null,
            ];

            if ($incrementAttempt) {
                $payload['submitted_at'] = $now;
                if (self::hasGeneralCommentColumn()) {
                    $payload['general_comment'] = null;
                }
                if ($hasAttemptsCol) {
                    $payload['attempts_count'] = max(1, (int) ($row->attempts_count ?? 1)) + 1;
                }
            }

            $row->fill($payload)->save();
        }

        app(\App\Services\AssessmentDraftService::class)->clear($assessmentId, $userId);
    }

    public static function reconcileForCourse(int $courseId): void
    {
        if ($courseId <= 0) {
            return;
        }

        $ids = CourseAssessment::query()->where('course_id', $courseId)->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        $answered = CourseAssessmentAnswer::query()
            ->whereIn('course_assessment_id', $ids)
            ->select('course_assessment_id', 'user_id')
            ->distinct()
            ->get();

        if ($answered->isEmpty()) {
            return;
        }

        $existing = static::query()
            ->whereIn('course_assessment_id', $ids)
            ->get(['course_assessment_id', 'user_id'])
            ->mapWithKeys(fn ($row) => [$row->course_assessment_id.':'.$row->user_id => true]);

        foreach ($answered as $row) {
            if (! isset($existing[$row->course_assessment_id.':'.$row->user_id])) {
                self::markSubmitted((int) $row->course_assessment_id, (int) $row->user_id);
            }
        }
    }
}
