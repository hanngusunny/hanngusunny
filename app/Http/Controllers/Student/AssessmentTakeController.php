<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\StudyProgramAssessment;
use App\Services\AssessmentAttemptService;
use App\Services\AssessmentDraftService;
use App\Services\AssessmentSubmissionService;
use App\Services\AssessmentTakePageService;
use App\Services\StudentAssessmentService;
use App\Services\StudentCourseNavService;
use App\Support\PwaClient;
use App\Support\StudentQuizGrader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AssessmentTakeController extends Controller
{
    public function __construct(
        private StudentAssessmentService $assessments,
        private AssessmentAttemptService $attempts,
        private AssessmentDraftService $drafts,
        private AssessmentSubmissionService $submissions,
        private AssessmentTakePageService $pages,
        private StudentQuizGrader $grader,
        private StudentCourseNavService $nav,
    ) {
    }

    public function show(Request $request, int $id): View|RedirectResponse
    {
        $page = $this->pages->resolve($id, (int) $request->user()->id);

        if ($page['status'] === 'missing') {
            return redirect()->to($this->listUrl($request))->with('error', $page['message'] ?? '');
        }

        if ($page['status'] === 'closed') {
            return redirect()->to($this->listUrl($request))->with('error', $page['message'] ?? '');
        }

        if ($page['status'] === 'autosubmit') {
            return redirect()->to($this->showUrl($request, $id))
                ->with('info', $page['message'] ?? '');
        }

        $assessmentData = is_array($page['data']['assessment'] ?? null) ? $page['data']['assessment'] : null;
        $isExam = ($assessmentData['assessment_kind'] ?? StudyProgramAssessment::KIND_TEST) === StudyProgramAssessment::KIND_EXAM;

        return view('student.assessment-show', array_merge($page['data'] ?? [], [
            'startAction' => route('student.assessment.start', $id),
            'submitAction' => route('student.assessment.submit', $id),
            'autosaveUrl' => route('student.assessment.autosave', $id),
            'hubUrl' => $this->listUrl($request, $assessmentData),
            'activeNav' => $isExam ? 'assessments' : 'course',
            'isExamKind' => $isExam,
            'navService' => $this->nav,
        ]));
    }

    public function start(Request $request, int $id): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        $context = $this->assessments->resolveForStudent($id, $userId);
        $redirectUrl = $this->showUrl($request, $id, '#assessment-quiz');

        if ($context === null) {
            return redirect()->to($this->listUrl($request))
                ->with('error', 'Không tìm thấy bài thi hoặc bài kiểm tra.');
        }

        $isExam = $context['assessment']->isExam();
        $kindLower = $isExam ? 'bài thi' : 'bài kiểm tra';
        $kindUpper = $isExam ? 'Bài thi' : 'Bài kiểm tra';

        $questions = $this->assessments->readyQuestions($id);
        $assessment = $this->assessments->enrichForStudent($context['assessment'], $userId, $questions);
        $hasSubmitted = ! empty($assessment['has_submitted']);
        $allowRetake = ! empty($assessment['allow_retake']);
        $canRetakeByLimit = ! empty($assessment['can_retake_by_limit']);
        $canRetake = $allowRetake || $canRetakeByLimit;

        if ($hasSubmitted && ! $canRetake) {
            return redirect()->to($redirectUrl)
                ->with('error', 'Bạn đã nộp '.$kindLower.' này và đã hết số lần làm cho phép.');
        }

        if (! $this->assessments->canStartAssessment($context['assessment'], $hasSubmitted, $canRetake, $questions)) {
            $display = $this->assessments->studentDisplay($assessment);
            $timeHint = ! empty($display['hasSchedule']) && ! empty($display['timeLabel'])
                ? ' '.$kindUpper.' chỉ mở trong khung giờ '.$display['timeLabel'].'.'
                : '';

            return redirect()->to($redirectUrl)
                ->with('error', 'Chưa tới giờ hoặc đã hết thời gian làm bài.'.$timeHint);
        }

        if ($questions === []) {
            return redirect()->to($redirectUrl)->with('error', $kindUpper.' chưa có câu hỏi.');
        }

        $hasTimeLimit = $this->attempts->hasTimeLimit($assessment);

        if ($this->attempts->isQuizStarted($id, $userId, $hasTimeLimit)) {
            return redirect()->to($redirectUrl);
        }

        $resetExisting = $canRetake && $hasSubmitted;

        if ($canRetake && $hasSubmitted) {
            $this->drafts->seedForRetake($id, $userId, $questions);
        }

        if (! $this->attempts->startQuiz($id, $userId, $assessment, $resetExisting)) {
            return redirect()->to($redirectUrl)->with('error', 'Không thể bắt đầu làm bài. Thử lại sau.');
        }

        $message = $hasTimeLimit
            ? 'Đồng hồ đã bắt đầu — bạn có '.(int) ($assessment['duration_minutes'] ?? 0).' phút để hoàn thành bài.'
            : 'Bắt đầu làm bài — chúc bạn làm tốt!';

        return redirect()->to($redirectUrl)->with('success', $message);
    }

    public function submit(Request $request, int $id): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        $context = $this->assessments->resolveForStudent($id, $userId);
        $redirectUrl = $this->showUrl($request, $id);

        if ($context === null) {
            return redirect()->to($this->listUrl($request))
                ->with('error', 'Không tìm thấy bài thi hoặc bài kiểm tra.');
        }

        $isExam = $context['assessment']->isExam();
        $kindLower = $isExam ? 'bài thi' : 'bài kiểm tra';
        $kindUpper = $isExam ? 'Bài thi' : 'Bài kiểm tra';

        $questions = $this->assessments->readyQuestions($id);
        $assessment = $this->assessments->enrichForStudent($context['assessment'], $userId, $questions);
        $canRetake = ! empty($assessment['allow_retake']) || ! empty($assessment['can_retake_by_limit']);

        if (! empty($assessment['has_submitted']) && ! $canRetake) {
            return redirect()->to($redirectUrl)
                ->with('error', 'Bạn đã nộp '.$kindLower.' này và đã hết số lần làm cho phép.');
        }

        $fullscreenViolated = $isExam && $request->input('fullscreen_violated') === '1';
        $timedOut = $this->attempts->shouldTreatAsTimedOut(
            $assessment,
            $request->input('timed_out') === '1' || $fullscreenViolated
        );

        if ($this->attempts->isSubmitWindowClosed($assessment, $timedOut)) {
            return redirect()->to($redirectUrl)
                ->with('error', 'Không thể nộp bài — đã hết thời gian làm bài hoặc '.$kindLower.' chưa mở.');
        }

        if ($questions === []) {
            return redirect()->to($redirectUrl)->with('error', $kindUpper.' chưa có câu hỏi.');
        }

        $submitError = $this->attempts->validateSubmit($id, $userId, $assessment, $timedOut, $fullscreenViolated);

        if ($submitError !== null) {
            return redirect()->to($redirectUrl)->with('error', $submitError);
        }

        $parsed = $this->submissions->sanitizeEssayAnswers(
            $this->drafts->mergeIncomingAnswers(
                $this->grader->parsePostedAnswers($request->input('answers')),
                $questions,
                $id,
                $userId
            ),
            $questions
        );

        $wasRetake = ! empty($assessment['has_submitted']) && $canRetake;

        try {
            $result = $this->submissions->saveSubmission($id, $userId, $parsed, $questions, [
                'allowPartial' => true,
                'fillUnanswered' => true,
            ]);
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === 'already_submitted') {
                return redirect()->to($redirectUrl)
                    ->with('error', 'Bạn đã nộp '.$kindLower.' này và không thể làm lại.');
            }

            if ($e->getMessage() === 'empty_submission') {
                if ($fullscreenViolated) {
                    return redirect()->to($redirectUrl)
                        ->with('error', 'Hệ thống đã tự động dừng bài thi do thoát chế độ toàn màn hình quá 10 giây nhưng chưa lưu được câu trả lời. Hãy liên hệ giáo viên.');
                }

                if ($timedOut) {
                    return redirect()->to($redirectUrl)
                        ->with('error', 'Đã hết thời gian làm bài nhưng chưa lưu được câu trả lời. Hãy liên hệ giáo viên.');
                }

                return redirect()->to($redirectUrl)
                    ->with('error', 'Không có câu trả lời hợp lệ để nộp. Vui lòng trả lời ít nhất một câu.');
            }

            if ($e->getMessage() === 'submission_failed') {
                return redirect()->to($redirectUrl)
                    ->with('error', 'Không thể lưu bài nộp. Vui lòng thử lại.');
            }

            throw $e;
        }

        $this->attempts->clearAfterSubmit($id, $userId);

        $isAutoGradedNow = (int) ($result['pending_manual'] ?? 0) === 0
            && (int) ($result['manual_total'] ?? 0) === 0;
        $tail = $isAutoGradedNow
            ? 'Kết quả đã được chấm tự động.'
            : 'Giáo viên sẽ chấm và công bố kết quả.';

        $message = $fullscreenViolated
            ? 'Hệ thống đã tự động nộp bài thi do thoát chế độ toàn màn hình quá 10 giây. '.$tail
            : ($timedOut
                ? 'Đã hết thời gian làm bài — hệ thống đã tự nộp '.$kindLower.'. '.$tail
                : ($wasRetake
                    ? 'Đã nộp bài làm lại. '.$tail
                    : ($isAutoGradedNow
                        ? 'Đã nộp '.$kindLower.'. Kết quả đã được chấm tự động.'
                        : 'Đã nộp '.$kindLower.'. Giáo viên đã được thông báo và sẽ chấm bài sớm.')));

        return redirect()->to($redirectUrl)->with('success', $message);
    }

    public function autosave(Request $request, int $id): JsonResponse
    {
        $fail = function (string $message, int $status = 422): JsonResponse {
            return response()->json([
                'ok' => false,
                'error' => $message,
            ], $status);
        };

        $userId = (int) $request->user()->id;
        $context = $this->assessments->resolveForStudent($id, $userId);

        if ($context === null) {
            return $fail('Không tìm thấy bài thi hoặc bài kiểm tra.', 404);
        }

        $kindLower = $context['assessment']->isExam() ? 'bài thi' : 'bài kiểm tra';

        $questions = $this->assessments->readyQuestions($id);
        $assessment = $this->assessments->enrichForStudent($context['assessment'], $userId, $questions);
        $canRetake = ! empty($assessment['allow_retake']) || ! empty($assessment['can_retake_by_limit']);

        if (! empty($assessment['has_submitted']) && ! $canRetake) {
            return $fail('Bạn đã nộp '.$kindLower.' này.');
        }

        if (empty($assessment['is_takeable']) && empty($assessment['quiz_started'])) {
            return $fail('Không thể lưu — '.$kindLower.' chưa mở hoặc đã hết giờ.');
        }

        if (! $this->attempts->isQuizStarted($id, $userId, $this->attempts->hasTimeLimit($assessment))) {
            return $fail('Bạn chưa bắt đầu làm bài.');
        }

        $rawAnswers = $request->input('answers');
        $parsed = $this->submissions->sanitizeEssayAnswers(
            $this->grader->parsePostedAnswers($rawAnswers),
            $questions
        );
        $questionId = (int) ($request->input('question_id') ?: 0);

        if ($questionId <= 0 && count($parsed) === 1) {
            $questionId = (int) array_key_first($parsed);
        }

        $knownIds = [];

        foreach ($questions as $question) {
            $knownIds[(int) ($question['id'] ?? 0)] = true;
        }

        if ($questionId <= 0 || empty($knownIds[$questionId])) {
            return $fail('Không tìm thấy câu hỏi.');
        }

        $value = trim((string) ($parsed[$questionId] ?? ''));
        $isExplicitClear = $request->boolean('clear')
            || (is_array($rawAnswers) && array_key_exists($questionId, $rawAnswers) && $value === '');

        if ($value === '') {
            if ($isExplicitClear) {
                $this->drafts->deleteQuestion($id, $userId, $questionId);

                return response()->json([
                    'ok' => true,
                    'cleared' => true,
                    'message' => 'Đã xóa câu trả lời nháp',
                    'question_id' => $questionId,
                ]);
            }

            return $fail('Chưa có nội dung để lưu.');
        }

        if (! $this->drafts->saveQuestion($id, $userId, $questionId, $value, $questions)) {
            return $fail('Không lưu được câu trả lời.');
        }

        return response()->json([
            'ok' => true,
            'message' => 'Đã lưu',
            'question_id' => $questionId,
        ]);
    }

    private function hubUrl(Request $request, ?array $assessment = null): string
    {
        $levelId = max(0, (int) $request->query('trinh-do', 0));

        if ($levelId <= 0) {
            $levelId = $this->nav->resolveActiveLevelId((int) $request->user()->id);
        }

        $buoi = trim((string) $request->query('buoi', ''));
        $isExam = $assessment !== null
            && (string) ($assessment['assessment_kind'] ?? StudyProgramAssessment::KIND_TEST) === StudyProgramAssessment::KIND_EXAM;

        if ($assessment !== null && ! $isExam) {
            return $this->nav->courseAssessmentsUrl($levelId, $buoi !== '' ? $buoi : null);
        }

        return $this->nav->assessmentsPageUrl($levelId, $buoi !== '' ? $buoi : null);
    }

    private function listUrl(Request $request, ?array $assessment = null): string
    {
        return $this->shouldReturnToPwa($request)
            ? route('pwa.assessments')
            : $this->hubUrl($request, $assessment);
    }

    private function showUrl(Request $request, int $id, string $hash = ''): string
    {
        $url = $this->shouldReturnToPwa($request)
            ? route('pwa.assessments.show', $id)
            : route('student.assessment.show', $id);

        return $hash !== '' ? $url.$hash : $url;
    }

    private function shouldReturnToPwa(Request $request): bool
    {
        return PwaClient::active($request);
    }
}
