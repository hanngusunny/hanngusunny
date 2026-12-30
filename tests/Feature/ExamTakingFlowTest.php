<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseAssessment;
use App\Models\CourseAssessmentAnswer;
use App\Models\CourseAssessmentAnswerDraft;
use App\Models\CourseAssessmentAttempt;
use App\Models\CourseAssessmentQuestion;
use App\Models\CourseAssessmentRetake;
use App\Models\CourseAssessmentSubmission;
use App\Models\StudyProgramAssessment;
use App\Models\User;
use App\Services\AssessmentAttemptService;
use App\Services\AssessmentDraftService;
use App\Services\AssessmentFlowService;
use App\Services\AssessmentSubmissionService;
use App\Services\AssessmentTakePageService;
use App\Services\CourseMemberService;
use App\Services\StudentAssessmentService;
use App\Services\StudentResultsService;
use App\Support\Questions\QuestionParser;
use App\Support\Questions\QuestionUploader;
use App\Support\StudentQuizGrader;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExamTakingFlowTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * @return array{User, User, Course}
     */
    private function createCourseWithStudent(): array
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $student = User::factory()->create(['role' => 'student']);
        $programId = DB::table('study_programs')->insertGetId([
            'title' => 'Chương trình kiểm thử bài thi',
            'teacher_id' => $teacher->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $course = Course::query()->create([
            'title' => 'Lớp kiểm thử bài thi',
            'teacher_id' => $teacher->id,
            'program_id' => $programId,
            'status' => 'active',
            'is_hidden' => false,
        ]);
        $this->assertTrue(app(CourseMemberService::class)->add($course, $student->id)['ok']);

        return [$teacher, $student, $course];
    }

    private function createAssessment(Course $course, array $overrides = []): CourseAssessment
    {
        return CourseAssessment::query()->create(array_merge([
            'course_id' => $course->id,
            'title' => 'Bài thi kiểm thử',
            'assessment_kind' => StudyProgramAssessment::KIND_EXAM,
            'duration_minutes' => 45,
            'max_attempts' => 1,
            'status' => 'active',
            'is_selected' => true,
            'assessment_date' => now()->toDateString(),
            'start_time' => '00:00:00',
            'end_time' => '23:59:59',
        ], $overrides));
    }

    public function test_timed_out_cannot_bypass_unstarted_upcoming_or_closed_exams(): void
    {
        [, $student, $course] = $this->createCourseWithStudent();

        $upcoming = $this->createAssessment($course, [
            'title' => 'Đề chưa mở',
            'assessment_date' => now()->addDays(5)->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
        ]);
        $upQ = CourseAssessmentQuestion::query()->create([
            'course_assessment_id' => $upcoming->id,
            'question_text' => 'Câu chưa mở',
            'question_type' => 'choice',
            'options_json' => json_encode(['Đúng', 'Sai']),
            'correct_answer' => 'a',
            'points' => 10,
            'sort_order' => 1,
        ]);

        $closed = $this->createAssessment($course, [
            'title' => 'Đề đã đóng',
            'assessment_date' => now()->subDays(2)->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
        ]);
        $clQ = CourseAssessmentQuestion::query()->create([
            'course_assessment_id' => $closed->id,
            'question_text' => 'Câu đã đóng',
            'question_type' => 'choice',
            'options_json' => json_encode(['Đúng', 'Sai']),
            'correct_answer' => 'a',
            'points' => 10,
            'sort_order' => 1,
        ]);

        $openUnstarted = $this->createAssessment($course, ['title' => 'Đề đang mở nhưng chưa bấm bắt đầu']);
        $opQ = CourseAssessmentQuestion::query()->create([
            'course_assessment_id' => $openUnstarted->id,
            'question_text' => 'Câu chưa bắt đầu',
            'question_type' => 'choice',
            'options_json' => json_encode(['Đúng', 'Sai']),
            'correct_answer' => 'a',
            'points' => 10,
            'sort_order' => 1,
        ]);

        $this->actingAs($student);

        // 1. Upcoming exam + timed_out=1 -> bị chặn
        $this->post(route('student.assessment.submit', $upcoming->id), [
            'timed_out' => '1',
            'answers' => [$upQ->id => 'a'],
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertFalse(CourseAssessmentAnswer::hasSubmitted($upcoming->id, $student->id));

        // 2. Closed exam + timed_out=1 -> bị chặn
        $this->post(route('student.assessment.submit', $closed->id), [
            'timed_out' => '1',
            'answers' => [$clQ->id => 'a'],
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertFalse(CourseAssessmentAnswer::hasSubmitted($closed->id, $student->id));

        // 3. Open exam chưa bấm Bắt đầu + fullscreen_violated=1 & timed_out=1 -> bị chặn
        $this->post(route('student.assessment.submit', $openUnstarted->id), [
            'timed_out' => '1',
            'fullscreen_violated' => '1',
            'answers' => [$opQ->id => 'a'],
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertFalse(CourseAssessmentAnswer::hasSubmitted($openUnstarted->id, $student->id));
    }

    public function test_listening_choice_only_question_auto_grades_accurately(): void
    {
        [, $student, $course] = $this->createCourseWithStudent();
        $exam = $this->createAssessment($course, ['title' => 'Đề nghe trắc nghiệm']);
        $q = CourseAssessmentQuestion::query()->create([
            'course_assessment_id' => $exam->id,
            'question_text' => 'Nghe và chọn đáp án đúng',
            'question_type' => 'listening',
            'points' => 4,
            'sort_order' => 1,
            'options_json' => json_encode([
                'listening' => [
                    'audio' => '',
                    'text' => '안녕하세요',
                    'lang' => 'ko-KR',
                    'questions' => [
                        ['answer_mode' => 'choice', 'choice_question' => 'Nghe 1', 'options' => ['A1', 'B1'], 'correct' => 'a'],
                        ['answer_mode' => 'choice', 'choice_question' => 'Nghe 2', 'options' => ['A2', 'B2'], 'correct' => 'b'],
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE),
        ]);

        $this->actingAs($student);
        $this->post(route('student.assessment.start', $exam->id))->assertRedirect();

        // Trả lời đúng 100% cả 2 câu nghe
        $payload = json_encode(['answers' => [['choice' => 'a'], ['choice' => 'b']]]);
        $resp = $this->post(route('student.assessment.submit', $exam->id), [
            'answers' => [$q->id => $payload],
        ]);
        $resp->assertRedirect()->assertSessionHas('success');
        $this->assertStringContainsString('chấm tự động', (string) session('success'));

        $sub = CourseAssessmentSubmission::getForStudent($exam->id, $student->id);
        $this->assertSame('graded', $sub?->status);

        $map = CourseAssessmentAnswer::mapForUser($exam->id, $student->id);
        $this->assertSame(1, (int) ($map[$q->id]['is_correct'] ?? 0));
        $this->assertEquals(4.0, (float) ($map[$q->id]['points_earned'] ?? 0));

        // Kiểm tra điểm một phần (đúng 1/2 câu)
        $parser = app(QuestionParser::class);
        $partial = $parser->scoreListeningSubmission(
            $parser->normalizeQuestionRowForEdit($q->toArray()),
            json_encode(['answers' => [['choice' => 'a'], ['choice' => 'a']]]),
            4.0
        );
        $this->assertEquals(2.0, $partial['earned']);
        $this->assertFalse($partial['all_correct']);
    }

    public function test_essay_translate_figma_11_renders_sentences_in_form_and_result(): void
    {
        [$teacher, $student, $course] = $this->createCourseWithStudent();
        $exam = $this->createAssessment($course, ['title' => 'Đề dịch nhiều câu']);
        $q = CourseAssessmentQuestion::query()->create([
            'course_assessment_id' => $exam->id,
            'question_text' => '<p>Dịch các câu sau sang tiếng Hàn.</p>',
            'question_type' => 'fill',
            'correct_answer' => '',
            'points' => 10,
            'sort_order' => 1,
            'options_json' => json_encode([
                'essay_translate' => [
                    'grammar_note' => 'Dùng đuôi -았/었어요',
                    'sentences' => [
                        ['prompt' => 'Hôm qua tôi đã học tiếng Hàn.', 'reference' => '어제 한국어를 공부했어요.'],
                        ['prompt' => 'Sáng nay tôi đã uống cà phê.', 'reference' => '오늘 아침에 커피를 마셨어요.'],
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE),
        ]);

        $parser = app(QuestionParser::class);
        $this->assertTrue($parser->isReadyForUse($parser->normalizeQuestionRowForEdit($q->toArray())));

        $this->actingAs($student);
        $this->post(route('student.assessment.start', $exam->id))->assertRedirect();

        // Form làm bài phải hiển thị ghi chú ngữ pháp + đủ 2 câu nguồn + data-essay-translate-complete-input
        $this->get(route('student.assessment.show', $exam->id))
            ->assertOk()
            ->assertSee('Dùng đuôi -았/었어요')
            ->assertSee('Hôm qua tôi đã học tiếng Hàn.')
            ->assertSee('Sáng nay tôi đã uống cà phê.')
            ->assertSee('data-essay-translate-complete-input', false);

        // Nộp câu dịch dạng JSON
        $ansJson = json_encode(['translations' => ['어제 한국어를 공부했어요.', '오늘 아침에 커피를 마셨어요.']], JSON_UNESCAPED_UNICODE);
        $this->post(route('student.assessment.submit', $exam->id), [
            'answers' => [$q->id => $ansJson],
        ])->assertRedirect();

        // Giáo viên chấm & công bố
        CourseAssessmentAnswer::findForTeacherReview($exam->id, $student->id, $q->id)?->saveTeacherPoints(9, 10, 'Rất tốt');
        CourseAssessmentSubmission::markGraded($exam->id, $student->id, $teacher->id);

        // Màn kết quả phải hiển thị đủ câu nguồn + bài học viên dịch + gợi ý đáp án
        $this->get(route('student.assessment.show', $exam->id))
            ->assertOk()
            ->assertSee('Hôm qua tôi đã học tiếng Hàn.')
            ->assertSee('어제 한국어를 공부했어요.')
            ->assertSee('오늘 아침에 커피를 마셨어요.');
    }

    public function test_phat_am_result_renders_fill_blanks_and_word_link_sub_items(): void
    {
        [$teacher, $student, $course] = $this->createCourseWithStudent();
        $exam = $this->createAssessment($course, ['title' => 'Đề đọc hiểu đa dạng câu con']);
        $q = CourseAssessmentQuestion::query()->create([
            'course_assessment_id' => $exam->id,
            'question_text' => 'Đọc đoạn văn và trả lời',
            'question_type' => 'phat_am',
            'points' => 6,
            'sort_order' => 1,
            'options_json' => json_encode([
                'phat_am' => [
                    'prompt' => '<p>안녕하세요. 저는 학생입니다.</p>',
                    'require_recording' => false,
                    'questions' => [
                        [
                            'answer_mode' => 'fill_blanks',
                            'choice_question' => 'Điền chỗ trống',
                            'fill_blanks' => ['template' => 'Xin [chào] mọi người', 'answers' => ['chào']],
                        ],
                        [
                            'answer_mode' => 'word_link',
                            'choice_question' => 'Nối từ',
                            'word_link_pairs' => [
                                ['a_type' => 'text', 'a_value' => '사과', 'b_type' => 'text', 'b_value' => 'Táo'],
                                ['a_type' => 'text', 'a_value' => '배', 'b_type' => 'text', 'b_value' => 'Lê'],
                            ],
                        ],
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE),
        ]);

        $this->actingAs($student);
        $this->post(route('student.assessment.start', $exam->id))->assertRedirect();
        $payload = json_encode([
            'answers' => [
                ['blanks' => ['chào']],
                ['status' => 'completed', 'moves' => 2, 'links' => [['a' => '0', 'b' => '0'], ['a' => '1', 'b' => '1']]],
            ],
        ], JSON_UNESCAPED_UNICODE);
        $this->post(route('student.assessment.submit', $exam->id), ['answers' => [$q->id => $payload]])->assertRedirect();

        CourseAssessmentAnswer::findForTeacherReview($exam->id, $student->id, $q->id)?->saveTeacherPoints(6, 6, 'Tốt');
        CourseAssessmentSubmission::markGraded($exam->id, $student->id, $teacher->id);

        $this->get(route('student.assessment.show', $exam->id))
            ->assertOk()
            ->assertSee('session-fill-blanks-result', false)
            ->assertSee('session-word-link-result', false)
            ->assertSee('Táo');
    }

    public function test_ios_safari_mp4_recording_upload_preserves_mp4_extension(): void
    {
        $tmpMp4 = tempnam(sys_get_temp_dir(), 'ios_rec_').'.mp4';
        file_put_contents($tmpMp4, "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom\x00\x00\x00\x08free");

        try {
            $file = new UploadedFile($tmpMp4, 'recording.mp4', 'audio/mp4', null, true);
            $path = app(QuestionUploader::class)->storeStudentRecording($file);
            $this->assertNotNull($path);
            $this->assertSame('mp4', pathinfo((string) $path, PATHINFO_EXTENSION));
            if ($path && is_file(public_path($path))) {
                @unlink(public_path($path));
            }
        } finally {
            @unlink($tmpMp4);
        }
    }

    public function test_attempt_expires_at_capped_to_schedule_end_and_auto_submits_when_closed(): void
    {
        [, $student, $course] = $this->createCourseWithStudent();
        $nowPlus5m = now()->addMinutes(5);
        $exam = $this->createAssessment($course, [
            'title' => 'Đề sắp đóng khung giờ',
            'duration_minutes' => 60,
            'assessment_date' => $nowPlus5m->toDateString(),
            'start_time' => '00:00:00',
            'end_time' => $nowPlus5m->format('H:i:s'),
        ]);
        $q = CourseAssessmentQuestion::query()->create([
            'course_assessment_id' => $exam->id,
            'question_text' => 'Câu 1',
            'question_type' => 'choice',
            'options_json' => json_encode(['A', 'B']),
            'correct_answer' => 'a',
            'points' => 5,
            'sort_order' => 1,
        ]);

        $attSvc = app(AssessmentAttemptService::class);
        $attempt = $attSvc->ensureActiveAttempt($exam->id, $student->id, 60);
        $this->assertNotNull($attempt);
        $this->assertLessThanOrEqual($exam->window()['end'], $attempt->expires_at->getTimestamp());

        // Khi khung lịch đã đóng giữa lúc attempt còn thời gian cũ -> vẫn auto-submit sạch, không bị kẹt
        $exam->update([
            'assessment_date' => now()->subDay()->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
        ]);
        $qs = app(StudentAssessmentService::class)->readyQuestions($exam->id);
        app(AssessmentDraftService::class)->saveQuestion($exam->id, $student->id, $q->id, 'a', $qs);
        $page = app(AssessmentTakePageService::class)->resolve($exam->id, $student->id);
        $this->assertSame('autosubmit', $page['status']);
        $this->assertTrue(CourseAssessmentAnswer::hasSubmitted($exam->id, $student->id));
    }

    public function test_expired_retake_attempt_auto_submits_new_draft_instead_of_zombie_state(): void
    {
        [$teacher, $student, $course] = $this->createCourseWithStudent();
        $exam = $this->createAssessment($course, ['title' => 'Đề làm lại hết giờ', 'duration_minutes' => 15]);
        $q = CourseAssessmentQuestion::query()->create([
            'course_assessment_id' => $exam->id,
            'question_text' => 'Câu 1',
            'question_type' => 'choice',
            'options_json' => json_encode(['A', 'B']),
            'correct_answer' => 'a',
            'points' => 10,
            'sort_order' => 1,
        ]);

        $qs = app(StudentAssessmentService::class)->readyQuestions($exam->id);
        app(AssessmentSubmissionService::class)->saveSubmission($exam->id, $student->id, [$q->id => 'b'], $qs, ['allowPartial' => true]);

        // Giáo viên cấp quyền làm lại
        CourseAssessmentRetake::grant($exam->id, $student->id, $teacher->id);
        CourseAssessmentSubmission::markSubmitted($exam->id, $student->id);

        // Học viên lưu nháp đáp án mới 'a', rồi phiên làm lại hết giờ
        app(AssessmentDraftService::class)->saveQuestion($exam->id, $student->id, $q->id, 'a', $qs);
        CourseAssessmentAttempt::query()->create([
            'course_assessment_id' => $exam->id,
            'user_id' => $student->id,
            'started_at' => now()->subMinutes(20),
            'expires_at' => now()->subMinutes(5),
        ]);

        $page = app(AssessmentTakePageService::class)->resolve($exam->id, $student->id);
        $this->assertSame('autosubmit', $page['status']);
        $this->assertFalse(CourseAssessmentRetake::isAllowed($exam->id, $student->id));
        $this->assertSame('a', CourseAssessmentAnswer::rawMapForUser($exam->id, $student->id)[$q->id] ?? '');
        $this->assertSame('graded', CourseAssessmentSubmission::getForStudent($exam->id, $student->id)?->status);
    }

    public function test_autosave_clear_deletes_draft_and_submit_does_not_resurrect_cleared_answer(): void
    {
        [, $student, $course] = $this->createCourseWithStudent();
        $exam = $this->createAssessment($course, ['title' => 'Đề kiểm tra xóa nháp']);
        $q = CourseAssessmentQuestion::query()->create([
            'course_assessment_id' => $exam->id,
            'question_text' => 'Viết tự luận',
            'question_type' => 'fill',
            'points' => 5,
            'sort_order' => 1,
        ]);

        $this->actingAs($student);
        $this->post(route('student.assessment.start', $exam->id))->assertRedirect();

        // 1. Autosave nội dung
        $this->postJson(route('student.assessment.autosave', $exam->id), [
            'question_id' => $q->id,
            'answers' => [$q->id => '<p>Nháp cũ</p>'],
        ])->assertOk()->assertJsonPath('ok', true);
        $this->assertSame('<p>Nháp cũ</p>', CourseAssessmentAnswerDraft::rawMapForUser($exam->id, $student->id)[$q->id] ?? '');

        // 2. Autosave xóa trắng câu trả lời -> xóa luôn draft DB
        $this->postJson(route('student.assessment.autosave', $exam->id), [
            'question_id' => $q->id,
            'clear' => '1',
            'answers' => [$q->id => ''],
        ])->assertOk()->assertJsonPath('cleared', true);
        $this->assertArrayNotHasKey($q->id, CourseAssessmentAnswerDraft::rawMapForUser($exam->id, $student->id));

        // 3. Nếu vẫn còn draft cũ (VD: rớt mạng lúc clear) mà form submit gửi "" -> không được hồi sinh draft cũ!
        $qs = app(StudentAssessmentService::class)->readyQuestions($exam->id);
        app(AssessmentDraftService::class)->saveQuestion($exam->id, $student->id, $q->id, '<p>Nháp cũ chưa kịp xóa</p>', $qs);
        $this->post(route('student.assessment.submit', $exam->id), [
            'answers' => [$q->id => ''],
        ])->assertRedirect();

        $savedMap = CourseAssessmentAnswer::mapForUser($exam->id, $student->id);
        $this->assertSame('', trim((string) ($savedMap[$q->id]['answer_text'] ?? '')));
    }

    public function test_word_order_duplicate_words_and_tamper_guards_for_word_link_and_category_sort(): void
    {
        $grader = app(StudentQuizGrader::class);
        $parser = app(QuestionParser::class);

        // Word order với 2 từ giống nhau ("사과")
        $woRow = [
            'question_type' => 'word_order',
            'options_json' => json_encode(['word_order' => ['나는', '사과', '하고', '사과', '좋아해요']], JSON_UNESCAPED_UNICODE),
        ];
        $tokens = $parser->decodePlayableWordOrderTokens($woRow);
        $swapped = json_encode(['status' => 'completed', 'order' => [$tokens[0]['id'], $tokens[3]['id'], $tokens[2]['id'], $tokens[1]['id'], $tokens[4]['id']]]);
        $this->assertTrue($grader->gradeAnswerRow($woRow, $swapped)['is_correct']);

        // Word order gian lận lặp token ID
        $dupWo = json_encode(['status' => 'completed', 'order' => [$tokens[0]['id'], $tokens[1]['id'], $tokens[2]['id'], $tokens[1]['id'], $tokens[4]['id']]]);
        $this->assertFalse($grader->gradeAnswerRow($woRow, $dupWo)['is_correct']);

        // Word link gian lận lặp cặp {0,0}
        $wlRow = [
            'question_type' => 'word_link',
            'options_json' => json_encode([
                'word_link_pairs' => [
                    ['a_type' => 'text', 'a_value' => 'A1', 'b_type' => 'text', 'b_value' => 'B1'],
                    ['a_type' => 'text', 'a_value' => 'A2', 'b_type' => 'text', 'b_value' => 'B2'],
                ],
            ]),
        ];
        $dupWl = json_encode(['status' => 'completed', 'links' => [['a' => '0', 'b' => '0'], ['a' => '0', 'b' => '0']]]);
        $this->assertFalse($grader->gradeAnswerRow($wlRow, $dupWl)['is_correct']);

        // Category sort gian lận lặp item_id
        $csRow = [
            'question_type' => 'category_sort',
            'options_json' => json_encode([
                'category_sort' => [
                    'groups' => [['id' => '0', 'label' => 'G1'], ['id' => '1', 'label' => 'G2']],
                    'items' => [['id' => '0', 'text' => 'I1', 'group_id' => '0'], ['id' => '1', 'text' => 'I2', 'group_id' => '1']],
                ],
            ]),
        ];
        $dupCs = json_encode(['status' => 'completed', 'assignments' => [['item_id' => '0', 'group_id' => '0'], ['item_id' => '0', 'group_id' => '0']]]);
        $this->assertFalse($grader->gradeAnswerRow($csRow, $dupCs)['is_correct']);
    }

    public function test_sanitize_essay_answers_strips_xss_inside_nested_json(): void
    {
        $subSvc = app(AssessmentSubmissionService::class);
        $q = ['id' => 99, 'question_type' => 'listening'];
        $raw = json_encode([
            'answers' => [
                ['text' => '<p>Xin chào</p><script>alert(1)</script><img src="x" onerror="alert(2)">'],
                ['choice' => 'a'],
            ],
        ], JSON_UNESCAPED_UNICODE);

        $sanitized = $subSvc->sanitizeEssayAnswers([99 => $raw], [$q]);
        $this->assertStringNotContainsString('<script>', $sanitized[99]);
        $this->assertStringNotContainsString('onerror', $sanitized[99]);
        $this->assertStringContainsString('Xin chào', $sanitized[99]);
        $this->assertStringContainsString('"choice":"a"', $sanitized[99]);
    }

    public function test_student_results_separates_kind_test_and_matches_composite_points(): void
    {
        [$teacher, $student, $course] = $this->createCourseWithStudent();

        $testItem = $this->createAssessment($course, [
            'title' => 'Bài kiểm tra buổi 1',
            'assessment_kind' => StudyProgramAssessment::KIND_TEST,
        ]);
        $tq = CourseAssessmentQuestion::query()->create([
            'course_assessment_id' => $testItem->id,
            'question_text' => 'Câu test',
            'question_type' => 'choice',
            'options_json' => json_encode(['A', 'B']),
            'correct_answer' => 'a',
            'points' => 5,
            'sort_order' => 1,
        ]);

        $examComp = $this->createAssessment($course, [
            'title' => 'Bài thi composite',
            'assessment_kind' => StudyProgramAssessment::KIND_EXAM,
        ]);
        $cq = CourseAssessmentQuestion::query()->create([
            'course_assessment_id' => $examComp->id,
            'question_text' => 'Nghe tổng hợp',
            'question_type' => 'listening',
            'points' => 1,
            'sort_order' => 1,
            'options_json' => json_encode([
                'listening' => [
                    'audio' => '',
                    'text' => '테스트',
                    'lang' => 'ko-KR',
                    'questions' => [
                        ['answer_mode' => 'fill', 'choice_question' => 'C1', 'points' => 5],
                        ['answer_mode' => 'fill', 'choice_question' => 'C2', 'points' => 5],
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE),
        ]);

        $stuSvc = app(StudentAssessmentService::class);
        $subSvc = app(AssessmentSubmissionService::class);
        $subSvc->saveSubmission($testItem->id, $student->id, [$tq->id => 'a'], $stuSvc->readyQuestions($testItem->id), ['allowPartial' => true]);
        $subSvc->saveSubmission($examComp->id, $student->id, [$cq->id => json_encode(['answers' => [['text' => 'ok'], ['text' => 'ok']]])], $stuSvc->readyQuestions($examComp->id), ['allowPartial' => true]);
        CourseAssessmentAnswer::findForTeacherReview($examComp->id, $student->id, $cq->id)?->saveTeacherPoints(5.0, 10.0, 'OK');
        CourseAssessmentSubmission::markGraded($examComp->id, $student->id, $teacher->id);

        $resultsSvc = app(StudentResultsService::class);
        $list = $resultsSvc->listForStudent($course->id, $student->id);

        $foundTest = collect($list['items'])->firstWhere('id', $testItem->id);
        $this->assertNotNull($foundTest);
        $this->assertSame('kr', $foundTest['type']);
        $this->assertSame('test', $foundTest['detail_type']);
        $this->assertSame('Bài kiểm tra', $foundTest['type_label']);

        $testDetail = $resultsSvc->detailForStudent($course->id, $student->id, 'test', $testItem->id, $course);
        $this->assertNotNull($testDetail);
        $this->assertSame('Bài kiểm tra', $testDetail['type_label']);

        $foundExam = collect($list['items'])->firstWhere('id', $examComp->id);
        $this->assertNotNull($foundExam);
        $this->assertSame(50, $foundExam['score']);
        $examDetail = $resultsSvc->detailForStudent($course->id, $student->id, 'exam', $examComp->id, $course);
        $this->assertSame('5 / 10', $examDetail['score_display']);
    }

    public function test_max_attempts_allows_retaking_up_to_limit_then_locks(): void
    {
        [, $student, $course] = $this->createCourseWithStudent();
        $exam = $this->createAssessment($course, [
            'title' => 'Đề cho làm 2 lần',
            'max_attempts' => 2,
        ]);
        $q = CourseAssessmentQuestion::query()->create([
            'course_assessment_id' => $exam->id,
            'question_text' => '1+1=?',
            'question_type' => 'choice',
            'options_json' => json_encode(['2', '3']),
            'correct_answer' => 'a',
            'points' => 5,
            'sort_order' => 1,
        ]);

        $this->actingAs($student);

        // Lượt 1: nộp sai ('b')
        $this->post(route('student.assessment.start', $exam->id))->assertRedirect();
        $this->post(route('student.assessment.submit', $exam->id), ['answers' => [$q->id => 'b']])->assertRedirect();
        $this->assertSame(1, CourseAssessmentSubmission::attemptsUsed($exam->id, $student->id));

        // Màn kết quả hiển thị điểm lần 1 và nút Làm lại (Lượt 2/2)
        $this->get(route('student.assessment.show', $exam->id))
            ->assertOk()
            ->assertSee('Làm lại (Lượt 2/2)');

        // Lượt 2: bắt đầu và nộp đúng ('a')
        $this->post(route('student.assessment.start', $exam->id))->assertRedirect()->assertSessionHas('success');
        $this->post(route('student.assessment.submit', $exam->id), ['answers' => [$q->id => 'a']])->assertRedirect()->assertSessionHas('success');
        $this->assertSame(2, CourseAssessmentSubmission::attemptsUsed($exam->id, $student->id));
        $this->assertEquals(5.0, (float) (CourseAssessmentAnswer::mapForUser($exam->id, $student->id)[$q->id]['points_earned'] ?? 0));

        // Lượt 3: bị khóa do đã đủ max_attempts = 2
        $this->post(route('student.assessment.start', $exam->id))->assertRedirect()->assertSessionHas('error');
        $this->get(route('student.assessment.show', $exam->id))
            ->assertOk()
            ->assertDontSee('Làm lại (Lượt');
    }

    public function test_exam_taking_screen_renders_all_questions_without_pagination(): void
    {
        [, $student, $course] = $this->createCourseWithStudent();
        $exam = $this->createAssessment($course, [
            'title' => 'Đề thi 8 câu không phân trang và không ép toàn màn hình',
            'assessment_kind' => StudyProgramAssessment::KIND_EXAM,
        ]);

        for ($i = 1; $i <= 8; $i++) {
            CourseAssessmentQuestion::query()->create([
                'course_assessment_id' => $exam->id,
                'question_text' => "Câu hỏi liên tục số {$i}",
                'question_type' => 'choice',
                'options_json' => json_encode(['Đáp án A', 'Đáp án B'], JSON_UNESCAPED_UNICODE),
                'correct_answer' => 'a',
                'points' => 2,
                'sort_order' => $i,
            ]);
        }

        $this->actingAs($student);
        $this->post(route('student.assessment.start', $exam->id))->assertRedirect();

        $response = $this->get(route('student.assessment.show', $exam->id))->assertOk();
        $html = $response->getContent();

        for ($i = 1; $i <= 8; $i++) {
            $this->assertStringContainsString("Câu hỏi liên tục số {$i}", $html);
        }

        $this->assertStringNotContainsString('snExamPagination', $html);
        $this->assertStringNotContainsString('data-exam-per-page', $html);
        $this->assertStringNotContainsString('sn-exam-q-hidden', $html);
        $this->assertStringNotContainsString('snExamFullscreenGate', $html);
        $this->assertStringNotContainsString('snExamFullscreenWarnModal', $html);
        $this->assertStringContainsString('data-exam-fullscreen="0"', $html);
        $this->assertStringContainsString('id="snExamFooterActions"', $html);
    }

    public function test_word_translate_is_teacher_graded_and_question_types_are_numbered_sequentially(): void
    {
        $this->assertTrue(QuestionParser::isTeacherGradedType('word_translate'));
        $this->assertFalse(QuestionParser::isAutoGradedType('word_translate'));

        $types = QuestionParser::figmaQuestionTypes();
        $this->assertSame(
            ['01', '02', '03', '04', '05', '06', '07', '08', '09', '10', '11', '12', '13', '14'],
            array_column($types, 'number')
        );
        $wtMeta = QuestionParser::figmaTypeMeta('04');
        $this->assertSame('teacher', $wtMeta['group'] ?? null);
        $this->assertSame('10', $wtMeta['number'] ?? null);

        [$teacher, $student, $course] = $this->createCourseWithStudent();
        $exam = $this->createAssessment($course, [
            'title' => 'Đề dịch từ chấm tay từng từ',
            'assessment_kind' => StudyProgramAssessment::KIND_TEST,
        ]);

        $q = CourseAssessmentQuestion::query()->create([
            'course_assessment_id' => $exam->id,
            'question_text' => 'Dịch các từ sau',
            'question_type' => 'word_translate',
            'points' => 6,
            'sort_order' => 1,
            'options_json' => json_encode([
                'word_translate' => [
                    'layout' => 'horizontal',
                    'columns' => 1,
                    'items' => [
                        ['source_type' => 'text', 'source' => 'Hàn Quốc', 'answer' => '한국'],
                        ['source_type' => 'text', 'source' => 'Học sinh', 'answer' => '학생'],
                        ['source_type' => 'text', 'source' => 'Giáo viên', 'answer' => '선생님'],
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE),
        ]);

        $this->actingAs($student);
        $this->post(route('student.assessment.start', $exam->id))->assertRedirect();

        $payload = json_encode([
            'translations' => ['한국', '학생', 'sai'],
        ], JSON_UNESCAPED_UNICODE);

        $this->post(route('student.assessment.submit', $exam->id), [
            'answers' => [$q->id => $payload],
        ])->assertRedirect()->assertSessionHas('success');

        // Chờ giáo viên chấm tay từng từ
        $submission = CourseAssessmentSubmission::getForStudent($exam->id, $student->id);
        $this->assertSame('submitted', $submission?->status);

        // Giáo viên tích 2/3 từ Đúng -> điểm tự nhảy 4/6 điểm
        $this->actingAs($teacher);
        $this->postJson(route('teacher.assessments.grade'), [
            'course_id' => $course->id,
            'assessment_id' => $exam->id,
            'user_id' => $student->id,
            'question_id' => $q->id,
            'grade_mode' => 'word_translate',
            'item_grades' => [
                0 => ['is_correct' => '1'],
                1 => ['is_correct' => '1'],
                2 => ['is_correct' => '0'],
            ],
        ])->assertOk()->assertJsonPath('ok', true)->assertJsonPath('question_earned', 4);

        $this->assertEquals(
            4.0,
            (float) (CourseAssessmentAnswer::mapForUser($exam->id, $student->id)[$q->id]['points_earned'] ?? 0)
        );
    }
}
