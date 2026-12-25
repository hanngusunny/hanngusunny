@extends('layouts.app', ['active' => 'grading'])

@php
    $gradingService = app(\App\Services\TeacherGradingService::class);
    $course = $course ?? null;
    $courseId = (int) ($courseId ?? 0);
    $courseLevelTitle = (string) ($courseLevelTitle ?? '');
    $activeTab = (string) ($activeTab ?? \App\Services\TeacherGradingService::TAB_ALL);
    $submissionDetail = is_array($submissionDetail ?? null) ? $submissionDetail : null;
    $pageItems = is_array($pageItems ?? null) ? $pageItems : [];
    $pagination = is_array($pagination ?? null) ? $pagination : [
        'total' => 0, 'per_page' => 8, 'current_page' => 1, 'last_page' => 1, 'from' => 0, 'to' => 0, 'pages' => [1],
    ];
    $search = (string) ($search ?? '');
    $statusFilter = (string) ($statusFilter ?? 'all');
    $timeFilter = (string) ($timeFilter ?? 'all');
    $dateFrom = (string) ($dateFrom ?? '');
    $dateTo = (string) ($dateTo ?? '');
    $scoreFilter = (string) ($scoreFilter ?? 'all');
    $lessonOptions = is_array($lessonOptions ?? null) ? $lessonOptions : [];
    $lessonFilter = (string) ($lessonFilter ?? 'all');
    $statusCounts = is_array($statusCounts ?? null) ? $statusCounts : [
        'all' => (int) ($pagination['total'] ?? 0), 'pending' => 0, 'draft' => 0, 'graded' => 0,
    ];
    $sort = (string) ($sort ?? 'priority');
    $filterQuery = is_array($filterQuery ?? null) ? $filterQuery : [];

    $contentTabs = [
        \App\Services\TeacherGradingService::TAB_ALL => 'Tất cả',
        \App\Services\TeacherGradingService::TAB_PRE => 'Trước buổi',
        \App\Services\TeacherGradingService::TAB_POST => 'Sau buổi',
        \App\Services\TeacherGradingService::TAB_KNOWLEDGE_REVIEW => 'Bài kiểm tra',
        \App\Services\TeacherGradingService::TAB_ASSESSMENT => 'Bài thi',
    ];

    $statusOptions = [
        'all' => 'Tất cả',
        'pending' => 'Chờ chấm',
        'draft' => 'Bản nháp',
        'graded' => 'Đã gửi kết quả',
    ];

    $timeOptions = [
        'all' => 'Tất cả',
        'today' => 'Hôm nay',
        '7d' => '7 ngày qua',
        '30d' => '30 ngày qua',
        'custom' => 'Tùy chọn',
    ];

    $scoreOptions = [
        'all' => 'Tất cả',
        'scored' => 'Đã có điểm',
        'unscored' => 'Chưa có điểm',
    ];

    $sortOptions = [
        'priority' => 'Ưu tiên chờ chấm',
        'newest' => 'Mới nhất',
        'oldest' => 'Cũ nhất',
        'name' => 'Tên A → Z',
        'name_desc' => 'Tên Z → A',
        'score_desc' => 'Điểm cao → thấp',
    ];

    $detailError = (bool) ($detailError ?? false);
    $scoreMatrix = is_array($scoreMatrix ?? null) ? $scoreMatrix : null;
    $chipBase = static fn (array $drop): string => $gradingService->pageUrl($courseId, $activeTab, '', array_diff_key($filterQuery, array_flip($drop)));

    $activeChips = [];
    if ($statusFilter !== 'all') {
        $activeChips[] = ['label' => $statusOptions[$statusFilter] ?? $statusFilter, 'url' => $chipBase(['trang_thai'])];
    }
    if ($timeFilter !== 'all' && isset($timeOptions[$timeFilter])) {
        $timeLabel = $timeOptions[$timeFilter];
        if ($timeFilter === 'custom') {
            $fmt = static fn (string $d): string => $d !== '' ? date('d/m/Y', strtotime($d)) : '…';
            $timeLabel = $fmt($dateFrom).' → '.$fmt($dateTo);
        }
        $activeChips[] = ['label' => $timeLabel, 'url' => $chipBase(['thoi_gian', 'tu_ngay', 'den_ngay'])];
    }
    if ($lessonFilter !== 'all' && isset($lessonOptions[$lessonFilter])) {
        $activeChips[] = ['label' => $lessonOptions[$lessonFilter], 'url' => $chipBase(['buoi_hoc'])];
    }
    if ($scoreFilter !== 'all') {
        $activeChips[] = ['label' => $scoreOptions[$scoreFilter] ?? $scoreFilter, 'url' => $chipBase(['diem'])];
    }
    if ($sort !== 'priority') {
        $activeChips[] = ['label' => $sortOptions[$sort] ?? $sort, 'url' => $chipBase(['sap_xep'])];
    }
    $activeFilterCount = count($activeChips);
    $hasActiveFilter = $activeFilterCount > 0;
@endphp

@section('title', 'Chấm điểm')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/session-quiz.css') }}?v=4">
@endpush

@push('styles-late')
    <link rel="stylesheet" href="{{ asset('assets/css/teacher-grading.css') }}?v=17">
@endpush

@section('content')
<div class="tg-page sn-tg-page">
    <section class="sn-tg-surface{{ $submissionDetail !== null ? ' sn-tg-surface--detail' : '' }}" aria-label="Chấm điểm bài nộp">
        @if ($detailError)
            {{-- Lỗi tải kết quả chấm điểm (#652:33294) --}}
            <div class="sn-tg-detail-back">
                <a class="sn-tg-back-pill" href="{{ $gradingService->pageUrl($courseId, $activeTab, '', $filterQuery) }}" aria-label="Quay lại danh sách bài nộp">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M15 5L8 12L15 19" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </a>
                <span>Danh sách bài nộp</span>
            </div>
            <div class="sn-tg-state">
                <span class="sn-tg-state-art" aria-hidden="true"><svg width="80" height="80" viewBox="0 0 80 80" fill="none"><circle cx="40" cy="40" r="40" fill="#E1ECFB"/><rect x="22" y="20" width="36" height="46" rx="8" fill="#fff"/><circle cx="40" cy="38" r="11" fill="#2A7BF6"/><path d="M35.5 33.5L44.5 42.5M44.5 33.5L35.5 42.5" stroke="#fff" stroke-width="2.4" stroke-linecap="round"/><rect x="31" y="56" width="18" height="3" rx="1.5" fill="#DCE4F0"/></svg></span>
                <strong class="sn-tg-state-title">Không tải được kết quả chấm điểm</strong>
                <p class="sn-tg-state-desc">Đã xảy ra lỗi khi tải bài chấm của học sinh. Kiểm tra kết nối và thử lại.</p>
                <button type="button" class="sn-tg-state-btn" onclick="window.location.reload()">Thử lại</button>
            </div>
        @elseif ($submissionDetail === null)
            {{-- Màn 1: Danh sách bài nộp (#636:53389) --}}
            <div class="sn-tg-top-row">
                <div class="sn-tg-top-spacer" aria-hidden="true"></div>

                <nav class="sn-tg-tabs" role="tablist" aria-label="Loại nội dung chấm điểm">
                    @foreach ($contentTabs as $tabKey => $tabLabel)
                        @php
                            $isTabActive = $activeTab === $tabKey;
                            $tabHref = $gradingService->pageUrl($courseId, $tabKey, '', $filterQuery);
                        @endphp
                        <a
                            class="sn-tg-tab{{ $isTabActive ? ' is-active' : '' }}"
                            href="{{ $tabHref }}"
                            role="tab"
                            aria-selected="{{ $isTabActive ? 'true' : 'false' }}"
                        >{{ $tabLabel }}</a>
                    @endforeach
                </nav>

                <div class="sn-tg-course-slot">
                    @include('teacher.partials.grading-courses', [
                        'courseId' => $courseId,
                        'courseLevelTitle' => $courseLevelTitle,
                        'activeTab' => $activeTab,
                        'selectedKey' => '',
                        'filterQuery' => $filterQuery,
                        'courseSummaries' => $courseSummaries ?? [],
                        'gradingService' => $gradingService,
                    ])
                </div>
            </div>

            <div class="sn-tg-search-row">
                <form class="sn-tg-search-form" method="get" action="{{ route('teacher.grading') }}" role="search">
                    @if ($courseId > 0)
                        <input type="hidden" name="khoa" value="{{ $courseId }}">
                    @endif
                    @if ($activeTab !== \App\Services\TeacherGradingService::TAB_ALL)
                        <input type="hidden" name="muc" value="{{ $activeTab }}">
                    @endif
                    @if ($statusFilter !== 'all')
                        <input type="hidden" name="trang_thai" value="{{ $statusFilter }}">
                    @endif
                    @if ($timeFilter !== 'all')
                        <input type="hidden" name="thoi_gian" value="{{ $timeFilter }}">
                    @endif
                    @if ($lessonFilter !== 'all')
                        <input type="hidden" name="buoi_hoc" value="{{ $lessonFilter }}">
                    @endif
                    @if ($scoreFilter !== 'all')
                        <input type="hidden" name="diem" value="{{ $scoreFilter }}">
                    @endif
                    @if ($sort !== 'priority')
                        <input type="hidden" name="sap_xep" value="{{ $sort }}">
                    @endif

                    <span class="sn-tg-search-icon" aria-hidden="true">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none">
                            <circle cx="11.5" cy="11.5" r="8.5" stroke="currentColor" stroke-width="1.8"/>
                            <path d="M21 21L18.2 18.2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                        </svg>
                    </span>
                    <input
                        type="search"
                        class="sn-tg-search-input sn-search-input-bare"
                        name="q"
                        value="{{ $search }}"
                        placeholder="Tìm kiếm học viên"
                        aria-label="Tìm kiếm học viên"
                        autocomplete="off"
                    >
                    @if ($search !== '')
                        <a
                            class="sn-tg-search-clear"
                            href="{{ $gradingService->pageUrl($courseId, $activeTab, '', array_diff_key($filterQuery, ['q' => true])) }}"
                            aria-label="Xóa từ khóa tìm kiếm"
                            title="Xóa tìm kiếm"
                        >
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle cx="12" cy="12" r="9.25" stroke="currentColor" stroke-width="1.6"/>
                                <path d="M9.17 14.83L14.83 9.17M14.83 14.83L9.17 9.17" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </a>
                    @endif
                </form>

                <div class="sn-tg-filter-wrap">
                    <button
                        type="button"
                        class="sn-tg-filter-btn{{ $hasActiveFilter ? ' has-active' : '' }}"
                        id="snTgFilterToggle"
                        aria-haspopup="true"
                        aria-expanded="false"
                        aria-controls="snTgFilterMenu"
                        aria-label="Lọc và sắp xếp bài nộp"
                        title="Lọc & sắp xếp"
                    >
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M8.16 6.65H15.83C16.47 6.65 16.99 7.17 16.99 7.81V9.09C16.99 9.56 16.7 10.14 16.41 10.43L13.91 12.64C13.56 12.93 13.33 13.51 13.33 13.98V16.48C13.33 16.83 13.1 17.29 12.81 17.47L12 17.98C11.24 18.45 10.2 17.92 10.2 16.99V13.91C10.2 13.5 9.97 12.98 9.73 12.69L7.52 10.36C7.23 10.07 7 9.55 7 9.2V7.87C7 7.17 7.52 6.65 8.16 6.65Z" stroke="currentColor" stroke-width="1.6" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M9 22H15C20 22 22 20 22 15V9C22 4 20 2 15 2H9C4 2 2 4 2 9V15C2 20 4 22 9 22Z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                        @if ($hasActiveFilter)
                            <span class="sn-tg-filter-badge" aria-label="{{ $activeFilterCount }} bộ lọc đang áp dụng">{{ $activeFilterCount }}</span>
                        @endif
                    </button>

                    <div class="sn-tg-filter-menu sn-tg-filter-menu--panel" id="snTgFilterMenu" role="dialog" aria-label="Bộ lọc bài nộp" hidden>
                        <form method="get" action="{{ route('teacher.grading') }}" id="snTgFilterForm">
                            @if ($courseId > 0)
                                <input type="hidden" name="khoa" value="{{ $courseId }}">
                            @endif
                            @if ($activeTab !== \App\Services\TeacherGradingService::TAB_ALL)
                                <input type="hidden" name="muc" value="{{ $activeTab }}">
                            @endif
                            @if ($search !== '')
                                <input type="hidden" name="q" value="{{ $search }}">
                            @endif

                            <div class="sn-tg-filter-head">
                                <div class="sn-tg-filter-head-left">
                                    <svg class="sn-tg-filter-head-icon" width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                        <path d="M5.4 2.1H18.6C19.7 2.1 20.6 3 20.6 4.1V6.3C20.6 7.1 20.1 8.1 19.6 8.6L15.3 12.4C14.7 12.9 14.3 13.9 14.3 14.7V19C14.3 19.6 13.9 20.4 13.4 20.7L12 21.6C10.7 22.4 8.9 21.5 8.9 19.9V14.6C8.9 13.9 8.5 13 8.1 12.5L4.3 8.5C3.8 8 3.4 7.1 3.4 6.5V4.2C3.4 3 4.3 2.1 5.4 2.1Z" stroke="currentColor" stroke-width="1.8" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round"/>
                                    </svg>
                                    <strong>Bộ lọc</strong>
                                    <span class="sn-tg-filter-head-pill" id="snTgFilterHeadCount" @if ($activeFilterCount === 0) hidden @endif>{{ $activeFilterCount }} bộ lọc đang chọn</span>
                                </div>
                                <button type="button" class="sn-tg-filter-close" aria-label="Đóng bộ lọc" onclick="document.getElementById('snTgFilterMenu').hidden = true; document.getElementById('snTgFilterToggle')?.setAttribute('aria-expanded', 'false');">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                        <path d="M18 6L6 18M6 6L18 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                    </svg>
                                </button>
                            </div>

                            <div class="sn-tg-filter-body">
                            <div class="sn-tg-filter-group">
                                <span class="sn-tg-filter-label">Trạng thái chấm</span>
                                <div class="sn-tg-filter-chips">
                                    @foreach ($statusOptions as $stKey => $stLabel)
                                        <label class="sn-tg-fchip{{ $statusFilter === $stKey ? ' is-selected' : '' }}">
                                            <input type="radio" name="trang_thai" value="{{ $stKey }}" @checked($statusFilter === $stKey)>
                                            <span class="sn-tg-foption-radio" aria-hidden="true"></span>
                                            <span class="sn-tg-foption-text">{{ $stLabel }}</span>
                                            <em>{{ (int) ($statusCounts[$stKey] ?? 0) }}</em>
                                        </label>
                                    @endforeach
                                </div>
                            </div>

                            <div class="sn-tg-filter-group">
                                <span class="sn-tg-filter-label">Thời gian nộp</span>
                                <div class="sn-tg-filter-chips">
                                    @foreach ($timeOptions as $tmKey => $tmLabel)
                                        <label class="sn-tg-fchip{{ $timeFilter === $tmKey ? ' is-selected' : '' }}">
                                            <input type="radio" name="thoi_gian" value="{{ $tmKey }}" @checked($timeFilter === $tmKey)>
                                            <span>{{ $tmLabel }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                <div class="sn-tg-filter-dates" id="snTgFilterDates" @if ($timeFilter !== 'custom') hidden @endif>
                                    <label>Từ ngày<input type="date" name="tu_ngay" value="{{ $dateFrom }}"></label>
                                    <label>Đến ngày<input type="date" name="den_ngay" value="{{ $dateTo }}"></label>
                                </div>
                            </div>

                            <div class="sn-tg-filter-group">
                                <label class="sn-tg-filter-label" for="snTgFilterLesson">Buổi học</label>
                                <select class="sn-tg-filter-select" id="snTgFilterLesson" name="buoi_hoc">
                                    <option value="all">Tất cả buổi học</option>
                                    @foreach ($lessonOptions as $lsKey => $lsLabel)
                                        <option value="{{ $lsKey }}" @selected($lessonFilter === (string) $lsKey)>{{ $lsLabel }}</option>
                                    @endforeach
                                </select>
                            </div>

                            @if (! in_array($activeTab, [\App\Services\TeacherGradingService::TAB_PRE, \App\Services\TeacherGradingService::TAB_POST], true))
                                <div class="sn-tg-filter-group">
                                    <span class="sn-tg-filter-label">Điểm</span>
                                    <div class="sn-tg-filter-chips">
                                        @foreach ($scoreOptions as $scKey => $scLabel)
                                            <label class="sn-tg-fchip{{ $scoreFilter === $scKey ? ' is-selected' : '' }}">
                                                <input type="radio" name="diem" value="{{ $scKey }}" @checked($scoreFilter === $scKey)>
                                                <span>{{ $scLabel }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            <div class="sn-tg-filter-group">
                                <span class="sn-tg-filter-label">Sắp xếp theo</span>
                                <div class="sn-tg-filter-chips">
                                    @foreach ($sortOptions as $soKey => $soLabel)
                                        <label class="sn-tg-fchip{{ $sort === $soKey ? ' is-selected' : '' }}">
                                            <input type="radio" name="sap_xep" value="{{ $soKey }}" @checked($sort === $soKey)>
                                            <span>{{ $soLabel }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                            </div>

                            <div class="sn-tg-filter-foot">
                                <a
                                    class="sn-tg-filter-clear"
                                    href="{{ $gradingService->pageUrl($courseId, $activeTab, '', $search !== '' ? ['q' => $search] : []) }}"
                                >Xóa bộ lọc</a>
                                <button type="submit" class="sn-tg-filter-apply">Áp dụng · {{ (int) ($pagination['total'] ?? 0) }} bài nộp</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            @if ($hasActiveFilter)
                <div class="sn-tg-active-bar" aria-label="Bộ lọc đang áp dụng">
                    <span class="sn-tg-active-label">Đang lọc:</span>
                    <div class="sn-tg-active-chips">
                        @foreach ($activeChips as $chip)
                            <span class="sn-tg-active-chip">
                                {{ $chip['label'] }}
                                <a class="sn-tg-active-chip-x" href="{{ $chip['url'] }}" aria-label="Bỏ lọc {{ $chip['label'] }}">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M18 6L6 18M6 6L18 18" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                                </a>
                            </span>
                        @endforeach
                    </div>
                    <a class="sn-tg-active-clear" href="{{ $gradingService->pageUrl($courseId, $activeTab, '', $search !== '' ? ['q' => $search] : []) }}">Xóa bộ lọc</a>
                    <span class="sn-tg-active-count">{{ (int) ($pagination['total'] ?? 0) }} bài nộp</span>
                </div>
            @endif

            <div class="sn-tg-list-shell">
                @if ($scoreMatrix !== null)
                    {{-- Bảng điểm theo bài (#2724:33729 · #2729:33550) --}}
                    @php
                        $mx = $scoreMatrix;
                        $mxPg = $mx['pagination'];
                        $mxCols = $mx['columns'];
                    @endphp
                    @if ($mxCols === [] || $mx['rows'] === [])
                        <div class="sn-tg-state sn-tg-state--inline">
                            <strong class="sn-tg-state-title">
                                @if ($mxCols === [])
                                    Khóa học chưa có {{ $mx['unit_label'] }} nào
                                @else
                                    Không tìm thấy học sinh phù hợp
                                @endif
                            </strong>
                            <p class="sn-tg-state-desc">
                                @if ($mxCols === [])
                                    Khi chương trình gắn {{ $mx['unit_label'] }} cho khóa này, bảng điểm sẽ hiển thị tại đây.
                                @else
                                    Thử đổi từ khóa tìm kiếm.
                                @endif
                            </p>
                        </div>
                    @else
                        <div class="sn-tg-matrix-wrap">
                            <table class="sn-tg-matrix">
                                <thead>
                                    <tr>
                                        <th class="sn-tg-matrix-student">Học sinh</th>
                                        @foreach ($mxCols as $col)
                                            <th title="{{ $col['title'] }}">{{ $col['label'] }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($mx['rows'] as $stu)
                                        <tr>
                                            <th scope="row" class="sn-tg-matrix-student">
                                                <span class="sn-tg-avatar sn-tg-avatar--{{ $stu['tone'] }}">
                                                    @if (is_string($stu['avatar']) && $stu['avatar'] !== '')
                                                        <img src="{{ $stu['avatar'] }}" alt="{{ $stu['name'] }}" loading="lazy">
                                                    @else
                                                        <span>{{ $stu['initials'] }}</span>
                                                    @endif
                                                </span>
                                                <span class="sn-tg-matrix-ident">
                                                    <strong>{{ $stu['name'] }}</strong>
                                                    <small>{{ $stu['subtitle'] }}</small>
                                                </span>
                                            </th>
                                            @foreach ($mxCols as $col)
                                                @php $cell = $stu['cells'][$col['id']] ?? null; @endphp
                                                <td>
                                                    @if ($cell === null)
                                                        <span class="sn-tg-cell-empty">—</span>
                                                    @elseif ($cell['status'] === 'graded')
                                                        <a class="sn-tg-cell-score" href="{{ $cell['url'] }}">{{ $cell['text'] }}</a>
                                                    @elseif ($cell['status'] === 'draft')
                                                        <span class="sn-tg-cell-draft">Bản nháp</span>
                                                    @else
                                                        <a class="sn-tg-cell-grade" href="{{ $cell['url'] }}">Chấm điểm</a>
                                                    @endif
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    <div class="sn-tg-pagination">
                        <span class="sn-tg-page-summary">Hiển thị {{ $mxPg['from'] }}–{{ $mxPg['to'] }} / {{ $mxPg['total'] }} học sinh · {{ count($mxCols) }} {{ $mx['unit_label'] }}</span>
                        @if ($mxPg['last_page'] > 1)
                            <nav class="sn-tg-page-controls" aria-label="Phân trang bảng điểm">
                                @php $mxCur = (int) $mxPg['current_page']; @endphp
                                @if ($mxCur > 1)
                                    <a class="sn-tg-page-btn" href="{{ $gradingService->pageUrl($courseId, $activeTab, '', array_merge($filterQuery, ['page' => $mxCur - 1])) }}" aria-label="Trang trước">‹</a>
                                @else
                                    <span class="sn-tg-page-btn is-disabled" aria-disabled="true">‹</span>
                                @endif
                                @foreach ($mxPg['pages'] as $pItem)
                                    @if ($pItem === '...')
                                        <span class="sn-tg-page-btn is-ellipsis" aria-hidden="true">…</span>
                                    @elseif ((int) $pItem === $mxCur)
                                        <span class="sn-tg-page-btn is-active" aria-current="page">{{ (int) $pItem }}</span>
                                    @else
                                        <a class="sn-tg-page-btn" href="{{ $gradingService->pageUrl($courseId, $activeTab, '', array_merge($filterQuery, ['page' => (int) $pItem])) }}">{{ (int) $pItem }}</a>
                                    @endif
                                @endforeach
                                @if ($mxCur < $mxPg['last_page'])
                                    <a class="sn-tg-page-btn" href="{{ $gradingService->pageUrl($courseId, $activeTab, '', array_merge($filterQuery, ['page' => $mxCur + 1])) }}" aria-label="Trang sau">›</a>
                                @else
                                    <span class="sn-tg-page-btn is-disabled" aria-disabled="true">›</span>
                                @endif
                            </nav>
                        @endif
                    </div>
                @else
                @if ($pageItems === [])
                    <div class="sn-tg-state sn-tg-state--inline">
                        <span class="sn-tg-state-art" aria-hidden="true"><svg width="80" height="80" viewBox="0 0 80 80" fill="none"><circle cx="40" cy="40" r="40" fill="#E1ECFB"/><rect x="22" y="20" width="36" height="46" rx="8" fill="#fff"/><circle cx="40" cy="38" r="11" fill="#2A7BF6"/><path d="M35.5 33.5L44.5 42.5M44.5 33.5L35.5 42.5" stroke="#fff" stroke-width="2.4" stroke-linecap="round"/><rect x="31" y="56" width="18" height="3" rx="1.5" fill="#DCE4F0"/></svg></span>
                        <strong class="sn-tg-state-title">
                            @if ($search !== '' || $hasActiveFilter)
                                Không có bài nộp phù hợp
                            @else
                                Chưa có bài nộp nào trong mục này
                            @endif
                        </strong>
                        <p class="sn-tg-state-desc">
                            @if ($search !== '' || $hasActiveFilter)
                                Không có bài nộp nào khớp bộ lọc hiện tại. Thử mở rộng thời gian nộp hoặc xóa bớt bộ lọc.
                            @else
                                Khi học viên hoàn thành bài tập hoặc bài thi của khóa này, bài nộp sẽ hiển thị tại đây.
                            @endif
                        </p>
                        @if ($search !== '' || $hasActiveFilter)
                            <a class="sn-tg-empty-reset" href="{{ $gradingService->pageUrl($courseId, $activeTab) }}">Xem tất cả bài nộp</a>
                        @endif
                    </div>
                @else
                    <div class="sn-tg-list" role="list">
                        @foreach ($pageItems as $row)
                            @php
                                $rowAvatar = $row['student_avatar'] ?? null;
                                $rowInitials = (string) ($row['student_initials'] ?? 'HV');
                                $rowTone = (string) ($row['avatar_tone'] ?? 'orange');
                                $rowName = (string) ($row['student_name'] ?? 'Học viên');
                                $rowSubtitle = (string) ($row['subtitle'] ?? ($row['course_title'] ?? ''));
                                $rowType = (string) ($row['content_type_label'] ?? '');
                                $rowStatus = (string) ($row['status'] ?? 'pending');
                                $rowStatusLabel = (string) ($row['status_label'] ?? 'Chờ chấm');
                                $isPassFailRow = ! empty($row['is_pass_fail_only']) || ($row['source'] ?? '') === 'session';
                                $rowScore = (string) ($row['score_display'] ?? '—');
                                $rowUrl = (string) ($row['detail_url'] ?? '#');
                                $isMutedScore = $rowScore === '—' || $rowScore === '';
                            @endphp
                            <a class="sn-tg-row" href="{{ $rowUrl }}" role="listitem">
                                <span class="sn-tg-avatar sn-tg-avatar--{{ $rowTone }}">
                                    @if (is_string($rowAvatar) && $rowAvatar !== '')
                                        <img src="{{ $rowAvatar }}" alt="{{ $rowName }}" loading="lazy">
                                    @else
                                        <span>{{ $rowInitials }}</span>
                                    @endif
                                </span>

                                <div class="sn-tg-row-main">
                                    <div class="sn-tg-row-ident">
                                        <strong class="sn-tg-row-name">{{ $rowName }}</strong>
                                        @if ($rowSubtitle !== '')
                                            <span class="sn-tg-row-sub">{{ $rowSubtitle }}</span>
                                        @endif
                                    </div>
                                    @if ($rowType !== '')
                                        <span class="sn-tg-type-pill">{{ $rowType }}</span>
                                    @endif
                                </div>

                                <div class="sn-tg-row-right">
                                    <span class="sn-tg-status-pill sn-tg-status-pill--{{ $rowStatus }}">{{ $rowStatusLabel }}</span>
                                    @if (! $isPassFailRow)
                                        <span class="sn-tg-score{{ $isMutedScore ? ' is-muted' : '' }}">{{ $rowScore }}</span>
                                    @endif
                                </div>
                            </a>
                        @endforeach
                    </div>
                @endif

                @php
                    $curPage = (int) ($pagination['current_page'] ?? 1);
                    $lastPage = (int) ($pagination['last_page'] ?? 1);
                    $totalRows = (int) ($pagination['total'] ?? 0);
                    $fromRow = (int) ($pagination['from'] ?? 0);
                    $toRow = (int) ($pagination['to'] ?? 0);
                    $pageWindow = is_array($pagination['pages'] ?? null) ? $pagination['pages'] : [1];
                @endphp
                <div class="sn-tg-pagination">
                    <span class="sn-tg-page-summary">
                        @if ($totalRows > 0)
                            Hiển thị {{ $fromRow }}–{{ $toRow }} / {{ $totalRows }} bài nộp
                        @else
                            Hiển thị 0 bài nộp
                        @endif
                    </span>

                    @if ($lastPage > 1)
                        <nav class="sn-tg-page-controls" aria-label="Phân trang danh sách bài nộp">
                            @if ($curPage > 1)
                                <a
                                    class="sn-tg-page-btn"
                                    href="{{ $gradingService->pageUrl($courseId, $activeTab, '', array_merge($filterQuery, ['page' => $curPage - 1])) }}"
                                    aria-label="Trang trước"
                                >
                                    <svg width="18" height="18" viewBox="0 0 18 18" fill="none" aria-hidden="true">
                                        <path d="M11.25 13.5L6.75 9L11.25 4.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                    </svg>
                                </a>
                            @else
                                <span class="sn-tg-page-btn is-disabled" aria-disabled="true">
                                    <svg width="18" height="18" viewBox="0 0 18 18" fill="none" aria-hidden="true">
                                        <path d="M11.25 13.5L6.75 9L11.25 4.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                    </svg>
                                </span>
                            @endif

                            @foreach ($pageWindow as $pItem)
                                @if ($pItem === '...')
                                    <span class="sn-tg-page-btn is-ellipsis" aria-hidden="true">…</span>
                                @elseif ((int) $pItem === $curPage)
                                    <span class="sn-tg-page-btn is-active" aria-current="page">{{ (int) $pItem }}</span>
                                @else
                                    <a
                                        class="sn-tg-page-btn"
                                        href="{{ $gradingService->pageUrl($courseId, $activeTab, '', array_merge($filterQuery, ['page' => (int) $pItem])) }}"
                                    >{{ (int) $pItem }}</a>
                                @endif
                            @endforeach

                            @if ($curPage < $lastPage)
                                <a
                                    class="sn-tg-page-btn"
                                    href="{{ $gradingService->pageUrl($courseId, $activeTab, '', array_merge($filterQuery, ['page' => $curPage + 1])) }}"
                                    aria-label="Trang sau"
                                >
                                    <svg width="18" height="18" viewBox="0 0 18 18" fill="none" aria-hidden="true">
                                        <path d="M6.75 13.5L11.25 9L6.75 4.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                    </svg>
                                </a>
                            @else
                                <span class="sn-tg-page-btn is-disabled" aria-disabled="true">
                                    <svg width="18" height="18" viewBox="0 0 18 18" fill="none" aria-hidden="true">
                                        <path d="M6.75 13.5L11.25 9L6.75 4.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                    </svg>
                                </span>
                            @endif
                        </nav>
                    @endif
                </div>
                @endif
            </div>
        @elseif (! empty($submissionDetail['is_read_only']))
            {{-- Màn 3: Xem chi tiết kết quả đã chấm — Chỉ xem (#652:29958) --}}
            @include('teacher.partials.grading-submission-view', [
                'detail' => $submissionDetail,
                'activeTab' => $activeTab,
                'gradingService' => $gradingService,
            ])
        @else
            {{-- Màn 2: Chấm bài — 2 tab Chấm tay & Tự động (#909:123422 & #909:122552) --}}
            @include('teacher.partials.grading-submission-edit', [
                'detail' => $submissionDetail,
                'activeTab' => $activeTab,
                'gradingService' => $gradingService,
            ])
        @endif
    </section>
</div>
@endsection

@push('scripts')
    <script>
        document.body.dataset.tinymceBase = @json(asset('assets/tinymce'));
    </script>
    <script src="{{ asset('assets/tinymce/tinymce.min.js') }}"></script>
    <script src="{{ asset('assets/js/assessment-comment-editor.js') }}?v=2"></script>
    <script src="{{ asset('assets/js/session-phat-am.js') }}?v=5"></script>
    <script src="{{ asset('assets/js/teacher-grading.js') }}?v={{ @filemtime(public_path('assets/js/teacher-grading.js')) }}"></script>
@endpush
