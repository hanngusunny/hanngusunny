<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseSession;
use App\Models\OnlineRoom;
use App\Models\User;
use App\Services\OnlineRoomService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OnlineClassroomFlowTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * @return array{teacher: User, student: User, abroadStudent: User, course: Course, session: CourseSession, room: OnlineRoom}
     */
    private function seedLiveClassroomFixture(): array
    {
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $abroadStudent = User::factory()->create(['role' => 'study_abroad_student', 'status' => 'active']);

        $programId = DB::table('study_programs')->insertGetId([
            'title' => 'Chương trình học online test',
            'teacher_id' => $teacher->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $courseId = DB::table('courses')->insertGetId([
            'title' => 'Lớp Online Kiểm Thử',
            'teacher_id' => $teacher->id,
            'program_id' => $programId,
            'status' => 'active',
            'is_hidden' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([$student, $abroadStudent] as $learner) {
            DB::table('course_members')->insert([
                'course_id' => $courseId,
                'user_id' => $learner->id,
                'status' => 'active',
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $course = Course::query()->findOrFail($courseId);
        $room = app(OnlineRoomService::class)->ensure($course);

        $session = CourseSession::query()->create([
            'course_id' => $courseId,
            'public_code' => 'tst'.substr(md5(uniqid('', true)), 0, 9),
            'title' => 'Buổi 1: Kiểm thử âm thanh & mic',
            'session_date' => date('Y-m-d'),
            'start_time' => date('H:i:s', time() - 300),
            'end_time' => date('H:i:s', time() + 3300),
            'sort_order' => 1,
            'status' => 'scheduled',
        ]);

        return compact('teacher', 'student', 'abroadStudent', 'course', 'session', 'room');
    }

    public function test_teacher_and_both_learner_roles_can_enter_use_and_leave_online_room_without_500(): void
    {
        ['teacher' => $teacher, 'student' => $student, 'abroadStudent' => $abroadStudent, 'session' => $session, 'room' => $room] = $this->seedLiveClassroomFixture();

        try {
            // 1. Giáo viên mở trang tổng quan thấy modal kiểm tra thiết bị + VU meter + Thử loa (chế độ GV)
            $this->actingAs($teacher)
                ->get(route('dashboard'))
                ->assertOk()
                ->assertSee('data-student-mode="0"', false)
                ->assertSee('data-modal-mic-meter', false)
                ->assertSee('data-modal-test-speaker', false);

            // 2. Giáo viên vào phòng học & lấy token JaaS/Jitsi
            $this->actingAs($teacher)
                ->get(route('classroom.room', $room->id))
                ->assertOk()
                ->assertSee('id="ctrlMicBtn"', false)
                ->assertSee('id="ctrlMuteAllBtn"', false)
                ->assertSee('id="ctrlSettingsBtn"', false)
                ->assertSee('isModerator: true', false);

            $this->actingAs($teacher)
                ->getJson(route('classroom.jitsi-token', ['id' => $room->id, 'client' => 'web-teachertest01']))
                ->assertOk()
                ->assertJson(['ok' => true]);

            // 3. Học sinh mở Tổng quan thấy modal thiết bị ở chế độ học sinh (mặc định tắt mic + VU meter + Thử loa)
            $this->actingAs($student)
                ->get(route('overview'))
                ->assertOk()
                ->assertSee('data-student-mode="1"', false)
                ->assertSee('data-modal-mic-meter', false)
                ->assertSee('data-modal-test-speaker', false);

            // 4. Cả học sinh thường (`student`) lẫn học viên du học (`study_abroad_student`) vào phòng & rời phòng không nổ 500
            foreach ([$student, $abroadStudent] as $idx => $learner) {
                $this->actingAs($learner)
                    ->post(route('student.session.join', $session->public_code), ['prejoin' => '1'])
                    ->assertRedirect(route('classroom.room', $room->id));

                $this->actingAs($learner)
                    ->get(route('classroom.room', $room->id))
                    ->assertOk()
                    ->assertSee('id="ctrlMicBtn"', false)
                    ->assertSee('id="ctrlRaiseHandBtn"', false)
                    ->assertSee('id="ctrlSettingsBtn"', false)
                    ->assertSee('isModerator: false', false);

                $this->actingAs($learner)
                    ->getJson(route('classroom.jitsi-token', ['id' => $room->id, 'client' => 'web-learner0'.$idx.'abc']))
                    ->assertOk()
                    ->assertJson(['ok' => true]);

                $this->actingAs($learner)
                    ->getJson(route('classroom.participants', $room->id))
                    ->assertOk()
                    ->assertJson(['ok' => true, 'teacherInRoom' => true, 'sessionEnded' => false]);

                $this->actingAs($learner)
                    ->postJson(route('classroom.break-out', $room->id))
                    ->assertOk()
                    ->assertJson(['ok' => true, 'onBreak' => true]);

                $this->actingAs($learner)
                    ->postJson(route('classroom.break-return', $room->id))
                    ->assertOk()
                    ->assertJson(['ok' => true, 'onBreak' => false]);

                // Rời phòng qua cả route web & route PWA đều không nổ 500
                $this->actingAs($learner)
                    ->post(route('classroom.leave', $room->id))
                    ->assertRedirect();

                $this->actingAs($learner)
                    ->post(route('pwa.leave', $room->id))
                    ->assertRedirect();
            }

            // 5. Học sinh vào lại phòng -> Giáo viên kết thúc buổi học -> học sinh thấy sessionEnded=true và rời phòng mở feedback
            $this->actingAs($student)->get(route('classroom.room', $room->id))->assertOk();
            $this->actingAs($teacher)->post(route('classroom.end', $room->id))->assertRedirect();

            $this->actingAs($student)
                ->getJson(route('classroom.participants', $room->id))
                ->assertOk()
                ->assertJson(['ok' => true, 'sessionEnded' => true]);

            $this->actingAs($student)
                ->post(route('classroom.leave', $room->id))
                ->assertRedirect()
                ->assertSessionHas('prompt_session_review_code', $session->public_code);

            // 6. Phòng chờ khi bật waiting_room hiển thị đúng data-room-id & aria-pressed="true"
            $room->waiting_room = true;
            $room->save();
            $this->actingAs($student)
                ->get(route('classroom.lobby', $room->id))
                ->assertOk()
                ->assertSee('data-room-id="'.$room->id.'"', false)
                ->assertSee('aria-pressed="true"', false);
        } finally {
            Cache::forget('classroom.ended.'.$room->id);
            Cache::forget('classroom.polls.'.$room->id);
            Cache::forget('classroom.breakout.'.$room->id);
        }
    }
}
