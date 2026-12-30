<?php

namespace App\Http\Requests\Admin;

use App\Support\AdminPermission;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCourseExamSelectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAdmin(AdminPermission::COURSES_MANAGE) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'selected_exam_ids' => ['nullable', 'array'],
            'selected_exam_ids.*' => ['integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'selected_exam_ids.array' => 'Danh sách bài thi được chọn không hợp lệ.',
            'selected_exam_ids.*.integer' => 'Mã bài thi không hợp lệ.',
        ];
    }
}
