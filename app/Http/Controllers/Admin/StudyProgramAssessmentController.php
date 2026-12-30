<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\ManagesStudyPrograms;
use App\Http\Controllers\Controller;
use App\Models\StudyProgramAssessment;
use App\Models\StudyProgramAssessmentQuestion;
use App\Models\CourseAssessment;
use App\Models\CourseAssessmentSlot;
use Illuminate\Support\Facades\DB;
use App\Services\ProgramCourseSyncService;
use App\Support\Questions\QuestionParser;
use App\Support\Questions\QuestionUploader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudyProgramAssessmentController extends Controller
{
    use ManagesStudyPrograms;

    public function __construct(private ProgramCourseSyncService $sync)
    {
    }

    public function store(Request $request, int $id): RedirectResponse
    {
        $program = $this->findProgram($id);

        if (! $program) {
            return redirect()->route('admin.programs.index')->with('error', 'Không tìm thấy chương trình.');
        }

        if ($program->isArchived()) {
            return $this->archivedRedirect($program);
        }

        $data = $this->validateMeta($request);
        $kind = $data['assessment_kind'] ?? StudyProgramAssessment::KIND_TEST;
        if ($kind === StudyProgramAssessment::KIND_EXAM) {
            $examCount = $program->assessments()->where('assessment_kind', StudyProgramAssessment::KIND_EXAM)->count();
            if ($examCount >= \App\Services\AdminProgramWorkspaceService::MAX_EXAMS_PER_PROGRAM) {
                return back()->with('error', 'Đã đủ '.\App\Services\AdminProgramWorkspaceService::MAX_EXAMS_PER_PROGRAM.' bài thi trong chương trình.');
            }
        }
        $assessment = $program->assessments()->create([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'duration_minutes' => $data['duration_minutes'] ?? null,
            'assessment_kind' => $kind,
            'sort_order' => ((int) $program->assessments()->max('sort_order')) + 1,
        ]);

        $this->sync->syncAssessment($assessment);

        return redirect()
            ->route('admin.programs.assessments.show', [$program->id, $assessment->id])
            ->with('success', 'Đã tạo bài kiểm tra.');
    }

    public function update(Request $request, int $id, int $assessmentId): RedirectResponse
    {
        [$program, $assessment] = $this->pair($id, $assessmentId);

        if (! $program || ! $assessment) {
            return redirect()->route('admin.programs.index')->with('error', 'Không tìm thấy bài kiểm tra.');
        }

        if ($program->isArchived()) {
            return $this->archivedRedirect($program);
        }

        $meta = $this->validateMeta($request);
        if (($meta['assessment_kind'] ?? null) === StudyProgramAssessment::KIND_EXAM && ! $assessment->isExam()) {
            $otherExams = $program->assessments()
                ->where('assessment_kind', StudyProgramAssessment::KIND_EXAM)
                ->where('id', '!=', $assessment->id)
                ->count();
            if ($otherExams >= \App\Services\AdminProgramWorkspaceService::MAX_EXAMS_PER_PROGRAM) {
                return back()->with('error', 'Đã đủ '.\App\Services\AdminProgramWorkspaceService::MAX_EXAMS_PER_PROGRAM.' bài thi trong chương trình.');
            }
        }

        $assessment->update($meta);
        $this->sync->syncAssessment($assessment);

        return redirect()
            ->route('admin.programs.show', ['id' => $program->id, 'tab' => 'assessments'])
            ->with('success', 'Đã lưu bài kiểm tra.');
    }

    public function destroy(int $id, int $assessmentId): RedirectResponse
    {
        [$program, $assessment] = $this->pair($id, $assessmentId);

        if (! $program || ! $assessment) {
            return redirect()->route('admin.programs.index')->with('error', 'Không tìm thấy bài kiểm tra.');
        }

        if ($program->isArchived()) {
            return $this->archivedRedirect($program);
        }

        DB::transaction(function () use ($assessment): void {
            CourseAssessment::query()
                ->where('program_assessment_id', $assessment->id)
                ->where(static function ($q): void {
                    $q->whereHas('submissions')->orWhereHas('answers');
                })
                ->update(['program_assessment_id' => null]);

            $assessment->delete();
        });

        return redirect()
            ->route('admin.programs.show', ['id' => $program->id, 'tab' => 'assessments'])
            ->with('success', 'Đã xóa bài kiểm tra.');
    }

    public function reorder(Request $request, int $id): JsonResponse
    {
        $program = $this->findProgram($id);

        if (! $program || $program->isArchived()) {
            return $this->jsonError('Không thể sắp xếp.');
        }

        $order = array_map('intval', (array) $request->input('order', []));
        $ids = $program->assessments()->pluck('id')->map(fn ($v) => (int) $v)->all();

        if ($order === [] || count($order) !== count($ids) || array_diff($ids, $order) !== []) {
            return $this->jsonError('Danh sách bài kiểm tra không khớp.');
        }

        foreach ($order as $index => $assessmentId) {
            StudyProgramAssessment::query()->where('program_id', $program->id)->whereKey($assessmentId)->update(['sort_order' => $index]);
        }

        $this->sync->reconcileAssessments($program->id);

        return response()->json(['ok' => true]);
    }

    public function show(int $id, int $assessmentId): View|RedirectResponse
    {
        [$program, $assessment] = $this->pair($id, $assessmentId);

        if (! $program || ! $assessment) {
            return redirect()->route('admin.programs.index')->with('error', 'Không tìm thấy bài kiểm tra.');
        }

        $assessment->load('questions');
        $programCourses = $program->courses()
            ->where('status', '!=', \App\Models\Course::STATUS_CANCELLED)
            ->orderBy('title')
            ->get();
        foreach ($programCourses as $pc) {
            $this->sync->ensureMissingAssessmentsForCourse((int) $pc->id, (int) $program->id);
        }

        $courseAssessments = CourseAssessment::query()
            ->where('program_assessment_id', $assessment->id)
            ->with(['course', 'slots'])
            ->withCount('submissions')
            ->get();
        $courseAssessment = $courseAssessments->firstWhere('course_id', (int) request()->query('course_id'))
            ?? $courseAssessments->firstWhere('is_selected', true)
            ?? $courseAssessments->first();

        $caByCourseId = $courseAssessments->keyBy('course_id');
        $examClassOptions = $programCourses->map(static function (\App\Models\Course $c) use ($caByCourseId): array {
            /** @var ?CourseAssessment $ca */
            $ca = $caByCourseId->get($c->id);
            $slots = $ca ? $ca->completeSlots()->sortBy(static fn ($s) => $s->dateForInput().' '.$s->start_time)->values() : collect();
            $first = $slots->first();
            $last = $slots->last();
            $openDate = $first?->dateForInput() ?: ($ca?->dateForInput() ?? '');
            $closeDate = $last?->dateForInput() ?: $openDate;
            $openTime = $first ? substr((string) $first->start_time, 0, 5) : ($ca ? $ca->timeForInput($ca->start_time) : '');
            $closeTime = $last ? substr((string) $last->end_time, 0, 5) : ($ca ? $ca->timeForInput($ca->end_time) : '');
            $phase = $ca ? $ca->timePhase() : 'unscheduled';
            $isSelected = $ca ? ((bool) $ca->is_selected || $slots->isNotEmpty()) : false;
            $isTaken = $ca && $isSelected && ((int) ($ca->submissions_count ?? 0) > 0 || $phase === 'closed');

            return [
                'course_id' => (int) $c->id,
                'code' => $c->publicCode(),
                'title' => (string) $c->title,
                'label' => $c->publicCode().' · '.(string) $c->title,
                'is_selected' => $isSelected,
                'is_taken' => $isTaken,
                'open_date' => $openDate,
                'open_time' => $openTime,
                'close_date' => $closeDate,
                'close_time' => $closeTime,
            ];
        })->values()->all();

        $anyClassTaken = collect($examClassOptions)->contains('is_taken', true);
        $sections = $assessment->decodedSections();

        // Older questions were stored without a section. Keep them visible in
        // the first part so existing exams are not silently orphaned.
        $firstSectionId = $sections[0]['id'] ?? null;
        $sectionQuestions = [];
        foreach ($sections as $section) {
            $sectionQuestions[$section['id']] = collect();
        }
        foreach ($assessment->questions as $question) {
            $sectionKey = trim((string) $question->section_key);
            if (! isset($sectionQuestions[$sectionKey]) && $firstSectionId !== null) {
                $sectionKey = $firstSectionId;
            }
            if (isset($sectionQuestions[$sectionKey])) {
                $sectionQuestions[$sectionKey]->push($question);
            }
        }

        $studioQuestions = app(\App\Services\AdminExerciseStudioService::class)
            ->listAssessmentQuestions($program, $assessment);

        return view('admin.programs.assessment', [
            'program' => $program,
            'assessment' => $assessment,
            'sections' => $sections,
            'sectionQuestions' => $sectionQuestions,
            'studioQuestions' => $studioQuestions,
            'courseAssessment' => $courseAssessment,
            'examClassOptions' => $examClassOptions,
            'anyClassTaken' => $anyClassTaken,
            'typeLabels' => QuestionParser::TYPE_LABELS,
            'questionTypes' => $this->extendedQuestionTypes(),
        ]);
    }

    public function updateExamDetails(Request $request, int $id, int $assessmentId): JsonResponse
    {
        [$program, $assessment] = $this->pair($id, $assessmentId);
        if (! $program || ! $assessment || $program->isArchived()) {
            return response()->json(['ok' => false, 'message' => 'Không thể cập nhật thông tin bài thi.'], 422);
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:255'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:600'],
            'preparation_notes' => ['nullable', 'string', 'max:2000'],
            'important_notes' => ['nullable', 'string', 'max:500'],
            'schedules' => ['nullable', 'array'],
            'schedules.*.course_id' => ['required', 'integer', 'min:1'],
            'schedules.*.open_date' => ['required', 'date_format:Y-m-d'],
            'schedules.*.open_time' => ['required', 'date_format:H:i'],
            'schedules.*.close_date' => ['required', 'date_format:Y-m-d'],
            'schedules.*.close_time' => ['required', 'date_format:H:i'],
        ]);

        $existingMap = CourseAssessment::query()
            ->where('program_assessment_id', $assessment->id)
            ->with(['slots'])
            ->withCount('submissions')
            ->get()
            ->keyBy('course_id');

        $takenIds = [];
        foreach ($existingMap as $cid => $ca) {
            $isSel = (bool) $ca->is_selected || $ca->completeSlots()->isNotEmpty();
            if ($isSel && ((int) ($ca->submissions_count ?? 0) > 0 || $ca->timePhase() === 'closed')) {
                $takenIds[] = (int) $cid;
            }
        }
        $anyTaken = $takenIds !== [];

        $validCourseIds = $program->courses()
            ->where('status', '!=', \App\Models\Course::STATUS_CANCELLED)
            ->pluck('id')
            ->map(static fn ($v): int => (int) $v)
            ->all();

        $rawSchedules = is_array($data['schedules'] ?? null) ? $data['schedules'] : [];
        $normalizedSchedules = [];
        foreach ($rawSchedules as $row) {
            $cid = (int) $row['course_id'];
            if (! in_array($cid, $validCourseIds, true)) {
                return response()->json(['ok' => false, 'message' => 'Có lớp học không thuộc chương trình này.'], 422);
            }
            if (in_array($cid, $takenIds, true)) {
                $normalizedSchedules[$cid] = ['locked' => true];
                continue;
            }
            $openAt = strtotime($row['open_date'].' '.$row['open_time']);
            $closeAt = strtotime($row['close_date'].' '.$row['close_time']);
            if ($openAt === false || $closeAt === false || $closeAt <= $openAt) {
                return response()->json(['ok' => false, 'message' => 'Thời gian đóng phải sau thời gian mở.'], 422);
            }
            $openDay = new \DateTimeImmutable($row['open_date']);
            $closeDay = new \DateTimeImmutable($row['close_date']);
            $days = (int) $openDay->diff($closeDay)->format('%a');
            if ($days > 30) {
                return response()->json(['ok' => false, 'message' => 'Khung giờ mở bài thi tối đa 30 ngày.'], 422);
            }
            $normalizedSchedules[$cid] = [
                'locked' => false,
                'open_day' => $openDay,
                'open_time' => $row['open_time'].':00',
                'close_time' => $row['close_time'].':00',
                'days' => $days,
            ];
        }

        foreach ($takenIds as $tid) {
            if (! isset($normalizedSchedules[$tid])) {
                return response()->json(['ok' => false, 'message' => 'Không thể bỏ lớp đã thi khỏi bài thi.'], 422);
            }
        }

        $nextDuration = $anyTaken ? (int) $assessment->duration_minutes : (int) $data['duration_minutes'];
        $updateFields = [
            'title' => trim($data['title']),
            'duration_minutes' => $nextDuration,
        ];
        if (array_key_exists('preparation_notes', $data)) {
            $prepVal = trim((string) ($data['preparation_notes'] ?? ''));
            $updateFields['preparation_notes'] = $prepVal !== '' ? $prepVal : null;
            // Clear duplicated legacy description if it merely mirrored old preparation_notes
            $oldPrepPlain = preg_replace('/\s+/u', ' ', trim(strip_tags((string) ($assessment->preparation_notes ?? ''))));
            $oldDescPlain = preg_replace('/\s+/u', ' ', trim(strip_tags((string) ($assessment->description ?? ''))));
            if ($oldDescPlain !== '' && $oldDescPlain === $oldPrepPlain) {
                $updateFields['description'] = null;
            }
        }
        if (array_key_exists('important_notes', $data)) {
            $impVal = trim((string) ($data['important_notes'] ?? ''));
            $updateFields['important_notes'] = $impVal !== '' ? $impVal : null;
        }

        DB::transaction(function () use ($assessment, $data, $nextDuration, $updateFields, $normalizedSchedules, $takenIds): void {
            $assessment->update($updateFields);
            $this->sync->syncAssessment($assessment->fresh() ?? $assessment);

            $keepIds = array_values(array_unique(array_merge(array_keys($normalizedSchedules), $takenIds)));
            $unselectQuery = CourseAssessment::query()
                ->where('program_assessment_id', $assessment->id);
            if ($keepIds !== []) {
                $unselectQuery->whereNotIn('course_id', $keepIds);
            }
            $unselectQuery->update(['is_selected' => false]);

            foreach ($normalizedSchedules as $cid => $sched) {
                if (! empty($sched['locked'])) {
                    continue;
                }
                $ca = CourseAssessment::query()
                    ->where('program_assessment_id', $assessment->id)
                    ->where('course_id', $cid)
                    ->first();
                if (! $ca) {
                    continue;
                }
                $ca->update([
                    'title' => trim($data['title']),
                    'duration_minutes' => $nextDuration,
                    'is_selected' => true,
                ]);
                $ca->slots()->delete();
                for ($day = 0; $day <= $sched['days']; $day++) {
                    $slotDate = $sched['open_day']->modify("+{$day} day")->format('Y-m-d');
                    $ca->slots()->create([
                        'slot_date' => $slotDate,
                        'start_time' => $day === 0 ? $sched['open_time'] : '00:00:00',
                        'end_time' => $day === $sched['days'] ? $sched['close_time'] : '23:59:00',
                        'sort_order' => $day + 1,
                    ]);
                }
                $ca->unsetRelation('slots');
                $ca->syncScheduleFromSlots();
            }
        });

        return response()->json([
            'ok' => true,
            'message' => 'Đã lưu thay đổi thông tin và lịch thi.',
            'title' => trim($data['title']),
            'duration_minutes' => $nextDuration,
            'class_count' => count($normalizedSchedules),
        ]);
    }

    public function createQuestion(Request $request, int $id, int $assessmentId, ?string $typeSlug = null): RedirectResponse
    {
        [$program, $assessment] = $this->pair($id, $assessmentId);

        if (! $program || ! $assessment) {
            return redirect()->route('admin.programs.index')->with('error', 'Không tìm thấy bài kiểm tra.');
        }

        if ($program->isArchived()) {
            return $this->archivedRedirect($program);
        }

        $type = $this->resolveQuestionType($typeSlug ?? (string) $request->query('type'));
        $question = StudyProgramAssessmentQuestion::createEmpty($assessment->id, $type);
        $this->sync->syncAssessment($assessment);

        return redirect()->route('admin.programs.assessments.questions.edit', [$program->id, $assessment->id, $question->id]);
    }

    public function editQuestion(int $id, int $assessmentId, int $questionId): View|RedirectResponse
    {
        [$program, $assessment] = $this->pair($id, $assessmentId);
        $question = $assessment
            ? StudyProgramAssessmentQuestion::query()->where('assessment_id', $assessment->id)->whereKey($questionId)->first()
            : null;

        if (! $program || ! $assessment || ! $question) {
            return redirect()->route('admin.programs.index')->with('error', 'Không tìm thấy câu hỏi.');
        }

        $siblings = $assessment->questions()->get();
        $index = $siblings->search(fn ($row) => (int) $row->id === (int) $question->id);

        return view('admin.programs.question-edit', [
            'program' => $program,
            'session' => null,
            'assessment' => $assessment,
            'question' => $question,
            'questionRow' => $question->toEditArray() + ['id' => $question->id],
            'group' => 'post_practice',
            'groupLabel' => 'Bài kiểm tra',
            'questionNo' => $index === false ? 1 : $index + 1,
            'questionTotal' => $siblings->count(),
            'prevQuestionId' => $index !== false && $index > 0 ? $siblings[$index - 1]->id : null,
            'nextQuestionId' => $index !== false && $index < $siblings->count() - 1 ? $siblings[$index + 1]->id : null,
            'showPointsField' => true,
            'saveUrl' => route('admin.programs.assessments.questions.update', [$program->id, $assessment->id, $question->id]),
            'autosaveUrl' => route('admin.programs.assessments.questions.autosave', [$program->id, $assessment->id, $question->id]),
            'deleteUrl' => route('admin.programs.assessments.questions.destroy', [$program->id, $assessment->id, $question->id]),
            'listUrl' => route('admin.programs.assessments.show', [$program->id, $assessment->id]),
            'pairUploadUrl' => route('admin.programs.assessments.upload.image', [$program->id, $assessment->id]),
            'audioUploadUrl' => route('admin.programs.assessments.upload.audio', [$program->id, $assessment->id]),
            'videoUploadUrl' => route('admin.programs.sessions.upload.video', [$program->id, $program->sessions()->value('id') ?: 0]),
            'prevQuestionUrl' => $index !== false && $index > 0
                ? route('admin.programs.assessments.questions.edit', [$program->id, $assessment->id, $siblings[$index - 1]->id])
                : '',
            'nextQuestionUrl' => $index !== false && $index < $siblings->count() - 1
                ? route('admin.programs.assessments.questions.edit', [$program->id, $assessment->id, $siblings[$index + 1]->id])
                : '',
        ]);
    }

    public function updateQuestion(Request $request, int $id, int $assessmentId, int $questionId): RedirectResponse|JsonResponse
    {
        return $this->persistQuestion($request, $id, $assessmentId, $questionId, false);
    }

    public function autosaveQuestion(Request $request, int $id, int $assessmentId, int $questionId): JsonResponse
    {
        $result = $this->persistQuestion($request, $id, $assessmentId, $questionId, true);

        return $result instanceof JsonResponse ? $result : response()->json(['ok' => true]);
    }

    public function deleteQuestion(int $id, int $assessmentId, int $questionId): RedirectResponse
    {
        [$program, $assessment] = $this->pair($id, $assessmentId);
        $question = $assessment
            ? StudyProgramAssessmentQuestion::query()->where('assessment_id', $assessment->id)->whereKey($questionId)->first()
            : null;

        if (! $program || ! $assessment || ! $question) {
            return redirect()->route('admin.programs.index')->with('error', 'Không tìm thấy câu hỏi.');
        }

        if ($program->isArchived()) {
            return $this->archivedRedirect($program);
        }

        $question->delete();
        $this->sync->syncAssessment($assessment);

        return redirect()
            ->route('admin.programs.assessments.show', [$program->id, $assessment->id])
            ->with('success', 'Đã xóa câu hỏi.');
    }

    public function reorderQuestions(Request $request, int $id, int $assessmentId): JsonResponse
    {
        [$program, $assessment] = $this->pair($id, $assessmentId);

        if (! $program || ! $assessment || $program->isArchived()) {
            return $this->jsonError('Không thể sắp xếp.');
        }

        $order = array_map('intval', (array) $request->input('order', []));
        $ids = $assessment->questions()->pluck('id')->map(fn ($v) => (int) $v)->all();

        if ($order === [] || count($order) !== count($ids) || array_diff($ids, $order) !== []) {
            return $this->jsonError('Danh sách câu hỏi không khớp.');
        }

        foreach ($order as $index => $questionId) {
            StudyProgramAssessmentQuestion::query()->where('assessment_id', $assessment->id)->whereKey($questionId)->update(['sort_order' => $index]);
        }

        $this->sync->syncAssessment($assessment);

        return response()->json(['ok' => true]);
    }

    public function uploadPairImage(Request $request, int $id, int $assessmentId): JsonResponse
    {
        return $this->upload($request, $id, $assessmentId, 'image');
    }

    public function uploadListeningAudio(Request $request, int $id, int $assessmentId): JsonResponse
    {
        return $this->upload($request, $id, $assessmentId, 'audio');
    }

    /**
     * @return array{0: ?\App\Models\StudyProgram, 1: ?StudyProgramAssessment}
     */
    private function pair(int $id, int $assessmentId): array
    {
        $program = $this->findProgram($id);
        $assessment = $program?->assessments()->whereKey($assessmentId)->first();

        return [$program, $assessment];
    }

    /**
     * @return array{title: string, description: ?string, duration_minutes: ?int, assessment_kind?: string}
     */
    private function validateMeta(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'assessment_kind' => ['nullable', 'string', 'in:test,exam'],
            'program_session_id' => ['nullable', 'integer', 'min:1'],
        ], [
            'title.required' => 'Vui lòng nhập tên bài kiểm tra.',
        ]);

        if (empty($data['assessment_kind'])) {
            unset($data['assessment_kind']);
        }

        if (array_key_exists('program_session_id', $data)) {
            if (! \Illuminate\Support\Facades\Schema::hasColumn('study_program_assessments', 'program_session_id')) {
                unset($data['program_session_id']);
            } else {
                $kind = $data['assessment_kind'] ?? null;
                $data['program_session_id'] = ($kind === StudyProgramAssessment::KIND_EXAM || empty($data['program_session_id']))
                    ? null
                    : (int) $data['program_session_id'];
            }
        }

        $description = trim((string) ($data['description'] ?? ''));
        $data['description'] = $description !== ''
            ? \App\Support\HtmlContent::sanitize($description)
            : null;

        $data['duration_minutes'] = isset($data['duration_minutes']) && $data['duration_minutes'] !== ''
            ? (int) $data['duration_minutes']
            : null;

        return $data;
    }

    private function persistQuestion(Request $request, int $id, int $assessmentId, int $questionId, bool $autosave): RedirectResponse|JsonResponse
    {
        [$program, $assessment] = $this->pair($id, $assessmentId);
        $question = $assessment
            ? StudyProgramAssessmentQuestion::query()->where('assessment_id', $assessment->id)->whereKey($questionId)->first()
            : null;

        if (! $program || ! $assessment || ! $question) {
            return $autosave ? $this->jsonError('Không tìm thấy câu hỏi.', 404) : redirect()->route('admin.programs.index')->with('error', 'Không tìm thấy câu hỏi.');
        }

        if ($program->isArchived()) {
            return $autosave ? $this->jsonError('Chương trình đã lưu trữ.') : $this->archivedRedirect($program);
        }

        $question->updateFromPost($this->questionPayload($request));
        $this->sync->syncAssessment($assessment);

        if ($autosave) {
            return response()->json(['ok' => true, 'saved_at' => now()->format('H:i')]);
        }

        return redirect()
            ->route('admin.programs.assessments.questions.edit', [$program->id, $assessment->id, $question->id])
            ->with('success', 'Đã lưu câu hỏi.');
    }

    private function upload(Request $request, int $id, int $assessmentId, string $kind): JsonResponse
    {
        [$program, $assessment] = $this->pair($id, $assessmentId);

        if (! $program || ! $assessment || $program->isArchived()) {
            return $this->jsonError('Không thể tải tệp.');
        }

        $file = $this->requireUploadedFile($request, $kind === 'audio' ? 'audio' : 'image');

        if (! $file) {
            return $this->jsonError('Thiếu tệp tải lên.');
        }

        $uploader = app(QuestionUploader::class);
        $path = $kind === 'audio' ? $uploader->storeListeningAudio($file) : $uploader->storePairImage($file);

        if (! $path) {
            return $this->jsonError('Tệp không hợp lệ hoặc vượt dung lượng.');
        }

        return response()->json(['ok' => true, 'path' => $path, 'url' => asset($path)]);
    }
}
