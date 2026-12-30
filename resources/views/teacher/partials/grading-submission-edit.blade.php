@php
    $scoring = app(\App\Services\AssessmentSubmissionService::class);
    $detail = is_array($detail ?? null) ? $detail : [];
    $activeTab = (string) ($activeTab ?? \App\Services\TeacherGradingService::TAB_ALL);
    $student = is_array($detail['student'] ?? null) ? $detail['student'] : [];
    $contextPills = is_array($detail['context_pills'] ?? null) ? $detail['context_pills'] : [];
    $manualQuestions = is_array($detail['manual_questions'] ?? null) ? $detail['manual_questions'] : [];
    $autoQuestions = is_array($detail['auto_questions'] ?? null) ? $detail['auto_questions'] : [];
    $focusQid = (int) ($detail['focus_question_id'] ?? 0);

    $manualCount = count($manualQuestions);
    $autoCount = count($autoQuestions);
    $autoEarnedDisplay = (string) ($detail['auto_earned_display'] ?? '0');
    $autoPossibleDisplay = (string) ($detail['auto_possible_display'] ?? '0');
    $pendingManual = (int) ($detail['pending_manual_count'] ?? 0);
    $pendingLabels = is_array($detail['pending_manual_labels'] ?? null) ? $detail['pending_manual_labels'] : [];
    $source = (string) ($detail['source'] ?? 'session');
    $isAssessment = $source === 'assessment';
    $isPassFailOnly = ! empty($detail['is_pass_fail_only']) || $source === 'session';
    $correctCount = (int) ($detail['correct_count'] ?? 0);
    $totalQuestionsCount = (int) ($detail['total_count'] ?? ($manualCount + $autoCount));
    $isDraft = ! empty($detail['is_draft']);
    $allowRetake = ! empty($detail['allow_retake']);
    $defaultMode = (string) ($detail['default_mode'] ?? ($manualCount === 0 && $autoCount > 0 ? 'auto' : 'manual'));
    if (! in_array($defaultMode, ['manual', 'auto'], true)) {
        $defaultMode = 'manual';
    }

    // Xác định câu chấm tay đang mở mặc định
    $defaultManualIdx = 0;
    foreach ($manualQuestions as $i => $mq) {
        if ($focusQid > 0 && (int) ($mq['question_id'] ?? 0) === $focusQid) {
            $defaultManualIdx = $i;
            break;
        }
        if ($focusQid <= 0 && empty($mq['is_graded'])) {
            $defaultManualIdx = $i;
            break;
        }
    }

    $defaultAutoIdx = 0;
    foreach ($autoQuestions as $i => $aqItem) {
        if ($focusQid > 0 && (int) ($aqItem['question_id'] ?? 0) === $focusQid) {
            $defaultAutoIdx = $i;
            $defaultMode = 'auto';
            break;
        }
    }
@endphp

<div
    class="sn-tg-edit-shell"
    id="snTgGradingWorkspace"
    data-default-mode="{{ $defaultMode }}"
    data-source="{{ $source }}"
    data-pass-fail="{{ $isPassFailOnly ? '1' : '0' }}"
    data-view-url="{{ (string) ($detail['view_url'] ?? '') }}"
    data-pending-manual="{{ $pendingManual }}"
>
    {{-- Thanh ngữ cảnh trên cùng (#636:58543 / #909:123422) --}}
    <div class="sn-tg-ctx-bar">
        <a class="sn-tg-back-circle" href="{{ (string) ($detail['back_url'] ?? route('teacher.grading')) }}" aria-label="Quay lại danh sách bài nộp" title="Quay lại danh sách bài nộp">
            <svg width="20" height="20" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                <path d="M12.5 15L7.5 10L12.5 5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </a>
        @if ($contextPills !== [])
            <span class="sn-tg-ctx-label">Giữ nguyên:</span>
            <div class="sn-tg-ctx-pills">
                @foreach ($contextPills as $pill)
                    <span class="sn-tg-ctx-pill">{{ $pill }}</span>
                @endforeach
            </div>
        @else
            <span class="sn-tg-view-top-title">Danh sách bài nộp</span>
        @endif
    </div>

    {{-- Thẻ thông tin học sinh (#909:122567) --}}
    <div class="sn-tg-student-card">
        <div class="sn-tg-student-left">
            <span class="sn-tg-avatar sn-tg-avatar--lg sn-tg-avatar--{{ (string) ($student['avatar_tone'] ?? 'blue') }}">
                @if (! empty($student['avatar']))
                    <img src="{{ $student['avatar'] }}" alt="{{ $student['name'] ?? 'Học viên' }}">
                @else
                    <span>{{ $student['initials'] ?? 'HV' }}</span>
                @endif
            </span>
            <div class="sn-tg-student-copy">
                <h2 class="sn-tg-student-name">{{ $student['name'] ?? 'Học viên' }}</h2>
                @if (! empty($student['code']))
                    <span class="sn-tg-student-code">{{ $student['code'] }}</span>
                @endif
            </div>
        </div>

        <div class="sn-tg-student-right">
            @if ($isAssessment && ! $isDraft)
                @if ($allowRetake && ! empty($detail['retake_revoke_url']))
                    <form method="post" action="{{ $detail['retake_revoke_url'] }}">
                        @csrf
                        <input type="hidden" name="course_id" value="{{ (int) ($detail['course_id'] ?? 0) }}">
                        <input type="hidden" name="assessment_id" value="{{ (int) ($detail['assessment_id'] ?? 0) }}">
                        <input type="hidden" name="user_id" value="{{ (int) ($student['id'] ?? 0) }}">
                        <input type="hidden" name="muc" value="{{ $activeTab }}">
                        <button type="submit" class="sn-tg-retake-btn">Hủy làm lại</button>
                    </form>
                @elseif (! empty($detail['retake_grant_url']))
                    <form method="post" action="{{ $detail['retake_grant_url'] }}">
                        @csrf
                        <input type="hidden" name="course_id" value="{{ (int) ($detail['course_id'] ?? 0) }}">
                        <input type="hidden" name="assessment_id" value="{{ (int) ($detail['assessment_id'] ?? 0) }}">
                        <input type="hidden" name="user_id" value="{{ (int) ($student['id'] ?? 0) }}">
                        <input type="hidden" name="muc" value="{{ $activeTab }}">
                        <button type="submit" class="sn-tg-retake-btn">Cho làm lại</button>
                    </form>
                @endif
            @endif
            <span class="sn-tg-type-pill">{{ $detail['content_type_label'] ?? '' }}</span>
        </div>
    </div>

    <div class="sn-tg-mode-row">
        <div class="sn-tg-tabs" role="tablist" aria-label="Loại chấm điểm">
            <button type="button" class="sn-tg-tab{{ $defaultMode === 'manual' ? ' is-active' : '' }}" data-grade-tab="manual" role="tab" aria-selected="{{ $defaultMode === 'manual' ? 'true' : 'false' }}">Chấm tay ({{ $manualCount }})</button>
            <button type="button" class="sn-tg-tab{{ $defaultMode === 'auto' ? ' is-active' : '' }}" data-grade-tab="auto" role="tab" aria-selected="{{ $defaultMode === 'auto' ? 'true' : 'false' }}">Tự động ({{ $autoCount }})</button>
        </div>
    </div>

    <div class="sn-tg-mode-pane" data-grade-pane="auto" @if ($defaultMode !== 'auto') hidden @endif>
        @if ($autoCount === 0)
            <div class="sn-tg-empty">
                <strong class="sn-tg-empty-title">Không có câu tự động chấm</strong>
            </div>
        @else
            <div class="sn-tg-qnav-card">
                <span class="sn-tg-qnav-label">Câu hỏi</span>
                <div class="sn-tg-qnav-list" role="tablist">
                    @foreach ($autoQuestions as $aIdx => $aq)
                        <button type="button" class="sn-tg-qnum{{ $aIdx === $defaultAutoIdx ? ' is-active' : ' is-graded' }}"
                            data-qnav-btn="auto" data-qnav-index="{{ $aIdx }}" data-qnav-qid="{{ (int) ($aq['question_id'] ?? 0) }}" role="tab"
                            aria-selected="{{ $aIdx === $defaultAutoIdx ? 'true' : 'false' }}">{{ $aq['label'] ?? $aq['index'] }}</button>
                    @endforeach
                </div>
            </div>
            @foreach ($autoQuestions as $aIdx => $aq)
                @php
                    $aqQid = (int) ($aq['question_id'] ?? 0);
                    $aqLabel = (string) ($aq['label'] ?? ($aq['index'] ?? ($aIdx + 1)));
                    $aqGradeMode = (string) ($aq['grade_mode'] ?? 'points');
                    $aqMaxPoints = (float) ($aq['max_points'] ?? 0);
                    $aqEarned = $aq['earned_points'] ?? null;
                    $aqScoreState = (string) ($aq['score_state'] ?? 'full');
                    $aqCanEdit = $isAssessment || (int) ($aq['answer_id'] ?? 0) > 0;
                    $aqIsCompositeScore = $isAssessment && ! $isPassFailOnly && $aqGradeMode === 'composite_items';
                    $aqUseHeaderInput = ! $isPassFailOnly && ! $aqIsCompositeScore && $aqCanEdit;
                @endphp
                <article
                    class="sn-tg-qcard"
                    data-qcard="auto"
                    data-qcard-index="{{ $aIdx }}"
                    data-qcard-qid="{{ $aqQid }}"
                    data-qcard-label="{{ $aqLabel }}"
                    data-qcard-graded="1"
                    @if ($aIdx !== $defaultAutoIdx) hidden @endif
                >
                    <header class="sn-tg-qcard-head">
                        <span class="sn-tg-qbadge">Câu {{ $aqLabel }}</span>
                        <strong class="sn-tg-qtype">{{ $aq['question_type_label'] ?? 'Trắc nghiệm' }}</strong>
                        <span class="sn-tg-qhead-spacer"></span>
                        <div class="sn-tg-qscore-wrap">
                            @if ($isPassFailOnly)
                                <span class="sn-tg-qscore-box is-{{ $aq['verdict_state'] ?? $aqScoreState }}" data-qscore-box="{{ $aqQid }}">{{ $aq['verdict_label'] ?? ($aqScoreState === 'full' ? 'Đúng' : 'Sai') }}</span>
                            @elseif ($aqUseHeaderInput)
                                <input
                                    type="text"
                                    class="sn-tg-qscore-input is-{{ $aqScoreState }}"
                                    name="points_earned"
                                    form="sn-tg-qform-{{ $aqQid }}"
                                    value="{{ $aqEarned !== null ? $scoring->formatPoints((float) $aqEarned) : '0' }}"
                                    max="{{ $scoring->formatPoints($aqMaxPoints) }}"
                                    placeholder="0"
                                    inputmode="decimal"
                                    aria-label="Điểm câu {{ $aqLabel }}"
                                    data-question-points-input
                                    data-qscore-box="{{ $aqQid }}"
                                >
                                <span class="sn-tg-qscore-max">/ {{ $aq['max_points_display'] ?? '0' }} điểm</span>
                            @else
                                @if ($aqIsCompositeScore)
                                    <span class="sn-tg-qscore-prefix">Tổng câu:</span>
                                @endif
                                <span class="sn-tg-qscore-box is-{{ $aqScoreState }}" data-qscore-box="{{ $aqQid }}">{{ $aq['earned_points_display'] ?? '0' }}</span>
                                <span class="sn-tg-qscore-max">/ {{ $aq['max_points_display'] ?? '0' }} điểm</span>
                            @endif
                        </div>
                    </header>
                    @include('teacher.partials.grading-question-body', [
                        'entry' => $aq,
                        'detail' => $detail,
                        'interactive' => $aqCanEdit,
                        'activeTab' => $activeTab,
                        'useHeaderScoreInput' => $aqUseHeaderInput,
                    ])
                </article>
            @endforeach
        @endif
    </div>

    {{-- Khối câu hỏi giáo viên chấm tay (#909:123422) --}}
    <div class="sn-tg-mode-pane" data-grade-pane="manual" @if ($defaultMode !== 'manual') hidden @endif>
        @if ($manualCount === 0)
            <div class="sn-tg-empty">
                <strong class="sn-tg-empty-title">Bài này không có câu giáo viên cần chấm</strong>
                <p class="sn-tg-empty-desc">Toàn bộ câu hỏi thuộc nhóm hệ thống tự động chấm và đã được chấm điểm ngay khi học sinh nộp bài.</p>
            </div>
        @else
            <div class="sn-tg-qnav-card">
                <span class="sn-tg-qnav-label">Câu hỏi</span>
                <div class="sn-tg-qnav-list" role="tablist">
                    @foreach ($manualQuestions as $mIdx => $mq)
                        <button
                            type="button"
                            class="sn-tg-qnum{{ $mIdx === $defaultManualIdx ? ' is-active' : (! empty($mq['is_graded']) ? ' is-graded' : '') }}"
                            data-qnav-btn="manual"
                            data-qnav-index="{{ $mIdx }}"
                            data-qnav-qid="{{ (int) ($mq['question_id'] ?? 0) }}"
                            role="tab"
                            aria-selected="{{ $mIdx === $defaultManualIdx ? 'true' : 'false' }}"
                        >{{ $mq['label'] ?? ($mIdx + 1) }}</button>
                    @endforeach
                </div>
            </div>

            @foreach ($manualQuestions as $mIdx => $mq)
                @php
                    $mqQid = (int) ($mq['question_id'] ?? 0);
                    $mqLabel = (string) ($mq['label'] ?? ($mIdx + 1));
                    $mqGradeMode = (string) ($mq['grade_mode'] ?? 'essay');
                    $mqMaxPoints = (float) ($mq['max_points'] ?? 0);
                    $mqEarned = $mq['earned_points'] ?? null;
                    $mqScoreState = (string) ($mq['score_state'] ?? 'pending');
                    $mqUseHeaderInput = $isAssessment && ! $isPassFailOnly && ! in_array($mqGradeMode, ['composite_items', 'word_translate'], true);
                    $mqIsCompositeScore = $isAssessment && ! $isPassFailOnly && $mqGradeMode === 'composite_items';
                @endphp
                <article
                    class="sn-tg-qcard"
                    data-qcard="manual"
                    data-qcard-index="{{ $mIdx }}"
                    data-qcard-qid="{{ $mqQid }}"
                    data-qcard-label="{{ $mqLabel }}"
                    data-qcard-graded="{{ ! empty($mq['is_graded']) ? '1' : '0' }}"
                    @if ($mIdx !== $defaultManualIdx) hidden @endif
                >
                    <header class="sn-tg-qcard-head">
                        <span class="sn-tg-qbadge">Câu {{ $mqLabel }}</span>
                        <strong class="sn-tg-qtype">{{ $mq['question_type_label'] ?? 'Tự luận' }}</strong>
                        <span class="sn-tg-qhead-spacer"></span>
                        <div class="sn-tg-qscore-wrap">
                            @if ($isPassFailOnly)
                                <span
                                    class="sn-tg-qscore-box is-{{ (string) ($mq['verdict_state'] ?? ($mq['score_state'] ?? 'pending')) }}"
                                    data-qscore-box="{{ $mqQid }}"
                                >{{ $mq['verdict_label'] ?? 'Chờ chấm' }}</span>
                            @elseif ($mqUseHeaderInput)
                                <input
                                    type="text"
                                    class="sn-tg-qscore-input is-{{ $mqScoreState }}"
                                    name="points_earned"
                                    form="sn-tg-qform-{{ $mqQid }}"
                                    value="{{ $mqEarned !== null ? $scoring->formatPoints((float) $mqEarned) : '' }}"
                                    max="{{ $scoring->formatPoints($mqMaxPoints) }}"
                                    placeholder="—"
                                    inputmode="decimal"
                                    aria-label="Điểm câu {{ $mqLabel }}"
                                    data-question-points-input
                                    data-qscore-box="{{ $mqQid }}"
                                >
                                <span class="sn-tg-qscore-max">/ {{ $mq['max_points_display'] ?? '0' }} điểm</span>
                            @else
                                @if ($mqIsCompositeScore)
                                    <span class="sn-tg-qscore-prefix">Tổng câu:</span>
                                @endif
                                <span
                                    class="sn-tg-qscore-box is-{{ $mqScoreState }}"
                                    data-qscore-box="{{ $mqQid }}"
                                >{{ $mq['earned_points_display'] ?? '—' }}</span>
                                <span class="sn-tg-qscore-max">/ {{ $mq['max_points_display'] ?? '0' }} điểm</span>
                            @endif
                        </div>
                    </header>

                    @include('teacher.partials.grading-question-body', [
                        'entry' => $mq,
                        'detail' => $detail,
                        'interactive' => true,
                        'activeTab' => $activeTab,
                        'useHeaderScoreInput' => $mqUseHeaderInput,
                    ])
                </article>
            @endforeach
        @endif
    </div>

    {{-- Thẻ Tổng kết & nhận xét chung (#909:122613 / #909:123480) --}}
    <section class="sn-tg-summary-card" aria-label="{{ $isPassFailOnly ? 'Kết quả và thao tác chấm' : 'Tổng điểm và thao tác chấm' }}">
        <div class="sn-tg-total-block">
            @if ($isPassFailOnly)
                <span class="sn-tg-total-kicker">Kết quả</span>
                <strong class="sn-tg-total-value">
                    <span data-total-correct>{{ $correctCount }}</span>
                    / <span data-total-questions>{{ $totalQuestionsCount }}</span> câu đúng
                </strong>
                <p class="sn-tg-total-hint{{ $pendingManual === 0 ? ' is-ready' : '' }}" data-pending-hint>
                    @if ($pendingManual > 0)
                        Còn {{ $pendingManual }} câu chấm tay ({{ implode(', ', array_slice($pendingLabels, 0, 6)) }}{{ count($pendingLabels) > 6 ? '…' : '' }}) chưa chấm Đúng/Sai
                    @else
                        Tất cả câu hỏi đã chấm xong · Sẵn sàng gửi kết quả
                    @endif
                </p>
            @else
                <span class="sn-tg-total-kicker">Tổng điểm</span>
                <strong class="sn-tg-total-value">
                    <span data-total-earned>{{ $detail['total_earned_display'] ?? '0' }}</span>
                    / <span data-total-possible>{{ $detail['total_possible_display'] ?? '100' }}</span>
                </strong>
                <p class="sn-tg-total-hint{{ $pendingManual === 0 ? ' is-ready' : '' }}" data-pending-hint>
                    @if ($pendingManual > 0)
                        Còn {{ $pendingManual }} câu chấm tay ({{ implode(', ', array_slice($pendingLabels, 0, 6)) }}{{ count($pendingLabels) > 6 ? '…' : '' }}) chưa có điểm
                    @else
                        Tất cả câu hỏi đã có điểm · Sẵn sàng gửi kết quả
                    @endif
                </p>
            @endif
        </div>

        <div class="sn-tg-general-comment">
            <input
                type="text"
                class="sn-tg-comment-input"
                id="snTgGeneralComment"
                placeholder="Nhận xét chung"
                maxlength="5000"
                value="{{ $detail['general_comment'] ?? '' }}"
                autocomplete="off"
            >
        </div>

        <div class="sn-tg-action-foot">
            <span class="sn-tg-save-state" id="snTgGlobalSaveState">
                {{ $pendingManual > 0 ? ($isPassFailOnly ? 'Chưa chấm đủ câu chấm tay' : 'Chưa lưu đủ câu chấm tay') : ($isPassFailOnly ? 'Đã lưu kết quả' : 'Đã lưu điểm') }}
            </span>

            <div class="sn-tg-action-btns">
                <button type="button" class="sn-tg-btn-draft" id="snTgSaveDraftBtn">Lưu nháp</button>

                @if ($isAssessment && ! empty($detail['publish_url']) && ! $isDraft)
                    <form method="post" action="{{ $detail['publish_url'] }}" id="snTgPublishForm">
                        @csrf
                        <input type="hidden" name="course_id" value="{{ (int) ($detail['course_id'] ?? 0) }}">
                        <input type="hidden" name="assessment_id" value="{{ (int) ($detail['assessment_id'] ?? 0) }}">
                        <input type="hidden" name="user_id" value="{{ (int) ($student['id'] ?? 0) }}">
                        <input type="hidden" name="muc" value="{{ $activeTab }}">
                        <input type="hidden" name="general_comment" value="">
                        <span hidden data-comment-url="{{ route('teacher.assessments.comment') }}"></span>
                        <button
                            type="submit"
                            class="sn-tg-btn-submit{{ $pendingManual === 0 ? ' is-ready' : '' }}"
                            id="snTgSubmitResultBtn"
                            aria-disabled="{{ $pendingManual > 0 ? 'true' : 'false' }}"
                        >Gửi kết quả</button>
                    </form>
                @else
                    <button
                        type="button"
                        class="sn-tg-btn-submit{{ $pendingManual === 0 ? ' is-ready' : '' }}"
                        id="snTgSubmitResultBtn"
                        data-finish-url="{{ (string) ($detail['view_url'] ?? '') }}"
                        aria-disabled="{{ $pendingManual > 0 ? 'true' : 'false' }}"
                    >Gửi kết quả</button>
                @endif
            </div>
        </div>
    </section>

    {{-- Toast thông báo lưu nháp / lỗi chấm điểm (#636:58872 / #636:58881) --}}
    <div class="sn-tg-toast" id="snTgToast" role="status" aria-live="polite" hidden>
        <span class="sn-tg-toast-icon" id="snTgToastIcon" aria-hidden="true"></span>
        <span id="snTgToastMsg"></span>
    </div>

    {{-- Modal xác nhận gửi kết quả chấm điểm (#636:59667) --}}
    <div class="sn-tg-modal-root" id="snTgConfirmModal" hidden>
        <div class="sn-tg-modal-backdrop" id="snTgConfirmBackdrop"></div>
        <div class="sn-tg-modal-card" role="dialog" aria-modal="true" aria-labelledby="snTgConfirmTitle">
            <h3 class="sn-tg-modal-title" id="snTgConfirmTitle">{{ $isPassFailOnly ? 'Gửi kết quả bài tập?' : 'Gửi kết quả chấm điểm?' }}</h3>
            <p class="sn-tg-modal-desc" id="snTgConfirmDesc">{{ $isPassFailOnly ? 'Kết quả Đúng/Sai và nhận xét sẽ được gửi đến học sinh. Học sinh có thể xem kết quả sau khi gửi.' : 'Điểm số và nhận xét sẽ được gửi đến học sinh. Học sinh có thể xem kết quả sau khi gửi.' }}</p>
            <div class="sn-tg-modal-actions">
                <button type="button" class="sn-tg-btn-draft" id="snTgConfirmCancel">Hủy</button>
                <button type="button" class="sn-tg-btn-submit is-ready" id="snTgConfirmOk">Xác nhận gửi</button>
            </div>
        </div>
    </div>
</div>
