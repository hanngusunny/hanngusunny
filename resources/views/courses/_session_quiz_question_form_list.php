<?php
  $quizQuestions = $quizQuestions ?? $questions ?? [];
  $richTextModel = $richTextModel ?? model(\App\Models\CourseMonthlyEvaluationModel::class);
  $answerLabels = $answerLabels ?? ['a' => 'A', 'b' => 'B', 'c' => 'C', 'd' => 'D', 'e' => 'E', 'f' => 'F', 'g' => 'G', 'h' => 'H'];
  $showPoints = ! empty($showPoints);
  $answerModel = $answerModel ?? null;
  $savedAnswers = is_array($savedAnswers ?? null) ? $savedAnswers : [];
?>
              <?php foreach ($quizQuestions as $qIndex => $question): ?>
                <?php
                  $questionPairModel = model(\App\Models\StudyProgramSessionQuestionModel::class);
                  $question = $questionPairModel->normalizeQuestionRowForEdit(is_array($question) ? $question : []);
                  $questionId = (int) ($question['id'] ?? 0);
                  $questionType = (string) ($question['question_type'] ?? 'choice');
                  $questionType = $questionType === 'text' ? 'fill' : $questionType;
                  $questionType = $questionType === 'essay' ? 'fill' : $questionType;
                  $figmaQuestionFields = $questionPairModel->decodeFigmaQuestionFields($question);
                  $options = $questionPairModel->decodeChoiceOptions($question);
                  $memoryPairs = $questionType === 'word_link'
                      ? $questionPairModel->decodePlayableWordLinkPairs($question)
                      : $questionPairModel->decodePlayableMemoryPairs($question);

                  $listeningConfig = $questionType === 'listening'
                      ? $questionPairModel->decodeListeningConfig($question)
                      : null;
                  $listeningBundle = $questionType === 'listening'
                      ? $questionPairModel->decodeListeningBundle($question)
                      : ['questions' => []];
                  $listeningQuestions = $listeningBundle['questions'] ?? [];
                  $listeningAnswerMode = is_array($listeningConfig)
                      ? (string) ($listeningConfig['answer_mode'] ?? 'choice')
                      : 'choice';
                  $listeningAudioUrl = is_array($listeningConfig)
                      ? $questionPairModel->resolveListeningAudioUrl((string) ($listeningConfig['audio'] ?? ''))
                      : '';
                  $listeningLegacyText = is_array($listeningConfig)
                      ? trim((string) ($listeningConfig['text'] ?? ''))
                      : '';
                  $listeningChoiceQuestion = is_array($listeningConfig)
                      ? trim((string) ($listeningConfig['choice_question'] ?? ''))
                      : '';
                  $listeningBoardMode = $listeningAudioUrl !== '' ? 'audio' : 'tts';
                  $showListeningBoard = $questionType === 'listening'
                      && is_array($listeningConfig)
                      && ($listeningAudioUrl !== '' || $listeningLegacyText !== '');
                  $phatAmBundle = $questionType === 'phat_am'
                      ? $questionPairModel->decodePhatAmBundle($question)
                      : ['prompt' => '', 'questions' => []];
                  $phatAmPrompt = trim((string) ($phatAmBundle['prompt'] ?? ''));
                  $phatAmQuestions = $phatAmBundle['questions'] ?? [];
                  $phatAmRequireRecording = $questionPairModel->normalizePhatAmRequireRecording($phatAmBundle['require_recording'] ?? true);
                  $phatAmMaxDurationSeconds = $questionPairModel->normalizePhatAmMaxDuration($phatAmBundle['max_duration_seconds'] ?? 60);
                  $phatAmAnswerMode = (string) (($phatAmQuestions[0] ?? [])['answer_mode'] ?? 'choice');
                  $savedRaw = trim((string) ($savedAnswers[$questionId] ?? ''));
                  $hasSavedDraft = $savedRaw !== '';
                ?>
                <fieldset class="session-quiz-item" data-question-id="<?= esc((string) $questionId) ?>" data-question-no="<?= esc((string) ((int) $qIndex + 1)) ?>"<?= $hasSavedDraft ? ' data-saved-draft="1"' : '' ?>>
                  <?= view('courses/_session_quiz_legend', [
                      'qIndex'        => $qIndex,
                      'question'        => $question,
                      'figmaQuestionFields' => $figmaQuestionFields,
                      'questionType'    => $questionType,
                      'richTextModel'   => $richTextModel,
                      'showPoints'      => $showPoints,
                      'answerModel'     => $answerModel,
                      'hasSavedDraft'   => $hasSavedDraft,
                  ]) ?>
                  <?php if ($questionType === 'fill'): ?>
                    <?php
                      $essayTranslate = $questionPairModel->decodeEssayTranslateData($question);
                      $etSentences = is_array($essayTranslate['sentences'] ?? null) ? $essayTranslate['sentences'] : [];
                      $etGrammarNote = trim((string) ($essayTranslate['grammar_note'] ?? ''));
                      $etDecoded = json_decode($savedRaw, true);
                      $etSavedRows = is_array($etDecoded)
                          ? ($etDecoded['translations'] ?? $etDecoded['sentences'] ?? $etDecoded['answers'] ?? null)
                          : null;
                    ?>
                    <?php if ($etSentences !== []): ?>
                      <div class="session-essay-translate-board" data-session-essay-translate-board>
                        <?php if ($etGrammarNote !== ''): ?>
                          <div class="session-essay-translate-note">
                            <i class="bi bi-lightbulb" aria-hidden="true"></i>
                            <span><?= esc($etGrammarNote) ?></span>
                          </div>
                        <?php endif ?>
                        <div class="session-essay-translate-list">
                          <?php foreach ($etSentences as $etIdx => $etRow): ?>
                            <?php
                              $etNo = (int) $etIdx + 1;
                              $etPrompt = trim((string) ($etRow['prompt'] ?? ''));
                              $etVal = is_array($etSavedRows)
                                  ? trim((string) ($etSavedRows[$etIdx] ?? ($etSavedRows[(string) $etIdx] ?? '')))
                                  : ($etIdx === 0 && $savedRaw !== '' && ! str_starts_with(ltrim($savedRaw), '{') ? trim(strip_tags($savedRaw)) : '');
                            ?>
                            <div class="session-essay-translate-item">
                              <div class="session-essay-translate-prompt">
                                <span class="session-essay-translate-no"><?= esc((string) $etNo) ?></span>
                                <span class="session-essay-translate-text"><?= esc($etPrompt !== '' ? $etPrompt : 'Câu ' . $etNo) ?></span>
                              </div>
                              <label class="visually-hidden" for="essay-translate-<?= esc((string) $questionId) ?>-<?= esc((string) $etIdx) ?>">Dịch câu <?= esc((string) $etNo) ?></label>
                              <textarea
                                class="form-control session-essay-translate-input"
                                id="essay-translate-<?= esc((string) $questionId) ?>-<?= esc((string) $etIdx) ?>"
                                rows="2"
                                data-essay-translate-input
                                data-sentence-index="<?= esc((string) $etIdx) ?>"
                                placeholder="Nhập câu dịch tiếng Hàn của bạn…"
                              ><?= esc($etVal) ?></textarea>
                            </div>
                          <?php endforeach ?>
                        </div>
                        <input
                          type="hidden"
                          name="answers[<?= esc((string) $questionId) ?>]"
                          value="<?= esc($savedRaw, 'attr') ?>"
                          data-essay-translate-complete-input
                        >
                        <p class="session-essay-translate-status" data-essay-translate-status></p>
                      </div>
                    <?php else: ?>
                      <div class="session-quiz-essay">
                        <label class="visually-hidden" for="quiz-answer-<?= esc((string) $questionId) ?>">Câu trả lời của bạn</label>
                        <textarea
                          class="form-control session-quiz-essay-input"
                          id="quiz-answer-<?= esc((string) $questionId) ?>"
                          name="answers[<?= esc((string) $questionId) ?>]"
                          rows="5"
                          placeholder="Viết câu trả lời của bạn..."
                        ><?= esc($savedRaw) ?></textarea>
                      </div>
                    <?php endif ?>
                  <?php elseif ($questionType === 'memory_match'): ?>
                    <div
                      class="session-memory-board"
                      data-session-memory-board
                      data-memory-pairs="<?= esc(json_encode($memoryPairs, JSON_UNESCAPED_UNICODE)) ?>"
                    >
                      <p class="session-memory-progress" data-session-memory-progress>Đã ghép: 0/<?= esc((string) count($memoryPairs)) ?> cặp</p>
                      <div class="session-memory-grid" data-session-memory-grid></div>
                      <input
                        type="hidden"
                        name="answers[<?= esc((string) $questionId) ?>]"
                        value="<?= esc($savedRaw, 'attr') ?>"
                        data-memory-complete-input
                      >
                      <p class="session-memory-status" data-session-memory-status></p>
                    </div>
                  <?php elseif ($questionType === 'word_link'): ?>
                    <div
                      class="session-word-link-board"
                      data-session-word-link-board
                      data-app-base="<?= esc(rtrim(base_url(), '/')) ?>"
                      data-word-link-pairs="<?= esc(json_encode($memoryPairs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"
                    >
                      <div class="session-word-link-columns">
                        <div class="session-word-link-column session-word-link-column--left">
                          <div class="session-word-link-items" data-word-link-left></div>
                        </div>
                        <div class="session-word-link-column session-word-link-column--right">
                          <div class="session-word-link-items" data-word-link-right></div>
                        </div>
                      </div>
                      <input
                        type="hidden"
                        name="answers[<?= esc((string) $questionId) ?>]"
                        value="<?= esc($savedRaw, 'attr') ?>"
                        data-word-link-complete-input
                      >
                      <p class="session-word-link-status" data-word-link-status></p>
                    </div>
                  <?php elseif ($questionType === 'word_order'): ?>
                    <?php $wordOrderTokens = $questionPairModel->decodePlayableWordOrderTokens($question); ?>
                    <div
                      class="session-word-order-board"
                      data-session-word-order-board
                      data-word-order-tokens="<?= esc(json_encode($wordOrderTokens, JSON_UNESCAPED_UNICODE)) ?>"
                    >
                      <div class="session-word-order-head session-word-order-head--compact">
                        <div class="session-word-order-progress-wrap">
                          <span class="session-word-order-progress" data-word-order-progress>0/<?= esc((string) count($wordOrderTokens)) ?> từ</span>
                          <div class="session-word-order-progress-bar">
                            <span class="session-word-order-progress-fill" data-word-order-progress-fill></span>
                          </div>
                        </div>
                      </div>
                      <p class="session-word-order-zone-label"><i class="bi bi-chat-square-quote"></i> Câu của bạn</p>
                      <div class="session-word-order-sentence is-empty" data-word-order-sentence></div>
                      <p class="session-word-order-zone-label"><i class="bi bi-grid-3x3-gap"></i> Ngân hàng từ</p>
                      <div class="session-word-order-bank" data-word-order-bank></div>
                      <div class="session-word-order-live-wrap is-empty" data-word-order-live-wrap>
                        <p class="session-word-order-live-label"><i class="bi bi-text-paragraph"></i> Câu đang ghép</p>
                        <p class="session-word-order-live-text" data-word-order-live-text aria-live="polite"></p>
                      </div>
                      <div class="session-word-order-toolbar">
                        <button type="button" class="session-word-order-reset" data-word-order-reset>
                          <i class="bi bi-arrow-counterclockwise"></i> Xếp lại
                        </button>
                      </div>
                      <input
                        type="hidden"
                        name="answers[<?= esc((string) $questionId) ?>]"
                        value="<?= esc($savedRaw, 'attr') ?>"
                        data-word-order-complete-input
                      >
                      <p class="session-word-order-status" data-word-order-status></p>
                    </div>
                  <?php elseif ($questionType === 'listening' && is_array($listeningConfig)): ?>
                    <?php if ($showListeningBoard): ?>
                    <div
                      class="session-listening-board"
                      data-session-listening-board
                      data-listening-mode="<?= esc($listeningBoardMode, 'attr') ?>"
                      data-listening-text="<?= esc($listeningLegacyText, 'attr') ?>"
                      data-listening-lang="<?= esc((string) ($listeningConfig['lang'] ?? 'ko-KR'), 'attr') ?>"
                      data-listening-audio-url="<?= esc($listeningAudioUrl, 'attr') ?>"
                      data-listening-max-plays="<?= esc((string) ($listeningConfig['max_plays'] ?? 0), 'attr') ?>"
                      data-listening-question-id="<?= esc((string) $questionId, 'attr') ?>"
                    >
                      <div class="session-listening-player">
                        <div class="session-listening-audio-bar" data-listening-audio-bar>
                          <button type="button" class="session-listening-bar-play" data-listening-play aria-label="Phát / Tạm dừng">
                            <i class="bi bi-play-fill" aria-hidden="true"></i>
                          </button>
                          <div class="session-listening-bar-body">
                            <div class="session-listening-waveform" data-listening-waveform aria-hidden="true"></div>
                            <div class="session-listening-bar-progress">
                              <div class="session-listening-bar-track" data-listening-track>
                                <span class="session-listening-bar-fill" data-listening-progress-fill style="width: 0%"></span>
                              </div>
                              <input
                                type="range"
                                class="session-listening-bar-seek"
                                data-listening-seek
                                min="0"
                                max="100"
                                value="0"
                                step="0.01"
                                aria-label="Tiến độ phát"
                              >
                            </div>
                            <div class="session-listening-bar-meta">
                              <span class="session-listening-bar-time session-listening-bar-time--current" data-listening-current>0:00</span>
                              <span class="session-listening-bar-time-sep" aria-hidden="true">/</span>
                              <span class="session-listening-bar-time session-listening-bar-time--duration" data-listening-duration>0:00</span>
                            </div>
                          </div>
                          <button type="button" class="session-listening-bar-replay" data-listening-replay aria-label="Nghe lại">
                            <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
                          </button>
                        </div>
                        <?php if ($listeningAudioUrl !== ''): ?>
                          <audio class="session-listening-audio-element" data-listening-audio preload="metadata" src="<?= esc($listeningAudioUrl, 'attr') ?>" hidden></audio>
                        <?php endif ?>
                        <p class="session-listening-status" data-listening-status>Bấm phát để nghe file MP3 đính kèm.</p>
                      </div>
                    </div>
                    <?php endif ?>
                    <?= view('courses/_session_listening_student_items', [
                        'question'           => $question,
                        'questionId'         => $questionId,
                        'parentNo'           => (int) $qIndex + 1,
                        'questionPairModel'  => $questionPairModel,
                        'listeningQuestions' => $listeningQuestions,
                        'answerLabels'       => $answerLabels,
                        'savedRaw'           => $savedRaw,
                    ]) ?>
                  <?php elseif ($questionType === 'category_sort'): ?>
                    <?php $categorySortPlayable = $questionPairModel->decodePlayableCategorySort($question); ?>
                    <div
                      class="session-category-sort-board"
                      data-session-category-sort-board
                      data-category-sort-groups="<?= esc(json_encode($categorySortPlayable['groups'], JSON_UNESCAPED_UNICODE)) ?>"
                      data-category-sort-items="<?= esc(json_encode($categorySortPlayable['items'], JSON_UNESCAPED_UNICODE)) ?>"
                    >
                      <div class="session-category-sort-bank-wrap">
                        <div class="session-category-sort-bank is-empty" data-category-sort-bank></div>
                      </div>
                      <div class="session-category-sort-columns">
                        <?php foreach ($categorySortPlayable['groups'] as $groupIndex => $group): ?>
                          <div
                            class="session-category-sort-column session-category-sort-column--<?= esc((string) ((int) $groupIndex % 4)) ?>"
                            data-category-sort-column
                            data-category-sort-group-id="<?= esc((string) ($group['id'] ?? '')) ?>"
                          >
                            <h4 class="session-category-sort-column-title"><?= esc((string) ($group['label'] ?? 'Nhóm')) ?></h4>
                            <div class="session-category-sort-dropzone" data-category-sort-dropzone data-empty-text="Thả từ vào đây"></div>
                          </div>
                        <?php endforeach ?>
                      </div>
                      <div class="session-category-sort-toolbar">
                        <button type="button" class="session-category-sort-reset" data-category-sort-reset>
                          <i class="bi bi-arrow-counterclockwise"></i> Làm lại
                        </button>
                      </div>
                      <input
                        type="hidden"
                        name="answers[<?= esc((string) $questionId) ?>]"
                        value="<?= esc($savedRaw, 'attr') ?>"
                        data-category-sort-complete-input
                      >
                      <p class="session-category-sort-status" data-category-sort-status></p>
                    </div>
                  <?php elseif ($questionType === 'fill_blanks'): ?>
                    <?php
                      $fillBlanksData = $questionPairModel->decodeFillBlanksData($question);
                      $fillBlanksLineGroups = $questionPairModel->parseFillBlanksLineGroups((string) ($fillBlanksData['template'] ?? ''));
                    ?>
                    <div class="session-fill-blanks-board" data-session-fill-blanks-board>
                      <?= view('courses/_session_fill_blanks_student_sentence', [
                          'fillBlanksLineGroups' => $fillBlanksLineGroups,
                          'questionId'           => $questionId,
                          'inputIdPrefix'        => 'fill-blank',
                          'completeInputAttrs'   => 'name="answers[' . esc((string) $questionId) . ']" value="' . esc($savedRaw, 'attr') . '"',
                      ]) ?>
                    </div>
                  <?php elseif ($questionType === 'word_translate'): ?>
                    <?php
                      $wordTranslateData = $questionPairModel->decodeWordTranslateData($question);
                      $wordTranslateItems = array_values($wordTranslateData['items'] ?? []);
                      $wordTranslateColumns = (int) ($wordTranslateData['columns'] ?? 1) === 2 ? 2 : 1;
                    ?>
                    <div class="session-word-translate-board<?= $wordTranslateColumns === 2 ? ' is-four-cols' : '' ?>" data-session-word-translate-board>
                      <?php if ($wordTranslateItems === []): ?>
                        <p class="muted session-word-translate-empty">Chưa có từ nào trong câu hỏi.</p>
                      <?php else: ?>
                        <div class="session-word-translate-table-wrap">
                          <table class="session-word-translate-table<?= $wordTranslateColumns === 2 ? ' is-four-cols' : '' ?>">
                            <thead>
                              <tr>
                                <th>Từ</th>
                                <th>Nghĩa</th>
                                <?php if ($wordTranslateColumns === 2): ?>
                                  <th class="wt-col-split">Từ</th>
                                  <th>Nghĩa</th>
                                <?php endif ?>
                              </tr>
                            </thead>
                            <tbody>
                              <?php if ($wordTranslateColumns === 2): ?>
                                <?php for ($rowIdx = 0; $rowIdx < count($wordTranslateItems); $rowIdx += 2): ?>
                                  <?php
                                    $leftIdx = $rowIdx;
                                    $rightIdx = $rowIdx + 1;
                                    $leftNorm = $questionPairModel->normalizeWordTranslateItem(is_array($wordTranslateItems[$leftIdx] ?? null) ? $wordTranslateItems[$leftIdx] : []);
                                    $leftSourceType = (string) ($leftNorm['source_type'] ?? 'text');
                                    $leftSourceText = trim((string) ($leftNorm['source'] ?? ''));
                                    $leftImgUrl = $leftSourceType === 'image' && $leftSourceText !== '' ? $questionPairModel->resolveWordLinkMediaUrl($leftSourceText) : '';
                                    $hasRight = isset($wordTranslateItems[$rightIdx]);
                                    $rightNorm = $hasRight ? $questionPairModel->normalizeWordTranslateItem(is_array($wordTranslateItems[$rightIdx]) ? $wordTranslateItems[$rightIdx] : []) : null;
                                    $rightSourceType = (string) ($rightNorm['source_type'] ?? 'text');
                                    $rightSourceText = trim((string) ($rightNorm['source'] ?? ''));
                                    $rightImgUrl = $hasRight && $rightSourceType === 'image' && $rightSourceText !== '' ? $questionPairModel->resolveWordLinkMediaUrl($rightSourceText) : '';
                                  ?>
                                  <tr>
                                    <td class="wt-word-cell">
                                      <?php if ($leftSourceType === 'image' && $leftImgUrl !== ''): ?>
                                        <img class="session-word-translate-source-image" src="<?= esc($leftImgUrl) ?>" alt="Từ gốc <?= esc((string) ($leftIdx + 1)) ?>">
                                      <?php else: ?>
                                        <span class="session-word-translate-source"><?= esc($leftSourceText !== '' ? $leftSourceText : '…') ?></span>
                                      <?php endif ?>
                                    </td>
                                    <td class="wt-input-cell">
                                      <label class="visually-hidden" for="word-translate-<?= esc((string) $questionId) ?>-<?= esc((string) $leftIdx) ?>">Dịch từ <?= esc((string) ($leftIdx + 1)) ?></label>
                                      <input
                                        type="text"
                                        class="session-word-translate-input"
                                        id="word-translate-<?= esc((string) $questionId) ?>-<?= esc((string) $leftIdx) ?>"
                                        data-word-translate-input
                                        data-item-index="<?= esc((string) $leftIdx) ?>"
                                        autocomplete="off"
                                        spellcheck="false"
                                        placeholder="Nhập bản dịch..."
                                        aria-label="Dịch từ <?= esc((string) ($leftIdx + 1)) ?>"
                                      >
                                    </td>
                                    <td class="wt-word-cell wt-col-split">
                                      <?php if ($hasRight): ?>
                                        <?php if ($rightSourceType === 'image' && $rightImgUrl !== ''): ?>
                                          <img class="session-word-translate-source-image" src="<?= esc($rightImgUrl) ?>" alt="Từ gốc <?= esc((string) ($rightIdx + 1)) ?>">
                                        <?php else: ?>
                                          <span class="session-word-translate-source"><?= esc($rightSourceText !== '' ? $rightSourceText : '…') ?></span>
                                        <?php endif ?>
                                      <?php endif ?>
                                    </td>
                                    <td class="wt-input-cell">
                                      <?php if ($hasRight): ?>
                                        <label class="visually-hidden" for="word-translate-<?= esc((string) $questionId) ?>-<?= esc((string) $rightIdx) ?>">Dịch từ <?= esc((string) ($rightIdx + 1)) ?></label>
                                        <input
                                          type="text"
                                          class="session-word-translate-input"
                                          id="word-translate-<?= esc((string) $questionId) ?>-<?= esc((string) $rightIdx) ?>"
                                          data-word-translate-input
                                          data-item-index="<?= esc((string) $rightIdx) ?>"
                                          autocomplete="off"
                                          spellcheck="false"
                                          placeholder="Nhập bản dịch..."
                                          aria-label="Dịch từ <?= esc((string) ($rightIdx + 1)) ?>"
                                        >
                                      <?php endif ?>
                                    </td>
                                  </tr>
                                <?php endfor ?>
                              <?php else: ?>
                                <?php foreach ($wordTranslateItems as $itemIndex => $itemRow): ?>
                                  <?php
                                    $itemNo = (int) $itemIndex + 1;
                                    $normalizedItem = $questionPairModel->normalizeWordTranslateItem(is_array($itemRow) ? $itemRow : []);
                                    $sourceType = (string) ($normalizedItem['source_type'] ?? 'text');
                                    $sourceText = trim((string) ($normalizedItem['source'] ?? ''));
                                    $sourceImageUrl = $sourceType === 'image' && $sourceText !== ''
                                        ? $questionPairModel->resolveWordLinkMediaUrl($sourceText)
                                        : '';
                                  ?>
                                  <tr>
                                    <td class="wt-word-cell">
                                      <?php if ($sourceType === 'image' && $sourceImageUrl !== ''): ?>
                                        <img class="session-word-translate-source-image" src="<?= esc($sourceImageUrl) ?>" alt="Từ gốc <?= esc((string) $itemNo) ?>">
                                      <?php else: ?>
                                        <span class="session-word-translate-source"><?= esc($sourceText !== '' ? $sourceText : '…') ?></span>
                                      <?php endif ?>
                                    </td>
                                    <td class="wt-input-cell">
                                      <label class="visually-hidden" for="word-translate-<?= esc((string) $questionId) ?>-<?= esc((string) $itemIndex) ?>">Dịch từ <?= esc((string) $itemNo) ?></label>
                                      <input
                                        type="text"
                                        class="session-word-translate-input"
                                        id="word-translate-<?= esc((string) $questionId) ?>-<?= esc((string) $itemIndex) ?>"
                                        data-word-translate-input
                                        data-item-index="<?= esc((string) $itemIndex) ?>"
                                        autocomplete="off"
                                        spellcheck="false"
                                        placeholder="Nhập bản dịch..."
                                        aria-label="Dịch từ <?= esc((string) $itemNo) ?>"
                                      >
                                    </td>
                                  </tr>
                                <?php endforeach ?>
                              <?php endif ?>
                            </tbody>
                          </table>
                        </div>
                      <?php endif ?>
                      <input
                        type="hidden"
                        name="answers[<?= esc((string) $questionId) ?>]"
                        value="<?= esc($savedRaw, 'attr') ?>"
                        data-word-translate-complete-input
                      >
                      <p class="session-word-translate-status" data-word-translate-status></p>
                    </div>
                  <?php elseif ($questionType === 'phat_am'): ?>
                    <?= view('courses/_session_phat_am_student_items', [
                        'question'               => $question,
                        'questionId'             => $questionId,
                        'parentNo'               => (int) $qIndex + 1,
                        'questionPairModel'      => $questionPairModel,
                        'phatAmPrompt'           => $phatAmPrompt,
                        'phatAmQuestions'        => $phatAmQuestions,
                        'phatAmRequireRecording' => $phatAmRequireRecording,
                        'phatAmMaxDurationSeconds' => $phatAmMaxDurationSeconds,
                        'answerLabels'           => $answerLabels,
                        'savedRaw'               => $savedRaw,
                    ]) ?>
                  <?php elseif ($questionType === 'multi_select'): ?>
                    <?php $multiOptionCount = max(2, count($options)); ?>
                    <div class="session-quiz-options session-quiz-options--multi" data-session-multi-select-group>
                      <?php for ($i = 0; $i < $multiOptionCount; $i++): ?>
                        <?php
                          $key = chr(97 + $i);
                          $label = $answerLabels[$key] ?? strtoupper($key);
                          $optText = trim((string) ($options[$i] ?? ''));
                          if ($optText === '') {
                              continue;
                          }
                        ?>
                        <label class="session-quiz-option session-quiz-option--multi">
                          <input type="checkbox" value="<?= esc($key) ?>" data-multi-select-choice>
                          <span class="session-quiz-option-key"><?= esc($label) ?></span>
                          <span class="session-quiz-option-text course-rich-content"><?= app(\App\Support\Questions\QuestionBankItemModel::class)->renderOptionContent($optText, $label) ?></span>
                        </label>
                      <?php endfor ?>
                      <input
                        type="hidden"
                        name="answers[<?= esc((string) $questionId) ?>]"
                        value="<?= esc($savedRaw, 'attr') ?>"
                        data-multi-select-complete-input
                      >
                    </div>
                  <?php else: ?>
                  <div class="session-quiz-options">
                    <?php for ($i = 0, $choiceCount = max(4, count($options)); $i < $choiceCount && $i < 8; $i++): ?>
                      <?php
                        $key = chr(97 + $i);
                        $label = $answerLabels[$key] ?? strtoupper($key);
                        $optText = trim((string) ($options[$i] ?? ''));
                        if ($optText === '') {
                            continue;
                        }
                      ?>
                      <label class="session-quiz-option">
                        <input type="radio" name="answers[<?= esc((string) $questionId) ?>]" value="<?= esc($key) ?>"<?= $savedRaw === $key ? ' checked' : '' ?>>
                        <span class="session-quiz-option-key"><?= esc($label) ?></span>
                        <span class="session-quiz-option-text course-rich-content"><?= app(\App\Support\Questions\QuestionBankItemModel::class)->renderOptionContent($optText, $label) ?></span>
                      </label>
                    <?php endfor ?>
                  </div>
                  <?php endif ?>
                </fieldset>
              <?php endforeach ?>
