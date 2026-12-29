<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseAssessment;
use App\Models\CourseSession;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminCourseWorkspaceTest extends TestCase
{
    use DatabaseTransactions;

    private function makeCourse(): array
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $program = DB::table('study_programs')->insertGetId([
            'title' => 'Chương trình kiểm thử khóa',
            'teacher_id' => $teacher->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $course = Course::query()->create([
            'title' => 'Khóa học kiểm thử giao diện',
            'teacher_id' => $teacher->id,
            'program_id' => $program,
            'status' => 'active',
            'is_hidden' => false,
            'schedule_start_date' => '2030-01-07',
            'default_start_time' => '19:30',
            'default_end_time' => '21:30',
            'weekly_schedule_days' => '[1,3,5]',
        ]);

        return [$admin, $teacher, $program, $course];
    }

    public function test_admin_can_search_and_open_course_tabs(): void
    {
        [$admin, , $program, $course] = $this->makeCourse();
        $this->actingAs($admin);

        $this->get(route('admin.courses.index', ['q' => $course->title, 'program_id' => $program]))
            ->assertOk()->assertSee($course->title)->assertSee('ac-list-panel', false);
        $this->get(route('admin.courses.index', ['q' => 'khong-co-khoa-kiem-thu-xyz']))
            ->assertOk()->assertDontSee($course->title);
        foreach (['info', 'schedule', 'exams', 'members'] as $tab) {
            $this->get(route('admin.courses.show', ['id' => $course->id, 'tab' => $tab]))
                ->assertOk()->assertSee($course->title);
        }
    }

    public function test_course_form_validates_schedule_and_saves_changes(): void
    {
        [$admin, $teacher, $program, $course] = $this->makeCourse();
        $this->actingAs($admin);
        $data = [
            'title' => 'Khóa học đã cập nhật',
            'teacher_id' => $teacher->id,
            'program_id' => $program,
            'schedule_start_date' => '2030-01-07',
            'default_start_time' => '19:30',
            'default_end_time' => '21:30',
            'weekly_days' => [1, 3, 5],
        ];
        $invalid = array_merge($data, ['default_end_time' => '18:00', 'weekly_days' => []]);
        $this->postJson(route('admin.courses.update', $course->id), $invalid)
            ->assertUnprocessable()->assertJsonValidationErrors(['default_end_time', 'weekly_days']);
        $this->assertSame('Khóa học kiểm thử giao diện', $course->fresh()->title);
        $this->post(route('admin.courses.update', $course->id), $data)
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Khóa học đã cập nhật', $course->fresh()->title);

        $this->postJson(route('admin.courses.store'), $data)
            ->assertOk()->assertJsonPath('ok', true)->assertJsonStructure(['redirect_url']);
    }

    public function test_course_visibility_can_be_restored_and_empty_course_deleted(): void
    {
        [$admin, , , $course] = $this->makeCourse();
        $this->actingAs($admin);
        $this->post(route('admin.courses.visibility.toggle', $course->id))->assertRedirect();
        $this->assertTrue($course->fresh()->is_hidden);
        $this->post(route('admin.courses.visibility.toggle', $course->id))->assertRedirect();
        $this->assertFalse($course->fresh()->is_hidden);
        $this->post(route('admin.courses.destroy', $course->id))->assertRedirect();
        $this->assertDatabaseMissing('courses', ['id' => $course->id]);
    }

    public function test_student_can_be_added_transferred_and_old_course_can_then_be_deleted(): void
    {
        [$admin, $teacher, $program, $course] = $this->makeCourse();
        $student = User::factory()->create(['role' => 'student']);
        $target = Course::query()->create([
            'title' => 'Khóa học chuyển đến',
            'teacher_id' => $teacher->id,
            'program_id' => $program,
            'status' => 'active',
            'is_hidden' => false,
        ]);
        $this->actingAs($admin);
        $this->getJson(route('admin.courses.members.search', ['id' => $course->id, 'q' => $student->username]))
            ->assertOk()->assertJsonFragment(['id' => $student->id]);
        $this->post(route('admin.courses.members.store', $course->id), ['student_id' => $student->id])
            ->assertRedirect();
        // While student is still active in source course, source cannot be deleted
        $this->post(route('admin.courses.destroy', $course->id))->assertRedirect()->assertSessionHas('error');
        $this->assertDatabaseHas('courses', ['id' => $course->id]);

        // Transfer all active students out to target course
        $this->post(route('admin.courses.members.transfer', [$course->id, $student->id]), [
            'target_course_id' => $target->id,
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('course_members', [
            'course_id' => $target->id, 'user_id' => $student->id, 'status' => 'active',
        ]);

        // Course index now renders acDeleteModal (not acCannotDeleteModal) and old course can be deleted cleanly
        $this->assertTrue($course->fresh()->canBeDeleted());
        $this->get(route('admin.courses.index', ['q' => $course->title]))
            ->assertOk()
            ->assertSee('data-ac-modal-open="acDeleteModal"', false);
        $this->post(route('admin.courses.destroy', $course->id))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('courses', ['id' => $course->id]);
        // Transferred student stays active in the new target course
        $this->assertDatabaseHas('course_members', [
            'course_id' => $target->id, 'user_id' => $student->id, 'status' => 'active',
        ]);
    }

    public function test_member_search_lists_all_students_and_allows_adding_student_from_another_course(): void
    {
        [$admin, $teacher, $program, $courseA] = $this->makeCourse();
        $courseB = Course::query()->create([
            'title' => 'KHÓA DH-0044',
            'teacher_id' => $teacher->id,
            'program_id' => $program,
            'status' => 'active',
            'is_hidden' => false,
        ]);

        // Create 25 students (> old limit 20), including one inactive account
        $students = [];
        for ($i = 1; $i <= 25; $i++) {
            $students[] = User::factory()->create([
                'role' => 'student',
                'full_name' => sprintf('Học sinh %02d', $i),
                'status' => $i === 25 ? 'inactive' : 'active',
            ]);
        }

        $this->actingAs($admin);

        // Enroll student 1 in course A first
        $this->post(route('admin.courses.members.store', $courseA->id), ['student_id' => $students[0]->id])
            ->assertRedirect()
            ->assertSessionHas('success');

        // Search on course B returns ALL 25+ students (not capped at 20), and student 1 is selectable (in_course=false, busy=true)
        $res = $this->getJson(route('admin.courses.members.search', ['id' => $courseB->id]))
            ->assertOk();
        $items = collect($res->json('items'));
        $this->assertGreaterThanOrEqual(25, $items->count());
        $s1Row = $items->firstWhere('id', $students[0]->id);
        $this->assertNotNull($s1Row);
        $this->assertFalse($s1Row['in_course']);
        $this->assertTrue($s1Row['busy']);
        $this->assertStringContainsString($courseA->title, $s1Row['busy_title']);
        $this->assertNotNull($items->firstWhere('id', $students[24]->id));

        // Add student 1 into course B while keeping their active enrollment in course A
        $this->post(route('admin.courses.members.store', $courseB->id), ['student_id' => $students[0]->id])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('course_members', [
            'course_id' => $courseA->id, 'user_id' => $students[0]->id, 'status' => 'active',
        ]);
        $this->assertDatabaseHas('course_members', [
            'course_id' => $courseB->id, 'user_id' => $students[0]->id, 'status' => 'active',
        ]);
    }

    public function test_session_and_exam_schedule_validate_and_save(): void
    {
        [$admin, , , $course] = $this->makeCourse();
        $session = CourseSession::query()->create([
            'course_id' => $course->id, 'title' => 'Buổi kiểm thử', 'public_code' => bin2hex(random_bytes(6)),
            'session_date' => '2030-01-07', 'start_time' => '19:30',
            'end_time' => '21:30', 'sort_order' => 1, 'status' => 'scheduled',
        ]);
        $assessment = CourseAssessment::query()->create([
            'course_id' => $course->id, 'title' => 'Bài thi kiểm thử',
            'status' => 'active', 'sort_order' => 1,
        ]);
        $this->actingAs($admin);
        $this->getJson(route('admin.courses.schedule.session.check', [
            'id' => $course->id, 'session_id' => $session->id,
            'session_date' => '2030-01-08', 'start_time' => '19:30', 'end_time' => '18:00',
        ]))->assertUnprocessable()->assertJsonPath('field', 'end_time');
        $this->postJson(route('admin.courses.schedule.session.update', [$course->id, $session->id]), [
            'session_date' => '2030-01-08', 'start_time' => '19:30', 'end_time' => '21:30',
        ])->assertOk()->assertJsonPath('ok', true);
        $this->assertSame('2030-01-08', $session->fresh()->dateForInput());
        $this->postJson(route('admin.courses.schedule.assessment.window', [$course->id, $assessment->id]), [
            'open_date' => '2030-01-09', 'open_time' => '09:00',
            'close_date' => '2030-01-09', 'close_time' => '11:00',
        ])->assertOk()->assertJsonPath('ok', true);
        $this->assertDatabaseHas('course_assessment_slots', ['course_assessment_id' => $assessment->id]);
    }
}
