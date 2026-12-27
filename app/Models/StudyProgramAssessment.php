<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudyProgramAssessment extends Model
{
    public const KIND_TEST = 'test';

    public const KIND_EXAM = 'exam';

    public const ASSESSMENT_KINDS = [
        self::KIND_TEST => 'Bài kiểm tra',
        self::KIND_EXAM => 'Bài thi',
    ];

    public const EXAM_TYPES = [
        'midterm' => 'Giữa kỳ',
        'final' => 'Cuối kỳ',
        'periodic' => 'Định kỳ',
        'placement' => 'Đầu vào',
    ];

    protected $fillable = [
        'program_id',
        'title',
        'description',
        'duration_minutes',
        'exam_type',
        'assessment_kind',
        'program_session_id',
        'pass_score',
        'max_attempts',
        'sections_json',
        'preparation_notes',
        'important_notes',
        'sort_order',
    ];

    public function program(): BelongsTo
    {
        return $this->belongsTo(StudyProgram::class, 'program_id');
    }

    public function programSession(): BelongsTo
    {
        return $this->belongsTo(StudyProgramSession::class, 'program_session_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(StudyProgramAssessmentQuestion::class, 'assessment_id')->orderBy('sort_order')->orderBy('id');
    }

    public function durationLabel(): string
    {
        $minutes = (int) $this->duration_minutes;

        return $minutes > 0 ? $minutes . ' phút' : 'Không giới hạn';
    }

    public function examTypeLabel(): string
    {
        $key = (string) ($this->exam_type ?? '');

        return self::EXAM_TYPES[$key] ?? 'Giữa kỳ';
    }

    public function assessmentKind(): string
    {
        return (string) ($this->assessment_kind ?? '') === self::KIND_EXAM
            ? self::KIND_EXAM
            : self::KIND_TEST;
    }

    public function isExam(): bool
    {
        return $this->assessmentKind() === self::KIND_EXAM;
    }

    public function isTest(): bool
    {
        return $this->assessmentKind() === self::KIND_TEST;
    }

    public function assessmentKindLabel(): string
    {
        return self::ASSESSMENT_KINDS[$this->assessmentKind()] ?? 'Bài kiểm tra';
    }

    public function maxAttemptsLabel(): string
    {
        $max = (int) ($this->max_attempts ?? 1);

        return $max <= 0 ? 'Không giới hạn' : $max . ' lần làm';
    }

    /**
     * Returns true when any linked course has already taken/closed this assessment or has student submissions/answers.
     */
    public function isLockedByStudentActivity(): bool
    {
        $linked = CourseAssessment::query()
            ->where('program_assessment_id', $this->id)
            ->with(['slots'])
            ->withCount(['submissions', 'answers'])
            ->get();

        foreach ($linked as $ca) {
            if ((int) ($ca->submissions_count ?? 0) > 0 || (int) ($ca->answers_count ?? 0) > 0) {
                return true;
            }
            $isSelected = (bool) $ca->is_selected || $ca->completeSlots()->isNotEmpty();
            if ($isSelected && $ca->timePhase() === 'closed') {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{id: string, title: string}>
     */
    public function decodedSections(): array
    {
        $raw = trim((string) ($this->sections_json ?? ''));
        if ($raw === '[]') {
            return [];
        }
        if ($raw !== '' && str_starts_with($raw, '[')) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $out = [];
                foreach (array_values(array_filter($decoded, 'is_array')) as $idx => $sec) {
                    $title = trim((string) ($sec['title'] ?? ''));
                    if ($title === '') {
                        continue;
                    }
                    $out[] = [
                        'id' => trim((string) ($sec['id'] ?? ('sec_' . ($idx + 1)))),
                        'title' => $title,
                    ];
                }
                if ($out !== []) {
                    return $out;
                }
            }
        }

        return [
            ['id' => 'sec_1', 'title' => 'Phần 1'],
        ];
    }
}
