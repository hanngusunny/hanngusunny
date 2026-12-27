<?php

namespace App\Services;

use App\Models\CourseAssessment;
use App\Models\CourseAssessmentAnswer;
use App\Models\CourseAssessmentSubmission;
use App\Models\StudyProgramLevel;

class AssessmentTakePageService
{
    public function __construct(
        private StudentAssessmentService $assessments,
        private AssessmentDraftService $drafts,
        private AssessmentSubmissionService $submissions,
        private AssessmentFlowService $flow,
        private StudentCourseNavService $nav,
    ) {
    }

    /**
     * @return array{
     *   status: 'ok'|'missing'|'closed'|'autosubmit',
     *   message?: string,
     *   data?: array<string, mixed>
     * }
     */
    public function resolve(int $id, int $userId): array
    {
        $context = $this->assessments->resolveForStudent($id, $userId);

        if ($context === null) {
            return [
                'status' => 'missing',
                'message' => 'Không tìm thấy bài thi / bài kiểm tra hoặc bạn không thuộc khóa học này.',
            ];
        }

        $isExam = $context['assessment']->isExam();
        $kindLower = $isExam ? 'bài thi' : 'bài kiểm tra';
        $kindUpper = $isExam ? 'Bài thi' : 'Bài kiểm tra';

        $questions = $this->assessments->readyQuestions($id);
        $assessment = $this->assessments->enrichForStudent($context['assessment'], $userId, $questions);
        $display = $this->assessments->studentDisplay($assessment);

        if (! $this->assessments->canStudentOpenPage($assessment)) {
            $timeHint = ! empty($display['hasSchedule']) && ! empty($display['timeLabel'])
                ? ' '.$kindUpper.' mở lúc '.$display['timeLabel'].'.'
                : '';

            return [
                'status' => 'closed',
                'message' => $kindUpper.' chưa mở.'.$timeHint,
            ];
        }

        $submitted = ! empty($assessment['has_submitted']);
        $allowRetake = ! empty($assessment['allow_retake']);
        $canRetakeByLimit = ! empty($assessment['can_retake_by_limit']);

        if (
            (! $submitted || $allowRetake || $canRetakeByLimit)
            && $this->flow->autoSubmitExpiredIfNeeded(
                $assessment,
                $id,
                $userId,
                $questions,
                $submitted,
                $allowRetake || $canRetakeByLimit
            )
        ) {
            $autoGradedNow = CourseAssessmentSubmission::isGraded($id, $userId);

            return [
                'status' => 'autosubmit',
                'message' => $autoGradedNow
                    ? 'Đã hết thời gian làm bài — hệ thống đã tự nộp '.$kindLower.' và chấm điểm tự động.'
                    : 'Đã hết thời gian làm bài — hệ thống đã tự nộp '.$kindLower.'. Giáo viên sẽ chấm và công bố kết quả.',
            ];
        }

        $showResults = ! empty($assessment['results_visible']);
        $pendingReview = $submitted && ! $showResults && empty($assessment['is_takeable']);
        $answerMap = ($submitted && $showResults) ? CourseAssessmentAnswer::mapForUser($id, $userId) : [];
        $result = $showResults ? $this->submissions->buildResult($questions, $answerMap) : null;
        $levelTitle = $this->resolveLevelTitle($userId, (int) ($context['course']->program_id ?? 0));

        return [
            'status' => 'ok',
            'data' => [
                'course' => $context['course'],
                'assessment' => $assessment,
                'display' => $display,
                'phaseLabels' => CourseAssessment::studentPhaseLabels(),
                'questions' => $questions,
                'answerMap' => $answerMap,
                'submitted' => $showResults,
                'hasSubmitted' => $submitted,
                'pendingReview' => $pendingReview,
                'isGraded' => ! empty($assessment['is_graded']),
                'allowRetake' => $allowRetake,
                'canRetakeByLimit' => $canRetakeByLimit,
                'attemptsUsed' => (int) ($assessment['attempts_used'] ?? 0),
                'result' => $result,
                'submissionMeta' => CourseAssessmentSubmission::getForStudent($id, $userId),
                'teacherName' => trim((string) ($context['course']->teacher?->name ?? '')),
                'levelTitle' => $levelTitle,
                'draftAnswers' => $this->drafts->answersForTakeForm($id, $userId, $questions, $submitted, $allowRetake || $canRetakeByLimit),
            ],
        ];
    }

    private function resolveLevelTitle(int $userId, int $programId): string
    {
        $levelId = $this->nav->resolveActiveLevelId($userId);

        if ($levelId > 0) {
            $level = StudyProgramLevel::query()->find($levelId);
            if ($level !== null && ($programId <= 0 || (int) $level->program_id === $programId)) {
                return trim((string) $level->title);
            }
        }

        if ($programId > 0) {
            $firstLevel = StudyProgramLevel::query()
                ->where('program_id', $programId)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->first();

            if ($firstLevel !== null) {
                return trim((string) $firstLevel->title);
            }
        }

        return '';
    }
}
