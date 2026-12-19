<?php

namespace Database\Seeders;

use App\Models\OnlineRoom;
use App\Models\User;
use Illuminate\Database\Seeder;

class LocalClassroomPreviewSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $hosts = User::query()->where('role', 'teacher')->orderBy('id')->pluck('id');
        if ($hosts->isEmpty()) {
            return;
        }

        $titles = [
            'Lớp tiếng Hàn cơ bản · Buổi 1',
            'Khóa định hướng online · Làm quen với tiếng Hàn',
            'Khóa luyện giao tiếp · Buổi 2',
            'Tiếng Hàn sơ cấp · Bài 4: 날짜와 요일',
            'Tiếng Hàn sơ cấp · Bài 4: Ngày và thứ',
            'Tiếng Hàn trung cấp · Bài 10: 가족',
            'Luyện từ vựng · Bài 12: 공공장소',
            'Luyện nghe · Bài 4: 병원',
            'Ôn tập giao tiếp · Buổi 3',
        ];

        foreach ($titles as $index => $title) {
            $live = $index < 4;
            OnlineRoom::query()->firstOrCreate(
                ['room_code' => 'sunny-preview-'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT)],
                [
                    'title' => $title,
                    'host_id' => $hosts[$index % $hosts->count()],
                    'scheduled_start' => $live ? now()->subMinutes(15) : now()->addDays($index - 3)->setTime(19, 30),
                    'scheduled_end' => $live ? now()->addHours(2) : now()->addDays($index - 3)->setTime(21, 30),
                    'status' => $live ? 'live' : 'scheduled',
                    'access_type' => 'students',
                    'max_participants' => 50,
                    'waiting_room' => false,
                    'is_quick' => false,
                ]
            );
        }
    }
}
