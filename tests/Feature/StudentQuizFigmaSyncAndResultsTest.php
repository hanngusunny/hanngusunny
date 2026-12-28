<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseAssessment;
use App\Models\CourseAssessmentAnswer;
use App\Models\CourseAssessmentQuestion;
use App\Models\CourseAssessmentSubmission;
use App\Models\CourseMember;
use App\Models\CourseSession;
use App\Models\CourseSessionQuestion;
use App\Models\StudyProgram;
use App\Models\StudyProgramLevel;
use App\Models\StudyProgramSession;
use App\Models\StudyProgramSessionQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentQuizFigmaSyncAndResultsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_admin_can_toggle_four_column_word_translate_and_student_renders_figma_table(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $student = User::factory()->create(['role' => 'student']);

        $program = StudyProgram::query()->create([
            'title' => 'Chương trình test Figma 479',
            'teacher_id' => $teacher->id,
            'status' => 'active',
        ]);
        $level = StudyProgramLevel::query()->create([
            'program_id' => $program->id,
            'title' => 'Sơ cấp 1',
            'sort_order' => 1,
        ]);
        $programSession = StudyProgramSession::query()->create([
            'program_id' => $program->id,
            'level_id' => $level->id,
            'title' => 'Buổi 1 · Từ vựng',
            'sort_order' => 1,
        ]);
        $course = Course::query()->create([
            'title' => 'Lớp test Figma 479',
            'teacher_id' => $teacher->id,
            'program_id' => $program->id,
            'status' => Course::STATUS_ACTIVE,
            'is_hidden' => false,
        ]);
        CourseMember::query()->create([
            'course_id' => $course->id,
            'user_id' => $student->id,
            'role_in_course' => 'student',
            'status' => 'active',
        ]);
        $courseSession = CourseSession::query()->create([
            'public_code' => substr('fg'.bin2hex(random_bytes(5)), 0, 12),
            'course_id' => $course->id,
            'program_session_id' => $programSession->id,
            'title' => $programSession->title,
            'sort_order' => 1,
            'status' => 'scheduled',
        ]);

        // Admin saves Type 04 (word_translate) with columns = 2 (4-column table)
        $this->actingAs($admin);
        $saveUrl = route('admin.exercises.questions.save', ['scope' => 'session', 'targetId' => $programSession->id]);
        $res4Col = $this->postJson($saveUrl, [
            'group' => 'pre',
            'figma_code' => '04',
            'data' => [
                'prompt' => 'Hoàn thành bảng từ vựng sau',
                'columns' => 2,
                'words' => [
                    ['source' => '국적', 'answer' => 'Quốc tịch'],
                    ['source' => '학생', 'answer' => 'học sinh'],
                    ['source' => '이름', 'answer' => 'Tên'],
                    ['source' => '은행원', 'answer' => 'nhân viên ngân hàng'],
                ],
            ],
        ])->assertOk()->assertJson(['ok' => true]);

        $this->assertSame(2, (int) $res4Col->json('question.data.columns'));
        $savedProgramQ = StudyProgramSessionQuestion::query()->findOrFail((int) $res4Col->json('question.id'));
        $decodedOpts = json_decode((string) $savedProgramQ->options_json, true);
        $this->assertSame(2, (int) ($decodedOpts['word_translate']['columns'] ?? 1));

        // Also save a 2-column Type 04 question (columns = 1)
        $res2Col = $this->postJson($saveUrl, [
            'group' => 'pre',
            'figma_code' => '04',
            'data' => [
                'prompt' => 'Dịch các từ sau (2 cột)',
                'columns' => 1,
                'words' => [
                    ['source' => '한국', 'answer' => 'Hàn Quốc'],
                    ['source' => '베트남', 'answer' => 'Việt Nam'],
                ],
            ],
        ])->assertOk()->assertJson(['ok' => true]);
        $this->assertSame(1, (int) $res2Col->json('question.data.columns'));

        // Save Word Link, Category Sort, Memory Match, Reading (phat_am), Listening to verify Figma markup
        $this->postJson($saveUrl, [
            'group' => 'pre',
            'figma_code' => '06',
            'data' => [
                'prompt' => 'Nối các từ đúng nghĩa',
                'pairs' => [
                    ['left' => '러시아', 'right' => 'Nga'],
                    ['left' => '교사', 'right' => 'Giáo viên'],
                ],
            ],
        ])->assertOk();

        $this->postJson($saveUrl, [
            'group' => 'pre',
            'figma_code' => '08',
            'data' => [
                'prompt' => 'Phân loại từ theo nhóm',
                'groups' => [
                    ['label' => '나라', 'words' => ['베트남', '프랑스']],
                    ['label' => '인사', 'words' => ['안녕하세요?', '안녕히 계세요']],
                ],
            ],
        ])->assertOk();

        $this->postJson($saveUrl, [
            'group' => 'pre',
            'figma_code' => '12',
            'data' => [
                'prompt' => 'Đọc và trả lời câu hỏi',
                'reading_text' => '안녕하세요! 저는 란이에요. 저는 학생이에요.',
                'require_recording' => false,
                'sub_questions' => [
                    [
                        'type' => 'choice',
                        'prompt' => '무엇입니까?',
                        'options' => ['학생', '선생님', '회사원'],
                        'correct_index' => 0,
                    ],
                ],
            ],
        ])->assertOk();

        $this->postJson($saveUrl, [
            'group' => 'pre',
            'figma_code' => '13',
            'data' => [
                'prompt' => 'Nghe và trả lời',
                'audio' => 'https://example.test/sample.mp3',
                'max_plays' => 2,
                'sub_questions' => [
                    [
                        'type' => 'choice',
                        'prompt' => 'Chọn địa điểm',
                        'options' => ['공원', '빵집', '가게', '병원'],
                        'correct_index' => 0,
                    ],
                ],
            ],
        ])->assertOk();

        // Add memory_match directly to course session
        CourseSessionQuestion::query()->create([
            'course_session_id' => $courseSession->id,
            'question_group' => 'pre',
            'question_type' => 'memory_match',
            'question_text' => 'Lật ảnh với từ phù hợp',
            'options_json' => json_encode([
                'memory_pairs' => [
                    ['image' => 'uploads/study-programs/pairs/a.png', 'label' => '학생'],
                    ['image' => 'uploads/study-programs/pairs/b.png', 'label' => '한국'],
                ],
            ], JSON_UNESCAPED_UNICODE),
            'correct_answer' => '',
            'sort_order' => 99,
        ]);

        // Student views session pre-quiz on dashboard
        $this->actingAs($student);
        $response = $this->followingRedirects()->get(route('dashboard', ['session' => $courseSession->public_code, 'tab' => 'pre']));
        $response->assertOk();

        $html = $response->getContent();
        // 4-column and 2-column word_translate tables
        $this->assertStringContainsString('session-word-translate-table is-four-cols', $html);
        $this->assertStringContainsString('<th>Từ</th>', $html);
        $this->assertStringContainsString('<th>Nghĩa</th>', $html);
        // No per-question "Đã lưu" badge
        $this->assertStringNotContainsString('data-question-autosave-badge', $html);
        $this->assertStringNotContainsString('session-quiz-autosave-badge', $html);
        // Word link: no legacy Bên trái / Bên phải column titles
        $this->assertStringNotContainsString('<span>Bên trái</span>', $html);
        $this->assertStringNotContainsString('<span>Bên phải</span>', $html);
        // Category sort: no legacy "Thẻ chưa phân loại", has Figma empty hint
        $this->assertStringNotContainsString('Thẻ chưa phân loại', $html);
        $this->assertStringContainsString('data-empty-text="Thả từ vào đây"', $html);
        // Memory match: has Figma live progress counter
        $this->assertStringContainsString('Đã ghép: 0/2 cặp', $html);
        // Reading & Listening: has Đoạn văn label, Figma {parentNo}a. headings, no red-circle badges
        $this->assertStringContainsString('Đoạn văn', $html);
        $this->assertStringContainsString('5a.', $html);
        $this->assertStringContainsString('6a.', $html);
        $this->assertStringNotContainsString('class="session-phat-am-student-item-no"', $html);
    }

    public function test_student_results_hides_homework_scores_and_shows_full_answer_content(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $student = User::factory()->create(['role' => 'student']);

        $course = Course::query()->create([
            'title' => 'Lớp test kết quả & xem lại đáp án',
            'teacher_id' => $teacher->id,
            'status' => Course::STATUS_ACTIVE,
            'is_hidden' => false,
        ]);
        CourseMember::query()->create([
            'course_id' => $course->id,
            'user_id' => $student->id,
            'role_in_course' => 'student',
            'status' => 'active',
        ]);
        $session = CourseSession::query()->create([
            'public_code' => substr('rs'.bin2hex(random_bytes(5)), 0, 12),
            'course_id' => $course->id,
            'title' => 'Buổi 3 · Ôn tập ngữ pháp',
            'sort_order' => 3,
            'status' => 'completed',
        ]);

        // 1. Homework (pre) question + student answer (wrong)
        $preQ = CourseSessionQuestion::query()->create([
            'course_session_id' => $session->id,
            'question_group' => 'pre',
            'question_type' => 'choice',
            'question_text' => '이것은 무엇입니까?',
            'options_json' => json_encode(['책상', '칠판', '의자', '가방'], JSON_UNESCAPED_UNICODE),
            'correct_answer' => 'c',
            'sort_order' => 1,
        ]);
        DB::table('course_session_quiz_answers')->insert([
            'course_session_id' => $session->id,
            'question_id' => $preQ->id,
            'user_id' => $student->id,
            'selected_answer' => 'a',
            'is_correct' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 2. Periodic Exam with diverse question types (choice, multi_select, word_translate, fill_blanks, word_link, category_sort, listening)
        $exam = CourseAssessment::query()->create([
            'course_id' => $course->id,
            'title' => 'Bài thi định kỳ số 1',
            'assessment_kind' => 'exam',
            'exam_type' => 'periodic_exam',
            'status' => 'active',
            'is_selected' => true,
            'duration_minutes' => 60,
        ]);

        $qChoice = CourseAssessmentQuestion::query()->create([
            'course_assessment_id' => $exam->id,
            'question_type' => 'choice',
            'question_text' => '나: [ ]입니다.',
            'options_json' => json_encode(['책상', '칠판', '의자', '가방'], JSON_UNESCAPED_UNICODE),
            'correct_answer' => 'c',
            'points' => 10,
            'sort_order' => 1,
        ]);
        $qMulti = CourseAssessmentQuestion::query()->create([
            'course_assessment_id' => $exam->id,
            'question_type' => 'multi_select',
            'question_text' => 'Chọn tất cả danh từ chỉ quốc gia',
            'options_json' => json_encode(['한국', '사과', '베트남', '물'], JSON_UNESCAPED_UNICODE),
            'correct_answer' => 'a,c',
            'points' => 10,
            'sort_order' => 2,
        ]);
        $qWt = CourseAssessmentQuestion::query()->create([
            'course_assessment_id' => $exam->id,
            'question_type' => 'word_translate',
            'question_text' => 'Dịch bảng từ',
            'options_json' => json_encode([
                'word_translate' => [
                    'columns' => 2,
                    'items' => [
                        ['source' => '등산하다', 'answer' => 'Leo núi'],
                        ['source' => '여름방학', 'answer' => 'Kỳ nghỉ hè'],
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE),
            'correct_answer' => '',
            'points' => 10,
            'sort_order' => 3,
        ]);
        $qFb = CourseAssessmentQuestion::query()->create([
            'course_assessment_id' => $exam->id,
            'question_type' => 'fill_blanks',
            'question_text' => 'Điền từ vào chỗ trống',
            'options_json' => json_encode([
                'fill_blanks' => [
                    'template' => '1월 3일___ 유학을 갑니다',
                    'answers' => ['에'],
                    'alternatives' => [''],
                ],
            ], JSON_UNESCAPED_UNICODE),
            'correct_answer' => '',
            'points' => 10,
            'sort_order' => 4,
        ]);
        $qWl = CourseAssessmentQuestion::query()->create([
            'course_assessment_id' => $exam->id,
            'question_type' => 'word_link',
            'question_text' => 'Nối từ đúng nghĩa',
            'options_json' => json_encode([
                'word_link_pairs' => [
                    ['a_type' => 'text', 'a_value' => '러시아', 'b_type' => 'text', 'b_value' => 'Nga'],
                    ['a_type' => 'text', 'a_value' => '일본', 'b_type' => 'text', 'b_value' => 'Nhật Bản'],
                ],
            ], JSON_UNESCAPED_UNICODE),
            'correct_answer' => '',
            'points' => 10,
            'sort_order' => 5,
        ]);
        $qCs = CourseAssessmentQuestion::query()->create([
            'course_assessment_id' => $exam->id,
            'question_type' => 'category_sort',
            'question_text' => 'Phân loại từ',
            'options_json' => json_encode([
                'category_sort' => [
                    'groups' => [
                        ['id' => '0', 'label' => '나라'],
                        ['id' => '1', 'label' => '인사'],
                    ],
                    'items' => [
                        ['id' => '0', 'text' => '베트남', 'group_id' => '0'],
                        ['id' => '1', 'text' => '안녕하세요?', 'group_id' => '1'],
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE),
            'correct_answer' => '',
            'points' => 10,
            'sort_order' => 6,
        ]);
        $qListen = CourseAssessmentQuestion::query()->create([
            'course_assessment_id' => $exam->id,
            'question_type' => 'listening',
            'question_text' => 'Nghe và trả lời',
            'options_json' => json_encode([
                'listening' => [
                    'audio' => 'https://example.test/audio.mp3',
                    'max_plays' => 2,
                    'questions' => [
                        [
                            'choice_question' => 'Chọn địa điểm',
                            'answer_mode' => 'choice',
                            'options' => ['공원', '빵집', '가게', '병원'],
                            'correct' => 'd',
                        ],
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE),
            'correct_answer' => '',
            'points' => 10,
            'sort_order' => 7,
        ]);

        CourseAssessmentSubmission::query()->create([
            'course_assessment_id' => $exam->id,
            'user_id' => $student->id,
            'status' => 'graded',
            'submitted_at' => now()->subHour(),
            'graded_at' => now(),
        ]);

        CourseAssessmentAnswer::query()->create([
            'course_assessment_id' => $exam->id,
            'question_id' => $qChoice->id,
            'user_id' => $student->id,
            'selected_answer' => 'a',
            'is_correct' => false,
            'points_earned' => 0,
        ]);
        CourseAssessmentAnswer::query()->create([
            'course_assessment_id' => $exam->id,
            'question_id' => $qMulti->id,
            'user_id' => $student->id,
            'selected_answer' => 'a,b',
            'is_correct' => false,
            'points_earned' => 0,
        ]);
        CourseAssessmentAnswer::query()->create([
            'course_assessment_id' => $exam->id,
            'question_id' => $qWt->id,
            'user_id' => $student->id,
            'selected_answer' => json_encode(['translations' => ['Leo núi', 'Mùa xuân']], JSON_UNESCAPED_UNICODE),
            'is_correct' => false,
            'points_earned' => 5,
            'teacher_graded_at' => now(),
        ]);
        CourseAssessmentAnswer::query()->create([
            'course_assessment_id' => $exam->id,
            'question_id' => $qFb->id,
            'user_id' => $student->id,
            'selected_answer' => json_encode(['blanks' => ['에서']], JSON_UNESCAPED_UNICODE),
            'is_correct' => false,
            'points_earned' => 0,
        ]);
        CourseAssessmentAnswer::query()->create([
            'course_assessment_id' => $exam->id,
            'question_id' => $qWl->id,
            'user_id' => $student->id,
            'selected_answer' => json_encode(['status' => 'completed', 'links' => [['a' => 0, 'b' => 1], ['a' => 1, 'b' => 0]]]),
            'is_correct' => false,
            'points_earned' => 0,
        ]);
        CourseAssessmentAnswer::query()->create([
            'course_assessment_id' => $exam->id,
            'question_id' => $qCs->id,
            'user_id' => $student->id,
            'selected_answer' => json_encode(['status' => 'completed', 'assignments' => [['item_id' => '0', 'group_id' => '1'], ['item_id' => '1', 'group_id' => '0']]]),
            'is_correct' => false,
            'points_earned' => 0,
        ]);
        CourseAssessmentAnswer::query()->create([
            'course_assessment_id' => $exam->id,
            'question_id' => $qListen->id,
            'user_id' => $student->id,
            'selected_answer' => json_encode(['answers' => [['choice' => 'a']]]),
            'is_correct' => false,
            'points_earned' => 0,
        ]);

        $this->actingAs($student);

        // A. Results list: homework (pre) hides "/ 100" score; exam keeps score
        $listRes = $this->get(route('student.evaluations', ['tab' => 'ket-qua']));
        $listRes->assertOk();
        $listHtml = $listRes->getContent();
        $this->assertStringContainsString('Buổi 3 · Ôn tập ngữ pháp', $listHtml);
        $this->assertStringContainsString('sn-res-row-score is-hidden-score', $listHtml);
        $this->assertStringNotContainsString('0 / 100', $listHtml);
        $this->assertStringContainsString('Bài thi định kỳ số 1', $listHtml);
        $this->assertStringContainsString('7 / 100', $listHtml);

        // B. Homework detail (pre): hides "/ 100" & per-question points; shows full choice option text!
        $preDetailRes = $this->get(route('student.evaluations', ['tab' => 'ket-qua', 'loai' => 'pre', 'id' => $session->id]));
        $preDetailRes->assertOk();
        $preDetailHtml = $preDetailRes->getContent();
        $this->assertStringContainsString('0 / 1 câu đúng', $preDetailHtml);
        $this->assertStringNotContainsString('/ 100', $preDetailHtml);
        $this->assertStringNotContainsString('class="sn-res-q-pts', $preDetailHtml);
        $this->assertStringContainsString('A. 책상', $preDetailHtml);
        $this->assertStringContainsString('C. 의자', $preDetailHtml);

        // C. Exam detail: keeps score + shows full readable answer text & structured tables for all types
        $examDetailRes = $this->get(route('student.evaluations', ['tab' => 'ket-qua', 'loai' => 'exam', 'id' => $exam->id]));
        $examDetailRes->assertOk();
        $examDetailHtml = $examDetailRes->getContent();
        $this->assertStringContainsString('5 / 70', $examDetailHtml);
        // Choice full text
        $this->assertStringContainsString('A. 책상', $examDetailHtml);
        $this->assertStringContainsString('C. 의자', $examDetailHtml);
        // Multi-select full text
        $this->assertStringContainsString('A. 한국 · B. 사과', $examDetailHtml);
        $this->assertStringContainsString('A. 한국 · C. 베트남', $examDetailHtml);
        // Word translate structured table
        $this->assertStringContainsString('sn-res-answer-table', $examDetailHtml);
        $this->assertStringContainsString('등산하다', $examDetailHtml);
        $this->assertStringContainsString('Leo núi', $examDetailHtml);
        $this->assertStringContainsString('Mùa xuân', $examDetailHtml);
        $this->assertStringContainsString('Kỳ nghỉ hè', $examDetailHtml);
        // Fill blanks structured table
        $this->assertStringContainsString('Ô 1', $examDetailHtml);
        $this->assertStringContainsString('에서', $examDetailHtml);
        // Word link structured table
        $this->assertStringContainsString('러시아', $examDetailHtml);
        $this->assertStringContainsString('Nhật Bản', $examDetailHtml);
        $this->assertStringContainsString('Nga', $examDetailHtml);
        // Category sort structured table
        $this->assertStringContainsString('나라', $examDetailHtml);
        $this->assertStringContainsString('안녕하세요?', $examDetailHtml);
        // Listening sub-question structured table with full option text
        $this->assertStringContainsString('7a. Chọn địa điểm', $examDetailHtml);
        $this->assertStringContainsString('A. 공원', $examDetailHtml);
        $this->assertStringContainsString('D. 병원', $examDetailHtml);
    }
}
