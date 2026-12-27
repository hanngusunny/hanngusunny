<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseAssessment;
use App\Models\CourseSession;
use App\Models\StudyProgram;
use App\Models\StudyProgramAssessment;
use App\Models\StudyProgramSession;
use App\Support\MediaUrl;
use App\Support\VideoEmbed;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class AdminProgramWorkspaceService
{
    public const MAX_EXAMS_PER_PROGRAM = 3;

    public const DEFAULT_PREPARATION_NOTES = "• Chuẩn bị thiết bị có kết nối Internet ổn định và tai nghe. Kiểm tra âm thanh trước khi vào bài.\n• Không sử dụng từ điển hoặc công cụ dịch trong suốt thời gian làm bài.\n• Câu trả lời được tự động lưu. Theo dõi trạng thái lưu và kiểm tra lại khi mất kết nối.\n• Em có 60 phút cho bài thi này và chỉ được làm 1 lần. Không thể làm lại sau khi nộp.\n• Nộp bài thủ công chỉ khi đã trả lời đủ tất cả câu hỏi. Hết giờ hoặc vi phạm toàn màn hình sẽ tự động nộp, kể cả khi còn câu trống.\n• Đáp án và điểm chỉ hiển thị sau khi giáo viên chấm xong và công bố kết quả.";

    public const DEFAULT_IMPORTANT_NOTES = 'Hệ thống sẽ chuyển sang chế độ toàn màn hình khi bắt đầu. Nếu thoát khỏi toàn màn hình quá 10 giây, bài thi sẽ tự động nộp!';

    public function __construct(
        private ProgramCourseSyncService $sync,
        private AdminExerciseStudioService $studio,
    ) {
    }

    /**
     * @param  array{search?: string, status?: string}  $filters
     * @return array<string, mixed>
     */
    public function buildIndexPayload(array $filters): array
    {
        $statusFilter = trim((string) ($filters['status'] ?? ''));
        $search = trim((string) ($filters['search'] ?? ''));

        $query = StudyProgram::query()
            ->with(['teacher'])
            ->withCount([
                'levels',
                'sessions',
                'assessments',
                'courses as courses_count' => fn ($q) => $q->where('status', '!=', 'cancelled'),
            ]);

        if ($search !== '') {
            $query->where(function ($inner) use ($search) {
                $inner->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if (in_array($statusFilter, ['active', 'archived'], true)) {
            $query->where('status', $statusFilter);
        } elseif ($search === '') {
            // Mặc định giống Figma: hiển thị chương trình đang dùng trước (vẫn có tab xem Đã lưu trữ)
            $query->where('status', 'active');
        }

        $programs = $query
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get();

        $stats = [
            'total' => StudyProgram::query()->count(),
            'active' => StudyProgram::query()->where('status', 'active')->count(),
            'archived' => StudyProgram::query()->where('status', 'archived')->count(),
            'sessions' => StudyProgramSession::query()->count(),
        ];

        return [
            'programs' => $programs,
            'stats' => $stats,
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function buildWorkspacePayload(StudyProgram $program, ?int $selectedSessionId = null): array
    {
        $program->load([
            'teacher',
            'knowledgeReviews' => fn ($q) => $q->withCount('questions')->orderBy('sort_order')->orderBy('id'),
            'levels' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
            'levels.sessions' => function ($query) {
                $query->withCount([
                    'questions',
                    'questions as pre_count' => fn ($q) => $q->where('question_group', 'pre'),
                    'questions as review_count' => fn ($q) => $q->where('question_group', 'review'),
                    'questions as quiz_count' => fn ($q) => $q->where('question_group', 'quiz'),
                    'questions as post_practice_count' => fn ($q) => $q->where('question_group', 'post_practice'),
                ])->orderBy('sort_order')->orderBy('id');
            },
        ]);

        $levelsData = [];
        $flatSessions = collect();
        $globalNo = 0;

        foreach ($program->levels as $level) {
            $levelSessions = [];
            foreach ($level->sessions as $session) {
                $globalNo++;
                $session->setAttribute('display_number', $globalNo);
                $session->setAttribute('level_title', $level->title);
                $flatSessions->push($session);
                $levelSessions[] = [
                    'id' => (int) $session->id,
                    'level_id' => (int) $level->id,
                    'number' => $globalNo,
                    'title' => (string) $session->title,
                    'description' => (string) ($session->description ?? ''),
                ];
            }

            $levelsData[] = [
                'id' => (int) $level->id,
                'title' => (string) $level->title,
                'description' => (string) ($level->description ?? ''),
                'sessions_count' => count($levelSessions),
                'sessions' => $levelSessions,
            ];
        }

        $courses = Course::query()
            ->where('program_id', $program->id)
            ->where('status', '!=', 'cancelled')
            ->with('teacher:id,full_name,username')
            ->orderByDesc('id')
            ->get();

        $selectedSession = ($selectedSessionId ? $flatSessions->firstWhere('id', $selectedSessionId) : null)
            ?? $flatSessions->first();

        $selectedDetail = $selectedSession
            ? $this->buildSessionDetail($program, $selectedSession, (int) $selectedSession->display_number, $courses)
            : null;

        $exams = $this->buildExamListPayload($program);
        $courseChoices = $this->buildCourseChoicesForProgram($program, $courses);

        return [
            'program' => $program,
            'levelsData' => $levelsData,
            'flatSessions' => $flatSessions,
            'totalSessions' => $flatSessions->count(),
            'courses' => $courses,
            'courseCount' => $courses->count(),
            'courseChoices' => $courseChoices,
            'selectedSession' => $selectedSession,
            'selectedDetail' => $selectedDetail,
            'exams' => $exams,
            'maxExams' => self::MAX_EXAMS_PER_PROGRAM,
            'assessmentKinds' => StudyProgramAssessment::ASSESSMENT_KINDS,
            'examTypes' => StudyProgramAssessment::EXAM_TYPES,
            'defaultPrepNotes' => self::DEFAULT_PREPARATION_NOTES,
            'defaultImportantNotes' => self::DEFAULT_IMPORTANT_NOTES,
        ];
    }

    /**
     * @param  Collection<int, Course>|null  $courses
     * @return array<string, mixed>
     */
    public function buildSessionDetail(
        StudyProgram $program,
        StudyProgramSession $session,
        ?int $displayNumber = null,
        ?Collection $courses = null
    ): array {
        if ($displayNumber === null) {
            $displayNumber = $this->resolveSessionDisplayNumber($program, (int) $session->id);
        }

        if ($courses === null) {
            $courses = Course::query()
                ->where('program_id', $program->id)
                ->where('status', '!=', 'cancelled')
                ->with('teacher:id,full_name,username')
                ->orderByDesc('id')
                ->get();
        }

        $session->loadMissing('level:id,title');

        // Question group counts
        $countsRow = DB::table('study_program_session_questions')
            ->selectRaw('question_group, COUNT(*) as cnt')
            ->where('session_id', $session->id)
            ->groupBy('question_group')
            ->pluck('cnt', 'question_group');

        $preCount = (int) ($countsRow['pre'] ?? 0);
        $postCount = (int) ($countsRow['post_practice'] ?? 0);
        $reviewCount = (int) ($countsRow['review'] ?? 0);
        $quizCount = (int) ($countsRow['quiz'] ?? 0);

        $exerciseGroups = [
            [
                'key' => 'pre',
                'label' => 'Trước buổi học',
                'count' => $preCount,
                'allow_all' => true,
            ],
            [
                'key' => 'post_practice',
                'label' => 'Sau buổi học',
                'count' => $postCount,
                'allow_all' => true,
            ],
            [
                'key' => 'review',
                'label' => 'Bài kiểm tra',
                'count' => $reviewCount,
                'allow_all' => true,
            ],
        ];
        if ($quizCount > 0) {
            $exerciseGroups[] = [
                'key' => 'quiz',
                'label' => 'Trắc nghiệm trong buổi',
                'count' => $quizCount,
                'allow_all' => false,
            ];
        }

        // Pre-session structured videos + legacy items
        $structuredVideos = $this->normalizePreSessionVideosForView($session->decodedPreSessionVideos());
        $legacyMaterials = $this->extractLegacyMaterials($session);

        // Course video records for this program session
        $courseRecords = $this->buildCourseRecordsForProgram($program, $courses, $session);

        return [
            'id' => (int) $session->id,
            'level_id' => (int) ($session->level_id ?? 0),
            'level_title' => (string) ($session->level?->title ?? $program->title),
            'number' => $displayNumber,
            'title' => (string) $session->title,
            'description' => (string) ($session->description ?? ''),
            'legacy_edit_url' => route('admin.programs.sessions.show', [$program->id, $session->id]),
            'videos' => $structuredVideos,
            'legacy_materials' => $legacyMaterials,
            'total_materials' => count($structuredVideos) + count($legacyMaterials),
            'course_records' => $courseRecords,
            'exercise_groups' => $exerciseGroups,
            'target_title' => "Buổi {$displayNumber} · {$session->title}",
        ];
    }

    public function resolveSessionDisplayNumber(StudyProgram $program, int $sessionId): int
    {
        $levels = $program->levels()->orderBy('sort_order')->orderBy('id')->pluck('id');
        $n = 0;

        foreach ($levels as $levelId) {
            $ids = StudyProgramSession::query()
                ->where('program_id', $program->id)
                ->where('level_id', $levelId)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->pluck('id');

            foreach ($ids as $sid) {
                $n++;
                if ((int) $sid === $sessionId) {
                    return $n;
                }
            }
        }

        return max(1, $n);
    }

    /**
     * @param  list<array<string, mixed>>  $rawVideos
     * @return list<array<string, mixed>>
     */
    public function savePreSessionVideos(StudyProgram $program, StudyProgramSession $session, array $rawVideos): array
    {
        $vocab = [];
        $grammar = [];

        foreach ($rawVideos as $item) {
            if (! is_array($item)) {
                continue;
            }
            $url = trim((string) ($item['video_url'] ?? $item['url'] ?? ''));
            if ($url === '') {
                continue;
            }
            $category = (($item['category'] ?? 'vocab') === 'grammar') ? 'grammar' : 'vocab';
            $sourceType = $this->detectVideoSourceType($url, (string) ($item['source_type'] ?? ''));
            $title = trim((string) ($item['title'] ?? ''));
            if ($title === '') {
                $title = $this->fallbackVideoTitle($url, $sourceType);
            }

            $entry = [
                'id' => trim((string) ($item['id'] ?? '')) ?: ('v_' . Str::lower(Str::random(10))),
                'category' => $category,
                'order_label' => '',
                'title' => Str::limit($title, 220, ''),
                'video_url' => $url,
                'source_type' => $sourceType,
                'duration' => Str::limit(trim((string) ($item['duration'] ?? '')), 20, ''),
                'file_size' => Str::limit(trim((string) ($item['file_size'] ?? '')), 30, ''),
                'visible' => array_key_exists('visible', $item) ? (bool) $item['visible'] : true,
            ];

            if ($category === 'grammar') {
                $grammar[] = $entry;
            } else {
                $vocab[] = $entry;
            }
        }

        $ordered = [];
        foreach ($vocab as $idx => $v) {
            $v['order_label'] = '1.' . ($idx + 1);
            $ordered[] = $v;
        }
        foreach ($grammar as $idx => $v) {
            $v['order_label'] = '2.' . ($idx + 1);
            $ordered[] = $v;
        }

        $session->update([
            'pre_session_videos' => $ordered === []
                ? null
                : json_encode($ordered, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        $program->touch();
        $this->sync->syncSession($session->fresh() ?? $session);

        return $this->normalizePreSessionVideosForView($ordered);
    }

    /**
     * @return array{ok: bool, visible?: bool, videos?: list<array<string, mixed>>, message?: string}
     */
    public function togglePreSessionVideoVisibility(StudyProgram $program, StudyProgramSession $session, string $videoId): array
    {
        $items = $session->decodedPreSessionVideos();
        $found = false;
        $newVisible = true;

        foreach ($items as &$item) {
            if ((string) ($item['id'] ?? '') === $videoId) {
                $current = array_key_exists('visible', $item) ? (bool) $item['visible'] : true;
                $newVisible = ! $current;
                $item['visible'] = $newVisible;
                $found = true;
                break;
            }
        }
        unset($item);

        if (! $found && str_starts_with($videoId, 'legacy_')) {
            return $this->migrateAndToggleLegacyMaterial($program, $session, $videoId);
        }

        if (! $found) {
            return ['ok' => false, 'message' => 'Không tìm thấy video cần cập nhật.'];
        }

        $saved = $this->savePreSessionVideos($program, $session, $items);

        return [
            'ok' => true,
            'visible' => $newVisible,
            'videos' => $saved,
            'message' => $newVisible ? 'Đã hiện tài liệu cho học viên.' : 'Đã ẩn tài liệu khỏi học viên.',
        ];
    }

    /**
     * @return array{ok: bool, videos?: list<array<string, mixed>>, message?: string}
     */
    public function deletePreSessionVideo(StudyProgram $program, StudyProgramSession $session, string $videoId): array
    {
        $items = $session->decodedPreSessionVideos();
        $remaining = array_values(array_filter(
            $items,
            static fn (array $item): bool => (string) ($item['id'] ?? '') !== $videoId
        ));

        if (count($remaining) === count($items)) {
            if (str_starts_with($videoId, 'legacy_')) {
                return $this->deleteLegacyMaterial($program, $session, $videoId);
            }

            return ['ok' => false, 'message' => 'Không tìm thấy video cần xóa.'];
        }

        $saved = $this->savePreSessionVideos($program, $session, $remaining);

        return [
            'ok' => true,
            'videos' => $saved,
            'message' => 'Đã xóa tài liệu khỏi buổi học.',
        ];
    }

    /**
     * Validate YouTube / Vimeo / Google Drive / direct video link & try fetching oEmbed title.
     *
     * @return array{ok: bool, url?: string, title?: string, source_type?: string, source_label?: string, duration?: string, embed?: ?array<string, string>, message?: string}
     */
    public function inspectVideoLink(string $rawUrl): array
    {
        $url = trim($rawUrl);
        if ($url === '') {
            return ['ok' => false, 'message' => 'Vui lòng nhập liên kết video.'];
        }

        if (! preg_match('/^https?:\/\//i', $url)) {
            $url = 'https://' . ltrim($url, '/');
        }

        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            return ['ok' => false, 'message' => 'Liên kết không hợp lệ. Hỗ trợ YouTube, Vimeo, Google Drive.'];
        }

        $embed = VideoEmbed::parse($url);
        $type = $embed['type'] ?? 'link';

        if (! in_array($type, ['youtube', 'vimeo', 'drive', 'file'], true)) {
            return ['ok' => false, 'message' => 'Liên kết không hợp lệ. Hỗ trợ YouTube, Vimeo, Google Drive.'];
        }

        $title = '';
        $duration = '';

        if ($type === 'youtube') {
            try {
                $resp = Http::timeout(2)->get('https://www.youtube.com/oembed', [
                    'url' => $url,
                    'format' => 'json',
                ]);
                if ($resp->ok()) {
                    $json = $resp->json();
                    $title = trim((string) ($json['title'] ?? ''));
                }
            } catch (\Throwable) {
                // Graceful fallback when offline or blocked
            }
        } elseif ($type === 'vimeo') {
            try {
                $resp = Http::timeout(2)->get('https://vimeo.com/api/oembed.json', [
                    'url' => $url,
                ]);
                if ($resp->ok()) {
                    $json = $resp->json();
                    $title = trim((string) ($json['title'] ?? ''));
                    $secs = (int) ($json['duration'] ?? 0);
                    if ($secs > 0) {
                        $duration = sprintf('%02d:%02d', intdiv($secs, 60), $secs % 60);
                    }
                }
            } catch (\Throwable) {
                // Graceful fallback
            }
        }

        if ($title === '') {
            $title = $this->fallbackVideoTitle($url, $type);
        }

        return [
            'ok' => true,
            'url' => $url,
            'title' => $title,
            'source_type' => $type,
            'source_label' => $this->sourceLabel($type),
            'duration' => $duration,
            'embed' => $embed,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rawVideos
     * @return array{ok: bool, message: string, course_records?: list<array<string, mixed>>}
     */
    public function saveCourseRecordVideos(
        StudyProgram $program,
        int $courseId,
        int $programSessionId,
        array $rawVideos
    ): array {
        $course = Course::query()
            ->where('program_id', $program->id)
            ->where('status', '!=', 'cancelled')
            ->whereKey($courseId)
            ->first();

        $programSession = $program->sessions()->whereKey($programSessionId)->first();

        if (! $course || ! $programSession) {
            return ['ok' => false, 'message' => 'Không tìm thấy khóa học hoặc buổi học tương ứng.'];
        }

        $courseSession = CourseSession::query()
            ->where('course_id', $course->id)
            ->where('program_session_id', $programSession->id)
            ->first();

        if (! $courseSession) {
            $this->sync->ensureMissingSessionsForCourse((int) $course->id, (int) $program->id);
            $courseSession = CourseSession::query()
                ->where('course_id', $course->id)
                ->where('program_session_id', $programSession->id)
                ->first();
        }

        if (! $courseSession) {
            return ['ok' => false, 'message' => 'Không tìm thấy buổi học đồng bộ trên khóa học này.'];
        }

        $displayNumber = $this->resolveSessionDisplayNumber($program, (int) $programSession->id);
        $phase = $courseSession->livePhase();

        if ($courseSession->isTimed() && $phase !== 'ended') {
            $disp = $courseSession->studentDisplay();
            $endTime = $disp['endTime'] ?: ($disp['startTime'] ?: '21:00');
            $dateLabel = $disp['dateLabel'] ?: '';

            return [
                'ok' => false,
                'message' => "Buổi {$displayNumber} của khóa {$course->title} chưa diễn ra. Bạn có thể tải record sau {$endTime} · {$dateLabel}.",
            ];
        }

        $normalized = [];
        foreach (array_values($rawVideos) as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }
            $url = trim((string) ($item['url'] ?? $item['video_url'] ?? ''));
            if ($url === '') {
                continue;
            }
            $partNo = count($normalized) + 1;
            $sourceType = $this->detectVideoSourceType($url, (string) ($item['source_type'] ?? ''));
            $title = trim((string) ($item['title'] ?? ''));
            if ($title === '') {
                $title = "Phần {$partNo} · Buổi {$displayNumber} · {$course->title}";
            }

            $normalized[] = [
                'id' => trim((string) ($item['id'] ?? '')) ?: ('rec_' . Str::lower(Str::random(8))),
                'title' => Str::limit($title, 220, ''),
                'url' => $url,
                'source_type' => $sourceType,
                'duration' => Str::limit(trim((string) ($item['duration'] ?? '')), 20, ''),
            ];
        }

        if ($normalized === []) {
            return ['ok' => false, 'message' => 'Thêm ít nhất 1 liên kết hoặc tệp video record trước khi lưu.'];
        }

        $firstUrl = $normalized[0]['url'];

        $courseSession->update([
            'record_videos' => json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'record_video_url' => Str::limit($firstUrl, 512, ''),
        ]);

        $courses = Course::query()
            ->where('program_id', $program->id)
            ->where('status', '!=', 'cancelled')
            ->with('teacher:id,full_name,username')
            ->orderByDesc('id')
            ->get();

        $count = count($normalized);

        return [
            'ok' => true,
            'message' => "Đã gắn {$count} video record Buổi {$displayNumber} cho khóa {$course->title}.",
            'course_records' => $this->buildCourseRecordsForProgram($program, $courses, $programSession),
        ];
    }

    /**
     * @return array{ok: bool, message: string, course_records?: list<array<string, mixed>>}
     */
    /**
     * Data for the dedicated Video Record screen, organized by course and program session.
     *
     * @return array{courses: list<array<string, mixed>>, sessions: list<array<string, mixed>>}
     */
    public function buildVideoRecordPagePayload(StudyProgram $program): array
    {
        $workspace = $this->buildWorkspacePayload($program);
        $courses = $workspace['courses'];
        $sessions = $workspace['flatSessions'];
        $courseIds = $courses->pluck('id')->map(static fn ($id) => (int) $id)->all();
        $sessionIds = $sessions->pluck('id')->map(static fn ($id) => (int) $id)->all();

        foreach ($courses as $course) {
            $this->sync->ensureMissingSessionsForCourse((int) $course->id, (int) $program->id);
        }

        $courseSessions = CourseSession::query()
            ->whereIn('course_id', $courseIds ?: [0])
            ->whereIn('program_session_id', $sessionIds ?: [0])
            ->where('status', '!=', 'cancelled')
            ->get()
            ->keyBy(static fn (CourseSession $row): string => $row->course_id.':'.$row->program_session_id);

        $rowsByCourse = [];
        $scheduleService = app(CourseScheduleService::class);
        foreach ($courses as $course) {
            $courseTitle = trim((string) $course->title);
            $weekdays = $scheduleService->decodeWeekdays($course->weekly_schedule_days);
            if ($weekdays !== [] && preg_match('/\b(Sáng|Chiều|Tối)\b/u', $courseTitle) !== 1) {
                $hour = (int) substr((string) ($course->default_start_time ?? ''), 0, 2);
                $period = $hour >= 17 ? 'Tối' : ($hour >= 12 ? 'Chiều' : 'Sáng');
                $dayLabels = array_map(static fn (int $day): string => $day === 0 ? 'CN' : (string) $day, $weekdays);
                $courseTitle .= ' · '.$period.' thứ '.implode(', ', $dayLabels);
            }
            $rows = [];
            foreach ($sessions->reverse() as $session) {
                /** @var ?CourseSession $courseSession */
                $courseSession = $courseSessions->get($course->id.':'.$session->id);
                $display = $courseSession?->studentDisplay() ?? [];
                $phase = $courseSession?->livePhase() ?? 'upcoming';
                $hasSchedule = (bool) ($display['hasSchedule'] ?? false);
                $videos = $courseSession?->decodedRecordVideos() ?? [];
                $locked = $hasSchedule && $phase !== 'ended';
                $date = $hasSchedule ? (string) ($display['dateLabel'] ?? '') : '';
                $time = (string) ($display['timeLabel'] ?? '');
                $status = $videos !== [] ? 'Đã có link' : ($locked ? 'Chưa diễn ra' : 'Chờ record');
                $rows[] = [
                    'session_id' => (int) $session->id,
                    'number' => (int) $session->display_number,
                    'title' => (string) $session->title,
                    'date' => $date !== '' ? $date : 'Chưa lên lịch',
                    'time' => $time !== '' ? $time : '—',
                    'url' => (string) ($videos[0]['url'] ?? ''),
                    'status' => $status,
                    'locked' => $locked,
                    'lock_hint' => $locked ? 'Mở khi buổi học kết thúc' : '',
                ];
            }
            $rowsByCourse[] = [
                'id' => (int) $course->id,
                'title' => $courseTitle,
                'rows' => $rows,
            ];
        }

        return [
            'courses' => $rowsByCourse,
            'sessions' => $sessions->map(static fn (StudyProgramSession $session): array => [
                'id' => (int) $session->id,
                'number' => (int) $session->display_number,
                'title' => (string) $session->title,
            ])->values()->all(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function buildExamListPayload(StudyProgram $program): array
    {
        $assessments = $program->assessments()
            ->withCount('questions')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $examIds = $assessments->pluck('id')->all();
        $activeCourseIds = $program->courses()
            ->where('status', '!=', Course::STATUS_CANCELLED)
            ->pluck('id')
            ->all();

        $courseAssessmentsByExam = $examIds !== [] && $activeCourseIds !== []
            ? CourseAssessment::query()
                ->whereIn('program_assessment_id', $examIds)
                ->whereIn('course_id', $activeCourseIds)
                ->with('slots')
                ->get()
                ->groupBy('program_assessment_id')
            : collect();

        $out = [];
        foreach ($assessments->values() as $idx => $assessment) {
            $sections = $assessment->decodedSections();
            $questions = $this->studio->listAssessmentQuestions($program, $assessment);

            // Group questions by section_key (defaulting unmapped questions to first section)
            $firstSectionId = $sections[0]['id'] ?? 'sec_1';
            $validSectionIds = array_column($sections, 'id');
            $bySection = [];
            foreach ($validSectionIds as $sid) {
                $bySection[$sid] = [];
            }
            foreach ($questions as $q) {
                $sk = trim((string) ($q['section_key'] ?? ''));
                if ($sk === '' || ! array_key_exists($sk, $bySection)) {
                    $sk = $firstSectionId;
                }
                $bySection[$sk][] = $q;
            }

            $sectionsPayload = [];
            foreach ($sections as $sec) {
                $secQuestions = $bySection[$sec['id']] ?? [];
                $sectionsPayload[] = [
                    'id' => $sec['id'],
                    'title' => $sec['title'],
                    'questions_count' => count($secQuestions),
                    'questions' => $secQuestions,
                ];
            }

            $assignedCount = ($courseAssessmentsByExam->get($assessment->id) ?? collect())
                ->filter(static fn (CourseAssessment $ca): bool => (bool) $ca->is_selected || $ca->completeSlots()->isNotEmpty())
                ->count();

            $out[] = [
                'id' => (int) $assessment->id,
                'order_number' => $idx + 1,
                'title' => (string) $assessment->title,
                'assessment_kind' => $assessment->assessmentKind(),
                'assessment_kind_label' => $assessment->assessmentKindLabel(),
                'exam_type' => (string) ($assessment->exam_type ?: 'midterm'),
                'exam_type_label' => $assessment->examTypeLabel(),
                'duration_minutes' => $assessment->duration_minutes !== null ? (int) $assessment->duration_minutes : 60,
                'duration_label' => $assessment->durationLabel(),
                'pass_score' => $assessment->pass_score !== null ? (int) $assessment->pass_score : 50,
                'max_attempts' => (int) ($assessment->max_attempts ?? 1),
                'max_attempts_label' => $assessment->maxAttemptsLabel(),
                'preparation_notes' => (string) ($assessment->preparation_notes ?? $assessment->description ?? ''),
                'important_notes' => (string) ($assessment->important_notes ?? ''),
                'questions_count' => count($questions),
                'classes_count' => $assignedCount,
                'sections' => $sectionsPayload,
                'legacy_url' => route('admin.programs.assessments.show', [$program->id, $assessment->id]),
            ];
        }

        return $out;
    }

    /**
     * @param  Collection<int, Course>|null  $courses
     * @return list<array{id:int, code:string, title:string, label:string}>
     */
    public function buildCourseChoicesForProgram(StudyProgram $program, ?Collection $courses = null): array
    {
        if ($courses === null) {
            $courses = $program->courses()
                ->where('status', '!=', Course::STATUS_CANCELLED)
                ->orderBy('title')
                ->get();
        } else {
            $courses = $courses->sortBy('title', SORT_NATURAL | SORT_FLAG_CASE)->values();
        }

        $schedule = app(CourseScheduleService::class);

        return $courses->map(function (Course $course) use ($schedule): array {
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
        })->values()->all();
    }

    /**
     * @param  list<int>  $recentlyAttachedIds
     * @return array{attached: list<array<string, mixed>>, available: list<array<string, mixed>>, attached_count: int}
     */
    public function buildAttachableCoursesPayload(StudyProgram $program, array $recentlyAttachedIds = []): array
    {
        $recentMap = array_fill_keys(array_map('intval', $recentlyAttachedIds), true);
        $schedule = app(CourseScheduleService::class);

        $allCourses = Course::query()
            ->where('status', '!=', Course::STATUS_CANCELLED)
            ->with(['teacher:id,full_name,username', 'program:id,title', 'sessions'])
            ->withCount(['activeMembers as students_count'])
            ->orderByDesc('id')
            ->get();

        $attached = [];
        $available = [];

        foreach ($allCourses as $course) {
            $phase = $course->lifecyclePhase();
            $code = $course->publicCode();
            $cleanTitle = trim((string) (preg_replace('/^\s*[A-Z]{2,5}-\d{3,6}\s*[·|–—-]?\s*/u', '', (string) $course->title) ?: $course->title));

            $days = $schedule->decodeWeekdays($course->weekly_schedule_days);
            if ($days === []) {
                $days = $schedule->resolveWeekdaysForCourse($course, $course->sessions->all());
            }
            $weekdays = '';
            if ($days !== [] && preg_match('/\b(Sáng|Chiều|Tối)\b/u', $cleanTitle) !== 1) {
                $hour = (int) substr((string) ($course->default_start_time ?? ''), 0, 2);
                $period = $hour >= 17 ? 'Tối' : ($hour >= 12 ? 'Chiều' : 'Sáng');
                $dayLabels = array_map(static fn (int $day): string => $day === 0 ? 'CN' : (string) $day, $days);
                $weekdays = $period.' thứ '.implode(', ', $dayLabels);
            }

            $displayTitle = $code.' · '.$cleanTitle.($weekdays !== '' ? ' · '.$weekdays : '');
            $teacherName = trim((string) ($course->teacher?->full_name ?: $course->teacher?->username ?: 'Chưa phân công'));
            $studentsCount = (int) ($course->students_count ?? 0);
            $startDateLabel = $course->schedule_start_date instanceof \DateTimeInterface
                ? $course->schedule_start_date->format('d/m/Y')
                : '';

            $isAttached = (int) ($course->program_id ?? 0) === (int) $program->id;
            $hasOtherProgram = ! $isAttached && (int) ($course->program_id ?? 0) > 0;
            $otherProgramTitle = trim((string) ($course->program?->title ?? 'chương trình khác'));
            $isRecent = $isAttached && isset($recentMap[(int) $course->id]);

            if ($isAttached) {
                $subtitle = $isRecent
                    ? ('Mới gắn'.($startDateLabel !== '' ? ' · khai giảng '.$startDateLabel : ''))
                    : ($teacherName.' · '.$studentsCount.' học sinh');
                $attached[] = [
                    'id' => (int) $course->id,
                    'code' => $code,
                    'title' => (string) $course->title,
                    'display_title' => $displayTitle,
                    'subtitle' => $subtitle,
                    'lifecycle_phase' => $phase,
                    'lifecycle_label' => $course->lifecycleLabel(),
                    'lifecycle_tone' => $course->lifecycleTone(),
                    'is_attached' => true,
                    'can_attach' => false,
                    'can_detach' => $phase === 'upcoming',
                    'is_recent' => $isRecent,
                ];
                continue;
            }

            if (! $hasOtherProgram) {
                $subtitle = 'Chưa có chương trình'.($startDateLabel !== '' ? ' · khai giảng '.$startDateLabel : '');
                $available[] = [
                    'id' => (int) $course->id,
                    'code' => $code,
                    'title' => (string) $course->title,
                    'display_title' => $displayTitle,
                    'subtitle' => $subtitle,
                    'lifecycle_phase' => $phase,
                    'lifecycle_label' => $course->lifecycleLabel(),
                    'lifecycle_tone' => $course->lifecycleTone(),
                    'is_attached' => false,
                    'can_attach' => true,
                    'can_detach' => false,
                    'is_recent' => false,
                ];
            } else {
                $reason = in_array($phase, ['learning', 'ended'], true)
                    ? "Đang dùng {$otherProgramTitle} · đã học, không đổi được"
                    : "Đang dùng {$otherProgramTitle} · không đổi được";
                $available[] = [
                    'id' => (int) $course->id,
                    'code' => $code,
                    'title' => (string) $course->title,
                    'display_title' => $displayTitle,
                    'subtitle' => $reason,
                    'lifecycle_phase' => $phase,
                    'lifecycle_label' => $course->lifecycleLabel(),
                    'lifecycle_tone' => $course->lifecycleTone(),
                    'is_attached' => false,
                    'can_attach' => false,
                    'can_detach' => false,
                    'is_recent' => false,
                ];
            }
        }

        // Put recently attached courses at top of attached list (matching GK-05)
        usort($attached, static function (array $a, array $b): int {
            if ($a['is_recent'] !== $b['is_recent']) {
                return $a['is_recent'] ? -1 : 1;
            }

            return $b['id'] <=> $a['id'];
        });

        // Put selectable courses first, locked courses after (matching GK-02 / GK-03)
        usort($available, static function (array $a, array $b): int {
            if ($a['can_attach'] !== $b['can_attach']) {
                return $a['can_attach'] ? -1 : 1;
            }

            return $b['id'] <=> $a['id'];
        });

        return [
            'attached' => $attached,
            'available' => $available,
            'attached_count' => count($attached),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{ok: bool, message: string, exam?: array<string, mixed>, exams?: list<array<string, mixed>>}
     */
    public function saveExam(StudyProgram $program, array $data): array
    {
        $assessmentId = (int) ($data['assessment_id'] ?? 0);
        $isNew = $assessmentId <= 0;

        $existingAssessment = $isNew
            ? null
            : $program->assessments()->whereKey($assessmentId)->first();

        if (! $isNew && ! $existingAssessment) {
            return ['ok' => false, 'message' => 'Không tìm thấy bài cần cập nhật.'];
        }

        $rawKind = isset($data['assessment_kind']) && trim((string) $data['assessment_kind']) !== ''
            ? trim((string) $data['assessment_kind'])
            : ($existingAssessment?->assessmentKind() ?? StudyProgramAssessment::KIND_TEST);

        $assessmentKind = $rawKind === StudyProgramAssessment::KIND_EXAM
            ? StudyProgramAssessment::KIND_EXAM
            : StudyProgramAssessment::KIND_TEST;

        if ($assessmentKind === StudyProgramAssessment::KIND_EXAM) {
            $otherExamCount = $program->assessments()
                ->where('assessment_kind', StudyProgramAssessment::KIND_EXAM)
                ->when(! $isNew, static fn ($q) => $q->where('id', '!=', $assessmentId))
                ->count();

            if ($otherExamCount >= self::MAX_EXAMS_PER_PROGRAM) {
                return [
                    'ok' => false,
                    'message' => 'Đã đủ 3 bài thi trong chương trình. Hãy xóa một bài thi hoặc chọn phân loại Bài kiểm tra.',
                ];
            }
        }

        $hasSectionsInput = array_key_exists('sections', $data);
        $sectionsRaw = $hasSectionsInput && is_array($data['sections']) ? $data['sections'] : [];
        $sections = [];
        foreach (array_values($sectionsRaw) as $idx => $sec) {
            $title = is_array($sec) ? trim((string) ($sec['title'] ?? '')) : trim((string) $sec);
            if ($title === '') {
                continue;
            }
            $secId = (is_array($sec) && trim((string) ($sec['id'] ?? '')) !== '')
                ? trim((string) $sec['id'])
                : ('sec_' . ($idx + 1) . '_' . Str::lower(Str::random(4)));
            $sections[] = [
                'id' => $secId,
                'title' => Str::limit($title, 140, ''),
            ];
        }

        if ($sections === [] && ($isNew || $hasSectionsInput)) {
            $sections = [
                ['id' => 'sec_1', 'title' => 'Phần 1'],
            ];
        }

        $hasPrepInput = array_key_exists('preparation_notes', $data);
        $hasImportantInput = array_key_exists('important_notes', $data);
        $prepNotes = $hasPrepInput
            ? trim((string) ($data['preparation_notes'] ?? ''))
            : ($isNew ? self::DEFAULT_PREPARATION_NOTES : (string) ($existingAssessment->preparation_notes ?? ''));
        $importantNotes = $hasImportantInput
            ? trim((string) ($data['important_notes'] ?? ''))
            : ($isNew ? self::DEFAULT_IMPORTANT_NOTES : (string) ($existingAssessment->important_notes ?? ''));

        $payload = [
            'title' => trim((string) $data['title']),
            'assessment_kind' => $assessmentKind,
            'exam_type' => (string) ($data['exam_type'] ?? 'midterm'),
            'duration_minutes' => isset($data['duration_minutes']) && $data['duration_minutes'] !== ''
                ? (int) $data['duration_minutes']
                : 60,
            'pass_score' => isset($data['pass_score']) && $data['pass_score'] !== ''
                ? (int) $data['pass_score']
                : 50,
            'max_attempts' => isset($data['max_attempts']) && $data['max_attempts'] !== ''
                ? (int) $data['max_attempts']
                : 1,
            'sections_json' => ($sections !== [])
                ? json_encode($sections, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : $existingAssessment->sections_json,
            'preparation_notes' => $prepNotes !== '' ? $prepNotes : null,
            'important_notes' => $importantNotes !== '' ? $importantNotes : null,
        ];

        if ($prepNotes !== '' && ($isNew || $hasPrepInput)) {
            $payload['description'] = nl2br(e($prepNotes));
        }

        if ($isNew) {
            $payload['sort_order'] = ((int) $program->assessments()->max('sort_order')) + 1;
            $assessment = $program->assessments()->create($payload);
        } else {
            $assessment = $existingAssessment;
            $assessment->update($payload);
        }

        $this->sync->syncAssessment($assessment->fresh() ?? $assessment);
        $program->touch();

        $exams = $this->buildExamListPayload($program);
        $savedExam = null;
        foreach ($exams as $ex) {
            if ($ex['id'] === (int) $assessment->id) {
                $savedExam = $ex;
                break;
            }
        }

        $kindText = $assessmentKind === StudyProgramAssessment::KIND_EXAM ? 'bài thi' : 'bài kiểm tra';

        return [
            'ok' => true,
            'message' => $isNew
                ? "Đã tạo {$kindText} {$assessment->title}."
                : "Đã lưu thay đổi {$kindText} {$assessment->title}.",
            'exam' => $savedExam,
            'exams' => $exams,
        ];
    }

    /**
     * @return array{ok: bool, message: string, exam?: array<string, mixed>, exams?: list<array<string, mixed>>}
     */
    public function addExamSection(StudyProgram $program, int $assessmentId, string $sectionTitle): array
    {
        $assessment = $program->assessments()->whereKey($assessmentId)->first();
        if (! $assessment) {
            return ['ok' => false, 'message' => 'Không tìm thấy bài thi.'];
        }

        $sections = $assessment->decodedSections();
        $nextNo = count($sections) + 1;
        $rawTitle = trim($sectionTitle);
        if ($rawTitle === '') {
            $title = "Phần {$nextNo}";
        } elseif (preg_match('/^Phần\s+\d+/iu', $rawTitle)) {
            $title = $rawTitle;
        } else {
            $title = "Phần {$nextNo} · {$rawTitle}";
        }

        $sections[] = [
            'id' => 'sec_' . $nextNo . '_' . Str::lower(Str::random(4)),
            'title' => Str::limit($title, 140, ''),
        ];

        $assessment->update([
            'sections_json' => json_encode($sections, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
        $this->sync->syncAssessment($assessment->fresh() ?? $assessment);

        $exams = $this->buildExamListPayload($program);
        $updated = collect($exams)->firstWhere('id', (int) $assessment->id);

        return [
            'ok' => true,
            'message' => "Đã thêm {$title}.",
            'exam' => $updated,
            'exams' => $exams,
        ];
    }

    /**
     * @return array{ok: bool, message: string, exams?: list<array<string, mixed>>}
     */
    public function deleteExam(StudyProgram $program, int $assessmentId): array
    {
        $assessment = $program->assessments()->whereKey($assessmentId)->first();
        if (! $assessment) {
            return ['ok' => false, 'message' => 'Không tìm thấy bài thi.'];
        }

        $title = $assessment->title;
        $kindText = $assessment->isExam() ? 'bài thi' : 'bài kiểm tra';

        DB::transaction(function () use ($assessment): void {
            // Preserve any CourseAssessment that already has student submissions or answers
            // instead of letting FK cascade-delete destroy student exam records.
            CourseAssessment::query()
                ->where('program_assessment_id', $assessment->id)
                ->where(static function ($q): void {
                    $q->whereHas('submissions')->orWhereHas('answers');
                })
                ->update(['program_assessment_id' => null]);

            $assessment->delete();
        });

        $program->touch();

        return [
            'ok' => true,
            'message' => "Đã xóa {$kindText} {$title}.",
            'exams' => $this->buildExamListPayload($program),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function normalizePreSessionVideosForView(array $items): array
    {
        $out = [];
        $vocabIdx = 0;
        $grammarIdx = 0;

        foreach ($items as $item) {
            $url = trim((string) ($item['video_url'] ?? $item['url'] ?? ''));
            if ($url === '') {
                continue;
            }
            $category = (($item['category'] ?? 'vocab') === 'grammar') ? 'grammar' : 'vocab';
            if ($category === 'grammar') {
                $grammarIdx++;
                $defaultOrder = '2.' . $grammarIdx;
            } else {
                $vocabIdx++;
                $defaultOrder = '1.' . $vocabIdx;
            }

            $sourceType = $this->detectVideoSourceType($url, (string) ($item['source_type'] ?? ''));
            $visible = array_key_exists('visible', $item) ? (bool) $item['visible'] : true;
            $duration = trim((string) ($item['duration'] ?? ''));
            $fileSize = trim((string) ($item['file_size'] ?? ''));
            $metaParts = ['Video'];
            if ($duration !== '') {
                $metaParts[] = $duration;
            } elseif ($fileSize !== '') {
                $metaParts[] = $fileSize;
            }
            $metaParts[] = $this->sourceLabel($sourceType);
            if ($visible) {
                $metaParts[] = 'Học viên xem trước buổi';
            } else {
                $metaParts[] = 'Đang ẩn với học viên';
            }

            $embed = VideoEmbed::parse(
                str_starts_with($url, 'http://') || str_starts_with($url, 'https://')
                    ? $url
                    : MediaUrl::to($url)
            );

            $out[] = [
                'id' => trim((string) ($item['id'] ?? ('v_' . count($out)))),
                'category' => $category,
                'category_label' => $category === 'grammar' ? 'Ngữ pháp' : 'Từ vựng',
                'order_label' => trim((string) ($item['order_label'] ?? '')) ?: $defaultOrder,
                'title' => trim((string) ($item['title'] ?? '')) ?: $this->fallbackVideoTitle($url, $sourceType),
                'video_url' => $url,
                'play_url' => str_starts_with($url, 'http://') || str_starts_with($url, 'https://')
                    ? $url
                    : MediaUrl::to($url),
                'embed' => $embed,
                'source_type' => $sourceType,
                'source_label' => $this->sourceLabel($sourceType),
                'duration' => $duration,
                'file_size' => $fileSize,
                'visible' => $visible,
                'meta_label' => implode(' · ', $metaParts),
                'is_legacy' => false,
            ];
        }

        return $out;
    }

    /**
     * Extract read-only preview rows for legacy pre_session_video_url & pre_session_materials iframes
     * so existing data in production DB is visible in the new Tài liệu card.
     *
     * @return list<array<string, mixed>>
     */
    private function extractLegacyMaterials(StudyProgramSession $session): array
    {
        $items = [];
        $seenUrls = [];

        $singleUrl = trim((string) ($session->pre_session_video_url ?? ''));
        if ($singleUrl !== '') {
            $seenUrls[$singleUrl] = true;
            $type = $this->detectVideoSourceType($singleUrl, '');
            $playUrl = str_starts_with($singleUrl, 'http') ? $singleUrl : MediaUrl::to($singleUrl);
            $items[] = [
                'id' => 'legacy_single',
                'title' => 'Video chuẩn bị (dữ liệu cũ)',
                'video_url' => $singleUrl,
                'play_url' => $playUrl,
                'embed' => VideoEmbed::parse($playUrl),
                'source_type' => $type,
                'meta_label' => $this->sourceLabel($type) . ' · Học viên xem trước buổi',
                'visible' => true,
                'is_legacy' => true,
            ];
        }

        $html = trim((string) ($session->pre_session_materials ?? ''));
        if ($html !== '') {
            preg_match_all('/<iframe[^>]+src=["\']([^"\']+)["\']/i', $html, $matches);
            foreach ($matches[1] ?? [] as $idx => $src) {
                $src = html_entity_decode(trim($src), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if ($src === '' || isset($seenUrls[$src])) {
                    continue;
                }
                $seenUrls[$src] = true;
                $type = $this->detectVideoSourceType($src, '');
                $items[] = [
                    'id' => 'legacy_html_' . ($idx + 1),
                    'title' => 'Tài liệu / Video nhúng #' . ($idx + 1),
                    'video_url' => $src,
                    'play_url' => $src,
                    'embed' => VideoEmbed::parse($src),
                    'source_type' => $type,
                    'meta_label' => $this->sourceLabel($type) . ' · Trong nội dung trước buổi (HTML)',
                    'visible' => true,
                    'is_legacy' => true,
                ];
            }
        }

        return $items;
    }

    /**
     * @return array{ok: bool, visible?: bool, videos?: list<array<string, mixed>>, message?: string}
     */
    private function migrateAndToggleLegacyMaterial(
        StudyProgram $program,
        StudyProgramSession $session,
        string $legacyId
    ): array {
        $extracted = $this->removeLegacyMaterialFromSession($session, $legacyId);
        if (! $extracted) {
            return ['ok' => false, 'message' => 'Không tìm thấy tài liệu / video cần cập nhật.'];
        }

        $items = $session->decodedPreSessionVideos();
        $items[] = [
            'id' => 'vid_' . Str::lower(Str::random(8)),
            'title' => $extracted['title'],
            'video_url' => $extracted['video_url'],
            'source_type' => $extracted['source_type'],
            'duration_seconds' => null,
            'visible' => false,
        ];

        $saved = $this->savePreSessionVideos($program, $session, $items);

        return [
            'ok' => true,
            'visible' => false,
            'videos' => $saved,
            'message' => 'Đã ẩn video với học viên.',
        ];
    }

    /**
     * @return array{ok: bool, videos?: list<array<string, mixed>>, message?: string}
     */
    private function deleteLegacyMaterial(
        StudyProgram $program,
        StudyProgramSession $session,
        string $legacyId
    ): array {
        $extracted = $this->removeLegacyMaterialFromSession($session, $legacyId);
        if (! $extracted) {
            return ['ok' => false, 'message' => 'Không tìm thấy tài liệu / video cần xóa.'];
        }

        $this->sync->syncSession($session->fresh() ?? $session);
        $program->touch();

        return [
            'ok' => true,
            'videos' => $this->normalizePreSessionVideosForView($session->decodedPreSessionVideos()),
            'message' => 'Đã xóa tài liệu / video khỏi Trước buổi học.',
        ];
    }

    /**
     * @return ?array{title: string, video_url: string, source_type: string}
     */
    private function removeLegacyMaterialFromSession(StudyProgramSession $session, string $legacyId): ?array
    {
        if ($legacyId === 'legacy_single') {
            $singleUrl = trim((string) ($session->pre_session_video_url ?? ''));
            if ($singleUrl === '') {
                return null;
            }
            $type = $this->detectVideoSourceType($singleUrl, '');
            $session->update(['pre_session_video_url' => null]);

            return [
                'title' => 'Video chuẩn bị',
                'video_url' => $singleUrl,
                'source_type' => $type,
            ];
        }

        if (preg_match('/^legacy_html_(\d+)$/', $legacyId, $m) === 1) {
            $targetIdx = ((int) $m[1]) - 1;
            $html = (string) ($session->pre_session_materials ?? '');
            if ($html === '' || $targetIdx < 0) {
                return null;
            }
            if (! preg_match_all('/<iframe\b[^>]*src=["\']([^"\']+)["\'][^>]*>(?:<\/iframe>)?/i', $html, $matches, PREG_OFFSET_CAPTURE)) {
                return null;
            }
            if (! isset($matches[0][$targetIdx], $matches[1][$targetIdx])) {
                return null;
            }
            $fullTag = $matches[0][$targetIdx][0];
            $offset = (int) $matches[0][$targetIdx][1];
            $src = html_entity_decode(trim((string) $matches[1][$targetIdx][0]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $newHtml = substr($html, 0, $offset) . substr($html, $offset + strlen($fullTag));
            $session->update(['pre_session_materials' => trim($newHtml) !== '' ? $newHtml : null]);

            return [
                'title' => 'Tài liệu / Video nhúng #' . ($targetIdx + 1),
                'video_url' => $src,
                'source_type' => $this->detectVideoSourceType($src, ''),
            ];
        }

        return null;
    }

    /**
     * @param  Collection<int, Course>  $courses
     * @return list<array<string, mixed>>
     */
    private function buildCourseRecordsForProgram(
        StudyProgram $program,
        Collection $courses,
        StudyProgramSession $programSession
    ): array {
        if ($courses->isEmpty()) {
            return [];
        }

        $courseIds = $courses->pluck('id')->map(static fn ($id) => (int) $id)->all();
        $programSessionIds = $program->sessions()->pluck('id')->map(static fn ($id) => (int) $id)->all();
        $sessionRows = CourseSession::query()
            ->whereIn('course_id', $courseIds)
            ->whereIn('program_session_id', $programSessionIds)
            ->where('status', '!=', 'cancelled')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy('course_id');
        $out = [];

        foreach ($courses as $course) {
            /** @var Collection<int, CourseSession> $rows */
            $rows = $sessionRows->get($course->id, collect());
            $completedRows = $rows->filter(static fn (CourseSession $row): bool => $row->status === 'completed' || $row->livePhase() === 'ended');
            $completedCount = $completedRows->count();
            $linkedCount = $completedRows->filter(static fn (CourseSession $row): bool => $row->decodedRecordVideos() !== [])->count();
            $totalCount = count($programSessionIds);
            $firstSession = $rows->first();
            $firstDisplay = $firstSession?->studentDisplay() ?? [];
            $firstDate = trim((string) ($firstDisplay['dateLabel'] ?? ''));
            $startsAt = $firstDate !== '' && $firstDate !== 'Chưa lên lịch'
                ? 'Khai giảng '.$firstDate
                : 'Chưa lên lịch khai giảng';

            if ($completedCount === 0) {
                $status = 'not_started';
                $statusLabel = 'Chưa học';
                $metaLine = $startsAt;
            } else {
                $status = $linkedCount === $completedCount ? 'complete' : 'incomplete';
                $statusLabel = $linkedCount.'/'.$completedCount.' link';
                $metaLine = 'Đã học '.$completedCount.'/'.max(1, $totalCount).' buổi · '.($linkedCount === $completedCount ? 'Đã gắn link' : 'Chưa gắn link');
            }

            $out[] = [
                'course_id' => (int) $course->id,
                'course_title' => (string) $course->title,
                'meta_line' => $metaLine,
                'status' => $status,
                'status_label' => $statusLabel,
                'linked_count' => $linkedCount,
                'completed_count' => $completedCount,
                'total_count' => $totalCount,
            ];
        }

        return $out;
    }
    private function detectVideoSourceType(string $url, string $hint): string
    {
        if (in_array($hint, ['youtube', 'vimeo', 'drive', 'upload', 'file'], true)) {
            return $hint;
        }
        $lower = strtolower($url);
        if (str_contains($lower, 'youtube.com') || str_contains($lower, 'youtu.be')) {
            return 'youtube';
        }
        if (str_contains($lower, 'vimeo.com')) {
            return 'vimeo';
        }
        if (str_contains($lower, 'drive.google.com')) {
            return 'drive';
        }
        if (str_starts_with($lower, 'uploads/') || str_contains($lower, '/uploads/')) {
            return 'upload';
        }
        if (preg_match('/\.(mp4|webm|mov|m4v|ogg)(\?|$)/i', $lower) === 1) {
            return 'file';
        }

        return 'link';
    }

    private function sourceLabel(string $type): string
    {
        return match ($type) {
            'youtube' => 'YouTube',
            'vimeo' => 'Vimeo',
            'drive' => 'Google Drive',
            'upload' => 'Video tải lên',
            'file' => 'Tệp video',
            default => 'Liên kết',
        };
    }

    private function fallbackVideoTitle(string $url, string $type): string
    {
        if ($type === 'upload' || $type === 'file') {
            $path = parse_url($url, PHP_URL_PATH) ?: $url;
            $base = pathinfo(basename($path), PATHINFO_FILENAME);

            return $base !== '' ? str_replace(['-', '_'], ' ', $base) : 'Video bài học';
        }

        return match ($type) {
            'youtube' => 'Video YouTube',
            'vimeo' => 'Video Vimeo',
            'drive' => 'Video Google Drive',
            default => 'Video bài giảng',
        };
    }
}
