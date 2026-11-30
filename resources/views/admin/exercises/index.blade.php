@extends('layouts.app', ['active' => 'exercises'])

@section('title', 'Nhập bài tập')

@push('styles-late')
    <link rel="stylesheet" href="{{ asset('assets/css/admin-exercise-studio.css') }}?v=1">
@endpush

@php
    $isArchived = (bool) ($selectedProgram?->isArchived() ?? false);
    $activeScope = $mode;
    $activeTargetId = match ($mode) {
        'assessment' => (int) ($selectedAssessment?->id ?? 0),
        'review' => (int) ($selectedReview?->id ?? 0),
        default => (int) ($selectedSession?->id ?? 0),
    };
    $activeTargetTitle = match ($mode) {
        'assessment' => (string) ($selectedAssessment?->title ?? ''),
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
        {{-- Mode Tabs (Buổi học / Bài thi / Ôn tập KT) --}}
        <nav class="sn-ex-scope-bar" aria-label="Phạm vi nhập bài tập">
            <a href="{{ route('admin.exercises.index', ['program' => $selectedProgram->id, 'mode' => 'session']) }}" class="sn-ex-scope-pill{{ $mode === 'session' ? ' is-active' : '' }}">
                <i class="fa-solid fa-chalkboard"></i> Bài tập buổi học
                <span class="sn-ex-scope-count">{{ $sessions->count() }}</span>
            </a>
            <a href="{{ route('admin.exercises.index', ['program' => $selectedProgram->id, 'mode' => 'assessment']) }}" class="sn-ex-scope-pill{{ $mode === 'assessment' ? ' is-active' : '' }}">
                <i class="fa-solid fa-file-pen"></i> Bài thi chương trình
                <span class="sn-ex-scope-count">{{ $assessments->count() }}</span>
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
                        placeholder="{{ $mode === 'session' ? 'Tìm buổi hoặc tên bài...' : ($mode === 'assessment' ? 'Tìm bài thi...' : 'Tìm bài ôn tập...') }}"
                    >
                </div>

                <div class="sn-ex-nav-head">
                    <strong>{{ $selectedProgram->title }}</strong>
                    <span>
                        @if ($mode === 'session')
                            {{ $sessions->count() }} buổi
                        @elseif ($mode === 'assessment')
                            {{ $assessments->count() }} bài thi
                        @else
                            {{ $reviews->count() }} bài ôn
                        @endif
                    </span>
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
                    @elseif ($mode === 'assessment')
                        @forelse ($assessments as $idx => $a)
                            @php $isOn = $selectedAssessment && (int) $selectedAssessment->id === (int) $a->id; @endphp
                            <a
                                href="{{ route('admin.exercises.index', ['program' => $selectedProgram->id, 'mode' => 'assessment', 'target' => $a->id]) }}"
                                class="sn-ex-nav-item{{ $isOn ? ' is-active' : '' }}"
                                data-nav-search="{{ mb_strtolower($a->title) }}"
                            >
                                <span class="sn-ex-nav-num">{{ $idx + 1 }}</span>
                                <span class="sn-ex-nav-text">
                                    <strong>{{ $a->title }}</strong>
                                    <small>{{ (int) ($a->questions_count ?? 0) }} câu · {{ $a->durationLabel() }}</small>
                                </span>
                            </a>
                        @empty
                            <div class="sn-ex-nav-empty">Chưa có bài thi nào trong chương trình.</div>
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
                                >
                                    <i class="fa-solid fa-plus"></i> Thêm câu hỏi
                                </button>
                            @endunless
                        </div>

                        <div id="snExInlineList" class="sn-ex-qlist" data-inline-scope="session" data-inline-target="{{ $selectedSession->id }}" data-inline-group="{{ $group }}"></div>
                    </section>
                @elseif ($mode === 'assessment' && $selectedAssessment)
                    <section class="sn-ex-card sn-ex-session-head-card">
                        <div>
                            <span class="sn-ex-session-badge">Bài thi chương trình</span>
                            <h2 class="sn-ex-session-title">{{ $selectedAssessment->title }}</h2>
                            <p class="sn-ex-session-obj">Thời lượng: {{ $selectedAssessment->durationLabel() }} · Hỗ trợ chấm điểm riêng từng câu</p>
                        </div>
                        <a class="sn-ex-link-soft" href="{{ route('admin.programs.assessments.show', [$selectedProgram->id, $selectedAssessment->id]) }}">
                            <i class="fa-solid fa-arrow-up-right-from-square"></i> Mở chi tiết bài thi
                        </a>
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
                                    data-group-label="Bài thi"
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
                            @if ($mode === 'assessment')
                                Chương trình chưa có bài thi nào
                            @elseif ($mode === 'review')
                                Chương trình chưa có bài ôn tập nào
                            @else
                                Chương trình chưa có buổi học nào
                            @endif
                        </h3>
                        <p>Mở trang Chương trình để tạo {{ $mode === 'assessment' ? 'bài thi' : ($mode === 'review' ? 'bài ôn tập' : 'buổi học') }} đầu tiên.</p>
                        <a class="sn-ex-btn sn-ex-btn-primary" href="{{ route('admin.programs.show', ['id' => $selectedProgram->id, 'tab' => $mode === 'assessment' ? 'assessments' : ($mode === 'review' ? 'reviews' : 'levels')]) }}">
                            <i class="fa-solid fa-plus"></i> Tạo trong Chương trình
                        </a>
                    </section>
                @endif
            </div>
        </div>
    @endif
</div>

@include('admin.exercises.partials.studio-drawer')
@endsection

@push('scripts')
<script>
    window.SN_EXERCISE_INITIAL_QUESTIONS = @json($activeQuestions);
    window.SN_EXERCISE_INITIAL_META = {
        scope: @json($activeScope),
        targetId: {{ (int) $activeTargetId }},
        group: @json($group),
        groupLabel: @json($mode === 'assessment' ? 'Bài thi' : ($mode === 'review' ? 'Ôn tập kiến thức' : $activeGroupMeta['label'])),
        targetTitle: @json($activeTargetTitle),
        archived: @json($isArchived),
        allowAll: @json($mode !== 'session' || $activeGroupMeta['allow_all_types']),
        showPoints: @json($mode === 'assessment'),
    };
</script>
<script src="{{ asset('assets/js/admin-exercise-studio.js') }}?v=1"></script>
@endpush
