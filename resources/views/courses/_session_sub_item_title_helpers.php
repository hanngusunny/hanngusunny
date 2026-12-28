<?php

if (! function_exists('sessionSubItemIsRedundantChoiceQuestion')) {
    function sessionSubItemIsRedundantChoiceQuestion(string $text, string $mode): bool
    {
        if ($text === '') {
            return true;
        }

        require_once __DIR__ . '/_session_quiz_title_helpers.php';

        $normalized   = mb_strtolower(trim($text));
        $defaultTitle = sessionSubItemBuildTitle(1, $mode, '');
        $defaultPlain = mb_strtolower(trim(preg_replace('/^câu hỏi\s+\d+:\s*/iu', '', sessionQuizPlainText($defaultTitle)) ?? sessionQuizPlainText($defaultTitle)));

        return $defaultPlain !== '' && $normalized === $defaultPlain;
    }

    function sessionSubItemLabelPrefix(int $no, int $parentNo = 0): string
    {
        $letters = ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k', 'l', 'm', 'n', 'o', 'p'];
        $letter = $letters[$no - 1] ?? (string) $no;

        if ($parentNo > 0) {
            return $parentNo . $letter . '.';
        }

        return $no . '.';
    }

    function sessionSubItemBuildTitle(int $no, string $mode, string $choiceQuestion, int $parentNo = 0): string
    {
        $prefix = sessionSubItemLabelPrefix($no, $parentNo);

        if ($choiceQuestion !== '' && ! sessionSubItemIsRedundantChoiceQuestion($choiceQuestion, $mode)) {
            return $prefix . ' ' . $choiceQuestion;
        }

        return match ($mode) {
            'true_false'   => $prefix . ' Chọn đúng hoặc sai cho từng câu bên dưới',
            'multi_choice' => $prefix . ' Chọn đáp án đúng cho từng câu hỏi bên dưới',
            'multi_select' => $prefix . ' Có thể chọn nhiều đáp án',
            'word_link'    => $prefix . ' Nối các cặp tương ứng',
            'fill_blanks'  => $prefix . ' Điền vào chỗ trống',
            default        => $prefix . ' Trả lời câu hỏi',
        };
    }

    function sessionSubItemRenderTitleHtml(int $no, string $mode, string $choiceQuestion, object $richTextModel, int $parentNo = 0): string
    {
        require_once __DIR__ . '/_session_quiz_title_helpers.php';

        $plain = sessionQuizPlainText($choiceQuestion);
        $prefix = sessionSubItemLabelPrefix($no, $parentNo);

        if ($plain !== '' && ! sessionSubItemIsRedundantChoiceQuestion($plain, $mode)) {
            $rendered = $richTextModel->renderComment(sessionQuizPrepareRichContent($choiceQuestion));

            return '<span class="session-sub-item-code">' . esc($prefix) . '</span> '
                . '<div class="course-rich-content session-quiz-legend-rich session-sub-item-rich">' . $rendered . '</div>';
        }

        return '<span class="session-sub-item-code">' . esc($prefix) . '</span> ' . esc(preg_replace('/^' . preg_quote($prefix, '/') . '\s*/u', '', sessionSubItemBuildTitle($no, $mode, '', $parentNo)) ?? '');
    }
}
