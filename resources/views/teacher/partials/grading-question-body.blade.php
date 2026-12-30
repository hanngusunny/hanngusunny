@php
    $parser = app(\App\Support\Questions\QuestionParser::class);
    $scoring = app(\App\Services\AssessmentSubmissionService::class);
    $gradingService = app(\App\Services\TeacherGradingService::class);

    $entry = is_array($entry ?? null) ? $entry : [];
    $detail = is_array($detail ?? null) ? $detail : [];
    $interactive = ! empty($interactive);
    $useHeaderScoreInput = ! empty($useHeaderScoreInput);
    $activeTab = (string) ($activeTab ?? \App\Services\TeacherGradingService::TAB_ALL);

    $question = is_array($entry['question'] ?? null) ? $entry['question'] : [];
    $qType = (string) ($entry['question_type'] ?? 'choice');
    $qId = (int) ($entry['question_id'] ?? 0);
    $answerRow = is_array($entry['answer_row'] ?? null) ? $entry['answer_row'] : [];
    $selected = (string) ($entry['selected_answer'] ?? '');
    $source = (string) ($entry['source'] ?? 'session');
    $isAssessment = $source === 'assessment';
    $isPassFailOnly = ! empty($entry['is_pass_fail_only']) || ! empty($detail['is_pass_fail_only']) || $source === 'session';
    $maxPoints = (float) ($entry['max_points'] ?? 0);
    $earnedPoints = $entry['earned_points'] ?? null;
    $isManual = ! empty($entry['is_manual']);
    $isGraded = ! empty($entry['is_graded']);
    $gradeMode = (string) ($entry['grade_mode'] ?? 'essay');
    $answerKey = (string) ($entry['answer_key'] ?? '');
    $submissionKey = (string) ($detail['submission_key'] ?? '');
    $saveUrl = (string) ($detail['save_url'] ?? route('teacher.grading.save'));
    $uploadUrl = (string) ($detail['upload_url'] ?? route('teacher.grading.upload'));
    $courseId = (int) ($detail['course_id'] ?? 0);
    $assessmentId = (int) ($detail['assessment_id'] ?? 0);
    $studentId = (int) ($detail['student']['id'] ?? 0);
    $answerLabels = ['a' => 'A', 'b' => 'B', 'c' => 'C', 'd' => 'D', 'e' => 'E', 'f' => 'F', 'g' => 'G', 'h' => 'H'];

    $questionHtml = (string) ($question['question_text'] ?? '');
    $plainPrompt = \App\Support\HtmlContent::plain($questionHtml);
    $hasMediaPrompt = preg_match('/<(img|audio|video|iframe|table|ul|ol|figure)\b/i', $questionHtml) === 1;
    $hasPrompt = $plainPrompt !== '' || $hasMediaPrompt;

    $rawComment = (string) ($answerRow['teacher_comment'] ?? '');
    $plainComment = '';
    if ($rawComment !== '' && ! str_starts_with(ltrim($rawComment), '{')) {
        $plainComment = \App\Support\HtmlContent::plain($rawComment);
    } elseif ($qType === 'word_translate') {
        $plainComment = $parser->decodeWordTranslateReviewComment($rawComment);
    } elseif ($qType === 'phat_am') {
        $paReview = $parser->decodePhatAmTeacherReview($rawComment);
        $plainComment = \App\Support\HtmlContent::plain((string) ($paReview['text'] ?? ''));
    } elseif ($rawComment !== '') {
        $plainComment = $parser->decodeCompositeFillReviewComment($rawComment);
    }
    $decodedJson = json_decode($selected, true);
@endphp

@if ($qType === 'choice')
    @php
        $options = $parser->decodeChoiceOptions($question);
        $figmaFields = $parser->decodeFigmaQuestionFields($question);
        $choiceInstruction = trim((string) ($figmaFields['prompt'] ?? ''));
        $selectedLetter = strtolower(trim($selected));
        $correctLetter = strtolower(trim((string) ($question['correct_answer'] ?? '')));
    @endphp
    <div class="sn-tg-answer-box">
        @if ($choiceInstruction !== '' && $choiceInstruction !== $plainPrompt)
            <div class="sn-tg-prompt" style="font-weight:700;margin-bottom:4px;">{{ $choiceInstruction }}</div>
        @endif
        @if ($hasPrompt)
            <div class="sn-tg-prompt course-rich-content">{!! \App\Support\HtmlContent::render($questionHtml) !!}</div>
        @endif
        <div class="sn-tg-choice-row">
            @foreach ($options as $letter => $optText)
                @php
                    $lKey = is_int($letter) ? chr(97 + $letter) : strtolower((string) $letter);
                    $isChosen = $selectedLetter === $lKey;
                    $isRight = $correctLetter === $lKey;
                    $optClass = '';
                    if ($isChosen && $isRight) {
                        $optClass = 'is-correct';
                    } elseif ($isChosen && ! $isRight) {
                        $optClass = 'is-wrong';
                    } elseif (! $isChosen && $isRight) {
                        $optClass = 'is-answer-hint';
                    }
                @endphp
                <span class="sn-tg-choice-pill {{ $optClass }}">
                    <strong>{{ strtoupper($lKey) }}</strong>
                    <span>{!! \App\Support\HtmlContent::render((string) $optText) !!}</span>
                </span>
            @endforeach
        </div>
    </div>

@elseif ($qType === 'multi_select')
    @php
        $options = $parser->decodeChoiceOptions($question);
        $selectedMulti = $parser->parseMultiSelectLetters($selected);
        $correctMulti = $parser->parseMultiSelectLetters((string) ($question['correct_answer'] ?? ''));
    @endphp
    <div class="sn-tg-answer-box">
        @if ($hasPrompt)
            <div class="sn-tg-prompt course-rich-content">{!! \App\Support\HtmlContent::render($questionHtml) !!}</div>
        @endif
        <div class="sn-tg-choice-row">
            @foreach ($options as $letter => $optText)
                @php
                    $lKey = is_int($letter) ? chr(97 + $letter) : strtolower((string) $letter);
                    $isChosen = in_array($lKey, $selectedMulti, true);
                    $isRight = in_array($lKey, $correctMulti, true);
                    $optClass = '';
                    if ($isChosen && $isRight) {
                        $optClass = 'is-correct';
                    } elseif ($isChosen && ! $isRight) {
                        $optClass = 'is-wrong';
                    } elseif (! $isChosen && $isRight) {
                        $optClass = 'is-answer-hint';
                    }
                @endphp
                <span class="sn-tg-choice-pill sn-tg-choice-pill--check {{ $optClass }}">
                    <span class="sn-tg-check-box{{ $isChosen ? ' is-checked' : '' }}" aria-hidden="true">
                        @if ($isChosen)
                            <svg width="12" height="12" viewBox="0 0 12 12" fill="none"><path d="M2.5 6.2L4.8 8.5L9.5 3.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        @endif
                    </span>
                    <span>{!! \App\Support\HtmlContent::render((string) $optText) !!}</span>
                </span>
            @endforeach
        </div>
    </div>

@elseif ($qType === 'fill_blanks')
    @php
        $blankData = $parser->decodeFillBlanksData($question);
        $lineGroups = $parser->parseFillBlanksLineGroups((string) ($blankData['template'] ?? ''));
        $expectedBlanks = is_array($blankData['answers'] ?? null) ? $blankData['answers'] : [];
        $blankAlternatives = is_array($blankData['alternatives'] ?? null) ? $blankData['alternatives'] : [];
        $studentBlanks = is_array($decodedJson) && is_array($decodedJson['blanks'] ?? null) ? $decodedJson['blanks'] : [];
        $autoBlankMap = $parser->fillBlanksCorrectMap($expectedBlanks, $studentBlanks, $blankAlternatives);
    @endphp
    <div class="sn-tg-answer-box">
        @if ($hasPrompt && mb_strtolower($plainPrompt) !== mb_strtolower($entry['question_type_label'] ?? ''))
            <div class="sn-tg-prompt course-rich-content">{!! \App\Support\HtmlContent::render($questionHtml) !!}</div>
        @endif

        <div class="sn-tg-blanks-lines">
            @foreach ($lineGroups as $lineIdx => $segments)
                <div class="sn-tg-blank-line">
                    @foreach ($segments as $seg)
                        @if (($seg['type'] ?? '') === 'blank')
                            @php
                                $bIdx = (int) ($seg['index'] ?? 0);
                                $expVal = trim((string) ($expectedBlanks[$bIdx] ?? ''));
                                $stuVal = trim((string) ($studentBlanks[$bIdx] ?? ''));
                                $bOk = ! empty($autoBlankMap[$bIdx]);
                            @endphp
                            <span class="sn-tg-blank-pair">
                                @if ($expVal !== '')
                                    <span class="sn-tg-blank-model" title="Đáp án đúng #{{ $bIdx + 1 }}">{{ $expVal }}</span>
                                @endif
                                <span class="sn-tg-blank-student {{ $bOk ? 'is-correct' : 'is-wrong' }}">{{ $stuVal !== '' ? $stuVal : '—' }}</span>
                            </span>
                        @else
                            <span class="sn-tg-blank-text">{{ (string) ($seg['text'] ?? '') }}</span>
                        @endif
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>

@elseif ($qType === 'word_translate')
    @php
        $wtItems = $parser->decodeWordTranslateData($question)['items'] ?? [];
        $wtTotal = count($wtItems);
        $wtTranslations = is_array($decodedJson) && is_array($decodedJson['translations'] ?? null)
            ? $decodedJson['translations']
            : [];
        $wtReviews = $parser->decodeWordTranslateItemReview($rawComment);
        $wtGradedCount = 0;
        $wtCorrectCount = 0;
        foreach ($wtItems as $wIdx => $_wRow) {
            if (isset($wtReviews[(int) $wIdx]) && array_key_exists('is_correct', $wtReviews[(int) $wIdx])) {
                $wtGradedCount++;
                if (! empty($wtReviews[(int) $wIdx]['is_correct'])) {
                    $wtCorrectCount++;
                }
            }
        }
        $hasLegacyAutoOnly = $wtReviews === [] && ! $interactive && $isGraded && ($earnedPoints !== null || ! empty($answerRow['is_correct']));
        $wtAutoFallbackMap = $hasLegacyAutoOnly
            ? (is_array($parser->scoreWordTranslateSubmission($question, $selected, $maxPoints)['correct_map'] ?? null)
                ? $parser->scoreWordTranslateSubmission($question, $selected, $maxPoints)['correct_map']
                : [])
            : [];
        $itemWeight = $wtTotal > 0 ? round($maxPoints / $wtTotal, 2) : 0.0;
        $canGradeWt = $interactive && $wtTotal > 0 && ($isAssessment || (int) ($entry['answer_id'] ?? 0) > 0);
    @endphp
    @if ($hasPrompt)
        <div class="sn-tg-section-label">Đề bài</div>
        <div class="sn-tg-prompt course-rich-content">{!! \App\Support\HtmlContent::render($questionHtml) !!}</div>
    @endif

    @if ($canGradeWt)
        <form
            id="sn-tg-qform-{{ $qId }}"
            method="post"
            action="{{ $saveUrl }}"
            class="sn-tg-grade-form"
            data-unified-grade-form
            data-question-id="{{ $qId }}"
            data-max-points="{{ $scoring->formatPoints($maxPoints) }}"
            data-grade-kind="word_translate"
            data-wt-total-items="{{ $wtTotal }}"
        >
            @csrf
            <input type="hidden" name="course_id" value="{{ $courseId }}">
            <input type="hidden" name="grade_mode" value="word_translate">
            @if ($isAssessment)
                <input type="hidden" name="assessment_id" value="{{ $assessmentId }}">
                <input type="hidden" name="user_id" value="{{ $studentId }}">
                <input type="hidden" name="question_id" value="{{ $qId }}">
                <input type="hidden" name="muc" value="{{ $activeTab }}">
            @else
                <input type="hidden" name="muc" value="{{ $activeTab }}">
                <input type="hidden" name="submission_key" value="{{ $submissionKey }}">
                <input type="hidden" name="answer_key" value="{{ $answerKey }}">
                <input type="hidden" name="bai" value="{{ $answerKey }}">
            @endif

            <div class="sn-tg-wt-headbar">
                <span class="sn-tg-wt-progress">
                    Đã chấm <strong data-wt-graded-count>{{ $wtGradedCount }}</strong>/{{ $wtTotal }} từ
                </span>
                <span class="sn-tg-wt-hint">
                    {{ $isPassFailOnly ? 'Tích Đúng hoặc Sai cho từng từ.' : 'Tích Đúng hoặc Sai cho từng từ — điểm mỗi từ và tổng câu tự động nhảy theo.' }}
                </span>
            </div>
    @endif

    <div class="sn-tg-wt-table-wrap">
        <table class="sn-tg-wt-table">
            <thead>
                <tr>
                    <th>Từ cho sẵn</th>
                    <th>Học sinh điền</th>
                    <th>Chấm điểm</th>
                    @if (! $isPassFailOnly)
                        <th class="is-right">Điểm</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach ($wtItems as $idx => $itemRow)
                    @php
                        $norm = $parser->normalizeWordTranslateItem(is_array($itemRow) ? $itemRow : []);
                        $srcType = (string) ($norm['source_type'] ?? 'text');
                        $srcVal = trim((string) ($norm['source'] ?? ''));
                        $srcImg = ($srcType === 'image' && $srcVal !== '') ? $parser->resolveWordLinkMediaUrl($srcVal) : '';
                        $modelVal = trim((string) ($norm['answer'] ?? ''));
                        $stuVal = trim((string) ($wtTranslations[(int) $idx] ?? ''));

                        $savedRowRev = $wtReviews[(int) $idx] ?? null;
                        $hasRowVerdict = is_array($savedRowRev) && array_key_exists('is_correct', $savedRowRev);
                        $isOk = $hasRowVerdict
                            ? ! empty($savedRowRev['is_correct'])
                            : ($hasLegacyAutoOnly ? ! empty($wtAutoFallbackMap[(int) $idx]) : null);
                        $rowPts = $isOk === true ? $itemWeight : ($isOk === false ? 0.0 : null);
                        $stuTone = $isOk === true ? 'is-correct' : ($isOk === false ? 'is-wrong' : 'is-pending');
                        $ptsTone = $isOk === true ? '' : ($isOk === false ? ' is-zero' : ' is-pending');
                    @endphp
                    <tr data-wt-row data-wt-idx="{{ (int) $idx }}" @if (! $canGradeWt && (int) $idx >= 10) data-wt-extra hidden @endif>
                        <td>
                            <div class="sn-tg-wt-src">
                                @if ($srcImg !== '')
                                    <img src="{{ $srcImg }}" alt="" class="sn-tg-wt-img">
                                @else
                                    <strong>{{ $srcVal !== '' ? $srcVal : '—' }}</strong>
                                @endif
                                @if ($modelVal !== '')
                                    <small>Đáp án: {{ $modelVal }}</small>
                                @endif
                            </div>
                        </td>
                        <td>
                            <span class="sn-tg-wt-student {{ $stuTone }}" data-wt-student>
                                {{ $stuVal !== '' ? $stuVal : '—' }}
                            </span>
                        </td>
                        <td>
                            @if ($canGradeWt)
                                <div class="sn-tg-verdict-group" role="radiogroup" aria-label="Chấm từ {{ (int) $idx + 1 }}">
                                    <label class="sn-tg-verdict-opt is-ok">
                                        <input
                                            type="radio"
                                            name="item_grades[{{ (int) $idx }}][is_correct]"
                                            value="1"
                                            data-wt-verdict="{{ (int) $idx }}"
                                            @checked($isOk === true)
                                        >
                                        <span>Đúng</span>
                                    </label>
                                    <label class="sn-tg-verdict-opt is-no">
                                        <input
                                            type="radio"
                                            name="item_grades[{{ (int) $idx }}][is_correct]"
                                            value="0"
                                            data-wt-verdict="{{ (int) $idx }}"
                                            @checked($isOk === false)
                                        >
                                        <span>Sai</span>
                                    </label>
                                </div>
                            @else
                                <div class="sn-tg-verdict-static">
                                    <span class="sn-tg-verdict-chip{{ $isOk === true ? ' is-ok' : '' }}">Đúng</span>
                                    <span class="sn-tg-verdict-chip{{ $isOk === false ? ' is-no' : '' }}">Sai</span>
                                </div>
                            @endif
                        </td>
                        @if (! $isPassFailOnly)
                            <td class="is-right">
                                <span class="sn-tg-wt-pts{{ $ptsTone }}" data-wt-row-pts="{{ (int) $idx }}">
                                    {{ $rowPts !== null ? $gradingService->formatScoreVi($rowPts) : '—' }} / {{ $gradingService->formatScoreVi($itemWeight) }}
                                </span>
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if (! $canGradeWt && $wtTotal > 10)
            <div class="sn-tg-wt-more-bar" data-wt-more-bar data-wt-total="{{ $wtTotal }}">
                <span data-wt-count-label>Hiển thị 10/{{ $wtTotal }} từ</span>
                <button type="button" class="sn-tg-wt-more-btn" data-wt-expand>Xem thêm {{ $wtTotal - 10 }} từ</button>
            </div>
        @endif
    </div>

    @if ($canGradeWt)
            <div class="sn-tg-comment-box">
                <textarea
                    class="sn-tg-comment-input sn-tg-comment-input--compact"
                    name="teacher_comment"
                    rows="1"
                    data-autogrow-comment
                    placeholder="Nhận xét cho học sinh…"
                >{{ $plainComment }}</textarea>
            </div>

            <div class="sn-tg-inline-form-foot">
                <span class="sn-tg-autosave-hint" data-form-status></span>
                <button type="submit" class="sn-tg-mini-save-btn">Lưu câu này</button>
            </div>
        </form>
    @elseif ($plainComment !== '')
        <div class="sn-tg-comment-readonly">{{ $plainComment }}</div>
    @endif

@elseif ($qType === 'word_link' || $qType === 'memory_match')
    @php
        $pairs = $qType === 'word_link'
            ? $parser->decodePlayableWordLinkPairs($question)
            : $parser->decodePlayableMemoryPairs($question);
        $gameDone = is_array($decodedJson) && ($decodedJson['status'] ?? '') === 'completed';
        $isRight = ! empty($answerRow['is_correct']);
        $studentLinks = ($qType === 'word_link' && is_array($decodedJson) && is_array($decodedJson['links'] ?? null))
            ? $decodedJson['links']
            : [];
    @endphp
    <div class="sn-tg-answer-box">
        @if ($hasPrompt && mb_strtolower($plainPrompt) !== mb_strtolower($entry['question_type_label'] ?? ''))
            <div class="sn-tg-prompt course-rich-content">{!! \App\Support\HtmlContent::render($questionHtml) !!}</div>
        @endif
        @if ($qType === 'memory_match')
            {{-- 09: Lật thẻ ghép từ – ảnh (#909:123345) --}}
            <div class="sn-tg-mem-grid">
                @foreach ($pairs as $pair)
                    @php
                        $imgVal = trim((string) ($pair['image'] ?? $pair['a_value'] ?? ''));
                        $labelVal = trim((string) ($pair['label'] ?? $pair['b_value'] ?? ''));
                        $isImgUrl = $imgVal !== '' && (str_starts_with($imgVal, 'http') || str_starts_with($imgVal, '/'));
                        $pairOk = $gameDone && $isRight;
                    @endphp
                    <div class="sn-tg-mem-card {{ $pairOk ? 'is-correct' : ($gameDone ? 'is-wrong' : '') }}">
                        @if ($labelVal !== '')
                            <strong class="sn-tg-mem-label">{{ $labelVal }}</strong>
                        @endif
                        @if ($isImgUrl)
                            <img src="{{ $imgVal }}" alt="{{ $labelVal }}" class="sn-tg-mem-img" loading="lazy">
                        @elseif ($imgVal !== '')
                            <span class="sn-tg-mem-text">{{ $imgVal }}</span>
                        @endif
                    </div>
                @endforeach
            </div>
            <p class="sn-tg-hint-text {{ $gameDone && $isRight ? 'is-ok' : '' }}">
                {{ $gameDone ? 'Đã ghép '.count($pairs).'/'.count($pairs).' cặp' : 'Chưa hoàn thành lật thẻ' }}
            </p>
        @else
            {{-- 06/07: Nối từ / Nối ảnh – từ (#1251:35527 · #652:30845) --}}
            @if ($studentLinks !== [])
                @php $rightLinksCount = 0; @endphp
                <div class="sn-tg-link-rows">
                    @foreach ($studentLinks as $lnk)
                        @php
                            $aIdx = (string) ($lnk['a'] ?? '');
                            $bIdx = (string) ($lnk['b'] ?? '');
                            $leftPair = (ctype_digit($aIdx) && isset($pairs[(int) $aIdx])) ? $pairs[(int) $aIdx] : null;
                            $chosenRightPair = (ctype_digit($bIdx) && isset($pairs[(int) $bIdx])) ? $pairs[(int) $bIdx] : null;
                            $linkOk = $aIdx !== '' && $aIdx === $bIdx;
                            if ($linkOk) {
                                $rightLinksCount++;
                            }
                            $lType = (string) ($leftPair['a_type'] ?? 'text');
                            $lVal = (string) ($leftPair['a_value'] ?? '');
                            $rType = (string) ($chosenRightPair['b_type'] ?? 'text');
                            $rVal = (string) ($chosenRightPair['b_value'] ?? '—');
                            $expType = (string) ($leftPair['b_type'] ?? 'text');
                            $expVal = (string) ($leftPair['b_value'] ?? '');
                        @endphp
                        <div class="sn-tg-link-row">
                            <span class="sn-tg-link-left">
                                @if ($lType === 'image' && $lVal !== '')
                                    <img src="{{ $lVal }}" alt="" class="sn-tg-compact-pair-img" loading="lazy">
                                @else
                                    <strong>{{ $lVal !== '' ? $lVal : '—' }}</strong>
                                @endif
                            </span>
                            <span class="sn-tg-link-arrow" aria-hidden="true">→</span>
                            <span class="sn-tg-link-right {{ $linkOk ? 'is-correct' : 'is-wrong' }}">
                                @if ($rType === 'image' && $rVal !== '')
                                    <img src="{{ $rVal }}" alt="" class="sn-tg-compact-pair-img" loading="lazy">
                                @else
                                    <span>{{ $rVal !== '' ? $rVal : '—' }}</span>
                                @endif
                            </span>
                            @if (! $linkOk && $expVal !== '')
                                <span class="sn-tg-link-correct-hint">
                                    Đúng:
                                    @if ($expType === 'image')
                                        <img src="{{ $expVal }}" alt="" class="sn-tg-compact-pair-img" loading="lazy">
                                    @else
                                        <strong>{{ $expVal }}</strong>
                                    @endif
                                </span>
                            @endif
                        </div>
                    @endforeach
                </div>
                <p class="sn-tg-hint-text {{ $rightLinksCount === count($pairs) ? 'is-ok' : 'is-no' }}">
                    Đã nối đúng {{ $rightLinksCount }}/{{ count($pairs) }} cặp
                </p>
            @else
                <div class="sn-tg-compact-pairs">
                    @foreach ($pairs as $pair)
                        @php
                            $lType = (string) ($pair['a_type'] ?? 'text');
                            $rType = (string) ($pair['b_type'] ?? 'text');
                            $lVal = (string) ($pair['a_value'] ?? $pair['image'] ?? '');
                            $rVal = (string) ($pair['b_value'] ?? $pair['label'] ?? '');
                        @endphp
                        <span class="sn-tg-compact-pair-pill {{ $isRight ? 'is-correct' : 'is-wrong' }}">
                            <span class="sn-tg-compact-pair-part">
                                @if ($lType === 'image' && $lVal !== '')
                                    <img src="{{ $lVal }}" alt="" class="sn-tg-compact-pair-img" loading="lazy">
                                @else
                                    <strong>{{ $lVal !== '' ? $lVal : '—' }}</strong>
                                @endif
                            </span>
                            <span class="sn-tg-compact-pair-dash" aria-hidden="true">→</span>
                            <span class="sn-tg-compact-pair-part">
                                @if ($rType === 'image' && $rVal !== '')
                                    <img src="{{ $rVal }}" alt="" class="sn-tg-compact-pair-img" loading="lazy">
                                @else
                                    <span>{{ $rVal !== '' ? $rVal : '—' }}</span>
                                @endif
                            </span>
                        </span>
                    @endforeach
                </div>
                <p class="sn-tg-hint-text {{ $isRight ? 'is-ok' : 'is-no' }}">
                    {{ $isRight ? 'Đã nối đúng '.count($pairs).'/'.count($pairs).' cặp' : 'Chưa đúng đủ '.count($pairs).' cặp' }}
                </p>
            @endif
        @endif
    </div>

@elseif ($qType === 'word_order')
    {{-- 05: Sắp xếp câu (#909:123044) --}}
    @php
        $woTokens = $parser->decodePlayableWordOrderTokens($question);
        $woTokenMap = [];
        foreach ($woTokens as $tok) {
            $woTokenMap[(string) ($tok['id'] ?? '')] = (string) ($tok['text'] ?? '');
        }
        $studentOrder = is_array($decodedJson) && is_array($decodedJson['order'] ?? null) ? $decodedJson['order'] : [];
        $expectedSentence = $parser->formatWordOrderSentence($question);
        $isRight = ! empty($answerRow['is_correct']);
    @endphp
    <div class="sn-tg-answer-box">
        @if ($hasPrompt && mb_strtolower($plainPrompt) !== mb_strtolower($entry['question_type_label'] ?? ''))
            <div class="sn-tg-prompt course-rich-content">{!! \App\Support\HtmlContent::render($questionHtml) !!}</div>
        @endif
        @if ($studentOrder !== [])
            <div class="sn-tg-wo-chips">
                @foreach ($studentOrder as $pos => $tokId)
                    @php
                        $tokKey = (string) $tokId;
                        $tokText = $woTokenMap[$tokKey] ?? $tokKey;
                        $expectedId = (string) ($woTokens[(int) $pos]['id'] ?? '');
                        $posOk = $isRight || ($expectedId !== '' && $tokKey === $expectedId);
                    @endphp
                    <span class="sn-tg-wo-chip {{ $posOk ? 'is-correct' : 'is-wrong' }}">{{ $tokText }}</span>
                @endforeach
            </div>
            @if (! $isRight && $expectedSentence !== '')
                <p class="sn-tg-correct-hint"><strong>Thứ tự đúng:</strong> {{ $expectedSentence }}</p>
            @endif
        @else
            <span class="sn-tg-muted">Học sinh chưa hoàn thành sắp xếp câu</span>
        @endif
    </div>

@elseif ($qType === 'category_sort')
    {{-- 08: Phân loại từ (#909:123198) --}}
    @php
        $csData = $parser->decodeCategorySortData($question);
        $csGroups = is_array($csData['groups'] ?? null) ? $csData['groups'] : [];
        $csItems = is_array($csData['items'] ?? null) ? $csData['items'] : [];
        $csGroupNameById = [];
        foreach ($csGroups as $grp) {
            $gid = (string) ($grp['id'] ?? '');
            $csGroupNameById[$gid] = trim((string) ($grp['label'] ?? $grp['title'] ?? $grp['name'] ?? $gid));
        }
        $csItemById = [];
        foreach ($csItems as $it) {
            $csItemById[(string) ($it['id'] ?? '')] = $it;
        }
        $csAssignments = is_array($decodedJson) && is_array($decodedJson['assignments'] ?? null)
            ? $decodedJson['assignments']
            : [];
        $assignedByGroup = [];
        foreach ($csGroups as $grp) {
            $assignedByGroup[(string) ($grp['id'] ?? '')] = [];
        }
        foreach ($csAssignments as $asg) {
            if (! is_array($asg)) {
                continue;
            }
            $iid = (string) ($asg['item_id'] ?? '');
            $gid = (string) ($asg['group_id'] ?? '');
            if ($iid === '' || ! isset($csItemById[$iid])) {
                continue;
            }
            $expectedGid = (string) ($csItemById[$iid]['group_id'] ?? '');
            $assignedByGroup[$gid][] = [
                'text' => (string) ($csItemById[$iid]['text'] ?? ''),
                'ok' => $gid !== '' && $gid === $expectedGid,
                'expected_group' => $csGroupNameById[$expectedGid] ?? '',
            ];
        }
        $isRight = ! empty($answerRow['is_correct']);
    @endphp
    <div class="sn-tg-answer-box">
        @if ($hasPrompt && mb_strtolower($plainPrompt) !== mb_strtolower($entry['question_type_label'] ?? ''))
            <div class="sn-tg-prompt course-rich-content">{!! \App\Support\HtmlContent::render($questionHtml) !!}</div>
        @endif
        @if ($csGroups !== [] && $csAssignments !== [])
            <div class="sn-tg-cs-grid">
                @foreach ($csGroups as $grp)
                    @php
                        $gid = (string) ($grp['id'] ?? '');
                        $gTitle = $csGroupNameById[$gid] ?? 'Nhóm';
                        $gItems = $assignedByGroup[$gid] ?? [];
                    @endphp
                    <div class="sn-tg-cs-box">
                        <strong class="sn-tg-cs-head">{{ $gTitle }}</strong>
                        <div class="sn-tg-cs-chips">
                            @forelse ($gItems as $gi)
                                <span
                                    class="sn-tg-cs-chip {{ $gi['ok'] ? 'is-correct' : 'is-wrong' }}"
                                    @if (! $gi['ok'] && $gi['expected_group'] !== '') title="Đúng thuộc: {{ $gi['expected_group'] }}" @endif
                                >{{ $gi['text'] }}</span>
                            @empty
                                <span class="sn-tg-muted">Chưa có từ</span>
                            @endforelse
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <p class="sn-tg-hint-text {{ $isRight ? 'is-ok' : 'is-no' }}">
                {{ $csAssignments !== [] ? ($isRight ? 'Học sinh đã phân loại đúng' : 'Phân loại chưa chính xác') : 'Học sinh chưa hoàn thành câu này' }}
            </p>
        @endif
    </div>

@elseif ($qType === 'phat_am' || $qType === 'listening')
    @php
        $isPhatAm = $qType === 'phat_am';
        $bundle = $isPhatAm
            ? $parser->decodePhatAmBundle($question)
            : $parser->decodeListeningBundle($question);
        $subQuestions = is_array($bundle['questions'] ?? null) ? $bundle['questions'] : [];
        $submittedSub = $isPhatAm
            ? $parser->decodePhatAmStudentAnswersPayload($selected)
            : $parser->decodeListeningStudentAnswersPayload($selected);
        $paPrompt = $isPhatAm ? trim((string) ($bundle['prompt'] ?? '')) : '';
        $paRequireRecording = $isPhatAm && $parser->normalizePhatAmRequireRecording($bundle['require_recording'] ?? false);
        $paRecording = $isPhatAm ? $parser->decodePhatAmStudentRecording($selected) : '';
        $paRecUrl = $paRecording !== '' ? $parser->resolvePhatAmRecordingUrl($paRecording) : '';
        $listenCfg = ! $isPhatAm ? $parser->decodeListeningConfig($question) : null;
        $listenAudioUrl = is_array($listenCfg) ? $parser->resolveListeningAudioUrl((string) ($listenCfg['audio'] ?? '')) : '';
        $reviewIndexes = $parser->compositeReviewItemIndexes($question);
        $useCompositeReview = $reviewIndexes !== [];
        $compReviews = $useCompositeReview ? $parser->decodeCompositeFillItemReviews($rawComment) : [];
        $compState = $subQuestions !== []
            ? $parser->resolveCompositeItemGradeState($question, $selected, $rawComment, $maxPoints)
            : ['weights' => [], 'earned' => []];
        $canGradeComp = $interactive && ($isAssessment || (int) ($entry['answer_id'] ?? 0) > 0);
        $compFormKind = $isAssessment
            ? ($subQuestions !== [] ? 'composite_items' : 'points')
            : ($useHeaderScoreInput ? 'points' : ($useCompositeReview ? 'composite_fill' : ($isPhatAm ? 'phat_am' : 'essay')));
        $compGradeModeInput = $isAssessment
            ? ($subQuestions !== [] ? 'composite_items' : '')
            : ($useHeaderScoreInput ? 'points' : ($useCompositeReview ? 'composite_fill' : ($isPhatAm ? 'phat_am' : 'essay')));
    @endphp

    @if ($hasPrompt)
        <div class="sn-tg-section-label">Đề bài</div>
        <div class="sn-tg-prompt course-rich-content">{!! \App\Support\HtmlContent::render($questionHtml) !!}</div>
    @endif
    @if ($paPrompt !== '')
        <div class="sn-tg-prompt course-rich-content">{!! \App\Support\HtmlContent::render($paPrompt) !!}</div>
    @endif

    @if ($canGradeComp)
        <form
            id="sn-tg-qform-{{ $qId }}"
            method="post"
            action="{{ $saveUrl }}"
            class="sn-tg-grade-form"
            data-unified-grade-form
            data-question-id="{{ $qId }}"
            data-max-points="{{ $scoring->formatPoints($maxPoints) }}"
            data-grade-kind="{{ $compFormKind }}"
        >
            @csrf
            <input type="hidden" name="course_id" value="{{ $courseId }}">
            @if ($isAssessment)
                <input type="hidden" name="grade_mode" value="{{ $compGradeModeInput }}">
                <input type="hidden" name="assessment_id" value="{{ $assessmentId }}">
                <input type="hidden" name="user_id" value="{{ $studentId }}">
                <input type="hidden" name="question_id" value="{{ $qId }}">
                <input type="hidden" name="muc" value="{{ $activeTab }}">
            @else
                <input type="hidden" name="grade_mode" value="{{ $compGradeModeInput }}">
                <input type="hidden" name="muc" value="{{ $activeTab }}">
                <input type="hidden" name="submission_key" value="{{ $submissionKey }}">
                <input type="hidden" name="answer_key" value="{{ $answerKey }}">
                <input type="hidden" name="bai" value="{{ $answerKey }}">
            @endif
    @endif

    <div class="sn-tg-sub-stack">
        @if ($listenAudioUrl !== '')
            <div class="sn-tg-sub-card">
                <div class="sn-tg-sub-head">
                    <span class="sn-tg-sub-badge is-blue">File nghe</span>
                    <strong>Audio bài nghe</strong>
                </div>
                <div class="sn-tg-audio-player" data-sn-audio-player>
                    <button type="button" class="sn-tg-audio-play" data-audio-toggle aria-label="Phát audio">
                        <svg class="sn-tg-audio-ico-play" width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M4.2 2.8L13 8L4.2 13.2V2.8Z" fill="currentColor"/></svg>
                        <svg class="sn-tg-audio-ico-pause" width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true" hidden><rect x="3.5" y="2.8" width="3" height="10.4" rx="1" fill="currentColor"/><rect x="9.5" y="2.8" width="3" height="10.4" rx="1" fill="currentColor"/></svg>
                    </button>
                    <div class="sn-tg-audio-track" data-audio-track role="slider" aria-label="Tiến độ audio" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" tabindex="0">
                        <div class="sn-tg-audio-fill" data-audio-fill style="width:0%"></div>
                    </div>
                    <span class="sn-tg-audio-time" data-audio-time>00:00 / 00:00</span>
                    <audio preload="metadata" src="{{ $listenAudioUrl }}" data-audio-el></audio>
                </div>
            </div>
        @endif

        @if ($isPhatAm && ($paRequireRecording || $paRecUrl !== '' || $parser->hasPhatAmRecordingInSubmission($selected)))
            <div class="sn-tg-sub-card">
                <div class="sn-tg-sub-head">
                    <span class="sn-tg-sub-badge is-orange">Ghi âm</span>
                    <strong>Bản ghi âm của học sinh</strong>
                </div>
                @if ($paRecUrl !== '')
                    <div class="sn-tg-audio-player" data-sn-audio-player>
                        <button type="button" class="sn-tg-audio-play" data-audio-toggle aria-label="Phát ghi âm">
                            <svg class="sn-tg-audio-ico-play" width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M4.2 2.8L13 8L4.2 13.2V2.8Z" fill="currentColor"/></svg>
                            <svg class="sn-tg-audio-ico-pause" width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true" hidden><rect x="3.5" y="2.8" width="3" height="10.4" rx="1" fill="currentColor"/><rect x="9.5" y="2.8" width="3" height="10.4" rx="1" fill="currentColor"/></svg>
                        </button>
                        <div class="sn-tg-audio-track" data-audio-track role="slider" aria-label="Tiến độ ghi âm" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" tabindex="0">
                            <div class="sn-tg-audio-fill" data-audio-fill style="width:0%"></div>
                        </div>
                        <span class="sn-tg-audio-time" data-audio-time>00:00 / 00:00</span>
                        <audio preload="metadata" src="{{ $paRecUrl }}" data-audio-el></audio>
                    </div>
                @else
                    <p class="sn-tg-muted">Học sinh chưa nộp bản ghi âm.</p>
                @endif
            </div>
        @endif

        @foreach ($subQuestions as $subIdx => $subQ)
            @php
                $subMode = (string) ($subQ['answer_mode'] ?? 'choice');
                $subModeLabel = match ($subMode) {
                    'fill' => 'Tự luận',
                    'true_false' => 'Đúng / Sai',
                    'multi_select' => 'Chọn nhiều',
                    'multi_choice' => 'Trắc nghiệm',
                    'fill_blanks' => 'Điền chỗ trống',
                    'word_link' => 'Nối từ',
                    default => 'Trắc nghiệm',
                };
                $subPrompt = trim((string) ($subQ['choice_question'] ?? ''));
                $subAns = is_array($submittedSub[$subIdx] ?? null) ? $submittedSub[$subIdx] : [];
                $subTfItems = ($subMode === 'true_false' && is_array($subQ['true_false_items'] ?? null)) ? $subQ['true_false_items'] : [];
                $subTfAnswers = ($subMode === 'true_false' && is_array($subAns['answers'] ?? null)) ? $subAns['answers'] : [];
                $rawSubChoice = trim((string) ($subAns['choice'] ?? $subAns['selected'] ?? $subAns['answer'] ?? ''));
                $subVal = trim((string) ($subAns['text'] ?? $subAns['answer'] ?? $subAns['selected'] ?? $subAns['choice'] ?? ''));
                $subOpts = is_array($subQ['options'] ?? null) ? array_values($subQ['options']) : [];
                $subAutoCorrect = null;
                $subExpectedText = '';
                $chosenKeys = [];
                $expectedKeys = [];

                $formatChoiceKey = static function (string $key) use ($subOpts): string {
                    $cIdx = ord($key) - 97;
                    return isset($subOpts[$cIdx]) && trim((string) $subOpts[$cIdx]) !== ''
                        ? strtoupper($key).'. '.trim((string) $subOpts[$cIdx])
                        : strtoupper($key);
                };

                if (in_array($subMode, ['choice', 'multi_select'], true)) {
                    $chosenKeys = $rawSubChoice !== ''
                        ? ($subMode === 'multi_select'
                            ? $parser->parseMultiSelectLetters($rawSubChoice)
                            : [strtolower($rawSubChoice)])
                        : [];
                    $expectedRaw = trim((string) ($subQ['correct'] ?? ''));
                    $expectedKeys = $expectedRaw !== ''
                        ? ($subMode === 'multi_select'
                            ? $parser->parseMultiSelectLetters($expectedRaw)
                            : [strtolower($expectedRaw)])
                        : [];

                    if ($chosenKeys !== []) {
                        $subVal = implode(' · ', array_map($formatChoiceKey, $chosenKeys));
                    }
                    if ($expectedKeys !== []) {
                        $subExpectedText = implode(' · ', array_map($formatChoiceKey, $expectedKeys));
                        $sChosen = $chosenKeys;
                        $sExpected = $expectedKeys;
                        sort($sChosen);
                        sort($sExpected);
                        $subAutoCorrect = $sChosen !== [] && $sChosen === $sExpected;
                    }
                } elseif ($subMode === 'fill_blanks') {
                    $fbExpected = $parser->normalizeFillBlanksData(is_array($subQ['fill_blanks'] ?? null) ? $subQ['fill_blanks'] : [])['answers'] ?? [];
                    $fbStudent = is_array($subAns['blanks'] ?? null) ? $subAns['blanks'] : [];
                    if ($fbStudent !== []) {
                        $subVal = implode(' · ', array_map(static fn ($v) => trim((string) $v) !== '' ? trim((string) $v) : '—', $fbStudent));
                    }
                    if ($fbExpected !== []) {
                        $subExpectedText = implode(' · ', array_map(static fn ($v) => trim((string) $v), $fbExpected));
                        $allMatch = count($fbExpected) > 0;
                        foreach ($fbExpected as $bI => $expB) {
                            $stB = mb_strtolower(trim((string) ($fbStudent[$bI] ?? '')), 'UTF-8');
                            $exB = mb_strtolower(trim((string) $expB), 'UTF-8');
                            if ($stB === '' || $stB !== $exB) {
                                $allMatch = false;
                                break;
                            }
                        }
                        $subAutoCorrect = $allMatch;
                    }
                } elseif ($subMode === 'true_false') {
                    $tfItems = is_array($subQ['true_false_items'] ?? null) ? $subQ['true_false_items'] : [];
                    $tfStudent = is_array($subAns['answers'] ?? null) ? $subAns['answers'] : [];
                    if ($tfItems !== []) {
                        $stParts = [];
                        $exParts = [];
                        $allMatch = true;
                        foreach ($tfItems as $tfI => $tfRow) {
                            $expBool = ! empty($tfRow['answer']);
                            $stRaw = strtolower(trim((string) ($tfStudent[$tfI] ?? '')));
                            $stParts[] = ($tfI + 1).'. '.($stRaw === 'true' ? 'Đúng' : ($stRaw === 'false' ? 'Sai' : '—'));
                            $exParts[] = ($tfI + 1).'. '.($expBool ? 'Đúng' : 'Sai');
                            if ($stRaw !== ($expBool ? 'true' : 'false')) {
                                $allMatch = false;
                            }
                        }
                        $subVal = implode(' · ', $stParts);
                        $subExpectedText = implode(' · ', $exParts);
                        $subAutoCorrect = $allMatch;
                    }
                } elseif ($subMode === 'multi_choice') {
                    $mcItems = is_array($subQ['multi_choice_items'] ?? null) ? $subQ['multi_choice_items'] : [];
                    $mcStudent = is_array($subAns['answers'] ?? null) ? $subAns['answers'] : [];
                    if ($mcItems !== []) {
                        $stParts = [];
                        $exParts = [];
                        $allMatch = true;
                        foreach ($mcItems as $mcI => $mcRow) {
                            $mcOpts = is_array($mcRow['options'] ?? null) ? array_values($mcRow['options']) : [];
                            $expK = strtolower(trim((string) ($mcRow['correct'] ?? 'a')));
                            $stK = strtolower(trim((string) ($mcStudent[$mcI] ?? '')));
                            $fmtMc = static function (string $k) use ($mcOpts): string {
                                if ($k === '') return '—';
                                $idx = ord($k) - 97;
                                return isset($mcOpts[$idx]) && trim((string) $mcOpts[$idx]) !== ''
                                    ? strtoupper($k).'. '.trim((string) $mcOpts[$idx])
                                    : strtoupper($k);
                            };
                            $stParts[] = ($mcI + 1).') '.$fmtMc($stK);
                            $exParts[] = ($mcI + 1).') '.$fmtMc($expK);
                            if ($stK === '' || $stK !== $expK) {
                                $allMatch = false;
                            }
                        }
                        $subVal = implode(' · ', $stParts);
                        $subExpectedText = implode(' · ', $exParts);
                        $subAutoCorrect = $allMatch;
                    }
                } elseif ($subMode === 'word_link') {
                    $wlPairs = $parser->normalizeWordLinkPairRows(is_array($subQ['word_link_pairs'] ?? null) ? $subQ['word_link_pairs'] : []);
                    if (is_array($subAns['links'] ?? null) && $subAns['links'] !== []) {
                        $subVal = 'Đã nối '.count($subAns['links']).' cặp';
                    } elseif (($subAns['status'] ?? '') === 'completed') {
                        $subVal = 'Đã nối đủ '.count($wlPairs).' cặp';
                        $subAutoCorrect = true;
                    }
                    if ($wlPairs !== []) {
                        $pairLabels = array_map(static fn (array $p): string => trim((string) ($p['a_value'] ?? '')).' ↔ '.trim((string) ($p['b_value'] ?? '')), $wlPairs);
                        $subExpectedText = implode(' · ', array_filter($pairLabels, static fn (string $t): bool => $t !== '↔'));
                    }
                } else {
                    $subExpectedText = trim((string) ($subQ['sample_answer'] ?? $subQ['model_answer'] ?? $subQ['correct_answer'] ?? ''));
                }

                $subWeight = (float) ($compState['weights'][$subIdx] ?? 0);
                $subEarned = $compState['earned'][$subIdx] ?? null;
                $isSubFill = $subMode === 'fill';
                $subTypeLabel = match ($subMode) {
                    'fill' => 'Tự luận',
                    'true_false' => 'Đúng / Sai (O / X)',
                    'fill_blanks' => 'Điền chỗ trống',
                    'word_link' => 'Nối từ',
                    default => 'Trắc nghiệm',
                };
                $savedSubRev = $compReviews[(int) $subIdx] ?? null;
                $hasSubVerdict = is_array($savedSubRev) && array_key_exists('is_correct', $savedSubRev);
                $subVerdictOk = $hasSubVerdict && ! empty($savedSubRev['is_correct']);
                $subCode = ($entry['label'] ?? '1').chr(97 + ((int) $subIdx % 26));
                $subStateTone = ($subEarned === null)
                    ? 'pending'
                    : (($subWeight > 0 && $subEarned >= $subWeight - 0.01) ? 'full' : ($subEarned > 0.001 ? 'partial' : 'zero'));
                $answerStateClass = $subAutoCorrect === true ? ' is-correct' : ($subAutoCorrect === false ? ' is-wrong' : '');
            @endphp
            <div class="sn-tg-sub-card">
                <div class="sn-tg-sub-head">
                    <span class="sn-tg-sub-badge {{ $isSubFill ? 'is-orange' : 'is-blue' }}">{{ $subCode }}</span>
                    <strong>{{ $subTypeLabel }}</strong>
                    @if ($subAutoCorrect !== null)
                        <span class="sn-tg-sub-verdict {{ $subAutoCorrect ? 'is-ok' : 'is-no' }}">
                            {{ $subAutoCorrect ? 'Đúng' : 'Sai' }}
                        </span>
                    @endif
                    @if ($isPassFailOnly)
                        @if ($subEarned !== null)
                            <div class="sn-tg-sub-score">
                                <span class="sn-tg-score-chip {{ ($subWeight > 0 && $subEarned >= $subWeight - 0.01) ? 'is-full' : 'is-zero' }}">
                                    {{ ($subWeight > 0 && $subEarned >= $subWeight - 0.01) ? 'Đúng' : 'Sai' }}
                                </span>
                            </div>
                        @endif
                    @elseif ($subWeight > 0)
                        <div class="sn-tg-sub-score">
                            @if ($canGradeComp && $isAssessment)
                                <input
                                    type="text"
                                    class="sn-tg-score-input sn-tg-score-input--sm is-{{ $subStateTone }}"
                                    name="item_grades[{{ $subIdx }}][points]"
                                    value="{{ $subEarned !== null ? $scoring->formatPoints((float) $subEarned) : '' }}"
                                    max="{{ $scoring->formatPoints($subWeight) }}"
                                    placeholder="—"
                                    inputmode="decimal"
                                    data-sub-points
                                >
                                <span>/ {{ $gradingService->formatScoreVi($subWeight) }} điểm</span>
                            @else
                                <span class="sn-tg-score-chip is-{{ $subStateTone }}">
                                    {{ $subEarned !== null ? $gradingService->formatScoreVi((float) $subEarned) : '—' }}
                                </span>
                                <span>/ {{ $gradingService->formatScoreVi($subWeight) }} điểm</span>
                            @endif
                        </div>
                    @endif
                </div>

                @if ($subPrompt !== '')
                    <div class="sn-tg-sub-prompt course-rich-content">{!! \App\Support\HtmlContent::render($subPrompt) !!}</div>
                @endif

                @if ($subMode === 'true_false' && $subTfItems !== [])
                    {{-- O / X boxes (#909:123591) --}}
                    <div class="sn-tg-tf-list">
                        @foreach ($subTfItems as $tfIdx => $tfRow)
                            @php
                                $tfStatement = trim((string) ($tfRow['statement'] ?? $tfRow['text'] ?? $tfRow['question'] ?? ''));
                                $tfExpected = ! empty($tfRow['answer']);
                                $tfRawStu = strtolower(trim((string) ($subTfAnswers[$tfIdx] ?? '')));
                                $tfStuBool = $tfRawStu === 'true' ? true : ($tfRawStu === 'false' ? false : null);
                                $oClass = '';
                                $xClass = '';
                                if ($tfStuBool === true) {
                                    $oClass = $tfExpected ? 'is-correct' : 'is-wrong';
                                    if (! $tfExpected) {
                                        $xClass = 'is-answer-hint';
                                    }
                                } elseif ($tfStuBool === false) {
                                    $xClass = ! $tfExpected ? 'is-correct' : 'is-wrong';
                                    if ($tfExpected) {
                                        $oClass = 'is-answer-hint';
                                    }
                                } else {
                                    if ($tfExpected) {
                                        $oClass = 'is-answer-hint';
                                    } else {
                                        $xClass = 'is-answer-hint';
                                    }
                                }
                            @endphp
                            <div class="sn-tg-tf-row">
                                <span class="sn-tg-tf-stmt">{{ $tfStatement !== '' ? $tfStatement : 'Ý '.((int) $tfIdx + 1) }}</span>
                                <div class="sn-tg-tf-boxes" aria-label="Lựa chọn Đúng/Sai">
                                    <span class="sn-tg-ox-box {{ $oClass }}">O</span>
                                    <span class="sn-tg-ox-box {{ $xClass }}">X</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="sn-tg-sub-compare{{ $subExpectedText !== '' ? ' has-model' : '' }}">
                        <div class="sn-tg-sub-answer{{ $answerStateClass }}">
                            <span class="sn-tg-sub-answer-label">Bài làm học sinh</span>
                            <div class="sn-tg-sub-answer-val">
                                @if ($subVal !== '')
                                    {!! \App\Support\HtmlContent::render($subVal) !!}
                                @else
                                    <span class="sn-tg-muted">Học sinh chưa trả lời câu này</span>
                                @endif
                            </div>
                        </div>

                        @if ($subExpectedText !== '')
                            <div class="sn-tg-sub-model">
                                <span class="sn-tg-sub-answer-label">Đáp án mẫu</span>
                                <div class="sn-tg-sub-answer-val">{!! \App\Support\HtmlContent::render($subExpectedText) !!}</div>
                            </div>
                        @endif
                    </div>
                @endif

                @if (in_array($subMode, ['choice', 'multi_select'], true) && $subOpts !== [])
                    <div class="sn-tg-sub-opts">
                        @foreach ($subOpts as $oIdx => $oText)
                            @php
                                $oTextTrim = trim((string) $oText);
                                if ($oTextTrim === '') continue;
                                $oKey = chr(97 + (int) $oIdx);
                                $oIsChosen = in_array($oKey, $chosenKeys, true);
                                $oIsExpected = in_array($oKey, $expectedKeys, true);
                                $oState = $oIsExpected ? ' is-ok' : ($oIsChosen ? ' is-bad' : '');
                            @endphp
                            <div class="sn-tg-sub-opt{{ $oState }}">
                                <b>{{ strtoupper($oKey) }}.</b>
                                <span>{{ $oTextTrim }}</span>
                                @if ($oIsChosen && $oIsExpected)
                                    <em class="is-ok">Học sinh chọn · Đúng</em>
                                @elseif ($oIsChosen)
                                    <em class="is-bad">Học sinh chọn</em>
                                @elseif ($oIsExpected)
                                    <em class="is-ok">Đáp án đúng</em>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif

                @if ($canGradeComp && ! $isAssessment && $useCompositeReview && ! $useHeaderScoreInput && in_array((int) $subIdx, $reviewIndexes, true))
                    <div class="sn-tg-sub-grade-row">
                        <div class="sn-tg-verdict-group" role="radiogroup">
                            <label class="sn-tg-verdict-opt is-ok">
                                <input type="radio" name="item_grades[{{ $subIdx }}][is_correct]" value="1" @checked($hasSubVerdict && $subVerdictOk) required>
                                <span>Đúng</span>
                            </label>
                            <label class="sn-tg-verdict-opt is-no">
                                <input type="radio" name="item_grades[{{ $subIdx }}][is_correct]" value="0" @checked($hasSubVerdict && ! $subVerdictOk) required>
                                <span>Sai</span>
                            </label>
                        </div>
                        <input
                            type="text"
                            class="sn-tg-comment-input sn-tg-comment-input--sm"
                            name="item_grades[{{ $subIdx }}][comment]"
                            value="{{ is_array($savedSubRev) ? (string) ($savedSubRev['comment'] ?? '') : '' }}"
                            placeholder="Ghi chú câu {{ $subCode }}..."
                        >
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    @if ($canGradeComp)
        @if ($isAssessment && $subQuestions === [] && ! $useHeaderScoreInput)
            <div class="sn-tg-manual-controls">
                <label class="sn-tg-pts-field">
                    <span>Điểm câu này</span>
                    <input
                        type="text"
                        class="sn-tg-score-input"
                        name="points_earned"
                        value="{{ $earnedPoints !== null ? $scoring->formatPoints((float) $earnedPoints) : '' }}"
                        max="{{ $scoring->formatPoints($maxPoints) }}"
                        placeholder="0"
                        inputmode="decimal"
                        data-question-points-input
                    >
                    <em>/ {{ $gradingService->formatScoreVi($maxPoints) }} điểm</em>
                </label>
            </div>
        @elseif ($isAssessment && $subQuestions !== [])
            <input type="hidden" name="points_earned" value="{{ $earnedPoints !== null ? $scoring->formatPoints((float) $earnedPoints) : '0' }}" data-question-points-input>
        @elseif (! $isAssessment && ! $useCompositeReview && ! $useHeaderScoreInput)
            <div class="sn-tg-manual-controls">
                <span class="sn-tg-control-label">Kết quả chấm:</span>
                <div class="sn-tg-verdict-group" role="radiogroup">
                    <label class="sn-tg-verdict-opt is-ok">
                        <input type="radio" name="is_correct" value="1" @checked($isGraded && ! empty($answerRow['is_correct'])) required>
                        <span>{{ $isPassFailOnly ? 'Đúng' : 'Đúng ('.$gradingService->formatScoreVi($maxPoints).' đ)' }}</span>
                    </label>
                    <label class="sn-tg-verdict-opt is-no">
                        <input type="radio" name="is_correct" value="0" @checked($isGraded && empty($answerRow['is_correct'])) required>
                        <span>{{ $isPassFailOnly ? 'Sai' : 'Sai (0 đ)' }}</span>
                    </label>
                </div>
            </div>
        @endif

        <div class="sn-tg-comment-box">
            <textarea
                class="sn-tg-comment-input sn-tg-comment-input--compact"
                name="teacher_comment"
                rows="1"
                data-autogrow-comment
                placeholder="Nhận xét cho học sinh…"
            >{{ $plainComment }}</textarea>
        </div>

        <div class="sn-tg-inline-form-foot">
            <span class="sn-tg-autosave-hint" data-form-status></span>
            <button type="submit" class="sn-tg-mini-save-btn">Lưu câu này</button>
        </div>
        </form>
    @elseif ($plainComment !== '')
        <div class="sn-tg-comment-readonly">{{ $plainComment }}</div>
    @endif

@elseif ($qType === 'fill')
    @php
        $canGradeFill = $interactive && ($isAssessment || (int) ($entry['answer_id'] ?? 0) > 0);
        $essayTranslate = $parser->decodeEssayTranslateData($question);
        $etSentences = is_array($essayTranslate['sentences'] ?? null) ? $essayTranslate['sentences'] : [];
        $etGrammarNote = trim((string) ($essayTranslate['grammar_note'] ?? ''));
        $etStudentRows = is_array($decodedJson)
            ? ($decodedJson['translations'] ?? $decodedJson['sentences'] ?? $decodedJson['answers'] ?? null)
            : null;
        $hasMultiTranslate = $etSentences !== [];
    @endphp
    @if ($hasPrompt)
        <div class="sn-tg-section-label">Đề bài</div>
        <div class="sn-tg-prompt course-rich-content">{!! \App\Support\HtmlContent::render($questionHtml) !!}</div>
    @endif

    @if ($hasMultiTranslate)
        {{-- 11: Tự luận · Dịch nhiều câu (#909:123491) --}}
        @if ($etGrammarNote !== '')
            <div class="sn-tg-et-note">{{ $etGrammarNote }}</div>
        @endif
        <div class="sn-tg-et-list">
            @foreach ($etSentences as $etIdx => $etRow)
                @php
                    $etPrompt = trim((string) ($etRow['prompt'] ?? ''));
                    $etRef = trim((string) ($etRow['reference'] ?? ''));
                    $etStu = is_array($etStudentRows)
                        ? trim((string) ($etStudentRows[$etIdx] ?? ($etStudentRows[(string) $etIdx] ?? '')))
                        : '';
                @endphp
                <div class="sn-tg-et-item">
                    <div class="sn-tg-et-prompt">
                        <span class="sn-tg-et-num">{{ $etIdx + 1 }}.</span>
                        <span>{{ $etPrompt !== '' ? $etPrompt : 'Câu '.($etIdx + 1) }}</span>
                    </div>
                    <div class="sn-tg-et-answer">
                        @if ($etStu !== '')
                            {{ $etStu }}
                        @elseif (! is_array($etStudentRows) && $etIdx === 0 && trim($selected) !== '')
                            {!! \App\Support\HtmlContent::render($selected) !!}
                        @else
                            <span class="sn-tg-muted">Học sinh chưa dịch câu này</span>
                        @endif
                    </div>
                    @if ($etRef !== '')
                        <div class="sn-tg-et-ref">Gợi ý đáp án: <span>{{ $etRef }}</span></div>
                    @endif
                </div>
            @endforeach
        </div>
    @else
        <div class="sn-tg-answer-box">
            <div class="course-rich-content js-essay-answer-images">
                @if (trim($selected) !== '')
                    {!! \App\Support\HtmlContent::render($selected) !!}
                @else
                    <span class="sn-tg-muted">Học sinh chưa trả lời câu này</span>
                @endif
            </div>
        </div>
    @endif

    @if ($canGradeFill)
        <form
            id="sn-tg-qform-{{ $qId }}"
            method="post"
            action="{{ $saveUrl }}"
            class="sn-tg-grade-form"
            data-unified-grade-form
            data-question-id="{{ $qId }}"
            data-max-points="{{ $scoring->formatPoints($maxPoints) }}"
            data-grade-kind="{{ $isAssessment ? 'points' : 'essay' }}"
        >
            @csrf
            <input type="hidden" name="course_id" value="{{ $courseId }}">
            @if ($isAssessment)
                <input type="hidden" name="assessment_id" value="{{ $assessmentId }}">
                <input type="hidden" name="user_id" value="{{ $studentId }}">
                <input type="hidden" name="question_id" value="{{ $qId }}">
                <input type="hidden" name="muc" value="{{ $activeTab }}">

                @if (! $useHeaderScoreInput)
                    <div class="sn-tg-manual-controls">
                        <label class="sn-tg-pts-field">
                            <span>Điểm câu này</span>
                            <input
                                type="text"
                                class="sn-tg-score-input"
                                name="points_earned"
                                value="{{ $earnedPoints !== null ? $scoring->formatPoints((float) $earnedPoints) : '' }}"
                                max="{{ $scoring->formatPoints($maxPoints) }}"
                                placeholder="Nhập điểm"
                                inputmode="decimal"
                                data-question-points-input
                            >
                            <em>/ {{ $gradingService->formatScoreVi($maxPoints) }} điểm</em>
                        </label>
                    </div>
                @endif
            @else
                <input type="hidden" name="muc" value="{{ $activeTab }}">
                <input type="hidden" name="submission_key" value="{{ $submissionKey }}">
                <input type="hidden" name="answer_key" value="{{ $answerKey }}">
                <input type="hidden" name="bai" value="{{ $answerKey }}">

                <div class="sn-tg-manual-controls">
                    <span class="sn-tg-control-label">Kết quả chấm:</span>
                    <div class="sn-tg-verdict-group" role="radiogroup">
                        <label class="sn-tg-verdict-opt is-ok">
                            <input type="radio" name="is_correct" value="1" @checked($isGraded && ! empty($answerRow['is_correct'])) required>
                            <span>{{ $isPassFailOnly ? 'Đúng' : 'Đúng ('.$gradingService->formatScoreVi($maxPoints).' đ)' }}</span>
                        </label>
                        <label class="sn-tg-verdict-opt is-no">
                            <input type="radio" name="is_correct" value="0" @checked($isGraded && empty($answerRow['is_correct'])) required>
                            <span>{{ $isPassFailOnly ? 'Sai' : 'Sai (0 đ)' }}</span>
                        </label>
                    </div>
                </div>
            @endif

            <div class="sn-tg-comment-box">
                <textarea
                    class="sn-tg-comment-input sn-tg-comment-input--compact"
                    name="teacher_comment"
                    rows="1"
                    data-autogrow-comment
                    placeholder="Nhận xét cho học sinh…"
                >{{ $plainComment }}</textarea>
            </div>

            <div class="sn-tg-inline-form-foot">
                <span class="sn-tg-autosave-hint" data-form-status></span>
                <button type="submit" class="sn-tg-mini-save-btn">Lưu câu này</button>
            </div>
        </form>
    @elseif ($plainComment !== '')
        <div class="sn-tg-comment-readonly">{{ $plainComment }}</div>
    @endif

@else
    {{-- Các dạng tương tác tự động dự phòng --}}
    @php
        $gameDone = is_array($decodedJson) && (($decodedJson['status'] ?? '') === 'completed' || ! empty($decodedJson));
        $isRight = ! empty($answerRow['is_correct']);
    @endphp
    <div class="sn-tg-answer-box">
        @if ($hasPrompt)
            <div class="sn-tg-prompt course-rich-content">{!! \App\Support\HtmlContent::render($questionHtml) !!}</div>
        @endif
        <p class="sn-tg-hint-text {{ $isRight ? 'is-ok' : 'is-no' }}">
            @if ($gameDone)
                Học sinh đã hoàn thành — {{ $isRight ? 'Đúng' : 'Chưa đúng' }}
            @else
                Học sinh chưa hoàn thành câu này
            @endif
        </p>
    </div>
@endif

@if (! in_array($qType, ['word_translate', 'phat_am', 'listening', 'fill'], true))
    @php
        $canGradeAuto = $interactive && ($isAssessment || (int) ($entry['answer_id'] ?? 0) > 0);
    @endphp
    @if ($canGradeAuto)
        <form
            id="sn-tg-qform-{{ $qId }}"
            method="post"
            action="{{ $saveUrl }}"
            class="sn-tg-grade-form sn-tg-grade-form--auto"
            data-unified-grade-form
            data-question-id="{{ $qId }}"
            data-max-points="{{ $scoring->formatPoints($maxPoints) }}"
            data-grade-kind="{{ $isPassFailOnly ? 'essay' : 'points' }}"
        >
            @csrf
            <input type="hidden" name="course_id" value="{{ $courseId }}">
            @if ($isAssessment)
                <input type="hidden" name="assessment_id" value="{{ $assessmentId }}">
                <input type="hidden" name="user_id" value="{{ $studentId }}">
                <input type="hidden" name="question_id" value="{{ $qId }}">
                <input type="hidden" name="muc" value="{{ $activeTab }}">
            @else
                <input type="hidden" name="muc" value="{{ $activeTab }}">
                <input type="hidden" name="submission_key" value="{{ $submissionKey }}">
                <input type="hidden" name="answer_key" value="{{ $answerKey }}">
                <input type="hidden" name="bai" value="{{ $answerKey }}">
                @if (! $isPassFailOnly)
                    <input type="hidden" name="grade_mode" value="points">
                @endif
            @endif

            @if ($isPassFailOnly)
                <div class="sn-tg-manual-controls">
                    <span class="sn-tg-control-label">Chỉnh kết quả:</span>
                    <div class="sn-tg-verdict-group" role="radiogroup">
                        <label class="sn-tg-verdict-opt is-ok">
                            <input type="radio" name="is_correct" value="1" @checked(! empty($entry['is_correct'])) required>
                            <span>Đúng</span>
                        </label>
                        <label class="sn-tg-verdict-opt is-no">
                            <input type="radio" name="is_correct" value="0" @checked(empty($entry['is_correct'])) required>
                            <span>Sai</span>
                        </label>
                    </div>
                </div>
            @elseif (! $useHeaderScoreInput)
                <div class="sn-tg-manual-controls">
                    <label class="sn-tg-pts-field">
                        <span>Điểm câu này</span>
                        <input
                            type="text"
                            class="sn-tg-score-input"
                            name="points_earned"
                            value="{{ $earnedPoints !== null ? $scoring->formatPoints((float) $earnedPoints) : '0' }}"
                            max="{{ $scoring->formatPoints($maxPoints) }}"
                            placeholder="0"
                            inputmode="decimal"
                            data-question-points-input
                        >
                        <em>/ {{ $gradingService->formatScoreVi($maxPoints) }} điểm</em>
                    </label>
                </div>
            @endif

            <div class="sn-tg-comment-box">
                <textarea
                    class="sn-tg-comment-input sn-tg-comment-input--compact"
                    name="teacher_comment"
                    rows="1"
                    data-autogrow-comment
                    placeholder="Nhận xét cho học sinh (nếu có)…"
                >{{ $plainComment }}</textarea>
            </div>

            <div class="sn-tg-inline-form-foot">
                <span class="sn-tg-autosave-hint" data-form-status></span>
                <button type="submit" class="sn-tg-mini-save-btn">Lưu điểm</button>
            </div>
        </form>
    @elseif ($plainComment !== '')
        <div class="sn-tg-comment-readonly">{{ $plainComment }}</div>
    @endif
@endif
