<?php

namespace Tests\Unit;

use App\Http\Requests\StoreTeacherEvaluationRequest;
use App\Models\CourseMonthlyEvaluation;
use App\Services\AssessmentSubmissionService;
use App\Services\TeacherGradingService;
use App\Support\Questions\QuestionParser;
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
    }

    public function test_fill_blanks_partial_scoring_respects_teacher_toggle_overrides(): void
    {
        $service = $this->makeGradingService();
        $parser = new QuestionParser();

        $question = [
            'question_type' => 'fill_blanks',
            'options_json' => json_encode([
                'fill_blanks' => [
                    'template' => '1월 3일 ___ 유학을 갑니다. 목요일 ___ 금요일 ___ 수업 ___ 없습니다.',
                    'answers' => ['에', '과', '에는', '이'],
                ],
            ], JSON_UNESCAPED_UNICODE),
        ];

        $selected = json_encode(['blanks' => ['에', '과', '은', '이']], JSON_UNESCAPED_UNICODE);

        $method = new ReflectionMethod($service, 'computeSessionQuestionEarned');
        $method->setAccessible(true);

        // Tự động: đúng 3/4 chỗ trống -> 7.5 / 10
        $autoEarned = $method->invoke($service, $question, [
            'selected_answer' => $selected,
            'teacher_comment' => '',
            'is_correct' => 0,
        ], 10.0);
        $this->assertSame(7.5, $autoEarned);

        // Giáo viên bấm toggle đổi chỗ thứ 3 thành Đúng -> 4/4 = 10.0
        $overrideComment = $parser->encodeFillBlanksBlankReview([
            ['is_correct' => true],
            ['is_correct' => true],
            ['is_correct' => true],
            ['is_correct' => true],
        ]);
        $overrideEarned = $method->invoke($service, $question, [
            'selected_answer' => $selected,
            'teacher_comment' => $overrideComment,
            'is_correct' => 1,
        ], 10.0);
        $this->assertSame(10.0, $overrideEarned);

        // Giáo viên bấm toggle đánh sai thêm 2 ô -> 2/4 = 5.0
        $overrideHalf = $parser->encodeFillBlanksBlankReview([
            ['is_correct' => true],
            ['is_correct' => false],
            ['is_correct' => false],
            ['is_correct' => true],
        ]);
        $halfEarned = $method->invoke($service, $question, [
            'selected_answer' => $selected,
            'teacher_comment' => $overrideHalf,
            'is_correct' => 0,
        ], 10.0);
        $this->assertSame(5.0, $halfEarned);
    }
}
