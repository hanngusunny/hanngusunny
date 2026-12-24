<?php

namespace Tests\Feature;

use App\Models\CourseMonthlyEvaluation;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminActivityWorkspaceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_admin_can_browse_filter_and_open_the_four_activity_tabs(): void
    {
        $token = 'UiFlow'.Str::random(8);
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = User::factory()->create(['role' => 'teacher', 'full_name' => "{$token} Giáo viên"]);
        $student = User::factory()->create(['role' => 'student', 'full_name' => "{$token} Học sinh"]);
        $programId = DB::table('study_programs')->insertGetId([
            'title' => "{$token} Chương trình", 'teacher_id' => $teacher->id, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $courseId = DB::table('courses')->insertGetId([
            'title' => "{$token} Lớp", 'teacher_id' => $teacher->id, 'program_id' => $programId,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $sessionId = DB::table('course_sessions')->insertGetId([
            'public_code' => Str::upper(Str::random(12)), 'course_id' => $courseId,
            'title' => 'Buổi 1', 'session_date' => today()->toDateString(), 'start_time' => '09:00:00',
            'sort_order' => 1, 'status' => 'completed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('course_members')->insert([
            'course_id' => $courseId, 'user_id' => $student->id, 'status' => 'active',
            'active_user_key' => $student->id, 'joined_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('course_session_attendance')->insert([
            'session_id' => $sessionId, 'user_id' => $student->id, 'joined_at' => now(),
            'attendance_status' => 'late', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $reflectionId = DB::table('course_session_reflections')->insertGetId([
            'course_session_id' => $sessionId, 'user_id' => $student->id, 'session_rating' => 5,
            'highlights' => json_encode(['Giảng dễ hiểu']), 'student_comment' => 'Nội dung dễ hiểu',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $commentId = DB::table('course_monthly_evaluations')->insertGetId([
            'course_id' => $courseId, 'user_id' => $student->id, 'teacher_id' => $teacher->id,
            'eval_month' => CourseMonthlyEvaluation::currentWeekKey(), 'score_attitude' => 5,
            'score_progress' => 4, 'score_participation' => 4, 'comment' => 'Tiến bộ tốt',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $loginId = 0;
        for ($i = 0; $i < 12; $i++) {
            $loginId = DB::table('user_login_sessions')->insertGetId([
                'user_id' => $student->id, 'login_at' => now()->subMinutes($i + 1),
                'last_seen_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->actingAs($admin);
        $access = $this->get(route('activity-logs.index', ['q' => $token, 'role' => 'student', 'page' => 2]));
        $access->assertOk()->assertSee($student->full_name);
        $this->assertSame(12, $access->viewData('paginator')->total());
        $this->assertSame(10, $access->viewData('paginator')->perPage());
        $this->assertSame(2, $access->viewData('paginator')->currentPage());
        $this->get(route('activity-logs.index', ['q' => $token, 'role' => 'teacher']))
            ->assertOk()->assertSee('Chưa có lượt truy cập nào');
        $allRoles = $this->get(route('activity-logs.index', ['q' => $token]));
        $this->assertSame(12, $allRoles->viewData('paginator')->total());
        $this->get(route('activity-logs.index', [
            'q' => $token, 'role' => 'student', 'week' => now()->subWeeks(2)->format('o-\\WW'),
        ]))->assertOk()->assertSee('Chưa có lượt truy cập nào');
        $this->getJson(route('activity-logs.access-detail', ['sessionId' => $loginId]))
            ->assertOk()->assertJsonPath('drawer_type', 'access');

        $comments = $this->get(route('activity-comments.index', ['q' => $token, 'program_id' => $programId, 'course_id' => $courseId]));
        $comments->assertOk()->assertSee('Tiến bộ tốt');
        $this->assertSame(10, $comments->viewData('paginator')->perPage());
        $this->getJson(route('activity-comments.detail', ['kind' => 'weekly', 'id' => $commentId]))
            ->assertOk()->assertJsonPath('drawer_type', 'comment_weekly')->assertJsonCount(3, 'criteria');

        $reflections = $this->get(route('activity-reflections.index', ['q' => $token, 'course_id' => $courseId]));
        $reflections->assertOk()->assertSee('Nội dung dễ hiểu');
        $this->assertSame(10, $reflections->viewData('paginator')->perPage());
        $this->getJson(route('activity-reflections.detail', ['reflectionId' => $reflectionId]))
            ->assertOk()->assertJsonPath('drawer_type', 'feedback')->assertJsonPath('rating', 5)
            ->assertJsonPath('rating_label', 'Rất hài lòng');

        $attendance = $this->get(route('activity-attendance.index', ['q' => $token, 'course_id' => $courseId]));
        $attendance->assertOk()->assertSee($teacher->full_name);
        $this->assertSame(10, $attendance->viewData('paginator')->perPage());
        $courseCode = 'DH-'.str_pad((string) $courseId, 4, '0', STR_PAD_LEFT);
        $byCode = $this->get(route('activity-attendance.index', ['q' => $courseCode, 'course_id' => $courseId]));
        $this->assertSame(1, $byCode->viewData('paginator')->total());
        $this->getJson(route('activity-attendance.session-detail', ['sessionId' => $sessionId]))
            ->assertOk()->assertJsonPath('drawer_type', 'attendance')->assertJsonPath('students.0.status', 'late');

        $this->get(route('activity-comments.index', ['q' => $token.'Missing']))
            ->assertOk()->assertSee('Chưa có nhận xét nào');
        $this->get(route('activity-reflections.index', ['q' => $token.'Missing']))
            ->assertOk()->assertSee('Chưa có phản hồi nào');
        $this->get(route('activity-attendance.index', ['q' => $token.'Missing']))
            ->assertOk()->assertSee('Chưa có buổi điểm danh nào');
    }
}
