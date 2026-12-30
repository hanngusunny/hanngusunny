@extends('layouts.app', ['active' => 'exercises'])

@section('title', 'Nhập bài tập')

@push('styles-late')
    <link rel="stylesheet" href="{{ asset('assets/css/admin-exercise-studio.css') }}?v=17">
@endpush

@php
    $isArchived = (bool) ($selectedProgram?->isArchived() ?? false);
    $isAssessmentMode = in_array($mode, ['assessment', 'exam'], true);
    $activeScope = $isAssessmentMode ? 'assessment' : $mode;
    $activeTargetId = match ($mode) {
        'assessment', 'exam' => (int) ($selectedAssessment?->id ?? 0),
        'review' => (int) ($selectedReview?->id ?? 0),
        default => (int) ($selectedSession?->id ?? 0),
    };
    $activeTargetTitle = match ($mode) {
        'assessment', 'exam' => (string) ($selectedAssessment?->title ?? ''),
        'review' => (string) ($selectedReview?->title ?? ''),
        default => $selectedSession
            ? 'Buổi '.($selectedSession->display_number ?? 1).' · '.$selectedSession->title
            : '',
    };
    $activeGroupMeta = $sessionGroups[$group] ?? $sessionGroups['post_practice'];
@endphp

@section('content')
<div
    class="sn-ex-page"
    id="snExWorkspace"
    data-program-id="{{ $selectedProgram?->id ?? 0 }}"
    data-mode="{{ $mode }}"
    data-target-id="{{ $activeTargetId }}"
    data-group="{{ $group }}"
    data-archived="{{ $isArchived ? '1' : '0' }}"
    data-target-title="{{ $activeTargetTitle }}"
>
    {{-- Top Page Header --}}
    <header class="sn-ex-header">
        <div class="sn-ex-header-left">
            <a href="{{ $selectedProgram ? route('admin.programs.show', ['id' => $selectedProgram->id, 'tab' => 'levels']) : route('admin.programs.index') }}" class="sn-ex-back-btn" title="Về chương trình">
                <i class="fa-solid fa-arrow-left"></i>
            </a>
            <div>
                <h1 class="sn-ex-title">
                    Nhập bài tập
                    @if ($selectedProgram)
                        <span class="sn-ex-title-dot">·</span>
                        <span>{{ $selectedProgram->title }}</span>
                    @endif
                </h1>
                <p class="sn-ex-sub">
                    @if ($selectedProgram)
                        {{ $sessions->count() }} buổi ·
                        {{ $courseCount > 0 ? "Dùng cho {$courseCount} khóa" : 'Chưa áp dụng cho khóa nào' }} ·
                        Đủ 13 dạng câu hỏi chuẩn Figma
                    @else
                        Chưa có chương trình học nào. Tạo chương trình trước để bắt đầu soạn bài tập.
                    @endif
                </p>
            </div>
        </div>

        <div class="sn-ex-header-right">
            @if ($programs->isNotEmpty())
                <label class="sn-ex-prog-select-wrap">
                    <span class="sn-ex-sr-only">Chọn chương trình</span>
                    <select class="sn-ex-prog-select" id="snExProgramSelect" onchange="if (this.value) window.location.href = this.value;">
                        @foreach ($programs as $prog)
                            <option
                                value="{{ route('admin.exercises.index', ['program' => $prog->id, 'mode' => $mode]) }}"
                                @selected($selectedProgram && (int) $selectedProgram->id === (int) $prog->id)
                            >
                                {{ $prog->title }} ({{ $prog->sessions_count }} buổi){{ $prog->isArchived() ? ' · Đã lưu trữ' : '' }}
                            </option>
                        @endforeach
                    </select>
                </label>
            @endif
            @if ($selectedProgram)
                <a class="sn-ex-btn sn-ex-btn-outline" href="{{ route('admin.programs.show', ['id' => $selectedProgram->id, 'tab' => 'levels']) }}">
                    <i class="fa-solid fa-graduation-cap"></i> Mở chương trình
                </a>
            @endif
        </div>
    </header>

    @if (! $selectedProgram)
        <section class="sn-ex-card sn-ex-empty-card">
            <div class="sn-ex-empty-ico"><i class="fa-regular fa-file-lines"></i></div>
            <h3>Chưa có chương trình học</h3>
            <p>Hãy tạo ít nhất một chương trình và buổi học trong mục Chương trình trước khi nhập bài tập.</p>
            <a class="sn-ex-btn sn-ex-btn-primary" href="{{ route('admin.programs.index') }}">
                <i class="fa-solid fa-plus"></i> Đi tới Chương trình
            </a>
        </section>
    @else
        {{-- Mode Tabs (Buổi học / Bài kiểm tra / Bài thi / Ôn tập KT) --}}
        <nav class="sn-ex-scope-bar" aria-label="Phạm vi nhập bài tập">
            <a href="{{ route('admin.exercises.index', ['program' => $selectedProgram->id, 'mode' => 'session']) }}" class="sn-ex-scope-pill{{ $mode === 'session' ? ' is-active' : '' }}">
                <i class="fa-solid fa-chalkboard"></i> Bài tập buổi học
                <span class="sn-ex-scope-count">{{ $sessions->count() }}</span>
            </a>
            <a href="{{ route('admin.exercises.index', ['program' => $selectedProgram->id, 'mode' => 'assessment']) }}" class="sn-ex-scope-pill{{ $mode === 'assessment' ? ' is-active' : '' }}">
                <i class="fa-solid fa-file-pen"></i> Bài kiểm tra
                <span class="sn-ex-scope-count">{{ (int) ($testCount ?? 0) }}</span>
            </a>
            <a href="{{ route('admin.exercises.index', ['program' => $selectedProgram->id, 'mode' => 'exam']) }}" class="sn-ex-scope-pill{{ $mode === 'exam' ? ' is-active' : '' }}">
                <i class="fa-solid fa-award"></i> Bài thi
                <span class="sn-ex-scope-count">{{ (int) ($examCount ?? 0) }}</span>
            </a>
            <a href="{{ route('admin.exercises.index', ['program' => $selectedProgram->id, 'mode' => 'review']) }}" class="sn-ex-scope-pill{{ $mode === 'review' ? ' is-active' : '' }}">
                <i class="fa-solid fa-book-open"></i> Ôn tập kiến thức
                <span class="sn-ex-scope-count">{{ $reviews->count() }}</span>
            </a>
            @if ($isArchived)
                <span class="sn-ex-archived-badge"><i class="fa-solid fa-box-archive"></i> Chương trình đã lưu trữ — chỉ xem</span>
            @endif
        </nav>

        <div class="sn-ex-grid">
            {{-- Left Navigation Column (matching Figma 302px session nav) --}}
            <aside class="sn-ex-nav-col">
                <div class="sn-ex-search-wrap">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input
                        type="search"
                        id="snExNavSearch"
                        class="sn-ex-search-input"
                        placeholder="{{ $mode === 'session' ? 'Tìm buổi hoặc tên bài...' : ($mode === 'exam' ? 'Tìm bài thi...' : ($mode === 'assessment' ? 'Tìm bài kiểm tra...' : 'Tìm bài ôn tập...')) }}"
                    >
                </div>

                <div class="sn-ex-nav-head">
                    <strong>{{ $selectedProgram->title }}</strong>
                    @if ($mode === 'exam' && ! $isArchived)
                        <a href="{{ route('admin.programs.exams.page', ['id' => $selectedProgram->id, 'create' => 1]) }}" class="sn-ex-nav-add-btn" style="text-decoration:none;">
                            <i class="fa-solid fa-plus"></i> Tạo bài thi
                        </a>
                    @elseif ($mode === 'assessment' && ! $isArchived)
                        <button type="button" class="sn-ex-nav-add-btn" data-ex-assessment-new data-default-kind="test">
                            <i class="fa-solid fa-plus"></i> Tạo bài KT
                        </button>
                    @else
                        <span>
                            @if ($mode === 'session')
                                {{ $sessions->count() }} buổi
                            @elseif ($mode === 'exam')
                                {{ (int) ($examCount ?? 0) }} bài thi
                            @elseif ($mode === 'assessment')
                                {{ (int) ($testCount ?? 0) }} bài KT
                            @else
                                {{ $reviews->count() }} bài ôn
                            @endif
                        </span>
                    @endif
                </div>

                <div class="sn-ex-nav-list" id="snExNavList">
                    @if ($mode === 'session')
                        @forelse ($sessions as $s)
                            @php $isOn = $selectedSession && (int) $selectedSession->id === (int) $s->id; @endphp
                            <a
                                href="{{ route('admin.exercises.index', ['program' => $selectedProgram->id, 'mode' => 'session', 'target' => $s->id, 'group' => $group]) }}"
                                class="sn-ex-nav-item{{ $isOn ? ' is-active' : '' }}"
                                data-nav-search="{{ mb_strtolower(($s->display_number ?? '').' '.$s->title.' '.($s->level_title ?? '')) }}"
                            >
                                <span class="sn-ex-nav-num">{{ $s->display_number }}</span>
                                <span class="sn-ex-nav-text">
                                    <strong>{{ $s->title }}</strong>
                                    <small>{{ (int) ($s->questions_count ?? 0) }} câu hỏi</small>
                                </span>
                            </a>
                        @empty
                            <div class="sn-ex-nav-empty">Chương trình chưa có buổi học nào.</div>
                        @endforelse
                    @elseif ($isAssessmentMode)
                        @forelse ($assessments as $idx => $a)
                            @php
                                $isOn = $selectedAssessment && (int) $selectedAssessment->id === (int) $a->id;
                                $isExamKind = $a->isExam();
                            @endphp
                            <a
                                href="{{ route('admin.exercises.index', ['program' => $selectedProgram->id, 'mode' => $mode, 'target' => $a->id]) }}"
                                class="sn-ex-nav-item{{ $isOn ? ' is-active' : '' }}"
                                data-nav-search="{{ mb_strtolower($a->title.' '.$a->assessmentKindLabel()) }}"
                            >
                                <span class="sn-ex-nav-num">{{ $idx + 1 }}</span>
                                <span class="sn-ex-nav-text">
                                    <strong>{{ $a->title }}</strong>
                                    <small class="sn-ex-nav-meta-row">
                                        <span class="sn-ex-kind-badge sn-ex-kind-badge--{{ $isExamKind ? 'exam' : 'test' }}">{{ $a->assessmentKindLabel() }}</span>
                                        <span>{{ (int) ($a->questions_count ?? 0) }} câu · {{ $a->durationLabel() }}</span>
                                    </small>
                                </span>
                            </a>
                        @empty
                            <div class="sn-ex-nav-empty">
                                {{ $mode === 'exam' ? 'Chưa có bài thi nào trong chương trình.' : 'Chưa có bài kiểm tra nào trong chương trình.' }}
                            </div>
                        @endforelse
                    @else
                        @forelse ($reviews as $idx => $r)
                            @php $isOn = $selectedReview && (int) $selectedReview->id === (int) $r->id; @endphp
                            <a
                                href="{{ route('admin.exercises.index', ['program' => $selectedProgram->id, 'mode' => 'review', 'target' => $r->id]) }}"
                                class="sn-ex-nav-item{{ $isOn ? ' is-active' : '' }}"
                                data-nav-search="{{ mb_strtolower($r->title) }}"
                            >
                                <span class="sn-ex-nav-num">{{ $idx + 1 }}</span>
                                <span class="sn-ex-nav-text">
                                    <strong>{{ $r->title }}</strong>
                                    <small>{{ (int) ($r->questions_count ?? 0) }} câu · {{ $r->durationLabel() }}</small>
                                </span>
                            </a>
                        @empty
                            <div class="sn-ex-nav-empty">Chưa có bài ôn tập nào trong chương trình.</div>
                        @endforelse
                    @endif
                </div>
                <div id="snExNavEmptySearch" class="sn-ex-nav-empty" hidden>Không tìm thấy mục phù hợp.</div>
            </aside>

            {{-- Right Workspace Column --}}
            <div class="sn-ex-main-col">
                @if ($mode === 'session' && $selectedSession)
                    {{-- Session Info Summary Card --}}
                    <section class="sn-ex-card sn-ex-session-head-card">
                        <div>
                            <span class="sn-ex-session-badge">Buổi {{ $selectedSession->display_number }}</span>
                            <h2 class="sn-ex-session-title">{{ $selectedSession->title }}</h2>
                            @if (trim(strip_tags((string) $selectedSession->description)) !== '')
                                <p class="sn-ex-session-obj">Mục tiêu: {{ trim(strip_tags((string) $selectedSession->description)) }}</p>
                            @endif
                        </div>
                        <a class="sn-ex-link-soft" href="{{ route('admin.programs.sessions.show', [$selectedProgram->id, $selectedSession->id]) }}">
                            <i class="fa-solid fa-sliders"></i> Tài liệu &amp; thông tin buổi
                        </a>
                    </section>

                    {{-- Figma "Bài tập" Group Card --}}
                    <section class="sn-ex-card">
                        <div class="sn-ex-card-head">
                            <span class="sn-ex-card-ico"><i class="fa-regular fa-file-lines"></i></span>
                            <div>
                                <h3>Bài tập</h3>
                                <p>Chọn nhóm bài tập để quản lý danh sách câu hoặc thêm nhanh bằng 13 dạng câu hỏi chuẩn Figma.</p>
                            </div>
                        </div>

                        <div class="sn-ex-group-rows" id="snExGroupRows">
                            @foreach ($sessionGroups as $gKey => $gMeta)
                                @php
                                    $cnt = (int) ($sessionGroupCounts[$gKey] ?? 0);
                                    $isCurrentGroup = $group === $gKey;
                                @endphp
                                <div
                                    class="sn-ex-group-row{{ $isCurrentGroup ? ' is-selected' : '' }}"
                                    data-ex-group-row="{{ $gKey }}"
                                >
                                    <a
                                        href="{{ route('admin.exercises.index', ['program' => $selectedProgram->id, 'mode' => 'session', 'target' => $selectedSession->id, 'group' => $gKey]) }}"
                                        class="sn-ex-group-row-info"
                                    >
                                        <strong>{{ $gMeta['label'] }}</strong>
                                        <small>{{ $gMeta['desc'] }}</small>
                                    </a>

                                    <div class="sn-ex-group-row-actions">
                                        @if ($cnt > 0)
                                            <button
                                                type="button"
                                                class="sn-ex-count-pill"
                                                data-ex-open-list
                                                data-scope="session"
                                                data-target-id="{{ $selectedSession->id }}"
                                                data-group="{{ $gKey }}"
                                                data-group-label="{{ $gMeta['label'] }}"
                                                data-target-title="Buổi {{ $selectedSession->display_number }} · {{ $selectedSession->title }}"
                                                data-allow-all="{{ $gMeta['allow_all_types'] ? '1' : '0' }}"
                                                data-show-points="{{ $gKey === 'review' ? '1' : '0' }}"
                                            >
                                                <span data-group-count="{{ $gKey }}">{{ $cnt }}</span> câu
                                            </button>
                                        @else
                                            <span class="sn-ex-count-empty" data-group-count-empty="{{ $gKey }}">0 câu</span>
                                        @endif

                                        @unless ($isArchived)
                                            <button
                                                type="button"
                                                class="sn-ex-add-inline-btn"
                                                data-ex-open-picker
                                                data-scope="session"
                                                data-target-id="{{ $selectedSession->id }}"
                                                data-group="{{ $gKey }}"
                                                data-group-label="{{ $gMeta['label'] }}"
                                                data-target-title="Buổi {{ $selectedSession->display_number }} · {{ $selectedSession->title }}"
                                                data-allow-all="{{ $gMeta['allow_all_types'] ? '1' : '0' }}"
                                                data-show-points="{{ $gKey === 'review' ? '1' : '0' }}"
                                            >
                                                <i class="fa-solid fa-plus"></i> Thêm
                                            </button>
                                        @endunless
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </section>

                    {{-- Inline Question List for Selected Group --}}
                    <section class="sn-ex-card" id="snExInlineListCard">
                        <div class="sn-ex-card-head sn-ex-card-head--between">
                            <div>
                                <h3>{{ $activeGroupMeta['label'] }} · <span id="snExInlineCount">{{ count($activeQuestions) }}</span> câu</h3>
                                <p>Kéo biểu tượng 6 chấm để đổi thứ tự câu hỏi, hoặc bấm vào câu để chỉnh sửa / xem trước.</p>
                            </div>
                            @unless ($isArchived)
                                <button
                                    type="button"
                                    class="sn-ex-btn sn-ex-btn-blue"
                                    data-ex-open-picker
                                    data-scope="session"
                                    data-target-id="{{ $selectedSession->id }}"
                                    data-group="{{ $group }}"
                                    data-group-label="{{ $activeGroupMeta['label'] }}"
                                    data-target-title="Buổi {{ $selectedSession->display_number }} · {{ $selectedSession->title }}"
                                    data-allow-all="{{ $activeGroupMeta['allow_all_types'] ? '1' : '0' }}"
                                    data-show-points="{{ $group === 'review' ? '1' : '0' }}"
                                >
                                    <i class="fa-solid fa-plus"></i> Thêm câu hỏi
                                </button>
                            @endunless
                        </div>

                        <div id="snExInlineList" class="sn-ex-qlist" data-inline-scope="session" data-inline-target="{{ $selectedSession->id }}" data-inline-group="{{ $group }}" data-show-points="{{ $group === 'review' ? '1' : '0' }}"></div>
                    </section>
                @elseif ($isAssessmentMode && $selectedAssessment)
                    @php
                        $selIsExam = $selectedAssessment->isExam();
                        $selKindLabel = $selectedAssessment->assessmentKindLabel();
                    @endphp
                    <section class="sn-ex-card sn-ex-session-head-card">
                        <div>
                            <div class="sn-ex-badge-row">
                                <span class="sn-ex-kind-badge sn-ex-kind-badge--{{ $selIsExam ? 'exam' : 'test' }}">{{ $selKindLabel }}</span>
                                <span class="sn-ex-session-badge">{{ $selIsExam ? 'Hiển thị ở trang Bài thi' : 'Hiển thị trong màn Khóa học' }}</span>
                            </div>
                            <h2 class="sn-ex-session-title">{{ $selectedAssessment->title }}</h2>
                            <p class="sn-ex-session-obj">Thời lượng: {{ $selectedAssessment->durationLabel() }} · Kỳ: {{ $selectedAssessment->examTypeLabel() }} · Hỗ trợ chấm điểm riêng từng câu</p>
                        </div>
                        <div class="sn-ex-head-btn-group">
                            @unless ($isArchived)
                                <button
                                    type="button"
                                    class="sn-ex-btn sn-ex-btn-outline"
                                    data-ex-assessment-edit
                                    data-assessment-id="{{ $selectedAssessment->id }}"
                                    data-title="{{ $selectedAssessment->title }}"
                                    data-assessment-kind="{{ $selectedAssessment->assessmentKind() }}"
                                    data-exam-type="{{ $selectedAssessment->exam_type ?: 'midterm' }}"
                                    data-duration="{{ (int) ($selectedAssessment->duration_minutes ?? 60) }}"
                                    data-pass-score="{{ (int) ($selectedAssessment->pass_score ?? 50) }}"
                                    data-max-attempts="{{ (int) ($selectedAssessment->max_attempts ?? 1) }}"
                                >
                                    <i class="fa-regular fa-pen-to-square"></i> Sửa / Đổi phân loại
                                </button>
                            @endunless
                            <a class="sn-ex-link-soft" href="{{ route('admin.programs.assessments.show', [$selectedProgram->id, $selectedAssessment->id]) }}">
                                <i class="fa-solid fa-arrow-up-right-from-square"></i> Mở chi tiết
                            </a>
                        </div>
                    </section>

                    <section class="sn-ex-card" id="snExInlineListCard">
                        <div class="sn-ex-card-head sn-ex-card-head--between">
                            <div>
                                <h3>Danh sách câu hỏi · <span id="snExInlineCount">{{ count($activeQuestions) }}</span> câu</h3>
                                <p>Kéo để đổi thứ tự, bấm Sửa để mở trình soạn 13 dạng câu hỏi chuẩn Figma.</p>
                            </div>
                            @unless ($isArchived)
                                <button
                                    type="button"
                                    class="sn-ex-btn sn-ex-btn-blue"
                                    data-ex-open-picker
                                    data-scope="assessment"
                                    data-target-id="{{ $selectedAssessment->id }}"
                                    data-group="post_practice"
                                    data-group-label="{{ $selKindLabel }}"
                                    data-target-title="{{ $selectedAssessment->title }}"
                                    data-allow-all="1"
                                    data-show-points="1"
                                >
                                    <i class="fa-solid fa-plus"></i> Thêm câu hỏi
                                </button>
                            @endunless
                        </div>
                        <div id="snExInlineList" class="sn-ex-qlist" data-inline-scope="assessment" data-inline-target="{{ $selectedAssessment->id }}" data-inline-group="post_practice" data-show-points="1"></div>
                    </section>
                    <section class="sn-ex-card sn-ex-inline-editor" id="snExInlineEditorHost" hidden aria-live="polite">
                        <header class="sn-ex-inline-editor-head">
                            <div>
                                <h3 id="snExInlineEditorTitle"></h3>
                                <div id="snExInlineEditorSubtitle" class="sn-ex-drawer-subtitle"></div>
                            </div>
                            <div id="snExInlineEditorTabs" class="sn-ex-mode-tabs">
                                <button type="button" class="sn-ex-mode-tab is-active" data-ex-tab="edit">Soạn câu hỏi</button>
                                <button type="button" class="sn-ex-mode-tab" data-ex-tab="preview">Xem trước</button>
                            </div>
                        </header>
                        <div id="snExInlineEditorBody" class="sn-ex-inline-editor-body"></div>
                        <footer class="sn-ex-inline-editor-foot">
                            <div id="snExInlineFootStatus" class="sn-ex-foot-status"></div>
                            <div id="snExInlineFootActions" class="sn-ex-foot-actions"></div>
                        </footer>
                    </section>
                @elseif ($mode === 'review' && $selectedReview)
                    <section class="sn-ex-card sn-ex-session-head-card">
                        <div>
                            <span class="sn-ex-session-badge">Ôn tập kiến thức</span>
                            <h2 class="sn-ex-session-title">{{ $selectedReview->title }}</h2>
                            <p class="sn-ex-session-obj">Thời lượng: {{ $selectedReview->durationLabel() }}</p>
                        </div>
                        <a class="sn-ex-link-soft" href="{{ route('admin.programs.reviews.show', [$selectedProgram->id, $selectedReview->id]) }}">
                            <i class="fa-solid fa-arrow-up-right-from-square"></i> Mở chi tiết ôn tập
                        </a>
                    </section>

                    <section class="sn-ex-card" id="snExInlineListCard">
                        <div class="sn-ex-card-head sn-ex-card-head--between">
                            <div>
                                <h3>Câu hỏi ôn tập · <span id="snExInlineCount">{{ count($activeQuestions) }}</span> câu</h3>
                                <p>Kéo để đổi thứ tự, bấm Sửa để soạn câu hỏi và xem trước giao diện học viên.</p>
                            </div>
                            @unless ($isArchived)
                                <button
                                    type="button"
                                    class="sn-ex-btn sn-ex-btn-blue"
                                    data-ex-open-picker
                                    data-scope="review"
                                    data-target-id="{{ $selectedReview->id }}"
                                    data-group="post_practice"
                                    data-group-label="Ôn tập kiến thức"
                                    data-target-title="{{ $selectedReview->title }}"
                                    data-allow-all="1"
                                >
                                    <i class="fa-solid fa-plus"></i> Thêm câu hỏi
                                </button>
                            @endunless
                        </div>
                        <div id="snExInlineList" class="sn-ex-qlist" data-inline-scope="review" data-inline-target="{{ $selectedReview->id }}" data-inline-group="post_practice"></div>
                    </section>
                @else
                    <section class="sn-ex-card sn-ex-empty-card">
                        <div class="sn-ex-empty-ico"><i class="fa-solid fa-layer-group"></i></div>
                        <h3>
                            @if ($mode === 'exam')
                                Chương trình chưa có bài thi nào
                            @elseif ($mode === 'assessment')
                                Chương trình chưa có bài kiểm tra nào
                            @elseif ($mode === 'review')
                                Chương trình chưa có bài ôn tập nào
                            @else
                                Chương trình chưa có buổi học nào
                            @endif
                        </h3>
                        <p>
                            @if ($mode === 'exam')
                                Tạo mới bài thi (hiển thị tại trang Bài thi của học viên, tối đa {{ (int) ($maxExams ?? 3) }} bài/chương trình) ngay tại đây.
                            @elseif ($mode === 'assessment')
                                Tạo mới bài kiểm tra (hiển thị trong màn Khóa học của học viên) ngay tại đây.
                            @else
                                Mở trang Chương trình để tạo {{ $mode === 'review' ? 'bài ôn tập' : 'buổi học' }} đầu tiên.
                            @endif
                        </p>
                        @if ($mode === 'exam' && ! $isArchived)
                            <a href="{{ route('admin.programs.exams.page', ['id' => $selectedProgram->id, 'create' => 1]) }}" class="sn-ex-btn sn-ex-btn-primary" style="text-decoration:none;">
                                <i class="fa-solid fa-plus"></i> Tạo bài thi
                            </a>
                        @elseif ($mode === 'assessment' && ! $isArchived)
                            <button type="button" class="sn-ex-btn sn-ex-btn-primary" data-ex-assessment-new data-default-kind="test">
                                <i class="fa-solid fa-plus"></i> Tạo bài kiểm tra
                            </button>
                        @else
                            <a class="sn-ex-btn sn-ex-btn-primary" href="{{ route('admin.programs.show', ['id' => $selectedProgram->id, 'tab' => $isAssessmentMode ? 'assessments' : ($mode === 'review' ? 'reviews' : 'levels')]) }}">
                                <i class="fa-solid fa-plus"></i> Tạo trong Chương trình
                            </a>
                        @endif
                    </section>
                @endif
            </div>
        </div>
    @endif
</div>

@if ($selectedProgram && ! $isArchived)
    <div id="snExAssessmentModal" class="sn-ex-modal-overlay" hidden aria-hidden="true">
        <div class="sn-ex-modal-backdrop" data-ex-assess-close></div>
        <div class="sn-ex-modal sn-ex-modal--assessment" role="dialog" aria-modal="true" aria-labelledby="snExAssessModalTitle">
            <h3 id="snExAssessModalTitle" class="sn-ex-modal-title">Tạo bài kiểm tra / bài thi</h3>
            <p class="sn-ex-modal-desc">Chọn phân loại để quyết định bài hiển thị trong tab <strong>Bài kiểm tra</strong> (màn Khóa học) hay trang <strong>Bài thi</strong> (tối đa {{ (int) ($maxExams ?? 3) }} bài/chương trình).</p>

            <form id="snExAssessmentForm" class="sn-ex-assess-form">
                <input type="hidden" id="snExAssessId" value="">
                <div class="sn-ex-assess-field">
                    <label for="snExAssessKind">Phân loại hiển thị *</label>
                    <select id="snExAssessKind">
                        <option value="test">Bài kiểm tra (trong màn Khóa học · không giới hạn)</option>
                        <option value="exam">Bài thi (trang Bài thi · tối đa {{ (int) ($maxExams ?? 3) }} bài)</option>
                    </select>
                    <p id="snExAssessLimitWarn" class="sn-ex-assess-warn" hidden></p>
                </div>

                <div class="sn-ex-assess-field">
                    <label for="snExAssessTitle">Tên bài *</label>
                    <input type="text" id="snExAssessTitle" maxlength="255" placeholder="VD: Bài kiểm tra giữa kỳ" required>
                </div>

                <div class="sn-ex-assess-row2">
                    <div class="sn-ex-assess-field">
                        <label for="snExAssessType">Kỳ đánh giá</label>
                        <select id="snExAssessType">
                            @foreach (($examTypes ?? \App\Models\StudyProgramAssessment::EXAM_TYPES) as $tKey => $tLabel)
                                <option value="{{ $tKey }}">{{ $tLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sn-ex-assess-field">
                        <label for="snExAssessDuration">Thời lượng (phút) *</label>
                        <input type="number" id="snExAssessDuration" min="1" max="600" value="60" required>
                    </div>
                </div>

                <div class="sn-ex-assess-row2">
                    <div class="sn-ex-assess-field">
                        <label for="snExAssessPass">Điểm đạt (/100)</label>
                        <input type="number" id="snExAssessPass" min="0" max="100" value="50">
                    </div>
                    <div class="sn-ex-assess-field">
                        <label for="snExAssessAttempts">Số lần làm tối đa</label>
                        <select id="snExAssessAttempts">
                            <option value="1">1 lần</option>
                            <option value="2">2 lần</option>
                            <option value="3">3 lần</option>
                            <option value="0">Không giới hạn</option>
                        </select>
                    </div>
                </div>

                <div class="sn-ex-modal-actions">
                    <button type="button" class="sn-ex-btn sn-ex-btn-outline" data-ex-assess-close>Hủy</button>
                    <button type="submit" class="sn-ex-btn sn-ex-btn-primary" id="snExAssessSaveBtn">Tạo bài</button>
                </div>
            </form>
        </div>
    </div>
@endif

@include('admin.exercises.partials.studio-drawer')
@endsection

@push('scripts')
<script>
    window.SN_EXERCISE_INITIAL_QUESTIONS = @json($activeQuestions);
    window.SN_EXERCISE_INITIAL_META = {
        scope: @json($activeScope),
        targetId: {{ (int) $activeTargetId }},
        group: @json($group),
        groupLabel: @json($isAssessmentMode ? ($selectedAssessment?->assessmentKindLabel() ?? ($mode === 'exam' ? 'Bài thi' : 'Bài kiểm tra')) : ($mode === 'review' ? 'Ôn tập kiến thức' : $activeGroupMeta['label'])),
        targetTitle: @json($activeTargetTitle),
        archived: @json($isArchived),
        allowAll: @json($mode !== 'session' || $activeGroupMeta['allow_all_types']),
        showPoints: @json($isAssessmentMode || ($mode === 'session' && $group === 'review')),
    };
    window.SN_EXERCISE_ASSESSMENT_CONFIG = {
        programId: {{ (int) ($selectedProgram?->id ?? 0) }},
        saveUrl: @json(route('admin.exercises.assessments.save')),
        defaultKind: @json($mode === 'exam' ? 'exam' : 'test'),
        examCount: {{ (int) ($examCount ?? 0) }},
        maxExams: {{ (int) ($maxExams ?? 3) }},
        csrf: @json(csrf_token()),
    };
</script>
<script src="{{ asset('assets/js/admin-exercise-studio.js') }}?v=31"></script>
@endpush
