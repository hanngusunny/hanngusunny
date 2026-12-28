<?php
/** @var int $qIndex */
/** @var array<string, mixed> $question */
/** @var array<string, string> $figmaQuestionFields */
/** @var string $questionType */
/** @var object $richTextModel */
/** @var bool $showPoints */
/** @var object|null $answerModel */

require_once __DIR__ . '/_session_quiz_title_helpers.php';

$qNo          = (int) $qIndex + 1;
$questionType = (string) ($questionType ?? 'choice');
$showPoints   = ! empty($showPoints);
$figmaQuestionFields = is_array($figmaQuestionFields ?? null) ? $figmaQuestionFields : ['prompt' => '', 'content' => ''];
$figmaQuestionPrompt = trim((string) ($figmaQuestionFields['prompt'] ?? ''));
$rawQuestionText = trim((string) ($question['question_text'] ?? ''));
$questionTitle = $figmaQuestionPrompt !== '' ? $figmaQuestionPrompt : $rawQuestionText;
if ($questionType === 'fill_blanks' && $figmaQuestionPrompt === '' && preg_match('/_{3,}|\[[^\[\]\r\n]*\]/', $questionTitle) === 1) {
    $questionTitle = '';
}
$showLegendContent = $figmaQuestionPrompt !== ''
    && $questionType !== 'fill_blanks'
    && $rawQuestionText !== ''
    && $rawQuestionText !== $figmaQuestionPrompt;
?>
<div class="session-quiz-legend">
  <div class="session-quiz-item-title"><?= sessionQuizRenderTitleHtml($qNo, $questionType, $questionTitle, $richTextModel) ?></div>
  <?php if ($showLegendContent): ?>
    <div class="session-quiz-question-content course-rich-content"><?= $richTextModel->renderComment(sessionQuizPrepareRichContent((string) ($question['question_text'] ?? ''))) ?></div>
  <?php endif ?>
  <?php if ($showPoints && $answerModel !== null): ?>
    <span class="session-quiz-points-badge"><?= esc($answerModel->formatPoints($answerModel->questionPoints($question))) ?> đ</span>
  <?php endif ?>
</div>
