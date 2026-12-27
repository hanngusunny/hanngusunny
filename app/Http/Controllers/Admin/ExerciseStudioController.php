<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveProgramAssessmentDrawerRequest;
use App\Models\StudyProgram;
use App\Models\StudyProgramAssessment;
use App\Models\StudyProgramAssessmentQuestion;
use App\Models\StudyProgramKnowledgeReview;
use App\Models\StudyProgramKnowledgeReviewQuestion;
use App\Models\StudyProgramSession;
use App\Models\StudyProgramSessionQuestion;
use App\Services\AdminExerciseStudioService;
use App\Services\AdminProgramWorkspaceService;
use App\Services\ProgramCourseSyncService;
use App\Support\Questions\QuestionParser;
use App\Support\Questions\QuestionUploader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\View\View;

class ExerciseStudioController extends Controller
{
    public function __construct(
        private AdminExerciseStudioService $studio,
        private ProgramCourseSyncService $sync,
    ) {
    }

    public function index(Request $request): View|RedirectResponse
    {
        $programId = $request->query('program') ? (int) $request->query('program') : null;
        $mode = $request->query('mode') ? (string) $request->query('mode') : null;
        $targetId = $request->query('target') ? (int) $request->query('target') : null;
        $group = $request->query('group') ? (string) $request->query('group') : null;

        $payload = $this->studio->buildWorkspace($programId, $mode, $targetId, $group);
        $sessionFlow = $request->boolean('flow') && $mode === 'session';

        if ($sessionFlow && (
            ! $payload['selectedProgram']
            || ! $payload['selectedSession']
            || ($targetId && (int) $payload['selectedSession']->id !== $targetId)
        )) {
            return redirect()->route('admin.programs.index')->with('error', 'Không tìm thấy buổi học để soạn bài tập.');
        }

        return view($sessionFlow ? 'admin.exercises.session-flow' : 'admin.exercises.index', $payload);
    }

    public function saveAssessment(
        SaveProgramAssessmentDrawerRequest $request,
        AdminProgramWorkspaceService $programWorkspace
    ): JsonResponse {
        $programId = (int) $request->input('program_id', 0);
        $program = $programId > 0 ? StudyProgram::query()->find($programId) : null;

        if (! $program) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy chương trình học.'], 404);
        }

        if ($program->isArchived()) {
            return response()->json(['ok' => false, 'message' => 'Chương trình đã lưu trữ — không thể chỉnh sửa.'], 422);
        }

        $result = $programWorkspace->saveExam($program, $request->validated());

        if (! $result['ok']) {
            return response()->json($result, 422);
        }

        $savedId = (int) ($result['exam']['id'] ?? 0);
        $savedKind = (string) ($result['exam']['assessment_kind'] ?? StudyProgramAssessment::KIND_TEST);
        $result['redirect_url'] = route('admin.exercises.index', [
            'program' => $program->id,
            'mode' => $savedKind === StudyProgramAssessment::KIND_EXAM ? 'exam' : 'assessment',
            'target' => $savedId > 0 ? $savedId : null,
        ]);

        return response()->json($result);
    }

    public function listQuestions(Request $request): JsonResponse
    {
        $scope = (string) $request->query('scope', 'session');
        $targetId = (int) $request->query('target_id', 0);
        $group = $this->normalizeGroup((string) $request->query('group', 'post_practice'));

        $resolved = $this->resolveTarget($scope, $targetId);
        if (! $resolved) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy mục bài tập.'], 404);
        }

        [$program, $target] = $resolved;
        $questions = $this->listForTarget($program, $scope, $target, $group);

        return response()->json([
            'ok' => true,
            'archived' => $program->isArchived(),
            'group' => $group,
            'group_label' => AdminExerciseStudioService::SESSION_GROUPS[$group]['label'] ?? 'Bài tập',
            'questions' => $questions,
            'group_counts' => $scope === 'session' ? $this->sessionGroupCounts($target->id) : null,
        ]);
    }

    public function showQuestion(Request $request, string $scope, int $targetId, int $questionId): JsonResponse
    {
        $resolved = $this->resolveTarget($scope, $targetId);
        if (! $resolved) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy mục bài tập.'], 404);
        }

        [$program, $target] = $resolved;
        $question = $this->findQuestion($scope, $target, $questionId);
        if (! $question) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy câu hỏi.'], 404);
        }

        $group = $scope === 'session'
            ? (string) $question->question_group
            : 'post_practice';

        $all = $this->listForTarget($program, $scope, $target, $group);
        $dto = null;
        foreach ($all as $item) {
            if ((int) ($item['id'] ?? 0) === (int) $question->id) {
                $dto = $item;
                break;
            }
        }

        return response()->json([
            'ok' => true,
            'archived' => $program->isArchived(),
            'question' => $dto,
        ]);
    }

    public function saveQuestion(Request $request, string $scope, int $targetId): JsonResponse
    {
        $resolved = $this->resolveTarget($scope, $targetId);
        if (! $resolved) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy mục bài tập.'], 404);
        }

        [$program, $target] = $resolved;
        if ($program->isArchived()) {
            return response()->json(['ok' => false, 'message' => 'Chương trình đã lưu trữ — không thể chỉnh sửa.'], 422);
        }
        if ($scope === 'assessment' && $target instanceof StudyProgramAssessment && $target->isLockedByStudentActivity()) {
            return response()->json(['ok' => false, 'message' => 'Bài thi đã tổ chức hoặc đã có học viên nộp bài — không thể chỉnh sửa câu hỏi.'], 422);
        }

        $group = $scope === 'session'
            ? $this->normalizeGroup((string) $request->input('group', 'post_practice'))
            : 'post_practice';

        $figmaCode = trim((string) $request->input('figma_code', '01'));
        if ($scope === 'session' && $group === 'quiz') {
            $figmaCode = '01';
        }

        $meta = QuestionParser::figmaTypeMeta($figmaCode);
        if (! $meta) {
            return response()->json(['ok' => false, 'message' => 'Dạng câu hỏi không hợp lệ.'], 422);
        }

        $data = $request->input('data', []);
        if (! is_array($data)) {
            $data = [];
        }

        $validation = $this->studio->validateStudioPayload($figmaCode, $data, $group);
        if (! $validation['valid']) {
            return response()->json([
                'ok' => false,
                'message' => $validation['toast'] ?: 'Vui lòng kiểm tra lại các trường đánh dấu đỏ.',
                'errors' => $validation['errors'],
            ], 422);
        }

        $pointsRaw = $request->input('points');
        $points = ($pointsRaw !== null && $pointsRaw !== '' && is_numeric($pointsRaw)) ? (float) $pointsRaw : null;
        $postItem = $this->studio->toQuestionParserPostItem($figmaCode, $data, $points);

        $questionId = (int) $request->input('question_id', 0);
        $isNew = $questionId <= 0;

        if ($scope === 'session') {
            $question = $isNew
                ? StudyProgramSessionQuestion::createEmpty($target->id, $group, $meta['db_type'])
                : StudyProgramSessionQuestion::query()->where('session_id', $target->id)->whereKey($questionId)->first();

            if (! $question) {
                return response()->json(['ok' => false, 'message' => 'Không tìm thấy câu hỏi cần sửa.'], 404);
            }

            $question->updateFromPost($postItem);
            $this->sync->syncSessionQuestions($target->id);
        } elseif ($scope === 'assessment') {
            $sectionKey = trim((string) $request->input('section_key', ''));
            $question = $isNew
                ? StudyProgramAssessmentQuestion::createEmpty($target->id, $meta['db_type'])
                : StudyProgramAssessmentQuestion::query()->where('assessment_id', $target->id)->whereKey($questionId)->first();

            if (! $question) {
                return response()->json(['ok' => false, 'message' => 'Không tìm thấy câu hỏi cần sửa.'], 404);
            }

            if ($sectionKey !== '') {
                $question->section_key = $sectionKey;
                $question->save();
            }

            $question->updateFromPost($postItem);
            $this->sync->syncAssessment($target);
        } else {
            $question = $isNew
                ? StudyProgramKnowledgeReviewQuestion::createEmpty($target->id, $meta['db_type'])
                : StudyProgramKnowledgeReviewQuestion::query()->where('knowledge_review_id', $target->id)->whereKey($questionId)->first();

            if (! $question) {
                return response()->json(['ok' => false, 'message' => 'Không tìm thấy câu hỏi cần sửa.'], 404);
            }

            $question->updateFromPost($postItem);
            $this->sync->syncKnowledgeReview($target);
        }

        $questions = $this->listForTarget($program, $scope, $target, $group);
        $savedDto = null;
        $savedNumber = count($questions);
        foreach ($questions as $item) {
            if ((int) ($item['id'] ?? 0) === (int) $question->id) {
                $savedDto = $item;
                $savedNumber = (int) ($item['number'] ?? $savedNumber);
                break;
            }
        }

        $groupLabel = match ($scope) {
            'assessment' => $target instanceof StudyProgramAssessment ? $target->assessmentKindLabel() : 'Bài kiểm tra',
            'review' => 'Ôn tập kiến thức',
            default => 'Bài tập · '.(AdminExerciseStudioService::SESSION_GROUPS[$group]['label'] ?? 'Sau buổi học'),
        };

        $message = $isNew
            ? "Đã thêm câu {$savedNumber} vào {$groupLabel}."
            : "Đã lưu thay đổi Câu {$savedNumber}.";

        return response()->json([
            'ok' => true,
            'message' => $message,
            'question' => $savedDto,
            'questions' => $questions,
            'group_counts' => $scope === 'session' ? $this->sessionGroupCounts($target->id) : null,
        ]);
    }

    public function deleteQuestion(Request $request, string $scope, int $targetId, int $questionId): JsonResponse
    {
        $resolved = $this->resolveTarget($scope, $targetId);
        if (! $resolved) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy mục bài tập.'], 404);
        }

        [$program, $target] = $resolved;
        if ($program->isArchived()) {
            return response()->json(['ok' => false, 'message' => 'Chương trình đã lưu trữ — không thể xóa.'], 422);
        }
        if ($scope === 'assessment' && $target instanceof StudyProgramAssessment && $target->isLockedByStudentActivity()) {
            return response()->json(['ok' => false, 'message' => 'Bài thi đã tổ chức hoặc đã có học viên nộp bài — không thể xóa câu hỏi.'], 422);
        }

        $question = $this->findQuestion($scope, $target, $questionId);
        if (! $question) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy câu hỏi.'], 404);
        }

        $group = $scope === 'session' ? (string) $question->question_group : 'post_practice';
        $question->delete();

        if ($scope === 'session') {
            $this->sync->syncSessionQuestions($target->id);
        } elseif ($scope === 'assessment') {
            $this->sync->syncAssessment($target);
        } else {
            $this->sync->syncKnowledgeReview($target);
        }

        $questions = $this->listForTarget($program, $scope, $target, $group);

        return response()->json([
            'ok' => true,
            'message' => 'Đã xóa câu hỏi.',
            'questions' => $questions,
            'group_counts' => $scope === 'session' ? $this->sessionGroupCounts($target->id) : null,
        ]);
    }

    public function reorderQuestions(Request $request, string $scope, int $targetId): JsonResponse
    {
        $resolved = $this->resolveTarget($scope, $targetId);
        if (! $resolved) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy mục bài tập.'], 404);
        }

        [$program, $target] = $resolved;
        if ($program->isArchived()) {
            return response()->json(['ok' => false, 'message' => 'Chương trình đã lưu trữ — không thể sắp xếp.'], 422);
        }
        if ($scope === 'assessment' && $target instanceof StudyProgramAssessment && $target->isLockedByStudentActivity()) {
            return response()->json(['ok' => false, 'message' => 'Bài thi đã tổ chức hoặc đã có học viên nộp bài — không thể sắp xếp lại câu hỏi.'], 422);
        }

        $group = $scope === 'session'
            ? $this->normalizeGroup((string) $request->input('group', 'post_practice'))
            : 'post_practice';
        $order = array_values(array_map('intval', (array) $request->input('order', [])));

        if ($scope === 'session') {
            $ids = StudyProgramSessionQuestion::query()
                ->where('session_id', $target->id)
                ->where('question_group', $group)
                ->pluck('id')
                ->map(fn ($v) => (int) $v)
                ->all();
            if ($order === [] || count($order) !== count($ids) || array_diff($ids, $order) !== []) {
                return response()->json(['ok' => false, 'message' => 'Danh sách câu hỏi không khớp.'], 422);
            }
            foreach ($order as $index => $qid) {
                StudyProgramSessionQuestion::query()
                    ->where('session_id', $target->id)
                    ->whereKey($qid)
                    ->update(['sort_order' => $index]);
            }
            $this->sync->syncSessionQuestions($target->id);
        } elseif ($scope === 'assessment') {
            $ids = $target->questions()->pluck('id')->map(fn ($v) => (int) $v)->all();
            if ($order === [] || count($order) !== count($ids) || array_diff($ids, $order) !== []) {
                return response()->json(['ok' => false, 'message' => 'Danh sách câu hỏi không khớp.'], 422);
            }
            foreach ($order as $index => $qid) {
                StudyProgramAssessmentQuestion::query()
                    ->where('assessment_id', $target->id)
                    ->whereKey($qid)
                    ->update(['sort_order' => $index]);
            }
            $this->sync->syncAssessment($target);
        } else {
            $ids = $target->questions()->pluck('id')->map(fn ($v) => (int) $v)->all();
            if ($order === [] || count($order) !== count($ids) || array_diff($ids, $order) !== []) {
                return response()->json(['ok' => false, 'message' => 'Danh sách câu hỏi không khớp.'], 422);
            }
            foreach ($order as $index => $qid) {
                StudyProgramKnowledgeReviewQuestion::query()
                    ->where('knowledge_review_id', $target->id)
                    ->whereKey($qid)
                    ->update(['sort_order' => $index]);
            }
            $this->sync->syncKnowledgeReview($target);
        }

        return response()->json([
            'ok' => true,
            'message' => 'Đã cập nhật thứ tự câu hỏi.',
            'questions' => $this->listForTarget($program, $scope, $target, $group),
        ]);
    }

    public function uploadImage(Request $request, string $scope, int $targetId): JsonResponse
    {
        $resolved = $this->resolveTarget($scope, $targetId);
        if (! $resolved) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy mục bài tập.'], 404);
        }

        [$program] = $resolved;
        if ($program->isArchived()) {
            return response()->json(['ok' => false, 'message' => 'Chương trình đã lưu trữ.'], 422);
        }

        $file = $request->file('image');
        if (! $file instanceof UploadedFile) {
            return response()->json(['ok' => false, 'message' => 'Thiếu tệp ảnh tải lên.'], 422);
        }

        $path = app(QuestionUploader::class)->storePairImage($file);
        if (! $path) {
            return response()->json(['ok' => false, 'message' => 'Ảnh không hợp lệ (chỉ hỗ trợ JPG, PNG, WEBP, GIF ≤ 5 MB).'], 422);
        }

        return response()->json([
            'ok' => true,
            'path' => $path,
            'url' => asset($path),
            'name' => $file->getClientOriginalName() ?: basename($path),
        ]);
    }

    public function uploadAudio(Request $request, string $scope, int $targetId): JsonResponse
    {
        $resolved = $this->resolveTarget($scope, $targetId);
        if (! $resolved) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy mục bài tập.'], 404);
        }

        [$program] = $resolved;
        if ($program->isArchived()) {
            return response()->json(['ok' => false, 'message' => 'Chương trình đã lưu trữ.'], 422);
        }

        $file = $request->file('audio');
        if (! $file instanceof UploadedFile) {
            return response()->json(['ok' => false, 'message' => 'Thiếu tệp nghe tải lên.'], 422);
        }

        $path = app(QuestionUploader::class)->storeListeningAudio($file);
        if (! $path) {
            return response()->json(['ok' => false, 'message' => 'Tệp nghe không hợp lệ (chỉ hỗ trợ MP3, M4A · tối đa 20 MB).'], 422);
        }

        return response()->json([
            'ok' => true,
            'path' => $path,
            'url' => asset($path),
            'name' => $file->getClientOriginalName() ?: basename($path),
        ]);
    }

    private function normalizeGroup(string $group): string
    {
        return array_key_exists($group, AdminExerciseStudioService::SESSION_GROUPS)
            ? $group
            : 'post_practice';
    }

    /**
     * @return ?array{0: StudyProgram, 1: StudyProgramSession|StudyProgramAssessment|StudyProgramKnowledgeReview}
     */
    private function resolveTarget(string $scope, int $targetId): ?array
    {
        if ($targetId <= 0) {
            return null;
        }

        if ($scope === 'session') {
            $session = StudyProgramSession::query()->with('program')->find($targetId);

            return $session?->program ? [$session->program, $session] : null;
        }

        if ($scope === 'assessment') {
            $assessment = StudyProgramAssessment::query()->with('program')->find($targetId);

            return $assessment?->program ? [$assessment->program, $assessment] : null;
        }

        if ($scope === 'review') {
            $review = StudyProgramKnowledgeReview::query()->with('program')->find($targetId);

            return $review?->program ? [$review->program, $review] : null;
        }

        return null;
    }

    private function findQuestion(
        string $scope,
        StudyProgramSession|StudyProgramAssessment|StudyProgramKnowledgeReview $target,
        int $questionId
    ): StudyProgramSessionQuestion|StudyProgramAssessmentQuestion|StudyProgramKnowledgeReviewQuestion|null {
        if ($scope === 'session') {
            return StudyProgramSessionQuestion::query()->where('session_id', $target->id)->whereKey($questionId)->first();
        }

        if ($scope === 'assessment') {
            return StudyProgramAssessmentQuestion::query()->where('assessment_id', $target->id)->whereKey($questionId)->first();
        }

        return StudyProgramKnowledgeReviewQuestion::query()->where('knowledge_review_id', $target->id)->whereKey($questionId)->first();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listForTarget(
        StudyProgram $program,
        string $scope,
        StudyProgramSession|StudyProgramAssessment|StudyProgramKnowledgeReview $target,
        string $group
    ): array {
        if ($scope === 'session') {
            /** @var StudyProgramSession $target */
            return $this->studio->listSessionQuestions($program, $target, $group);
        }

        if ($scope === 'assessment') {
            /** @var StudyProgramAssessment $target */
            return $this->studio->listAssessmentQuestions($program, $target);
        }

        /** @var StudyProgramKnowledgeReview $target */
        return $this->studio->listReviewQuestions($program, $target);
    }

    /**
     * @return array{pre: int, post_practice: int, review: int, quiz: int}
     */
    private function sessionGroupCounts(int $sessionId): array
    {
        $rows = StudyProgramSessionQuestion::query()
            ->selectRaw('question_group, COUNT(*) as cnt')
            ->where('session_id', $sessionId)
            ->groupBy('question_group')
            ->pluck('cnt', 'question_group');

        return [
            'pre' => (int) ($rows['pre'] ?? 0),
            'post_practice' => (int) ($rows['post_practice'] ?? 0),
            'review' => (int) ($rows['review'] ?? 0),
            'quiz' => (int) ($rows['quiz'] ?? 0),
        ];
    }
}
