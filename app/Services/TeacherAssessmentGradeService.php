<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseAssessment;
use App\Models\CourseAssessmentAnswer;
use App\Models\CourseAssessmentRetake;
use App\Models\CourseAssessmentSubmission;
use App\Models\CourseMember;
use App\Support\Questions\QuestionParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class TeacherAssessmentGradeService
{
    public function __construct(
        private AssessmentSubmissionService $scoring,
        private StudentAssessmentService $assessments,
        private AssessmentDraftService $drafts,
        private TeacherGradingService $grading,
        private QuestionParser $parser,
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buildStudentDetail(int $courseId, int $assessmentId, int $userId): ?array
    {
        $course = Course::query()->find($courseId);

        if ($course === null || ! CourseMember::isMemberOf($courseId, $userId)) {
            return null;
        }

        $assessment = CourseAssessment::query()
            ->where('course_id', $courseId)
            ->where('id', $assessmentId)
            ->first();

        if ($assessment === null) {
            return null;
        }

        $member = null;

        foreach (CourseMember::activeMembersForCourse($courseId) as $row) {
            if ((int) $row->user_id === $userId) {
                $member = $row;
                break;
            }
        }

        if ($member === null) {
            return null;
        }

        $questions = $this->assessments->readyQuestions($assessmentId);
        $hasSubmitted = CourseAssessmentAnswer::hasSubmitted($assessmentId, $userId);
        $allowRetake = CourseAssessmentRetake::isAllowed($assessmentId, $userId);
        $isDraftPreview = false;
        $isRetaking = $allowRetake && $hasSubmitted;
        $answerMap = $hasSubmitted ? CourseAssessmentAnswer::mapForUser($assessmentId, $userId) : [];
        $draftMap = $this->drafts->alignMapToQuestions(
            $this->drafts->getAnswerMap($assessmentId, $userId),
            $questions
        );

        if ($isRetaking && $draftMap !== []) {
            $answerMap = $draftMap;
            $isDraftPreview = true;
        } elseif ($hasSubmitted && $answerMap !== []) {
            $answerMap = $this->scoring->persistAutoScoresForTeacherReview($assessmentId, $userId, $questions, $answerMap);
        } elseif (! $hasSubmitted && $draftMap !== []) {
            $answerMap = $draftMap;
            $isDraftPreview = true;
        }

        $result = ($hasSubmitted || $isDraftPreview) ? $this->scoring->buildResult($questions, $answerMap) : null;
        $submission = $this->scoring->submissionSummariesForAssessment($assessmentId)[$userId] ?? null;

        $submissionRow = CourseAssessmentSubmission::getForStudent($assessmentId, $userId);

        if ($submission !== null && $submissionRow !== null) {
            $submission['grading_status'] = (string) ($submissionRow->status ?? 'submitted');
            $submission['is_graded'] = $submissionRow->status === 'graded';
            $submission['graded_at'] = $submissionRow->graded_at;
            $submission['general_comment'] = (string) ($submissionRow->general_comment ?? '');
        } elseif ($submission !== null) {
            $submission['grading_status'] = 'submitted';
            $submission['is_graded'] = false;
        }

        $isPureAutoGraded = $hasSubmitted
            && ! $allowRetake
            && is_array($result)
            && (int) ($result['manual_total'] ?? 1) === 0
            && (int) ($result['pending_manual'] ?? 0) === 0;

        if ($submission !== null && $isPureAutoGraded) {
            $submission['grading_status'] = 'graded';
            $submission['is_graded'] = true;
        }

        $user = $member->user;
        $pendingManual = is_array($result) ? (int) ($result['pending_manual'] ?? 0) : 0;

        return [
            'course' => $course,
            'assessment' => $assessment,
            'member' => [
                'user_id' => $userId,
                'full_name' => (string) ($user?->name ?? ''),
                'username' => (string) ($user?->username ?? ''),
                'avatar' => $user?->avatarUrl(),
                'initial' => $user?->initial ?? '?',
            ],
            'questions' => $questions,
            'answerMap' => $answerMap,
            'hasSubmitted' => $hasSubmitted,
            'isDraftPreview' => $isDraftPreview,
            'isRetaking' => $isRetaking,
            'allowRetake' => $allowRetake,
            'result' => $result,
            'submission' => $submission,
            'isGraded' => (! empty($submission['is_graded']) || $isPureAutoGraded) && ! $allowRetake && $pendingManual === 0,
        ];
    }

    /**
     * @return array{ok: bool, error?: string|null, message: string, question_id: int, complete: bool, question_earned: float|null, question_earned_display?: string, score_state?: string, points_earned: float|null, points_earned_display?: string, pending_manual: int|null, pending_manual_labels?: list<string>}
     */
    public function gradePostedAnswer(
        int $courseId,
        int $assessmentId,
        int $userId,
        int $questionId,
        string $gradeMode,
        mixed $itemGrades,
        string $pointsRaw,
        string $comment
    ): array {
        $questionId = max(0, $questionId);

        if ($gradeMode === 'word_translate') {
            $wtRes = $this->gradeStudentWordTranslate(
                $courseId,
                $assessmentId,
                $userId,
                $questionId,
                $itemGrades,
                $comment
            );

            if (! empty($wtRes['error'])) {
                return $this->gradeOutcome(false, $wtRes['error'], $wtRes['error'], $questionId);
            }

            $snapshot = $this->gradeSnapshot($courseId, $assessmentId, $userId, $questionId);
            if (! $wtRes['complete'] && isset($wtRes['preview_earned'])) {
                $snapshot['question_earned'] = $wtRes['preview_earned'];
                $snapshot['question_earned_display'] = $this->grading->formatScoreVi((float) $wtRes['preview_earned']);
                $snapshot['complete'] = false;
            }

            return $this->gradeOutcome(
                true,
                null,
                $wtRes['message'],
                $questionId,
                $snapshot
            );
        }

        if ($gradeMode === 'composite_items') {
            $compRes = $this->gradeStudentCompositeItems(
                $courseId,
                $assessmentId,
                $userId,
                $questionId,
                $itemGrades,
                $comment
            );

            if (! empty($compRes['error'])) {
                return $this->gradeOutcome(false, $compRes['error'], $compRes['error'], $questionId);
            }

            $snapshot = $this->gradeSnapshot($courseId, $assessmentId, $userId, $questionId);
            if (! $compRes['complete']) {
                $snapshot['complete'] = false;
                if (array_key_exists('preview_earned', $compRes)) {
                    $snapshot['question_earned'] = $compRes['preview_earned'];
                    $snapshot['question_earned_display'] = $compRes['preview_earned'] !== null
                        ? $this->grading->formatScoreVi((float) $compRes['preview_earned'])
                        : '—';
                }
            }

            return $this->gradeOutcome(
                true,
                null,
                $compRes['message'],
                $questionId,
                $snapshot
            );
        }

        $points = is_numeric(str_replace(',', '.', trim($pointsRaw)))
            ? (float) str_replace(',', '.', trim($pointsRaw))
            : 0.0;
        $error = $this->gradeStudentAnswer(
            $courseId,
            $assessmentId,
            $userId,
            $questionId,
            max(0, $points),
            trim($comment) !== '' ? trim($comment) : null
        );

        if ($error !== null) {
            return $this->gradeOutcome(false, $error, $error, $questionId);
        }

        return $this->gradeOutcome(
            true,
            null,
            'Đã lưu điểm câu hỏi.',
            $questionId,
            $this->gradeSnapshot($courseId, $assessmentId, $userId, $questionId)
        );
    }

    public function respondToGradeRequest(bool $isAjax, string $redirectUrl, array $outcome): JsonResponse|RedirectResponse
    {
        if ($isAjax) {
            return response()->json([
                'ok' => ! empty($outcome['ok']),
                'error' => $outcome['error'] ?? null,
                'message' => $outcome['message'] ?? '',
                'question_id' => (int) ($outcome['question_id'] ?? 0),
                'complete' => ! empty($outcome['complete']),
                'question_earned' => $outcome['question_earned'] ?? null,
                'question_earned_display' => $outcome['question_earned_display'] ?? null,
                'score_state' => $outcome['score_state'] ?? null,
                'points_earned' => $outcome['points_earned'] ?? null,
                'points_earned_display' => $outcome['points_earned_display'] ?? null,
                'pending_manual' => $outcome['pending_manual'] ?? null,
                'pending_manual_labels' => $outcome['pending_manual_labels'] ?? [],
            ], ! empty($outcome['ok']) ? 200 : 422);
        }

        if (empty($outcome['ok'])) {
            return redirect()->to($redirectUrl)->with('error', (string) ($outcome['error'] ?? 'Không lưu được.'));
        }

        return redirect()->to($redirectUrl)->with('success', (string) ($outcome['message'] ?? 'Đã lưu.'));
    }

    public function prepareRetakeDrafts(int $assessmentId, int $userId): void
    {
        $questions = $this->assessments->readyQuestions($assessmentId);

        if ($questions === []) {
            return;
        }

        $this->drafts->seedForRetake($assessmentId, $userId, $questions);
    }

    public function canManageCourse(int $teacherId, int $courseId): bool
    {
        if ($teacherId <= 0 || $courseId <= 0) {
            return false;
        }

        return Course::query()
            ->where('id', $courseId)
            ->where('teacher_id', $teacherId)
            ->where('status', Course::STATUS_ACTIVE)
            ->where('is_hidden', false)
            ->exists();
    }

    private function gradeStudentAnswer(
        int $courseId,
        int $assessmentId,
        int $userId,
        int $questionId,
        float $pointsEarned,
        ?string $comment
    ): ?string {
        $gate = $this->gradeGate($courseId, $assessmentId, $userId, $questionId);

        if (is_string($gate)) {
            return $gate;
        }

        [$question, $answer] = $gate;
        $maxPoints = $this->scoring->questionPoints($question);

        if (! $answer->saveTeacherPoints($pointsEarned, $maxPoints, $comment)) {
            return 'Không thể lưu điểm. Học viên có thể chưa trả lời câu này.';
        }

        return null;
    }

    /**
     * @return array{error: ?string, complete: bool, message: string, preview_earned?: float}
     */
    private function gradeStudentWordTranslate(
        int $courseId,
        int $assessmentId,
        int $userId,
        int $questionId,
        mixed $rawItemGrades,
        string $comment
    ): array {
        $gate = $this->gradeGate($courseId, $assessmentId, $userId, $questionId);

        if (is_string($gate)) {
            return ['error' => $gate, 'complete' => false, 'message' => $gate];
        }

        [$question, $answer] = $gate;
        if ((string) ($question['question_type'] ?? '') !== 'word_translate') {
            $msg = 'Câu hỏi này không phải dạng dịch từ.';

            return ['error' => $msg, 'complete' => false, 'message' => $msg];
        }

        $items = $this->parser->decodeWordTranslateData($question)['items'] ?? [];
        $itemCount = count($items);
        if ($itemCount <= 0) {
            $msg = 'Câu hỏi chưa có từ để chấm.';

            return ['error' => $msg, 'complete' => false, 'message' => $msg];
        }

        $parsed = $this->grading->parseWordTranslateItemGrades($rawItemGrades, $itemCount, true);
        if ($parsed === null) {
            $msg = 'Vui lòng chọn Đúng hoặc Sai cho từng từ.';

            return ['error' => $msg, 'complete' => false, 'message' => $msg];
        }

        $maxPoints = $this->scoring->questionPoints($question);
        if (! $answer->saveTeacherWordTranslateReview($parsed, $itemCount, $maxPoints, $comment)) {
            $msg = 'Không thể lưu chấm bài dịch từ.';

            return ['error' => $msg, 'complete' => false, 'message' => $msg];
        }

        $complete = $this->parser->isWordTranslateItemReviewComplete($parsed, $itemCount);
        $correctCount = $this->parser->countWordTranslateCorrectItems($parsed);
        $previewEarned = $this->scoring->wordTranslateEarnedPoints($maxPoints, $itemCount, $correctCount);

        return [
            'error' => null,
            'complete' => $complete,
            'preview_earned' => $previewEarned,
            'message' => $complete
                ? 'Đã lưu chấm bài dịch từ.'
                : 'Đã lưu tạm ('.count($parsed).'/'.$itemCount.' từ).',
        ];
    }

    /**
     * @return array{error: ?string, complete: bool, message: string, preview_earned?: float|null}
     */
    private function gradeStudentCompositeItems(
        int $courseId,
        int $assessmentId,
        int $userId,
        int $questionId,
        mixed $rawItemGrades,
        string $comment = ''
    ): array {
        $gate = $this->gradeGate($courseId, $assessmentId, $userId, $questionId);

        if (is_string($gate)) {
            return ['error' => $gate, 'complete' => false, 'message' => $gate];
        }

        [$question, $answer] = $gate;
        $questionType = (string) ($question['question_type'] ?? '');

        if (! in_array($questionType, ['listening', 'phat_am'], true)) {
            $msg = 'Câu hỏi này không phải dạng nghe hiểu hoặc đọc hiểu.';

            return ['error' => $msg, 'complete' => false, 'message' => $msg];
        }

        $maxPoints = $this->scoring->questionPoints($question);
        $items = $this->parser->compositeItemsForRow($question);
        $weights = $this->parser->distributeItemPoints($items, $maxPoints);

        if ($weights === []) {
            $msg = 'Câu hỏi chưa có câu hỏi nhỏ để chấm.';

            return ['error' => $msg, 'complete' => false, 'message' => $msg];
        }

        $existingComment = (string) ($answer->teacher_comment ?? '');
        $state = $this->parser->resolveCompositeItemGradeState(
            $question,
            (string) ($answer->selected_answer ?? $answer->answer_text ?? ''),
            $existingComment,
            $maxPoints
        );
        $parsed = $this->grading->parseCompositeItemGradePayload(
            $rawItemGrades,
            $weights,
            $state['earned'] ?? [],
            $state['parts'] ?? [],
            $state['part_weights'] ?? [],
            true
        );

        $gradedSubCount = 0;
        $partialSum = 0.0;
        foreach ($weights as $idx => $_w) {
            if (array_key_exists($idx, $parsed['earned']) && $parsed['earned'][$idx] !== null) {
                $gradedSubCount++;
                $partialSum += (float) $parsed['earned'][$idx];
            }
        }

        if ($gradedSubCount === 0) {
            $msg = 'Vui lòng nhập điểm cho ít nhất một câu hỏi nhỏ.';

            return ['error' => $msg, 'complete' => false, 'message' => $msg];
        }

        $totalSubCount = count($weights);
        $complete = $gradedSubCount === $totalSubCount;
        $previewEarned = round(max(0.0, min($maxPoints, $partialSum)), 2);

        if (! $answer->saveTeacherCompositeItemReview($question, $parsed['earned'], $maxPoints, $parsed['parts'], $comment, $complete)) {
            $msg = 'Không thể lưu chấm bài. Học viên có thể chưa trả lời câu này.';

            return ['error' => $msg, 'complete' => false, 'message' => $msg];
        }

        return [
            'error' => null,
            'complete' => $complete,
            'preview_earned' => $previewEarned,
            'message' => $complete
                ? 'Đã lưu điểm câu hỏi nhỏ.'
                : 'Đã lưu tạm ('.$gradedSubCount.'/'.$totalSubCount.' câu nhỏ).',
        ];
    }

    /**
     * @return array{0: array<string, mixed>, 1: CourseAssessmentAnswer}|string
     */
    private function gradeGate(int $courseId, int $assessmentId, int $userId, int $questionId): array|string
    {
        $course = Course::query()->find($courseId);

        if ($course === null) {
            return 'Không tìm thấy khóa học.';
        }

        if (! CourseMember::isMemberOf($courseId, $userId)) {
            return 'Học viên không thuộc khóa này.';
        }

        $assessment = CourseAssessment::query()
            ->where('course_id', $courseId)
            ->where('id', $assessmentId)
            ->first();

        if ($assessment === null) {
            return 'Bài kiểm tra không tồn tại.';
        }

        if (! CourseAssessmentAnswer::hasSubmitted($assessmentId, $userId)) {
            return 'Học viên chưa nộp bài.';
        }

        $question = $this->findQuestion($assessmentId, $questionId);

        if ($question === null) {
            return 'Không tìm thấy câu hỏi.';
        }

        $answer = $this->scoring->ensureUnansweredRow($assessmentId, $userId, $question);

        if ($answer === null) {
            return 'Không thể lưu điểm. Học viên có thể chưa trả lời câu này.';
        }

        return [$question, $answer];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findQuestion(int $assessmentId, int $questionId): ?array
    {
        if ($assessmentId <= 0 || $questionId <= 0) {
            return null;
        }

        foreach ($this->assessments->readyQuestions($assessmentId) as $row) {
            if ((int) ($row['id'] ?? 0) === $questionId) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @param  array{complete?: bool, question_earned?: float|null, question_earned_display?: string|null, score_state?: string|null, points_earned?: float|null, points_earned_display?: string|null, pending_manual?: int|null, pending_manual_labels?: list<string>}  $snapshot
     * @return array{ok: bool, error?: string|null, message: string, question_id: int, complete: bool, question_earned: float|null, question_earned_display: string|null, score_state: string|null, points_earned: float|null, points_earned_display: string|null, pending_manual: int|null, pending_manual_labels: list<string>}
     */
    private function gradeOutcome(bool $ok, ?string $error, string $message, int $questionId, array $snapshot = []): array
    {
        return [
            'ok' => $ok,
            'error' => $error,
            'message' => $message,
            'question_id' => $questionId,
            'complete' => ! empty($snapshot['complete']),
            'question_earned' => $snapshot['question_earned'] ?? null,
            'question_earned_display' => $snapshot['question_earned_display'] ?? null,
            'score_state' => $snapshot['score_state'] ?? null,
            'points_earned' => $snapshot['points_earned'] ?? null,
            'points_earned_display' => $snapshot['points_earned_display'] ?? null,
            'pending_manual' => $snapshot['pending_manual'] ?? null,
            'pending_manual_labels' => is_array($snapshot['pending_manual_labels'] ?? null) ? $snapshot['pending_manual_labels'] : [],
        ];
    }

    /**
     * @return array{complete: bool, question_earned: float|null, question_earned_display: string|null, score_state: string|null, points_earned: float|null, points_earned_display: string|null, pending_manual: int|null, pending_manual_labels: list<string>}
     */
    private function gradeSnapshot(int $courseId, int $assessmentId, int $userId, int $questionId): array
    {
        $detail = $this->buildStudentDetail($courseId, $assessmentId, $userId);

        if ($detail === null) {
            return [
                'complete' => false,
                'question_earned' => null,
                'question_earned_display' => null,
                'score_state' => null,
                'points_earned' => null,
                'points_earned_display' => null,
                'pending_manual' => null,
                'pending_manual_labels' => [],
            ];
        }

        $question = null;
        $pendingLabels = [];

        foreach ($detail['questions'] as $idx => $row) {
            $rowId = (int) ($row['id'] ?? 0);
            if ($rowId === $questionId) {
                $question = $row;
            }
            $rowAns = $detail['answerMap'][$rowId] ?? [];
            $rowRaw = (string) ($rowAns['selected_answer'] ?? $rowAns['answer_text'] ?? '');
            if ($this->scoring->questionNeedsTeacherReview($row, $rowRaw) && $this->scoring->resolveEarnedPoints($row, $rowAns) === null) {
                $pendingLabels[] = (string) ($idx + 1);
            }
        }

        $answerRow = $detail['answerMap'][$questionId] ?? [];
        $earned = $question !== null ? $this->scoring->resolveEarnedPoints($question, $answerRow) : null;
        $maxPoints = $question !== null ? $this->scoring->questionPoints($question) : 0.0;
        $result = is_array($detail['result'] ?? null) ? $detail['result'] : [];
        $totalEarned = isset($result['points_earned']) ? (float) $result['points_earned'] : null;

        $scoreState = 'pending';
        if ($earned !== null) {
            if ($earned <= 0.001) {
                $scoreState = 'zero';
            } elseif ($maxPoints > 0 && $earned >= ($maxPoints - 0.01)) {
                $scoreState = 'full';
            } else {
                $scoreState = 'partial';
            }
        }

        return [
            'complete' => trim((string) ($answerRow['teacher_graded_at'] ?? '')) !== '' || $earned !== null,
            'question_earned' => $earned,
            'question_earned_display' => $earned !== null ? $this->grading->formatScoreVi($earned) : '—',
            'score_state' => $scoreState,
            'points_earned' => $totalEarned,
            'points_earned_display' => $totalEarned !== null ? $this->grading->formatScoreVi($totalEarned) : null,
            'pending_manual' => isset($result['pending_manual']) ? (int) $result['pending_manual'] : null,
            'pending_manual_labels' => $pendingLabels,
        ];
    }
}
