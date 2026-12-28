<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Course extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'title',
        'description',
        'teacher_id',
        'program_id',
        'schedule_start_date',
        'default_start_time',
        'default_end_time',
        'weekly_schedule_days',
        'online_room_id',
        'status',
        'is_hidden',
    ];

    protected $casts = [
        'schedule_start_date' => 'date',
        'is_hidden' => 'boolean',
    ];

    public function program(): BelongsTo
    {
        return $this->belongsTo(StudyProgram::class, 'program_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(OnlineRoom::class, 'online_room_id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(CourseSession::class, 'course_id')
            ->where('status', '!=', 'cancelled')
            ->inProgramOrder();
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(CourseAssessment::class, 'course_id')
            ->where('status', '!=', 'cancelled')
            ->orderBy('sort_order')
            ->orderBy('assessment_date')
            ->orderBy('id');
    }

    public function knowledgeReviews(): HasMany
    {
        return $this->hasMany(CourseKnowledgeReview::class, 'course_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(CourseMember::class, 'course_id');
    }

    public function activeMembers(): HasMany
    {
        return $this->hasMany(CourseMember::class, 'course_id')->where('status', CourseMember::STATUS_ACTIVE);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, self>
     */
    public static function activeForTeacher(int $teacherId)
    {
        if ($teacherId <= 0) {
            return static::query()->whereRaw('1 = 0')->get();
        }

        return static::query()
            ->where('teacher_id', $teacherId)
            ->where('status', self::STATUS_ACTIVE)
            ->where('is_hidden', false)
            ->orderBy('title')
            ->orderBy('id')
            ->get();
    }

    public static function findByOnlineRoomId(int $roomId): ?self
    {
        if ($roomId <= 0) {
            return null;
        }

        return static::query()->where('online_room_id', $roomId)->where('is_hidden', false)->first();
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function isHidden(): bool
    {
        return (bool) $this->is_hidden;
    }

    public function hasNoMembers(): bool
    {
        if (array_key_exists('active_members_count', $this->getAttributes())) {
            return (int) $this->getAttribute('active_members_count') === 0;
        }

        return ! $this->activeMembers()->exists();
    }

    public function canBeDeleted(): bool
    {
        return $this->isCancelled() || $this->hasNoMembers();
    }

    public function scopeWithoutMembers(Builder $query): Builder
    {
        return $query->whereDoesntHave('activeMembers');
    }

    public function publicCode(): string
    {
        $title = (string) ($this->title ?? '');
        if (preg_match('/\b([A-Z]{2,5}-\d{3,6})\b/u', $title, $matches) === 1) {
            return strtoupper($matches[1]);
        }

        return 'DH-'.str_pad((string) ((int) $this->id), 4, '0', STR_PAD_LEFT);
    }

    public function lifecyclePhase(): string
    {
        if ($this->isCancelled()) {
            return 'cancelled';
        }

        if ($this->isHidden()) {
            return 'hidden';
        }

        $today = now()->toDateString();
        $total = array_key_exists('sessions_count', $this->getAttributes())
            ? (int) $this->getAttribute('sessions_count')
            : ($this->relationLoaded('sessions') ? $this->sessions->count() : $this->sessions()->count());

        $ended = array_key_exists('ended_sessions_count', $this->getAttributes())
            ? (int) $this->getAttribute('ended_sessions_count')
            : null;

        $firstDate = array_key_exists('first_session_date', $this->getAttributes())
            ? (string) ($this->getAttribute('first_session_date') ?? '')
            : '';

        if ($ended === null) {
            if ($this->relationLoaded('sessions')) {
                $ended = $this->sessions->filter(static fn (CourseSession $s): bool => $s->livePhase() === 'ended')->count();
                $firstDate = (string) ($this->sessions->min(static fn (CourseSession $s): ?string => $s->dateForInput() ?: null) ?? '');
            } else {
                $ended = $this->sessions()
                    ->where(function (Builder $q) use ($today) {
                        $q->where('course_sessions.status', 'completed')
                            ->orWhereDate('course_sessions.session_date', '<', $today);
                    })
                    ->count();
            }
        }

        if ($total > 0 && $ended >= $total) {
            return 'ended';
        }

        $startDate = $this->schedule_start_date instanceof \DateTimeInterface
            ? $this->schedule_start_date->format('Y-m-d')
            : ($firstDate !== '' ? substr($firstDate, 0, 10) : '');

        if ($ended === 0 && ($startDate === '' || $startDate > $today)) {
            return 'upcoming';
        }

        return 'learning';
    }

    public function lifecycleLabel(): string
    {
        return match ($this->lifecyclePhase()) {
            'upcoming' => 'Sắp khai giảng',
            'ended' => 'Đã kết thúc',
            'hidden' => 'Đã ẩn',
            'cancelled' => 'Đã hủy',
            default => 'Đang học',
        };
    }

    public function lifecycleTone(): string
    {
        return match ($this->lifecyclePhase()) {
            'upcoming' => 'info',
            'ended', 'hidden' => 'neutral',
            'cancelled' => 'danger',
            default => 'success',
        };
    }

    public function statusLabel(): string
    {
        return $this->lifecycleLabel();
    }

    /**
     * @param  array{search?: string, status?: string, program_id?: int|string, visibility?: string}  $filters
     */
    public function scopeForAdmin(Builder $query, array $filters): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $status = trim((string) ($filters['status'] ?? ''));
        $programId = (int) ($filters['program_id'] ?? 0);
        $visibility = trim((string) ($filters['visibility'] ?? ''));
        $today = now()->toDateString();

        if ($search !== '') {
            $codeId = null;
            if (preg_match('/^(?:DH-)?0*(\d+)$/i', $search, $matches) === 1) {
                $codeId = (int) $matches[1];
            }

            $query->where(function (Builder $inner) use ($search, $codeId) {
                $inner->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('teacher', static fn (Builder $teacher) => $teacher
                        ->where('full_name', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%"));

                if ($codeId !== null && $codeId > 0) {
                    $inner->orWhere('courses.id', $codeId);
                }
            });
        }

        if ($status === self::STATUS_CANCELLED || $status === 'deleted') {
            $query->where('status', self::STATUS_CANCELLED);
        } elseif ($status === 'hidden') {
            $query->where('status', self::STATUS_ACTIVE)->where('is_hidden', true);
        } elseif ($status === self::STATUS_ACTIVE) {
            $query->where('status', self::STATUS_ACTIVE);
        } elseif ($status === 'upcoming') {
            $query->where('status', self::STATUS_ACTIVE)
                ->where('is_hidden', false)
                ->whereDoesntHave('sessions', static function (Builder $s) use ($today) {
                    $s->where('course_sessions.status', 'completed')
                        ->orWhereDate('course_sessions.session_date', '<=', $today);
                });
        } elseif ($status === 'ended') {
            $query->where('status', self::STATUS_ACTIVE)
                ->where('is_hidden', false)
                ->whereHas('sessions')
                ->whereDoesntHave('sessions', static function (Builder $s) use ($today) {
                    $s->where('course_sessions.status', '!=', 'completed')
                        ->where(static function (Builder $d) use ($today) {
                            $d->whereNull('course_sessions.session_date')
                                ->orWhereDate('course_sessions.session_date', '>=', $today);
                        });
                });
        } elseif ($status === 'learning') {
            $query->where('status', self::STATUS_ACTIVE)
                ->where('is_hidden', false)
                ->whereHas('sessions', static function (Builder $s) use ($today) {
                    $s->where('course_sessions.status', 'completed')
                        ->orWhereDate('course_sessions.session_date', '<=', $today);
                })
                ->whereHas('sessions', static function (Builder $s) use ($today) {
                    $s->where('course_sessions.status', '!=', 'completed')
                        ->where(static function (Builder $d) use ($today) {
                            $d->whereNull('course_sessions.session_date')
                                ->orWhereDate('course_sessions.session_date', '>=', $today);
                        });
                });
        }

        if ($programId > 0) {
            $query->where('program_id', $programId);
        }

        if ($visibility === 'hidden') {
            $query->where('is_hidden', true);
        } elseif ($visibility === 'visible') {
            $query->where('is_hidden', false);
        }

        return $query;
    }
}
