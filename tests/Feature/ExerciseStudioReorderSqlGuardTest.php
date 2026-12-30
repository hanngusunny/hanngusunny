<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseSession;
use App\Models\CourseSessionQuestion;
use App\Models\StudyProgram;
use App\Models\StudyProgramLevel;
use App\Models\StudyProgramSession;
use App\Models\StudyProgramSessionQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ExerciseStudioReorderSqlGuardTest extends TestCase
{
    use DatabaseTransactions;

    public function test_session_question_create_reorder_and_delete_apis_succeed_without_sql_error(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = User::factory()->create(['role' => 'teacher']);

        $program = StudyProgram::query()->create([
            'title' => 'Chương trình test reorder SQL',
            'teacher_id' => $teacher->id,
            'status' => 'active',
        ]);
        $level = StudyProgramLevel::query()->create([
            'program_id' => $program->id,
            'title' => 'test 11',
            'sort_order' => 1,
        ]);
        $programSession = StudyProgramSession::query()->create([
            'program_id' => $program->id,
            'level_id' => $level->id,
            'title' => 'HỌC',
            'sort_order' => 1,
        ]);
        $course = Course::query()->create([
            'title' => 'Lớp test reorder SQL',
            'teacher_id' => $teacher->id,
            'program_id' => $program->id,
            'status' => Course::STATUS_ACTIVE,
            'is_hidden' => false,
        ]);
        $courseSession = CourseSession::query()->create([
            'public_code' => substr('ro'.bin2hex(random_bytes(5)), 0, 12),
            'course_id' => $course->id,
            'program_session_id' => $programSession->id,
            'title' => 'HỌC',
            'sort_order' => 1,
            'status' => 'scheduled',
        ]);

        $this->actingAs($admin);
        $saveUrl = route('admin.exercises.questions.save', ['scope' => 'session', 'targetId' => $programSession->id]);
        $reorderUrl = route('admin.exercises.questions.reorder', ['scope' => 'session', 'targetId' => $programSession->id]);

        $q1 = $this->postJson($saveUrl, [
            'group' => 'pre',
            'figma_code' => '01',
            'data' => [
                'prompt' => 'hyhyh',
                'options' => ['Đáp án A', 'Đáp án B'],
                'correct_index' => 0,
            ],
        ])->assertOk()->assertJsonPath('ok', true)->json('question.id');

        $q2 = $this->postJson($saveUrl, [
            'group' => 'pre',
            'figma_code' => '12',
            'data' => [
                'prompt' => 'tgbtrbrtbt',
                'reading_text' => 'Đoạn văn 1',
                'require_recording' => false,
                'sub_questions' => [
                    ['type' => 'choice', 'prompt' => 'Sub 1', 'options' => ['A', 'B'], 'correct_index' => 0],
                ],
            ],
        ])->assertOk()->assertJsonPath('ok', true)->json('question.id');

        $q3 = $this->postJson($saveUrl, [
            'group' => 'pre',
            'figma_code' => '12',
            'data' => [
                'prompt' => 'rgdrthbt',
                'reading_text' => 'Đoạn văn 2',
                'require_recording' => false,
                'sub_questions' => [
                    ['type' => 'choice', 'prompt' => 'Sub 2', 'options' => ['A', 'B'], 'correct_index' => 1],
                ],
            ],
        ])->assertOk()->assertJsonPath('ok', true)->json('question.id');

        // Reorder: [q3, q1, q2]
        $this->postJson($reorderUrl, [
            'group' => 'pre',
            'order' => [$q3, $q1, $q2],
        ])->assertOk()->assertJsonPath('ok', true);

        $orderedProgramIds = StudyProgramSessionQuestion::query()
            ->where('session_id', $programSession->id)
            ->where('question_group', 'pre')
            ->orderBy('sort_order')
            ->pluck('id')
            ->map(fn ($v) => (int) $v)
            ->all();
        $this->assertSame([(int) $q3, (int) $q1, (int) $q2], $orderedProgramIds);

        $orderedCourseTexts = CourseSessionQuestion::query()
            ->where('course_session_id', $courseSession->id)
            ->where('question_group', 'pre')
            ->orderBy('sort_order')
            ->pluck('question_text')
            ->map(fn ($v) => trim(strip_tags((string) $v)))
            ->all();
        $this->assertSame(['rgdrthbt', 'hyhyh', 'tgbtrbrtbt'], $orderedCourseTexts);

        // Delete q2
        $deleteUrl = route('admin.exercises.questions.destroy', [
            'scope' => 'session',
            'targetId' => $programSession->id,
            'questionId' => $q2,
        ]);
        $this->postJson($deleteUrl)->assertOk()->assertJsonPath('ok', true);

        // Copy study program with session questions
        $copied = app(\App\Services\StudyProgramCopyService::class)->copy($program, $teacher->id);
        $this->assertNotSame($program->id, $copied->id);
        $copiedSessionIds = $copied->sessions()->pluck('id')->all();
        $this->assertCount(1, $copiedSessionIds);
        $this->assertSame(
            2,
            StudyProgramSessionQuestion::query()->where('session_id', $copiedSessionIds[0])->count()
        );
    }
}
