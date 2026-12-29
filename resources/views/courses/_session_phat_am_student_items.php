<?php
/** @var array<string, mixed> $question */
/** @var int|string $questionId */
/** @var \App\Models\StudyProgramSessionQuestionModel $questionPairModel */
/** @var string $phatAmPrompt */
/** @var list<array<string, mixed>> $phatAmQuestions */
/** @var bool $phatAmRequireRecording */
/** @var int $phatAmMaxDurationSeconds */
/** @var array<string, string> $answerLabels */

$phatAmPrompt = trim((string) ($phatAmPrompt ?? ''));
$phatAmQuestions = $phatAmQuestions ?? [];
$phatAmRequireRecording = ($phatAmRequireRecording ?? true) !== false;
$phatAmMaxDurationSeconds = 0;
$questionCount = count($phatAmQuestions);
$richTextModel = $richTextModel ?? model(\App\Models\CourseMonthlyEvaluationModel::class);
$savedRecording = $questionPairModel->decodePhatAmStudentRecording((string) ($savedRaw ?? ''));
$savedRecordingUrl = $savedRecording !== '' ? $questionPairModel->resolvePhatAmRecordingUrl($savedRecording) : '';
$savedRecordingValue = $savedRecording !== ''
    ? json_encode(['recording' => $savedRecording], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
    : '';
$savedPhatAmAnswers = [];
$savedPhatAmDecoded = json_decode((string) ($savedRaw ?? ''), true);

if (is_array($savedPhatAmDecoded) && is_array($savedPhatAmDecoded['answers'] ?? null)) {
    $savedPhatAmAnswers = $savedPhatAmDecoded['answers'];
}

require __DIR__ . '/_session_sub_item_title_helpers.php';
require_once __DIR__ . '/_session_quiz_title_helpers.php';
?>
<div
  class="session-phat-am-student-wrap"
  data-session-phat-am-student
  data-phat-am-question-count="<?= esc((string) $questionCount) ?>"
  data-phat-am-question-id="<?= esc((string) $questionId) ?>"
  data-phat-am-require-recording="<?= $phatAmRequireRecording ? '1' : '0' ?>"
>
  <input
    type="hidden"
    name="answers[<?= esc((string) $questionId) ?>]"
    value="<?= esc((string) ($savedRaw ?? ''), 'attr') ?>"
    data-session-phat-am-answer-output
  >

  <?php if ($phatAmPrompt !== ''): ?>
    <div class="session-phat-am-sample session-phat-am-sample--shared session-phat-am-sample-box">
      <div class="session-phat-am-sample-text course-rich-content"><?= sessionQuizRenderRichHtml($phatAmPrompt, $richTextModel) ?></div>
    </div>
  <?php endif ?>

  <?php if ($phatAmRequireRecording): ?>
  <div class="session-phat-am-record-section session-phat-am-record-section--shared">
    <?= view('courses/_session_phat_am_recorder', [
        'uploadUrl'        => base_url('khoa-hoc-cua-toi/upload-ghi-am'),
        'inputName'        => '',
        'inputValue'       => $savedRecordingValue,
        'valueMode'        => 'json',
        'requireOnSubmit'  => true,
        'playerLabel'      => 'Nghe lại bản ghi',
        'statusIdleTitle'  => 'Chưa có bản ghi',
        'statusIdleHint'   => 'Bấm Ghi âm rồi đọc theo đoạn văn phía trên.',
        'existingAudioUrl' => $savedRecordingUrl,
        'boardClass'       => 'session-phat-am-board--student session-phat-am-board--figma',
        'maxSeconds'       => $phatAmMaxDurationSeconds,
    ]) ?>
  </div>
  <?php endif ?>

  <ol class="session-phat-am-student-items">
    <?php foreach ($phatAmQuestions as $itemIndex => $phatAmQuestion): ?>
      <?php
        $itemAnswerMode     = (string) ($phatAmQuestion['answer_mode'] ?? 'choice');
        $itemChoiceQuestion = trim((string) ($phatAmQuestion['choice_question'] ?? ''));
        $itemOptions        = is_array($phatAmQuestion['options'] ?? null) ? array_values($phatAmQuestion['options']) : [];
        $itemTrueFalseItems = is_array($phatAmQuestion['true_false_items'] ?? null) ? $phatAmQuestion['true_false_items'] : [];
        $itemMultiChoiceItems = is_array($phatAmQuestion['multi_choice_items'] ?? null) ? $phatAmQuestion['multi_choice_items'] : [];
        $itemWordLinkPairs = $questionPairModel->normalizeWordLinkPairRows(is_array($phatAmQuestion['word_link_pairs'] ?? null) ? $phatAmQuestion['word_link_pairs'] : []);
        $itemFillBlanks = $questionPairModel->normalizeFillBlanksData(is_array($phatAmQuestion['fill_blanks'] ?? null) ? $phatAmQuestion['fill_blanks'] : []);
        $itemFillBlanksLineGroups = $questionPairModel->parseFillBlanksLineGroups((string) ($itemFillBlanks['template'] ?? ''));
        $itemUid            = (string) $questionId . '-' . (string) $itemIndex;
        $savedItemAnswer    = is_array($savedPhatAmAnswers[$itemIndex] ?? null)
            ? $savedPhatAmAnswers[$itemIndex]
            : [];
        $savedItemJson      = $savedItemAnswer !== []
            ? (string) json_encode($savedItemAnswer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : '';
        $savedMultiChoiceKeys = $questionPairModel->parseMultiSelectLetters((string) ($savedItemAnswer['choice'] ?? ''));
        $savedFillText      = trim((string) ($savedItemAnswer['text'] ?? ''));
      ?>
      <li
        class="session-phat-am-student-item"
        data-session-phat-am-student-item
        data-phat-am-answer-mode="<?= esc($itemAnswerMode) ?>"
        data-phat-am-item-index="<?= esc((string) $itemIndex) ?>"
      >
        <div class="session-phat-am-student-item-head">
          <div class="session-phat-am-student-item-title session-quiz-item-title"><?= sessionSubItemRenderTitleHtml((int) $itemIndex + 1, $itemAnswerMode, $itemChoiceQuestion, $richTextModel, (int) ($parentNo ?? 0)) ?></div>
        </div>

        <?php if ($itemAnswerMode === 'fill'): ?>
          <div class="session-quiz-essay session-quiz-essay--figma session-quiz-essay--compact session-phat-am-answer" data-figma-essay-wrap="compact">
            <label class="visually-hidden" for="phat-am-fill-visible-<?= esc($itemUid) ?>">Câu trả lời của bạn</label>
            <textarea
              class="form-control session-quiz-essay-textarea"
              id="phat-am-fill-visible-<?= esc($itemUid) ?>"
              rows="4"
              data-figma-essay-text
              placeholder="Nhập câu trả lời hoặc tải ảnh lên."
            ></textarea>
            <div class="session-quiz-essay-compact-bar" data-figma-essay-dropzone>
              <button type="button" class="session-quiz-essay-compact-pick" data-figma-essay-pick>
                <i class="bi bi-image" aria-hidden="true"></i>
                <span>Tải ảnh lên</span>
              </button>
              <span class="session-quiz-essay-upload-status" data-figma-essay-status role="status" aria-live="polite"></span>
              <input type="file" accept="image/jpeg,image/png,image/gif,image/webp" multiple data-figma-essay-file hidden>
            </div>
            <div class="session-quiz-essay-thumbs" data-figma-essay-thumbs hidden></div>
            <textarea
              class="form-control session-quiz-essay-input"
              id="phat-am-fill-<?= esc($itemUid) ?>"
              data-phat-am-fill-input
              data-figma-essay-value
              hidden
            ><?= esc($savedFillText) ?></textarea>
          </div>
        <?php elseif ($itemAnswerMode === 'true_false'): ?>
          <div class="session-listening-true-false-board session-phat-am-answer" data-session-listening-true-false-board>
            <ol class="session-listening-true-false-student-list">
              <?php foreach ($itemTrueFalseItems as $tfIndex => $tfItem): ?>
                <?php $savedTf = (string) ($savedItemAnswer['answers'][$tfIndex] ?? ''); ?>
                <li class="session-listening-true-false-student-item">
                  <div class="session-listening-true-false-student-head">
                    <span class="session-listening-true-false-student-no"><?= esc((string) ((int) $tfIndex + 1)) ?></span>
                    <div class="session-listening-true-false-student-text course-rich-content"><?= sessionQuizRenderRichHtml((string) ($tfItem['statement'] ?? ''), $richTextModel) ?></div>
                  </div>
                  <div class="session-listening-true-false-student-choices" role="group" aria-label="Câu <?= esc((string) ((int) $tfIndex + 1)) ?>">
                    <label class="session-listening-true-false-student-choice">
                      <input type="radio" name="phat-am-tf-<?= esc($itemUid) ?>-<?= esc((string) $tfIndex) ?>" value="true" data-listening-true-false-choice<?= $savedTf === 'true' ? ' checked' : '' ?>>
                      <span>Đúng</span>
                    </label>
                    <label class="session-listening-true-false-student-choice">
                      <input type="radio" name="phat-am-tf-<?= esc($itemUid) ?>-<?= esc((string) $tfIndex) ?>" value="false" data-listening-true-false-choice<?= $savedTf === 'false' ? ' checked' : '' ?>>
                      <span>Sai</span>
                    </label>
                  </div>
                </li>
              <?php endforeach ?>
            </ol>
            <input type="hidden" value="" data-listening-true-false-complete-input data-phat-am-true-false-output>
            <p class="session-listening-true-false-status" data-listening-true-false-status></p>
          </div>
        <?php elseif ($itemAnswerMode === 'multi_choice'): ?>
          <div class="session-listening-multi-choice-board session-phat-am-answer" data-session-listening-multi-choice-board>
            <ol class="session-listening-multi-choice-student-list">
              <?php foreach ($itemMultiChoiceItems as $mcIndex => $mcItem): ?>
                <?php
                  $mcQuestion = trim((string) ($mcItem['question'] ?? ''));
                  $mcOptions  = is_array($mcItem['options'] ?? null) ? array_values($mcItem['options']) : [];
                  $savedMc    = strtolower(trim((string) ($savedItemAnswer['answers'][$mcIndex] ?? '')));
                ?>
                <li class="session-listening-multi-choice-student-item">
                  <div class="session-listening-multi-choice-student-head">
                    <span class="session-listening-multi-choice-student-no"><?= esc((string) ((int) $mcIndex + 1)) ?></span>
                    <div class="session-listening-multi-choice-student-text course-rich-content"><?= sessionQuizRenderRichHtml($mcQuestion, $richTextModel) ?></div>
                  </div>
                  <div class="session-listening-multi-choice-student-options" role="group" aria-label="Câu <?= esc((string) ((int) $mcIndex + 1)) ?>">
                    <?php foreach ($mcOptions as $optIndex => $optText): ?>
                      <?php $optionKey = chr(97 + (int) $optIndex); ?>
                      <label class="session-listening-multi-choice-student-option">
                        <input type="radio" name="phat-am-mc-<?= esc($itemUid) ?>-<?= esc((string) $mcIndex) ?>" value="<?= esc($optionKey) ?>" data-listening-multi-choice-choice<?= $savedMc === $optionKey ? ' checked' : '' ?>>
                        <span class="session-listening-multi-choice-student-option-key"><?= esc(strtoupper($optionKey)) ?></span>
                        <span class="session-listening-multi-choice-student-option-text"><?= esc((string) $optText) ?></span>
                      </label>
                    <?php endforeach ?>
                  </div>
                </li>
              <?php endforeach ?>
            </ol>
            <input type="hidden" value="" data-listening-multi-choice-complete-input data-phat-am-multi-choice-output>
            <p class="session-listening-multi-choice-status" data-listening-multi-choice-status></p>
          </div>
        <?php elseif ($itemAnswerMode === 'multi_select'): ?>
          <div class="session-quiz-options session-quiz-options--multi session-phat-am-answer" data-session-phat-am-multi-select-group>
            <?php foreach ($itemOptions as $optIndex => $optText): ?>
              <?php
                $key = chr(97 + (int) $optIndex);
                $label = $answerLabels[$key] ?? strtoupper($key);
                $optText = trim((string) $optText);
                if ($optText === '') {
                    continue;
                }
              ?>
              <label class="session-quiz-option session-quiz-option--multi">
                <input type="checkbox" value="<?= esc($key) ?>" data-phat-am-multi-select-choice<?= in_array($key, $savedMultiChoiceKeys, true) ? ' checked' : '' ?>>
                <span class="session-quiz-option-key session-quiz-option-key--checkbox" aria-hidden="true"><span class="session-quiz-checkbox-box"></span></span>
                <span class="session-quiz-option-text course-rich-content"><?= app(\App\Support\Questions\QuestionBankItemModel::class)->renderOptionContent($optText, $label) ?></span>
              </label>
            <?php endforeach ?>
            <input type="hidden" value="<?= esc(implode(',', $savedMultiChoiceKeys), 'attr') ?>" data-phat-am-multi-select-output>
          </div>
        <?php elseif ($itemAnswerMode === 'word_link'): ?>
          <div
            class="session-word-link-board session-phat-am-answer"
            data-session-word-link-board
            data-app-base="<?= esc(rtrim(base_url(), '/')) ?>"
            data-word-link-pairs="<?= esc(json_encode($itemWordLinkPairs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"
          >
            <div class="session-word-link-columns">
              <div class="session-word-link-column session-word-link-column--left">
                <div class="session-word-link-items" data-word-link-left></div>
              </div>
              <div class="session-word-link-column session-word-link-column--right">
                <div class="session-word-link-items" data-word-link-right></div>
              </div>
            </div>
            <input type="hidden" value="<?= esc($savedItemJson, 'attr') ?>" data-word-link-complete-input data-phat-am-word-link-output>
            <p class="session-word-link-status" data-word-link-status></p>
          </div>
        <?php elseif ($itemAnswerMode === 'fill_blanks'): ?>
          <div class="session-fill-blanks-board session-phat-am-answer" data-session-fill-blanks-board>
            <?= view('courses/_session_fill_blanks_student_sentence', [
                'fillBlanksLineGroups' => $itemFillBlanksLineGroups,
                'questionId'           => $itemUid,
                'inputIdPrefix'        => 'phat-am-blank',
                'completeInputAttrs'   => 'data-phat-am-fill-blanks-output' . ($savedItemJson !== '' ? ' value="' . esc($savedItemJson, 'attr') . '"' : ''),
            ]) ?>
          </div>
        <?php else: ?>
          <div class="session-quiz-options session-phat-am-choice-answer">
            <?php foreach ($itemOptions as $optIndex => $optText): ?>
              <?php
                $key = chr(97 + (int) $optIndex);
                $label = $answerLabels[$key] ?? strtoupper($key);
                $optText = trim((string) $optText);
                if ($optText === '') {
                    continue;
                }
              ?>
              <label class="session-quiz-option">
                <input type="radio" name="phat-am-choice-<?= esc($itemUid) ?>" value="<?= esc($key) ?>" data-phat-am-choice-input<?= trim((string) ($savedItemAnswer['choice'] ?? '')) === $key ? ' checked' : '' ?>>
                <span class="session-quiz-option-key"><?= esc($label) ?></span>
                <span class="session-quiz-option-text course-rich-content"><?= app(\App\Support\Questions\QuestionBankItemModel::class)->renderOptionContent($optText, $label) ?></span>
              </label>
            <?php endforeach ?>
          </div>
        <?php endif ?>
      </li>
    <?php endforeach ?>
  </ol>
</div>
