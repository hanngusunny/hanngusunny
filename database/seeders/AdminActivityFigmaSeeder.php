<?php

namespace Database\Seeders;

use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AdminActivityFigmaSeeder extends Seeder
{
    /**
     * Add repeatable local-only data for the four admin activity screens.
     * The stable demo usernames and session codes make re-running this seeder safe.
     */
    public function run(): void
    {
        $course = DB::table('courses')->where('status', 'active')->orderBy('id')->first();
        $teacher = $course ? DB::table('users')->where('id', $course->teacher_id)->first() : null;

        if (! $course || ! $teacher) {
            $this->command?->warn('Bỏ qua dữ liệu hoạt động mẫu: cần có khóa học hoạt động và giáo viên.');

            return;
        }

        $students = [];
        $studentNames = [
            'Đinh Tuấn Kiệt',
            'Phan Ngọc Ánh',
            'Lương Bảo Châu',
            'Vũ Gia Hân',
            'Trần Thu Hà',
            'Lê Thị Quỳnh Chi',
            'Hà Minh Thư',
            'Đào Thu Tâm',
            'Nguyễn Quang Tuấn',
            'Vũ Thu Hằng',
        ];
        $studentCodes = ['DH-1301', 'DH-1302', 'DH-1102', 'DH-1205', 'DH-1108', 'DH-1206', 'DH-1103', 'DH-1303', 'DH-1109', 'DH-1401'];

        DB::transaction(function () use ($course, $teacher, $studentNames, $studentCodes, &$students): void {
            foreach ($studentNames as $index => $name) {
                $number = $index + 1;
                $username = sprintf('figma-student-%02d', $number);
                $studentCode = $studentCodes[$index];
                $student = DB::table('users')->where('username', $username)->first();

                if (! $student) {
                    $studentId = DB::table('users')->insertGetId([
                        'username' => $username,
                        'email' => $username.'@example.test',
                        'password' => Hash::make(Str::random(48)),
                        'full_name' => $name,
                        'student_code' => $studentCode,
                        'role' => 'student',
                        'status' => 'active',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $student = DB::table('users')->where('id', $studentId)->first();
                } else {
                    DB::table('users')->where('id', $student->id)->update([
                        'full_name' => $name,
                        'student_code' => $studentCode,
                        'updated_at' => now(),
                    ]);
                    $student->full_name = $name;
                    $student->student_code = $studentCode;
                }

                $students[] = $student;

                DB::table('course_members')->updateOrInsert(
                    ['course_id' => $course->id, 'user_id' => $student->id],
                    [
                        'status' => 'active',
                        'joined_at' => now()->subDays(30),
                        'left_at' => null,
                        'completed_at' => null,
                        'active_user_key' => $student->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );
            }

            $weekStart = CarbonImmutable::now()->startOfWeek();
            $weekKey = $weekStart->format('o-\\WW');
            $now = now();

            // Weekly teacher feedback rows.
            $comments = [
                'Tham gia chưa đều, vắng 1 buổi không báo trước.',
                'Dịch đúng nghĩa, cần chú ý cách viết 받침 ở các từ mới.',
                'Bài viết đủ ý nhưng còn lặp từ, em dùng thêm liên từ.',
                'Em nắm chắc ngữ pháp, cần luyện thêm phần nghe hội thoại dài.',
                'Em đi học đúng giờ, chuẩn bị bài đầy đủ và tiếp thu góp ý tích cực.',
            ];
            foreach (array_slice($students, 0, count($comments)) as $index => $student) {
                DB::table('course_monthly_evaluations')->updateOrInsert(
                    ['course_id' => $course->id, 'user_id' => $student->id, 'eval_month' => $weekKey],
                    [
                        'teacher_id' => $teacher->id,
                        'score_attitude' => $index === 4 ? 3 : 4,
                        'score_progress' => 4,
                        'score_participation' => $index === 4 ? 2 : 5,
                        'comment' => $comments[$index],
                        'created_at' => $weekStart->addDays(1 + $index)->setTime(9 + $index, 20),
                        'updated_at' => $weekStart->addDays(1 + $index)->setTime(9 + $index, 20),
                    ]
                );
            }

            // Five dated sessions let the feedback and attendance tabs use the real query paths.
            $sessionIds = [];
            for ($index = 0; $index < 5; $index++) {
                $day = $weekStart->addDays($index);
                $publicCode = sprintf('FGA%09d', $index + 1);
                $existing = DB::table('course_sessions')->where('public_code', $publicCode)->first();
                if ($existing) {
                    $sessionId = $existing->id;
                } else {
                    $sessionId = DB::table('course_sessions')->insertGetId([
                        'public_code' => $publicCode,
                        'course_id' => $course->id,
                        'title' => 'Buổi '.(33 + $index),
                        'session_date' => $day->toDateString(),
                        'start_time' => '19:30:00',
                        'end_time' => '21:00:00',
                        'sort_order' => 33 + $index,
                        'status' => 'completed',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
                $sessionIds[] = (int) $sessionId;

                $reflectionRows = [
                    [6, 'Phòng học online đôi lúc bị giật tiếng.', 0],
                    [5, 'Tài liệu PDF đầy đủ, dễ ôn tập trước buổi.', 0],
                    [7, 'Lịch học tối hơi muộn, em hay vào trễ vài phút.', 0],
                    [8, 'Cô giảng dễ hiểu, phần ngữ pháp (으)로 có nhiều ví dụ hay.', 5],
                ];
                foreach ($reflectionRows as [$studentIndex, $comment, $rating]) {
                    $student = $students[$studentIndex];
                    DB::table('course_session_reflections')->updateOrInsert(
                        ['course_session_id' => $sessionId, 'user_id' => $student->id],
                        [
                            'session_rating' => $rating ?: null,
                            'highlights' => $rating > 0 ? json_encode(['Giảng dễ hiểu', 'Nhiệt tình', 'Nhiều ví dụ'], JSON_UNESCAPED_UNICODE) : null,
                            'student_comment' => $comment,
                            'created_at' => $day->setTime(21, 10),
                            'updated_at' => $day->setTime(21, 10),
                        ]
                    );
                }
                $reflectionUserIds = array_map(static fn (array $row): int => (int) $students[$row[0]]->id, $reflectionRows);
                DB::table('course_session_reflections')
                    ->where('course_session_id', $sessionId)
                    ->whereIn('user_id', array_map(static fn ($student): int => (int) $student->id, $students))
                    ->whereNotIn('user_id', $reflectionUserIds)
                    ->delete();

                // Eight on time, one late, and one absent from the ten active members.
                foreach (array_slice($students, 0, 9) as $studentIndex => $student) {
                    $joinedAt = $day->setTime(19, $studentIndex === 8 ? 48 : 25 + $studentIndex);
                    $values = [
                        'joined_at' => $joinedAt,
                        'created_at' => $joinedAt,
                        'updated_at' => $joinedAt,
                    ];
                    if (Schema::hasColumn('course_session_attendance', 'attendance_status')) {
                        $values['attendance_status'] = $studentIndex === 8 ? 'late' : 'present';
                    }
                    DB::table('course_session_attendance')->updateOrInsert(
                        ['session_id' => $sessionId, 'user_id' => $student->id],
                        $values
                    );
                }
            }

            $this->seedAccessHistory($students, $weekStart);
        });

        $this->command?->info('Đã tạo dữ liệu mẫu Quản lý thành viên cho các tab truy cập, nhận xét, phản hồi và điểm danh.');
    }

    /** @param array<int, object> $students */
    private function seedAccessHistory(array $students, CarbonImmutable $weekStart): void
    {
        $accounts = [];
        foreach ([
            ['figma-activity-teacher-01', 'Mai Trinh', 'teacher'],
            ['figma-activity-teacher-02', 'Huyền Trang', 'teacher'],
            ['figma-activity-admin-01', 'Hoàng Thu Trang', 'admin'],
        ] as [$username, $name, $role]) {
            $account = DB::table('users')->where('username', $username)->first();
            if (! $account) {
                $id = DB::table('users')->insertGetId([
                    'username' => $username,
                    'email' => $username.'@example.test',
                    'password' => Hash::make(Str::random(48)),
                    'full_name' => $name,
                    'role' => $role,
                    'status' => 'active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $account = DB::table('users')->where('id', $id)->first();
            }
            $accounts[] = $account;
        }

        $people = [$students[0], $accounts[0], $accounts[2], $students[1], $accounts[1], ...array_slice($students, 2)];
        $actions = [
            ['Mở danh sách khóa học', '/khoa-hoc'],
            ['Xem lịch học', '/lich-hoc'],
            ['Mở danh sách chương trình', '/chuong-trinh'],
            ['Xem nhận xét', '/nhan-xet'],
        ];
        $now = CarbonImmutable::now();
        for ($index = 0; $index < 48; $index++) {
            $person = $people[$index % count($people)];
            $sessionKey = 'figma-activity-session-'.sprintf('%02d', $index + 1);
            $loginAt = $now->subMinutes(20 + $index * 67);
            if ($loginAt->lt($weekStart)) {
                $loginAt = $weekStart->addMinutes($index * 7);
            }
            $logoutAt = $index % 3 === 0 ? null : $loginAt->addMinutes(15 + $index % 30);
            if ($logoutAt && $logoutAt->gt($now)) {
                $logoutAt = $now;
            }
            $values = [
                'user_id' => $person->id,
                'login_at' => $loginAt,
                'logout_at' => $logoutAt,
                'last_seen_at' => $logoutAt ?: $loginAt->addMinutes(8),
                'active_seconds' => $logoutAt ? (int) $loginAt->diffInSeconds($logoutAt) : 480,
                'ip_address' => '127.0.0.1',
                'updated_at' => $logoutAt ?: $loginAt,
            ];
            $existing = DB::table('user_login_sessions')->where('user_agent', $sessionKey)->first();
            if ($existing) {
                $sessionId = $existing->id;
                DB::table('user_login_sessions')->where('id', $sessionId)->update($values);
            } else {
                $sessionId = DB::table('user_login_sessions')->insertGetId($values + [
                    'user_agent' => $sessionKey,
                    'created_at' => $loginAt,
                ]);
            }
            [$label, $path] = $actions[$index % count($actions)];
            DB::table('user_activity_logs')->updateOrInsert(
                ['login_session_id' => $sessionId, 'user_agent' => $sessionKey],
                [
                    'user_id' => $person->id,
                    'action_type' => 'page_view',
                    'action_label' => $label,
                    'http_method' => 'GET',
                    'route_path' => $path,
                    'url' => 'http://localhost'.$path,
                    'ip_address' => '127.0.0.1',
                    'context_json' => json_encode(['source' => 'figma-demo'], JSON_UNESCAPED_UNICODE),
                    'created_at' => $loginAt->addMinutes(2),
                ]
            );
        }
    }
}
