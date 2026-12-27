@extends('layouts.app', ['active' => $activeNav ?? 'assessments'])

@php
    $isExamKind = (bool) ($isExamKind ?? (($assessment['assessment_kind'] ?? 'test') === 'exam'));
    $kindLabel = $isExamKind ? 'Bài thi' : 'Bài kiểm tra';
    $kindLabelLower = $isExamKind ? 'bài thi' : 'bài kiểm tra';
    $backListLabel = $isExamKind ? 'Quay lại danh sách bài thi' : 'Quay lại danh sách bài kiểm tra';
    $levelTitle = trim((string) ($levelTitle ?? ''));
    $phase = (string) ($assessment['phase'] ?? 'upcoming');
    $hasSchedule = ! empty($display['hasSchedule']);
    $isClosed = $phase === 'closed';
    $pendingReview = ! empty($pendingReview);
    $assessmentId = (int) ($assessment['id'] ?? 0);
    $canRetakeByLimit = ! empty($canRetakeByLimit ?? ($assessment['can_retake_by_limit'] ?? false));
    $attemptsUsed = (int) ($attemptsUsed ?? ($assessment['attempts_used'] ?? 0));
    $canTakeQuiz = ! empty($assessment['is_takeable']) && (empty($hasSubmitted) || ! empty($allowRetake) || $canRetakeByLimit);
    $quizHasTimeLimit = ! empty($assessment['has_time_limit']);
    $quizDurationMinutes = (int) ($assessment['duration_minutes'] ?? 0);
    $quizAttemptStarted = ! empty($assessment['quiz_started']);
    $quizIsExpired = ! empty($assessment['is_expired']);
    $showQuizStart = $canTakeQuiz && ! $quizAttemptStarted;
    $canShowQuizForm = $canTakeQuiz && $quizAttemptStarted && (! $quizHasTimeLimit || ! $quizIsExpired);
    $enableQuizTimer = $canShowQuizForm && $quizHasTimeLimit;
    $totalQuestions = count($questions ?? []);
    $maxAttempts = (int) ($assessment['max_attempts'] ?? 1);
    $prepNotesRaw = trim((string) ($assessment['preparation_notes'] ?? ''));
    $prepNoteLines = $prepNotesRaw !== ''
        ? array_values(array_filter(
            array_map(
                static fn ($line): string => trim(ltrim((string) $line, "•-* \t")),
                preg_split('/\r\n|\r|\n/', $prepNotesRaw) ?: []
            ),
            static fn (string $line): bool => $line !== ''
        ))
        : [];
    $importantNotesRaw = trim((string) ($assessment['important_notes'] ?? ''));
    $choiceQCount = 0;
    $essayQCount = 0;
    $submissionService = app(\App\Services\AssessmentSubmissionService::class);

    foreach ($questions ?? [] as $qItem) {
        $qType = (string) ($qItem['question_type'] ?? 'choice');
        if ($submissionService->needsManualGrading($qType)) {
            $essayQCount++;
        } else {
            $choiceQCount++;
        }
    }

    $questionSummary = [];
    if ($choiceQCount > 0) {
        $questionSummary[] = $choiceQCount.' tự động chấm';
    }
    if ($essayQCount > 0) {
        $questionSummary[] = $essayQCount.' giáo viên chấm';
    }

    $scorePct = ($submitted && $result !== null) ? (int) $result['score'] : 0;
    $pointsEarned = ($submitted && $result !== null) ? (float) ($result['points_earned'] ?? 0) : 0;
    $pointsPossible = ($submitted && $result !== null) ? (float) ($result['points_possible'] ?? 0) : 0;
    $title = trim((string) ($assessment['title'] ?? $kindLabel));
    $description = trim((string) ($assessment['description'] ?? ''));
    $courseTitle = trim((string) ($course->title ?? ''));
    $isRetake = (! empty($allowRetake) || $canRetakeByLimit) && ! empty($hasSubmitted);
    $attemptBadgeLabel = $isRetake
        ? 'Được phép làm lại'
        : ($maxAttempts <= 0
            ? 'Không giới hạn số lần'
            : ($maxAttempts === 1 ? 'Chỉ 1 lần làm bài' : 'Tối đa '.$maxAttempts.' lần làm'));
    $courseUrl = isset($navService) && auth()->check()
        ? $navService->dashboardUrlForStudent((int) auth()->id())
        : route('dashboard');

    $nextAttemptNo = max(1, $attemptsUsed + 1);
    $attemptLabel = ! empty($allowRetake) && ! empty($hasSubmitted)
        ? 'Làm lại'
        : ($maxAttempts > 0 ? 'Lần làm '.min($nextAttemptNo, $maxAttempts).'/'.$maxAttempts : 'Lần làm '.$nextAttemptNo);
    $scheduleShort = $hasSchedule
        ? trim(implode(' · ', array_filter([$display['dateLabel'] ?? '', $display['timeLabel'] ?? ''])))
        : '';
    $focusSubtitle = implode(' · ', array_filter([$courseTitle, $scheduleShort, $attemptLabel]));
@endphp

@section('title', $title.' · '.$kindLabel)

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
@endpush

@push('styles-late')
    <link rel="stylesheet" href="{{ asset('assets/css/session-quiz.css') }}?v={{ @filemtime(public_path('assets/css/session-quiz.css')) ?: 4 }}">
    <link rel="stylesheet" href="{{ asset('assets/css/student-quiz-office.css') }}?v={{ @filemtime(public_path('assets/css/student-quiz-office.css')) ?: 6 }}">
    <link rel="stylesheet" href="{{ asset('assets/css/student-assessment.css') }}?v={{ @filemtime(public_path('assets/css/student-assessment.css')) ?: 9 }}">
@endpush

@section('content')
@if ($showQuizStart)
    {{-- Màn 1: Phòng chờ bài thi chuẩn Figma (#708:58741) --}}
    <div class="sn-exam-page sn-exam-waiting-page" id="assessment-quiz">
        <section class="sn-exam-surface sn-exam-waiting-surface">
            <div class="sn-exam-waiting-top">
                <a class="sn-exam-back-btn" href="{{ $hubUrl }}" aria-label="{{ $backListLabel }}" title="{{ $backListLabel }}">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M14.5 6.5L9 12L14.5 17.5" stroke="#313B47" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </a>
            </div>

            <div class="sn-exam-waiting-body">
                <div class="sn-exam-waiting-header">
                    <h1 class="sn-exam-heading">{{ $title }}</h1>
                    <div class="sn-exam-pills">
                        <span class="sn-exam-pill sn-exam-pill--blue">
                            {{ $quizHasTimeLimit ? $quizDurationMinutes.' phút' : 'Không giới hạn' }}
                        </span>
                        <span class="sn-exam-pill sn-exam-pill--green">
                            {{ $totalQuestions }} câu hỏi
                        </span>
                        <span class="sn-exam-pill sn-exam-pill--orange">
                            {{ $attemptBadgeLabel }}
                        </span>
                    </div>
                </div>

                <div class="sn-exam-waiting-grid">
                    <div class="sn-exam-rule-card sn-exam-rule-card--prep">
                        <div class="sn-exam-float-pill sn-exam-float-pill--blue">Chuẩn bị trước khi bắt đầu</div>
                        <ul class="sn-exam-rule-list">
                            @if ($prepNoteLines !== [])
                                @foreach ($prepNoteLines as $noteLine)
                                    <li>{{ $noteLine }}</li>
                                @endforeach
                            @else
                                <li>Chuẩn bị thiết bị có kết nối Internet ổn định và tai nghe. Kiểm tra âm thanh trước khi vào bài.</li>
                                <li>Không sử dụng từ điển hoặc công cụ dịch trong suốt thời gian làm bài.</li>
                                <li>Câu trả lời được tự động lưu. Theo dõi trạng thái lưu và kiểm tra lại khi mất kết nối.</li>
                                @if ($isRetake)
                                    <li>Giáo viên cho phép làm lại. Câu đã điền ở bản nháp hoặc bài nộp trước sẽ được điền sẵn và kết quả mới sẽ thay thế bài cũ.</li>
                                @elseif ($quizHasTimeLimit)
                                    <li>Em có {{ $quizDurationMinutes }} phút cho {{ $kindLabelLower }} này và {{ $maxAttempts <= 0 ? 'không giới hạn số lần làm' : ($maxAttempts === 1 ? 'chỉ được làm 1 lần. Không thể làm lại sau khi nộp' : 'tối đa '.$maxAttempts.' lần làm') }}.</li>
                                @else
                                    <li>{{ $kindLabel }} này {{ $maxAttempts <= 0 ? 'không giới hạn số lần làm' : ($maxAttempts === 1 ? 'chỉ được làm 1 lần. Không thể chỉnh sửa hoặc làm lại sau khi nộp' : 'tối đa '.$maxAttempts.' lần làm') }}.</li>
                                @endif
                                @if ($isExamKind)
                                    <li>Kiểm tra đủ {{ $totalQuestions }} câu hỏi trước khi nộp bài; hệ thống sẽ cảnh báo nếu còn câu chưa trả lời. Hết giờ hoặc vi phạm toàn màn hình sẽ tự động nộp, kể cả khi còn câu trống.</li>
                                @else
                                    <li>
                                        Kiểm tra đủ {{ $totalQuestions }} câu hỏi trước khi nộp bài.
                                        @if ($quizHasTimeLimit)
                                            Khi hết giờ, hệ thống sẽ tự động nộp kể cả khi còn câu trống.
                                        @endif
                                    </li>
                                @endif
                                @if ($essayQCount === 0)
                                    <li>{{ $kindLabel }} được hệ thống tự động chấm và hiển thị kết quả ngay sau khi nộp bài.</li>
                                @else
                                    <li>Đáp án và điểm chỉ hiển thị sau khi giáo viên chấm xong và công bố kết quả.</li>
                                @endif
                            @endif
                        </ul>

                        @if ($description !== '')
                            <details class="sn-exam-guide-box">
                                <summary>
                                    <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                                    <span>Hướng dẫn từ giáo viên</span>
                                </summary>
                                <div class="course-rich-content sn-exam-guide-content">{!! \App\Support\HtmlContent::render($description) !!}</div>
                            </details>
                        @endif
                    </div>

                    <div class="sn-exam-rule-card sn-exam-rule-card--notice">
                        <div class="sn-exam-float-pill sn-exam-float-pill--red">Lưu ý</div>
                        @if ($importantNotesRaw !== '')
                            <p class="sn-exam-notice-text">{!! nl2br(e($importantNotesRaw)) !!}</p>
                        @elseif ($isExamKind)
                            <p class="sn-exam-notice-text">
                                Hệ thống sẽ chuyển sang chế độ toàn màn hình khi bắt đầu. Nếu thoát khỏi toàn màn hình quá 10 giây, bài thi sẽ tự động nộp!
                            </p>
                        @elseif ($quizHasTimeLimit)
                            <p class="sn-exam-notice-text">
                                Đồng hồ bắt đầu đếm ngay khi bạn bấm bắt đầu. Không rời khỏi hoặc tải lại trang trong khi làm bài; khi hết {{ $quizDurationMinutes }} phút, hệ thống sẽ tự động nộp bài của bạn!
                            </p>
                        @else
                            <p class="sn-exam-notice-text">
                                Không rời khỏi hoặc tải lại trang trong khi đang làm bài để đảm bảo mọi câu trả lời của bạn được lưu đầy đủ và an toàn!
                            </p>
                        @endif
                    </div>
                </div>
            </div>

            <div class="sn-exam-waiting-footer">
                <button type="button" class="sn-exam-btn sn-exam-btn--primary" data-exam-open-start-modal>
                    {{ $isRetake ? 'Bắt đầu làm lại' : 'Bắt đầu làm bài' }}
                </button>
            </div>
        </section>

        {{-- Modal Xác nhận bắt đầu bài thi chuẩn Figma (#710:72346) --}}
        <div
            class="sn-exam-modal-backdrop"
            id="snExamStartModal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="snExamStartModalTitle"
            hidden
        >
            <div class="sn-exam-modal-dialog sn-exam-modal-dialog--start sn-exam-modal-dialog--start-confirm">
                <div class="sn-m-sheet-handle" aria-hidden="true"><span></span></div>
                <div class="sn-exam-modal-head-start">
                    <h2 class="sn-exam-modal-title" id="snExamStartModalTitle">Xác nhận bắt đầu {{ $kindLabelLower }}</h2>
                    <ul class="sn-exam-modal-bullets">
                        <li>Chuẩn bị thiết bị, tai nghe sẵn sàng.</li>
                        <li>Thời gian làm bài: {{ $quizHasTimeLimit ? $quizDurationMinutes.' phút' : 'Không giới hạn' }}.</li>
                        <li>Tuyệt đối không sử dụng từ điển, công cụ dịch.</li>
                    </ul>
                </div>

                <div class="sn-exam-modal-mascot">
                    <img src="{{ asset('assets/images/figma-mascot-fighting.png') }}" alt="Sẵn sàng bắt đầu" width="160" height="160" loading="eager">
                </div>

                <form method="post" action="{{ $startAction }}" class="sn-exam-modal-actions" id="snExamStartForm" data-exam-kind="{{ $isExamKind ? 'exam' : 'test' }}">
                    @csrf
                    <button type="submit" class="sn-exam-btn sn-exam-btn--primary sn-exam-btn--full" id="snExamStartSubmitBtn">
                        Đồng ý, bắt đầu
                    </button>
                    <button type="button" class="sn-exam-btn sn-exam-btn--white sn-exam-btn--full" data-exam-close-start-modal>
                        Chưa bắt đầu
                    </button>
                </form>
            </div>
        </div>
    </div>

@elseif ($canShowQuizForm)
    {{-- Màn 2: Làm bài tập trung chuẩn Figma (#708:58850, #708:58864, #468:39410) --}}
    <div class="sn-exam-focus-mode" id="assessment-quiz">
        <div class="sn-exam-focus-surface">
            <header class="sn-exam-focus-header">
                <span class="sn-exam-pill sn-exam-pill--blue">
                    {{ $isRetake ? 'Làm lại '.$kindLabelLower : ($levelTitle !== '' ? $levelTitle : $kindLabel) }}
                </span>
                <div class="sn-exam-focus-titles">
                    <h1 class="sn-exam-focus-title">{{ $title }}</h1>
                    @if ($focusSubtitle !== '')
                        <p class="sn-exam-focus-sub">{{ $focusSubtitle }}</p>
                    @endif
                </div>
            </header>

            <form
                method="post"
                action="{{ $submitAction }}"
                class="js-student-quiz session-quiz-form sn-exam-quiz-form sw-quiz"
                id="snExamQuizForm"
                novalidate
                data-timed="{{ $enableQuizTimer ? '1' : '0' }}"
                data-quiz-autosave
                data-autosave-url="{{ $autosaveUrl }}"
                data-assessment-leave-guard
                data-assessment-answer-autosave
                data-assessment-id="{{ $assessmentId }}"
                data-user-id="{{ (int) auth()->id() }}"
                data-attempt-key="{{ $assessment['offline_attempt_key'] ?? '' }}"
                data-image-upload-url="{{ route('student.media.image') }}"
                data-recording-upload-url="{{ route('student.media.recording') }}"
                data-sn-figma-quiz-form
                data-exam-total="{{ $totalQuestions }}"
                data-exam-per-page="5"
                data-exam-fullscreen="{{ $isExamKind ? '1' : '0' }}"
                data-exam-kind="{{ $isExamKind ? 'exam' : 'test' }}"
            >
                @csrf
                <input type="hidden" name="timed_out" value="0" class="js-timed-out">
                <input type="hidden" name="fullscreen_violated" value="0" class="js-fullscreen-violated">

                <div class="sn-exam-take-layout">
                    @if ($enableQuizTimer)
                        <div class="sn-m-low-time-banner" data-m-low-time-banner hidden role="status" aria-live="polite">
                            <i class="fa-regular fa-circle-check" aria-hidden="true"></i>
                            <span>Còn dưới 1 phút. Hết giờ bài sẽ được nộp tự động.</span>
                        </div>
                    @endif
                    <div class="sn-exam-take-main sunny-app page-session-show page-assessment-show sw-quiz-sunny sn-quiz-sunny-clean">
                        @include('student.partials.quiz-form', [
                            'quizQuestions' => $questions,
                            'savedAnswers' => $draftAnswers ?? [],
                            'showPoints' => true,
                        ])
                    </div>

                    <aside class="sn-exam-take-aside" aria-label="Điều hướng câu hỏi và thời gian" data-sn-palette-sheet>
                        <div class="sn-m-palette-backdrop" data-sn-palette-close></div>
                        <div class="sn-exam-palette-card">
                            <div class="sn-m-sheet-handle" aria-hidden="true"><span></span></div>
                            <div class="sn-exam-palette-head">
                                <div>
                                    <h2 class="sn-exam-palette-title">Câu trả lời</h2>
                                    <p class="sn-exam-palette-sub">Chọn số câu để chuyển nhanh</p>
                                </div>
                                <button type="button" class="sn-m-sheet-x" data-sn-palette-close aria-label="Đóng">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>
                                </button>
                            </div>

                            <div class="sn-exam-palette-grid" id="snExamPaletteGrid">
                                @for ($qIndex = 1; $qIndex <= $totalQuestions; $qIndex++)
                                    <button
                                        type="button"
                                        class="sn-exam-q-num{{ $qIndex === 1 ? ' is-current' : '' }}"
                                        data-exam-jump="{{ $qIndex }}"
                                        aria-label="Đi đến câu {{ $qIndex }}"
                                    >{{ $qIndex }}</button>
                                @endfor
                            </div>

                            <div class="sn-exam-progress-box">
                                <div class="sn-exam-progress-label">
                                    Tiến độ · <strong id="snExamProgressText">0/{{ $totalQuestions }}</strong> câu
                                </div>
                                <div class="sn-exam-progress-track" aria-hidden="true">
                                    <div class="sn-exam-progress-fill" id="snExamProgressFill" style="width: 0%"></div>
                                </div>
                            </div>

                            @if ($enableQuizTimer)
                                <div
                                    class="sn-exam-timer-card"
                                    data-quiz-timer
                                    data-expires-ts="{{ (int) ($assessment['expires_ts'] ?? 0) }}"
                                    data-remaining="{{ (int) ($assessment['remaining_seconds'] ?? 0) }}"
                                >
                                    <span class="sn-exam-timer-ico" aria-hidden="true">
                                        <svg width="36" height="36" viewBox="0 0 36 36" fill="none">
                                            <path d="M5 13H10.5M3.5 18H9M5.5 23H10.5" stroke="#FF7614" stroke-width="2.2" stroke-linecap="round"/>
                                            <circle cx="21.5" cy="18" r="10" fill="#FFF1E6" stroke="#E05A2B" stroke-width="2.4"/>
                                            <path d="M21.5 12.8V18.2L25 20.2" stroke="#E05A2B" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>
                                        </svg>
                                    </span>
                                    <div class="sn-exam-timer-copy">
                                        <span class="sn-exam-timer-title">Thời gian còn lại</span>
                                        <strong class="sn-exam-timer-value" data-timer-label>—</strong>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </aside>
                </div>

                <div class="sn-exam-take-footer" id="snExamTakeFooter">
                    <nav class="sn-exam-pagination" id="snExamPagination" aria-label="Chuyển trang câu hỏi" hidden></nav>
                    <div class="sn-m-quiz-bar-meta sn-m-exam-bar-meta">
                        <span class="sn-m-quiz-progress-label">Tiến độ · <strong data-m-exam-progress-text>0/{{ $totalQuestions }}</strong> câu</span>
                        @if ($enableQuizTimer)
                            <span class="sn-m-quiz-timer-pill" data-m-exam-timer-mirror>
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9.5" stroke="currentColor" stroke-width="2"/><path d="M12 7.5V12L15 13.8" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                <span>Còn <strong data-m-exam-timer-val>—</strong></span>
                            </span>
                        @endif
                    </div>
                    <div class="sn-m-quiz-progress-track sn-m-exam-progress-track" aria-hidden="true">
                        <span class="sn-m-quiz-progress-fill" data-m-exam-progress-fill style="width: 0%"></span>
                    </div>
                    <div class="sn-exam-footer-actions" id="snExamFooterActions">
                        <button type="button" class="sn-m-btn-3d sn-m-btn-3d--white-blue sn-m-palette-open-btn" data-sn-palette-open>
                            Câu trả lời
                        </button>
                        <button type="submit" class="sn-exam-btn sn-exam-btn--primary sn-exam-submit-cta">
                            <span>{{ $isRetake ? 'Nộp bài làm lại' : 'Nộp bài' }}</span>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle cx="12" cy="12" r="10" fill="#FFFFFF"/>
                                <path d="M10.2 8.4L14 12L10.2 15.6" stroke="#FF7614" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </button>
                    </div>
                </div>
            </form>
        </div>

        @if ($isExamKind)
            {{-- Cổng kích hoạt Toàn màn hình cho Bài thi --}}
            <div
                class="sn-exam-modal-backdrop sn-exam-fs-backdrop"
                id="snExamFullscreenGate"
                role="dialog"
                aria-modal="true"
                aria-labelledby="snExamFsGateTitle"
                hidden
            >
                <div class="sn-exam-modal-dialog sn-exam-modal-dialog--start">
                    <div class="sn-exam-modal-copy">
                        <h2 class="sn-exam-modal-title" id="snExamFsGateTitle">Chế độ toàn màn hình</h2>
                        <p class="sn-exam-modal-desc sn-exam-modal-desc--wide">
                            Bài thi yêu cầu làm bài ở chế độ toàn màn hình. Nếu thoát khỏi toàn màn hình quá 10 giây, hệ thống sẽ tự động nộp bài.
                        </p>
                    </div>
                    <div class="sn-exam-modal-mascot">
                        <img src="{{ asset('assets/images/figma-mascot-fighting.png') }}" alt="Vào chế độ toàn màn hình" width="160" height="160">
                    </div>
                    <div class="sn-exam-modal-actions">
                        <button type="button" class="sn-exam-btn sn-exam-btn--primary sn-exam-btn--full" id="snExamFsEnterBtn">
                            Vào toàn màn hình &amp; làm bài
                        </button>
                    </div>
                </div>
            </div>

            {{-- Cảnh báo thoát toàn màn hình — đếm ngược 10 giây tự động nộp --}}
            <div
                class="sn-exam-modal-backdrop sn-exam-fs-warn-backdrop"
                id="snExamFullscreenWarnModal"
                role="alertdialog"
                aria-modal="true"
                aria-labelledby="snExamFsWarnTitle"
                hidden
            >
                <div class="sn-exam-modal-dialog sn-exam-modal-dialog--start">
                    <div class="sn-exam-modal-copy">
                        <h2 class="sn-exam-modal-title is-danger" id="snExamFsWarnTitle">Bạn vừa thoát toàn màn hình!</h2>
                        <div class="sn-exam-fs-countdown" aria-live="assertive">
                            Tự động nộp bài sau <strong id="snExamFsCountdown">10</strong> giây
                        </div>
                        <p class="sn-exam-modal-desc sn-exam-modal-desc--wide">
                            Vui lòng quay lại chế độ toàn màn hình ngay để tiếp tục làm bài thi.
                        </p>
                    </div>
                    <div class="sn-exam-modal-mascot is-wide">
                        <img src="{{ asset('assets/images/figma-mascot-timeout.png') }}" alt="Cảnh báo thoát toàn màn hình" width="240" height="160">
                    </div>
                    <div class="sn-exam-modal-actions">
                        <button type="button" class="sn-exam-btn sn-exam-btn--primary sn-exam-btn--full" id="snExamFsReturnBtn">
                            Quay lại toàn màn hình
                        </button>
                    </div>
                </div>
            </div>
        @endif

        {{-- Modal Làm Bài Chuẩn Figma: Xác nhận nộp bài (#468:39488), Còn câu trống (#468:39470), Hết thời gian (#468:39427) --}}
        <div
            class="sn-exam-modal-backdrop"
            id="snExamActionModal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="snExamActionModalTitle"
            hidden
            data-img-submit="{{ asset('assets/images/figma-mascot-submit.png') }}"
            data-img-incomplete="{{ asset('assets/images/figma-mascot-incomplete.png') }}"
            data-img-timeout="{{ asset('assets/images/figma-mascot-timeout.png') }}"
        >
            <div class="sn-exam-modal-dialog sn-exam-modal-dialog--action" id="snExamActionDialog">
                <div class="sn-m-sheet-handle" aria-hidden="true"><span></span></div>
                <div class="sn-exam-modal-copy">
                    <h2 class="sn-exam-modal-title" id="snExamActionModalTitle">Xác nhận nộp bài?</h2>
                    <p class="sn-exam-modal-desc" id="snExamActionModalDesc"></p>
                    <p class="sn-m-timeout-note" aria-live="polite">Đang tự động nộp bài...</p>
                </div>
                <div class="sn-exam-modal-mascot" id="snExamActionMascotWrap">
                    <img id="snExamActionModalImg" src="{{ asset('assets/images/figma-mascot-submit.png') }}" alt="" width="160" height="160">
                </div>
                <div class="sn-exam-modal-actions" id="snExamActionModalButtons">
                    <button type="button" class="sn-exam-btn sn-exam-btn--primary sn-exam-btn--full" id="snExamActionPrimaryBtn">
                        <span id="snExamActionPrimaryLabel">Nộp bài</span>
                        <span class="sn-exam-btn-ico" id="snExamActionPrimaryIco" aria-hidden="true"></span>
                    </button>
                    <button type="button" class="sn-exam-btn sn-exam-btn--white sn-exam-btn--full" id="snExamActionSecondaryBtn">
                        <span id="snExamActionSecondaryLabel">Tiếp tục làm bài</span>
                        <span class="sn-exam-btn-ico" id="snExamActionSecondaryIco" aria-hidden="true"></span>
                    </button>
                </div>
            </div>
        </div>

        {{-- Overlay Đang Nộp Bài Chuẩn Figma (#709:63580) --}}
        <div class="sn-exam-submitting-overlay" id="snExamSubmittingOverlay" role="status" aria-live="assertive" hidden>
            <div class="sn-exam-submitting-card">
                <div class="sn-exam-submitting-top">
                    <div class="sn-exam-submitting-head">
                        <h2 class="sn-exam-heading">{{ $title }}</h2>
                        @if ($focusSubtitle !== '')
                            <p class="sn-exam-submitting-sub">{{ $focusSubtitle }}</p>
                        @endif
                    </div>

                    <div class="sn-exam-submitting-meta">
                        <span class="sn-exam-submitting-pill">
                            {{ $quizHasTimeLimit ? $quizDurationMinutes.' phút · ' : '' }}{{ $totalQuestions }} câu hỏi
                        </span>
                        @if ($enableQuizTimer)
                            <strong class="sn-exam-submitting-clock" id="snExamSubmittingClock">—</strong>
                        @endif
                    </div>
                </div>

                <div class="sn-exam-submitting-center">
                    <div class="sn-exam-loader-badge" aria-hidden="true">
                        <svg class="sn-exam-spinner" width="46" height="46" viewBox="0 0 46 46" fill="none">
                            <rect x="21" y="4" width="4" height="10" rx="2" fill="#FF7614"/>
                            <rect x="21" y="32" width="4" height="10" rx="2" fill="#FF7614" opacity="0.35"/>
                            <rect x="4" y="21" width="10" height="4" rx="2" fill="#FF7614" opacity="0.7"/>
                            <rect x="32" y="21" width="10" height="4" rx="2" fill="#FF7614" opacity="0.25"/>
                            <rect x="8.8" y="11.6" width="4" height="10" rx="2" transform="rotate(-45 8.8 11.6)" fill="#FF7614" opacity="0.85"/>
                            <rect x="28.6" y="31.4" width="4" height="10" rx="2" transform="rotate(-45 28.6 31.4)" fill="#FF7614" opacity="0.45"/>
                            <rect x="34.4" y="8.8" width="4" height="10" rx="2" transform="rotate(45 34.4 8.8)" fill="#FF7614" opacity="0.18"/>
                            <rect x="14.6" y="28.6" width="4" height="10" rx="2" transform="rotate(45 14.6 28.6)" fill="#FF7614" opacity="0.58"/>
                        </svg>
                    </div>
                    <h3 class="sn-exam-submitting-title">Đang nộp bài</h3>
                    <p class="sn-exam-submitting-desc" id="snExamSubmittingDesc">
                        Đang gửi {{ $totalQuestions }}/{{ $totalQuestions }} câu trả lời. Vui lòng chờ, không đóng trang hoặc nộp lại để tránh gửi trùng.
                    </p>
                </div>
            </div>
        </div>
    </div>

@elseif ($pendingReview)
    {{-- Màn 3: Hoàn thành bài thi — chờ giáo viên chấm chuẩn Figma (#710:72370) --}}
    <div class="sn-exam-page sn-exam-done-page" id="assessment-quiz">
        <section class="sn-exam-surface sn-exam-done-surface">
            <div class="sn-exam-done-mascot">
                <img
                    src="{{ asset('assets/images/figma-mascot-exam-done.png') }}"
                    alt="Bạn đã hoàn thành bài thi"
                    width="288"
                    height="234"
                    loading="eager"
                >
            </div>

            <div class="sn-exam-done-copy">
                <h1 class="sn-exam-done-title">Bạn đã hoàn thành {{ $kindLabelLower }}</h1>
                <p class="sn-exam-done-desc">
                    Hệ thống đã nhận {{ $kindLabelLower }} của bạn. Kết quả sẽ có sau khi giáo viên hoàn tất việc chấm điểm
                </p>

                <div class="sn-exam-done-pill">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M12 3.2C8.7 3.2 6.2 5.7 6.2 9V11.8C6.2 12.6 5.9 13.5 5.4 14.2L4.3 15.8C3.7 16.7 4.2 18 5.3 18.2C9.7 19.1 14.3 19.1 18.7 18.2C19.8 18 20.3 16.7 19.7 15.8L18.6 14.2C18.1 13.5 17.8 12.6 17.8 11.8V9C17.8 5.7 15.3 3.2 12 3.2Z" fill="#7C5CFF"/>
                        <path d="M12 7.2V10.4" stroke="#FFFFFF" stroke-width="1.8" stroke-linecap="round"/>
                        <path d="M9.6 19.8C10.1 20.9 11 21.5 12 21.5C13 21.5 13.9 20.9 14.4 19.8" stroke="#7C5CFF" stroke-width="1.8" stroke-linecap="round"/>
                    </svg>
                    <span>Bạn sẽ nhận thông báo khi có kết quả</span>
                </div>

                @if (! empty($submissionMeta?->submitted_at))
                    <p class="sn-exam-done-meta">
                        {{ $title }} · Nộp lúc <strong>{{ $submissionMeta->submitted_at->format('H:i d/m/Y') }}</strong>
                    </p>
                @endif
            </div>

            <div class="sn-exam-done-actions">
                @if ($canRetakeByLimit)
                    <form method="post" action="{{ $startAction }}" class="sn-exam-retake-form">
                        @csrf
                        <button type="submit" class="sn-exam-btn sn-exam-btn--primary">
                            {{ $maxAttempts > 0 ? 'Làm lại (Lượt '.min($attemptsUsed + 1, $maxAttempts).'/'.$maxAttempts.')' : 'Làm lại bài' }}
                        </button>
                    </form>
                    <a class="sn-exam-done-secondary-link" href="{{ $courseUrl }}">Quay về khoá học</a>
                @else
                    <a class="sn-exam-btn sn-exam-btn--primary" href="{{ $courseUrl }}">Quay về khoá học</a>
                @endif
                <a class="sn-exam-done-secondary-link" href="{{ $hubUrl }}">{{ $isExamKind ? 'Về danh sách bài thi' : 'Về danh sách bài kiểm tra' }}</a>
            </div>
        </section>
    </div>

@elseif ($submitted && $result !== null)
    {{-- Màn 4: Kết quả bài thi sau khi giáo viên đã chấm --}}
    <div class="sn-exam-page sn-exam-result-page" id="assessment-quiz">
        <section class="sn-exam-surface sn-exam-result-surface">
            <div class="sn-exam-result-top">
                <div class="sn-exam-result-head-left">
                    <a class="sn-exam-back-btn" href="{{ $hubUrl }}" aria-label="{{ $backListLabel }}" title="{{ $backListLabel }}">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M14.5 6.5L9 12L14.5 17.5" stroke="#313B47" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </a>
                    <div class="sn-exam-result-titles">
                        <h1 class="sn-exam-heading">{{ $title }}</h1>
                        <div class="sn-exam-pills">
                            <span class="sn-exam-pill sn-exam-pill--blue">Đã có kết quả</span>
                            @if ($quizHasTimeLimit)
                                <span class="sn-exam-pill sn-exam-pill--muted">{{ $quizDurationMinutes }} phút</span>
                            @endif
                            <span class="sn-exam-pill sn-exam-pill--green">{{ $totalQuestions }} câu hỏi</span>
                            @if ($scheduleShort !== '')
                                <span class="sn-exam-pill sn-exam-pill--muted">{{ $scheduleShort }}</span>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="sn-exam-result-head-right">
                    @if ($canRetakeByLimit)
                        <form method="post" action="{{ $startAction }}" class="sn-exam-retake-form">
                            @csrf
                            <button type="submit" class="sn-exam-btn sn-exam-btn--primary">
                                {{ $maxAttempts > 0 ? 'Làm lại (Lượt '.min($attemptsUsed + 1, $maxAttempts).'/'.$maxAttempts.')' : 'Làm lại bài' }}
                            </button>
                        </form>
                    @endif
                    @if ($pointsPossible > 0)
                        <div class="sn-exam-score-chip">
                            <strong>{{ $submissionService->formatPoints($pointsEarned) }}/{{ $submissionService->formatPoints($pointsPossible) }}</strong>
                            <span>{{ $scorePct }}%</span>
                        </div>
                    @endif
                </div>
            </div>

            <div class="sn-exam-result-body">
                @include('student.partials.quiz-result', [
                    'title' => 'Kết quả '.$kindLabelLower,
                    'questions' => $questions,
                    'answerMap' => $answerMap,
                    'result' => $result,
                    'submitted' => true,
                    'showPoints' => true,
                ])
            </div>
        </section>
    </div>

@else
    {{-- Màn 5: Trạng thái phụ (Đã đóng / Hết giờ / Chưa mở / Chưa có câu hỏi) --}}
    <div class="sn-exam-page sn-exam-state-page" id="assessment-quiz">
        <section class="sn-exam-surface sn-exam-state-surface">
            <div class="sn-exam-waiting-top">
                <a class="sn-exam-back-btn" href="{{ $hubUrl }}" aria-label="{{ $backListLabel }}" title="{{ $backListLabel }}">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M14.5 6.5L9 12L14.5 17.5" stroke="#313B47" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </a>
            </div>

            <div class="sn-exam-state-center">
                @if (($questions ?? []) === [])
                    <img src="{{ asset('assets/images/figma-mascot-fighting.png') }}" alt="" width="160" height="160">
                    <h1 class="sn-exam-done-title">{{ $title }}</h1>
                    <p class="sn-exam-done-desc">Giáo viên chưa thêm câu hỏi cho {{ $kindLabelLower }} này.</p>
                @elseif ($quizHasTimeLimit && $quizIsExpired && empty($hasSubmitted) && $quizAttemptStarted)
                    <img src="{{ asset('assets/images/figma-mascot-timeout.png') }}" alt="" width="240" height="160">
                    <h1 class="sn-exam-done-title sn-exam-done-title--danger">Đã hết thời gian làm bài</h1>
                    <p class="sn-exam-done-desc">
                        Bạn đã hết {{ $quizDurationMinutes }} phút làm bài cho <strong>{{ $title }}</strong>. Hệ thống sẽ tự nộp bài nếu chưa nộp.
                    </p>
                @elseif ($isClosed)
                    <img src="{{ asset('assets/images/figma-mascot-pause.png') }}" alt="" width="160" height="160">
                    <h1 class="sn-exam-done-title">{{ $title }}</h1>
                    <p class="sn-exam-done-desc">{{ $kindLabel }} đã kết thúc. Bạn không thể nộp bài.</p>
                @else
                    <img src="{{ asset('assets/images/figma-mascot-fighting.png') }}" alt="" width="160" height="160">
                    <h1 class="sn-exam-done-title">{{ $title }}</h1>
                    <p class="sn-exam-done-desc">{{ $kindLabel }} chưa mở. Vui lòng quay lại đúng giờ theo lịch khóa học.</p>
                @endif

                <div class="sn-exam-pills sn-exam-pills--center">
                    @if ($quizHasTimeLimit)
                        <span class="sn-exam-pill sn-exam-pill--blue">{{ $quizDurationMinutes }} phút</span>
                    @endif
                    <span class="sn-exam-pill sn-exam-pill--green">{{ $totalQuestions }} câu hỏi</span>
                    @if ($scheduleShort !== '')
                        <span class="sn-exam-pill sn-exam-pill--muted">{{ $scheduleShort }}</span>
                    @endif
                </div>

                <div class="sn-exam-done-actions">
                    <a class="sn-exam-btn sn-exam-btn--primary" href="{{ $hubUrl }}">{{ $backListLabel }}</a>
                </div>
            </div>
        </section>
    </div>
@endif
@endsection

@push('scripts')
    @if ($canShowQuizForm)
        <script src="{{ asset('assets/js/assessment-offline-queue.js') }}?v=3"></script>
    @endif
    @include('student.partials.quiz-scripts')
    @if ($canShowQuizForm)
        <script src="{{ asset('assets/js/assessment-leave-guard.js') }}?v=2"></script>
        <script src="{{ asset('assets/js/network-offline-banner.js') }}?v=1"></script>
    @endif
    @if ($showQuizStart || $canShowQuizForm)
        <script src="{{ asset('assets/js/student-assessment.js') }}?v=4"></script>
    @endif
@endpush
