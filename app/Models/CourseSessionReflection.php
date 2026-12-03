<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseSessionReflection extends Model
{
    /**
     * Exact highlight chip labels from Figma (#1799:8780).
     *
     * @var list<string>
     */
    public const HIGHLIGHT_OPTIONS = [
        'Giảng dễ hiểu',
        'Nhiệt tình',
        'Đúng giờ',
        'Nhiều ví dụ',
        'Tương tác nhiều',
        'Nói hơi nhanh',
    ];

    /**
     * Star rating labels (5 = "Rất hài lòng" per Figma #1799:8726 / #1799:8873).
     *
     * @var array<int, string>
     */
    public const RATING_LABELS = [
        1 => 'Chưa hài lòng',
        2 => 'Cần cải thiện',
        3 => 'Bình thường',
        4 => 'Hài lòng',
        5 => 'Rất hài lòng',
    ];

    protected $fillable = [
        'course_session_id',
        'user_id',
        'session_rating',
        'highlights',
        'student_comment',
    ];

    protected $casts = [
        'session_rating' => 'integer',
        'highlights' => 'array',
    ];

    public static function ratingLabel(?int $rating): string
    {
        if ($rating === null) {
            return '';
        }

        return self::RATING_LABELS[$rating] ?? '';
    }

    /**
     * @param  array<int, mixed>  $raw
     * @return list<string>
     */
    public static function normalizeHighlights(array $raw): array
    {
        $allowed = array_flip(self::HIGHLIGHT_OPTIONS);
        $picked = [];

        foreach ($raw as $item) {
            $label = trim((string) $item);
            if ($label !== '' && isset($allowed[$label])) {
                $picked[$label] = true;
            }
        }

        $ordered = [];
        foreach (self::HIGHLIGHT_OPTIONS as $option) {
            if (isset($picked[$option])) {
                $ordered[] = $option;
            }
        }

        return $ordered;
    }

    public function hasReview(): bool
    {
        return (int) ($this->session_rating ?? 0) > 0;
    }

    /**
     * @return list<string>
     */
    public function normalizedHighlights(): array
    {
        $raw = is_array($this->highlights) ? $this->highlights : [];

        return self::normalizeHighlights($raw);
    }

    public static function sessionShortLabel(?string $title, ?int $sortOrder = null): string
    {
        $clean = trim((string) $title);
        if ($clean !== '' && preg_match('/^(Buổi\s+\d+)/iu', $clean, $m)) {
            return trim($m[1]);
        }

        if ($sortOrder !== null && $sortOrder > 0) {
            return 'Buổi '.$sortOrder;
        }

        return 'Buổi học';
    }

    /**
     * @return array{
     *   id: int,
     *   rating: int,
     *   ratingLabel: string,
     *   highlights: list<string>,
     *   comment: string,
     *   submittedAtLabel: string,
     *   sessionShortLabel: string
     * }
     */
    public function toStudentPayload(string $sessionShortLabel): array
    {
        $rating = max(1, min(5, (int) ($this->session_rating ?? 0)));
        $dt = $this->updated_at ?? $this->created_at ?? now();

        return [
            'id' => (int) $this->id,
            'rating' => $rating,
            'ratingLabel' => self::ratingLabel($rating),
            'highlights' => $this->normalizedHighlights(),
            'comment' => trim((string) ($this->student_comment ?? '')),
            'submittedAtLabel' => 'Đã gửi '.$dt->format('H:i · j/n/Y'),
            'sessionShortLabel' => $sessionShortLabel,
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(CourseSession::class, 'course_session_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public static function getForUser(int $sessionId, int $userId): ?self
    {
        if ($sessionId <= 0 || $userId <= 0) {
            return null;
        }

        return static::query()
            ->where('course_session_id', $sessionId)
            ->where('user_id', $userId)
            ->first();
    }

    public static function upsertComment(int $sessionId, int $userId, string $comment, ?int $rating = null): self
    {
        $data = [
            'student_comment' => trim($comment),
        ];

        if ($rating !== null && $rating >= 1 && $rating <= 5) {
            $data['session_rating'] = $rating;
        }

        return static::query()->updateOrCreate(
            [
                'course_session_id' => $sessionId,
                'user_id' => $userId,
            ],
            $data
        );
    }
}
