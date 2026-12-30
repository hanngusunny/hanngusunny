<?php

namespace App\Models;

use App\Support\Questions\QuestionParser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class StudyProgramSessionQuestion extends Model
{
    private static ?bool $hasPointsCol = null;

    public static function hasPointsColumn(): bool
    {
        if (self::$hasPointsCol === null) {
            self::$hasPointsCol = Schema::hasTable('study_program_session_questions')
                && Schema::hasColumn('study_program_session_questions', 'points');
        }

        return self::$hasPointsCol;
    }

    protected $fillable = [
        'session_id',
        'question_group',
        'question_text',
        'question_type',
        'options_json',
        'correct_answer',
        'answer_explanation',
        'points',
        'sort_order',
    ];

    protected $casts = [
        'points' => 'float',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(StudyProgramSession::class, 'session_id');
    }

    /**
     * @return array{review: list<self>, quiz: list<self>, post_practice: list<self>, pre: list<self>}
     */
    public static function groupedForSession(int $sessionId): array
    {
        $grouped = ['review' => [], 'quiz' => [], 'post_practice' => [], 'pre' => []];

        $rows = static::query()
            ->where('session_id', $sessionId)
            ->orderBy('question_group')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        foreach ($rows as $row) {
            $group = (string) $row->question_group;
            $grouped[$group][] = $row;
        }

        return $grouped;
    }

    public static function createEmpty(int $sessionId, string $group, ?string $questionType = null): self
    {
        if (! in_array($group, ['review', 'quiz', 'post_practice', 'pre'], true)) {
            $group = 'quiz';
        }

        $allowed = QuestionParser::TYPES;

        if ($questionType === null || ! in_array($questionType, $allowed, true)) {
            $questionType = $group === 'quiz' ? 'choice' : 'fill';
        }

        if ($group === 'quiz') {
            $questionType = 'choice';
        }

        $sort = (int) static::query()
            ->where('session_id', $sessionId)
            ->where('question_group', $group)
            ->max('sort_order');

        $payload = [
            'session_id' => $sessionId,
            'question_group' => $group,
            'question_text' => '',
            'question_type' => $questionType,
            'sort_order' => $sort + 1,
        ];

        if (static::hasPointsColumn()) {
            $payload['points'] = $group === 'review' ? 1 : null;
        }

        return static::query()->create($payload);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public function updateFromPost(array $item): bool
    {
        $parser = app(QuestionParser::class);
        $existing = $parser->normalizeQuestionRowForEdit($this->toArray());
        $parsed = $parser->resolveQuestionFromPost($item, (string) $this->question_group, $existing);

        $payload = [
            'question_text' => $parsed['question_text'],
            'question_type' => $parsed['question_type'],
            'options_json' => $parsed['options_json'],
            'correct_answer' => $parsed['correct_answer'],
            'answer_explanation' => $parsed['answer_explanation'],
        ];

        if ((string) $this->question_group === 'review' && static::hasPointsColumn()) {
            $payload['points'] = $this->pointsFromParsed($item, $parsed);
        }

        return $this->update($payload);
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $parsed
     */
    public function pointsFromParsed(array $item, array $parsed): float
    {
        $posted = $this->normalizePoints($item['points'] ?? null);
        $type = (string) ($parsed['question_type'] ?? '');

        if (! in_array($type, ['listening', 'phat_am'], true)) {
            return $posted;
        }

        $row = $parsed;
        $row['points'] = $posted;

        return app(QuestionParser::class)->resolveCompositeParentPoints($row, $posted);
    }

    public function normalizePoints(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 1.0;
        }

        $points = (float) str_replace(',', '.', (string) $value);

        if ($points <= 0) {
            return 1.0;
        }

        return round(min(1000, $points), 2);
    }

    /**
     * @return array<string, mixed>
     */
    public function toEditArray(): array
    {
        $row = app(QuestionParser::class)->normalizeQuestionRowForEdit($this->toArray());
        if ((string) $this->question_group === 'review') {
            $row['points'] = $this->points ?? 1.0;
        }

        return $row;
    }
}
