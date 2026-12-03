<?php

namespace App\Http\Requests\Student;

use App\Models\CourseSessionReflection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSessionReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'highlights' => ['nullable', 'array', 'max:'.count(CourseSessionReflection::HIGHLIGHT_OPTIONS)],
            'highlights.*' => ['string', Rule::in(CourseSessionReflection::HIGHLIGHT_OPTIONS)],
            'comment' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rating.required' => 'Vui lòng chọn số sao đánh giá buổi học.',
            'rating.integer' => 'Số sao đánh giá không hợp lệ.',
            'rating.min' => 'Số sao đánh giá phải từ 1 đến 5.',
            'rating.max' => 'Số sao đánh giá phải từ 1 đến 5.',
            'highlights.array' => 'Danh sách điểm nổi bật không hợp lệ.',
            'highlights.*.in' => 'Điểm nổi bật được chọn không hợp lệ.',
            'comment.string' => 'Nội dung góp ý không hợp lệ.',
            'comment.max' => 'Nội dung góp ý tối đa 1000 ký tự.',
        ];
    }
}
