<?php

namespace Tests\Unit;

use App\Http\Requests\StoreTeacherEvaluationRequest;
use App\Models\CourseMonthlyEvaluation;
use App\Services\AssessmentSubmissionService;
use App\Services\TeacherGradingService;
use App\Support\Questions\QuestionParser;
use App\Support\StudentQuizGrader;
use ReflectionMethod;
use Tests\TestCase;

class TeacherGradingAndEvaluationTest extends TestCase
{
    private function makeGradingService(): TeacherGradingService
    {
        return new TeacherGradingService(
            new QuestionParser(),
            $this->createMock(AssessmentSubmissionService::class),
        );
    }

    public function test_evaluation_score_labels_and_summary_match_figma(): void
    {
        $labels = CourseMonthlyEvaluation::scoreLabels();
        $this->assertSame('Cần cố gắng', $labels[1]);
        $this->assertSame('Trung bình', $labels[2]);
        $this->assertSame('Khá', $labels[3]);
        $this->assertSame('Tốt', $labels[4]);
        $this->assertSame('Xuất sắc', $labels[5]);

        $eval = new CourseMonthlyEvaluation([
            'score_attitude' => 5,
            'score_progress' => 4,
            'score_participation' => 3,
            'is_draft' => false,
        ]);

        $this->assertSame('Thái độ: Xuất sắc · Bài tập: Tốt · Chuyên cần: Khá', $eval->summary());
    }

    public function test_store_evaluation_request_requires_three_criteria_on_submit_but_not_draft(): void
    {
        $submitReq = StoreTeacherEvaluationRequest::create('/giao-vien/danh-gia/luu', 'POST', [
            'mode' => 'submit',
        ]);
        $submitRules = $submitReq->rules();
        $this->assertContains('required', $submitRules['score_attitude']);
        $this->assertContains('required', $submitRules['score_progress']);
        $this->assertContains('required', $submitRules['score_participation']);

        $draftReq = StoreTeacherEvaluationRequest::create('/giao-vien/danh-gia/luu', 'POST', [
            'mode' => 'draft',
        ]);
        $draftRules = $draftReq->rules();
        $this->assertContains('nullable', $draftRules['score_attitude']);
        $this->assertContains('nullable', $draftRules['score_progress']);
        $this->assertContains('nullable', $draftRules['score_participation']);
    }

    public function test_grading_filters_and_sorting_cover_time_score_and_name_desc(): void
    {
        $service = $this->makeGradingService();

        $this->assertSame('today', $service->normalizeTimeFilter('today'));
        $this->assertSame('custom', $service->normalizeTimeFilter('custom'));
        $this->assertSame('all', $service->normalizeTimeFilter('invalid'));
        $this->assertSame('scored', $service->normalizeScoreFilter('scored'));
        $this->assertSame('unscored', $service->normalizeScoreFilter('unscored'));
        $this->assertSame('name_desc', $service->normalizeSort('name_desc'));
        $this->assertSame('score_desc', $service->normalizeSort('score_desc'));

        $items = [
            [
                'key' => 'pre-1-1',
                'student_name' => 'An Nguyễn',
                'status' => 'graded',
                'score_display' => '65 / 100',
                'submitted_at' => '2026-11-01 10:00:00',
            ],
            [
                'key' => 'pre-1-2',
                'student_name' => 'Zũ Trần',
                'status' => 'graded',
                'score_display' => '92,5 / 100',
                'submitted_at' => '2026-11-05 12:00:00',
            ],
            [
                'key' => 'pre-1-3',
                'student_name' => 'Bình Lê',
                'status' => 'pending',
                'score_display' => '—',
                'submitted_at' => '2026-11-03 08:00:00',
            ],
        ];

        $filterMethod = new ReflectionMethod($service, 'filterItems');
        $filterMethod->setAccessible(true);

        $scoredOnly = $filterMethod->invoke($service, $items, '', 'all', 'all', '', '', 'scored');
        $this->assertCount(2, $scoredOnly);

        $unscoredOnly = $filterMethod->invoke($service, $items, '', 'all', 'all', '', '', 'unscored');
        $this->assertCount(1, $unscoredOnly);
        $this->assertSame('pre-1-3', $unscoredOnly[0]['key']);

        $customRange = $filterMethod->invoke($service, $items, '', 'all', 'custom', '2026-11-02', '2026-11-04', 'all');
        $this->assertCount(1, $customRange);
        $this->assertSame('pre-1-3', $customRange[0]['key']);

        $sortMethod = new ReflectionMethod($service, 'sortItems');
        $sortMethod->setAccessible(true);

        $byScoreDesc = $sortMethod->invoke($service, $items, 'score_desc');
        $this->assertSame(['pre-1-2', 'pre-1-1', 'pre-1-3'], array_column($byScoreDesc, 'key'));

        $byNameDesc = $sortMethod->invoke($service, $items, 'name_desc');
        $this->assertSame(['pre-1-2', 'pre-1-3', 'pre-1-1'], array_column($byNameDesc, 'key'));

        // Default sort is newest (Figma #2003:175398) & pagination max 15 items per page
        $this->assertSame(15, TeacherGradingService::PER_PAGE);
        $this->assertSame('newest', $service->normalizeSort('unknown'));
        $this->assertSame('newest', $service->normalizeSort('newest'));
        $this->assertSame('oldest', $service->normalizeSort('oldest'));

        $byNewest = $sortMethod->invoke($service, $items, 'newest');
        $this->assertSame(['pre-1-2', 'pre-1-3', 'pre-1-1'], array_column($byNewest, 'key'));

        $fmtMethod = new ReflectionMethod($service, 'formatSubmittedDisplay');
        $fmtMethod->setAccessible(true);
        $this->assertSame('05/11/2026 · 12:00', $fmtMethod->invoke($service, '2026-11-05 12:00:00'));
        $this->assertSame('', $fmtMethod->invoke($service, ''));
    }

    public function test_course_assessment_kind_splits_test_and_exam_cleanly(): void
    {
        $exam = new \App\Models\CourseAssessment(['assessment_kind' => \App\Models\StudyProgramAssessment::KIND_EXAM]);
        $test = new \App\Models\CourseAssessment(['assessment_kind' => \App\Models\StudyProgramAssessment::KIND_TEST]);
        $defaultKind = new \App\Models\CourseAssessment();

        $this->assertTrue($exam->isExam());
        $this->assertFalse($exam->isTest());
        $this->assertSame('Bài thi', $exam->assessmentKindLabel());

        $this->assertTrue($test->isTest());
        $this->assertFalse($test->isExam());
        $this->assertSame('Bài kiểm tra', $test->assessmentKindLabel());

        $this->assertTrue($defaultKind->isTest());
        $this->assertFalse($defaultKind->isExam());
    }

    public function test_fill_blanks_and_word_translate_strictly_auto_score_without_teacher_overrides(): void
    {
        $service = $this->makeGradingService();
        $parser = new QuestionParser();

        $fillBlanksQuestion = [
            'question_type' => 'fill_blanks',
            'options_json' => json_encode([
                'fill_blanks' => [
                    'template' => '1월 3일 ___ 유학을 갑니다. 목요일 ___ 금요일 ___ 수업 ___ 없습니다.',
                    'answers' => ['에', '과', '에는', '이'],
                    'alternatives' => ['', '하고', '은', ''],
                ],
            ], JSON_UNESCAPED_UNICODE),
        ];

        $selected = json_encode(['blanks' => ['에', '하고', '은', '가']], JSON_UNESCAPED_UNICODE);

        $method = new ReflectionMethod($service, 'computeSessionQuestionEarned');
        $method->setAccessible(true);

        // Tự động: đúng 3/4 chỗ trống (gồm 2 đáp án chấp nhận thay thế '하고' và '은') -> 7.5 / 10
        $autoEarned = $method->invoke($service, $fillBlanksQuestion, [
            'selected_answer' => $selected,
            'teacher_comment' => '',
            'is_correct' => 0,
        ], 10.0);
        $this->assertSame(7.5, $autoEarned);

        // Dù có teacher_comment cũ từ luồng trước đây, điểm vẫn giữ nguyên kết quả hệ thống tự chấm
        $legacyOverride = $parser->encodeFillBlanksBlankReview([
            ['is_correct' => true],
            ['is_correct' => true],
            ['is_correct' => true],
            ['is_correct' => true],
        ]);
        $strictAutoEarned = $method->invoke($service, $fillBlanksQuestion, [
            'selected_answer' => $selected,
            'teacher_comment' => $legacyOverride,
            'is_correct' => 1,
        ], 10.0);
        $this->assertSame(7.5, $strictAutoEarned);

        // Dịch từ (Dạng 04): chấm tay từng từ — chưa chấm trả 0, sau khi giáo viên tích Đúng/Sai điểm nhảy theo tỷ lệ từ đúng
        $wordTranslateQuestion = [
            'question_type' => 'word_translate',
            'options_json' => json_encode([
                'word_translate' => [
                    'columns' => 1,
                    'layout' => 'horizontal',
                    'items' => [
                        ['source_type' => 'text', 'source' => 'Xin chào', 'answer' => '안녕하세요 / 안녕하십니까'],
                        ['source_type' => 'text', 'source' => 'Cảm ơn', 'answer' => '감사합니다'],
                        ['source_type' => 'text', 'source' => 'Tạm biệt', 'answer' => '안녕히 가세요'],
                        ['source_type' => 'text', 'source' => 'Học sinh', 'answer' => '학생'],
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE),
        ];

        $wtSelected = json_encode([
            'translations' => ['안녕하십니까', '감사합니다', '', '선생님'],
        ], JSON_UNESCAPED_UNICODE);

        // Chưa có nhận xét chấm tay -> 0.0
        $wtPendingEarned = $method->invoke($service, $wordTranslateQuestion, [
            'selected_answer' => $wtSelected,
            'teacher_comment' => '',
            'is_correct' => 0,
        ], 10.0);
        $this->assertSame(0.0, $wtPendingEarned);

        // Giáo viên tích 3/4 từ Đúng -> 7.5 / 10
        $wtTeacherComment = $parser->encodeWordTranslateItemReview([
            0 => ['is_correct' => true],
            1 => ['is_correct' => true],
            2 => ['is_correct' => false],
            3 => ['is_correct' => true],
        ], 'Làm tốt 3/4 từ');
        $wtManualEarned = $method->invoke($service, $wordTranslateQuestion, [
            'selected_answer' => $wtSelected,
            'teacher_comment' => $wtTeacherComment,
            'is_correct' => 0,
        ], 10.0);
        $this->assertSame(7.5, $wtManualEarned);
        $this->assertSame('Làm tốt 3/4 từ', $parser->decodeWordTranslateReviewComment($wtTeacherComment));
    }

    public function test_auto_types_01_to_09_auto_grade_and_only_manual_types_10_to_13_need_teacher(): void
    {
        $parser = new QuestionParser();
        $grader = new StudentQuizGrader($parser);
        $submission = new AssessmentSubmissionService($grader, $parser);

        // 01: choice với 5 đáp án a–e (hỗ trợ đến h)
        $q01 = [
            'id' => 1,
            'question_type' => 'choice',
            'points' => 10,
            'options_json' => json_encode(['A1', 'B2', 'C3', 'D4', 'E5'], JSON_UNESCAPED_UNICODE),
            'correct_answer' => 'e',
        ];
        $this->assertFalse($parser->requiresTeacherGrading($q01));
        $this->assertFalse($submission->questionNeedsTeacherReview($q01, 'e'));
        $g01 = $grader->gradeAnswerRow($q01, 'e');
        $this->assertTrue($g01['is_correct']);
        $this->assertSame('e', $g01['selected_answer']);

        // 02: multi_select
        $q02 = [
            'id' => 2,
            'question_type' => 'multi_select',
            'points' => 10,
            'options_json' => json_encode(['A1', 'B2', 'C3', 'D4'], JSON_UNESCAPED_UNICODE),
            'correct_answer' => 'a,c',
        ];
        $this->assertFalse($parser->requiresTeacherGrading($q02));
        $this->assertFalse($submission->questionNeedsTeacherReview($q02, 'a,c'));

        // 03: fill_blanks
        $q03 = [
            'id' => 3,
            'question_type' => 'fill_blanks',
            'points' => 10,
            'options_json' => json_encode([
                'fill_blanks' => [
                    'template' => '저는 ___ 학생 ___',
                    'answers' => ['한국어', '입니다'],
                ],
            ], JSON_UNESCAPED_UNICODE),
        ];
        $this->assertFalse($parser->requiresTeacherGrading($q03));
        $this->assertFalse($submission->questionNeedsTeacherReview($q03, json_encode(['blanks' => ['한국어', '입니다']])));

        // 04: word_translate — chuyển sang Chấm tay (giáo viên tích Đúng/Sai từng từ)
        $q04 = [
            'id' => 4,
            'question_type' => 'word_translate',
            'points' => 10,
            'options_json' => json_encode([
                'word_translate' => [
                    'items' => [
                        ['source_type' => 'text', 'source' => 'Nước', 'answer' => '물'],
                        ['source_type' => 'text', 'source' => 'Cơm', 'answer' => '밥'],
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE),
        ];
        $wtPayload = json_encode(['translations' => ['물', '국']], JSON_UNESCAPED_UNICODE);
        $this->assertTrue($parser->requiresTeacherGrading($q04));
        $this->assertTrue($submission->questionNeedsTeacherReview($q04, $wtPayload));
        $stored04 = $submission->storedAnswerFields($q04, $wtPayload);
        $this->assertNull($stored04['points_earned']);
        $this->assertSame(0, $stored04['is_correct']);

        // 05–09: word_order, word_link, category_sort, memory_match
        foreach (['word_order', 'word_link', 'category_sort', 'memory_match'] as $autoType) {
            $qAuto = ['id' => 5, 'question_type' => $autoType, 'points' => 10];
            $this->assertFalse($parser->requiresTeacherGrading($qAuto), "{$autoType} must be auto-graded");
            $this->assertFalse($submission->questionNeedsTeacherReview($qAuto, ''), "{$autoType} must not require teacher review");
        }

        // Pure auto assessment (01 + 03): manual_total = 0, pending_manual = 0
        $stored03 = $submission->storedAnswerFields($q03, json_encode(['blanks' => ['한국어', '입니다']], JSON_UNESCAPED_UNICODE));
        $autoResult = $submission->buildResult(
            [$q01, $q03],
            [
                1 => $submission->storedAnswerFields($q01, 'e'),
                3 => $stored03,
            ]
        );
        $this->assertSame(0, $autoResult['manual_total']);
        $this->assertSame(0, $autoResult['pending_manual']);
        $this->assertSame(20.0, $autoResult['points_earned']);

        // Assessment containing 04 (word_translate) waits for teacher manual grading
        $wtPendingResult = $submission->buildResult(
            [$q01, $q04],
            [
                1 => $submission->storedAnswerFields($q01, 'e'),
                4 => $stored04,
            ]
        );
        $this->assertSame(1, $wtPendingResult['manual_total']);
        $this->assertSame(1, $wtPendingResult['pending_manual']);
        $this->assertSame(10.0, $wtPendingResult['points_earned']);

        // 10–11: fill (Tự luận) — luôn cần giáo viên chấm, không tự chấm theo đáp án mẫu tham khảo
        $q10 = [
            'id' => 10,
            'question_type' => 'fill',
            'points' => 20,
            'correct_answer' => 'Đáp án mẫu tham khảo',
        ];
        $this->assertTrue($parser->requiresTeacherGrading($q10));
        $this->assertTrue($submission->questionNeedsTeacherReview($q10, 'Đáp án mẫu tham khảo'));
        $stored10 = $submission->storedAnswerFields($q10, 'Đáp án mẫu tham khảo');
        $this->assertSame(0, $stored10['is_correct']);
        $this->assertNull($stored10['points_earned']);

        // 12: phat_am (Đọc và ghi âm) — cần giáo viên chấm kể cả khi học viên chưa nộp ghi âm
        $q12 = [
            'id' => 12,
            'question_type' => 'phat_am',
            'points' => 20,
            'options_json' => json_encode([
                'phat_am' => [
                    'prompt' => '안녕하세요',
                    'require_recording' => true,
                    'questions' => [],
                ],
            ], JSON_UNESCAPED_UNICODE),
        ];
        $this->assertTrue($parser->requiresTeacherGrading($q12));
        $this->assertTrue($submission->questionNeedsTeacherReview($q12, ''));

        // 13: listening có câu nhỏ tự luận -> giáo viên chấm; chỉ có câu trắc nghiệm -> tự động chấm
        $q13Manual = [
            'id' => 13,
            'question_type' => 'listening',
            'points' => 20,
            'options_json' => json_encode([
                'listening' => [
                    'audio' => 'uploads/audio/sample.mp3',
                    'questions' => [
                        ['answer_mode' => 'fill', 'choice_question' => 'Nghe và viết lại', 'correct_text' => ''],
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE),
        ];
        $this->assertTrue($parser->requiresTeacherGrading($q13Manual));
        $this->assertTrue($submission->questionNeedsTeacherReview($q13Manual, ''));

        $q13Auto = [
            'id' => 14,
            'question_type' => 'listening',
            'points' => 20,
            'options_json' => json_encode([
                'listening' => [
                    'audio' => 'uploads/audio/sample.mp3',
                    'questions' => [
                        ['answer_mode' => 'choice', 'choice_question' => 'Chọn đáp án', 'options' => ['A', 'B', 'C', 'D'], 'correct' => 'b'],
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE),
        ];
        $this->assertFalse($parser->requiresTeacherGrading($q13Auto));
        $this->assertFalse($submission->questionNeedsTeacherReview($q13Auto, ''));

        $mixedResult = $submission->buildResult(
            [$q01, $q10, $q12],
            [
                1 => $submission->storedAnswerFields($q01, 'e'),
                10 => $stored10,
                12 => $submission->storedAnswerFields($q12, ''),
            ]
        );
        $this->assertSame(2, $mixedResult['manual_total']);
        $this->assertSame(2, $mixedResult['pending_manual']);
    }
}
