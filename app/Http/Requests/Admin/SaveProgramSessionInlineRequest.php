<?php

namespace App\Http\Requests\Admin;

use App\Support\AdminPermission;
use Illuminate\Foundation\Http\FormRequest;

class SaveProgramSessionInlineRequest extends FormRequest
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
            'session_id' => ['nullable', 'integer'],
            'level_id' => ['nullable', 'integer'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Vui lòng nhập tên bài học.',
            'title.max' => 'Tên bài học không vượt quá 255 ký tự.',
        ];
    }
}
