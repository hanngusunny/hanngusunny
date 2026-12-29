<?php

namespace App\Services;

use App\Models\Course;
use App\Models\StudyProgram;
use App\Models\StudyProgramAssessment;
use App\Models\StudyProgramAssessmentQuestion;
use App\Models\StudyProgramKnowledgeReview;
use App\Models\StudyProgramKnowledgeReviewQuestion;
use App\Models\StudyProgramSession;
use App\Models\StudyProgramSessionQuestion;
use App\Support\MediaUrl;
use App\Support\Questions\QuestionParser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class AdminExerciseStudioService
{
    public const SESSION_GROUPS = [
        'pre' => [
            'key' => 'pre',
            'label' => 'Trước buổi học',
            'short' => 'Trước buổi',
            'desc' => 'Bài tập chuẩn bị trước khi vào lớp',
            'icon' => 'fa-book-open',
            'allow_all_types' => true,
        ],
        'post_practice' => [
            'key' => 'post_practice',
            'label' => 'Sau buổi học',
            'short' => 'Sau buổi',
            'desc' => 'Bài tập về nhà củng cố kiến thức sau buổi học',
            'icon' => 'fa-lightbulb',
            'allow_all_types' => true,
        ],
        'review' => [
            'key' => 'review',
            'label' => 'Bài kiểm tra',
            'short' => 'Kiểm tra bài cũ',
            'desc' => 'Kiểm tra bài cũ đầu buổi học',
            'icon' => 'fa-rotate-left',
            'allow_all_types' => true,
        ],
        'quiz' => [
            'key' => 'quiz',
            'label' => 'Trắc nghiệm trong buổi',
            'short' => 'Trắc nghiệm live',
            'desc' => 'Câu hỏi trắc nghiệm phát nhanh trong giờ học',
            'icon' => 'fa-list-check',
            'allow_all_types' => false,
        ],
    ];

    public function __construct(private QuestionParser $parser)
    {
    }

    /**
     * Build full workspace payload for the dedicated Admin "Nhập bài tập" screen.
     *
     * @return array<string, mixed>
     */
    public function buildWorkspace(
        ?int $programId = null,
        ?string $mode = null,
        ?int $targetId = null,
        ?string $group = null
    ): array {
        $programs = StudyProgram::query()
            ->withCount(['levels', 'sessions', 'assessments', 'knowledgeReviews'])
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->get();

        $selectedProgram = ($programId ? $programs->firstWhere('id', $programId) : null)
            ?? $programs->first();

        $mode = in_array($mode, ['session', 'assessment', 'exam', 'review'], true) ? $mode : 'session';
        $group = array_key_exists((string) $group, self::SESSION_GROUPS) ? (string) $group : 'post_practice';

        $courseCount = 0;
        $sessions = collect();
        $assessments = collect();
        $tests = collect();
        $exams = collect();
        $reviews = collect();
        $selectedSession = null;
        $selectedAssessment = null;
        $selectedReview = null;
        $sessionGroupCounts = ['pre' => 0, 'post_practice' => 0, 'review' => 0, 'quiz' => 0];
        $activeQuestions = [];

        if ($selectedProgram) {
            if (Schema::hasTable('courses') && Schema::hasColumn('courses', 'program_id')) {
                $courseCount = Course::query()->where('program_id', $selectedProgram->id)->count();
            }

            $selectedProgram->load([
                'levels.sessions' => function ($query) {
                    $query->withCount([
                        'questions',
                        'questions as pre_count' => fn ($q) => $q->where('question_group', 'pre'),
                        'questions as review_count' => fn ($q) => $q->where('question_group', 'review'),
                        'questions as quiz_count' => fn ($q) => $q->where('question_group', 'quiz'),
                        'questions as post_practice_count' => fn ($q) => $q->where('question_group', 'post_practice'),
                    ])->orderBy('sort_order')->orderBy('id');
                },
                'assessments' => fn ($q) => $q->withCount('questions')->orderBy('sort_order')->orderBy('id'),
                'knowledgeReviews' => fn ($q) => $q->withCount('questions')->orderBy('sort_order')->orderBy('id'),
            ]);

            $order = 0;
            foreach ($selectedProgram->levels as $level) {
                foreach ($level->sessions as $s) {
                    $order++;
                    $s->setAttribute('display_number', $order);
                    $s->setAttribute('level_title', $level->title);
                    $sessions->push($s);
                }
            }

            $allAssessments = $selectedProgram->assessments;
            $tests = $allAssessments
                ->filter(static fn (StudyProgramAssessment $item): bool => $item->isTest())
                ->values();
            $exams = $allAssessments
                ->filter(static fn (StudyProgramAssessment $item): bool => $item->isExam())
                ->values();
            $reviews = $selectedProgram->knowledgeReviews;

            if ($mode === 'assessment' && $targetId && ! $tests->firstWhere('id', $targetId) && $exams->firstWhere('id', $targetId)) {
                $mode = 'exam';
            } elseif ($mode === 'exam' && $targetId && ! $exams->firstWhere('id', $targetId) && $tests->firstWhere('id', $targetId)) {
                $mode = 'assessment';
            }

            if ($mode === 'assessment') {
                $assessments = $tests;
                $selectedAssessment = ($targetId ? $tests->firstWhere('id', $targetId) : null)
                    ?? $tests->first();
                if ($selectedAssessment) {
                    $activeQuestions = $this->listAssessmentQuestions($selectedProgram, $selectedAssessment);
                }
            } elseif ($mode === 'exam') {
                $assessments = $exams;
                $selectedAssessment = ($targetId ? $exams->firstWhere('id', $targetId) : null)
                    ?? $exams->first();
                if ($selectedAssessment) {
                    $activeQuestions = $this->listAssessmentQuestions($selectedProgram, $selectedAssessment);
                }
            } elseif ($mode === 'review') {
                $assessments = $allAssessments;
                $selectedReview = ($targetId ? $reviews->firstWhere('id', $targetId) : null)
                    ?? $reviews->first();
                if ($selectedReview) {
                    $activeQuestions = $this->listReviewQuestions($selectedProgram, $selectedReview);
                }
            } else {
                $assessments = $allAssessments;
                $selectedSession = ($targetId ? $sessions->firstWhere('id', $targetId) : null)
                    ?? $sessions->first();
                if ($selectedSession) {
                    $sessionGroupCounts = [
                        'pre' => (int) ($selectedSession->pre_count ?? 0),
                        'post_practice' => (int) ($selectedSession->post_practice_count ?? 0),
                        'review' => (int) ($selectedSession->review_count ?? 0),
                        'quiz' => (int) ($selectedSession->quiz_count ?? 0),
                    ];
                    $activeQuestions = $this->listSessionQuestions($selectedProgram, $selectedSession, $group);
                }
            }
        }

        return [
            'programs' => $programs,
            'selectedProgram' => $selectedProgram,
            'courseCount' => $courseCount,
            'mode' => $mode,
            'group' => $group,
            'sessionGroups' => self::SESSION_GROUPS,
            'sessions' => $sessions,
            'assessments' => $assessments,
            'tests' => $tests,
            'exams' => $exams,
            'reviews' => $reviews,
            'selectedSession' => $selectedSession,
            'selectedAssessment' => $selectedAssessment,
            'selectedReview' => $selectedReview,
            'sessionGroupCounts' => $sessionGroupCounts,
            'activeQuestions' => $activeQuestions,
            'figmaTypes' => QuestionParser::figmaQuestionTypes(),
            'assessmentKinds' => StudyProgramAssessment::ASSESSMENT_KINDS,
            'examTypes' => StudyProgramAssessment::EXAM_TYPES,
            'maxExams' => AdminProgramWorkspaceService::MAX_EXAMS_PER_PROGRAM,
            'testCount' => $tests->count(),
            'examCount' => $exams->count(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listSessionQuestions(StudyProgram $program, StudyProgramSession $session, string $group): array
    {
        $rows = StudyProgramSessionQuestion::query()
            ->where('session_id', $session->id)
            ->where('question_group', $group)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $out = [];
        foreach ($rows->values() as $idx => $question) {
            $out[] = $this->toStudioDto(
                $question,
                $idx,
                'session',
                (int) $session->id,
                $group,
                route('admin.programs.sessions.questions.edit', [$program->id, $session->id, $question->id])
            );
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAssessmentQuestions(StudyProgram $program, StudyProgramAssessment $assessment): array
    {
        $rows = StudyProgramAssessmentQuestion::query()
            ->where('assessment_id', $assessment->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $out = [];
        foreach ($rows->values() as $idx => $question) {
            $out[] = $this->toStudioDto(
                $question,
                $idx,
                'assessment',
                (int) $assessment->id,
                'post_practice',
                route('admin.programs.assessments.questions.edit', [$program->id, $assessment->id, $question->id])
            );
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listReviewQuestions(StudyProgram $program, StudyProgramKnowledgeReview $review): array
    {
        $rows = StudyProgramKnowledgeReviewQuestion::query()
            ->where('knowledge_review_id', $review->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $out = [];
        foreach ($rows->values() as $idx => $question) {
            $out[] = $this->toStudioDto(
                $question,
                $idx,
                'review',
                (int) $review->id,
                'post_practice',
                route('admin.programs.reviews.questions.edit', [$program->id, $review->id, $question->id])
            );
        }

        return $out;
    }

    /**
     * Convert a persisted question model into the normalized Figma 13-type Studio DTO.
     *
     * @return array<string, mixed>
     */
    public function toStudioDto(
        Model $question,
        int $index,
        string $scope,
        int $targetId,
        string $group = 'post_practice',
        string $legacyEditUrl = ''
    ): array {
        $raw = $question->toArray();
        $dbType = QuestionParser::normalizeDbType((string) ($raw['question_type'] ?? 'choice'));
        $figmaCode = $this->parser->resolveFigmaTypeCode($raw);
        $figmaLabel = $this->parser->resolveFigmaTypeLabel($raw);
        $promptPlain = QuestionParser::plainTextFromHtml((string) ($raw['question_text'] ?? ''));

        $data = $this->extractStudioDataFromRow($raw, $figmaCode);
        $preview = $this->buildPreviewLine($figmaCode, $promptPlain, $data);

        $pointsVal = isset($raw['points']) && $raw['points'] !== null && $raw['points'] !== ''
            ? (float) $raw['points']
            : (($scope === 'assessment' || ($scope === 'session' && $group === 'review')) ? 1.0 : null);

        return [
            'id' => (int) ($raw['id'] ?? 0),
            'number' => $index + 1,
            'scope' => $scope,
            'target_id' => $targetId,
            'group' => $group,
            'section_key' => isset($raw['section_key']) ? (string) $raw['section_key'] : null,
            'figma_code' => $figmaCode,
            'figma_label' => $figmaLabel,
            'db_type' => $dbType,
            'preview' => $preview,
            'points' => $pointsVal,
            'is_legacy' => false,
            'legacy_edit_url' => $legacyEditUrl,
            'data' => $data,
        ];
    }

    /**
     * Extract normalized studio fields from a raw question row for editing in the Figma drawer.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function extractStudioDataFromRow(array $row, string $figmaCode): array
    {
        $promptPlain = QuestionParser::plainTextFromHtml((string) ($row['question_text'] ?? ''));
        $explanation = QuestionParser::plainTextFromHtml((string) ($row['answer_explanation'] ?? ''));
        $letters = ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'];

        if ($figmaCode === 'ox') {
            $figmaFields = $this->parser->decodeFigmaQuestionFields($row);
            $correctLetter = strtolower(trim((string) ($row['correct_answer'] ?? '')));
            $correctIdx = $correctLetter === 'a' ? 0 : ($correctLetter === 'b' ? 1 : null);

            return [
                'prompt' => $figmaFields['prompt'] !== '' ? $figmaFields['prompt'] : 'Chọn O nếu nhận định đúng, X nếu nhận định sai.',
                'content' => $figmaFields['content'] !== '' ? $figmaFields['content'] : ($figmaFields['prompt'] !== '' ? '' : $promptPlain),
                'options' => ['O', 'X'],
                'correct_index' => $correctIdx,
                'explanation' => $explanation,
            ];
        }

        if ($figmaCode === '01') {
            $figmaFields = $this->parser->decodeFigmaQuestionFields($row);
            $options = $this->parser->decodeChoiceOptions($row);
            while (count($options) < 4) {
                $options[] = '';
            }
            $correctLetter = strtolower(trim((string) ($row['correct_answer'] ?? '')));
            $correctIdx = array_search($correctLetter, $letters, true);

            return [
                'prompt' => $figmaFields['prompt'] !== '' ? $figmaFields['prompt'] : 'Chọn một đáp án đúng.',
                'content' => $figmaFields['content'] !== '' ? $figmaFields['content'] : ($figmaFields['prompt'] !== '' ? '' : $promptPlain),
                'options' => array_values($options),
                'correct_index' => $correctIdx === false ? null : (int) $correctIdx,
                'explanation' => $explanation,
            ];
        }

        if ($figmaCode === '02') {
            $figmaFields = $this->parser->decodeFigmaQuestionFields($row);
            $options = $this->parser->decodeChoiceOptions($row);
            while (count($options) < 4) {
                $options[] = '';
            }
            $selectedLetters = $this->parser->parseMultiSelectLetters((string) ($row['correct_answer'] ?? ''));
            $indices = [];
            foreach ($selectedLetters as $l) {
                $pos = array_search($l, $letters, true);
                if ($pos !== false) {
                    $indices[] = (int) $pos;
                }
            }

            return [
                'prompt' => $figmaFields['prompt'] !== '' ? $figmaFields['prompt'] : 'Chọn tất cả đáp án đúng.',
                'content' => $figmaFields['content'] !== '' ? $figmaFields['content'] : ($figmaFields['prompt'] !== '' ? '' : $promptPlain),
                'options' => array_values($options),
                'correct_indices' => $indices,
                'explanation' => $explanation,
            ];
        }

        if ($figmaCode === '03') {
            $figmaFields = $this->parser->decodeFigmaQuestionFields($row);
            $fb = $this->parser->decodeFillBlanksData($row);
            $template = (string) ($fb['template'] ?? '');
            $answers = $fb['answers'] ?? [];
            $alternatives = $fb['alternatives'] ?? [];
            $bracketText = $template !== ''
                ? $this->parser->formatFillBlanksBracketTemplate($template, $answers)
                : $promptPlain;

            $blanks = [];
            foreach ($answers as $i => $ans) {
                $blanks[] = [
                    'answer' => trim((string) $ans),
                    'alternative' => trim((string) ($alternatives[$i] ?? '')),
                ];
            }

            return [
                'prompt' => $figmaFields['prompt'] !== '' ? $figmaFields['prompt'] : 'Điền từ hoặc tiểu từ vào chỗ trống.',
                'content' => $figmaFields['content'] !== '' ? $figmaFields['content'] : $bracketText,
                'blanks' => $blanks,
                'explanation' => $explanation,
            ];
        }

        if ($figmaCode === '04') {
            $wt = $this->parser->decodeWordTranslateData($row);
            $words = [];
            foreach ($wt['items'] ?? [] as $item) {
                $words[] = [
                    'source' => trim((string) ($item['source'] ?? '')),
                    'answer' => trim((string) ($item['answer'] ?? '')),
                ];
            }
            while (count($words) < 3) {
                $words[] = ['source' => '', 'answer' => ''];
            }

            return [
                'prompt' => $promptPlain,
                'words' => $words,
                'columns' => ((int) ($wt['columns'] ?? 1) === 2) ? 2 : 1,
            ];
        }

        if ($figmaCode === '05') {
            $figmaFields = $this->parser->decodeFigmaQuestionFields($row);
            $tokens = $this->parser->decodeWordOrderTokens($row);
            $savedSeparator = (string) ($figmaFields['separator'] ?? '');
            if (in_array($savedSeparator, ['space', 'slash', 'comma'], true)) {
                $separator = $savedSeparator;
            } else {
                $hasSpaceInToken = false;
                foreach ($tokens as $tk) {
                    if (str_contains((string) $tk, ' ')) {
                        $hasSpaceInToken = true;
                        break;
                    }
                }
                $separator = $hasSpaceInToken ? 'slash' : 'space';
            }
            $glue = match ($separator) {
                'slash' => ' / ',
                'comma' => ', ',
                default => ' ',
            };

            return [
                'prompt' => $figmaFields['prompt'] !== '' ? $figmaFields['prompt'] : 'Sắp xếp thành câu hoàn chỉnh.',
                'content' => $figmaFields['content'] !== '' ? $figmaFields['content'] : ($figmaFields['prompt'] !== '' ? '' : $promptPlain),
                'sentence' => implode($glue, $tokens),
                'separator' => $separator,
                'tokens' => array_values($tokens),
            ];
        }

        if ($figmaCode === '06') {
            $rawPairs = $this->parser->decodeWordLinkPairs($row);
            $pairs = [];
            foreach ($rawPairs as $pair) {
                $pairs[] = [
                    'left' => trim((string) ($pair['a_value'] ?? '')),
                    'right' => trim((string) ($pair['b_value'] ?? '')),
                ];
            }
            while (count($pairs) < 3) {
                $pairs[] = ['left' => '', 'right' => ''];
            }

            return [
                'prompt' => $promptPlain,
                'pairs' => $pairs,
            ];
        }

        if ($figmaCode === '07') {
            $rawPairs = $this->parser->decodeWordLinkPairs($row);
            $pairs = [];
            foreach ($rawPairs as $pair) {
                $img = trim((string) ($pair['a_value'] ?? ''));
                $pairs[] = [
                    'image' => $img,
                    'image_url' => $img !== '' ? MediaUrl::to($img) : '',
                    'image_name' => $img !== '' ? basename(str_replace('\\', '/', $img)) : '',
                    'right' => trim((string) ($pair['b_value'] ?? '')),
                ];
            }
            while (count($pairs) < 3) {
                $pairs[] = ['image' => '', 'image_url' => '', 'image_name' => '', 'right' => ''];
            }

            return [
                'prompt' => $promptPlain,
                'pairs' => $pairs,
            ];
        }

        if ($figmaCode === '08') {
            $cs = $this->parser->decodeCategorySortData($row);
            $groups = [];
            foreach ($cs['groups'] ?? [] as $g) {
                $gid = (string) ($g['id'] ?? '');
                $words = [];
                foreach ($cs['items'] ?? [] as $it) {
                    if ((string) ($it['group_id'] ?? '') === $gid) {
                        $text = trim((string) ($it['text'] ?? ''));
                        if ($text !== '') {
                            $words[] = $text;
                        }
                    }
                }
                $groups[] = [
                    'label' => trim((string) ($g['label'] ?? '')),
                    'words' => $words,
                ];
            }
            while (count($groups) < 2) {
                $groups[] = ['label' => '', 'words' => []];
            }

            return [
                'prompt' => $promptPlain,
                'groups' => $groups,
            ];
        }

        if ($figmaCode === '09') {
            $rawPairs = $this->parser->decodeMemoryPairs($row);
            $pairs = [];
            foreach ($rawPairs as $pair) {
                $img = trim((string) ($pair['image'] ?? ''));
                $pairs[] = [
                    'word' => trim((string) ($pair['label'] ?? '')),
                    'image' => $img,
                    'image_url' => $img !== '' ? MediaUrl::to($img) : '',
                    'image_name' => $img !== '' ? basename(str_replace('\\', '/', $img)) : '',
                ];
            }
            while (count($pairs) < 3) {
                $pairs[] = ['word' => '', 'image' => '', 'image_url' => '', 'image_name' => ''];
            }

            return [
                'prompt' => $promptPlain,
                'pairs' => $pairs,
            ];
        }

        if ($figmaCode === '10') {
            $figmaFields = $this->parser->decodeFigmaQuestionFields($row);

            return [
                'prompt' => $figmaFields['prompt'] !== '' ? $figmaFields['prompt'] : $promptPlain,
                'content' => $figmaFields['content'] !== '' ? $figmaFields['content'] : '',
                'reference' => trim(QuestionParser::plainTextFromHtml((string) ($row['correct_answer'] ?? ''))),
            ];
        }

        if ($figmaCode === '11') {
            $et = $this->parser->decodeEssayTranslateData($row);
            $sentences = $et['sentences'] ?? [];
            while (count($sentences) < 2) {
                $sentences[] = ['prompt' => '', 'reference' => ''];
            }

            // Extract lead instruction line before numbered list if present
            $leadPrompt = $promptPlain;
            if (preg_match('/^([^\r\n]+)/u', $promptPlain, $m) === 1) {
                $firstLine = trim($m[1]);
                if ($firstLine !== '' && ! preg_match('/^\(1\)/', $firstLine)) {
                    $leadPrompt = $firstLine;
                }
            }

            return [
                'prompt' => $leadPrompt,
                'grammar_note' => trim((string) ($et['grammar_note'] ?? '')),
                'sentences' => $sentences,
            ];
        }

        if ($figmaCode === '12') {
            $pa = $this->parser->decodePhatAmBundle($row);
            $subQuestions = $this->extractSubQuestions($pa['questions'] ?? []);
            $storedPrompt = trim((string) ($pa['prompt'] ?? ''));
            $questionPrompt = trim($promptPlain);

            return [
                'prompt' => $questionPrompt,
                'reading_text' => $storedPrompt,
                'require_recording' => (bool) ($pa['require_recording'] ?? false),
                'max_duration_seconds' => (int) ($pa['max_duration_seconds'] ?? 0),
                'recording_points' => $pa['recording_points'] ?? null,
                'sub_questions' => $subQuestions,
            ];
        }

        if ($figmaCode === '13') {
            $ls = $this->parser->decodeListeningBundle($row);
            $audio = trim((string) ($ls['audio'] ?? ''));
            $audioName = trim((string) ($ls['audio_name'] ?? ''));
            if ($audioName === '' && $audio !== '') {
                $audioName = basename(str_replace('\\', '/', $audio));
            }
            $ttsText = trim((string) ($ls['text'] ?? ''));
            $subQuestions = $this->extractSubQuestions($ls['questions'] ?? []);

            return [
                'prompt' => $promptPlain,
                'audio' => $audio,
                'audio_url' => $audio !== '' ? $this->parser->resolveListeningAudioUrl($audio) : '',
                'audio_name' => $audioName,
                'tts_text' => $ttsText,
                'max_plays' => $this->parser->normalizeListeningMaxPlays($ls['max_plays'] ?? 0),
                'sub_questions' => $subQuestions,
            ];
        }

        return [
            'prompt' => $promptPlain,
        ];
    }

    /**
     * Validate Figma 13-type studio payload on the server, returning exact Vietnamese inline & toast messages.
     *
     * @param  array<string, mixed>  $data
     * @return array{valid: bool, toast: string, errors: array<string, string>}
     */
    public function validateStudioPayload(string $figmaCode, array $data, string $group = 'post_practice', bool $isSubQuestion = false): array
    {
        $errors = [];
        $toast = '';

        $fail = static function (string $field, string $msg, string $toastMsg = '') use (&$errors, &$toast): void {
            if (! isset($errors[$field])) {
                $errors[$field] = $msg;
            }
            if ($toast === '') {
                $toast = $toastMsg !== '' ? $toastMsg : $msg;
            }
        };

        switch ($figmaCode) {
            case 'ox':
                $prompt = trim((string) ($data['prompt'] ?? ''));
                $content = trim((string) ($data['content'] ?? ''));
                if ($prompt === '' && $content === '') {
                    $fail('prompt', 'Nhập đề bài hoặc nội dung câu hỏi.', 'Chưa lưu được: thiếu đề bài hoặc nội dung câu hỏi.');
                }
                $correctIdx = $data['correct_index'] ?? null;
                if ($correctIdx === null || $correctIdx === '' || ! is_numeric($correctIdx) || ! in_array((int) $correctIdx, [0, 1], true)) {
                    $fail('correct', 'Chưa chọn O hoặc X. Bấm nút tròn bên trái lựa chọn đúng.', 'Chưa lưu được: chưa chọn O hoặc X.');
                }
                break;

            case '01':
                $prompt = trim((string) ($data['prompt'] ?? ''));
                $content = trim((string) ($data['content'] ?? ''));
                if ($prompt === '' && $content === '') {
                    $fail('prompt', 'Nhập đề bài hoặc nội dung câu hỏi.', 'Chưa lưu được: thiếu đề bài hoặc nội dung câu hỏi.');
                }
                $options = array_map(static fn ($v) => trim((string) $v), (array) ($data['options'] ?? []));
                $nonEmpty = array_filter($options, static fn ($v) => $v !== '');
                if (count($nonEmpty) < 2) {
                    $fail('options', 'Nhập ít nhất 2 đáp án.', 'Chưa lưu được: cần ít nhất 2 đáp án.');
                }
                $correctIdx = $data['correct_index'] ?? null;
                if ($correctIdx === null || $correctIdx === '' || ! is_numeric($correctIdx) || ! isset($options[(int) $correctIdx]) || $options[(int) $correctIdx] === '') {
                    $fail('correct', 'Chưa chọn đáp án đúng. Bấm nút tròn bên trái đáp án đúng.', 'Chưa lưu được: chưa chọn đáp án đúng.');
                }
                break;

            case '02':
                $prompt = trim((string) ($data['prompt'] ?? ''));
                $content = trim((string) ($data['content'] ?? ''));
                if ($prompt === '' && $content === '') {
                    $fail('prompt', 'Nhập đề bài hoặc nội dung câu hỏi.', 'Chưa lưu được: thiếu đề bài hoặc nội dung câu hỏi.');
                }
                $options = array_map(static fn ($v) => trim((string) $v), (array) ($data['options'] ?? []));
                $nonEmpty = array_filter($options, static fn ($v) => $v !== '');
                if (count($nonEmpty) < 2) {
                    $fail('options', 'Nhập ít nhất 2 đáp án.', 'Chưa lưu được: cần ít nhất 2 đáp án.');
                }
                $selected = array_values(array_filter(
                    (array) ($data['correct_indices'] ?? []),
                    static fn ($idx) => is_numeric($idx) && isset($options[(int) $idx]) && $options[(int) $idx] !== ''
                ));
                if ($selected === []) {
                    $fail('correct', 'Chưa có đáp án đúng nào. Tick ít nhất 1 đáp án.', 'Chưa lưu được: chưa tick đáp án đúng.');
                }
                break;

            case '03':
                $prompt = trim((string) ($data['prompt'] ?? ''));
                if (! $isSubQuestion && $prompt === '') {
                    $fail('prompt', 'Nhập đề bài trước khi lưu.', 'Chưa lưu được: thiếu đề bài.');
                }
                $content = trim((string) ($data['content'] ?? ''));
                if ($content === '') {
                    $fail('content', 'Nhập nội dung có chứa ô trống [đáp án].', 'Chưa lưu được: thiếu nội dung câu hỏi.');
                } else {
                    $parsed = $this->parser->parseFillBlanksBracketTemplate($content);
                    $blanksInput = is_array($data['blanks'] ?? null) ? array_values($data['blanks']) : [];
                    if (count($parsed['answers']) < 1) {
                        $fail('content', 'Chưa có ô trống. Đặt đáp án trong dấu [ ] để tạo ô trống.', 'Chưa lưu được: chưa có ô trống trong nội dung.');
                    } else {
                        foreach ($parsed['answers'] as $idx => $detectedAns) {
                            $overrideAns = trim((string) ($blanksInput[$idx]['answer'] ?? ''));
                            $effective = $overrideAns !== '' ? $overrideAns : trim((string) $detectedAns);
                            if ($effective === '') {
                                $n = $idx + 1;
                                $fail("blank_{$idx}", "Nhập đáp án cho ô {$n}.", "Chưa lưu được: ô {$n} chưa có đáp án.");
                            }
                        }
                    }
                }
                break;

            case '04':
                $prompt = trim((string) ($data['prompt'] ?? ''));
                if (! $isSubQuestion && $prompt === '') {
                    $fail('prompt', 'Nhập đề bài trước khi lưu.', 'Chưa lưu được: thiếu đề bài.');
                }
                $words = is_array($data['words'] ?? null) ? array_values($data['words']) : [];
                $filledCount = 0;
                $missingAnswerCount = 0;
                $missingSourceCount = 0;
                foreach ($words as $idx => $row) {
                    $src = trim((string) ($row['source'] ?? ''));
                    $ans = trim((string) ($row['answer'] ?? ''));
                    if ($src === '' && $ans === '') {
                        continue;
                    }
                    if ($src !== '' && $ans === '') {
                        $missingAnswerCount++;
                        $fail("word_answer_{$idx}", 'Nhập đáp án cho từ này');
                    } elseif ($src === '' && $ans !== '') {
                        $missingSourceCount++;
                        $fail("word_source_{$idx}", 'Nhập từ cần dịch');
                    } else {
                        $filledCount++;
                    }
                }
                if ($missingAnswerCount > 0) {
                    $toast = "Chưa lưu được: {$missingAnswerCount} từ chưa có đáp án.";
                } elseif ($missingSourceCount > 0) {
                    $toast = "Chưa lưu được: {$missingSourceCount} dòng chưa nhập từ.";
                } elseif ($filledCount < 1) {
                    $fail('words', 'Thêm ít nhất 1 cặp Từ và Nghĩa.', 'Chưa lưu được: chưa nhập từ cần dịch.');
                }
                break;

            case '05':
                $prompt = trim((string) ($data['prompt'] ?? ''));
                if (! $isSubQuestion && $prompt === '') {
                    $fail('prompt', 'Nhập đề bài trước khi lưu.', 'Chưa lưu được: thiếu đề bài.');
                }
                $sentence = trim((string) ($data['sentence'] ?? ''));
                $separator = (string) ($data['separator'] ?? 'space');
                $tokens = $this->splitWordOrderSentence($sentence, $separator);
                if ($sentence === '') {
                    $fail('sentence', 'Nhập câu đúng trước khi lưu.', 'Chưa lưu được: thiếu câu đúng.');
                } elseif (count($tokens) < 2) {
                    $hint = match ($separator) {
                        'slash' => 'Câu chỉ có 1 mảnh. Thêm dấu / giữa các cụm từ để tách mảnh.',
                        'comma' => 'Câu chỉ có 1 mảnh. Thêm dấu phẩy giữa các cụm từ để tách mảnh.',
                        default => 'Câu chỉ có 1 mảnh. Thêm dấu cách giữa các từ để tách mảnh.',
                    };
                    $fail('sentence', $hint, 'Chưa lưu được: câu cần tách thành ít nhất 2 mảnh.');
                }
                break;

            case '06':
                $prompt = trim((string) ($data['prompt'] ?? ''));
                if (! $isSubQuestion && $prompt === '') {
                    $fail('prompt', 'Nhập đề bài trước khi lưu.', 'Chưa lưu được: thiếu đề bài.');
                }
                $pairs = is_array($data['pairs'] ?? null) ? array_values($data['pairs']) : [];
                $seenLeft = [];
                $validPairs = 0;
                foreach ($pairs as $idx => $pair) {
                    $left = trim((string) ($pair['left'] ?? ''));
                    $right = trim((string) ($pair['right'] ?? ''));
                    if ($left === '' && $right === '') {
                        continue;
                    }
                    if ($left === '') {
                        $fail("pair_left_{$idx}", 'Nhập vế trái cho cặp này.', 'Chưa lưu được: có cặp thiếu vế trái.');
                        continue;
                    }
                    if ($right === '') {
                        $fail("pair_right_{$idx}", 'Nhập vế phải cho cặp này.', 'Chưa lưu được: có cặp thiếu vế phải.');
                        continue;
                    }
                    $norm = mb_strtolower($left);
                    if (isset($seenLeft[$norm])) {
                        $firstNum = $seenLeft[$norm] + 1;
                        $fail("pair_left_{$idx}", "Vế trái bị trùng với cặp {$firstNum}", 'Chưa lưu được: vế trái bị trùng.');
                    } else {
                        $seenLeft[$norm] = $idx;
                        $validPairs++;
                    }
                }
                if ($validPairs < 2 && $errors === []) {
                    $fail('pairs', 'Nhập ít nhất 2 cặp đầy đủ.', 'Chưa lưu được: cần ít nhất 2 cặp nối từ.');
                }
                break;

            case '07':
                $prompt = trim((string) ($data['prompt'] ?? ''));
                if (! $isSubQuestion && $prompt === '') {
                    $fail('prompt', 'Nhập đề bài trước khi lưu.', 'Chưa lưu được: thiếu đề bài.');
                }
                $pairs = is_array($data['pairs'] ?? null) ? array_values($data['pairs']) : [];
                $validPairs = 0;
                foreach ($pairs as $idx => $pair) {
                    $img = trim((string) ($pair['image'] ?? ''));
                    $right = trim((string) ($pair['right'] ?? ''));
                    if ($img === '' && $right === '') {
                        continue;
                    }
                    $n = $idx + 1;
                    if ($img === '') {
                        $fail("pair_image_{$idx}", 'Chưa có ảnh · Tải ảnh lên', "Chưa lưu được: cặp {$n} chưa có ảnh.");
                    } elseif ($right === '') {
                        $fail("pair_right_{$idx}", 'Nhập từ tương ứng cho ảnh này.', "Chưa lưu được: cặp {$n} chưa nhập từ.");
                    } else {
                        $validPairs++;
                    }
                }
                if ($validPairs < 2 && $errors === []) {
                    $fail('pairs', 'Thêm ít nhất 2 cặp ảnh – từ.', 'Chưa lưu được: cần ít nhất 2 cặp ảnh – từ.');
                }
                break;

            case '08':
                $prompt = trim((string) ($data['prompt'] ?? ''));
                if (! $isSubQuestion && $prompt === '') {
                    $fail('prompt', 'Nhập đề bài trước khi lưu.', 'Chưa lưu được: thiếu đề bài.');
                }
                $groups = is_array($data['groups'] ?? null) ? array_values($data['groups']) : [];
                $validGroups = 0;
                $seenWords = [];
                foreach ($groups as $idx => $g) {
                    $label = trim((string) ($g['label'] ?? ''));
                    $words = array_values(array_filter(
                        array_map(static fn ($w) => trim((string) $w), (array) ($g['words'] ?? [])),
                        static fn ($w) => $w !== ''
                    ));
                    if ($label === '' && $words === []) {
                        continue;
                    }
                    $n = $idx + 1;
                    if ($label === '') {
                        $fail("group_label_{$idx}", "Nhập tên cho nhóm {$n}.", "Chưa lưu được: nhóm {$n} chưa có tên.");
                    }
                    if ($words === []) {
                        $fail("group_words_{$idx}", 'Nhóm chưa có từ nào. Thêm ít nhất 1 từ.', "Chưa lưu được: nhóm {$n} chưa có từ nào.");
                    }
                    foreach ($words as $w) {
                        $norm = mb_strtolower($w);
                        if (isset($seenWords[$norm])) {
                            $fail("group_words_{$idx}", "Từ \"{$w}\" bị trùng giữa các nhóm. Mỗi từ chỉ thuộc một nhóm.", 'Chưa lưu được: có từ trùng giữa các nhóm.');
                        } else {
                            $seenWords[$norm] = $idx;
                        }
                    }
                    if ($label !== '' && $words !== []) {
                        $validGroups++;
                    }
                }
                if ($validGroups < 2 && $errors === []) {
                    $fail('groups', 'Cần ít nhất 2 nhóm, mỗi nhóm có tối thiểu 1 từ.', 'Chưa lưu được: cần ít nhất 2 nhóm phân loại.');
                }
                break;

            case '09':
                $prompt = trim((string) ($data['prompt'] ?? ''));
                if (! $isSubQuestion && $prompt === '') {
                    $fail('prompt', 'Nhập đề bài trước khi lưu.', 'Chưa lưu được: thiếu đề bài.');
                }
                $pairs = is_array($data['pairs'] ?? null) ? array_values($data['pairs']) : [];
                $validPairs = 0;
                foreach ($pairs as $idx => $pair) {
                    $word = trim((string) ($pair['word'] ?? ''));
                    $img = trim((string) ($pair['image'] ?? ''));
                    if ($word === '' && $img === '') {
                        continue;
                    }
                    $n = $idx + 1;
                    if ($word === '') {
                        $fail("pair_word_{$idx}", "Nhập từ cho cặp {$n}.", "Chưa lưu được: cặp {$n} chưa nhập từ.");
                    } elseif ($img === '') {
                        $fail("pair_image_{$idx}", "Cặp {$n} chưa có ảnh.", "Chưa lưu được: cặp {$n} chưa có ảnh.");
                    } else {
                        $validPairs++;
                    }
                }
                if ($validPairs < 2 && $errors === []) {
                    $fail('pairs', 'Cần ít nhất 2 cặp từ – ảnh để tạo bộ lật thẻ.', 'Chưa lưu được: cần ít nhất 2 cặp từ – ảnh.');
                }
                break;

            case '10':
                $prompt = trim((string) ($data['prompt'] ?? ''));
                $content = trim((string) ($data['content'] ?? ''));
                if ($prompt === '' && $content === '') {
                    $fail('prompt', 'Nhập đề bài hoặc nội dung câu hỏi.', 'Chưa lưu được: thiếu đề bài hoặc nội dung câu hỏi.');
                }
                break;

            case '11':
                $prompt = trim((string) ($data['prompt'] ?? ''));
                if (! $isSubQuestion && $prompt === '') {
                    $fail('prompt', 'Nhập đề bài trước khi lưu.', 'Chưa lưu được: thiếu đề bài.');
                }
                $sentences = is_array($data['sentences'] ?? null) ? array_values($data['sentences']) : [];
                $validSentences = 0;
                foreach ($sentences as $idx => $row) {
                    $text = trim((string) ($row['prompt'] ?? ''));
                    $ref = trim((string) ($row['reference'] ?? ''));
                    $n = $idx + 1;
                    if ($text === '' && $ref !== '') {
                        $fail("sentence_{$idx}", "Câu ({$n}) chưa có nội dung. Nhập câu hoặc xóa dòng này.", "Chưa lưu được: câu ({$n}) chưa có nội dung.");
                    } elseif ($text !== '') {
                        $validSentences++;
                    }
                }
                if ($validSentences < 1 && $errors === []) {
                    $fail('sentence_0', 'Nhập nội dung câu cần dịch.', 'Chưa lưu được: chưa có câu cần dịch nào.');
                }
                break;

            case '12':
                $prompt = trim((string) ($data['prompt'] ?? ''));
                $reading = trim((string) ($data['reading_text'] ?? ''));
                $requireRecording = $this->parser->normalizePhatAmRequireRecording($data['require_recording'] ?? false);
                $hasSubQuestions = count(array_filter((array) ($data['sub_questions'] ?? []), 'is_array')) > 0;
                if ($prompt === '' && $reading === '') {
                    $fail('prompt', 'Nhập đề bài hoặc đoạn văn trước khi lưu.', 'Chưa lưu được: thiếu đề bài hoặc đoạn văn.');
                }
                if (! $hasSubQuestions && ! $requireRecording) {
                    $fail('sub_questions', 'Thêm ít nhất 1 câu hỏi nhỏ hoặc bật yêu cầu ghi âm.', 'Chưa lưu được: thiếu câu hỏi nhỏ.');
                }
                $this->validateSubQuestions((array) ($data['sub_questions'] ?? []), $fail, '1');
                break;

            case '13':
                $prompt = trim((string) ($data['prompt'] ?? ''));
                if ($prompt === '') {
                    $fail('prompt', 'Nhập đề bài trước khi lưu.', 'Chưa lưu được: thiếu đề bài.');
                }
                $audio = trim((string) ($data['audio'] ?? ''));
                $ttsText = trim((string) ($data['tts_text'] ?? ''));
                $hasSubQuestions = count(array_filter((array) ($data['sub_questions'] ?? []), 'is_array')) > 0;
                if ($audio === '' && $ttsText === '') {
                    $fail('audio', 'Chưa có tệp nghe. Tải tệp lên trước khi lưu.', 'Chưa lưu được: '.($hasSubQuestions ? 'chưa có file audio.' : 'thiếu file audio và câu hỏi nhỏ.'));
                }
                if (! $hasSubQuestions) {
                    $fail('sub_questions', 'Thêm ít nhất 1 câu hỏi nhỏ trước khi lưu.', 'Chưa lưu được: '.(($audio !== '' || $ttsText !== '') ? 'thiếu câu hỏi nhỏ.' : 'thiếu file audio và câu hỏi nhỏ.'));
                }
                $this->validateSubQuestions((array) ($data['sub_questions'] ?? []), $fail, '');
                break;

            default:
                $fail('type', 'Dạng câu hỏi không hợp lệ.');
                break;
        }

        return [
            'valid' => $errors === [],
            'toast' => $toast,
            'errors' => $errors,
        ];
    }

    /**
     * Convert validated Figma 13-type payload into the exact POST `$item` shape for `QuestionParser`.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function toQuestionParserPostItem(string $figmaCode, array $data, ?float $points = null): array
    {
        $letters = ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'];
        $item = [];

        if ($points !== null && $points > 0) {
            $item['points'] = $points;
        }

        switch ($figmaCode) {
            case 'ox':
                $promptOx = trim((string) ($data['prompt'] ?? ''));
                $contentOx = trim((string) ($data['content'] ?? ''));
                $origIdxOx = $data['correct_index'] ?? null;
                $correctLetterOx = ($origIdxOx !== null && $origIdxOx !== '' && is_numeric($origIdxOx))
                    ? ((int) $origIdxOx === 1 ? 'b' : ((int) $origIdxOx === 0 ? 'a' : ''))
                    : '';
                $item += [
                    'question_type' => 'choice',
                    'question_text' => $contentOx !== '' ? $contentOx : $promptOx,
                    'options' => ['O', 'X'],
                    'correct_answer' => $correctLetterOx,
                    'answer_explanation' => trim((string) ($data['explanation'] ?? '')),
                    'figma_question_json' => json_encode([
                        'type' => 'ox',
                        'prompt' => $promptOx,
                        'content' => $contentOx,
                    ], JSON_UNESCAPED_UNICODE),
                ];
                break;

            case '01':
                $options = array_values(array_filter(
                    array_map(static fn ($v) => trim((string) $v), (array) ($data['options'] ?? [])),
                    static fn ($v) => $v !== ''
                ));
                $rawOptions = array_map(static fn ($v) => trim((string) $v), (array) ($data['options'] ?? []));
                $correctLetter = '';
                $origIdx = $data['correct_index'] ?? null;
                if ($origIdx !== null && $origIdx !== '' && is_numeric($origIdx)) {
                    $compactIdx = 0;
                    foreach ($rawOptions as $i => $optText) {
                        if ($optText === '') {
                            continue;
                        }
                        if ((int) $i === (int) $origIdx) {
                            $correctLetter = $letters[$compactIdx] ?? '';
                            break;
                        }
                        $compactIdx++;
                    }
                }
                $prompt01 = trim((string) ($data['prompt'] ?? ''));
                $content01 = trim((string) ($data['content'] ?? ''));
                $item += [
                    'question_type' => 'choice',
                    'question_text' => $content01 !== '' ? $content01 : $prompt01,
                    'options' => $options,
                    'correct_answer' => $correctLetter,
                    'answer_explanation' => trim((string) ($data['explanation'] ?? '')),
                    'figma_question_json' => json_encode([
                        'prompt' => $prompt01,
                        'content' => $content01,
                    ], JSON_UNESCAPED_UNICODE),
                ];
                break;

            case '02':
                $rawOptions = array_map(static fn ($v) => trim((string) $v), (array) ($data['options'] ?? []));
                $selectedSet = array_flip(array_map('intval', (array) ($data['correct_indices'] ?? [])));
                $options = [];
                $correctLetters = [];
                foreach ($rawOptions as $i => $optText) {
                    if ($optText === '') {
                        continue;
                    }
                    $compactIdx = count($options);
                    $options[] = $optText;
                    if (isset($selectedSet[$i]) && isset($letters[$compactIdx])) {
                        $correctLetters[] = $letters[$compactIdx];
                    }
                }
                $prompt02 = trim((string) ($data['prompt'] ?? ''));
                $content02 = trim((string) ($data['content'] ?? ''));
                $item += [
                    'question_type' => 'multi_select',
                    'question_text' => $content02 !== '' ? $content02 : $prompt02,
                    'options' => $options,
                    'correct_answer' => implode(',', $correctLetters),
                    'answer_explanation' => trim((string) ($data['explanation'] ?? '')),
                    'figma_question_json' => json_encode([
                        'prompt' => $prompt02,
                        'content' => $content02,
                    ], JSON_UNESCAPED_UNICODE),
                ];
                break;

            case '03':
                $prompt = trim((string) ($data['content'] ?? ''));
                $parsed = $this->parser->parseFillBlanksBracketTemplate($prompt);
                $blanksInput = is_array($data['blanks'] ?? null) ? array_values($data['blanks']) : [];
                $answers = [];
                $alternatives = [];
                foreach ($parsed['answers'] as $idx => $ans) {
                    $overrideAns = trim((string) ($blanksInput[$idx]['answer'] ?? ''));
                    $answers[] = $overrideAns !== '' ? $overrideAns : trim((string) $ans);
                    $alternatives[] = trim((string) ($blanksInput[$idx]['alternative'] ?? ''));
                }
                $item += [
                    'question_type' => 'fill_blanks',
                    'question_text' => $parsed['template'],
                    'fill_blanks_json' => json_encode([
                        'template' => $parsed['template'],
                        'answers' => $answers,
                        'alternatives' => $alternatives,
                    ], JSON_UNESCAPED_UNICODE),
                    'answer_explanation' => trim((string) ($data['explanation'] ?? '')),
                    'figma_question_json' => json_encode([
                        'prompt' => trim((string) ($data['prompt'] ?? '')),
                        'content' => $prompt,
                    ], JSON_UNESCAPED_UNICODE),
                ];
                break;

            case '04':
                $words = [];
                foreach ((array) ($data['words'] ?? []) as $row) {
                    $src = trim((string) ($row['source'] ?? ''));
                    $ans = trim((string) ($row['answer'] ?? ''));
                    if ($src !== '' && $ans !== '') {
                        $words[] = [
                            'source_type' => 'text',
                            'source' => $src,
                            'answer' => $ans,
                        ];
                    }
                }
                $wtCols = ((int) ($data['columns'] ?? 1) === 2) ? 2 : 1;
                $item += [
                    'question_type' => 'word_translate',
                    'question_text' => trim((string) ($data['prompt'] ?? '')),
                    'word_translate_json' => json_encode([
                        'items' => $words,
                        'columns' => $wtCols,
                        'layout' => 'vertical',
                    ], JSON_UNESCAPED_UNICODE),
                ];
                break;

            case '05':
                $prompt05 = trim((string) ($data['prompt'] ?? ''));
                $content05 = trim((string) ($data['content'] ?? ''));
                $separator05 = (string) ($data['separator'] ?? 'space');
                if (! in_array($separator05, ['space', 'slash', 'comma'], true)) {
                    $separator05 = 'space';
                }
                $tokens = $this->splitWordOrderSentence(
                    trim((string) ($data['sentence'] ?? '')),
                    $separator05
                );
                $item += [
                    'question_type' => 'word_order',
                    'question_text' => $content05 !== '' ? $content05 : $prompt05,
                    'word_order_tokens_json' => json_encode($tokens, JSON_UNESCAPED_UNICODE),
                    'figma_question_json' => json_encode([
                        'prompt' => $prompt05,
                        'content' => $content05,
                        'separator' => $separator05,
                    ], JSON_UNESCAPED_UNICODE),
                ];
                break;

            case '06':
                $pairs = [];
                foreach ((array) ($data['pairs'] ?? []) as $pair) {
                    $left = trim((string) ($pair['left'] ?? ''));
                    $right = trim((string) ($pair['right'] ?? ''));
                    if ($left !== '' && $right !== '') {
                        $pairs[] = [
                            'a_type' => 'text',
                            'a_value' => $left,
                            'b_type' => 'text',
                            'b_value' => $right,
                        ];
                    }
                }
                $item += [
                    'question_type' => 'word_link',
                    'question_text' => trim((string) ($data['prompt'] ?? '')),
                    'word_link_pairs_json' => json_encode($pairs, JSON_UNESCAPED_UNICODE),
                ];
                break;

            case '07':
                $pairs = [];
                foreach ((array) ($data['pairs'] ?? []) as $pair) {
                    $img = trim((string) ($pair['image'] ?? ''));
                    $right = trim((string) ($pair['right'] ?? ''));
                    if ($img !== '' && $right !== '') {
                        $pairs[] = [
                            'a_type' => 'image',
                            'a_value' => $img,
                            'b_type' => 'text',
                            'b_value' => $right,
                        ];
                    }
                }
                $item += [
                    'question_type' => 'word_link',
                    'question_text' => trim((string) ($data['prompt'] ?? '')),
                    'word_link_pairs_json' => json_encode($pairs, JSON_UNESCAPED_UNICODE),
                ];
                break;

            case '08':
                $groups = [];
                $items = [];
                foreach ((array) ($data['groups'] ?? []) as $g) {
                    $label = trim((string) ($g['label'] ?? ''));
                    $words = array_values(array_filter(
                        array_map(static fn ($w) => trim((string) $w), (array) ($g['words'] ?? [])),
                        static fn ($w) => $w !== ''
                    ));
                    if ($label === '' || $words === []) {
                        continue;
                    }
                    $gid = (string) count($groups);
                    $groups[] = ['id' => $gid, 'label' => $label];
                    foreach ($words as $w) {
                        $items[] = [
                            'id' => (string) count($items),
                            'text' => $w,
                            'group_id' => $gid,
                        ];
                    }
                }
                $item += [
                    'question_type' => 'category_sort',
                    'question_text' => trim((string) ($data['prompt'] ?? '')),
                    'category_sort_json' => json_encode([
                        'groups' => $groups,
                        'items' => $items,
                    ], JSON_UNESCAPED_UNICODE),
                ];
                break;

            case '09':
                $pairs = [];
                foreach ((array) ($data['pairs'] ?? []) as $pair) {
                    $word = trim((string) ($pair['word'] ?? ''));
                    $img = trim((string) ($pair['image'] ?? ''));
                    if ($word !== '' && $img !== '') {
                        $pairs[] = [
                            'image' => $img,
                            'label' => $word,
                        ];
                    }
                }
                $item += [
                    'question_type' => 'memory_match',
                    'question_text' => trim((string) ($data['prompt'] ?? '')),
                    'memory_pairs_json' => json_encode($pairs, JSON_UNESCAPED_UNICODE),
                ];
                break;

            case '10':
                $prompt10 = trim((string) ($data['prompt'] ?? ''));
                $content10 = trim((string) ($data['content'] ?? ''));
                $item += [
                    'question_type' => 'fill',
                    'question_text' => $content10 !== '' ? $content10 : $prompt10,
                    'correct_answer' => trim((string) ($data['reference'] ?? '')),
                    'essay_translate_json' => '',
                    'figma_question_json' => json_encode([
                        'prompt' => $prompt10,
                        'content' => $content10,
                    ], JSON_UNESCAPED_UNICODE),
                ];
                break;

            case '11':
                $prompt = trim((string) ($data['prompt'] ?? ''));
                $grammar = trim((string) ($data['grammar_note'] ?? ''));
                $sentences = [];
                $refLines = [];
                foreach ((array) ($data['sentences'] ?? []) as $row) {
                    $text = trim((string) ($row['prompt'] ?? ''));
                    $ref = trim((string) ($row['reference'] ?? ''));
                    if ($text === '') {
                        continue;
                    }
                    $n = count($sentences) + 1;
                    $sentencePoints = $this->parser->normalizeOptionalItemPoints($row['points'] ?? null);
                    $sentences[] = ['prompt' => $text, 'reference' => $ref, 'points' => $sentencePoints];
                    if ($ref !== '') {
                        $refLines[] = "({$n}) {$ref}";
                    }
                }
                $item += [
                    'question_type' => 'fill',
                    'question_text' => $prompt,
                    'correct_answer' => implode("\n", $refLines),
                    'essay_translate_json' => json_encode([
                        'grammar_note' => $grammar,
                        'sentences' => $sentences,
                    ], JSON_UNESCAPED_UNICODE),
                ];
                $sentencePoints = array_values(array_filter(array_map(
                    fn ($sentence) => $this->parser->normalizeOptionalItemPoints($sentence['points'] ?? null),
                    $sentences
                ), static fn ($value) => $value !== null));
                if ($sentencePoints !== [] && count($sentencePoints) === count($sentences)) {
                    $item['points'] = array_sum($sentencePoints);
                }
                break;

            case '12':
                $prompt = trim((string) ($data['prompt'] ?? ''));
                $reading = trim((string) ($data['reading_text'] ?? ''));
                $maxDuration = $this->parser->normalizePhatAmMaxDuration($data['max_duration_seconds'] ?? 0);
                $requireRecording = $this->parser->normalizePhatAmRequireRecording($data['require_recording'] ?? false);
                $recordingPoints = $this->parser->normalizeOptionalItemPoints($data['recording_points'] ?? null);
                $subQuestions = $this->buildCompositeSubQuestions((array) ($data['sub_questions'] ?? []));
                if ($requireRecording && $recordingPoints !== null) {
                    $scoreParts = array_merge(
                        [$recordingPoints],
                        array_map(fn ($question) => $this->parser->normalizeOptionalItemPoints($question['points'] ?? null), $subQuestions)
                    );
                    $item['points'] = array_sum(array_filter($scoreParts, static fn ($value) => $value !== null));
                }
                $item += [
                    'question_type' => 'phat_am',
                    'question_text' => $prompt,
                    'phat_am_json' => json_encode([
                        'prompt' => $reading,
                        'require_recording' => $requireRecording,
                        'max_duration_seconds' => $maxDuration,
                        'recording_points' => $recordingPoints,
                        'questions' => $subQuestions,
                    ], JSON_UNESCAPED_UNICODE),
                ];
                break;

            case '13':
                $prompt = trim((string) ($data['prompt'] ?? ''));
                $audio = trim((string) ($data['audio'] ?? ''));
                $audioName = trim((string) ($data['audio_name'] ?? ''));
                $ttsText = trim((string) ($data['tts_text'] ?? ''));
                $maxPlays = $this->parser->normalizeListeningMaxPlays($data['max_plays'] ?? 0);
                $subQuestions = $this->buildCompositeSubQuestions((array) ($data['sub_questions'] ?? []));
                $item += [
                    'question_type' => 'listening',
                    'question_text' => $prompt,
                    'listening_json' => json_encode([
                        'text' => $ttsText,
                        'audio' => $audio,
                        'audio_name' => $audioName,
                        'max_plays' => $maxPlays,
                        'lang' => 'ko-KR',
                        'questions' => $subQuestions,
                    ], JSON_UNESCAPED_UNICODE),
                ];
                break;
        }

        return $item;
    }

    /**
     * @return list<string>
     */
    public function splitWordOrderSentence(string $sentence, string $separator = 'space'): array
    {
        $sentence = trim($sentence);
        if ($sentence === '') {
            return [];
        }

        $parts = match ($separator) {
            'slash' => preg_split('/\s*\/\s*/u', $sentence) ?: [],
            'comma' => preg_split('/\s*,\s*/u', $sentence) ?: [],
            default => preg_split('/\s+/u', $sentence) ?: [],
        };

        return array_values(array_filter(
            array_map(static fn ($t) => trim((string) $t), $parts),
            static fn ($t) => $t !== ''
        ));
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawQuestions
     * @return list<array<string, mixed>>
     */
    private function extractSubQuestions(array $rawQuestions): array
    {
        $letters = ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'];
        $validCodes = ['01', '02', '03', '04', '05', '06', '07', '08', '09', 'ox', '10', '11'];
        $out = [];

        foreach ($rawQuestions as $q) {
            if (! is_array($q)) {
                continue;
            }
            $rawChoiceQuestion = trim((string) ($q['choice_question'] ?? ''));
            $prompt = trim(QuestionParser::plainTextFromHtml($rawChoiceQuestion));
            $rawAnswerMode = trim((string) ($q['answer_mode'] ?? 'choice'));
            $mode = $rawAnswerMode === 'fill' ? 'fill' : 'choice';
            $rawCode = trim((string) ($q['figma_code'] ?? ''));
            $options = array_values(array_map(static fn ($v) => trim((string) $v), (array) ($q['options'] ?? [])));
            $ref = trim((string) ($q['correct_text'] ?? ''));
            $subData = is_array($q['sub_data'] ?? null) ? $q['sub_data'] : null;

            $hasLegacyData = $rawAnswerMode === 'true_false' && ! empty($q['true_false_items'])
                || $rawAnswerMode === 'multi_choice' && ! empty($q['multi_choice_items'])
                || $rawAnswerMode === 'word_link' && ! empty($q['word_link_pairs'])
                || $rawAnswerMode === 'fill_blanks' && ! empty($q['fill_blanks']['template']);

            if ($prompt === '' && $options === [] && $ref === '' && $subData === null && ! $hasLegacyData) {
                continue;
            }

            if (in_array($rawCode, $validCodes, true)) {
                $figmaCode = $rawCode;
            } elseif ($rawAnswerMode === 'multi_select') {
                $figmaCode = '02';
            } elseif ($rawAnswerMode === 'fill_blanks') {
                $figmaCode = '03';
            } elseif ($rawAnswerMode === 'word_link') {
                $wlPairs = is_array($q['word_link_pairs'] ?? null) ? $q['word_link_pairs'] : [];
                $hasImgPair = false;
                foreach ($wlPairs as $p) {
                    if (is_array($p) && (($p['a_type'] ?? '') === 'image' || ($p['b_type'] ?? '') === 'image')) {
                        $hasImgPair = true;
                        break;
                    }
                }
                $figmaCode = $hasImgPair ? '07' : '06';
            } elseif ($rawAnswerMode === 'fill') {
                $figmaCode = '10';
            } else {
                $figmaCode = '01';
            }

            while ($mode === 'choice' && in_array($figmaCode, ['01', '02'], true) && count($options) < 4) {
                $options[] = '';
            }
            $correctLetter = strtolower(trim((string) ($q['correct'] ?? 'a')));
            $correctIdx = array_search($correctLetter, $letters, true);

            $legacyPayload = null;
            if ($subData === null) {
                if ($rawAnswerMode === 'true_false' || $rawAnswerMode === 'multi_choice') {
                    $legacyPayload = [
                        'answer_mode' => $rawAnswerMode,
                        'true_false_items' => is_array($q['true_false_items'] ?? null) ? $q['true_false_items'] : [],
                        'multi_choice_items' => is_array($q['multi_choice_items'] ?? null) ? $q['multi_choice_items'] : [],
                    ];
                    $subData = [
                        'prompt' => $prompt !== '' ? $prompt : ($rawAnswerMode === 'true_false' ? 'Đúng / Sai' : 'Trắc nghiệm nhiều câu'),
                        'content' => $prompt,
                        'reference' => $ref,
                    ];
                    $figmaCode = '10';
                    $mode = 'fill';
                } elseif ($figmaCode === '02') {
                    $selectedLetters = $this->parser->parseMultiSelectLetters((string) ($q['correct'] ?? ''));
                    $indices = [];
                    foreach ($selectedLetters as $l) {
                        $pos = array_search($l, $letters, true);
                        if ($pos !== false) {
                            $indices[] = (int) $pos;
                        }
                    }
                    $subData = [
                        'prompt' => 'Chọn tất cả đáp án đúng.',
                        'content' => $prompt,
                        'options' => $options,
                        'correct_indices' => $indices,
                        'explanation' => '',
                    ];
                } elseif ($figmaCode === '03') {
                    $fb = $this->parser->normalizeFillBlanksData(is_array($q['fill_blanks'] ?? null) ? $q['fill_blanks'] : []);
                    $template = (string) ($fb['template'] ?? '');
                    $answers = $fb['answers'] ?? [];
                    $alternatives = $fb['alternatives'] ?? [];
                    $blanks = [];
                    foreach ($answers as $idx => $ans) {
                        $blanks[] = [
                            'answer' => trim((string) $ans),
                            'alternative' => trim((string) ($alternatives[$idx] ?? '')),
                        ];
                    }
                    $subData = [
                        'prompt' => $prompt !== '' ? $prompt : 'Điền từ vào chỗ trống.',
                        'content' => $template !== '' ? $this->parser->formatFillBlanksBracketTemplate($template, $answers) : $prompt,
                        'blanks' => $blanks,
                        'explanation' => '',
                    ];
                } elseif ($figmaCode === '06' || $figmaCode === '07') {
                    $wlPairs = $this->parser->normalizeWordLinkPairRows(is_array($q['word_link_pairs'] ?? null) ? $q['word_link_pairs'] : []);
                    $pairs = [];
                    foreach ($wlPairs as $p) {
                        if ($figmaCode === '07') {
                            $img = trim((string) ($p['a_value'] ?? ''));
                            $pairs[] = [
                                'image' => $img,
                                'image_url' => $img !== '' ? MediaUrl::to($img) : '',
                                'image_name' => $img !== '' ? basename(str_replace('\\', '/', $img)) : '',
                                'right' => trim((string) ($p['b_value'] ?? '')),
                            ];
                        } else {
                            $pairs[] = [
                                'left' => trim((string) ($p['a_value'] ?? '')),
                                'right' => trim((string) ($p['b_value'] ?? '')),
                            ];
                        }
                    }
                    $subData = [
                        'prompt' => $prompt !== '' ? $prompt : ($figmaCode === '07' ? 'Nối ảnh với từ tương ứng.' : 'Nối từ với nghĩa đúng.'),
                        'pairs' => $pairs,
                    ];
                } elseif ($figmaCode === 'ox') {
                    $subData = [
                        'prompt' => 'Chọn O nếu nhận định đúng, X nếu nhận định sai.',
                        'content' => $prompt,
                        'options' => ['O', 'X'],
                        'correct_index' => $correctIdx === false ? null : (int) $correctIdx,
                        'explanation' => '',
                    ];
                } elseif ($figmaCode === '01') {
                    $subData = [
                        'prompt' => 'Chọn một đáp án đúng.',
                        'content' => $prompt,
                        'options' => $options,
                        'correct_index' => $correctIdx === false ? null : (int) $correctIdx,
                        'explanation' => '',
                    ];
                } elseif ($figmaCode === '10') {
                    $subData = [
                        'prompt' => $prompt,
                        'content' => $prompt,
                        'reference' => $ref,
                    ];
                } else {
                    $subData = ['prompt' => $prompt];
                }
            }

            $displayPrompt = $prompt;
            if (is_array($subData)) {
                $sdPrompt = trim(QuestionParser::plainTextFromHtml((string) ($subData['prompt'] ?? '')));
                $sdContent = trim(QuestionParser::plainTextFromHtml((string) ($subData['content'] ?? '')));
                if ($sdPrompt !== '' && $sdContent !== '' && $sdPrompt !== $sdContent) {
                    $displayPrompt = $sdPrompt.' · '.$sdContent;
                } elseif ($sdPrompt !== '' || $sdContent !== '') {
                    $displayPrompt = $sdPrompt !== '' ? $sdPrompt : $sdContent;
                }
            }

            $entry = [
                'prompt' => $displayPrompt,
                'mode' => $mode,
                'figma_code' => $figmaCode,
                'sub_data' => $subData,
                'options' => $mode === 'choice' ? $options : [],
                'correct_index' => $correctIdx === false ? null : (int) $correctIdx,
                'reference' => $ref,
                'points' => $this->parser->normalizeOptionalItemPoints($q['points'] ?? null),
            ];
            if ($legacyPayload !== null) {
                $entry['legacy_payload'] = $legacyPayload;
            }
            $out[] = $entry;
        }

        return $out;
    }

    /**
     * @param  array<int, array<string, mixed>>  $subQuestions
     * @return list<array<string, mixed>>
     */
    private function buildCompositeSubQuestions(array $subQuestions): array
    {
        $letters = ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'];
        $validCodes = ['01', '02', '03', '04', '05', '06', '07', '08', '09', 'ox', '10', '11'];
        $out = [];

        foreach ($subQuestions as $sq) {
            if (! is_array($sq)) {
                continue;
            }
            $rawCode = trim((string) ($sq['figma_code'] ?? ''));
            $mode = (string) ($sq['mode'] ?? 'choice') === 'fill' ? 'fill' : 'choice';
            $figmaCode = in_array($rawCode, $validCodes, true)
                ? $rawCode
                : ($mode === 'fill' ? '10' : '01');
            $subData = is_array($sq['sub_data'] ?? null) ? $sq['sub_data'] : null;

            $legacyPayload = is_array($sq['legacy_payload'] ?? null) ? $sq['legacy_payload'] : null;
            if ($legacyPayload !== null && in_array((string) ($legacyPayload['answer_mode'] ?? ''), ['true_false', 'multi_choice'], true)) {
                $legacyMode = (string) $legacyPayload['answer_mode'];
                $out[] = [
                    'answer_mode' => $legacyMode,
                    'choice_question' => trim((string) ($subData['prompt'] ?? $sq['prompt'] ?? '')),
                    'options' => [],
                    'correct' => 'a',
                    'correct_text' => '',
                    'true_false_items' => $legacyMode === 'true_false' ? (array) ($legacyPayload['true_false_items'] ?? []) : [],
                    'multi_choice_items' => $legacyMode === 'multi_choice' ? (array) ($legacyPayload['multi_choice_items'] ?? []) : [],
                    'points' => $this->parser->normalizeOptionalItemPoints($sq['points'] ?? null),
                ];
                continue;
            }

            if ($figmaCode === 'ox' && $subData !== null) {
                $subPrompt = trim((string) ($subData['prompt'] ?? ''));
                $subContent = trim((string) ($subData['content'] ?? ''));
                $prompt = $this->formatCompositeSubQuestionTitle($subPrompt, $subContent !== '' ? $subContent : ($subPrompt === '' ? trim((string) ($sq['prompt'] ?? '')) : ''));
                $origIdx = $subData['correct_index'] ?? $sq['correct_index'] ?? 0;
                $correctLetter = (int) $origIdx === 1 ? 'b' : 'a';
                if ($prompt === '') {
                    continue;
                }
                $out[] = [
                    'answer_mode' => 'choice',
                    'figma_code' => 'ox',
                    'sub_data' => $subData,
                    'choice_question' => $prompt,
                    'options' => ['O', 'X'],
                    'correct' => $correctLetter,
                    'correct_text' => '',
                    'points' => $this->parser->normalizeOptionalItemPoints($sq['points'] ?? null),
                ];
                continue;
            }

            if ($figmaCode === '01' && $subData !== null) {
                $subPrompt = trim((string) ($subData['prompt'] ?? ''));
                $subContent = trim((string) ($subData['content'] ?? ''));
                $prompt = $this->formatCompositeSubQuestionTitle($subPrompt, $subContent !== '' ? $subContent : ($subPrompt === '' ? trim((string) ($sq['prompt'] ?? '')) : ''));
                $rawOpts = array_map(static fn ($v) => trim((string) $v), (array) ($subData['options'] ?? $sq['options'] ?? []));
                $origIdx = $subData['correct_index'] ?? $sq['correct_index'] ?? 0;
                $options = [];
                $correctLetter = '';
                foreach ($rawOpts as $i => $optText) {
                    if ($optText === '') {
                        continue;
                    }
                    $compactIdx = count($options);
                    $options[] = $optText;
                    if ((int) $i === (int) $origIdx && isset($letters[$compactIdx])) {
                        $correctLetter = $letters[$compactIdx];
                    }
                }
                if ($prompt === '' && $options === []) {
                    continue;
                }
                $out[] = [
                    'answer_mode' => 'choice',
                    'figma_code' => '01',
                    'sub_data' => $subData,
                    'choice_question' => $prompt,
                    'options' => $options,
                    'correct' => $correctLetter,
                    'correct_text' => '',
                    'points' => $this->parser->normalizeOptionalItemPoints($sq['points'] ?? null),
                ];
                continue;
            }

            if ($figmaCode === '10' && $subData !== null) {
                $subPrompt = trim((string) ($subData['prompt'] ?? ''));
                $subContent = trim((string) ($subData['content'] ?? ''));
                $prompt = $this->formatCompositeSubQuestionTitle($subPrompt, $subContent !== '' ? $subContent : ($subPrompt === '' ? trim((string) ($sq['prompt'] ?? '')) : ''));
                $ref = trim((string) ($subData['reference'] ?? $sq['reference'] ?? ''));
                if ($prompt === '' && $ref === '') {
                    continue;
                }
                $out[] = [
                    'answer_mode' => 'fill',
                    'figma_code' => '10',
                    'sub_data' => $subData,
                    'choice_question' => $prompt,
                    'options' => [],
                    'correct' => 'a',
                    'correct_text' => $ref,
                    'points' => $this->parser->normalizeOptionalItemPoints($sq['points'] ?? null),
                ];
                continue;
            }

            if (in_array($figmaCode, ['02', '03', '04', '05', '06', '07', '08', '09', '11'], true) && $subData !== null) {
                $subPrompt = trim((string) ($subData['prompt'] ?? ''));
                $subContent = trim((string) ($subData['content'] ?? ''));
                $preview = $this->formatCompositeSubQuestionTitle($subPrompt, $subContent !== '' ? $subContent : ($subPrompt === '' ? trim((string) ($sq['prompt'] ?? '')) : ''));
                $subPoints = $this->parser->normalizeOptionalItemPoints($sq['points'] ?? null);

                if ($figmaCode === '02') {
                    $rawOpts = array_map(static fn ($v) => trim((string) $v), (array) ($subData['options'] ?? []));
                    $selectedSet = array_flip(array_map('intval', (array) ($subData['correct_indices'] ?? [])));
                    $options = [];
                    $correctLetters = [];
                    foreach ($rawOpts as $i => $optText) {
                        if ($optText === '') {
                            continue;
                        }
                        $compactIdx = count($options);
                        $options[] = $optText;
                        if (isset($selectedSet[$i]) && isset($letters[$compactIdx])) {
                            $correctLetters[] = $letters[$compactIdx];
                        }
                    }
                    $out[] = [
                        'answer_mode' => 'multi_select',
                        'figma_code' => '02',
                        'sub_data' => $subData,
                        'choice_question' => $preview,
                        'options' => $options,
                        'correct' => implode(',', $correctLetters),
                        'correct_text' => '',
                        'points' => $subPoints,
                    ];
                    continue;
                }

                if ($figmaCode === '03') {
                    $rawContent = trim((string) ($subData['content'] ?? ''));
                    $parsed = $this->parser->parseFillBlanksBracketTemplate($rawContent);
                    $blanksInput = is_array($subData['blanks'] ?? null) ? array_values($subData['blanks']) : [];
                    $answers = [];
                    $alternatives = [];
                    foreach ($parsed['answers'] as $idx => $ans) {
                        $overrideAns = trim((string) ($blanksInput[$idx]['answer'] ?? ''));
                        $answers[] = $overrideAns !== '' ? $overrideAns : trim((string) $ans);
                        $alternatives[] = trim((string) ($blanksInput[$idx]['alternative'] ?? ''));
                    }
                    $out[] = [
                        'answer_mode' => 'fill_blanks',
                        'figma_code' => '03',
                        'sub_data' => $subData,
                        'choice_question' => trim((string) ($subData['prompt'] ?? '')) ?: $preview,
                        'options' => [],
                        'correct' => 'a',
                        'correct_text' => '',
                        'fill_blanks' => [
                            'template' => $parsed['template'],
                            'answers' => $answers,
                            'alternatives' => $alternatives,
                        ],
                        'points' => $subPoints,
                    ];
                    continue;
                }

                if ($figmaCode === '06' || $figmaCode === '07') {
                    $pairs = [];
                    foreach ((array) ($subData['pairs'] ?? []) as $pair) {
                        if (! is_array($pair)) {
                            continue;
                        }
                        $aVal = trim((string) ($figmaCode === '07' ? ($pair['image'] ?? '') : ($pair['left'] ?? '')));
                        $bVal = trim((string) ($pair['right'] ?? ''));
                        if ($aVal !== '' && $bVal !== '') {
                            $pairs[] = [
                                'a_type' => $figmaCode === '07' ? 'image' : 'text',
                                'a_value' => $aVal,
                                'b_type' => 'text',
                                'b_value' => $bVal,
                            ];
                        }
                    }
                    $out[] = [
                        'answer_mode' => 'word_link',
                        'figma_code' => $figmaCode,
                        'sub_data' => $subData,
                        'choice_question' => trim((string) ($subData['prompt'] ?? '')) ?: $preview,
                        'options' => [],
                        'correct' => 'a',
                        'correct_text' => '',
                        'word_link_pairs' => $pairs,
                        'points' => $subPoints,
                    ];
                    continue;
                }

                // Types 04, 05, 08, 09, 11: keep full sub_data for studio/preview AND render complete structured
                // prompt + reference answers in fill answer_mode so student & teacher NEVER lose content!
                $richLines = [];
                $refLines = [];
                $leadPrompt = trim((string) ($subData['prompt'] ?? ''));
                if ($leadPrompt !== '') {
                    $richLines[] = '<p><strong>'.e($leadPrompt).'</strong></p>';
                }

                if ($figmaCode === '04') {
                    $itemsHtml = [];
                    foreach ((array) ($subData['words'] ?? []) as $wRow) {
                        $src = trim((string) ($wRow['source'] ?? ''));
                        $ans = trim((string) ($wRow['answer'] ?? ''));
                        if ($src === '' && $ans === '') {
                            continue;
                        }
                        $n = count($itemsHtml) + 1;
                        $itemsHtml[] = '<li>'.e($src).'</li>';
                        if ($ans !== '') {
                            $refLines[] = "({$n}) {$src} → {$ans}";
                        }
                    }
                    if ($itemsHtml !== []) {
                        $richLines[] = '<ol>'.implode('', $itemsHtml).'</ol>';
                    }
                } elseif ($figmaCode === '05') {
                    $content05 = trim((string) ($subData['content'] ?? ''));
                    if ($content05 !== '') {
                        $richLines[] = '<p>'.e($content05).'</p>';
                    }
                    $tokens = $this->splitWordOrderSentence(
                        trim((string) ($subData['sentence'] ?? '')),
                        (string) ($subData['separator'] ?? 'space')
                    );
                    if ($tokens !== []) {
                        $displayTokens = array_reverse($tokens);
                        $richLines[] = '<p><em>Các mảnh từ:</em> '.implode(' / ', array_map('e', $displayTokens)).'</p>';
                    }
                    $refSentence = trim((string) ($subData['sentence'] ?? ''));
                    if ($refSentence !== '') {
                        $refLines[] = $refSentence;
                    }
                } elseif ($figmaCode === '08') {
                    $groupLabels = [];
                    $allWords = [];
                    foreach ((array) ($subData['groups'] ?? []) as $gRow) {
                        $gLabel = trim((string) ($gRow['label'] ?? ''));
                        $gWords = array_values(array_filter(
                            array_map(static fn ($w) => trim((string) $w), (array) ($gRow['words'] ?? [])),
                            static fn ($w) => $w !== ''
                        ));
                        if ($gLabel === '' || $gWords === []) {
                            continue;
                        }
                        $groupLabels[] = $gLabel;
                        foreach ($gWords as $gw) {
                            $allWords[] = $gw;
                        }
                        $refLines[] = "{$gLabel}: ".implode(', ', $gWords);
                    }
                    if ($groupLabels !== []) {
                        $richLines[] = '<p><em>Các nhóm:</em> '.implode(' | ', array_map('e', $groupLabels)).'</p>';
                    }
                    if ($allWords !== []) {
                        $richLines[] = '<p><em>Từ cần phân loại:</em> '.implode(', ', array_map('e', $allWords)).'</p>';
                    }
                } elseif ($figmaCode === '09') {
                    $pairItems = [];
                    foreach ((array) ($subData['pairs'] ?? []) as $pRow) {
                        $w = trim((string) ($pRow['word'] ?? ''));
                        $img = trim((string) ($pRow['image'] ?? ''));
                        if ($w === '' && $img === '') {
                            continue;
                        }
                        $n = count($pairItems) + 1;
                        $imgHtml = $img !== '' ? ' <img src="'.e(MediaUrl::to($img)).'" alt="'.e($w).'" style="max-height:48px;vertical-align:middle;border-radius:6px;">' : '';
                        $pairItems[] = '<li>'.e($w).$imgHtml.'</li>';
                        if ($w !== '') {
                            $refLines[] = "({$n}) {$w}";
                        }
                    }
                    if ($pairItems !== []) {
                        $richLines[] = '<ol>'.implode('', $pairItems).'</ol>';
                    }
                } elseif ($figmaCode === '11') {
                    $grammar = trim((string) ($subData['grammar_note'] ?? ''));
                    if ($grammar !== '') {
                        $richLines[] = '<p><em>Yêu cầu ngữ pháp:</em> '.e($grammar).'</p>';
                    }
                    $sentItems = [];
                    foreach ((array) ($subData['sentences'] ?? []) as $sRow) {
                        $sPrompt = trim((string) ($sRow['prompt'] ?? ''));
                        $sRef = trim((string) ($sRow['reference'] ?? ''));
                        if ($sPrompt === '') {
                            continue;
                        }
                        $n = count($sentItems) + 1;
                        $sentItems[] = '<li>'.e($sPrompt).'</li>';
                        if ($sRef !== '') {
                            $refLines[] = "({$n}) {$sRef}";
                        }
                    }
                    if ($sentItems !== []) {
                        $richLines[] = '<ol>'.implode('', $sentItems).'</ol>';
                    }
                }

                $renderedChoiceQuestion = $richLines !== [] ? implode('', $richLines) : $preview;
                $out[] = [
                    'answer_mode' => 'fill',
                    'figma_code' => $figmaCode,
                    'sub_data' => $subData,
                    'choice_question' => $renderedChoiceQuestion,
                    'options' => [],
                    'correct' => 'a',
                    'correct_text' => implode("\n", $refLines),
                    'points' => $subPoints,
                ];
                continue;
            }

            $prompt = trim((string) ($sq['prompt'] ?? ''));
            $rawOpts = array_map(static fn ($v) => trim((string) $v), (array) ($sq['options'] ?? []));
            $ref = trim((string) ($sq['reference'] ?? ''));

            if ($prompt === '' && $ref === '' && array_filter($rawOpts) === []) {
                continue;
            }

            if ($mode === 'choice') {
                $options = [];
                $correctLetter = '';
                $origIdx = (int) ($sq['correct_index'] ?? 0);
                foreach ($rawOpts as $i => $optText) {
                    if ($optText === '') {
                        continue;
                    }
                    $compactIdx = count($options);
                    $options[] = $optText;
                    if ($i === $origIdx && isset($letters[$compactIdx])) {
                        $correctLetter = $letters[$compactIdx];
                    }
                }
                $out[] = [
                    'answer_mode' => 'choice',
                    'figma_code' => '01',
                    'choice_question' => $prompt,
                    'options' => $options,
                    'correct' => $correctLetter,
                    'correct_text' => '',
                    'points' => $this->parser->normalizeOptionalItemPoints($sq['points'] ?? null),
                ];
            } else {
                $out[] = [
                    'answer_mode' => 'fill',
                    'figma_code' => '10',
                    'choice_question' => $prompt,
                    'options' => [],
                    'correct' => 'a',
                    'correct_text' => $ref,
                    'points' => $this->parser->normalizeOptionalItemPoints($sq['points'] ?? null),
                ];
            }
        }

        return $out;
    }

    /**
     * @param  array<int, mixed>  $subQuestions
     * @param  callable(string, string, string=): void  $fail
     */
    private function validateSubQuestions(array $subQuestions, callable $fail, string $labelPrefix): void
    {
        $letters = ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'];
        $validCodes = ['01', '02', '03', '04', '05', '06', '07', '08', '09', 'ox', '10', '11'];

        foreach (array_values($subQuestions) as $idx => $sq) {
            if (! is_array($sq)) {
                continue;
            }
            $tag = $labelPrefix.($letters[$idx] ?? (string) ($idx + 1));
            $rawCode = trim((string) ($sq['figma_code'] ?? ''));
            $subData = is_array($sq['sub_data'] ?? null) ? $sq['sub_data'] : null;

            if (in_array($rawCode, $validCodes, true) && $subData !== null) {
                $res = $this->validateStudioPayload($rawCode, $subData, 'post_practice', true);
                if (! $res['valid']) {
                    $firstMsg = $res['toast'] !== '' ? $res['toast'] : "Câu hỏi {$tag} chưa đủ thông tin.";
                    $fail("sub_prompt_{$idx}", "Câu hỏi {$tag}: {$firstMsg}", "Chưa lưu được: câu hỏi {$tag} chưa đủ thông tin.");
                }
                continue;
            }

            $prompt = trim((string) ($sq['prompt'] ?? ''));
            $mode = (string) ($sq['mode'] ?? 'choice') === 'fill' ? 'fill' : 'choice';
            $rawOptions = array_map(static fn ($v) => trim((string) $v), (array) ($sq['options'] ?? []));
            $options = array_values(array_filter($rawOptions, static fn ($v) => $v !== ''));

            if ($prompt === '') {
                $fail("sub_prompt_{$idx}", "Nhập nội dung câu hỏi {$tag}.", "Chưa lưu được: câu hỏi {$tag} chưa có nội dung.");
                continue;
            }

            if ($mode === 'choice') {
                if (count($options) < 2) {
                    $fail("sub_options_{$idx}", "Nhập ít nhất 2 đáp án cho câu hỏi {$tag}.", "Chưa lưu được: câu hỏi {$tag} cần ít nhất 2 đáp án.");
                    continue;
                }

                $correctIndex = $sq['correct_index'] ?? null;
                if ($correctIndex === null || $correctIndex === '' || ! is_numeric($correctIndex)
                    || ! isset($rawOptions[(int) $correctIndex]) || $rawOptions[(int) $correctIndex] === '') {
                    $fail("sub_correct_{$idx}", "Chọn đáp án đúng cho câu hỏi {$tag}.", "Chưa lưu được: câu hỏi {$tag} chưa có đáp án đúng.");
                }
            }
        }
    }

    private function formatCompositeSubQuestionTitle(string $prompt, string $content): string
    {
        $prompt = trim($prompt);
        $content = trim($content);
        if ($prompt !== '' && $content !== '' && $prompt !== $content) {
            return '<p><strong>'.nl2br(e($prompt), false).'</strong></p><p>'.nl2br(e($content), false).'</p>';
        }
        if ($prompt !== '') {
            return $prompt;
        }

        return $content;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function buildPreviewLine(string $figmaCode, string $promptPlain, array $data): string
    {
        $source = $promptPlain;
        if ($figmaCode === '12') {
            $source = trim((string) ($data['prompt'] ?? '')) ?: trim((string) ($data['reading_text'] ?? ''));
        } elseif (in_array($figmaCode, ['01', '02', '03'], true) && trim((string) ($data['content'] ?? '')) !== '') {
            $source = trim((string) $data['content']);
        }

        $source = trim((string) (preg_replace('/\s+/u', ' ', $source) ?? $source));
        if ($source === '') {
            return 'Chưa nhập nội dung câu hỏi';
        }

        return mb_strlen($source) > 96 ? mb_substr($source, 0, 96).'…' : $source;
    }
}
