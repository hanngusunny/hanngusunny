<?php

namespace App\Http\Requests;

use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;

class StoreVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('dob') && is_string($this->dob)) {
            $raw = trim($this->dob);
            if ($raw !== '') {
                $normalized = str_replace('/', '-', $raw);
                try {
                    $c = Carbon::parse($normalized);
                    $this->merge(['dob' => $c->format('Y-m-d H:i:s')]);
                } catch (\Throwable) {
                    // leave raw value so validator triggers error message
                }
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'student_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:50'],
            'dob' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'student_name.required' => 'Vui lòng nhập Họ và Tên học viên.',
            'phone.required' => 'Vui lòng nhập Số điện thoại.',
            'dob.required' => 'Vui lòng nhập Ngày tháng năm sinh.',
            'dob.date' => 'Ngày tháng năm sinh không đúng định dạng (Ví dụ: 25/11/2000 hoặc 25/11/2000 14:30).',
        ];
    }
}
