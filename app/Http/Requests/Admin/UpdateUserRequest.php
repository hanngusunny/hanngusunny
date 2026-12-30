<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Support\AdminPermission;
use App\Support\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        if (! $actor?->canAdmin(AdminPermission::MEMBERS_MANAGE)) {
            return false;
        }

        $target = User::query()->find((int) $this->route('id'));
        if ($target !== null && ! AdminPermission::canManageAccount($actor, $target)) {
            return false;
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        $phone = \App\Models\User::normalizePhone((string) $this->input('phone', ''));
        $studentCode = strtoupper(trim((string) $this->input('student_code', '')));
        $rawCourseIds = $this->input('course_ids', []);

        if (is_string($rawCourseIds)) {
            $rawCourseIds = array_filter(array_map('trim', explode(',', $rawCourseIds)));
        }
        $courseIds = is_array($rawCourseIds)
            ? array_values(array_unique(array_filter(array_map('intval', $rawCourseIds), static fn (int $id): bool => $id > 0)))
            : [];

        $this->merge([
            'phone' => $phone !== '' ? $phone : null,
            'username' => trim((string) $this->input('username', '')),
            'email' => trim((string) $this->input('email', '')),
            'full_name' => trim((string) $this->input('full_name', '')),
            'student_code' => $studentCode !== '' ? $studentCode : null,
            'course_id' => ((int) $this->input('course_id', 0)) > 0 ? (int) $this->input('course_id') : null,
            'course_ids' => $courseIds,
        ]);
    }

    public function rules(): array
    {
        $id = (int) $this->route('id');
        $allowedRoles = array_keys(UserRole::assignableRolesFor($this->user()));

        return [
            'full_name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'min:9', 'max:20', 'regex:/^[0-9+\-\s\.]+$/', Rule::unique('users', 'phone')->ignore($id)],
            'username' => ['nullable', 'string', 'min:3', 'max:50', Rule::unique('users', 'username')->ignore($id)],
            'email' => ['required', 'email', 'max:120', Rule::unique('users', 'email')->ignore($id)],
            'password' => ['nullable', 'string', 'min:6', 'max:255'],
            'role' => ['required', Rule::in($allowedRoles)],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'student_code' => ['nullable', 'string', 'max:32', Rule::unique('users', 'student_code')->ignore($id)],
            'course_id' => ['nullable', 'integer', Rule::exists('courses', 'id')->where('status', 'active')->where('is_hidden', false)],
            'course_ids' => ['nullable', 'array'],
            'course_ids.*' => ['integer', 'exists:courses,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'full_name.required' => 'Vui lòng nhập họ tên.',
            'full_name.min' => 'Họ tên tối thiểu 2 ký tự.',
            'phone.required' => 'Vui lòng nhập số điện thoại.',
            'phone.min' => 'Số điện thoại chưa đúng định dạng',
            'phone.max' => 'Số điện thoại chưa đúng định dạng',
            'phone.regex' => 'Số điện thoại chưa đúng định dạng',
            'phone.unique' => 'Số điện thoại đã được sử dụng.',
            'username.min' => 'Tên đăng nhập tối thiểu 3 ký tự.',
            'username.unique' => 'Tên đăng nhập đã được sử dụng.',
            'email.required' => 'Vui lòng nhập email',
            'email.email' => 'Email chưa đúng định dạng',
            'email.unique' => 'Email đã được sử dụng.',
            'password.min' => 'Mật khẩu tối thiểu 6 ký tự',
            'role.in' => 'Bạn không có quyền gán vai trò này.',
            'student_code.unique' => 'Mã học viên đã được sử dụng.',
            'course_id.exists' => 'Khóa học được chọn không còn hoạt động.',
            'course_ids.*.exists' => 'Khóa học được chọn không tồn tại.',
        ];
    }
}
