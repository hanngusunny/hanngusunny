<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class ZaloZnsLog extends Model
{
    public const STATUS_SENT = 'sent';
    public const STATUS_FAILED = 'failed';
    public const STATUS_SKIPPED = 'skipped';

    protected $fillable = [
        'course_id',
        'user_id',
        'teacher_id',
        'evaluation_id',
        'eval_period',
        'phone',
        'template_id',
        'status',
        'msg_id',
        'error_code',
        'error_message',
        'payload_json',
        'response_json',
        'sent_at',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
        'error_code' => 'integer',
    ];

    private static ?bool $tableReady = null;

    public static function tableReady(): bool
    {
        if (self::$tableReady === null) {
            self::$tableReady = Schema::hasTable('zalo_zns_logs');
        }

        return self::$tableReady;
    }

    public static function resetTableReadyCache(): void
    {
        self::$tableReady = null;
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(CourseMonthlyEvaluation::class, 'evaluation_id');
    }

    public static function latestForEvaluation(int $courseId, int $userId, string $evalPeriod): ?self
    {
        if (! self::tableReady()) {
            return null;
        }

        return static::query()
            ->where('course_id', $courseId)
            ->where('user_id', $userId)
            ->where('eval_period', $evalPeriod)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function toDrawerArray(): array
    {
        return [
            'id' => (int) $this->id,
            'status' => (string) $this->status,
            'phone' => (string) ($this->phone ?? ''),
            'msg_id' => (string) ($this->msg_id ?? ''),
            'error_code' => $this->error_code,
            'error_message' => (string) ($this->error_message ?? ''),
            'sent_at_label' => $this->sent_at ? $this->sent_at->format('H:i d/m/Y') : '',
            'updated_at_label' => $this->updated_at ? $this->updated_at->format('H:i d/m/Y') : '',
        ];
    }
}
