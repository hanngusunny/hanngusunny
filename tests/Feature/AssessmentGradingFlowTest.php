<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseAssessment;
use App\Models\CourseAssessmentAnswer;
use App\Models\CourseAssessmentQuestion;
use App\Models\CourseAssessmentSubmission;
use App\Models\CourseKnowledgeReview;
use App\Models\CourseKnowledgeReviewAnswer;
use App\Models\CourseKnowledgeReviewQuestion;
use App\Models\CourseSession;
use App\Models\CourseSessionQuestion;
use App\Models\CourseSessionQuizAnswer;
use App\Models\StudyProgramAssessment;
use App\Models\User;
use App\Services\CourseMemberService;
use App\Services\ProgramCourseSyncService;
use App\Services\StudentResultsService;
use App\Services\TeacherGradingService;
use App\Support\Questions\QuestionParser;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AssessmentGradingFlowTest extends TestCase
{
    use DatabaseTransactions;

    private function createAssessment(bool $manual): array
    {
        $this->withoutExceptionHandling();
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $student = User::factory()->create(['role' => 'student']);
        $program = DB::table('study_programs')->insertGetId([
            'title' => 'Chương trình kiểm thử chấm', 'teacher_id' => $teacher->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $course = Course::query()->create([
            'title' => 'Lớp kiểm thử chấm', 'teacher_id' => $teacher->id,
            'program_id' => $program, 'status' => 'active', 'is_hidden' => false,
        ]);
        $this->assertTrue(app(CourseMemberService::class)->add($course, $student->id)['ok']);
        $source = StudyProgramAssessment::query()->create([
            'program_id' => $program, 'title' => 'Bài kiểm tra luồng',
            'assessment_kind' => 'exam', 'max_attempts' => 1,
        ]);
        app(ProgramCourseSyncService::class)->syncAssessment($source);
        $this->actingAs($admin);
        $url = route('admin.exercises.questions.save', ['scope' => 'assessment', 'targetId' => $source->id]);
        $this->postJson($url, [
            'figma_code' => '01', 'points' => 2,
            'data' => ['prompt' => 'Chọn đáp án', 'content' => 'Một cộng một bằng mấy?', 'options' => ['Hai', 'Ba'], 'correct_index' => 0],
        ])->assertOk()->assertJsonPath('ok', true);
        if ($manual) {
            $this->postJson($url, [
                'figma_code' => '10', 'points' => 4,
                'data' => ['prompt' => 'Viết một đoạn giới thiệu', 'reference' => 'Bài tham khảo'],
            ])->assertOk()->assertJsonPath('ok', true);
        }
        $assessment = CourseAssessment::query()->where('course_id', $course->id)
            ->where('program_assessment_id', $source->id)->firstOrFail();
        $assessment->update([
            'assessment_date' => now()->toDateString(), 'start_time' => '00:00:00',
            'end_time' => '23:59:59', 'duration_minutes' => 60, 'is_selected' => true,
        ]);
        $questions = CourseAssessmentQuestion::query()->where('course_assessment_id', $assessment->id)
            ->orderBy('sort_order')->orderBy('id')->get();

        return [$teacher, $student, $course, $assessment, $questions];
    }

    public function test_mixed_assessment_requires_teacher_grade_and_allows_auto_score_override(): void
    {
        [$teacher, $student, $course, $assessment, $questions] = $this->createAssessment(true);
        $this->assertCount(2, $questions);
        $this->actingAs($student);
        $this->get(route('student.assessment.show', $assessment->id))->assertOk();
        $this->post(route('student.assessment.start', $assessment->id))->assertRedirect()->assertSessionHas('success');
        $answers = [$questions[0]->id => 'a', $questions[1]->id => 'Tôi là học sinh.'];
        $this->postJson(route('student.assessment.autosave', $assessment->id), [
            'question_id' => $questions[0]->id, 'answers' => [$questions[0]->id => 'a'],
        ])->assertOk();
        $this->post(route('student.assessment.submit', $assessment->id), ['answers' => $answers])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame('submitted', CourseAssessmentSubmission::getForStudent($assessment->id, $student->id)?->status);
        $map = CourseAssessmentAnswer::mapForUser($assessment->id, $student->id);
        $this->assertEquals(2, $map[$questions[0]->id]['points_earned']);
        $this->assertEmpty($map[$questions[1]->id]['teacher_graded_at']);
        $results = app(StudentResultsService::class);
        $pending = $results->detailForStudent($course->id, $student->id, 'exam', $assessment->id, $course);
        $this->assertTrue($pending['is_pending']);
        $this->assertSame('', $pending['questions'][0]['correct_text']);

        $this->actingAs($teacher);
        $base = ['course_id' => $course->id, 'assessment_id' => $assessment->id, 'user_id' => $student->id];

        // Mở bài chờ chấm phải vào thẳng màn chỉnh sửa (KHÔNG bị khóa chỉ xem) và có ô nhập điểm cho cả Tự động lẫn Chấm tay
        $this->get(route('teacher.grading', [
            'khoa' => $course->id, 'bai' => 'ass-'.$assessment->id.'-'.$student->id,
        ]))->assertOk()
            ->assertSee('id="snTgGradingWorkspace"', false)
            ->assertSee('Chấm tay')
            ->assertSee('Tự động')
            ->assertSee('data-grade-tab="auto"', false)
            ->assertSee('form="sn-tg-qform-'.$questions[0]->id.'"', false)
            ->assertSee('form="sn-tg-qform-'.$questions[1]->id.'"', false);

        // Giáo viên được phép điều chỉnh điểm ở câu Tự động (từ 2 -> 1.5)
        $this->postJson(route('teacher.assessments.grade'), $base + [
            'question_id' => $questions[0]->id,
            'points_earned' => '1.5',
            'teacher_comment' => 'Chấm lại điểm phần tự động',
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('question_earned', 1.5)
            ->assertJsonPath('pending_manual', 1);

        // Reload không bị ghi đè lại điểm tự động
        $this->get(route('teacher.grading', [
            'khoa' => $course->id, 'bai' => 'ass-'.$assessment->id.'-'.$student->id,
        ]))->assertOk()->assertSee('value="1.5"', false);

        // Vẫn chưa thể gửi kết quả vì câu tự luận chưa chấm
        $this->post(route('teacher.assessments.publish'), $base)->assertRedirect()->assertSessionHas('error');

        // Chấm câu tự luận (3 / 4)
        $this->postJson(route('teacher.assessments.grade'), $base + [
            'question_id' => $questions[1]->id,
            'points_earned' => 3,
            'teacher_comment' => 'Tốt',
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('pending_manual', 0)
            ->assertJsonPath('points_earned', 4.5);

        $this->postJson(route('teacher.assessments.comment'), $base + [
            'general_comment' => 'Cần luyện thêm cách diễn đạt.',
        ])->assertOk()->assertJsonPath('ok', true);

        if (CourseAssessmentSubmission::hasGeneralCommentColumn()) {
            $this->assertSame('Cần luyện thêm cách diễn đạt.', CourseAssessmentSubmission::getForStudent($assessment->id, $student->id)?->general_comment);
        }

        $this->assertTrue($results->detailForStudent($course->id, $student->id, 'exam', $assessment->id, $course)['is_pending']);

        $this->post(route('teacher.assessments.publish'), $base + [
            'general_comment' => 'Cần luyện thêm cách diễn đạt.',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('graded', CourseAssessmentSubmission::getForStudent($assessment->id, $student->id)?->status);
        $map = CourseAssessmentAnswer::mapForUser($assessment->id, $student->id);
        $this->assertEquals(1.5, $map[$questions[0]->id]['points_earned']);
        $this->assertEquals(3.0, $map[$questions[1]->id]['points_earned']);

        // Sau khi đã gửi kết quả, giáo viên vẫn mở Chỉnh sửa điểm (?sua=1) và lưu nhận xét chung không bị lỗi 422
        $this->postJson(route('teacher.assessments.comment'), $base + [
            'general_comment' => 'Cập nhật nhận xét sau khi gửi.',
        ])->assertOk()->assertJsonPath('ok', true);

        $published = $results->detailForStudent($course->id, $student->id, 'exam', $assessment->id, $course);
        $this->assertFalse($published['is_pending']);
        $this->assertSame('4.5 / 6', $published['score_display']);
    }

    public function test_auto_only_assessment_allows_teacher_score_edit_and_listening_subscores(): void
    {
        $this->withoutExceptionHandling();
        $teacher = User::factory()->create(['role' => 'teacher']);
        $student = User::factory()->create(['role' => 'student']);
        $course = Course::query()->create([
            'title' => 'Lớp nghe tự động', 'teacher_id' => $teacher->id,
            'status' => 'active', 'is_hidden' => false,
        ]);
        $this->assertTrue(app(CourseMemberService::class)->add($course, $student->id)['ok']);

        $assessment = CourseAssessment::query()->create([
            'course_id' => $course->id,
            'title' => 'Bài thi nghe tự động',
            'assessment_kind' => StudyProgramAssessment::KIND_EXAM,
            'assessment_date' => now()->toDateString(),
            'start_time' => '00:00:00',
            'end_time' => '23:59:59',
            'duration_minutes' => 60,
            'is_selected' => true,
            'max_attempts' => 1,
        ]);

        // Câu nghe chỉ có trắc nghiệm 6a (Sai) + 6b (Đúng) — giống ảnh lỗi của người dùng
        $qListen = CourseAssessmentQuestion::query()->create([
            'course_assessment_id' => $assessment->id,
            'question_text' => 'Nghe và chọn địa điểm',
            'question_type' => 'listening',
            'points' => 10,
            'sort_order' => 1,
            'options_json' => json_encode([
                'listening' => [
                    'audio' => 'uploads/audio/sample.mp3',
                    'questions' => [
                        [
                            'answer_mode' => 'choice',
                            'choice_question' => 'xảy ra hành động theo mẫu',
                            'options' => ['공원', '빵집', '가게', '병원'],
                            'correct' => 'b',
                            'points' => 5,
                        ],
                        [
                            'answer_mode' => 'choice',
                            'choice_question' => 'Chọn địa điểm xảy ra hành động theo mẫu',
                            'options' => ['회사', '공항', '극장', '서점'],
                            'correct' => 'b',
                            'points' => 5,
                        ],
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE),
        ]);

        $listenPayload = json_encode([
            'answers' => [
                ['choice' => 'a'], // 6a Sai -> 0 / 5 điểm
                ['choice' => 'b'], // 6b Đúng -> 5 / 5 điểm
            ],
        ], JSON_UNESCAPED_UNICODE);

        $this->actingAs($student);
        $this->post(route('student.assessment.start', $assessment->id))->assertRedirect();
        $this->post(route('student.assessment.submit', $assessment->id), [
            'answers' => [$qListen->id => $listenPayload],
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('graded', CourseAssessmentSubmission::getForStudent($assessment->id, $student->id)?->status);
        $this->assertEquals(5.0, (float) (CourseAssessmentAnswer::mapForUser($assessment->id, $student->id)[$qListen->id]['points_earned'] ?? -1));

        // Kiểm tra parser resolveCompositeItemGradeState trả [0.0, 5.0] thay vì [null, null]
        $parser = app(QuestionParser::class);
        $state = $parser->resolveCompositeItemGradeState($qListen->toArray(), $listenPayload, '', 10.0);
        $this->assertSame(0.0, $state['earned'][0]);
        $this->assertSame(5.0, $state['earned'][1]);

        // Màn xem chi tiết hiển thị 0 / 5 điểm và 5 / 5 điểm (không có "— / 5 điểm") và có nút "Chỉnh sửa điểm"
        $this->actingAs($teacher);
        $viewHtml = $this->get(route('teacher.grading', [
            'khoa' => $course->id,
            'bai' => 'ass-'.$assessment->id.'-'.$student->id,
        ]))->assertOk()
            ->assertSee('Chỉnh sửa điểm')
            ->assertSee('1a')
            ->assertSee('1b')
            ->getContent();
        $this->assertStringNotContainsString('—</span>', preg_replace('/\s+/', '', $viewHtml));

        // Mở chế độ Chỉnh sửa điểm (?sua=1): tự mở tab Tự động, có input điểm cho từng câu nhỏ 1a/1b
        $this->get(route('teacher.grading', [
            'khoa' => $course->id,
            'bai' => 'ass-'.$assessment->id.'-'.$student->id,
            'sua' => 1,
        ]))->assertOk()
            ->assertSee('data-default-mode="auto"', false)
            ->assertSee('name="item_grades[0][points]"', false)
            ->assertSee('name="item_grades[1][points]"', false);

        // Giáo viên chỉnh điểm câu 1a từ 0 -> 2 và thêm nhận xét
        $this->postJson(route('teacher.assessments.grade'), [
            'course_id' => $course->id,
            'assessment_id' => $assessment->id,
            'user_id' => $student->id,
            'question_id' => $qListen->id,
            'grade_mode' => 'composite_items',
            'item_grades' => [
                0 => ['points' => '2'],
                1 => ['points' => '5'],
            ],
            'teacher_comment' => 'Khuyến khích nghe kỹ từ khóa.',
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('complete', true)
            ->assertJsonPath('question_earned', 7)
            ->assertJsonPath('points_earned', 7);

        // Nhận xét không bị rò rỉ JSON ở phía học sinh
        $studentDetail = app(StudentResultsService::class)->detailForStudent($course->id, $student->id, 'exam', $assessment->id, $course);
        $this->assertSame('7 / 10', $studentDetail['score_display']);
        $this->assertSame('Khuyến khích nghe kỹ từ khóa.', $studentDetail['questions'][0]['teacher_comment']);
    }

    public function test_manual_word_translate_and_composite_reading_partial_and_stale_graded_recovery(): void
    {
        $this->withoutExceptionHandling();
        $teacher = User::factory()->create(['role' => 'teacher']);
        $student = User::factory()->create(['role' => 'student']);
        $course = Course::query()->create([
            'title' => 'Lớp chấm tay đầy đủ', 'teacher_id' => $teacher->id,
            'status' => 'active', 'is_hidden' => false,
        ]);
        $this->assertTrue(app(CourseMemberService::class)->add($course, $student->id)['ok']);

        $assessment = CourseAssessment::query()->create([
            'course_id' => $course->id,
            'title' => 'Bài thi chấm tay',
            'assessment_kind' => StudyProgramAssessment::KIND_EXAM,
            'assessment_date' => now()->toDateString(),
            'start_time' => '00:00:00',
            'end_time' => '23:59:59',
            'duration_minutes' => 60,
            'is_selected' => true,
            'max_attempts' => 1,
        ]);

        // Câu 1: Dịch từ (word_translate, 5 từ, 5 điểm)
        $qWt = CourseAssessmentQuestion::query()->create([
            'course_assessment_id' => $assessment->id,
            'question_text' => 'Điền từ thích hợp vào chỗ trống',
            'question_type' => 'word_translate',
            'points' => 5,
            'sort_order' => 1,
            'options_json' => json_encode([
                'word_translate' => [
                    'layout' => 'horizontal',
                    'columns' => 1,
                    'items' => [
                        ['source_type' => 'text', 'source' => 'Hoá đơn', 'answer' => '영수증'],
                        ['source_type' => 'text', 'source' => 'Tiền thuê trọ', 'answer' => '하숙비'],
                        ['source_type' => 'text', 'source' => 'Chăm chỉ', 'answer' => '열심히'],
                        ['source_type' => 'text', 'source' => 'Anh chị em họ', 'answer' => '사촌'],
                        ['source_type' => 'text', 'source' => 'Chuyên ngành', 'answer' => '전공하다'],
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE),
        ]);

        // Câu 2: Đọc hiểu (phat_am) gồm 2a Trắc nghiệm + 2b Tự luận + 2c Tự luận (15 điểm -> mỗi câu 5 điểm)
        $qRead = CourseAssessmentQuestion::query()->create([
            'course_assessment_id' => $assessment->id,
            'question_text' => 'Đọc đoạn văn và trả lời câu hỏi',
            'question_type' => 'phat_am',
            'points' => 15,
            'sort_order' => 2,
            'options_json' => json_encode([
                'phat_am' => [
                    'prompt' => '우리 집이 작습니다.',
                    'require_recording' => false,
                    'questions' => [
                        [
                            'answer_mode' => 'choice',
                            'choice_question' => 'Ngôi nhà có mấy tầng?',
                            'options' => ['1 tầng', '2 tầng'],
                            'correct' => 'b',
                            'points' => 5,
                        ],
                        [
                            'answer_mode' => 'fill',
                            'choice_question' => 'Mô tả tầng 1',
                            'correct_text' => '',
                            'points' => 5,
                        ],
                        [
                            'answer_mode' => 'fill',
                            'choice_question' => 'Mô tả tầng 2',
                            'correct_text' => '',
                            'points' => 5,
                        ],
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE),
        ]);

        $this->actingAs($student);
        $this->post(route('student.assessment.start', $assessment->id))->assertRedirect();
        $this->post(route('student.assessment.submit', $assessment->id), [
            'answers' => [
                $qWt->id => json_encode(['translations' => ['영수증', 'sai', '열심히', '', '']], JSON_UNESCAPED_UNICODE),
                $qRead->id => json_encode([
                    'answers' => [
                        ['choice' => 'b'],
                        ['text' => 'Tầng 1 có phòng khách và bếp'],
                        ['text' => 'Tầng 2 có phòng ngủ'],
                    ],
                ], JSON_UNESCAPED_UNICODE),
            ],
        ])->assertRedirect()->assertSessionHas('success');

        // Giả lập trạng thái dữ liệu cũ bị dính status = 'graded' dù vẫn còn 2 câu chấm tay chưa chấm
        CourseAssessmentSubmission::query()
            ->where('course_assessment_id', $assessment->id)
            ->where('user_id', $student->id)
            ->update(['status' => 'graded', 'graded_at' => now()]);

        // Hệ thống PHẢI tự mở ở chế độ Chấm bài (Edit), KHÔNG khóa chỉ xem!
        $this->actingAs($teacher);
        $this->get(route('teacher.grading', [
            'khoa' => $course->id,
            'bai' => 'ass-'.$assessment->id.'-'.$student->id,
        ]))->assertOk()
            ->assertSee('id="snTgGradingWorkspace"', false)
            ->assertDontSee('id="snTgReadOnlyView"', false)
            ->assertSee('data-wt-verdict="0"', false)
            ->assertSee('name="item_grades[1][points]"', false)
            ->assertSee('name="item_grades[2][points]"', false);

        $base = ['course_id' => $course->id, 'assessment_id' => $assessment->id, 'user_id' => $student->id];

        // 1. Chấm tạm Dịch từ 2/5 từ -> chưa hoàn tất (complete = false, pending_manual = 2)
        $this->postJson(route('teacher.assessments.grade'), $base + [
            'question_id' => $qWt->id,
            'grade_mode' => 'word_translate',
            'item_grades' => [
                0 => ['is_correct' => '1'],
                1 => ['is_correct' => '0'],
            ],
        ])->assertOk()
            ->assertJsonPath('complete', false)
            ->assertJsonPath('pending_manual', 2);

        // 2. Chấm đủ 5/5 từ (3 Đúng, 2 Sai) -> 3 / 5 điểm, complete = true, pending_manual = 1
        $this->postJson(route('teacher.assessments.grade'), $base + [
            'question_id' => $qWt->id,
            'grade_mode' => 'word_translate',
            'item_grades' => [
                0 => ['is_correct' => '1'],
                1 => ['is_correct' => '0'],
                2 => ['is_correct' => '1'],
                3 => ['is_correct' => '0'],
                4 => ['is_correct' => '1'],
            ],
            'teacher_comment' => 'Nhớ ôn lại 2 từ sai nhé',
        ])->assertOk()
            ->assertJsonPath('complete', true)
            ->assertJsonPath('question_earned', 3)
            ->assertJsonPath('pending_manual', 1);

        // 3. Chấm tạm Đọc hiểu: chỉ nhập 2b = 4 (chưa nhập 2c). 2a giữ nguyên điểm tự động = 5, 2c KHÔNG bị ép về 0!
        $this->postJson(route('teacher.assessments.grade'), $base + [
            'question_id' => $qRead->id,
            'grade_mode' => 'composite_items',
            'item_grades' => [
                0 => ['points' => '5'],
                1 => ['points' => '4'],
                2 => ['points' => ''],
            ],
            'teacher_comment' => 'Đang chấm đọc hiểu',
        ])->assertOk()
            ->assertJsonPath('complete', false)
            ->assertJsonPath('question_earned', 9)
            ->assertJsonPath('pending_manual', 1);

        // Kiểm tra lại DB: 2c vẫn null (chờ chấm), chưa bị gán 0
        $readRow = CourseAssessmentAnswer::findForTeacherReview($assessment->id, $student->id, $qRead->id);
        $this->assertNull($readRow->teacher_graded_at);
        $reloadedState = app(QuestionParser::class)->resolveCompositeItemGradeState(
            $qRead->toArray(),
            (string) $readRow->selected_answer,
            (string) $readRow->teacher_comment,
            15.0
        );
        $this->assertSame(5.0, $reloadedState['earned'][0]);
        $this->assertSame(4.0, $reloadedState['earned'][1]);
        $this->assertNull($reloadedState['earned'][2]);

        // 4. Nhập nốt 2c = 5 -> hoàn tất, tổng câu Đọc hiểu = 14 / 15, pending_manual = 0
        $this->postJson(route('teacher.assessments.grade'), $base + [
            'question_id' => $qRead->id,
            'grade_mode' => 'composite_items',
            'item_grades' => [
                0 => ['points' => '5'],
                1 => ['points' => '4'],
                2 => ['points' => '5'],
            ],
            'teacher_comment' => 'Hiểu rõ nội dung đoạn văn',
        ])->assertOk()
            ->assertJsonPath('complete', true)
            ->assertJsonPath('question_earned', 14)
            ->assertJsonPath('points_earned', 17)
            ->assertJsonPath('pending_manual', 0);

        // 5. Gửi kết quả & kiểm tra màn kết quả phía học sinh
        $this->post(route('teacher.assessments.publish'), $base)->assertRedirect()->assertSessionHas('success');

        $studentResult = app(StudentResultsService::class)->detailForStudent($course->id, $student->id, 'exam', $assessment->id, $course);
        $this->assertFalse($studentResult['is_pending']);
        $this->assertSame('17 / 20', $studentResult['score_display']);
        // Kiểm tra từ Sai (index 1 & 3) của Dịch từ hiện đúng trạng thái 'wrong' (không bị nhầm thành 'correct')
        $this->assertSame('correct', $studentResult['questions'][0]['answer_rows'][0]['status']);
        $this->assertSame('wrong', $studentResult['questions'][0]['answer_rows'][1]['status']);
        $this->assertSame('wrong', $studentResult['questions'][0]['answer_rows'][3]['status']);
        $this->assertSame('Nhớ ôn lại 2 từ sai nhé', $studentResult['questions'][0]['teacher_comment']);
        // Kiểm tra câu Đọc hiểu hiện nhận xét sạch & 2c đạt điểm tối đa hiện 'correct'
        $this->assertSame('Hiểu rõ nội dung đoạn văn', $studentResult['questions'][1]['teacher_comment']);
        $this->assertSame('correct', $studentResult['questions'][1]['answer_rows'][2]['status']);
    }

    public function test_draft_submission_shows_view_draft_label_and_kr_session_overrides_work(): void
    {
        $this->withoutExceptionHandling();
        $teacher = User::factory()->create(['role' => 'teacher']);
        $student = User::factory()->create(['role' => 'student']);
        $course = Course::query()->create([
            'title' => 'Lớp kiểm tra nháp và KR', 'teacher_id' => $teacher->id,
            'status' => 'active', 'is_hidden' => false,
        ]);
        $this->assertTrue(app(CourseMemberService::class)->add($course, $student->id)['ok']);

        // 1. Bản nháp chưa nộp bài -> danh sách ghi "Xem bản nháp" (không ghi "Chấm điểm")
        $assessment = CourseAssessment::query()->create([
            'course_id' => $course->id,
            'title' => 'Bài thi đang làm dở',
            'assessment_kind' => StudyProgramAssessment::KIND_EXAM,
            'assessment_date' => now()->toDateString(),
            'start_time' => '00:00:00',
            'end_time' => '23:59:59',
            'duration_minutes' => 60,
            'is_selected' => true,
        ]);
        $q = CourseAssessmentQuestion::query()->create([
            'course_assessment_id' => $assessment->id,
            'question_text' => 'Câu tự luận',
            'question_type' => 'fill',
            'points' => 10,
            'sort_order' => 1,
        ]);
        $this->actingAs($student);
        $this->post(route('student.assessment.start', $assessment->id))->assertRedirect();
        $this->postJson(route('student.assessment.autosave', $assessment->id), [
            'question_id' => $q->id,
            'answers' => [$q->id => 'Đang viết...'],
        ])->assertOk();

        $this->actingAs($teacher);
        $this->get(route('teacher.grading', ['khoa' => $course->id, 'muc' => TeacherGradingService::TAB_ALL]))
            ->assertOk()
            ->assertSee('Xem bản nháp');

        // Mở xem bản nháp có thông báo rõ ràng chưa nộp bài
        $this->get(route('teacher.grading', [
            'khoa' => $course->id,
            'bai' => 'ass-'.$assessment->id.'-'.$student->id,
        ]))->assertOk()
            ->assertSee('id="snTgReadOnlyView"', false)
            ->assertSee('Học sinh chưa bấm Nộp bài nên chưa thể chấm điểm');

        // 2. Knowledge Review (kr) cho phép giáo viên điều chỉnh điểm câu tự động
        $kr = CourseKnowledgeReview::query()->create([
            'course_id' => $course->id,
            'title' => 'Ôn tập chương 1',
            'sort_order' => 1,
        ]);
        $krQ1 = CourseKnowledgeReviewQuestion::query()->create([
            'course_knowledge_review_id' => $kr->id,
            'question_text' => 'Chọn A',
            'question_type' => 'choice',
            'options_json' => json_encode(['Đáp án A', 'Đáp án B'], JSON_UNESCAPED_UNICODE),
            'correct_answer' => 'a',
            'sort_order' => 1,
        ]);
        $krQ2 = CourseKnowledgeReviewQuestion::query()->create([
            'course_knowledge_review_id' => $kr->id,
            'question_text' => 'Tự luận',
            'question_type' => 'fill',
            'sort_order' => 2,
        ]);
        $krAns1 = CourseKnowledgeReviewAnswer::query()->create([
            'course_knowledge_review_id' => $kr->id,
            'user_id' => $student->id,
            'question_id' => $krQ1->id,
            'selected_answer' => 'b',
            'is_correct' => 0,
        ]);
        $krAns2 = CourseKnowledgeReviewAnswer::query()->create([
            'course_knowledge_review_id' => $kr->id,
            'user_id' => $student->id,
            'question_id' => $krQ2->id,
            'selected_answer' => 'Bài làm tự luận',
            'is_correct' => 0,
        ]);

        // Giáo viên chỉnh điểm câu tự động KR (từ 0 -> 35 / 50 điểm)
        $this->postJson(route('teacher.grading.save'), [
            'course_id' => $course->id,
            'muc' => TeacherGradingService::TAB_KNOWLEDGE_REVIEW,
            'submission_key' => 'kr-'.$kr->id.'-'.$student->id,
            'answer_key' => 'k-'.$krAns1->id,
            'grade_mode' => 'points',
            'points_earned' => '35',
            'teacher_comment' => 'Chấm linh hoạt',
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('question_earned', 35);

        // Giáo viên chấm câu tự luận KR Đúng (50 / 50) -> tổng 85 / 100
        $this->postJson(route('teacher.grading.save'), [
            'course_id' => $course->id,
            'muc' => TeacherGradingService::TAB_KNOWLEDGE_REVIEW,
            'submission_key' => 'kr-'.$kr->id.'-'.$student->id,
            'answer_key' => 'k-'.$krAns2->id,
            'is_correct' => '1',
            'teacher_comment' => 'Rất tốt',
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('points_earned', 85)
            ->assertJsonPath('pending_manual', 0);

        // 3. Session homework (Trước buổi) cho phép giáo viên chỉnh Đúng/Sai câu tự động
        $session = CourseSession::query()->create([
            'course_id' => $course->id,
            'title' => 'Buổi 1',
            'public_code' => 'S'.substr(uniqid(), -7),
            'sort_order' => 1,
            'status' => 'scheduled',
        ]);
        $sq = CourseSessionQuestion::query()->create([
            'course_session_id' => $session->id,
            'question_group' => 'pre',
            'question_text' => 'Chọn A',
            'question_type' => 'choice',
            'options_json' => json_encode(['A', 'B'], JSON_UNESCAPED_UNICODE),
            'correct_answer' => 'a',
            'sort_order' => 1,
        ]);
        $sAns = CourseSessionQuizAnswer::query()->create([
            'course_session_id' => $session->id,
            'user_id' => $student->id,
            'question_id' => $sq->id,
            'selected_answer' => 'b',
            'is_correct' => 0,
        ]);
        $this->postJson(route('teacher.grading.save'), [
            'course_id' => $course->id,
            'muc' => TeacherGradingService::TAB_PRE,
            'submission_key' => 'pre-'.$session->id.'-'.$student->id,
            'answer_key' => 'q-'.$sAns->id,
            'is_correct' => '1',
            'teacher_comment' => 'Ghi nhận đúng',
        ])->assertOk()->assertJsonPath('ok', true)->assertJsonPath('correct_count', 1);
    }

    public function test_auto_only_assessment_is_graded_on_submission(): void
    {
        [, $student, , $assessment, $questions] = $this->createAssessment(false);
        $this->actingAs($student);
        $this->post(route('student.assessment.start', $assessment->id))->assertRedirect()->assertSessionHas('success');
        $this->post(route('student.assessment.submit', $assessment->id), [
            'answers' => [$questions[0]->id => 'b'],
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('graded', CourseAssessmentSubmission::getForStudent($assessment->id, $student->id)?->status);
        $map = CourseAssessmentAnswer::mapForUser($assessment->id, $student->id);
        $this->assertEquals(0, $map[$questions[0]->id]['points_earned']);
    }
}
