<?php

namespace App\Http\Requests\Admin;

use App\Models\OnlineRoom;
use App\Support\AdminPermission;
use App\Support\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveClassroomRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAdmin(AdminPermission::CLASSROOMS_MANAGE) === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(self::mergeDateTimeFields($this->all()));
    }

    /**
     * Gộp cặp input ngày + giờ 24h (`*_date` + `*_time`) thành giá trị `scheduled_start` / `scheduled_end`
     * chuẩn để không phụ thuộc `<input type="datetime-local">` (vốn hiển thị SA/CH trên trình duyệt tiếng Việt).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function mergeDateTimeFields(array $input): array
    {
        $merged = [];

        foreach (['scheduled_start', 'scheduled_end'] as $field) {
            $dateKey = $field.'_date';
            $timeKey = $field.'_time';

            if (! array_key_exists($dateKey, $input) && ! array_key_exists($timeKey, $input)) {
                continue;
            }

            $merged[$field] = self::combineDateTime24h(
                (string) ($input[$dateKey] ?? ''),
                (string) ($input[$timeKey] ?? '')
            );
        }

        return $merged;
    }

    public static function combineDateTime24h(string $dateRaw, string $timeRaw): ?string
    {
        $date = trim($dateRaw);
        $time = trim($timeRaw);

        if ($date === '' && $time === '') {
            return null;
        }

        if ($date === '' || $time === '') {
            return '__invalid_datetime__';
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return '__invalid_datetime__';
        }

        [$year, $month, $day] = array_map('intval', explode('-', $date));
        if (! checkdate($month, $day, $year)) {
            return '__invalid_datetime__';
        }

        $normalizedTime = self::normalizeTime24h($time);
        if ($normalizedTime === null) {
            return '__invalid_datetime__';
        }

        return "{$date} {$normalizedTime}:00";
    }

    public static function normalizeTime24h(string $raw): ?string
    {
        $clean = preg_replace('/[^\d:]/', '', trim($raw)) ?? '';

        if (preg_match('/^(\d{1,2}):(\d{1,2})$/', $clean, $m) === 1) {
            $h = (int) $m[1];
            $min = (int) $m[2];
        } elseif (preg_match('/^(\d{3,4})$/', $clean) === 1) {
            $h = (int) substr($clean, 0, -2);
            $min = (int) substr($clean, -2);
        } elseif (preg_match('/^(\d{1,2})$/', $clean) === 1) {
            $h = (int) $clean;
            $min = 0;
        } else {
            return null;
        }

        if ($h < 0 || $h > 23 || $min < 0 || $min > 59) {
            return null;
        }

        return sprintf('%02d:%02d', $h, $min);
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:255'],
            'description' => ['nullable', 'string'],
            'host_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where(function ($query) {
                    $query->whereIn('role', [UserRole::ADMIN, UserRole::MANAGER_TEACHER, UserRole::SALE, UserRole::TEACHER, UserRole::LECTURER]);
                }),
            ],
            'scheduled_start' => ['nullable', 'date'],
            'scheduled_end' => ['nullable', 'date', 'after:scheduled_start'],
            'status' => ['required', Rule::in(array_keys(OnlineRoom::statusLabels()))],
            'access_type' => ['required', Rule::in(array_keys(OnlineRoom::accessTypeLabels()))],
            'max_participants' => ['required', 'integer', 'min:1', 'max:200'],
            'waiting_room' => ['nullable'],
            'room_password' => ['nullable', 'string', 'max:100'],
            'presets' => ['nullable', 'array'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Vui lòng nhập tên phòng học.',
            'title.min' => 'Tên phòng học phải có ít nhất 3 ký tự.',
            'host_id.required' => 'Vui lòng chọn giáo viên chủ trì.',
            'host_id.exists' => 'Giáo viên chủ trì không hợp lệ.',
            'status.required' => 'Vui lòng chọn trạng thái phòng.',
            'access_type.required' => 'Vui lòng chọn quyền truy cập.',
            'max_participants.required' => 'Vui lòng nhập số người tối đa.',
            'scheduled_start.date' => 'Thời gian bắt đầu không hợp lệ. Nhập đủ ngày và giờ theo định dạng 24 giờ (HH:mm).',
            'scheduled_end.date' => 'Thời gian kết thúc không hợp lệ. Nhập đủ ngày và giờ theo định dạng 24 giờ (HH:mm).',
            'scheduled_end.after' => 'Thời gian kết thúc phải sau thời gian bắt đầu.',
        ];
    }
}
