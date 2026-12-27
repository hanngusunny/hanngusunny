<?php

namespace Tests\Feature;

use App\Models\OnlineRoom;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminClassroomScreenTest extends TestCase
{
    use DatabaseTransactions;

    public function test_quick_room_can_be_created_edited_and_removed(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $program = DB::table('study_programs')->insertGetId([
            'title' => 'Chương trình kiểm thử phòng', 'teacher_id' => $teacher->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $course = DB::table('courses')->insertGetId([
            'title' => 'Lớp kiểm thử phòng', 'teacher_id' => $teacher->id,
            'program_id' => $program, 'status' => 'active', 'is_hidden' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($admin)->post(route('admin.classrooms.quick-store'), [
            'course_id' => $course, 'description' => 'Buổi kiểm thử',
            'scheduled_start' => now()->addHour()->toDateTimeString(),
            'scheduled_end' => now()->addHours(2)->toDateTimeString(),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $room = OnlineRoom::query()->where('host_id', $teacher->id)->firstOrFail();
        $this->get(route('admin.classrooms.edit', $room->id))->assertOk()->assertSee('Sửa phòng học');
        $this->post(route('admin.classrooms.update', $room->id), [
            'title' => 'Phòng đã sửa', 'description' => 'Đã cập nhật',
            'host_id' => $teacher->id, 'status' => 'scheduled',
            'access_type' => 'students', 'max_participants' => 20,
            'scheduled_start' => now()->addHour()->toDateTimeString(),
            'scheduled_end' => now()->addHours(2)->toDateTimeString(),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Phòng đã sửa', $room->fresh()->title);
        $this->post(route('admin.classrooms.destroy', $room->id))->assertRedirect();
        $this->assertDatabaseMissing('online_rooms', ['id' => $room->id]);
    }

    public function test_admin_can_view_room_tabs_and_quick_form_validation(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $room = OnlineRoom::query()->create([
            'title' => 'Phòng kiểm thử giao diện',
            'room_code' => 'test-room-'.uniqid(),
            'host_id' => $teacher->id,
            'scheduled_start' => now()->addHour(),
            'scheduled_end' => now()->addHours(2),
            'status' => 'scheduled',
            'access_type' => 'students',
            'max_participants' => 20,
        ]);

        $this->withoutExceptionHandling()->actingAs($admin);
        $this->get(route('admin.classrooms.index'))
            ->assertOk()->assertSee($room->title)->assertSee('data-room-search', false);
        $this->get(route('admin.classrooms.index', ['tab' => 'manage']))
            ->assertOk()->assertSee($room->room_code)->assertSee('data-delete-dialog', false);
        $this->get(route('admin.classrooms.quick-create'))->assertOk()
            ->assertSee('data-quick-room-form', false);
        $this->withExceptionHandling()->from(route('admin.classrooms.quick-create'))
            ->post(route('admin.classrooms.quick-store'), [
                'scheduled_start' => now()->subHour()->toDateTimeString(),
                'scheduled_end' => now()->subHours(2)->toDateTimeString(),
            ])->assertSessionHasErrors(['course_id', 'scheduled_start', 'scheduled_end']);
        $this->get(route('admin.classrooms.quick-create'))->assertOk()->assertSee('cr-errors', false);
    }

    public function test_admin_classroom_forms_use_24h_inputs_instead_of_datetime_local(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $program = DB::table('study_programs')->insertGetId([
            'title' => 'Chương trình 24h', 'teacher_id' => $teacher->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $course = DB::table('courses')->insertGetId([
            'title' => 'Lớp 24h', 'teacher_id' => $teacher->id,
            'program_id' => $program, 'status' => 'active', 'is_hidden' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($admin);

        // Không còn type="datetime-local" (gây SA/CH) trên cả 3 form
        $this->get(route('admin.classrooms.quick-create'))
            ->assertOk()
            ->assertSee('data-cr-datetime="scheduled_start"', false)
            ->assertSee('id="cr-time-24h-list"', false)
            ->assertDontSee('type="datetime-local"', false);

        $this->get(route('admin.classrooms.create'))
            ->assertOk()
            ->assertSee('data-cr-datetime="scheduled_start"', false)
            ->assertDontSee('type="datetime-local"', false);

        // Tạo phòng họp nhanh bằng cặp input ngày + giờ 24h (19:30 -> 2130)
        $tomorrow = now()->addDay()->format('Y-m-d');
        $this->post(route('admin.classrooms.quick-store'), [
            'course_id' => $course,
            'description' => 'Họp buổi tối 24h',
            'scheduled_start_date' => $tomorrow,
            'scheduled_start_time' => '19:30',
            'scheduled_end_date' => $tomorrow,
            'scheduled_end_time' => '2130',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $room = OnlineRoom::query()->where('host_id', $teacher->id)->latest('id')->firstOrFail();
        $this->assertSame($tomorrow.' 19:30:00', $room->scheduled_start?->format('Y-m-d H:i:s'));
        $this->assertSame($tomorrow.' 21:30:00', $room->scheduled_end?->format('Y-m-d H:i:s'));

        // Trang Sửa phòng hiển thị đúng giá trị 24h và không dùng datetime-local
        $this->get(route('admin.classrooms.edit', $room->id))
            ->assertOk()
            ->assertSee('value="19:30"', false)
            ->assertSee('value="21:30"', false)
            ->assertDontSee('type="datetime-local"', false);

        // Chặn giờ 24h không hợp lệ (25:00) hoặc chỉ nhập ngày thiếu giờ
        $this->post(route('admin.classrooms.update', $room->id), [
            'title' => $room->title,
            'host_id' => $teacher->id,
            'status' => 'scheduled',
            'access_type' => 'students',
            'max_participants' => 20,
            'scheduled_start_date' => $tomorrow,
            'scheduled_start_time' => '25:00',
            'scheduled_end_date' => $tomorrow,
            'scheduled_end_time' => '',
        ])->assertSessionHasErrors(['scheduled_start', 'scheduled_end']);

        // Sửa phòng hợp lệ bằng giờ 24h mới (20:15 -> 22:00)
        $this->post(route('admin.classrooms.update', $room->id), [
            'title' => $room->title,
            'host_id' => $teacher->id,
            'status' => 'scheduled',
            'access_type' => 'students',
            'max_participants' => 20,
            'scheduled_start_date' => $tomorrow,
            'scheduled_start_time' => '20:15',
            'scheduled_end_date' => $tomorrow,
            'scheduled_end_time' => '22:00',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $room->refresh();
        $this->assertSame($tomorrow.' 20:15:00', $room->scheduled_start?->format('Y-m-d H:i:s'));
        $this->assertSame($tomorrow.' 22:00:00', $room->scheduled_end?->format('Y-m-d H:i:s'));
    }
}
