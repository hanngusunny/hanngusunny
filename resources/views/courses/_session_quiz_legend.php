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
$questionTitle = $figmaQuestionPrompt !== '' ? $figmaQuestionPrompt : (string) ($question['question_text'] ?? '');
?>
<div class="session-quiz-legend">
  <div class="session-quiz-item-title"><?= sessionQuizRenderTitleHtml($qNo, $questionType, $questionTitle, $richTextModel) ?></div>
  <?php if ($figmaQuestionPrompt !== ''): ?>
    <div class="session-quiz-question-content course-rich-content"><?= $richTextModel->renderComment(sessionQuizPrepareRichContent((string) ($question['question_text'] ?? ''))) ?></div>
  <?php endif ?>
  <?php if ($showPoints && $answerModel !== null): ?>
    <span class="session-quiz-points-badge"><?= esc($answerModel->formatPoints($answerModel->questionPoints($question))) ?> đ</span>
  <?php endif ?>
  <span class="session-quiz-autosave-badge" data-question-autosave-badge<?= ! empty($hasSavedDraft) ? '' : ' hidden' ?>>
    <i class="bi bi-cloud-check" aria-hidden="true"></i> Đã lưu
  </span>
</div>
