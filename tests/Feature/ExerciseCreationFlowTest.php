<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseAssessment;
use App\Models\CourseAssessmentQuestion;
use App\Models\CourseAssessmentSubmission;
use App\Models\CourseSession;
use App\Models\CourseSessionQuestion;
use App\Models\StudyProgram;
use App\Models\StudyProgramAssessment;
use App\Models\StudyProgramAssessmentQuestion;
use App\Models\StudyProgramKnowledgeReview;
use App\Models\StudyProgramLevel;
use App\Models\StudyProgramSession;
use App\Models\StudyProgramSessionQuestion;
use App\Models\User;
use App\Services\AdminExerciseStudioService;
use App\Services\ProgramCourseSyncService;
use App\Support\Questions\QuestionParser;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExerciseCreationFlowTest extends TestCase
{
    use DatabaseTransactions;

    /** @var list<string> */
    private array $tempPublicFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempPublicFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        $this->tempPublicFiles = [];
        parent::tearDown();
    }

    /**
     * @return array{User, User, StudyProgram, StudyProgramSession, StudyProgramAssessment, StudyProgramKnowledgeReview, Course}
     */
    private function createFixture(): array
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create(['role' => 'student']);

        $program = StudyProgram::query()->create([
            'title' => 'Chương trình test tạo bài tập',
            'description' => 'Fixture',
            'teacher_id' => $admin->id,
            'status' => 'active',
        ]);
        $level = StudyProgramLevel::query()->create([
            'program_id' => $program->id,
            'title' => 'Sơ cấp 1',
            'sort_order' => 1,
        ]);
        $session = StudyProgramSession::query()->create([
            'program_id' => $program->id,
            'level_id' => $level->id,
            'title' => 'Buổi 1 Test',
            'sort_order' => 1,
        ]);
        $assessment = StudyProgramAssessment::query()->create([
            'program_id' => $program->id,
            'title' => 'Bài thi Test 1',
            'assessment_kind' => StudyProgramAssessment::KIND_EXAM,
            'exam_type' => 'midterm',
            'duration_minutes' => 60,
            'pass_score' => 50,
            'max_attempts' => 1,
            'sections_json' => json_encode([
                ['id' => 'sec_1', 'title' => 'Phần 1 · Nghe'],
                ['id' => 'sec_2', 'title' => 'Phần 2 · Đọc'],
            ], JSON_UNESCAPED_UNICODE),
            'sort_order' => 1,
        ]);
        $review = StudyProgramKnowledgeReview::query()->create([
            'program_id' => $program->id,
            'title' => 'Ôn tập Test 1',
            'duration_minutes' => 30,
            'sort_order' => 1,
        ]);
        $course = Course::query()->create([
            'title' => 'Lớp Test Tạo Bài Tập',
            'program_id' => $program->id,
            'teacher_id' => $admin->id,
            'status' => 'active',
        ]);

        return [$admin, $student, $program, $session, $assessment, $review, $course];
    }

    private function createSampleAudioFile(): string
    {
        $dir = public_path('uploads/question-bank/audio');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $fileName = 'phpunit-sample-' . bin2hex(random_bytes(4)) . '.mp3';
        $abs = $dir . DIRECTORY_SEPARATOR . $fileName;
        file_put_contents($abs, "ID3\x03\x00\x00\x00\x00\x00\x00" . str_repeat("\xFF\xFB\x90\x00", 16));
        $this->tempPublicFiles[] = $abs;

        return 'uploads/question-bank/audio/' . $fileName;
    }

    /**
     * @return array<string, array{points: float, data: array<string, mixed>}>
     */
    private function allThirteenPayloads(string $sampleAudio): array
    {
        return [
            '01' => [
                'points' => 5,
                'data' => [
                    'prompt' => 'Chọn đáp án đúng.',
                    'content' => '안녕하세요 nghĩa là gì?',
                    'options' => ['Xin chào', 'Tạm biệt', 'Cảm ơn', 'Xin lỗi'],
                    'correct_index' => 0,
                    'explanation' => 'Lời chào lịch sự.',
                ],
            ],
            '02' => [
                'points' => 5,
                'data' => [
                    'prompt' => 'Chọn tất cả nguyên âm.',
                    'content' => 'Đâu là nguyên âm?',
                    'options' => ['ㅏ', 'ㄱ', 'ㅓ', 'ㄴ'],
                    'correct_indices' => [0, 2],
                    'explanation' => 'ㅏ và ㅓ là nguyên âm.',
                ],
            ],
            '03' => [
                'points' => 6,
                'data' => [
                    'prompt' => 'Điền tiểu từ.',
                    'content' => '저는 학교[에] 가요. 친구[와] 같이 가요.',
                    'blanks' => [
                        ['answer' => '에', 'alternative' => ''],
                        ['answer' => '와', 'alternative' => '하고'],
                    ],
                ],
            ],
            '04' => [
                'points' => 6,
                'data' => [
                    'prompt' => 'Dịch từ sang tiếng Hàn.',
                    'words' => [
                        ['source' => 'Gia đình', 'answer' => '가족'],
                        ['source' => 'Trường học', 'answer' => '학교'],
                    ],
                ],
            ],
            '05' => [
                'points' => 5,
                'data' => [
                    'prompt' => 'Sắp xếp câu.',
                    'content' => 'Tôi đi học.',
                    'sentence' => '저는, 학교에, 가요',
                    'separator' => 'comma',
                ],
            ],
            '06' => [
                'points' => 5,
                'data' => [
                    'prompt' => 'Nối từ.',
                    'pairs' => [
                        ['left' => '아버지', 'right' => 'Bố'],
                        ['left' => '어머니', 'right' => 'Mẹ'],
                    ],
                ],
            ],
            '07' => [
                'points' => 5,
                'data' => [
                    'prompt' => 'Nối ảnh.',
                    'pairs' => [
                        ['image' => 'uploads/question-bank/images/a.png', 'right' => '사과'],
                        ['image' => 'uploads/question-bank/images/b.png', 'right' => '바나나'],
                    ],
                ],
            ],
            '08' => [
                'points' => 6,
                'data' => [
                    'prompt' => 'Phân loại từ.',
                    'groups' => [
                        ['label' => 'Gia đình', 'words' => ['아버지', '어머니']],
                        ['label' => 'Trái cây', 'words' => ['사과', '포도']],
                    ],
                ],
            ],
            '09' => [
                'points' => 5,
                'data' => [
                    'prompt' => 'Lật thẻ.',
                    'pairs' => [
                        ['word' => '사과', 'image' => 'uploads/question-bank/images/a.png'],
                        ['word' => '바나나', 'image' => 'uploads/question-bank/images/b.png'],
                    ],
                ],
            ],
            '10' => [
                'points' => 10,
                'data' => [
                    'prompt' => 'Giới thiệu bản thân.',
                    'content' => '자기를 소개해 주세요.',
                    'reference' => '안녕하세요. 저는 민수예요.',
                ],
            ],
            '11' => [
                'points' => 10,
                'data' => [
                    'prompt' => 'Dịch các câu sau.',
                    'grammar_note' => 'Dùng đuôi -아/어요',
                    'sentences' => [
                        ['prompt' => 'Tôi ăn cơm.', 'reference' => '저는 밥을 먹어요.', 'points' => 5],
                        ['prompt' => 'Tôi uống nước.', 'reference' => '저는 물을 마셔요.', 'points' => 5],
                    ],
                ],
            ],
            '12' => [
                'points' => 10,
                'data' => [
                    'prompt' => 'Đọc đoạn văn.',
                    'reading_text' => '우리 가족은 네 명이에요.',
                    'require_recording' => true,
                    'max_duration_seconds' => 90,
                    'recording_points' => 2,
                    'sub_questions' => [
                        [
                            'figma_code' => '01',
                            'points' => 4,
                            'sub_data' => [
                                'prompt' => 'Chọn đáp án.',
                                'content' => 'Có mấy người?',
                                'options' => ['3', '4', '5', '6'],
                                'correct_index' => 1,
                            ],
                        ],
                        [
                            'figma_code' => '02',
                            'points' => 4,
                            'sub_data' => [
                                'prompt' => 'Chọn nhiều đáp án.',
                                'content' => 'Thành viên?',
                                'options' => ['Bố', 'Mẹ', 'Bạn', 'Chú'],
                                'correct_indices' => [0, 1],
                            ],
                        ],
                    ],
                ],
            ],
            '13' => [
                'points' => 10,
                'data' => [
                    'prompt' => 'Nghe hội thoại.',
                    'audio' => $sampleAudio,
                    'audio_name' => 'sample.mp3',
                    'max_plays' => 2,
                    'sub_questions' => [
                        [
                            'figma_code' => '02',
                            'points' => 5,
                            'sub_data' => [
                                'prompt' => 'Chọn tất cả đáp án đúng.',
                                'content' => 'Những thứ nghe thấy?',
                                'options' => ['Táo', 'Chuối', 'Cam', 'Nho'],
                                'correct_indices' => [0, 2],
                            ],
                        ],
                        [
                            'figma_code' => '03',
                            'points' => 5,
                            'sub_data' => [
                                'prompt' => 'Điền chỗ trống.',
                                'content' => '저는 [학교]에 가요.',
                                'blanks' => [['answer' => '학교', 'alternative' => '']],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    public function test_invalid_target_in_session_flow_redirects_cleanly_without_type_error(): void
    {
        [$admin, , $program] = $this->createFixture();

        $response = $this->actingAs($admin)
            ->get("/nhap-bai-tap?program={$program->id}&mode=session&flow=1&target=999999&group=pre");

        $response->assertRedirect(route('admin.programs.index'));
    }

    public function test_all_13_figma_types_create_roundtrip_and_render_on_student_views_including_type10_and_type11(): void
    {
        [$admin, , , , $assessment] = $this->createFixture();
        $audio = $this->createSampleAudioFile();
        $payloads = $this->allThirteenPayloads($audio);

        foreach ($payloads as $rawCode => $spec) {
            $code = str_pad((string) $rawCode, 2, '0', STR_PAD_LEFT);

            $createResp = $this->actingAs($admin)
                ->postJson("/nhap-bai-tap/cau-hoi/assessment/{$assessment->id}/luu", [
                    'group' => 'post_practice',
                    'section_key' => 'sec_1',
                    'figma_code' => $code,
                    'points' => $spec['points'],
                    'data' => $spec['data'],
                ]);

            $createResp->assertOk()->assertJsonPath('ok', true);
            $qid = (int) $createResp->json('question.id');
            $this->assertGreaterThan(0, $qid);

            $showResp = $this->actingAs($admin)
                ->getJson("/nhap-bai-tap/cau-hoi/assessment/{$assessment->id}/{$qid}");
            $showResp->assertOk()->assertJsonPath('question.figma_code', $code);
            $dto = $showResp->json('question');

            // P2-3: Type 05 separator preserved on round-trip
            if ($code === '05') {
                $this->assertSame('comma', $dto['data']['separator']);
                $this->assertSame('저는, 학교에, 가요', $dto['data']['sentence']);
            }

            // P1-8: Type 11 question_text does NOT duplicate numbered sentences
            if ($code === '11') {
                $rowModel = StudyProgramAssessmentQuestion::query()->find($qid);
                $this->assertSame('Dịch các câu sau.', (string) $rowModel?->question_text);
            }

            // Round-trip re-save with loaded DTO must pass
            $reSaveResp = $this->actingAs($admin)
                ->postJson("/nhap-bai-tap/cau-hoi/assessment/{$assessment->id}/luu", [
                    'question_id' => $qid,
                    'group' => 'post_practice',
                    'section_key' => 'sec_1',
                    'figma_code' => $dto['figma_code'],
                    'points' => $dto['points'],
                    'data' => $dto['data'],
                ]);
            $reSaveResp->assertOk()->assertJsonPath('ok', true);

            // P0-1: Rendering EVERY created type (especially Type 10 with figma_question JSON) on form & result views must never crash
            $rowArr = StudyProgramAssessmentQuestion::query()->find($qid)?->toArray() ?? [];
            $formHtml = view('courses._session_quiz_question_form_list', [
                'quizQuestions' => [$rowArr],
                'showPoints' => true,
                'savedAnswers' => [],
            ])->render();
            $resultHtml = view('courses._session_quiz_question_result_list', [
                'quizQuestions' => [$rowArr],
                'answersByQuestionId' => [],
                'showPoints' => true,
                'teacherReviewMode' => false,
            ])->render();

            $this->assertNotEmpty($formHtml);
            $this->assertNotEmpty($resultHtml);
        }
    }

    public function test_composite_subquestions_in_type12_and_type13_preserve_all_content_and_listening_multi_select(): void
    {
        [$admin, , , , $assessment] = $this->createFixture();
        $audio = $this->createSampleAudioFile();
        $payloads = $this->allThirteenPayloads($audio);
        $parser = app(QuestionParser::class);

        $subList = [];
        foreach (['01', '02', '03', '04', '05', '06', '07', '08', '09', '10', '11'] as $subCode) {
            $subList[] = [
                'figma_code' => $subCode,
                'points' => 2,
                'sub_data' => $payloads[$subCode]['data'],
            ];
        }

        foreach (['12', '13'] as $parentCode) {
            $parentData = $parentCode === '12'
                ? [
                    'prompt' => 'Đọc hiểu 11 dạng con.',
                    'reading_text' => 'Đoạn văn tiếng Hàn.',
                    'require_recording' => false,
                    'sub_questions' => $subList,
                ]
                : [
                    'prompt' => 'Nghe 11 dạng con.',
                    'audio' => $audio,
                    'audio_name' => 'sample.mp3',
                    'max_plays' => 0,
                    'sub_questions' => $subList,
                ];

            $resp = $this->actingAs($admin)
                ->postJson("/nhap-bai-tap/cau-hoi/assessment/{$assessment->id}/luu", [
                    'group' => 'post_practice',
                    'section_key' => 'sec_2',
                    'figma_code' => $parentCode,
                    'points' => 22,
                    'data' => $parentData,
                ]);
            $resp->assertOk()->assertJsonPath('ok', true);
            $qid = (int) $resp->json('question.id');
            $row = StudyProgramAssessmentQuestion::query()->find($qid)?->toArray() ?? [];

            $formHtml = view('courses._session_quiz_question_form_list', [
                'quizQuestions' => [$row],
                'showPoints' => true,
                'savedAnswers' => [],
            ])->render();
            $resultHtml = view('courses._session_quiz_question_result_list', [
                'quizQuestions' => [$row],
                'answersByQuestionId' => [],
                'showPoints' => true,
                'teacherReviewMode' => false,
            ])->render();

            // Listening sub 02 must render multi-select checkboxes (not radio!)
            if ($parentCode === '13') {
                $this->assertStringContainsString('data-listening-multi-select-choice', $formHtml);
                $this->assertStringContainsString('type="checkbox"', $formHtml);
                $this->assertStringContainsString('session-quiz-options--multi', $resultHtml);
            }

            // Sub types 04, 05, 08, 09, 11 must all show their content (not empty textarea!)
            $this->assertStringContainsString('Gia đình', $formHtml);
            $this->assertStringContainsString('학교에', $formHtml);
            $this->assertStringContainsString('Trái cây', $formHtml);
            $this->assertStringContainsString('사과', $formHtml);
            $this->assertStringContainsString('Tôi ăn cơm.', $formHtml);

            // Listening multi_select grading works end-to-end
            if ($parentCode === '13') {
                $bundle = $parser->decodeListeningBundle($row);
                $sub02 = $bundle['questions'][1];
                $this->assertSame('multi_select', $sub02['answer_mode']);
                $this->assertTrue($parser->gradeListeningQuestionSubmission($sub02, ['choice' => 'a,c']));
                $this->assertFalse($parser->gradeListeningQuestionSubmission($sub02, ['choice' => 'a']));
            }
        }
    }

    public function test_legacy_listening_tts_and_legacy_true_false_subquestions_survive_studio_roundtrip(): void
    {
        [$admin, , , , $assessment] = $this->createFixture();
        $parser = app(QuestionParser::class);

        // Seed a legacy TTS-only listening question with true_false and fill_blanks sub-items (no sub_data)
        $legacyQ = StudyProgramAssessmentQuestion::query()->create([
            'assessment_id' => $assessment->id,
            'section_key' => 'sec_1',
            'question_text' => 'Nghe đoạn đọc TTS.',
            'question_type' => 'listening',
            'options_json' => json_encode([
                'listening' => [
                    'text' => '안녕하세요. 저는 학생이에요.',
                    'audio' => '',
                    'lang' => 'ko-KR',
                    'questions' => [
                        [
                            'answer_mode' => 'true_false',
                            'choice_question' => 'Đánh giá đúng sai',
                            'true_false_items' => [
                                ['statement' => 'Người nói là học sinh.', 'answer' => true],
                            ],
                            'points' => 5,
                        ],
                        [
                            'answer_mode' => 'fill_blanks',
                            'choice_question' => 'Điền từ nghe được',
                            'fill_blanks' => [
                                'template' => '저는 ___이에요.',
                                'answers' => ['학생'],
                                'alternatives' => [''],
                            ],
                            'points' => 5,
                        ],
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE),
            'points' => 10,
            'sort_order' => 1,
        ]);

        $showResp = $this->actingAs($admin)->getJson("/nhap-bai-tap/cau-hoi/assessment/{$assessment->id}/{$legacyQ->id}");
        $showResp->assertOk();
        $dto = $showResp->json('question');

        $this->assertSame('안녕하세요. 저는 학생이에요.', $dto['data']['tts_text']);
        $this->assertSame('03', $dto['data']['sub_questions'][1]['figma_code']);

        // Re-save through Studio -> must succeed without MP3 and preserve TTS + true_false + fill_blanks!
        $saveResp = $this->actingAs($admin)
            ->postJson("/nhap-bai-tap/cau-hoi/assessment/{$assessment->id}/luu", [
                'question_id' => $legacyQ->id,
                'group' => 'post_practice',
                'section_key' => 'sec_1',
                'figma_code' => '13',
                'points' => 10,
                'data' => $dto['data'],
            ]);
        $saveResp->assertOk()->assertJsonPath('ok', true);

        $bundle = $parser->decodeListeningBundle($legacyQ->fresh()->toArray());
        $this->assertSame('안녕하세요. 저는 학생이에요.', $bundle['text']);
        $this->assertSame('true_false', $bundle['questions'][0]['answer_mode']);
        $this->assertCount(1, $bundle['questions'][0]['true_false_items']);
        $this->assertSame('fill_blanks', $bundle['questions'][1]['answer_mode']);
        $this->assertSame(['학생'], $bundle['questions'][1]['fill_blanks']['answers']);
    }

    public function test_session_quiz_group_persists_correct_answer_and_roundtrips_cleanly(): void
    {
        [$admin, , , $session] = $this->createFixture();

        $create = $this->actingAs($admin)
            ->postJson("/nhap-bai-tap/cau-hoi/session/{$session->id}/luu", [
                'group' => 'quiz',
                'figma_code' => '01',
                'data' => [
                    'prompt' => 'Chọn đáp án đúng.',
                    'content' => 'Trắc nghiệm trong buổi?',
                    'options' => ['A', 'B', 'C', 'D'],
                    'correct_index' => 2,
                ],
            ]);
        $create->assertOk()->assertJsonPath('ok', true);
        $qid = (int) $create->json('question.id');

        $row = StudyProgramSessionQuestion::query()->find($qid);
        $this->assertSame('c', $row?->correct_answer);

        $show = $this->actingAs($admin)->getJson("/nhap-bai-tap/cau-hoi/session/{$session->id}/{$qid}");
        $show->assertOk()->assertJsonPath('question.data.correct_index', 2);

        $resave = $this->actingAs($admin)
            ->postJson("/nhap-bai-tap/cau-hoi/session/{$session->id}/luu", [
                'question_id' => $qid,
                'group' => 'quiz',
                'figma_code' => '01',
                'data' => $show->json('question.data'),
            ]);
        $resave->assertOk()->assertJsonPath('ok', true);
    }

    public function test_sync_session_and_assessment_never_corrupt_answered_student_questions(): void
    {
        [$admin, $student, $program, $session, $assessment, , $course] = $this->createFixture();
        $sync = app(ProgramCourseSyncService::class);

        // 1. Session sync safety (P0-2)
        StudyProgramSessionQuestion::query()->create([
            'session_id' => $session->id,
            'question_group' => 'post_practice',
            'question_text' => 'POST_Q1',
            'question_type' => 'choice',
            'options_json' => json_encode(['A', 'B']),
            'correct_answer' => 'a',
            'sort_order' => 0,
        ]);
        StudyProgramSessionQuestion::query()->create([
            'session_id' => $session->id,
            'question_group' => 'pre',
            'question_text' => 'PRE_Q1_ANSWERED',
            'question_type' => 'choice',
            'options_json' => json_encode(['Yes', 'No']),
            'correct_answer' => 'a',
            'sort_order' => 0,
        ]);
        $sync->syncProgramToCourse($program->id);

        $cs = CourseSession::query()->where('course_id', $course->id)->where('program_session_id', $session->id)->firstOrFail();
        $answeredPreQ = CourseSessionQuestion::query()
            ->where('course_session_id', $cs->id)
            ->where('question_text', 'PRE_Q1_ANSWERED')
            ->firstOrFail();

        DB::table('course_session_quiz_answers')->insert([
            'course_session_id' => $cs->id,
            'question_id' => $answeredPreQ->id,
            'user_id' => $student->id,
            'selected_answer' => 'a',
            'is_correct' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Add another post_practice question (alphabetically before 'pre')
        $this->actingAs($admin)
            ->postJson("/nhap-bai-tap/cau-hoi/session/{$session->id}/luu", [
                'group' => 'post_practice',
                'figma_code' => '01',
                'data' => [
                    'prompt' => 'Chọn.',
                    'content' => 'POST_Q2_NEW',
                    'options' => ['X', 'Y'],
                    'correct_index' => 1,
                ],
            ])
            ->assertOk();

        $answeredPreQ->refresh();
        $this->assertSame('pre', $answeredPreQ->question_group);
        $this->assertSame('PRE_Q1_ANSWERED', $answeredPreQ->question_text);

        // 2. Assessment sync safety when reordering two choice questions (P0-3)
        $aq1 = StudyProgramAssessmentQuestion::query()->create([
            'assessment_id' => $assessment->id,
            'section_key' => 'sec_1',
            'question_text' => 'CHOICE_ONE',
            'question_type' => 'choice',
            'options_json' => json_encode(['A1', 'B1']),
            'correct_answer' => 'a',
            'points' => 5,
            'sort_order' => 0,
        ]);
        $aq2 = StudyProgramAssessmentQuestion::query()->create([
            'assessment_id' => $assessment->id,
            'section_key' => 'sec_1',
            'question_text' => 'CHOICE_TWO_ANSWERED',
            'question_type' => 'choice',
            'options_json' => json_encode(['A2', 'B2']),
            'correct_answer' => 'b',
            'points' => 5,
            'sort_order' => 1,
        ]);
        $sync->syncAssessment($assessment);
        $ca = CourseAssessment::query()->where('course_id', $course->id)->where('program_assessment_id', $assessment->id)->firstOrFail();
        $caQ2 = CourseAssessmentQuestion::query()
            ->where('course_assessment_id', $ca->id)
            ->where('question_text', 'CHOICE_TWO_ANSWERED')
            ->firstOrFail();

        CourseAssessmentSubmission::query()->create([
            'course_assessment_id' => $ca->id,
            'user_id' => $student->id,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
        DB::table('course_assessment_answers')->insert([
            'course_assessment_id' => $ca->id,
            'question_id' => $caQ2->id,
            'user_id' => $student->id,
            'selected_answer' => 'b',
            'is_correct' => 1,
            'points_earned' => 5,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Swap sort_order directly and run syncAssessmentQuestions
        $aq2->update(['sort_order' => 0]);
        $aq1->update(['sort_order' => 1]);
        $sync->syncAssessmentQuestions($assessment->id, $ca->id);

        $caQ2->refresh();
        $this->assertSame('CHOICE_TWO_ANSWERED', $caQ2->question_text);
        $this->assertSame('b', $caQ2->correct_answer);
        $this->assertSame(0, (int) $caQ2->sort_order);
    }

    public function test_taken_exam_allows_question_editing_and_deleting_exam_preserves_submitted_course_assessments(): void
    {
        [$admin, $student, $program, , $assessment, , $course] = $this->createFixture();
        $existingQ = StudyProgramAssessmentQuestion::query()->create([
            'assessment_id' => $assessment->id,
            'section_key' => 'sec_1',
            'question_text' => 'Câu gốc trước khi sửa',
            'question_type' => 'choice',
            'options_json' => json_encode(['A', 'B']),
            'correct_answer' => 'a',
            'points' => 5,
            'sort_order' => 0,
        ]);
        app(ProgramCourseSyncService::class)->syncAssessment($assessment);

        $ca = CourseAssessment::query()
            ->where('course_id', $course->id)
            ->where('program_assessment_id', $assessment->id)
            ->firstOrFail();
        $caQ = CourseAssessmentQuestion::query()->where('course_assessment_id', $ca->id)->firstOrFail();

        CourseAssessmentSubmission::query()->create([
            'course_assessment_id' => $ca->id,
            'user_id' => $student->id,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
        DB::table('course_assessment_answers')->insert([
            'course_assessment_id' => $ca->id,
            'question_id' => $caQ->id,
            'user_id' => $student->id,
            'selected_answer' => 'a',
            'is_correct' => 1,
            'points_earned' => 5,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Admin MUST still be able to edit existing question, add new question, and add section even after exam is taken
        $this->actingAs($admin)
            ->postJson("/nhap-bai-tap/cau-hoi/assessment/{$assessment->id}/luu", [
                'question_id' => $existingQ->id,
                'group' => 'post_practice',
                'section_key' => 'sec_1',
                'figma_code' => '01',
                'points' => 5,
                'data' => [
                    'prompt' => 'Đã sửa đề bài',
                    'content' => 'Câu đã chỉnh sửa sau khi thi',
                    'options' => ['A', 'B'],
                    'correct_index' => 0,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        // Editing an existing answered question updates in place without duplicating rows
        $this->assertSame(1, CourseAssessmentQuestion::query()->where('course_assessment_id', $ca->id)->count());

        $this->actingAs($admin)
            ->postJson("/chuong-trinh-hoc/{$program->id}/bai-thi/{$assessment->id}/them-phan", ['title' => 'Phần 3'])
            ->assertOk()
            ->assertJsonPath('ok', true);

        // Editor page opens unlocked (data-archived="0") for taken non-archived exam
        $this->actingAs($admin)
            ->get("/chuong-trinh-hoc/{$program->id}/bai-kiem-tra/{$assessment->id}")
            ->assertOk()
            ->assertSee('data-archived="0"', false);

        // Deleting program exam must NOT cascade-delete the submitted CourseAssessment!
        $this->actingAs($admin)
            ->postJson("/chuong-trinh-hoc/{$program->id}/bai-thi/{$assessment->id}/xoa-nhanh")
            ->assertOk()
            ->assertJsonPath('ok', true);

        $caFresh = CourseAssessment::query()->find($ca->id);
        $this->assertNotNull($caFresh);
        $this->assertNull($caFresh->program_assessment_id);
        $this->assertSame(1, CourseAssessmentSubmission::query()->where('course_assessment_id', $ca->id)->count());
    }

    public function test_exam_draft_creation_without_courses_saves_custom_rules_and_word_translate_manual_grading_works(): void
    {
        [$admin, $student, $program, , , , $course] = $this->createFixture();
        $teacher = User::query()->create([
            'username' => 'gv_wt_' . uniqid(),
            'email' => 'gv_wt_' . uniqid() . '@example.test',
            'password' => bcrypt('secret123'),
            'full_name' => 'GV Dịch Từ',
            'role' => 'teacher',
            'status' => 'active',
        ]);
        $course->update(['teacher_id' => $teacher->id]);
        DB::table('course_members')->insert([
            'course_id' => $course->id,
            'user_id' => $student->id,
            'status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 1. Admin creates a draft exam WITHOUT attaching any class yet + custom rules
        $createResp = $this->actingAs($admin)
            ->post("/chuong-trinh-hoc/{$program->id}/bai-thi/tao", [
                'title' => 'Bài thi nháp không cần gắn lớp trước',
                'duration_minutes' => 90,
                'preparation_notes' => "• Chuẩn bị tai nghe\n• Không dùng từ điển",
                'important_notes' => 'Thoát toàn màn hình 10 giây tự nộp.',
            ]);
        $createResp->assertRedirect();

        $draftExam = StudyProgramAssessment::query()
            ->where('program_id', $program->id)
            ->where('title', 'Bài thi nháp không cần gắn lớp trước')
            ->firstOrFail();
        $this->assertSame("• Chuẩn bị tai nghe\n• Không dùng từ điển", $draftExam->preparation_notes);
        $this->assertSame('Thoát toàn màn hình 10 giây tự nộp.', $draftExam->important_notes);
        $this->assertNull($draftExam->description);

        // 2. Admin can update exam details with 24H times & custom rules
        $this->actingAs($admin)
            ->postJson("/chuong-trinh-hoc/{$program->id}/bai-kiem-tra/{$draftExam->id}/thong-tin", [
                'title' => 'Bài thi đã cập nhật quy định',
                'duration_minutes' => 90,
                'preparation_notes' => "• Quy định mới 1\n• Quy định mới 2",
                'important_notes' => 'Lưu ý mới 24h',
                'schedules' => [[
                    'course_id' => $course->id,
                    'open_date' => '2026-12-28',
                    'open_time' => '14:30',
                    'close_date' => '2026-12-28',
                    'close_time' => '23:59',
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $draftExam->refresh();
        $this->assertSame("• Quy định mới 1\n• Quy định mới 2", $draftExam->preparation_notes);
        $this->assertSame('Lưu ý mới 24h', $draftExam->important_notes);

        // 3. Add a 3-word word_translate question (6 points -> 2 pts/word) and sync to course
        $this->actingAs($admin)
            ->postJson("/nhap-bai-tap/cau-hoi/assessment/{$draftExam->id}/luu", [
                'group' => 'post_practice',
                'section_key' => 'sec_1',
                'figma_code' => '04',
                'points' => 6,
                'data' => [
                    'prompt' => 'Dịch các từ sau sang tiếng Việt',
                    'words' => [
                        ['source' => '등산하다', 'answer' => 'Leo núi'],
                        ['source' => '여름방학', 'answer' => 'Kỳ nghỉ hè'],
                        ['source' => '졸업하다', 'answer' => 'Tốt nghiệp'],
                    ],
                ],
            ])
            ->assertOk();

        $ca = CourseAssessment::query()
            ->where('course_id', $course->id)
            ->where('program_assessment_id', $draftExam->id)
            ->firstOrFail();
        $caQ = CourseAssessmentQuestion::query()->where('course_assessment_id', $ca->id)->firstOrFail();

        // 3b. Student waiting room shows custom admin rules cleanly without duplicated guide details
        $ca->slots()->delete();
        $ca->slots()->create([
            'slot_date' => now()->format('Y-m-d'),
            'start_time' => '00:00:00',
            'end_time' => '23:59:00',
            'sort_order' => 1,
        ]);
        $ca->unsetRelation('slots');
        $ca->syncScheduleFromSlots();
        $this->actingAs($student)
            ->get(route('student.assessment.show', $ca->id))
            ->assertOk()
            ->assertSee('Quy định mới 1')
            ->assertSee('Lưu ý mới 24h')
            ->assertDontSee('Hướng dẫn thêm từ giáo viên');

        // Student submits exam -> word_translate must stay pending teacher manual grading
        $submissionService = app(\App\Services\AssessmentSubmissionService::class);
        $stored = $submissionService->storedAnswerFields(
            $caQ->toArray(),
            json_encode(['translations' => ['Leo núi', 'Mùa xuân', 'Tốt nghiệp']], JSON_UNESCAPED_UNICODE)
        );
        $this->assertNull($stored['points_earned']);
        DB::table('course_assessment_answers')->insert([
            'course_assessment_id' => $ca->id,
            'question_id' => $caQ->id,
            'user_id' => $student->id,
            'selected_answer' => $stored['selected_answer'],
            'is_correct' => 0,
            'points_earned' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        CourseAssessmentSubmission::query()->create([
            'course_assessment_id' => $ca->id,
            'user_id' => $student->id,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        // 4a. Teacher ticks only 1 of 3 words -> saves draft (complete=false), live score = 2.0, pending_manual = 1
        $this->actingAs($teacher)
            ->postJson('/bai-kiem-tra/cham-diem', [
                'course_id' => $course->id,
                'assessment_id' => $ca->id,
                'user_id' => $student->id,
                'question_id' => $caQ->id,
                'grade_mode' => 'word_translate',
                'item_grades' => [
                    0 => ['is_correct' => '1'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('complete', false)
            ->assertJsonPath('question_earned', 2)
            ->assertJsonPath('pending_manual', 1);

        // 4b. Teacher ticks all 3 words (2 right, 1 wrong) -> complete=true, score = 4.0, pending_manual = 0
        $this->actingAs($teacher)
            ->postJson('/bai-kiem-tra/cham-diem', [
                'course_id' => $course->id,
                'assessment_id' => $ca->id,
                'user_id' => $student->id,
                'question_id' => $caQ->id,
                'grade_mode' => 'word_translate',
                'item_grades' => [
                    0 => ['is_correct' => '1'],
                    1 => ['is_correct' => '0'],
                    2 => ['is_correct' => '1'],
                ],
                'teacher_comment' => 'Đúng 2/3 từ rất tốt',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('complete', true)
            ->assertJsonPath('question_earned', 4)
            ->assertJsonPath('points_earned', 4)
            ->assertJsonPath('pending_manual', 0);

        // 5. Teacher grading page shows word_translate under "Chấm tay" with interactive radios
        $this->actingAs($teacher)
            ->get("/giao-vien/cham-diem?khoa={$course->id}&muc=bai_thi&bai=ass-{$ca->id}-{$student->id}&sua=1")
            ->assertOk()
            ->assertSee('data-grade-kind="word_translate"', false)
            ->assertSee('data-wt-verdict="0"', false)
            ->assertSee('Chấm tay (1)', false);
    }

    public function test_cannot_delete_last_exam_section_and_three_exam_limit_is_enforced_everywhere(): void
    {
        [$admin, , $program, , , , $course] = $this->createFixture();

        // Single-section fresh test cannot delete its last section (P2-7)
        $singleSecTest = StudyProgramAssessment::query()->create([
            'program_id' => $program->id,
            'title' => 'Test 1 phần',
            'assessment_kind' => StudyProgramAssessment::KIND_TEST,
            'sections_json' => json_encode([['id' => 'only_sec', 'title' => 'Phần 1']]),
            'sort_order' => 2,
        ]);

        $this->actingAs($admin)
            ->postJson("/chuong-trinh-hoc/{$program->id}/bai-thi/{$singleSecTest->id}/phan", [
                'action' => 'delete',
                'section_id' => 'only_sec',
            ])
            ->assertStatus(422);

        // P1-4: Create 2 more exams (total = 3 including fixture exam) -> 4th must be blocked via workspace storeCourseExam
        for ($i = 2; $i <= 3; $i++) {
            $this->actingAs($admin)
                ->postJson('/nhap-bai-tap/bai-danh-gia/luu', [
                    'program_id' => $program->id,
                    'title' => "Bài thi {$i}",
                    'assessment_kind' => 'exam',
                    'exam_type' => 'midterm',
                    'duration_minutes' => 45,
                ])
                ->assertOk();
        }

        $resp4 = $this->actingAs($admin)
            ->post("/chuong-trinh-hoc/{$program->id}/bai-thi/tao", [
                'title' => 'Bài thi thứ 4 bị chặn',
                'duration_minutes' => 60,
                'schedules' => [[
                    'course_id' => $course->id,
                    'open_date' => '2026-12-30',
                    'open_time' => '08:00',
                    'close_date' => '2026-12-30',
                    'close_time' => '10:00',
                ]],
            ]);
        $resp4->assertSessionHasErrors('title');
        $this->assertSame(
            3,
            StudyProgramAssessment::query()
                ->where('program_id', $program->id)
                ->where('assessment_kind', StudyProgramAssessment::KIND_EXAM)
                ->count()
        );
    }

    public function test_audio_upload_rejects_disguised_php_and_accepts_valid_mp3(): void
    {
        [$admin, , , , $assessment] = $this->createFixture();

        // Disguised PHP payload named evil.mp3 must be rejected (P0-7)
        $fakeTmp = tempnam(sys_get_temp_dir(), 'fake_mp3_');
        file_put_contents($fakeTmp, '<?php echo "evil"; ?>');
        $fakeFile = new UploadedFile($fakeTmp, 'evil.mp3', 'audio/mpeg', null, true);

        $badResp = $this->actingAs($admin)
            ->post("/nhap-bai-tap/upload/assessment/{$assessment->id}/audio", ['audio' => $fakeFile], ['Accept' => 'application/json']);
        @unlink($fakeTmp);
        $badResp->assertStatus(422);

        // Valid MP3 binary header must be accepted
        $goodTmp = tempnam(sys_get_temp_dir(), 'good_mp3_');
        file_put_contents($goodTmp, "ID3\x03\x00\x00\x00\x00\x00\x00" . str_repeat("\xFF\xFB\x90\x00", 32));
        $goodFile = new UploadedFile($goodTmp, 'valid.mp3', 'audio/mpeg', null, true);

        $goodResp = $this->actingAs($admin)
            ->post("/nhap-bai-tap/upload/assessment/{$assessment->id}/audio", ['audio' => $goodFile], ['Accept' => 'application/json']);
        @unlink($goodTmp);
        $goodResp->assertOk()->assertJsonPath('ok', true);
        $uploadedPath = (string) $goodResp->json('path');
        if ($uploadedPath !== '') {
            $this->tempPublicFiles[] = public_path($uploadedPath);
        }
    }
}
