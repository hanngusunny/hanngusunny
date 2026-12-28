<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseMember;
use App\Models\CourseSession;
use App\Models\CourseSessionQuestion;
use App\Models\OnlineRoom;
use App\Models\StudyProgram;
use App\Models\StudyProgramLevel;
use App\Models\StudyProgramSession;
use App\Models\StudyProgramSessionQuestion;
use App\Models\User;
use App\Services\OnlineRoomService;
use App\Services\StudyProgramCopyService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SessionReviewPointsAndTeacherRoomTest extends TestCase
{
    use DatabaseTransactions;

    public function test_admin_can_set_and_sync_points_for_session_review_questions_only(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = User::factory()->create(['role' => 'teacher']);

        $program = StudyProgram::query()->create([
            'title' => 'Chương trình test điểm kiểm tra',
            'teacher_id' => $teacher->id,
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
            'title' => 'Buổi 2 · Kiểm tra',
            'sort_order' => 1,
        ]);
        $course = Course::query()->create([
            'title' => 'Lớp test điểm kiểm tra',
            'teacher_id' => $teacher->id,
            'program_id' => $program->id,
            'status' => Course::STATUS_ACTIVE,
            'is_hidden' => false,
        ]);
        $courseSession = CourseSession::query()->create([
            'public_code' => substr('rv'.bin2hex(random_bytes(5)), 0, 12),
            'course_id' => $course->id,
            'program_session_id' => $session->id,
            'title' => $session->title,
            'sort_order' => 1,
            'status' => 'scheduled',
        ]);

        $this->actingAs($admin);

        // Session flow: review enables points, pre/post_practice do not
        $this->get(route('admin.exercises.index', [
            'program' => $program->id,
            'mode' => 'session',
            'target' => $session->id,
            'group' => 'review',
            'flow' => 1,
        ]))
            ->assertOk()
            ->assertSee('data-show-points="1"', false)
            ->assertSee('showPoints: true', false);

        $this->get(route('admin.exercises.index', [
            'program' => $program->id,
            'mode' => 'session',
            'target' => $session->id,
            'group' => 'pre',
            'flow' => 1,
        ]))
            ->assertOk()
            ->assertSee('data-show-points="0"', false)
            ->assertSee('showPoints: false', false);

        // Non-flow exercise studio index also enables points for session review
        $this->get(route('admin.exercises.index', [
            'program' => $program->id,
            'mode' => 'session',
            'target' => $session->id,
            'group' => 'review',
        ]))
            ->assertOk()
            ->assertSee('showPoints: true', false);

        // Save Type 01 question in review with decimal points 2.5
        $saveUrl = route('admin.exercises.questions.save', ['scope' => 'session', 'targetId' => $session->id]);
        $res1 = $this->postJson($saveUrl, [
            'group' => 'review',
            'figma_code' => '01',
            'points' => 2.5,
            'data' => [
                'prompt' => 'Chọn đáp án đúng',
                'content' => '제 이름___ 김민수입니다',
                'options' => ['은', '는', '이', '가'],
                'correct_index' => 0,
                'explanation' => '',
            ],
        ])->assertOk()->assertJson(['ok' => true]);

        $q1Id = (int) $res1->json('question.id');
        $this->assertGreaterThan(0, $q1Id);
        $this->assertEquals(2.5, (float) $res1->json('question.points'));
        $this->assertEquals(2.5, (float) StudyProgramSessionQuestion::query()->findOrFail($q1Id)->points);
        $this->assertEquals(
            2.5,
            (float) CourseSessionQuestion::query()
                ->where('course_session_id', $courseSession->id)
                ->where('question_group', 'review')
                ->firstOrFail()
                ->points
        );

        // Update points to 0.5 -> syncs to CourseSessionQuestion
        $this->postJson($saveUrl, [
            'question_id' => $q1Id,
            'group' => 'review',
            'figma_code' => '01',
            'points' => 0.5,
            'data' => [
                'prompt' => 'Chọn đáp án đúng',
                'content' => '제 이름___ 김민수입니다',
                'options' => ['은', '는', '이', '가'],
                'correct_index' => 0,
                'explanation' => '',
            ],
        ])->assertOk()->assertJson(['ok' => true]);

        $this->assertEquals(0.5, (float) StudyProgramSessionQuestion::query()->findOrFail($q1Id)->points);
        $this->assertEquals(
            0.5,
            (float) CourseSessionQuestion::query()
                ->where('course_session_id', $courseSession->id)
                ->where('question_group', 'review')
                ->firstOrFail()
                ->points
        );

        // Save Type 12 composite reading question in review -> auto-sums recording + sub-question points
        $res2 = $this->postJson($saveUrl, [
            'group' => 'review',
            'figma_code' => '12',
            'points' => 1,
            'data' => [
                'prompt' => 'Đọc đoạn văn và trả lời',
                'reading_text' => '안녕하세요. 저는 민수입니다.',
                'require_recording' => true,
                'max_duration_seconds' => 0,
                'recording_points' => 1.0,
                'sub_questions' => [
                    [
                        'mode' => 'choice',
                        'figma_code' => '01',
                        'points' => 1.5,
                        'sub_data' => [
                            'prompt' => 'Tên bạn là gì?',
                            'content' => '',
                            'options' => ['민수', '지영'],
                            'correct_index' => 0,
                        ],
                    ],
                    [
                        'mode' => 'choice',
                        'figma_code' => '01',
                        'points' => 2.0,
                        'sub_data' => [
                            'prompt' => 'Câu chào?',
                            'content' => '',
                            'options' => ['안녕하세요', '감사합니다'],
                            'correct_index' => 0,
                        ],
                    ],
                ],
            ],
        ])->assertOk()->assertJson(['ok' => true]);

        $q2Id = (int) $res2->json('question.id');
        $this->assertEquals(4.5, (float) StudyProgramSessionQuestion::query()->findOrFail($q2Id)->points);
        $this->assertEquals(
            4.5,
            (float) CourseSessionQuestion::query()
                ->where('course_session_id', $courseSession->id)
                ->where('question_group', 'review')
                ->where('question_type', 'phat_am')
                ->firstOrFail()
                ->points
        );

        // Saving a pre-session question does NOT persist points
        $resPre = $this->postJson($saveUrl, [
            'group' => 'pre',
            'figma_code' => '01',
            'points' => 5,
            'data' => [
                'prompt' => 'Câu trước buổi',
                'content' => 'Test pre',
                'options' => ['A', 'B'],
                'correct_index' => 0,
            ],
        ])->assertOk()->assertJson(['ok' => true]);

        $preQId = (int) $resPre->json('question.id');
        $this->assertNull(StudyProgramSessionQuestion::query()->findOrFail($preQId)->points);

        // Copying the study program preserves review question points
        $copiedProgram = app(StudyProgramCopyService::class)->copy($program, $teacher->id);
        $copiedReviewPoints = StudyProgramSessionQuestion::query()
            ->whereIn('session_id', $copiedProgram->sessions()->pluck('id'))
            ->where('question_group', 'review')
            ->orderBy('sort_order')
            ->pluck('points')
            ->map(static fn ($v): float => (float) $v)
            ->all();
        $this->assertSame([0.5, 4.5], $copiedReviewPoints);

        // Legacy edit route shows points field for review, hides it for pre
        $this->get(route('admin.programs.sessions.questions.edit', [$program->id, $session->id, $q1Id]))
            ->assertOk()
            ->assertSee('Điểm câu hỏi');
        $this->get(route('admin.programs.sessions.questions.edit', [$program->id, $session->id, $preQId]))
            ->assertOk()
            ->assertDontSee('Điểm câu hỏi');
    }

    public function test_teacher_joining_course_with_expired_quick_room_recovers_regular_room_instead_of_classroom_index(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $student = User::factory()->create(['role' => 'student']);

        $program = StudyProgram::query()->create([
            'title' => 'Chương trình test phòng GV',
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
            'title' => 'Bài 1: Giới thiệu',
            'sort_order' => 1,
        ]);
        $course = Course::query()->create([
            'title' => 'DH-2812-TEST',
            'teacher_id' => $teacher->id,
            'program_id' => $program->id,
            'status' => Course::STATUS_ACTIVE,
            'is_hidden' => false,
        ]);
        CourseMember::query()->create([
            'course_id' => $course->id,
            'user_id' => $student->id,
            'status' => 'active',
        ]);
        CourseSession::query()->create([
            'public_code' => substr('lv'.bin2hex(random_bytes(5)), 0, 12),
            'course_id' => $course->id,
            'program_session_id' => $programSession->id,
            'title' => $programSession->title,
            'session_date' => now()->format('Y-m-d'),
            'start_time' => now()->subMinutes(10)->format('H:i:s'),
            'end_time' => now()->addMinutes(50)->format('H:i:s'),
            'sort_order' => 1,
            'status' => 'scheduled',
        ]);

        // 1. Course starts with a normal regular online room
        $roomService = app(OnlineRoomService::class);
        $regularRoom = $roomService->ensure($course);
        $this->assertNotNull($regularRoom);
        $this->assertFalse((bool) $regularRoom->is_quick);

        // 2. Simulate Admin quickStore overwriting courses.online_room_id with a quick room that later expired
        $expiredQuickRoom = OnlineRoom::query()->create([
            'title' => $course->title.' · Họp nhanh',
            'description' => 'Họp nhanh cũ',
            'room_code' => 'quick-exp-'.uniqid(),
            'host_id' => $teacher->id,
            'scheduled_start' => now()->subHours(2),
            'scheduled_end' => now()->subHour(),
            'status' => 'scheduled',
            'access_type' => 'students',
            'max_participants' => 20,
            'waiting_room' => false,
            'is_quick' => true,
        ]);
        $course->forceFill(['online_room_id' => $expiredQuickRoom->id])->save();

        // 3. Teacher hitting stale expired quick room URL on lobby recovers regular room (NEVER classroom.index!)
        $this->actingAs($teacher);
        $this->get(route('classroom.lobby', $expiredQuickRoom->id))
            ->assertRedirect(route('classroom.lobby', $regularRoom->id));

        $this->assertSame('ended', $expiredQuickRoom->fresh()->status);
        $this->assertSame((int) $regularRoom->id, (int) $course->fresh()->online_room_id);

        // Following recovered lobby auto-joins teacher straight into the classroom room
        $this->get(route('classroom.lobby', $regularRoom->id))
            ->assertRedirect(route('classroom.room', $regularRoom->id));

        // 4. Re-attach expired quick room to verify enter() & room() & dashboard recovery too
        Course::query()->whereKey($course->id)->update(['online_room_id' => $expiredQuickRoom->id]);
        $this->post(route('classroom.enter', $expiredQuickRoom->id))
            ->assertRedirect(route('classroom.lobby', $regularRoom->id));

        Course::query()->whereKey($course->id)->update(['online_room_id' => $expiredQuickRoom->id]);
        $this->get(route('classroom.room', $expiredQuickRoom->id))
            ->assertRedirect(route('classroom.room', $regularRoom->id));

        // 5. Re-attach expired quick room -> Teacher Dashboard & Course Manage auto-recover regular room
        Course::query()->whereKey($course->id)->update(['online_room_id' => $expiredQuickRoom->id]);
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('classroom.lobby', $regularRoom->id), false)
            ->assertDontSee(route('classroom.lobby', $expiredQuickRoom->id), false);
        $this->assertSame((int) $regularRoom->id, (int) $course->fresh()->online_room_id);

        Course::query()->whereKey($course->id)->update(['online_room_id' => $expiredQuickRoom->id]);
        $this->get(route('teacher.course.show', $course->id))
            ->assertOk()
            ->assertSee(route('classroom.lobby', $regularRoom->id), false);
        $this->assertSame((int) $regularRoom->id, (int) $course->fresh()->online_room_id);

        // 5b. Teacher schedule calendar also recovers regular room when quick room expired
        Course::query()->whereKey($course->id)->update(['online_room_id' => $expiredQuickRoom->id]);
        $this->get(route('teacher.schedule'))
            ->assertOk()
            ->assertDontSee(route('classroom.lobby', $expiredQuickRoom->id), false);
        $this->assertSame((int) $regularRoom->id, (int) $course->fresh()->online_room_id);

        // 5c. Student hitting expired quick room URL on lobby also recovers regular room (NEVER classroom.index!)
        Course::query()->whereKey($course->id)->update(['online_room_id' => $expiredQuickRoom->id]);
        $this->actingAs($student)
            ->get(route('classroom.lobby', $expiredQuickRoom->id))
            ->assertRedirect(route('classroom.lobby', $regularRoom->id));
        $this->assertSame((int) $regularRoom->id, (int) $course->fresh()->online_room_id);
        $this->actingAs($teacher);

        // 6. Truly detached expired quick room redirects Teacher to dashboard (homePath), NEVER classroom.index
        $detachedQuickRoom = OnlineRoom::query()->create([
            'title' => 'Họp nhanh độc lập',
            'room_code' => 'quick-solo-'.uniqid(),
            'host_id' => $teacher->id,
            'scheduled_start' => now()->subHours(3),
            'scheduled_end' => now()->subHours(2),
            'status' => 'ended',
            'access_type' => 'students',
            'max_participants' => 20,
            'waiting_room' => false,
            'is_quick' => true,
        ]);

        $this->get(route('classroom.lobby', $detachedQuickRoom->id))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('error', 'Phòng họp nhanh đã hết thời gian.');

        // Admin visiting detached expired quick room goes to admin.classrooms.index
        $this->actingAs($admin)
            ->get(route('classroom.lobby', $detachedQuickRoom->id))
            ->assertRedirect(route('admin.classrooms.index'))
            ->assertSessionHas('error', 'Phòng họp nhanh đã hết thời gian.');
    }
}
