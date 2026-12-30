<?php

namespace App\Http\Requests\Admin;

use App\Support\AdminPermission;
use Illuminate\Foundation\Http\FormRequest;

class SaveProgramAssessmentDrawerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAdmin(AdminPermission::PROGRAMS_MANAGE) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'program_id' => ['nullable', 'integer'],
            'assessment_id' => ['nullable', 'integer'],
            'title' => ['required', 'string', 'max:255'],
            'assessment_kind' => ['nullable', 'string', 'in:test,exam'],
            'exam_type' => ['nullable', 'string', 'in:midterm,final,periodic,placement'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:600'],
            'pass_score' => ['nullable', 'integer', 'min:0', 'max:100'],
            'max_attempts' => ['nullable', 'integer', 'min:0', 'max:20'],
            'sections' => ['nullable', 'array', 'max:20'],
            'sections.*.id' => ['nullable', 'string', 'max:64'],
            'sections.*.title' => ['nullable', 'string', 'max:140'],
            'preparation_notes' => ['nullable', 'string', 'max:1000'],
            'important_notes' => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Vui lòng nhập tên bài thi.',
            'duration_minutes.required' => 'Vui lòng nhập thời lượng làm bài.',
            'duration_minutes.min' => 'Thời lượng tối thiểu 1 phút.',
            'preparation_notes.max' => 'Chuẩn bị trước khi bắt đầu tối đa 1000 ký tự.',
            'important_notes.max' => 'Lưu ý tối đa 300 ký tự.',
        ];
    }
}
