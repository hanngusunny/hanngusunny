<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveCourseSessionRecordVideosRequest;
use App\Http\Requests\Admin\SaveProgramAssessmentDrawerRequest;
use App\Http\Requests\Admin\SaveProgramSessionInlineRequest;
use App\Http\Requests\Admin\SaveProgramSessionVideosRequest;
use App\Http\Requests\Admin\StoreStudyProgramRequest;
use App\Http\Requests\Admin\UpdateStudyProgramRequest;
use App\Models\Course;
use App\Models\CourseAssessment;
use App\Models\CourseSession;
use App\Models\StudyProgram;
use App\Models\StudyProgramAssessment;
use App\Models\StudyProgramAssessmentQuestion;
use App\Models\StudyProgramLevel;
use App\Models\StudyProgramSession;
use App\Services\AdminProgramWorkspaceService;
use App\Services\CourseScheduleService;
use App\Services\ProgramCourseSyncService;
use App\Services\StudyProgramCopyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class StudyProgramController extends Controller
{
    public function __construct(
        private AdminProgramWorkspaceService $workspace,
        private ProgramCourseSyncService $sync,
    ) {
    }

    public function index(Request $request): View
    {
        $payload = $this->workspace->buildIndexPayload([
            'search' => trim((string) $request->query('q', '')),
            'status' => trim((string) $request->query('status', '')),
        ]);

        return view('admin.programs.index', $payload);
    }

    public function store(StoreStudyProgramRequest $request): RedirectResponse
    {
        $program = StudyProgram::query()->create([
            'title' => $request->validated('title'),
            'description' => $request->validated('description'),
            'teacher_id' => $request->user()->id,
            'status' => 'active',
        ]);

        $program->levels()->create([
            'title' => $program->title,
            'sort_order' => 1,
        ]);

        return redirect()
            ->route('admin.programs.show', ['id' => $program->id])
            ->with('success', "Đã tạo {$program->title}.");
    }

    public function copy(Request $request, int $id, StudyProgramCopyService $copier): RedirectResponse
    {
        $program = $this->findProgram($id);

        if (! $program) {
            return redirect()->route('admin.programs.index')->with('error', 'Không tìm thấy chương trình.');
        }

        $data = $request->validate([
            'title' => ['nullable', 'string', 'min:3', 'max:255'],
            'include_sessions' => ['nullable', 'boolean'],
            'include_exams' => ['nullable', 'boolean'],
        ], [
            'title.min' => 'Tên chương trình cần ít nhất 3 ký tự.',
            'title.max' => 'Tên chương trình tối đa 255 ký tự.',
        ]);

        $customTitle = isset($data['title']) && trim((string) $data['title']) !== ''
            ? trim((string) $data['title'])
            : null;
        $includeSessions = $request->has('include_sessions') ? $request->boolean('include_sessions') : true;
        $includeExams = $request->has('include_exams') ? $request->boolean('include_exams') : true;

        $copy = $copier->copy(
            $program,
            (int) (auth()->id() ?: 0),
            $customTitle,
            $includeSessions,
            $includeExams
        );

        return redirect()
            ->route('admin.programs.index')
            ->with('success', "Đã sao chép {$program->title} thành {$copy->title}");
    }

    public function destroy(int $id): RedirectResponse
    {
        $program = $this->findProgram($id);

        if (! $program) {
            return redirect()->route('admin.programs.index')->with('error', 'Không tìm thấy chương trình.');
        }

        $activeCoursesCount = $program->courses()
            ->where('status', '!=', Course::STATUS_CANCELLED)
            ->count();

        if ($activeCoursesCount > 0) {
            return redirect()
                ->route('admin.programs.index')
                ->with('error', "Không thể xóa {$program->title}. Chương trình đang dùng cho {$activeCoursesCount} khóa. Chỉ xóa được chương trình chưa gắn khóa học nào.");
        }

        $title = (string) $program->title;

        DB::transaction(function () use ($program): void {
            $assessmentIds = $program->assessments()->pluck('id')->all();
            if ($assessmentIds !== []) {
                // Preserve any historical/detached course assessments instead of cascade-deleting them.
                CourseAssessment::query()
                    ->whereIn('program_assessment_id', $assessmentIds)
                    ->update(['program_assessment_id' => null]);
            }

            $program->delete();
        });

        return redirect()
            ->route('admin.programs.index')
            ->with('success', "Đã xóa chương trình {$title}");
    }

    public function show(Request $request, int $id): View|RedirectResponse
    {
        $program = $this->findProgram($id);

        if (! $program) {
            return redirect()->route('admin.programs.index')->with('error', 'Không tìm thấy chương trình.');
        }

        $selectedSessionId = (int) $request->query('buoi', 0);
        if ($selectedSessionId <= 0) {
            $selectedSessionId = (int) $request->query('session', 0);
        }

        $openDrawer = trim((string) $request->query('drawer', ''));
        $legacyTab = trim((string) $request->query('tab', ''));
        if ($openDrawer === '' && in_array($legacyTab, ['assessments', 'info', 'reviews'], true)) {
            $openDrawer = match ($legacyTab) {
                'assessments' => 'exams',
                'info' => 'settings',
                'reviews' => 'reviews',
                default => '',
            };
        }

        $payload = $this->workspace->buildWorkspacePayload($program, $selectedSessionId ?: null);
        $payload['openDrawer'] = $openDrawer;
        if ($request->query('saved_exam') === '1' && ! session()->has('success')) {
            $savedExamId = (int) $request->query('exam_id', 0);
            $matchedExam = collect($payload['exams'] ?? [])->firstWhere('id', $savedExamId);
            if ($matchedExam) {
                $verb = $request->boolean('created') ? 'Đã tạo bài thi' : 'Đã lưu bài thi';
                $clsCount = (int) ($matchedExam['classes_count'] ?? 0);
                session()->flash('success', "{$verb} {$matchedExam['title']} · gắn {$clsCount} lớp");
            } else {
                session()->flash('success', 'Đã lưu bài thi.');
            }
        }

        return view('admin.programs.workspace', $payload);
    }

    public function videoRecordPage(Request $request, int $id): View|RedirectResponse
    {
        $program = $this->findProgram($id);
        if (! $program) {
            return redirect()->route('admin.programs.index')->with('error', 'Không tìm thấy chương trình.');
        }

        $payload = $this->workspace->buildVideoRecordPagePayload($program);
        $selectedCourseId = (int) $request->query('course_id', 0);
        if (! collect($payload['courses'])->contains(static fn (array $course): bool => $course['id'] === $selectedCourseId)) {
            $selectedCourseId = 0;
        }

        return view('admin.programs.video-record', [
            'program' => $program,
            'recordData' => $payload,
            'selectedCourseId' => $selectedCourseId,
            'archived' => $program->isArchived(),
        ]);
    }

    public function saveRecordVideoLinks(Request $request, int $id): JsonResponse
    {
        $program = $this->findProgram($id);
        if (! $program || $program->isArchived()) {
            return response()->json(['ok' => false, 'message' => 'Không thể lưu video record.'], 422);
        }

        $data = $request->validate([
            'course_id' => ['required', 'integer', 'min:1'],
            'videos' => ['required', 'array', 'min:1'],
            'videos.*.session_id' => ['required', 'integer', 'min:1'],
            'videos.*.url' => ['nullable', 'string', 'max:2048'],
        ]);
        $course = Course::query()
            ->where('program_id', $program->id)
            ->where('status', '!=', Course::STATUS_CANCELLED)
            ->whereKey((int) $data['course_id'])
            ->first();
        if (! $course) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy lớp đã chọn.'], 422);
        }

        $this->sync->ensureMissingSessionsForCourse((int) $course->id, (int) $program->id);
        $updates = [];
        foreach ($data['videos'] as $item) {
            $session = $program->sessions()->whereKey((int) $item['session_id'])->first();
            $courseSession = $session
                ? CourseSession::query()->where('course_id', $course->id)->where('program_session_id', $session->id)->first()
                : null;
            if (! $session || ! $courseSession) {
                return response()->json(['ok' => false, 'message' => 'Không tìm thấy buổi học trong lớp đã chọn.'], 422);
            }

            $url = trim((string) ($item['url'] ?? ''));
            if ($url !== '' && (! str_starts_with(strtolower($url), 'https://') || filter_var($url, FILTER_VALIDATE_URL) === false)) {
                return response()->json(['ok' => false, 'message' => 'Link video phải là URL hợp lệ bắt đầu bằng https://.'], 422);
            }
            if ($url !== '' && $courseSession->isTimed() && $courseSession->livePhase() !== 'ended') {
                return response()->json(['ok' => false, 'message' => 'Chỉ có thể dán link sau khi buổi học kết thúc.'], 422);
            }

            $updates[] = [$courseSession, $session, $url];
        }

        DB::transaction(function () use ($updates, $program): void {
            foreach ($updates as [$courseSession, $session, $url]) {
                if ($url === '') {
                    $courseSession->update(['record_videos' => null, 'record_video_url' => null]);
                    continue;
                }
                $displayNumber = $this->workspace->resolveSessionDisplayNumber($program, (int) $session->id);
                $courseSession->update([
                    'record_videos' => json_encode([[
                        'id' => 'rec_'.$courseSession->id,
                        'title' => 'Video record · Buổi '.$displayNumber,
                        'url' => $url,
                        'source_type' => 'link',
                        'duration' => '',
                    ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'record_video_url' => $url,
                ]);
            }
        });

        return response()->json(['ok' => true, 'message' => 'Đã lưu các link video record.']);
    }


    public function examsPage(Request $request, int $id, CourseScheduleService $schedule): View|RedirectResponse
    {
        $program = $this->findProgram($id);
        if (! $program) {
            return redirect()->route('admin.programs.index')->with('error', 'Không tìm thấy chương trình.');
        }

        $courses = $program->courses()
            ->where('status', '!=', Course::STATUS_CANCELLED)
            ->orderBy('title')
            ->get();

        foreach ($courses as $c) {
            $this->sync->ensureMissingAssessmentsForCourse((int) $c->id, (int) $program->id);
        }

        $courseChoices = $courses->map(function (Course $course) use ($schedule): array {
            $days = $schedule->decodeWeekdays($course->weekly_schedule_days);
            if ($days === []) {
                $days = $schedule->resolveWeekdaysForCourse($course, $course->sessions()->get()->all());
            }
            $title = preg_replace('/^\s*[A-Z]{2,5}-\d{3,6}\s*[·|–—-]?\s*/u', '', (string) $course->title) ?: (string) $course->title;
            $weekdays = '';
            if ($days !== [] && preg_match('/\b(Sáng|Chiều|Tối)\b/u', $title) !== 1) {
                $hour = (int) substr((string) ($course->default_start_time ?? ''), 0, 2);
                $period = $hour >= 17 ? 'Tối' : ($hour >= 12 ? 'Chiều' : 'Sáng');
                $dayLabels = array_map(static fn (int $day): string => $day === 0 ? 'CN' : (string) $day, $days);
                $weekdays = $period.' thứ '.implode(', ', $dayLabels);
            }
            $fullLabel = trim($title).($weekdays !== '' ? ' · '.$weekdays : '');

            return [
                'id' => (int) $course->id,
                'code' => $course->publicCode(),
                'title' => trim((string) $course->title),
                'label' => $course->publicCode().' · '.$fullLabel,
            ];
        })->values();

        $programExams = $program->assessments()
            ->withCount('questions')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $examIds = $programExams->pluck('id')->all();
        $courseIds = $courses->pluck('id')->all();
        $courseAssessmentsByExam = CourseAssessment::query()
            ->whereIn('program_assessment_id', $examIds ?: [0])
            ->whereIn('course_id', $courseIds ?: [0])
            ->with(['course', 'slots'])
            ->withCount('submissions')
            ->get()
            ->groupBy('program_assessment_id');

        $examsList = $programExams->map(static function (StudyProgramAssessment $exam) use ($courseAssessmentsByExam): array {
            $assigned = ($courseAssessmentsByExam->get($exam->id) ?? collect())
                ->filter(static fn (CourseAssessment $ca): bool => (bool) $ca->is_selected || $ca->completeSlots()->isNotEmpty())
                ->values();

            $classes = $assigned->map(static function (CourseAssessment $ca): array {
                $slots = $ca->completeSlots()->sortBy(static fn ($s) => $s->dateForInput().' '.$s->start_time)->values();
                $first = $slots->first();
                $last = $slots->last();
                $openDate = $first?->dateForInput() ?: $ca->dateForInput();
                $closeDate = $last?->dateForInput() ?: $openDate;
                $openTime = $first ? substr((string) $first->start_time, 0, 5) : $ca->timeForInput($ca->start_time);
                $closeTime = $last ? substr((string) $last->end_time, 0, 5) : $ca->timeForInput($ca->end_time);
                $isScheduled = $openDate !== '' && $openTime !== '';
                $windowLabel = $isScheduled
                    ? $openTime.' · '.date('d/m', strtotime($openDate)).' → '.$closeTime.' · '.date('d/m/Y', strtotime($closeDate ?: $openDate))
                    : '';
                $phase = $ca->timePhase();
                $isTaken = (int) ($ca->submissions_count ?? 0) > 0 || $phase === 'closed';
                $statusLabel = $isTaken ? 'Đã thi' : ($phase === 'open' ? 'Đang mở' : ($isScheduled ? 'Đã đặt lịch' : 'Chưa đặt lịch'));

                return [
                    'course_id' => (int) $ca->course_id,
                    'code' => $ca->course?->publicCode() ?? '',
                    'title' => (string) ($ca->course?->title ?? ''),
                    'window_label' => $windowLabel,
                    'is_scheduled' => $isScheduled,
                    'phase' => $phase,
                    'is_taken' => $isTaken,
                    'status_label' => $statusLabel,
                ];
            })->all();

            return [
                'id' => (int) $exam->id,
                'title' => (string) $exam->title,
                'questions_count' => (int) ($exam->questions_count ?? 0),
                'duration_minutes' => (int) ($exam->duration_minutes ?? 0),
                'classes' => $classes,
                'any_taken' => collect($classes)->contains('is_taken', true),
            ];
        })->values();

        return view('admin.programs.exams', [
            'program' => $program,
            'courseChoices' => $courseChoices,
            'examsList' => $examsList,
            'maxExams' => AdminProgramWorkspaceService::MAX_EXAMS_PER_PROGRAM,
        ]);
    }

    public function storeCourseExam(Request $request, int $id, CourseScheduleService $schedule): RedirectResponse
    {
        $program = $this->findProgram($id);
        if (! $program) {
            return redirect()->route('admin.programs.index')->with('error', 'Không tìm thấy chương trình.');
        }
        if ($program->isArchived()) {
            return back()
                ->with('error', 'Chương trình đã lưu trữ, không thể tạo bài thi.');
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
        ], [
            'title.required' => 'Vui lòng nhập tên bài thi.',
            'duration_minutes.required' => 'Vui lòng nhập thời gian làm bài.',
            'schedules.*.open_date.required' => 'Thiếu ngày mở.',
            'schedules.*.open_time.required' => 'Thiếu giờ mở.',
            'schedules.*.close_date.required' => 'Thiếu ngày đóng.',
            'schedules.*.close_time.required' => 'Thiếu giờ đóng.',
        ]);

        $existingExamCount = $program->assessments()
            ->where('assessment_kind', StudyProgramAssessment::KIND_EXAM)
            ->count();
        if ($existingExamCount >= AdminProgramWorkspaceService::MAX_EXAMS_PER_PROGRAM) {
            return back()
                ->withErrors(['title' => 'Đã đủ '.AdminProgramWorkspaceService::MAX_EXAMS_PER_PROGRAM.' bài thi trong chương trình. Hãy xóa bớt bài thi cũ trước khi tạo thêm.'])
                ->withInput()
                ->with('open_exam_drawer', true);
        }

        $validCourseIds = $program->courses()
            ->where('status', '!=', Course::STATUS_CANCELLED)
            ->pluck('id')
            ->map(static fn ($v): int => (int) $v)
            ->all();

        $rawSchedules = is_array($data['schedules'] ?? null) ? $data['schedules'] : [];
        $normalizedSchedules = [];
        foreach ($rawSchedules as $idx => $row) {
            $cid = (int) $row['course_id'];
            if (! in_array($cid, $validCourseIds, true)) {
                return back()->withErrors(["schedules.{$idx}.course_id" => 'Lớp học không thuộc chương trình này.'])->withInput()->with('open_exam_drawer', true);
            }
            $openAt = strtotime($row['open_date'].' '.$row['open_time']);
            $closeAt = strtotime($row['close_date'].' '.$row['close_time']);
            if ($openAt === false || $closeAt === false || $closeAt <= $openAt) {
                return back()->withErrors(["schedules.{$idx}.close_time" => 'Thời gian đóng phải sau thời gian mở.'])->withInput()->with('open_exam_drawer', true);
            }
            $days = (int) (new \DateTimeImmutable($row['open_date']))->diff(new \DateTimeImmutable($row['close_date']))->format('%a');
            if ($days > 30) {
                return back()->withErrors(["schedules.{$idx}.close_date" => 'Khung giờ mở bài thi tối đa 30 ngày.'])->withInput()->with('open_exam_drawer', true);
            }
            $normalizedSchedules[$cid] = [
                'course_id' => $cid,
                'open_date' => $row['open_date'],
                'open_time' => $schedule->normalizeClock($row['open_time']) ?: $row['open_time'].':00',
                'close_date' => $row['close_date'],
                'close_time' => $schedule->normalizeClock($row['close_time']) ?: $row['close_time'].':00',
                'days' => $days,
            ];
        }

        $hasPrepField = $request->exists('preparation_notes');
        $hasImpField = $request->exists('important_notes');
        $prepNotes = $hasPrepField
            ? trim((string) ($data['preparation_notes'] ?? ''))
            : AdminProgramWorkspaceService::DEFAULT_PREPARATION_NOTES;
        $importantNotes = $hasImpField
            ? trim((string) ($data['important_notes'] ?? ''))
            : AdminProgramWorkspaceService::DEFAULT_IMPORTANT_NOTES;

        $assessment = DB::transaction(function () use ($program, $data, $normalizedSchedules, $prepNotes, $importantNotes): StudyProgramAssessment {
            $assessment = $program->assessments()->create([
                'title' => trim($data['title']),
                'duration_minutes' => (int) $data['duration_minutes'],
                'exam_type' => 'midterm',
                'assessment_kind' => StudyProgramAssessment::KIND_EXAM,
                'pass_score' => 50,
                'max_attempts' => 1,
                'sections_json' => json_encode([['id' => 'sec_1', 'title' => 'Phần 1']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'preparation_notes' => $prepNotes !== '' ? $prepNotes : null,
                'important_notes' => $importantNotes !== '' ? $importantNotes : null,
                'description' => null,
                'sort_order' => ((int) $program->assessments()->max('sort_order')) + 1,
            ]);
            $this->sync->syncAssessment($assessment);

            $selectedIds = array_keys($normalizedSchedules);
            $unselectQuery = CourseAssessment::query()
                ->where('program_assessment_id', $assessment->id);
            if ($selectedIds !== []) {
                $unselectQuery->whereNotIn('course_id', $selectedIds);
            }
            $unselectQuery->update(['is_selected' => false]);

            foreach ($normalizedSchedules as $cid => $sched) {
                $courseAssessment = CourseAssessment::query()
                    ->where('course_id', $cid)
                    ->where('program_assessment_id', $assessment->id)
                    ->first();
                if (! $courseAssessment) {
                    continue;
                }
                $courseAssessment->slots()->delete();
                $openDay = new \DateTimeImmutable($sched['open_date']);
                for ($day = 0; $day <= $sched['days']; $day++) {
                    $date = $openDay->modify("+{$day} day")->format('Y-m-d');
                    $courseAssessment->slots()->create([
                        'slot_date' => $date,
                        'start_time' => $day === 0 ? $sched['open_time'] : '00:00:00',
                        'end_time' => $day === $sched['days'] ? $sched['close_time'] : '23:59:00',
                        'sort_order' => $day + 1,
                    ]);
                }
                $courseAssessment->update(['is_selected' => true]);
                $courseAssessment->unsetRelation('slots');
                $courseAssessment->syncScheduleFromSlots();
            }

            return $assessment;
        });

        return redirect()->route('admin.programs.assessments.show', ['id' => $program->id, 'assessmentId' => $assessment->id, 'created' => 1])
            ->with('success', 'Đã tạo bài thi. Tiếp tục soạn câu hỏi.');
    }

    public function sessionDetail(int $id, int $sessionId): JsonResponse
    {
        $program = $this->findProgram($id);
        $session = $program?->sessions()->whereKey($sessionId)->first();

        if (! $program || ! $session) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy buổi học.'], 404);
        }

        return response()->json([
            'ok' => true,
            'detail' => $this->workspace->buildSessionDetail($program, $session),
            'archived' => $program->isArchived(),
        ]);
    }

    public function quickUpdateSession(SaveProgramSessionInlineRequest $request, int $id, int $sessionId): JsonResponse
    {
        $program = $this->findProgram($id);
        $session = $program?->sessions()->whereKey($sessionId)->first();

        if (! $program || ! $session) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy buổi học.'], 404);
        }

        if ($program->isArchived()) {
            return response()->json(['ok' => false, 'message' => 'Chương trình đã lưu trữ — không thể chỉnh sửa.'], 422);
        }

        $data = $request->validated();
        $session->update([
            'title' => trim((string) $data['title']),
            'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                ? trim((string) $data['description'])
                : null,
        ]);

        $program->touch();
        $this->sync->syncSession($session->fresh() ?? $session);

        return response()->json([
            'ok' => true,
            'message' => 'Đã lưu thay đổi thông tin thành công.',
            'detail' => $this->workspace->buildSessionDetail($program, $session->fresh() ?? $session),
        ]);
    }

    public function saveSessionVideos(SaveProgramSessionVideosRequest $request, int $id, int $sessionId): JsonResponse
    {
        $program = $this->findProgram($id);
        $session = $program?->sessions()->whereKey($sessionId)->first();

        if (! $program || ! $session) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy buổi học.'], 404);
        }

        if ($program->isArchived()) {
            return response()->json(['ok' => false, 'message' => 'Chương trình đã lưu trữ — không thể chỉnh sửa.'], 422);
        }

        $videos = $this->workspace->savePreSessionVideos($program, $session, $request->validated('videos'));
        $count = count($videos);

        return response()->json([
            'ok' => true,
            'message' => $count > 0
                ? "Đã lưu {$count} video vào Trước buổi học."
                : 'Đã cập nhật danh sách tài liệu Trước buổi học.',
            'detail' => $this->workspace->buildSessionDetail($program, $session->fresh() ?? $session),
        ]);
    }

    public function toggleSessionVideo(Request $request, int $id, int $sessionId): JsonResponse
    {
        $program = $this->findProgram($id);
        $session = $program?->sessions()->whereKey($sessionId)->first();

        if (! $program || ! $session || $program->isArchived()) {
            return response()->json(['ok' => false, 'message' => 'Không thể cập nhật tài liệu.'], 422);
        }

        $videoId = trim((string) $request->input('video_id', ''));
        $result = $this->workspace->togglePreSessionVideoVisibility($program, $session, $videoId);

        if (! $result['ok']) {
            return response()->json($result, 422);
        }

        return response()->json([
            'ok' => true,
            'visible' => $result['visible'],
            'message' => $result['message'],
            'detail' => $this->workspace->buildSessionDetail($program, $session->fresh() ?? $session),
        ]);
    }

    public function deleteSessionVideo(Request $request, int $id, int $sessionId): JsonResponse
    {
        $program = $this->findProgram($id);
        $session = $program?->sessions()->whereKey($sessionId)->first();

        if (! $program || ! $session || $program->isArchived()) {
            return response()->json(['ok' => false, 'message' => 'Không thể xóa tài liệu.'], 422);
        }

        $videoId = trim((string) $request->input('video_id', ''));
        $result = $this->workspace->deletePreSessionVideo($program, $session, $videoId);

        if (! $result['ok']) {
            return response()->json($result, 422);
        }

        return response()->json([
            'ok' => true,
            'message' => $result['message'],
            'detail' => $this->workspace->buildSessionDetail($program, $session->fresh() ?? $session),
        ]);
    }

    public function inspectVideoLink(Request $request, int $id): JsonResponse
    {
        if (! $this->findProgram($id)) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy chương trình.'], 404);
        }

        $result = $this->workspace->inspectVideoLink((string) $request->input('url', ''));

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function saveRecordVideos(SaveCourseSessionRecordVideosRequest $request, int $id): JsonResponse
    {
        $program = $this->findProgram($id);
        if (! $program || $program->isArchived()) {
            return response()->json(['ok' => false, 'message' => 'Không thể lưu video record.'], 422);
        }

        $data = $request->validated();
        $result = $this->workspace->saveCourseRecordVideos(
            $program,
            (int) $data['course_id'],
            (int) $data['program_session_id'],
            $data['videos']
        );

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function listExams(int $id): JsonResponse
    {
        $program = $this->findProgram($id);
        if (! $program) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy chương trình.'], 404);
        }

        return response()->json([
            'ok' => true,
            'max_exams' => AdminProgramWorkspaceService::MAX_EXAMS_PER_PROGRAM,
            'exams' => $this->workspace->buildExamListPayload($program),
        ]);
    }

    public function saveExam(SaveProgramAssessmentDrawerRequest $request, int $id): JsonResponse
    {
        $program = $this->findProgram($id);
        if (! $program || $program->isArchived()) {
            return response()->json(['ok' => false, 'message' => 'Không thể lưu bài thi.'], 422);
        }

        $result = $this->workspace->saveExam($program, $request->validated());

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function addExamSection(Request $request, int $id, int $assessmentId): JsonResponse
    {
        $program = $this->findProgram($id);
        if (! $program || $program->isArchived()) {
            return response()->json(['ok' => false, 'message' => 'Không thể thêm phần thi.'], 422);
        }

        $result = $this->workspace->addExamSection($program, $assessmentId, (string) $request->input('title', ''));

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function updateExamSection(Request $request, int $id, int $assessmentId): JsonResponse
    {
        $program = $this->findProgram($id);
        $assessment = $program?->assessments()->whereKey($assessmentId)->first();
        if (! $program || ! $assessment || $program->isArchived()) {
            return response()->json(['ok' => false, 'message' => 'Không thể cập nhật phần thi.'], 422);
        }

        $sections = $assessment->decodedSections();
        $sectionId = trim((string) $request->input('section_id', ''));
        $action = (string) $request->input('action', 'rename');
        $index = collect($sections)->search(fn ($section) => $section['id'] === $sectionId);
        if ($index === false) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy phần thi.'], 404);
        }

        if ($action === 'delete') {
            if (count($sections) <= 1) {
                return response()->json(['ok' => false, 'message' => 'Bài thi cần giữ ít nhất 1 phần thi.'], 422);
            }
            $fallbackId = $sections[0]['id'] === $sectionId ? $sections[1]['id'] : $sections[0]['id'];
            StudyProgramAssessmentQuestion::query()
                ->where('assessment_id', $assessment->id)->where('section_key', $sectionId)
                ->update(['section_key' => $fallbackId]);
            array_splice($sections, (int) $index, 1);
        } else {
            $data = $request->validate(['title' => ['nullable', 'string', 'max:140']]);
            $partNo = ((int) $index) + 1;
            $rawTitle = trim((string) ($data['title'] ?? ''));
            if ($rawTitle === '') {
                $sections[$index]['title'] = "Phần {$partNo}";
            } elseif (preg_match('/^Phần\s+\d+/iu', $rawTitle)) {
                $sections[$index]['title'] = $rawTitle;
            } else {
                $sections[$index]['title'] = "Phần {$partNo} · {$rawTitle}";
            }
        }

        $assessment->update(['sections_json' => json_encode(array_values($sections), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $this->sync->syncAssessment($assessment->fresh() ?? $assessment);

        return response()->json(['ok' => true, 'sections' => $sections]);
    }

    public function deleteExam(int $id, int $assessmentId): JsonResponse
    {
        $program = $this->findProgram($id);
        if (! $program || $program->isArchived()) {
            return response()->json(['ok' => false, 'message' => 'Không thể xóa bài thi.'], 422);
        }

        $result = $this->workspace->deleteExam($program, $assessmentId);

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function refresh(int $id): RedirectResponse
    {
        $program = $this->findProgram($id);

        if (! $program) {
            return redirect()->route('admin.programs.index')->with('error', 'Không tìm thấy chương trình.');
        }

        if ($program->isArchived()) {
            return $this->archivedRedirect($program);
        }

        $result = $this->sync->refreshProgramStructure($program->id);

        $parts = [
            "{$result['levels']} trình độ",
            "{$result['sessions']} buổi học",
        ];
        if ($result['removed_program_sessions'] > 0) {
            $parts[] = "đã xóa {$result['removed_program_sessions']} buổi mồ côi";
        }
        if ($result['removed_course_sessions'] > 0) {
            $parts[] = "đã dọn {$result['removed_course_sessions']} buổi trên khóa học";
        }

        return $this->levelsRedirect($program)->with(
            'success',
            'Đã cập nhật lại chương trình: '.implode(', ', $parts).'.'
        );
    }

    public function update(UpdateStudyProgramRequest $request, int $id): RedirectResponse
    {
        $program = $this->findProgram($id);

        if (! $program) {
            return redirect()->route('admin.programs.index')->with('error', 'Không tìm thấy chương trình.');
        }

        if ($program->isArchived()) {
            return $this->archivedRedirect($program);
        }

        $program->update($request->validated());

        return redirect()
            ->route('admin.programs.show', ['id' => $program->id])
            ->with('success', 'Đã cập nhật thông tin chương trình.');
    }

    public function archive(int $id): RedirectResponse
    {
        $program = $this->findProgram($id);

        if (! $program) {
            return redirect()->route('admin.programs.index')->with('error', 'Không tìm thấy chương trình.');
        }

        $program->update(['status' => 'archived']);

        return redirect()
            ->route('admin.programs.index', ['status' => 'archived'])
            ->with('success', 'Đã lưu trữ chương trình.');
    }

    public function saveLevel(Request $request, int $id): RedirectResponse
    {
        $program = $this->findProgram($id);

        if (! $program) {
            return redirect()->route('admin.programs.index')->with('error', 'Không tìm thấy chương trình.');
        }

        if ($program->isArchived()) {
            return $this->archivedRedirect($program);
        }

        $data = $request->validate([
            'level_id' => ['nullable', 'integer'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ], [
            'title.required' => 'Vui lòng nhập tên trình độ.',
        ]);

        if (! empty($data['level_id'])) {
            $level = $program->levels()->whereKey($data['level_id'])->first();

            if (! $level) {
                return $this->levelsRedirect($program)->with('error', 'Không tìm thấy trình độ.');
            }

            $level->update([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
            ]);

            return $this->levelsRedirect($program, $level->id)->with('success', 'Đã cập nhật trình độ.');
        }

        $sort = ((int) $program->levels()->max('sort_order')) + 1;
        $level = $program->levels()->create([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'sort_order' => $sort,
        ]);

        return $this->levelsRedirect($program, $level->id)->with('success', 'Đã thêm trình độ.');
    }

    public function deleteLevel(int $id, int $levelId): RedirectResponse
    {
        $program = $this->findProgram($id);

        if (! $program) {
            return redirect()->route('admin.programs.index')->with('error', 'Không tìm thấy chương trình.');
        }

        if ($program->isArchived()) {
            return $this->archivedRedirect($program);
        }

        $level = $program->levels()->whereKey($levelId)->first();

        if (! $level) {
            return $this->levelsRedirect($program)->with('error', 'Không tìm thấy trình độ.');
        }

        if ($program->levels()->count() <= 1) {
            return $this->levelsRedirect($program, $levelId)->with('error', 'Cần giữ lại ít nhất một trình độ.');
        }

        $sessionIds = $level->sessions()->pluck('id')->map(fn ($v) => (int) $v)->all();
        $orphanIds = $program->sessions()->whereNull('level_id')->pluck('id')->map(fn ($v) => (int) $v)->all();
        $deleteIds = array_values(array_unique(array_merge($sessionIds, $orphanIds)));

        DB::transaction(function () use ($level, $deleteIds) {
            $this->deleteProgramSessionsAndLinkedCourseSessions($deleteIds);
            $level->delete();
        });

        $count = count($sessionIds);
        $message = $count > 0
            ? "Đã xóa trình độ và {$count} buổi học thuộc trình độ đó."
            : 'Đã xóa trình độ.';

        return $this->levelsRedirect($program)->with('success', $message);
    }

    public function reorderLevels(Request $request, int $id): JsonResponse
    {
        $program = $this->findProgram($id);

        if (! $program || $program->isArchived()) {
            return response()->json(['ok' => false, 'message' => 'Không thể sắp xếp.'], 422);
        }

        $order = $request->input('order', []);
        if (! is_array($order) || $order === []) {
            return response()->json(['ok' => false, 'message' => 'Danh sách sắp xếp không hợp lệ.'], 422);
        }

        $ids = $program->levels()->pluck('id')->map(fn ($v) => (int) $v)->all();
        $order = array_map('intval', $order);

        if (count($order) !== count($ids) || array_diff($ids, $order) !== []) {
            return response()->json(['ok' => false, 'message' => 'Danh sách trình độ không khớp.'], 422);
        }

        foreach ($order as $index => $levelId) {
            StudyProgramLevel::query()->where('program_id', $program->id)->whereKey($levelId)->update(['sort_order' => $index + 1]);
        }

        return response()->json(['ok' => true]);
    }

    public function saveSession(SaveProgramSessionInlineRequest $request, int $id): RedirectResponse|JsonResponse
    {
        $program = $this->findProgram($id);

        if (! $program) {
            return $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => 'Không tìm thấy chương trình.'], 404)
                : redirect()->route('admin.programs.index')->with('error', 'Không tìm thấy chương trình.');
        }

        if ($program->isArchived()) {
            return $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => 'Chương trình đã lưu trữ.'], 422)
                : $this->archivedRedirect($program);
        }

        $data = $request->validated();
        $levelId = (int) ($data['level_id'] ?? 0);
        $level = $levelId > 0
            ? $program->levels()->whereKey($levelId)->first()
            : $program->levels()->orderBy('sort_order')->orderBy('id')->first();

        if (! $level) {
            $level = $program->levels()->create([
                'title' => $program->title,
                'sort_order' => 1,
            ]);
        }

        if (! empty($data['session_id'])) {
            $session = $program->sessions()->whereKey($data['session_id'])->first();

            if (! $session) {
                return $request->expectsJson()
                    ? response()->json(['ok' => false, 'message' => 'Không tìm thấy buổi học.'], 404)
                    : $this->levelsRedirect($program, $level->id)->with('error', 'Không tìm thấy buổi học.');
            }

            $session->update([
                'level_id' => $level->id,
                'title' => trim((string) $data['title']),
                'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                    ? trim((string) $data['description'])
                    : null,
            ]);

            $program->touch();
            $this->sync->syncSession($session->fresh() ?? $session);

            if ($request->expectsJson()) {
                $wp = $this->workspace->buildWorkspacePayload($program, (int) $session->id);

                return response()->json([
                    'ok' => true,
                    'message' => 'Đã lưu thay đổi thông tin thành công.',
                    'session_id' => (int) $session->id,
                    'levels' => $wp['levelsData'],
                    'total_sessions' => $wp['totalSessions'],
                    'detail' => $wp['selectedDetail'],
                ]);
            }

            return redirect()
                ->route('admin.programs.show', ['id' => $program->id, 'buoi' => $session->id])
                ->with('success', 'Đã cập nhật buổi học.');
        }

        $sort = ((int) $level->sessions()->max('sort_order')) + 1;
        $session = $level->sessions()->create([
            'program_id' => $program->id,
            'title' => trim((string) $data['title']),
            'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                ? trim((string) $data['description'])
                : null,
            'sort_order' => $sort,
        ]);

        $program->touch();
        $this->sync->reconcileSessions($program->id);
        $this->sync->syncSession($session);

        $displayNo = $this->workspace->resolveSessionDisplayNumber($program, (int) $session->id);

        if ($request->expectsJson()) {
            $wp = $this->workspace->buildWorkspacePayload($program, (int) $session->id);

            return response()->json([
                'ok' => true,
                'message' => "Đã thêm Buổi {$displayNo}.",
                'session_id' => (int) $session->id,
                'levels' => $wp['levelsData'],
                'total_sessions' => $wp['totalSessions'],
                'detail' => $wp['selectedDetail'],
            ]);
        }

        return redirect()
            ->route('admin.programs.show', ['id' => $program->id, 'buoi' => $session->id])
            ->with('success', "Đã thêm Buổi {$displayNo}.");
    }

    public function deleteSession(Request $request, int $id, int $sessionId): RedirectResponse|JsonResponse
    {
        $program = $this->findProgram($id);

        if (! $program) {
            return $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => 'Không tìm thấy chương trình.'], 404)
                : redirect()->route('admin.programs.index')->with('error', 'Không tìm thấy chương trình.');
        }

        if ($program->isArchived()) {
            return $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => 'Chương trình đã lưu trữ.'], 422)
                : $this->archivedRedirect($program);
        }

        $session = $program->sessions()->whereKey($sessionId)->first();

        if (! $session) {
            return $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => 'Không tìm thấy buổi học.'], 404)
                : $this->levelsRedirect($program)->with('error', 'Không tìm thấy buổi học.');
        }

        $displayNo = $this->workspace->resolveSessionDisplayNumber($program, (int) $session->id);
        $levelId = (int) $session->level_id;
        $this->deleteProgramSessionsAndLinkedCourseSessions([(int) $session->id]);

        // Re-sequence remaining sort_order in that level
        $remaining = StudyProgramSession::query()
            ->where('program_id', $program->id)
            ->where('level_id', $levelId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        foreach ($remaining->values() as $idx => $row) {
            $order = $idx + 1;
            if ((int) $row->sort_order !== $order) {
                $row->update(['sort_order' => $order]);
                CourseSession::query()->where('program_session_id', $row->id)->update(['sort_order' => $order]);
            }
        }

        $program->touch();

        if ($request->expectsJson()) {
            $wp = $this->workspace->buildWorkspacePayload($program);

            return response()->json([
                'ok' => true,
                'message' => "Đã xóa Buổi {$displayNo}. Các buổi sau đã lùi số thứ tự.",
                'levels' => $wp['levelsData'],
                'total_sessions' => $wp['totalSessions'],
                'detail' => $wp['selectedDetail'],
            ]);
        }

        return redirect()
            ->route('admin.programs.show', ['id' => $program->id])
            ->with('success', "Đã xóa Buổi {$displayNo}. Các buổi sau đã lùi số thứ tự.");
    }

    public function reorderSessions(Request $request, int $id): JsonResponse
    {
        $program = $this->findProgram($id);

        if (! $program || $program->isArchived()) {
            return response()->json(['ok' => false, 'message' => 'Không thể sắp xếp.'], 422);
        }

        $levelId = (int) $request->input('level_id');
        $level = $program->levels()->whereKey($levelId)->first();

        if (! $level) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy trình độ.'], 422);
        }

        $order = $request->input('order', []);
        if (! is_array($order) || $order === []) {
            return response()->json(['ok' => false, 'message' => 'Danh sách sắp xếp không hợp lệ.'], 422);
        }

        $ids = $level->sessions()->pluck('id')->map(fn ($v) => (int) $v)->all();
        $order = array_map('intval', $order);

        if (count($order) !== count($ids) || array_diff($ids, $order) !== []) {
            return response()->json(['ok' => false, 'message' => 'Danh sách buổi học không khớp.'], 422);
        }

        foreach ($order as $index => $sessionId) {
            $newOrder = $index + 1;
            StudyProgramSession::query()
                ->where('program_id', $program->id)
                ->where('level_id', $level->id)
                ->whereKey($sessionId)
                ->update(['sort_order' => $newOrder]);
            CourseSession::query()
                ->where('program_session_id', $sessionId)
                ->update(['sort_order' => $newOrder]);
        }

        $program->touch();

        $movedId = (int) $request->input('moved_id', 0);
        $newPos = $movedId > 0 ? $this->workspace->resolveSessionDisplayNumber($program, $movedId) : null;
        $wp = $this->workspace->buildWorkspacePayload($program, $movedId ?: null);

        return response()->json([
            'ok' => true,
            'message' => $newPos
                ? "Đã chuyển buổi tới vị trí {$newPos}. Số thứ tự các buổi đã cập nhật."
                : 'Đã cập nhật thứ tự buổi học.',
            'levels' => $wp['levelsData'],
            'total_sessions' => $wp['totalSessions'],
        ]);
    }

    /**
     * @param  list<int>  $sessionIds
     */
    private function deleteProgramSessionsAndLinkedCourseSessions(array $sessionIds): void
    {
        $sessionIds = array_values(array_filter(array_map('intval', $sessionIds)));

        if ($sessionIds === []) {
            return;
        }

        CourseSession::query()->whereIn('program_session_id', $sessionIds)->delete();
        StudyProgramSession::query()->whereIn('id', $sessionIds)->delete();
    }

    public function listAttachableCourses(Request $request, int $id): JsonResponse
    {
        $program = $this->findProgram($id);
        if (! $program) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy chương trình.'], 404);
        }

        $recentIds = array_values(array_filter(array_map(
            'intval',
            (array) $request->session()->get("program_recent_courses_{$program->id}", [])
        )));

        $data = $this->workspace->buildAttachableCoursesPayload($program, $recentIds);

        return response()->json([
            'ok' => true,
            'attached' => $data['attached'],
            'available' => $data['available'],
            'attached_count' => $data['attached_count'],
        ]);
    }

    public function attachCourses(Request $request, int $id): JsonResponse
    {
        $program = $this->findProgram($id);
        if (! $program) {
            return response()->json(['ok' => false, 'message' => 'Không tìm thấy chương trình.'], 404);
        }
        if ($program->isArchived()) {
            return response()->json(['ok' => false, 'message' => 'Chương trình đã lưu trữ, không thể thay đổi khóa học.'], 422);
        }

        $data = $request->validate([
            'attach_ids' => ['nullable', 'array'],
            'attach_ids.*' => ['integer', 'min:1'],
            'detach_ids' => ['nullable', 'array'],
            'detach_ids.*' => ['integer', 'min:1'],
        ]);

        $attachIds = array_values(array_unique(array_map('intval', (array) ($data['attach_ids'] ?? []))));
        $detachIds = array_values(array_unique(array_map('intval', (array) ($data['detach_ids'] ?? []))));

        if ($attachIds === [] && $detachIds === []) {
            return response()->json(['ok' => false, 'message' => 'Chưa có thay đổi nào để lưu.'], 422);
        }

        $attachedCodes = [];
        $attachedIdsDone = [];
        $detachedCodes = [];

        try {
            DB::transaction(function () use ($program, $attachIds, $detachIds, &$attachedCodes, &$attachedIdsDone, &$detachedCodes): void {
                if ($attachIds !== []) {
                    $toAttach = Course::query()
                        ->whereIn('id', $attachIds)
                        ->where('status', '!=', Course::STATUS_CANCELLED)
                        ->lockForUpdate()
                        ->get();

                    foreach ($toAttach as $course) {
                        if ((int) ($course->program_id ?? 0) === (int) $program->id) {
                            continue;
                        }
                        if ((int) ($course->program_id ?? 0) > 0) {
                            throw new \RuntimeException("Khóa {$course->publicCode()} đang gắn chương trình khác, không đổi được.");
                        }
                        $course->update(['program_id' => $program->id]);
                        $attachedCodes[] = $course->publicCode();
                        $attachedIdsDone[] = (int) $course->id;
                    }
                }

                if ($detachIds !== []) {
                    $toDetach = Course::query()
                        ->whereIn('id', $detachIds)
                        ->where('program_id', $program->id)
                        ->where('status', '!=', Course::STATUS_CANCELLED)
                        ->with('sessions')
                        ->lockForUpdate()
                        ->get();

                    foreach ($toDetach as $course) {
                        if ($course->lifecyclePhase() !== 'upcoming') {
                            throw new \RuntimeException("Khóa {$course->publicCode()} đã bắt đầu học hoặc kết thúc, không thể gỡ.");
                        }
                        $course->update(['program_id' => null]);
                        $detachedCodes[] = $course->publicCode();
                    }
                }
            });
        } catch (\RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        if ($attachedIdsDone !== []) {
            $this->sync->syncProgramToCourse((int) $program->id);
            $request->session()->put("program_recent_courses_{$program->id}", $attachedIdsDone);
        }

        $program->touch();

        $recentIds = array_values(array_filter(array_map(
            'intval',
            (array) $request->session()->get("program_recent_courses_{$program->id}", [])
        )));
        $coursesPayload = $this->workspace->buildAttachableCoursesPayload($program, $recentIds);
        $courseChoices = $this->workspace->buildCourseChoicesForProgram($program);

        $msgParts = [];
        if ($attachedCodes !== []) {
            $msgParts[] = 'Đã gắn '.count($attachedCodes).' khóa '.implode(', ', $attachedCodes).' vào '.$program->title;
        }
        if ($detachedCodes !== []) {
            $msgParts[] = 'Đã gỡ '.count($detachedCodes).' khóa '.implode(', ', $detachedCodes);
        }
        $message = $msgParts !== [] ? implode(' · ', $msgParts) : 'Đã cập nhật danh sách khóa học.';

        return response()->json([
            'ok' => true,
            'message' => $message,
            'courseCount' => $coursesPayload['attached_count'],
            'courseChoices' => $courseChoices,
            'coursesPayload' => $coursesPayload,
        ]);
    }

    private function findProgram(int $id): ?StudyProgram
    {
        return StudyProgram::query()->find($id);
    }

    private function archivedRedirect(StudyProgram $program): RedirectResponse
    {
        return redirect()
            ->route('admin.programs.show', ['id' => $program->id])
            ->with('error', 'Chương trình đã lưu trữ.');
    }

    private function levelsRedirect(StudyProgram $program, ?int $levelId = null): RedirectResponse
    {
        $params = ['id' => $program->id];

        if ($levelId) {
            $params['level'] = $levelId;
        }

        return redirect()->route('admin.programs.show', $params);
    }

}
