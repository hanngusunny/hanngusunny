<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseAssessment;
use App\Models\CourseAssessmentQuestion;
use App\Models\CourseKnowledgeReview;
use App\Models\CourseKnowledgeReviewQuestion;
use App\Models\CourseSession;
use App\Models\CourseSessionQuestion;
use App\Models\StudyProgramAssessment;
use App\Models\StudyProgramAssessmentQuestion;
use App\Models\StudyProgramKnowledgeReview;
use App\Models\StudyProgramKnowledgeReviewQuestion;
use App\Models\StudyProgramLevel;
use App\Models\StudyProgramSession;
use App\Models\StudyProgramSessionQuestion;
use App\Support\Questions\QuestionParser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ProgramCourseSyncService
{
    public function syncProgramToCourse(int $programId): void
    {
        $this->reconcileSessions($programId);
        $this->reconcileAssessments($programId);
        $this->reconcileKnowledgeReviews($programId);
    }

    /**
     * Dọn buổi học mất trình độ (xóa trình độ cũ) và đồng bộ lại khóa học gắn chương trình.
     *
     * @return array{removed_program_sessions:int, removed_course_sessions:int, levels:int, sessions:int}
     */
    public function refreshProgramStructure(int $programId): array
    {
        return DB::transaction(function () use ($programId) {
            $levelIds = StudyProgramLevel::query()
                ->where('program_id', $programId)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            $levelMap = array_fill_keys($levelIds, true);

            $orphanIds = StudyProgramSession::query()
                ->where('program_id', $programId)
                ->where(function ($query) use ($levelMap) {
                    $query->whereNull('level_id');
                    if ($levelMap === []) {
                        $query->orWhereNotNull('level_id');
                    } else {
                        $query->orWhereNotIn('level_id', array_keys($levelMap));
                    }
                })
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $removedProgram = 0;
            if ($orphanIds !== []) {
                CourseSession::query()->whereIn('program_session_id', $orphanIds)->delete();
                $removedProgram = StudyProgramSession::query()->whereIn('id', $orphanIds)->delete();
            }

            $validSessionIds = StudyProgramSession::query()
                ->where('program_id', $programId)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $courseIds = Course::query()
                ->where('program_id', $programId)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $removedCourse = 0;
            if ($courseIds !== []) {
                $staleQuery = CourseSession::query()->whereIn('course_id', $courseIds);
                if ($validSessionIds === []) {
                    $removedCourse = (clone $staleQuery)->delete();
                } else {
                    $removedCourse = (clone $staleQuery)
                        ->where(function ($query) use ($validSessionIds) {
                            $query->whereNull('program_session_id')
                                ->orWhereNotIn('program_session_id', $validSessionIds);
                        })
                        ->delete();
                }
            }

            foreach (StudyProgramLevel::query()->where('program_id', $programId)->orderBy('sort_order')->orderBy('id')->get() as $index => $level) {
                $level->update(['sort_order' => $index + 1]);
                $order = 1;
                foreach ($level->sessions()->orderBy('sort_order')->orderBy('id')->get() as $session) {
                    if ((int) $session->sort_order !== $order) {
                        $session->update(['sort_order' => $order]);
                    }
                    $order++;
                }
            }

            $this->reconcileSessions($programId);

            return [
                'removed_program_sessions' => (int) $removedProgram,
                'removed_course_sessions' => (int) $removedCourse,
                'levels' => count($levelIds),
                'sessions' => count($validSessionIds),
            ];
        });
    }

    public function ensureMissingSessionsForCourse(int $courseId, int $programId): int
    {
        if ($courseId <= 0 || $programId <= 0) {
            return 0;
        }

        $existing = CourseSession::query()
            ->where('course_id', $courseId)
            ->whereNotNull('program_session_id')
            ->pluck('program_session_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $existingMap = array_fill_keys($existing, true);

        $created = 0;

        foreach (StudyProgramSession::query()->where('program_id', $programId)->orderBy('id')->get() as $session) {
            if (isset($existingMap[(int) $session->id])) {
                continue;
            }

            $createdRow = CourseSession::query()->create([
                'public_code' => $this->uniqueSessionCode(),
                'course_id' => $courseId,
                'program_session_id' => $session->id,
                'title' => $session->title,
                'description' => $session->description,
                'pre_session_materials' => $session->pre_session_materials,
                'pre_session_videos' => $session->pre_session_videos,
                'pre_session_video_content' => $session->pre_session_video_content,
                'pre_session_video_url' => $session->pre_session_video_url,
                'materials' => $session->materials,
                'session_summary' => $session->session_summary,
                'program_knowledge_review_id' => $session->program_knowledge_review_id,
                'sort_order' => $session->sort_order,
                'status' => 'scheduled',
            ]);

            $this->replaceSessionQuestions($session->id, (int) $createdRow->id);
            $created++;
        }

        return $created;
    }

    public function reconcileSessions(int $programId): void
    {
        $courses = Course::query()->where('program_id', $programId)->get();
        $sessions = StudyProgramSession::query()
            ->where('program_id', $programId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        foreach ($courses as $course) {
            foreach ($sessions as $session) {
                $existing = CourseSession::query()
                    ->where('course_id', $course->id)
                    ->where('program_session_id', $session->id)
                    ->first();

                if ($existing) {
                    $this->applyProgramSessionFields($existing, $session);
                    $this->syncCourseSessionQuestions((int) $session->id, (int) $existing->id);
                    continue;
                }

                $created = CourseSession::query()->create([
                    'public_code' => $this->uniqueSessionCode(),
                    'course_id' => $course->id,
                    'program_session_id' => $session->id,
                    'title' => $session->title,
                    'description' => $session->description,
                    'pre_session_materials' => $session->pre_session_materials,
                    'pre_session_videos' => $session->pre_session_videos,
                    'pre_session_video_content' => $session->pre_session_video_content,
                    'pre_session_video_url' => $session->pre_session_video_url,
                    'materials' => $session->materials,
                    'session_summary' => $session->session_summary,
                    'program_knowledge_review_id' => $session->program_knowledge_review_id,
                    'sort_order' => $session->sort_order,
                    'status' => 'scheduled',
                ]);

                $this->replaceSessionQuestions($session->id, $created->id);
            }
        }
    }

    private function uniqueSessionCode(): string
    {
        do {
            $code = substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(9))), 0, 12);
        } while (CourseSession::query()->where('public_code', $code)->exists());

        return $code;
    }

    public function syncSession(StudyProgramSession $session): void
    {
        $linked = CourseSession::query()
            ->where('program_session_id', $session->id)
            ->get();

        foreach ($linked as $courseSession) {
            $this->applyProgramSessionFields($courseSession, $session);
            $this->syncCourseSessionQuestions((int) $session->id, (int) $courseSession->id);
        }
    }

    private function applyProgramSessionFields(CourseSession $courseSession, StudyProgramSession $session): void
    {
        $courseSession->update([
            'title' => $session->title,
            'description' => $session->description,
            'pre_session_materials' => $session->pre_session_materials,
            'pre_session_videos' => $session->pre_session_videos,
            'pre_session_video_content' => $session->pre_session_video_content,
            'pre_session_video_url' => $session->pre_session_video_url,
            'materials' => $session->materials,
            'session_summary' => $session->session_summary,
            'program_knowledge_review_id' => $session->program_knowledge_review_id,
            'sort_order' => $session->sort_order,
        ]);
    }

    public function syncSessionQuestions(int $programSessionId): void
    {
        $ids = CourseSession::query()
            ->where('program_session_id', $programSessionId)
            ->pluck('id');

        foreach ($ids as $courseSessionId) {
            $this->syncCourseSessionQuestions($programSessionId, (int) $courseSessionId);
        }
    }

    public function syncCourseSessionQuestions(int $programSessionId, int $courseSessionId): void
    {
        $sourceRows = StudyProgramSessionQuestion::query()
            ->where('session_id', $programSessionId)
            ->orderBy('question_group')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $destRows = CourseSessionQuestion::query()
            ->where('course_session_id', $courseSessionId)
            ->orderBy('question_group')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        if (! $this->sessionQuestionsNeedSync($sourceRows->all(), $destRows->all())) {
            return;
        }

        if ($this->sessionHasAnswers($courseSessionId)) {
            $this->updateSessionQuestionsInPlace($sourceRows->all(), $destRows->all(), $courseSessionId);

            return;
        }

        $this->replaceSessionQuestions($programSessionId, $courseSessionId);
    }

    /**
     * @param  list<StudyProgramSessionQuestion>  $sourceRows
     * @param  list<CourseSessionQuestion>  $destRows
     */
    private function sessionQuestionsNeedSync(array $sourceRows, array $destRows): bool
    {
        if ($destRows === [] && $sourceRows === []) {
            return false;
        }

        if (count($sourceRows) !== count($destRows)) {
            return true;
        }

        $parser = app(QuestionParser::class);

        foreach ($sourceRows as $index => $source) {
            $dest = $destRows[$index] ?? null;

            if (! $dest instanceof CourseSessionQuestion) {
                return true;
            }

            $sourceType = $this->syncedQuestionType($parser, $source->toArray());
            $pointsDiffer = $this->courseSessionQuestionsHasPointsColumn()
                && (
                    ($source->points === null) !== ($dest->points === null)
                    || abs((float) ($source->points ?? 0) - (float) ($dest->points ?? 0)) > 0.001
                );

            if (
                (string) $source->question_group !== (string) $dest->question_group
                || trim((string) $source->question_text) !== trim((string) $dest->question_text)
                || (string) ($source->options_json ?? '') !== (string) ($dest->options_json ?? '')
                || $sourceType !== (string) $dest->question_type
                || (string) ($source->correct_answer ?? '') !== (string) ($dest->correct_answer ?? '')
                || (string) ($source->answer_explanation ?? '') !== (string) ($dest->answer_explanation ?? '')
                || $pointsDiffer
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<StudyProgramSessionQuestion>  $sourceRows
     * @param  list<CourseSessionQuestion>  $destRows
     */
    private function updateSessionQuestionsInPlace(array $sourceRows, array $destRows, int $courseSessionId): void
    {
        $parser = app(QuestionParser::class);
        $answeredIds = [];
        if (Schema::hasTable('course_session_quiz_answers')) {
            $answeredIds = array_fill_keys(
                DB::table('course_session_quiz_answers')
                    ->where('course_session_id', $courseSessionId)
                    ->pluck('question_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all(),
                true
            );
        }

        $sourcesByGroup = [];
        foreach ($sourceRows as $source) {
            $sourcesByGroup[(string) $source->question_group][] = $source;
        }

        $destsByGroup = [];
        foreach ($destRows as $dest) {
            $destsByGroup[(string) $dest->question_group][] = $dest;
        }

        $allGroups = array_values(array_unique(array_merge(array_keys($sourcesByGroup), array_keys($destsByGroup))));

        foreach ($allGroups as $group) {
            $groupSources = $sourcesByGroup[$group] ?? [];
            $groupDests = $destsByGroup[$group] ?? [];
            $usedDestIds = [];
            $matchedPairs = [];

            // Pass 1: Match by identical (question_type, normalized question_text), prioritizing answered rows so
            // adding/reordering questions never overwrites or moves a student's already-answered question.
            foreach ($groupSources as $sIndex => $source) {
                $sourceType = $this->syncedQuestionType($parser, $source->toArray());
                $sourceNormText = $this->normalizeSyncQuestionText((string) $source->question_text);
                if ($sourceNormText === '') {
                    continue;
                }

                $bestDest = null;
                foreach ($groupDests as $dest) {
                    if (isset($usedDestIds[(int) $dest->id])) {
                        continue;
                    }
                    if ((string) $dest->question_type !== $sourceType) {
                        continue;
                    }
                    if ($this->normalizeSyncQuestionText((string) $dest->question_text) !== $sourceNormText) {
                        continue;
                    }
                    $bestDest = $dest;
                    if (isset($answeredIds[(int) $dest->id])) {
                        break;
                    }
                }

                if ($bestDest instanceof CourseSessionQuestion) {
                    $matchedPairs[$sIndex] = $bestDest;
                    $usedDestIds[(int) $bestDest->id] = true;
                }
            }

            // Pass 2: Match remaining sources to unused UNANSWERED rows with same (sort_order, question_type)
            foreach ($groupSources as $sIndex => $source) {
                if (isset($matchedPairs[$sIndex])) {
                    continue;
                }
                $sourceType = $this->syncedQuestionType($parser, $source->toArray());
                foreach ($groupDests as $dest) {
                    if (isset($usedDestIds[(int) $dest->id]) || isset($answeredIds[(int) $dest->id])) {
                        continue;
                    }
                    if ((int) $dest->sort_order === (int) $source->sort_order && (string) $dest->question_type === $sourceType) {
                        $matchedPairs[$sIndex] = $dest;
                        $usedDestIds[(int) $dest->id] = true;
                        break;
                    }
                }
            }

            // Pass 3: Match remaining sources to any unused UNANSWERED row in the same group (never overwrite answered rows)
            foreach ($groupSources as $sIndex => $source) {
                if (isset($matchedPairs[$sIndex])) {
                    continue;
                }
                foreach ($groupDests as $dest) {
                    if (isset($usedDestIds[(int) $dest->id]) || isset($answeredIds[(int) $dest->id])) {
                        continue;
                    }
                    $matchedPairs[$sIndex] = $dest;
                    $usedDestIds[(int) $dest->id] = true;
                    break;
                }
            }

            foreach ($groupSources as $sIndex => $source) {
                $payload = $this->sessionQuestionPayload($source, $parser);
                $dest = $matchedPairs[$sIndex] ?? null;

                if ($dest instanceof CourseSessionQuestion) {
                    $dest->update($payload);
                    continue;
                }

                CourseSessionQuestion::query()->create(array_merge($payload, [
                    'course_session_id' => $courseSessionId,
                ]));
            }

            foreach ($groupDests as $extra) {
                if (isset($usedDestIds[(int) $extra->id]) || isset($answeredIds[(int) $extra->id])) {
                    continue;
                }
                $extra->delete();
            }
        }
    }

    private function normalizeSyncQuestionText(string $text): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', QuestionParser::plainTextFromHtml($text))));
    }

    private function sessionHasAnswers(int $courseSessionId): bool
    {
        return Schema::hasTable('course_session_quiz_answers')
            && DB::table('course_session_quiz_answers')->where('course_session_id', $courseSessionId)->exists();
    }

    public function replaceSessionQuestions(int $programSessionId, int $courseSessionId): void
    {
        if ($this->sessionHasAnswers($courseSessionId)) {
            $sourceRows = StudyProgramSessionQuestion::query()
                ->where('session_id', $programSessionId)
                ->orderBy('question_group')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->all();
            $destRows = CourseSessionQuestion::query()
                ->where('course_session_id', $courseSessionId)
                ->orderBy('question_group')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->all();
            $this->updateSessionQuestionsInPlace($sourceRows, $destRows, $courseSessionId);

            return;
        }

        $rows = StudyProgramSessionQuestion::query()
            ->where('session_id', $programSessionId)
            ->orderBy('question_group')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        if (Schema::hasTable('course_session_quiz_answers')) {
            DB::table('course_session_quiz_answers')->where('course_session_id', $courseSessionId)->delete();
        }

        CourseSessionQuestion::query()->where('course_session_id', $courseSessionId)->delete();

        $parser = app(QuestionParser::class);

        foreach ($rows as $row) {
            CourseSessionQuestion::query()->create(array_merge(
                $this->sessionQuestionPayload($row, $parser),
                ['course_session_id' => $courseSessionId]
            ));
        }
    }

    private ?bool $courseSessionQuestionsHasPoints = null;

    private function courseSessionQuestionsHasPointsColumn(): bool
    {
        if ($this->courseSessionQuestionsHasPoints === null) {
            $this->courseSessionQuestionsHasPoints = Schema::hasTable('course_session_questions')
                && Schema::hasColumn('course_session_questions', 'points');
        }

        return $this->courseSessionQuestionsHasPoints;
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionQuestionPayload(StudyProgramSessionQuestion $row, QuestionParser $parser): array
    {
        $payload = [
            'question_group' => $row->question_group,
            'question_text' => $row->question_text,
            'question_type' => $this->syncedQuestionType($parser, $row->toArray()),
            'options_json' => $row->options_json,
            'correct_answer' => $row->correct_answer,
            'answer_explanation' => $row->answer_explanation,
            'sort_order' => $row->sort_order,
        ];

        if ($this->courseSessionQuestionsHasPointsColumn()) {
            $payload['points'] = $row->points;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function syncedQuestionType(QuestionParser $parser, array $row): string
    {
        $normalized = $parser->normalizeQuestionRowForEdit($row);
        $type = QuestionParser::normalizeDbType((string) ($normalized['question_type'] ?? ''));

        if ($type === '' || ! in_array($type, QuestionParser::TYPES, true)) {
            return 'choice';
        }

        return $type;
    }

    public function syncAssessment(StudyProgramAssessment $assessment): void
    {
        $linked = CourseAssessment::query()
            ->where('program_assessment_id', $assessment->id)
            ->where('status', '!=', 'cancelled')
            ->get();

        foreach ($linked as $courseAssessment) {
            $courseAssessment->update([
                'title' => $assessment->title,
                'description' => $assessment->description,
                'duration_minutes' => $assessment->duration_minutes,
                'exam_type' => $assessment->exam_type,
                'assessment_kind' => $assessment->assessmentKind(),
                'pass_score' => $assessment->pass_score,
                'max_attempts' => $assessment->max_attempts ?? 1,
                'sections_json' => $assessment->sections_json,
                'preparation_notes' => $assessment->preparation_notes,
                'important_notes' => $assessment->important_notes,
                'sort_order' => $assessment->sort_order,
            ]);

            $this->syncAssessmentQuestions($assessment->id, $courseAssessment->id);
        }

        $this->reconcileAssessments((int) $assessment->program_id);
    }

    public function reconcileAssessments(int $programId): void
    {
        $courses = Course::query()->where('program_id', $programId)->get();
        $items = StudyProgramAssessment::query()
            ->where('program_id', $programId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $hasCourseSessionCol = Schema::hasColumn('course_assessments', 'course_session_id');

        foreach ($courses as $course) {
            $sessionMap = $hasCourseSessionCol
                ? CourseSession::query()
                    ->where('course_id', $course->id)
                    ->whereNotNull('program_session_id')
                    ->pluck('id', 'program_session_id')
                    ->all()
                : [];

            foreach ($items as $index => $item) {
                $mappedSessionId = (! $item->isExam() && ! empty($item->program_session_id))
                    ? (int) ($sessionMap[(int) $item->program_session_id] ?? 0)
                    : 0;
                $courseSessionId = $mappedSessionId > 0 ? $mappedSessionId : null;

                $existing = CourseAssessment::query()
                    ->where('course_id', $course->id)
                    ->where('program_assessment_id', $item->id)
                    ->where('status', '!=', 'cancelled')
                    ->first();

                if ($existing) {
                    $updatePayload = [
                        'title' => $item->title,
                        'description' => $item->description,
                        'duration_minutes' => $item->duration_minutes,
                        'exam_type' => $item->exam_type,
                        'assessment_kind' => $item->assessmentKind(),
                        'pass_score' => $item->pass_score,
                        'max_attempts' => $item->max_attempts ?? 1,
                        'sections_json' => $item->sections_json,
                        'preparation_notes' => $item->preparation_notes,
                        'important_notes' => $item->important_notes,
                        'sort_order' => $index,
                    ];
                    if ($hasCourseSessionCol) {
                        $updatePayload['course_session_id'] = $courseSessionId;
                    }
                    $existing->update($updatePayload);
                    $this->syncAssessmentQuestions($item->id, $existing->id);
                    continue;
                }

                $createPayload = [
                    'course_id' => $course->id,
                    'program_assessment_id' => $item->id,
                    'title' => $item->title,
                    'description' => $item->description,
                    'duration_minutes' => $item->duration_minutes,
                    'exam_type' => $item->exam_type,
                    'assessment_kind' => $item->assessmentKind(),
                    'pass_score' => $item->pass_score,
                    'max_attempts' => $item->max_attempts ?? 1,
                    'sections_json' => $item->sections_json,
                    'preparation_notes' => $item->preparation_notes,
                    'important_notes' => $item->important_notes,
                    'sort_order' => $index,
                    'status' => 'active',
                ];
                if ($hasCourseSessionCol) {
                    $createPayload['course_session_id'] = $courseSessionId;
                }
                if (Schema::hasColumn('course_assessments', 'is_selected')) {
                    $createPayload['is_selected'] = ! $item->isExam();
                }

                $created = CourseAssessment::query()->create($createPayload);

                $this->replaceAssessmentQuestions($item->id, $created->id);
            }
        }
    }

    public function ensureMissingAssessmentsForCourse(int $courseId, int $programId): int
    {
        if ($courseId <= 0 || $programId <= 0) {
            return 0;
        }

        $items = StudyProgramAssessment::query()
            ->where('program_id', $programId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $createdCount = 0;
        $hasSelectedCol = Schema::hasColumn('course_assessments', 'is_selected');
        $hasCourseSessionCol = Schema::hasColumn('course_assessments', 'course_session_id');
        $sessionMap = $hasCourseSessionCol
            ? CourseSession::query()
                ->where('course_id', $courseId)
                ->whereNotNull('program_session_id')
                ->pluck('id', 'program_session_id')
                ->all()
            : [];

        foreach ($items as $index => $item) {
            $mappedSessionId = (! $item->isExam() && ! empty($item->program_session_id))
                ? (int) ($sessionMap[(int) $item->program_session_id] ?? 0)
                : 0;
            $courseSessionId = $mappedSessionId > 0 ? $mappedSessionId : null;

            $existing = CourseAssessment::query()
                ->where('course_id', $courseId)
                ->where('program_assessment_id', $item->id)
                ->where('status', '!=', 'cancelled')
                ->first();

            if ($existing) {
                $updatePayload = [
                    'title' => $item->title,
                    'description' => $item->description,
                    'duration_minutes' => $item->duration_minutes,
                    'exam_type' => $item->exam_type,
                    'assessment_kind' => $item->assessmentKind(),
                    'pass_score' => $item->pass_score,
                    'max_attempts' => $item->max_attempts ?? 1,
                    'sections_json' => $item->sections_json,
                    'preparation_notes' => $item->preparation_notes,
                    'important_notes' => $item->important_notes,
                    'sort_order' => $index,
                ];
                if ($hasCourseSessionCol) {
                    $updatePayload['course_session_id'] = $courseSessionId;
                }
                $existing->update($updatePayload);
                continue;
            }

            $payload = [
                'course_id' => $courseId,
                'program_assessment_id' => $item->id,
                'title' => $item->title,
                'description' => $item->description,
                'duration_minutes' => $item->duration_minutes,
                'exam_type' => $item->exam_type,
                'assessment_kind' => $item->assessmentKind(),
                'pass_score' => $item->pass_score,
                'max_attempts' => $item->max_attempts ?? 1,
                'sections_json' => $item->sections_json,
                'preparation_notes' => $item->preparation_notes,
                'important_notes' => $item->important_notes,
                'sort_order' => $index,
                'status' => 'active',
            ];
            if ($hasCourseSessionCol) {
                $payload['course_session_id'] = $courseSessionId;
            }
            if ($hasSelectedCol) {
                $payload['is_selected'] = true;
            }

            $created = CourseAssessment::query()->create($payload);
            $this->replaceAssessmentQuestions($item->id, $created->id);
            $createdCount++;
        }

        return $createdCount;
    }

    /**
     * Apply Admin's selected program exam IDs (`study_program_assessments.id`) for a course.
     *
     * @param  list<int>  $selectedProgramExamIds
     */
    public function syncCourseExamSelectionByProgramIds(int $courseId, array $selectedProgramExamIds): void
    {
        if ($courseId <= 0 || ! Schema::hasColumn('course_assessments', 'is_selected')) {
            return;
        }

        $selectedMap = array_fill_keys(
            array_values(array_unique(array_filter(array_map('intval', $selectedProgramExamIds), static fn (int $v): bool => $v > 0))),
            true
        );

        $exams = CourseAssessment::query()
            ->where('course_id', $courseId)
            ->where('status', '!=', 'cancelled')
            ->where('assessment_kind', StudyProgramAssessment::KIND_EXAM)
            ->get();

        foreach ($exams as $exam) {
            $progId = (int) ($exam->program_assessment_id ?? 0);
            $shouldSelect = $progId > 0 && isset($selectedMap[$progId]);
            if ($exam->isSelected() !== $shouldSelect) {
                $exam->update(['is_selected' => $shouldSelect]);
            }
        }
    }

    /**
     * Apply Admin's selected course exam IDs (`course_assessments.id`) in Schedule tab.
     *
     * @param  list<int>  $selectedCourseAssessmentIds
     * @return array{total: int, selected: int}
     */
    public function syncCourseExamSelectionByCourseIds(int $courseId, array $selectedCourseAssessmentIds): array
    {
        if ($courseId <= 0 || ! Schema::hasColumn('course_assessments', 'is_selected')) {
            return ['total' => 0, 'selected' => 0];
        }

        $selectedMap = array_fill_keys(
            array_values(array_unique(array_filter(array_map('intval', $selectedCourseAssessmentIds), static fn (int $v): bool => $v > 0))),
            true
        );

        $exams = CourseAssessment::query()
            ->where('course_id', $courseId)
            ->where('status', '!=', 'cancelled')
            ->where('assessment_kind', StudyProgramAssessment::KIND_EXAM)
            ->get();

        $selectedCount = 0;
        foreach ($exams as $exam) {
            $shouldSelect = isset($selectedMap[(int) $exam->id]);
            if ($shouldSelect) {
                $selectedCount++;
            }
            if ($exam->isSelected() !== $shouldSelect) {
                $exam->update(['is_selected' => $shouldSelect]);
            }
        }

        return [
            'total' => $exams->count(),
            'selected' => $selectedCount,
        ];
    }

    public function syncAssessmentQuestions(int $programAssessmentId, int $courseAssessmentId): void
    {
        $sourceRows = StudyProgramAssessmentQuestion::query()
            ->where('assessment_id', $programAssessmentId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $destRows = CourseAssessmentQuestion::query()
            ->where('course_assessment_id', $courseAssessmentId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        if ($destRows->isEmpty()) {
            $this->replaceAssessmentQuestions($programAssessmentId, $courseAssessmentId);

            return;
        }

        if ($this->assessmentHasResponses($courseAssessmentId)) {
            $this->updateAssessmentQuestionsInPlace($sourceRows->all(), $destRows->all(), $courseAssessmentId);

            return;
        }

        $this->replaceAssessmentQuestions($programAssessmentId, $courseAssessmentId);
    }

    /**
     * @param  list<StudyProgramAssessmentQuestion>  $sourceRows
     * @param  list<CourseAssessmentQuestion>  $destRows
     */
    private function updateAssessmentQuestionsInPlace(array $sourceRows, array $destRows, int $courseAssessmentId): void
    {
        $parser = app(QuestionParser::class);
        $answeredIds = [];

        if (Schema::hasTable('course_assessment_answers')) {
            foreach (DB::table('course_assessment_answers')->where('course_assessment_id', $courseAssessmentId)->pluck('question_id') as $qid) {
                $answeredIds[(int) $qid] = true;
            }
        }
        if (Schema::hasTable('course_assessment_answer_drafts')) {
            foreach (DB::table('course_assessment_answer_drafts')->where('course_assessment_id', $courseAssessmentId)->pluck('question_id') as $qid) {
                $answeredIds[(int) $qid] = true;
            }
        }

        $usedDestIds = [];
        $matchedPairs = [];

        // Pass 1: Match by identical (question_type, normalized question_text), prioritizing answered rows
        // so reordering or inserting questions preserves student answer <-> question identity.
        foreach ($sourceRows as $sIndex => $source) {
            $sourceType = $this->syncedQuestionType($parser, $source->toArray());
            $sourceNormText = $this->normalizeSyncQuestionText((string) $source->question_text);
            if ($sourceNormText === '') {
                continue;
            }

            $bestDest = null;
            foreach ($destRows as $dest) {
                if (isset($usedDestIds[(int) $dest->id])) {
                    continue;
                }
                if ((string) $dest->question_type !== $sourceType) {
                    continue;
                }
                if ($this->normalizeSyncQuestionText((string) $dest->question_text) !== $sourceNormText) {
                    continue;
                }
                $bestDest = $dest;
                if (isset($answeredIds[(int) $dest->id])) {
                    break;
                }
            }

            if ($bestDest instanceof CourseAssessmentQuestion) {
                $matchedPairs[$sIndex] = $bestDest;
                $usedDestIds[(int) $bestDest->id] = true;
            }
        }

        // Pass 2: Match remaining sources to unused UNANSWERED rows with same (sort_order, question_type)
        foreach ($sourceRows as $sIndex => $source) {
            if (isset($matchedPairs[$sIndex])) {
                continue;
            }

            $sourceType = $this->syncedQuestionType($parser, $source->toArray());

            foreach ($destRows as $dest) {
                if (! isset($usedDestIds[(int) $dest->id])
                    && ! isset($answeredIds[(int) $dest->id])
                    && (int) $dest->sort_order === (int) $source->sort_order
                    && (string) $dest->question_type === $sourceType
                ) {
                    $matchedPairs[$sIndex] = $dest;
                    $usedDestIds[(int) $dest->id] = true;
                    break;
                }
            }
        }

        // Pass 2b: If an admin edited wording of an existing answered question without changing its slot/type,
        // update that row in place instead of duplicating the question inside the course assessment.
        foreach ($sourceRows as $sIndex => $source) {
            if (isset($matchedPairs[$sIndex])) {
                continue;
            }

            $sourceType = $this->syncedQuestionType($parser, $source->toArray());

            foreach ($destRows as $dest) {
                if (! isset($usedDestIds[(int) $dest->id])
                    && (int) $dest->sort_order === (int) $source->sort_order
                    && (string) $dest->question_type === $sourceType
                    && (string) ($dest->section_key ?? '') === (string) ($source->section_key ?? '')
                ) {
                    $matchedPairs[$sIndex] = $dest;
                    $usedDestIds[(int) $dest->id] = true;
                    break;
                }
            }
        }

        // Pass 3: Match remaining sources to any unused UNANSWERED dest row (never overwrite an answered question!)
        foreach ($sourceRows as $sIndex => $source) {
            if (isset($matchedPairs[$sIndex])) {
                continue;
            }

            foreach ($destRows as $candidate) {
                if (! isset($usedDestIds[(int) $candidate->id]) && ! isset($answeredIds[(int) $candidate->id])) {
                    $matchedPairs[$sIndex] = $candidate;
                    $usedDestIds[(int) $candidate->id] = true;
                    break;
                }
            }
        }

        foreach ($sourceRows as $sIndex => $source) {
            $payload = $this->assessmentQuestionPayload($source, $parser);
            $dest = $matchedPairs[$sIndex] ?? null;

            if ($dest instanceof CourseAssessmentQuestion) {
                $dest->update($payload);
                continue;
            }

            CourseAssessmentQuestion::query()->create(array_merge($payload, [
                'course_assessment_id' => $courseAssessmentId,
            ]));
        }

        foreach ($destRows as $extra) {
            if (isset($usedDestIds[(int) $extra->id]) || isset($answeredIds[(int) $extra->id])) {
                continue;
            }

            $extra->delete();
        }
    }

    public function replaceAssessmentQuestions(int $programAssessmentId, int $courseAssessmentId): void
    {
        if ($this->assessmentHasResponses($courseAssessmentId)) {
            $sourceRows = StudyProgramAssessmentQuestion::query()
                ->where('assessment_id', $programAssessmentId)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->all();
            $destRows = CourseAssessmentQuestion::query()
                ->where('course_assessment_id', $courseAssessmentId)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->all();
            $this->updateAssessmentQuestionsInPlace($sourceRows, $destRows, $courseAssessmentId);

            return;
        }

        foreach (['course_assessment_answers', 'course_assessment_submissions', 'course_assessment_answer_drafts'] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->where('course_assessment_id', $courseAssessmentId)->delete();
            }
        }

        CourseAssessmentQuestion::query()->where('course_assessment_id', $courseAssessmentId)->delete();

        $parser = app(QuestionParser::class);
        $rows = StudyProgramAssessmentQuestion::query()
            ->where('assessment_id', $programAssessmentId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        foreach ($rows as $row) {
            CourseAssessmentQuestion::query()->create(array_merge(
                $this->assessmentQuestionPayload($row, $parser),
                ['course_assessment_id' => $courseAssessmentId]
            ));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function assessmentQuestionPayload(StudyProgramAssessmentQuestion $row, QuestionParser $parser): array
    {
        $normalized = $parser->normalizeQuestionRowForEdit($row->toArray());

        return [
            'section_key' => $row->section_key,
            'question_text' => $row->question_text,
            'question_type' => $this->syncedQuestionType($parser, $row->toArray()),
            'options_json' => $row->options_json,
            'correct_answer' => $row->correct_answer,
            'answer_explanation' => $row->answer_explanation,
            'points' => $row->pointsFromParsed($row->toArray(), $normalized),
            'sort_order' => $row->sort_order,
        ];
    }

    private function assessmentHasResponses(int $courseAssessmentId): bool
    {
        foreach (['course_assessment_answers', 'course_assessment_answer_drafts', 'course_assessment_submissions', 'course_assessment_attempts'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->where('course_assessment_id', $courseAssessmentId)->exists()) {
                return true;
            }
        }

        return false;
    }

    public function syncKnowledgeReview(StudyProgramKnowledgeReview $review): void
    {
        $linked = CourseKnowledgeReview::query()
            ->where('program_knowledge_review_id', $review->id)
            ->where('status', '!=', 'cancelled')
            ->get();

        foreach ($linked as $courseReview) {
            $courseReview->update([
                'title' => $review->title,
                'description' => $review->description,
                'duration_minutes' => $review->duration_minutes,
                'sort_order' => $review->sort_order,
            ]);

            $this->syncKnowledgeReviewQuestions($review->id, $courseReview->id);
        }

        $this->reconcileKnowledgeReviews((int) $review->program_id);
    }

    public function reconcileKnowledgeReviews(int $programId): void
    {
        $courses = Course::query()->where('program_id', $programId)->get();
        $items = StudyProgramKnowledgeReview::query()
            ->where('program_id', $programId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        foreach ($courses as $course) {
            foreach ($items as $index => $item) {
                $existing = CourseKnowledgeReview::query()
                    ->where('course_id', $course->id)
                    ->where('program_knowledge_review_id', $item->id)
                    ->where('status', '!=', 'cancelled')
                    ->first();

                if ($existing) {
                    $existing->update([
                        'title' => $item->title,
                        'description' => $item->description,
                        'duration_minutes' => $item->duration_minutes,
                        'sort_order' => $index,
                    ]);
                    $this->syncKnowledgeReviewQuestions($item->id, $existing->id);
                    continue;
                }

                $created = CourseKnowledgeReview::query()->create([
                    'course_id' => $course->id,
                    'program_knowledge_review_id' => $item->id,
                    'title' => $item->title,
                    'description' => $item->description,
                    'duration_minutes' => $item->duration_minutes,
                    'sort_order' => $index,
                    'status' => 'active',
                ]);

                $this->replaceKnowledgeReviewQuestions($item->id, $created->id);
            }
        }
    }

    public function syncKnowledgeReviewQuestions(int $programReviewId, int $courseReviewId): void
    {
        if ($this->knowledgeReviewHasAnswers($courseReviewId)) {
            $this->updateKnowledgeReviewQuestionsInPlace($programReviewId, $courseReviewId);

            return;
        }

        $this->replaceKnowledgeReviewQuestions($programReviewId, $courseReviewId);
    }

    public function replaceKnowledgeReviewQuestions(int $programReviewId, int $courseReviewId): void
    {
        if ($this->knowledgeReviewHasAnswers($courseReviewId)) {
            $this->updateKnowledgeReviewQuestionsInPlace($programReviewId, $courseReviewId);

            return;
        }

        CourseKnowledgeReviewQuestion::query()->where('course_knowledge_review_id', $courseReviewId)->delete();

        $parser = app(QuestionParser::class);
        $rows = StudyProgramKnowledgeReviewQuestion::query()
            ->where('knowledge_review_id', $programReviewId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        foreach ($rows as $row) {
            CourseKnowledgeReviewQuestion::query()->create([
                'course_knowledge_review_id' => $courseReviewId,
                'question_text' => $row->question_text,
                'question_type' => $this->syncedQuestionType($parser, $row->toArray()),
                'options_json' => $row->options_json,
                'correct_answer' => $row->correct_answer,
                'answer_explanation' => $row->answer_explanation,
                'sort_order' => $row->sort_order,
            ]);
        }
    }

    private function updateKnowledgeReviewQuestionsInPlace(int $programReviewId, int $courseReviewId): void
    {
        $parser = app(QuestionParser::class);
        $programRows = StudyProgramKnowledgeReviewQuestion::query()
            ->where('knowledge_review_id', $programReviewId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        $courseRows = CourseKnowledgeReviewQuestion::query()
            ->where('course_knowledge_review_id', $courseReviewId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        foreach ($programRows as $index => $programRow) {
            $payload = [
                'question_text' => $programRow->question_text,
                'question_type' => $this->syncedQuestionType($parser, $programRow->toArray()),
                'options_json' => $programRow->options_json,
                'correct_answer' => $programRow->correct_answer,
                'answer_explanation' => $programRow->answer_explanation,
                'sort_order' => $programRow->sort_order,
            ];

            $courseRow = $courseRows[$index] ?? null;
            if ($courseRow instanceof CourseKnowledgeReviewQuestion) {
                $courseRow->update($payload);
                continue;
            }

            CourseKnowledgeReviewQuestion::query()->create(array_merge($payload, [
                'course_knowledge_review_id' => $courseReviewId,
            ]));
        }

        for ($i = $programRows->count(); $i < $courseRows->count(); $i++) {
            $extra = $courseRows[$i];
            $hasAnswer = Schema::hasTable('course_knowledge_review_answers')
                && DB::table('course_knowledge_review_answers')->where('question_id', $extra->id)->exists();

            if (! $hasAnswer) {
                $extra->delete();
            }
        }
    }

    private function knowledgeReviewHasAnswers(int $courseReviewId): bool
    {
        return Schema::hasTable('course_knowledge_review_answers')
            && DB::table('course_knowledge_review_answers')->where('course_knowledge_review_id', $courseReviewId)->exists();
    }
}
