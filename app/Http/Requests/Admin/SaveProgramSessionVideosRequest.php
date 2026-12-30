<?php

namespace App\Http\Requests\Admin;

use App\Support\AdminPermission;
use Illuminate\Foundation\Http\FormRequest;

class SaveProgramSessionVideosRequest extends FormRequest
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
            'videos' => ['present', 'array', 'max:50'],
            'videos.*.id' => ['nullable', 'string', 'max:64'],
            'videos.*.category' => ['nullable', 'string', 'in:video,vocab,grammar'],
            'videos.*.title' => ['nullable', 'string', 'max:255'],
            'videos.*.video_url' => ['required', 'string', 'max:1000'],
            'videos.*.source_type' => ['nullable', 'string', 'max:32'],
            'videos.*.duration' => ['nullable', 'string', 'max:20'],
            'videos.*.file_size' => ['nullable', 'string', 'max:30'],
            'videos.*.visible' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'videos.present' => 'Danh sách video không hợp lệ.',
            'videos.*.video_url.required' => 'Thêm liên kết hoặc tải video lên trước khi lưu.',
        ];
    }
}
