<?php

namespace App\Http\Controllers\Admin\Concerns;

use App\Models\StudyProgram;
use App\Support\Questions\QuestionParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

trait ManagesStudyPrograms
{
    protected function findProgram(int $id): ?StudyProgram
    {
        return StudyProgram::query()->find($id);
    }

    protected function archivedRedirect(StudyProgram $program): RedirectResponse
    {
        return redirect()
            ->route('admin.programs.show', ['id' => $program->id, 'tab' => 'info'])
            ->with('error', 'Chương trình đã lưu trữ.');
    }

    protected function jsonError(string $message, int $status = 422): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message], $status);
    }

    /**
     * @return array<string, mixed>
     */
    protected function questionPayload(Request $request): array
    {
        $item = $request->input('question', []);

        return is_array($item) ? $item : [];
    }

    /**
     * @return list<array{slug: string, label: string, type: string, group: string, icon: string, desc: string}>
     */
    protected function extendedQuestionTypes(): array
    {
        return [
            ['slug' => 'trac-nghiem', 'label' => 'Trắc nghiệm (1 đáp án)', 'group' => 'auto', 'icon' => 'fa-list-ul', 'desc' => 'Chọn 1 đáp án đúng A–D', 'type' => 'choice'],
            ['slug' => 'nhieu-dap-an', 'label' => 'Trắc nghiệm (Nhiều đáp án)', 'group' => 'auto', 'icon' => 'fa-square-check', 'desc' => 'Chọn nhiều đáp án đúng', 'type' => 'multi_select'],
            ['slug' => 'nhieu-cho-trong', 'label' => 'Điền chỗ trống', 'group' => 'auto', 'icon' => 'fa-i-cursor', 'desc' => 'Điền từ vào ô trống', 'type' => 'fill_blanks'],
            ['slug' => 'dich-tu', 'label' => 'Dịch từ', 'group' => 'auto', 'icon' => 'fa-language', 'desc' => 'Dịch từ Việt → Hàn', 'type' => 'word_translate'],
            ['slug' => 'sap-xep-cau', 'label' => 'Sắp xếp câu', 'group' => 'auto', 'icon' => 'fa-arrow-down-a-z', 'desc' => 'Sắp xếp từ thành câu hoàn chỉnh', 'type' => 'word_order'],
            ['slug' => 'noi-tu', 'label' => 'Nối từ / Nối ảnh – từ', 'group' => 'auto', 'icon' => 'fa-link', 'desc' => 'Nối cặp từ – từ hoặc ảnh – từ', 'type' => 'word_link'],
            ['slug' => 'phan-loai', 'label' => 'Phân loại từ', 'group' => 'auto', 'icon' => 'fa-table-columns', 'desc' => 'Kéo thả từ vào đúng nhóm', 'type' => 'category_sort'],
            ['slug' => 'lat-anh', 'label' => 'Lật thẻ ghép từ – ảnh', 'group' => 'auto', 'icon' => 'fa-images', 'desc' => 'Lật thẻ tìm cặp từ – ảnh', 'type' => 'memory_match'],
            ['slug' => 'tu-luan', 'label' => 'Tự luận', 'group' => 'teacher', 'icon' => 'fa-pencil', 'desc' => 'Học viên viết câu trả lời / dịch nhiều câu (GV chấm)', 'type' => 'fill'],
            ['slug' => 'phat-am', 'label' => 'Đọc hiểu', 'group' => 'teacher', 'icon' => 'fa-microphone', 'desc' => 'Đọc đoạn văn và trả lời câu hỏi (GV chấm)', 'type' => 'phat_am'],
            ['slug' => 'nghe-dap', 'label' => 'Nghe và trả lời', 'group' => 'teacher', 'icon' => 'fa-headphones', 'desc' => 'Nghe audio và trả lời (GV chấm)', 'type' => 'listening'],
        ];
    }

    protected function resolveQuestionType(?string $slug): ?string
    {
        $slug = trim((string) $slug);

        if ($slug === '') {
            return null;
        }

        foreach ($this->extendedQuestionTypes() as $item) {
            if ($item['slug'] === $slug) {
                return $item['type'];
            }
        }

        return in_array($slug, QuestionParser::TYPES, true) ? $slug : null;
    }

    protected function groupFromSlug(string $slug): ?string
    {
        return match ($slug) {
            'kiem-tra', 'review' => 'review',
            'trac-nghiem', 'quiz' => 'quiz',
            'on-tap', 'post_practice' => 'post_practice',
            'truoc-buoi', 'pre' => 'pre',
            default => null,
        };
    }

    protected function groupSlug(string $group): string
    {
        return match ($group) {
            'review' => 'kiem-tra',
            'post_practice' => 'on-tap',
            'pre' => 'truoc-buoi',
            default => 'trac-nghiem',
        };
    }

    protected function requireUploadedFile(Request $request, string $field): ?UploadedFile
    {
        $file = $request->file($field);

        return $file instanceof UploadedFile ? $file : null;
    }
}
