<?php

namespace App\Http\Requests\Admin;

use App\Support\AdminPermission;
use Illuminate\Foundation\Http\FormRequest;

class SaveCourseSessionRecordVideosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) ($this->user()?->canAdmin(AdminPermission::COURSES_MANAGE) || $this->user()?->canAdmin(AdminPermission::PROGRAMS_MANAGE));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'course_id' => ['required', 'integer', 'min:1'],
            'program_session_id' => ['required', 'integer', 'min:1'],
            'videos' => ['required', 'array', 'min:1', 'max:20'],
            'videos.*.id' => ['nullable', 'string', 'max:64'],
            'videos.*.title' => ['nullable', 'string', 'max:255'],
            'videos.*.url' => ['required', 'string', 'max:1000'],
            'videos.*.source_type' => ['nullable', 'string', 'max:32'],
            'videos.*.duration' => ['nullable', 'string', 'max:20'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'course_id.required' => 'Vui lòng chọn khóa học.',
            'program_session_id.required' => 'Vui lòng chọn buổi học.',
            'videos.required' => 'Thêm ít nhất 1 video record trước khi lưu.',
            'videos.min' => 'Thêm ít nhất 1 video record trước khi lưu.',
            'videos.*.url.required' => 'Mỗi phần record cần có liên kết hoặc tệp video.',
        ];
    }
}
