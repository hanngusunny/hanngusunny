<?php

namespace Tests\Unit;

use App\Models\Course;
use App\Models\CourseMember;
use App\Models\CourseSessionAttendance;
use App\Services\ClassroomService;
use App\Services\OnlineRoomService;
use App\Services\ProgramCourseSyncService;
use App\Services\StudentSessionCatalogService;
use App\Services\TeacherCourseManageService;
use App\Services\TeacherGradingService;
use App\Support\RichContent;
use App\Support\StudentQuizGrader;
use ReflectionMethod;
use Tests\TestCase;

class TeacherCourseManageServiceTest extends TestCase
{
    private function makeService(): TeacherCourseManageService
    {
        return new TeacherCourseManageService(
            $this->createMock(ProgramCourseSyncService::class),
            $this->createMock(OnlineRoomService::class),
            $this->createMock(ClassroomService::class),
            $this->createMock(StudentSessionCatalogService::class),
            $this->createMock(StudentQuizGrader::class),
            $this->createMock(RichContent::class),
            $this->createMock(TeacherGradingService::class),
        );
    }

    public function test_resolve_program_tag_normalizes_all_six_canonical_levels(): void
    {
        $service = $this->makeService();
        $course = new Course(['title' => 'Khoá mẫu']);

        $cases = [
            ['Định hướng đầu vào', 'dinh-huong', 'Định hướng', 'slate'],
            ['Sơ cấp 1 (SC1)', 'so-cap-1', 'Sơ cấp 1', 'blue'],
            ['Sơ cấp 2', 'so-cap-2', 'Sơ cấp 2', 'teal'],
            ['SC2', 'so-cap-2', 'Sơ cấp 2', 'teal'],
            ['Topik 2', 'topik-2', 'Topik 2', 'orange'],
            ['Trung cấp 1', 'trung-cap', 'Trung cấp', 'green'],
            ['TOPIK 3 - 4', 'topik-3-4', 'Topik 3-4', 'purple'],
        ];

        foreach ($cases as [$input, $expectedKey, $expectedLabel, $expectedTone]) {
            $tag = $service->resolveProgramTag($course, $input);

            $this->assertSame($expectedKey, $tag['key'], "Failed key for: {$input}");
            $this->assertSame($expectedLabel, $tag['label'], "Failed label for: {$input}");
            $this->assertSame($expectedTone, $tag['tone'], "Failed tone for: {$input}");
        }
    }

    public function test_resolve_member_tag_matches_package_fallback_and_explicit_types(): void
    {
        $service = $this->makeService();
        $dhCourse = new Course(['title' => 'Khoá DH-1108']);

        // Khi package_type là null trên khóa DH (159 buổi), suy luận đồng nhất thành Combo Topik 4 -> Topik 3-4
        $implicitCombo4 = new CourseMember(['package_type' => null]);
        $tagCombo4 = $service->resolveMemberTag($dhCourse, $implicitCombo4, 'Sơ cấp 1', 159);
        $this->assertSame('topik-3-4', $tagCombo4['key']);
        $this->assertSame('Topik 3-4', $tagCombo4['label']);
        $this->assertTrue($tagCombo4['is_combo']);

        // Khi chọn tường minh combo_topik2 -> Topik 2 (orange)
        $combo2 = new CourseMember(['package_type' => 'combo_topik2']);
        $tagCombo2 = $service->resolveMemberTag($dhCourse, $combo2, 'Sơ cấp 1', 159);
        $this->assertSame('topik-2', $tagCombo2['key']);
        $this->assertSame('Topik 2', $tagCombo2['label']);
        $this->assertSame('orange', $tagCombo2['tone']);
        $this->assertTrue($tagCombo2['is_combo']);

        // Khi chọn tường minh khóa lẻ -> lấy đúng nhãn trình độ hiện tại của khóa (Sơ cấp 1)
        $single = new CourseMember(['package_type' => 'single']);
        $tagSingle = $service->resolveMemberTag($dhCourse, $single, 'Sơ cấp 1', 159);
        $this->assertSame('so-cap-1', $tagSingle['key']);
        $this->assertSame('Sơ cấp 1', $tagSingle['label']);
        $this->assertSame('blue', $tagSingle['tone']);
        $this->assertFalse($tagSingle['is_combo']);
    }

    public function test_order_option_map_sorts_canonically_with_all_first(): void
    {
        $service = $this->makeService();

        $ordered = $service->orderOptionMap([
            'topik-3-4' => 'Topik 3-4',
            'custom-giao-tiep' => 'Giao tiếp',
            'so-cap-2' => 'Sơ cấp 2',
            'all' => 'Tất cả',
            'dinh-huong' => 'Định hướng',
            'trung-cap' => 'Trung cấp',
            'combo-topik-2' => 'Combo · Topik 2',
            'le-topik-2' => 'Lẻ · Topik 2',
            'so-cap-1' => 'Sơ cấp 1',
        ]);

        $this->assertSame(
            [
                'all',
                'dinh-huong',
                'so-cap-1',
                'so-cap-2',
                'combo-topik-2',
                'le-topik-2',
                'trung-cap',
                'topik-3-4',
                'custom-giao-tiep',
            ],
            array_keys($ordered)
        );
    }

    public function test_weekly_work_and_attendance_cells_follow_figma_tones(): void
    {
        $service = $this->makeService();
        $workMethod = new ReflectionMethod($service, 'formatWorkCell');
        $workMethod->setAccessible(true);

        $attMethod = new ReflectionMethod($service, 'formatAttendanceCell');
        $attMethod->setAccessible(true);

        // BT Trước/Sau buổi / Bài kiểm tra theo tuần (3 buổi)
        $this->assertSame(['text' => '3/3 bài', 'tone' => 'green'], [
            'text' => $workMethod->invoke($service, 3, 3, TeacherCourseManageService::FILTER_WEEK)['text'],
            'tone' => $workMethod->invoke($service, 3, 3, TeacherCourseManageService::FILTER_WEEK)['tone'],
        ]);
        $this->assertSame(['text' => '2/3 bài', 'tone' => 'yellow'], [
            'text' => $workMethod->invoke($service, 2, 3, TeacherCourseManageService::FILTER_WEEK)['text'],
            'tone' => $workMethod->invoke($service, 2, 3, TeacherCourseManageService::FILTER_WEEK)['tone'],
        ]);
        $this->assertSame(['text' => '1/3 bài', 'tone' => 'red'], [
            'text' => $workMethod->invoke($service, 1, 3, TeacherCourseManageService::FILTER_WEEK)['text'],
            'tone' => $workMethod->invoke($service, 1, 3, TeacherCourseManageService::FILTER_WEEK)['tone'],
        ]);
        $this->assertSame(['text' => '0/3 bài', 'tone' => 'gray'], [
            'text' => $workMethod->invoke($service, 0, 3, TeacherCourseManageService::FILTER_WEEK)['text'],
            'tone' => $workMethod->invoke($service, 0, 3, TeacherCourseManageService::FILTER_WEEK)['tone'],
        ]);

        // Chuyên cần theo tuần (3 buổi)
        $this->assertSame(['text' => '3/3 buổi', 'tone' => 'green'], [
            'text' => $attMethod->invoke($service, 3, 3, TeacherCourseManageService::FILTER_WEEK, CourseSessionAttendance::STATUS_PRESENT)['text'],
            'tone' => $attMethod->invoke($service, 3, 3, TeacherCourseManageService::FILTER_WEEK, CourseSessionAttendance::STATUS_PRESENT)['tone'],
        ]);
        $this->assertSame(['text' => '2/3 buổi', 'tone' => 'yellow'], [
            'text' => $attMethod->invoke($service, 2, 3, TeacherCourseManageService::FILTER_WEEK, CourseSessionAttendance::STATUS_LATE)['text'],
            'tone' => $attMethod->invoke($service, 2, 3, TeacherCourseManageService::FILTER_WEEK, CourseSessionAttendance::STATUS_LATE)['tone'],
        ]);
        $this->assertSame(['text' => '1/3 buổi', 'tone' => 'red'], [
            'text' => $attMethod->invoke($service, 1, 3, TeacherCourseManageService::FILTER_WEEK, CourseSessionAttendance::STATUS_ABSENT)['text'],
            'tone' => $attMethod->invoke($service, 1, 3, TeacherCourseManageService::FILTER_WEEK, CourseSessionAttendance::STATUS_ABSENT)['tone'],
        ]);
        $this->assertSame(['text' => '0/3 buổi', 'tone' => 'red'], [
            'text' => $attMethod->invoke($service, 0, 3, TeacherCourseManageService::FILTER_WEEK, CourseSessionAttendance::STATUS_ABSENT)['text'],
            'tone' => $attMethod->invoke($service, 0, 3, TeacherCourseManageService::FILTER_WEEK, CourseSessionAttendance::STATUS_ABSENT)['tone'],
        ]);

        // Chế độ Buổi học (FILTER_SESSION)
        $this->assertSame(['text' => 'Đã làm', 'tone' => 'done-text'], [
            'text' => $workMethod->invoke($service, 1, 1, TeacherCourseManageService::FILTER_SESSION)['text'],
            'tone' => $workMethod->invoke($service, 1, 1, TeacherCourseManageService::FILTER_SESSION)['tone'],
        ]);
        $this->assertSame(['text' => 'Chưa làm', 'tone' => 'missing-text'], [
            'text' => $workMethod->invoke($service, 0, 1, TeacherCourseManageService::FILTER_SESSION)['text'],
            'tone' => $workMethod->invoke($service, 0, 1, TeacherCourseManageService::FILTER_SESSION)['tone'],
        ]);
        $this->assertSame(['text' => '—', 'tone' => 'muted'], [
            'text' => $workMethod->invoke($service, 0, 0, TeacherCourseManageService::FILTER_SESSION)['text'],
            'tone' => $workMethod->invoke($service, 0, 0, TeacherCourseManageService::FILTER_SESSION)['tone'],
        ]);

        $this->assertSame(['text' => 'Có mặt', 'tone' => 'green'], [
            'text' => $attMethod->invoke($service, 1, 1, TeacherCourseManageService::FILTER_SESSION, CourseSessionAttendance::STATUS_PRESENT)['text'],
            'tone' => $attMethod->invoke($service, 1, 1, TeacherCourseManageService::FILTER_SESSION, CourseSessionAttendance::STATUS_PRESENT)['tone'],
        ]);
        $this->assertSame(['text' => 'Đi muộn', 'tone' => 'yellow'], [
            'text' => $attMethod->invoke($service, 1, 1, TeacherCourseManageService::FILTER_SESSION, CourseSessionAttendance::STATUS_LATE)['text'],
            'tone' => $attMethod->invoke($service, 1, 1, TeacherCourseManageService::FILTER_SESSION, CourseSessionAttendance::STATUS_LATE)['tone'],
        ]);
        $this->assertSame(['text' => 'Vắng', 'tone' => 'red'], [
            'text' => $attMethod->invoke($service, 0, 1, TeacherCourseManageService::FILTER_SESSION, CourseSessionAttendance::STATUS_ABSENT)['text'],
            'tone' => $attMethod->invoke($service, 0, 1, TeacherCourseManageService::FILTER_SESSION, CourseSessionAttendance::STATUS_ABSENT)['tone'],
        ]);
    }

    public function test_package_config_matches_figma_commitment_limits(): void
    {
        $service = $this->makeService();
        $method = new ReflectionMethod($service, 'resolvePackageConfig');
        $method->setAccessible(true);

        $course = new Course(['title' => 'Khoá DH-1108']);

        $topik4 = $method->invoke($service, $course, new CourseMember(['package_type' => 'combo_topik4']), 159);
        $this->assertSame(16, $topik4['limit']);
        $this->assertSame('Cam kết đầu ra', $topik4['title']);

        $topik2 = $method->invoke($service, $course, new CourseMember(['package_type' => 'combo_topik2']), 50);
        $this->assertSame(6, $topik2['limit']);
        $this->assertSame('Cam kết đầu ra', $topik2['title']);

        $single = $method->invoke($service, $course, new CourseMember(['package_type' => 'single']), 20);
        $this->assertNull($single['limit']);
        $this->assertSame('Quỹ vi phạm', $single['title']);
    }

    public function test_course_week_order_map_is_continuous_ascending_across_levels_and_years(): void
    {
        $service = $this->makeService();

        // Các buổi học vắt ngang nhiều cấp độ (SC1 -> SC2 -> TC) và chuyển năm (2026 -> 2027)
        $sessions = [
            ['id' => 1, 'week_key' => '2026-W35', 'level_title' => 'Sơ cấp 1'],
            ['id' => 2, 'week_key' => '2026-W35', 'level_title' => 'Sơ cấp 1'],
            ['id' => 3, 'week_key' => '2026-W36', 'level_title' => 'Sơ cấp 1'],
            ['id' => 4, 'week_key' => '2026-W52', 'level_title' => 'Sơ cấp 2'],
            ['id' => 5, 'week_key' => '2027-W01', 'level_title' => 'Sơ cấp 2'],
            ['id' => 6, 'week_key' => '2027-W02', 'level_title' => 'Trung cấp'],
            ['id' => 7, 'week_key' => '', 'level_title' => 'Trung cấp'],
        ];

        $map = $service->buildCourseWeekOrderMap($sessions);

        $this->assertSame([
            '2026-W35' => 1,
            '2026-W36' => 2,
            '2026-W52' => 3,
            '2027-W01' => 4,
            '2027-W02' => 5,
        ], $map);

        $dropdownMethod = new ReflectionMethod($service, 'formatWeekDropdownLabel');
        $dropdownMethod->setAccessible(true);
        $fullMethod = new ReflectionMethod($service, 'formatWeekFullRangeLabel');
        $fullMethod->setAccessible(true);

        $this->assertSame('Tuần 1 (24/08 – 30/08)', $dropdownMethod->invoke($service, '2026-W35', $map['2026-W35']));
        $this->assertSame('Tuần 4 (04/01 – 10/01)', $dropdownMethod->invoke($service, '2027-W01', $map['2027-W01']));
        $this->assertSame('Tuần 4 · 04/01 – 10/01/2027', $fullMethod->invoke($service, '2027-W01', $map['2027-W01']));
    }
}
