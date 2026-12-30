<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseMember;
use App\Models\CourseSession;
use App\Models\OnlineRoom;
use App\Models\User;
use App\Services\ClassroomService;
use App\Support\AdminPermission;
use App\Support\UserRole;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AdminRolePermissionTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(string $role): User
    {
        return User::factory()->create([
            'role' => $role,
            'status' => 'active',
        ]);
    }

    public function test_role_labels_and_home_paths_for_four_admin_roles(): void
    {
        $admin = $this->makeUser(UserRole::ADMIN);
        $managerTeacher = $this->makeUser(UserRole::MANAGER_TEACHER);
        $sale = $this->makeUser(UserRole::SALE);
        $accountant = $this->makeUser(UserRole::ACCOUNTANT);

        $this->assertSame('Quản trị viên', $admin->role_label);
        $this->assertSame('Quản lý giáo viên', $managerTeacher->role_label);
        $this->assertSame('Sale', $sale->role_label);
        $this->assertSame('Kế toán', $accountant->role_label);

        $this->assertSame(route('admin.programs.index'), $admin->homePath());
        $this->assertSame(route('admin.programs.index'), $managerTeacher->homePath());
        $this->assertSame(route('admin.courses.index'), $sale->homePath());
        $this->assertSame(route('admin.users.index'), $accountant->homePath());

        // /dashboard điều hướng đúng theo quyền từng vai trò
        $this->actingAs($sale)->get(route('dashboard'))->assertRedirect(route('admin.courses.index'));
        $this->actingAs($accountant)->get(route('dashboard'))->assertRedirect(route('admin.users.index'));
        $this->actingAs($managerTeacher)->get(route('dashboard'))->assertRedirect(route('admin.programs.index'));
    }

    public function test_module_access_matrix_matches_spreadsheet(): void
    {
        $admin = $this->makeUser(UserRole::ADMIN);
        $managerTeacher = $this->makeUser(UserRole::MANAGER_TEACHER);
        $sale = $this->makeUser(UserRole::SALE);
        $accountant = $this->makeUser(UserRole::ACCOUNTANT);

        // 1. Chương trình & Nhập bài tập: admin, manager_teacher
        foreach ([$admin, $managerTeacher] as $allowed) {
            $this->actingAs($allowed)->get(route('admin.programs.index'))->assertOk();
            $this->actingAs($allowed)->get(route('admin.exercises.index'))->assertOk();
        }
        foreach ([$sale, $accountant] as $denied) {
            $this->actingAs($denied)->get(route('admin.programs.index'))->assertRedirect($denied->homePath());
            $this->actingAs($denied)->get(route('admin.exercises.index'))->assertRedirect($denied->homePath());
        }

        // 2. Khóa học: admin, manager_teacher, sale
        foreach ([$admin, $managerTeacher, $sale] as $allowed) {
            $this->actingAs($allowed)->get(route('admin.courses.index'))->assertOk();
        }
        $this->actingAs($accountant)->get(route('admin.courses.index'))->assertRedirect($accountant->homePath());

        // 3. Thành viên (Tra cứu): cả 4 vai trò đều xem được
        foreach ([$admin, $managerTeacher, $sale, $accountant] as $viewer) {
            $this->actingAs($viewer)->get(route('admin.users.index'))->assertOk()
                ->assertSee($viewer->role_label);
        }

        // 4. Quản lý thành viên:
        // - Lịch sử truy cập & Điểm danh: cả 4 vai trò
        foreach ([$admin, $managerTeacher, $sale, $accountant] as $viewer) {
            $this->actingAs($viewer)->get(route('activity-logs.index'))->assertOk();
            $this->actingAs($viewer)->get(route('activity-attendance.index'))->assertOk();
        }
        // - Nhận xét GV & Phản hồi HS: admin, manager_teacher, sale (accountant bị chặn & ẩn tab)
        foreach ([$admin, $managerTeacher, $sale] as $allowed) {
            $this->actingAs($allowed)->get(route('activity-comments.index'))->assertOk();
            $this->actingAs($allowed)->get(route('activity-reflections.index'))->assertOk();
        }
        $this->actingAs($accountant)->get(route('activity-comments.index'))->assertRedirect($accountant->homePath());
        $this->actingAs($accountant)->get(route('activity-reflections.index'))->assertRedirect($accountant->homePath());
        $this->actingAs($accountant)->getJson(route('activity-comments.detail'))->assertForbidden();
        $this->actingAs($accountant)->get(route('activity-logs.index'))
            ->assertOk()
            ->assertSee('Lịch sử truy cập')
            ->assertSee('Điểm danh')
            ->assertDontSee('Nhận xét giáo viên')
            ->assertDontSee('Phản hồi học sinh');

        // 5. Voucher: admin, sale, accountant (manager_teacher bị chặn)
        foreach ([$admin, $sale, $accountant] as $allowed) {
            $this->actingAs($allowed)->get(route('admin.vouchers.index'))->assertOk();
            $this->actingAs($allowed)->get(route('admin.vouchers.check'))->assertOk();
        }
        $this->actingAs($managerTeacher)->get(route('admin.vouchers.index'))->assertRedirect($managerTeacher->homePath());
        $this->actingAs($managerTeacher)->get(route('admin.vouchers.check'))->assertRedirect($managerTeacher->homePath());

        // 6. Phòng học online: admin, manager_teacher, sale (accountant bị chặn)
        $room = OnlineRoom::query()->create([
            'title' => 'Phòng test phân quyền',
            'room_code' => 'R'.substr(uniqid(), -6),
            'host_id' => $admin->id,
            'status' => 'scheduled',
            'access_type' => 'all',
            'max_participants' => 50,
        ]);
        $classroomService = app(ClassroomService::class);
        foreach ([$admin, $managerTeacher, $sale] as $allowed) {
            $this->actingAs($allowed)->get(route('admin.classrooms.index'))->assertOk();
            $this->assertTrue($classroomService->canAccess($room, $allowed));
        }
        $this->actingAs($accountant)->get(route('admin.classrooms.index'))->assertRedirect($accountant->homePath());
        $this->actingAs($accountant)->get(route('classroom.index'))->assertRedirect($accountant->homePath());
        $this->assertFalse($classroomService->canAccess($room, $accountant));

        // 7. Nội quy: cả 4 đều xem được, chỉ admin được sửa
        foreach ([$admin, $managerTeacher, $sale, $accountant] as $viewer) {
            $res = $this->actingAs($viewer)->get(route('school-rules.show'))->assertOk();
            if ($viewer->isFullAdmin()) {
                $res->assertSee('Chỉnh sửa nội quy');
            } else {
                $res->assertDontSee('Chỉnh sửa nội quy');
            }
        }
        $this->actingAs($admin)->get(route('school-rules.edit'))->assertOk();
        foreach ([$managerTeacher, $sale, $accountant] as $denied) {
            $this->actingAs($denied)->get(route('school-rules.edit'))->assertRedirect($denied->homePath());
            $this->actingAs($denied)->post(route('school-rules.update'), [
                'title' => 'Sửa trái phép',
                'content' => '<p>Nội dung</p>',
            ])->assertRedirect($denied->homePath());
        }
    }

    public function test_member_management_guards_and_privilege_escalation_protection(): void
    {
        $admin = $this->makeUser(UserRole::ADMIN);
        $managerTeacher = $this->makeUser(UserRole::MANAGER_TEACHER);
        $sale = $this->makeUser(UserRole::SALE);
        $accountant = $this->makeUser(UserRole::ACCOUNTANT);
        $student = $this->makeUser(UserRole::STUDENT);

        // Accountant chỉ được tra cứu Thành viên: ẩn nút tạo/sửa/xóa và bị chặn 403 khi gọi API
        $this->actingAs($accountant)->get(route('admin.users.index'))
            ->assertOk()
            ->assertDontSee('data-mb-open-create', false)
            ->assertDontSee('data-mb-open-edit', false)
            ->assertDontSee('data-mb-open-delete', false);

        $this->actingAs($accountant)->postJson(route('admin.users.store'), [
            'full_name' => 'Học viên mới',
            'phone' => '0987654321',
            'email' => 'acc-blocked@example.com',
            'password' => 'secret123',
            'role' => UserRole::STUDENT,
            'status' => 'active',
        ])->assertForbidden();

        $this->actingAs($accountant)->postJson(route('admin.users.toggle-status', $student->id))
            ->assertForbidden();
        $this->actingAs($accountant)->postJson(route('admin.users.destroy', $student->id))
            ->assertForbidden();

        // Sale & manager_teacher KHÔNG được tạo tài khoản admin, KHÔNG được nâng quyền thành admin,
        // KHÔNG được sửa/khóa/xóa tài khoản admin
        foreach ([$sale, $managerTeacher] as $subAdmin) {
            $this->actingAs($subAdmin)->get(route('admin.users.index', ['tab' => 'admin']))
                ->assertOk()
                ->assertSee('data-mb-open-create', false)
                ->assertSee('Chỉ QTV');

            // Chặn tạo tài khoản admin
            $this->actingAs($subAdmin)->postJson(route('admin.users.store'), [
                'full_name' => 'Admin giả',
                'phone' => '0912345670',
                'email' => 'fake-admin-'.$subAdmin->id.'@example.com',
                'password' => 'secret123',
                'role' => UserRole::ADMIN,
                'status' => 'active',
            ])->assertUnprocessable()->assertJsonValidationErrors(['role']);

            // Chặn nâng quyền student lên admin
            $this->actingAs($subAdmin)->postJson(route('admin.users.update', $student->id), [
                'full_name' => $student->full_name ?: 'Học viên',
                'phone' => $student->phone ?: '0912345671',
                'email' => $student->email,
                'role' => UserRole::ADMIN,
                'status' => 'active',
            ])->assertUnprocessable()->assertJsonValidationErrors(['role']);

            // Chặn sửa / khóa / xóa tài khoản admin
            $this->actingAs($subAdmin)->postJson(route('admin.users.update', $admin->id), [
                'full_name' => 'Đổi tên admin',
                'phone' => $admin->phone ?: '0912345672',
                'email' => $admin->email,
                'role' => UserRole::SALE,
                'status' => 'active',
            ])->assertForbidden();

            $this->actingAs($subAdmin)->postJson(route('admin.users.toggle-status', $admin->id))
                ->assertForbidden();
            $this->actingAs($subAdmin)->postJson(route('admin.users.destroy', $admin->id))
                ->assertForbidden();
        }

        // Sale ĐƯỢC tạo tài khoản kế toán & chỉnh sửa học sinh
        $this->actingAs($sale)->postJson(route('admin.users.store'), [
            'full_name' => 'Kế toán mới',
            'phone' => '0911223344',
            'email' => 'new-accountant@example.com',
            'password' => 'secret123',
            'role' => UserRole::ACCOUNTANT,
            'status' => 'active',
        ])->assertOk()->assertJsonPath('ok', true);

        $this->assertDatabaseHas('users', [
            'email' => 'new-accountant@example.com',
            'role' => UserRole::ACCOUNTANT,
        ]);

        // Full admin ĐƯỢC tạo tài khoản admin mới và quản lý mọi tài khoản
        $this->actingAs($admin)->postJson(route('admin.users.store'), [
            'full_name' => 'Admin mới',
            'phone' => '0911223355',
            'email' => 'new-full-admin@example.com',
            'password' => 'secret123',
            'role' => UserRole::ADMIN,
            'status' => 'active',
        ])->assertOk()->assertJsonPath('ok', true);

        $this->assertDatabaseHas('users', [
            'email' => 'new-full-admin@example.com',
            'role' => UserRole::ADMIN,
        ]);
    }

    public function test_accountant_attendance_is_strictly_view_only(): void
    {
        $teacher = $this->makeUser(UserRole::TEACHER);
        $student = $this->makeUser(UserRole::STUDENT);
        $sale = $this->makeUser(UserRole::SALE);
        $accountant = $this->makeUser(UserRole::ACCOUNTANT);

        $course = Course::query()->create([
            'title' => 'Khóa test điểm danh',
            'teacher_id' => $teacher->id,
            'status' => Course::STATUS_ACTIVE,
            'is_hidden' => false,
        ]);
        $session = CourseSession::query()->create([
            'course_id' => $course->id,
            'title' => 'Buổi 1',
            'public_code' => 'A'.substr(uniqid(), -7),
            'sort_order' => 1,
            'status' => 'scheduled',
        ]);
        $member = new CourseMember([
            'course_id' => $course->id,
            'user_id' => $student->id,
            'status' => CourseMember::STATUS_ACTIVE,
            'joined_at' => now(),
        ]);
        $member->applyActiveUserKey();
        $member->save();

        // Accountant xem được trang điểm danh nhưng không thấy nút sửa và bị chặn 403 khi POST
        $this->actingAs($accountant)->get(route('activity-attendance.show', ['courseId' => $course->id, 'hoc_vien' => $student->id]))
            ->assertOk()
            ->assertDontSee('Có mặt tất cả')
            ->assertDontSee('js-ac-toggle', false);

        $this->actingAs($accountant)->postJson(route('activity-attendance.toggle', [
            'courseId' => $course->id,
            'sessionId' => $session->id,
            'userId' => $student->id,
        ]), ['attended' => '1'])->assertForbidden();

        $this->actingAs($accountant)->post(route('activity-attendance.mark-all', [
            'courseId' => $course->id,
            'userId' => $student->id,
        ]))->assertRedirect($accountant->homePath());

        // Sale được phép chỉnh điểm danh
        $this->actingAs($sale)->postJson(route('activity-attendance.toggle', [
            'courseId' => $course->id,
            'sessionId' => $session->id,
            'userId' => $student->id,
        ]), ['attended' => '1'])->assertOk()->assertJsonPath('ok', true);
    }

    public function test_sidebar_renders_only_permitted_menus_per_role(): void
    {
        $sale = $this->makeUser(UserRole::SALE);
        $managerTeacher = $this->makeUser(UserRole::MANAGER_TEACHER);
        $accountant = $this->makeUser(UserRole::ACCOUNTANT);

        // Sale: không thấy Chương trình; thấy Khóa học, Thành viên, Voucher, Quản lý thành viên, Phòng học online, Nội quy
        $saleHtml = $this->actingAs($sale)->get(route('admin.courses.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString(route('admin.programs.index'), $saleHtml);
        $this->assertStringContainsString(route('admin.courses.index'), $saleHtml);
        $this->assertStringContainsString(route('admin.users.index'), $saleHtml);
        $this->assertStringContainsString(route('admin.vouchers.index'), $saleHtml);
        $this->assertStringContainsString(route('activity-logs.index'), $saleHtml);
        $this->assertStringContainsString(route('admin.classrooms.index'), $saleHtml);

        // Manager teacher: thấy Chương trình; không thấy Voucher
        $mtHtml = $this->actingAs($managerTeacher)->get(route('admin.programs.index'))->assertOk()->getContent();
        $this->assertStringContainsString(route('admin.programs.index'), $mtHtml);
        $this->assertStringNotContainsString(route('admin.vouchers.index'), $mtHtml);
        $this->assertStringContainsString(route('admin.classrooms.index'), $mtHtml);

        // Accountant: chỉ thấy Thành viên, Voucher, Quản lý thành viên, Nội quy
        $accHtml = $this->actingAs($accountant)->get(route('admin.users.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString(route('admin.programs.index'), $accHtml);
        $this->assertStringNotContainsString(route('admin.courses.index'), $accHtml);
        $this->assertStringNotContainsString(route('admin.classrooms.index'), $accHtml);
        $this->assertStringContainsString(route('admin.users.index'), $accHtml);
        $this->assertStringContainsString(route('admin.vouchers.index'), $accHtml);
        $this->assertStringContainsString(route('activity-logs.index'), $accHtml);
    }
}
