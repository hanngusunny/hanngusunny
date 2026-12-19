<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseAssessment;
use App\Models\CourseAssessmentAnswer;
use App\Models\CourseAssessmentQuestion;
use App\Models\CourseAssessmentSubmission;
use App\Models\StudyProgramAssessment;
use App\Models\User;
use App\Services\CourseMemberService;
use App\Services\ProgramCourseSyncService;
use App\Services\StudentResultsService;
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

    public function test_mixed_assessment_requires_teacher_grade_and_publication(): void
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
        $this->get(route('teacher.grading', [
            'khoa' => $course->id, 'bai' => 'ass-'.$assessment->id.'-'.$student->id, 'sua' => 1,
        ]))->assertOk()->assertSee('Chấm tay')->assertSee('Tự động')
            ->assertSee('data-grade-tab="auto"', false);
        $this->postJson(route('teacher.assessments.grade'), $base + [
            'question_id' => $questions[0]->id, 'points_earned' => 1,
        ])->assertUnprocessable()->assertJsonPath('ok', false);
        $this->post(route('teacher.assessments.publish'), $base)->assertRedirect()->assertSessionHas('error');
        $this->postJson(route('teacher.assessments.grade'), $base + [
            'question_id' => $questions[1]->id, 'points_earned' => 3, 'teacher_comment' => 'Tốt',
        ])->assertOk()->assertJsonPath('ok', true);
        $this->postJson(route('teacher.assessments.comment'), $base + [
            'general_comment' => 'Cần luyện thêm cách diễn đạt.',
        ])->assertOk()->assertJsonPath('ok', true);
        $this->assertSame('Cần luyện thêm cách diễn đạt.', CourseAssessmentSubmission::getForStudent($assessment->id, $student->id)?->general_comment);
        $this->assertTrue($results->detailForStudent($course->id, $student->id, 'exam', $assessment->id, $course)['is_pending']);
        $this->post(route('teacher.assessments.publish'), $base + [
            'general_comment' => 'Cần luyện thêm cách diễn đạt.',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('graded', CourseAssessmentSubmission::getForStudent($assessment->id, $student->id)?->status);
        $map = CourseAssessmentAnswer::mapForUser($assessment->id, $student->id);
        $this->assertEquals(3, $map[$questions[1]->id]['points_earned']);
        $published = $results->detailForStudent($course->id, $student->id, 'exam', $assessment->id, $course);
        $this->assertFalse($published['is_pending']);
        $this->assertSame('Cần luyện thêm cách diễn đạt.', $published['overall_note']);
        $this->assertSame('5 / 6', $published['score_display']);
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
