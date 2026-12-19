@extends('layouts.app', ['active' => 'activity'])

@section('title', 'Lịch sử hoạt động')

@push('styles-late')
    <link rel="stylesheet" href="{{ asset('assets/css/admin-activity-figma.css') }}?v={{ @filemtime(public_path('assets/css/admin-activity-figma.css')) }}">
@endpush

@php
    $totalCount = $paginator->total();
    $firstItem = $paginator->firstItem() ?? 0;
    $lastItem = $paginator->lastItem() ?? 0;
    $currentRoute = route($tabs[$activeTab]['route_name']);

    $selectedRoleLabel = $roleOptions[$filters['role']] ?? 'Tất cả vai trò';
    $selectedProgramLabel = 'Tất cả khóa học';
    $selectedClassLabel = 'Tất cả lớp';
    if ((int) ($filters['program_id'] ?? 0) > 0) {
        foreach ($programs ?? [] as $program) {
            if ((int) $program['id'] === (int) $filters['program_id']) {
                $selectedProgramLabel = $program['title'];
                break;
            }
        }
    }
    if ((int) ($filters['course_id'] ?? 0) > 0) {
        foreach ($courses as $c) {
            if ((int) $c['id'] === (int) $filters['course_id']) {
                $selectedClassLabel = $c['title'];
                break;
            }
        }
    }

    $pageConfig = [
        'activeTab' => $activeTab,
        'routes' => [
            'accessDetailBase' => url('lich-su-hoat-dong/truy-cap'),
            'commentDetail' => route('activity-comments.detail'),
            'feedbackDetailBase' => url('lich-su-hoat-dong/nhan-xet-hoc-vien'),
            'attendanceDetailBase' => url('lich-su-hoat-dong/check-diem-danh/buoi'),
        ],
    ];
@endphp

@section('content')
<div class="act-page" id="act-app" data-active-tab="{{ $activeTab }}">
    <section class="act-card">
        {{-- 4 Segmented Pill Tabs --}}
        <nav class="act-tabs" aria-label="Danh mục lịch sử hoạt động">
            @foreach ($tabs as $tabKey => $tab)
                @php
                    $tabHref = route($tab['route_name'], array_filter([
                        'week' => $filters['week'],
                    ]));
                @endphp
                <a
                    href="{{ $tabHref }}"
                    class="act-tab {{ $activeTab === $tabKey ? 'is-active' : '' }}"
                    aria-current="{{ $activeTab === $tabKey ? 'page' : 'false' }}"
                >
                    <span>{{ $tab['label'] }}</span>
                </a>
            @endforeach
        </nav>

        {{-- Inner Surface --}}
        <div class="act-surface">
            {{-- Filter Toolbar --}}
            <form method="get" action="{{ $currentRoute }}" class="act-toolbar {{ $activeTab !== 'access' ? 'act-toolbar--course-class' : '' }}" id="act-filter-form">
                <input type="hidden" name="week" value="{{ $filters['week'] }}" id="act-week-input">
                @if ($activeTab === 'access')
                    <input type="hidden" name="role" value="{{ $filters['role'] }}" id="act-role-input">
                @else
                    <input type="hidden" name="program_id" value="{{ $filters['program_id'] ?: '' }}" id="act-program-input">
                    <input type="hidden" name="course_id" value="{{ $filters['course_id'] ?: '' }}" id="act-course-input">
                @endif

                {{-- Search --}}
                <div class="act-search-box {{ $filters['q'] !== '' ? 'has-value' : '' }}">
                    <span class="act-search-ico" aria-hidden="true">
                        <img src="{{ asset('assets/images/admin-member-search.svg') }}" width="24" height="24" alt="">
                    </span>
                    <input
                        type="text"
                        name="q"
                        id="act-search-input"
                        class="act-search-input"
                        value="{{ $filters['q'] }}"
                        placeholder="{{ $searchPlaceholder }}"
                        aria-label="{{ $searchPlaceholder }}"
                        autocomplete="off"
                    >
                    <button
                        type="button"
                        class="act-search-clear"
                        id="act-search-clear"
                        aria-label="Xóa từ khóa tìm kiếm"
                        @if ($filters['q'] === '') hidden @endif
                    >
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="9"/>
                            <line x1="15" y1="9" x2="9" y2="15"/>
                            <line x1="9" y1="9" x2="15" y2="15"/>
                        </svg>
                    </button>
                </div>

                {{-- Filter 2: Role on Access, Program and Class on other tabs --}}
                @if ($activeTab === 'access')
                    <div class="act-dropdown-wrap" data-act-dropdown="role">
                        <button type="button" class="act-filter-pill" data-act-dropdown-trigger="role" aria-expanded="false">
                            <span class="act-filter-text">
                                <span class="act-filter-caption">Vai trò</span>
                                <span class="act-filter-value">{{ $selectedRoleLabel }}</span>
                            </span>
                            <span class="act-filter-chevron" aria-hidden="true">
                                <img src="{{ asset('assets/images/admin-member-chevron.svg') }}" width="14" height="8" alt="">
                            </span>
                        </button>
                        <div class="act-popover act-popover--list" data-act-dropdown-menu="role" hidden>
                            @foreach ($roleOptions as $rKey => $rLabel)
                                @php $isSel = $filters['role'] === $rKey; @endphp
                                <button
                                    type="button"
                                    class="act-popover-item {{ $isSel ? 'is-selected' : '' }}"
                                    data-act-pick-role="{{ $rKey }}"
                                >
                                    <span>{{ $rLabel }}</span>
                                    @if ($isSel)
                                        <span class="act-check-circle" aria-hidden="true">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                                <circle cx="12" cy="12" r="9"/>
                                                <polyline points="8.5 12.2 11 14.8 15.8 9.6"/>
                                            </svg>
                                        </span>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    </div>
                @else
                    <div class="act-dropdown-wrap" data-act-dropdown="program">
                        <button type="button" class="act-filter-pill act-filter-pill--course" data-act-dropdown-trigger="program" aria-expanded="false">
                            <span class="act-filter-text">
                                <span class="act-filter-caption">Khóa học</span>
                                <span class="act-filter-value">{{ $selectedProgramLabel }}</span>
                            </span>
                            <span class="act-filter-chevron" aria-hidden="true">
                                <img src="{{ asset('assets/images/admin-member-chevron.svg') }}" width="14" height="8" alt="">
                            </span>
                        </button>
                        <div class="act-popover act-popover--courses" data-act-dropdown-menu="program" hidden>
                            <button
                                type="button"
                                class="act-popover-item {{ (int) $filters['program_id'] === 0 ? 'is-selected' : '' }}"
                                data-act-pick-program=""
                            >
                                <span>Tất cả khóa học</span>
                                @if ((int) $filters['program_id'] === 0)
                                    <span class="act-check-circle" aria-hidden="true">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                            <circle cx="12" cy="12" r="9"/>
                                            <polyline points="8.5 12.2 11 14.8 15.8 9.6"/>
                                        </svg>
                                    </span>
                                @endif
                            </button>
                            @foreach ($programs ?? [] as $program)
                                @php $isSel = (int) $filters['program_id'] === (int) $program['id']; @endphp
                                <button
                                    type="button"
                                    class="act-popover-item {{ $isSel ? 'is-selected' : '' }}"
                                    data-act-pick-program="{{ $program['id'] }}"
                                >
                                    <span class="act-course-item-label">{{ $program['title'] }}</span>
                                    @if ($isSel)
                                        <span class="act-check-circle" aria-hidden="true">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                                <circle cx="12" cy="12" r="9"/>
                                                <polyline points="8.5 12.2 11 14.8 15.8 9.6"/>
                                            </svg>
                                        </span>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <div class="act-dropdown-wrap" data-act-dropdown="class">
                        <button type="button" class="act-filter-pill act-filter-pill--course" data-act-dropdown-trigger="class" aria-expanded="false">
                            <span class="act-filter-text">
                                <span class="act-filter-caption">Lớp học</span>
                                <span class="act-filter-value">{{ $selectedClassLabel }}</span>
                            </span>
                            <span class="act-filter-chevron" aria-hidden="true">
                                <img src="{{ asset('assets/images/admin-member-chevron.svg') }}" width="14" height="8" alt="">
                            </span>
                        </button>
                        <div class="act-popover act-popover--courses" data-act-dropdown-menu="class" hidden>
                            <button
                                type="button"
                                class="act-popover-item {{ (int) $filters['course_id'] === 0 ? 'is-selected' : '' }}"
                                data-act-pick-course=""
                            >
                                <span>Tất cả lớp</span>
                                @if ((int) $filters['course_id'] === 0)
                                    <span class="act-check-circle" aria-hidden="true">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                            <circle cx="12" cy="12" r="9"/>
                                            <polyline points="8.5 12.2 11 14.8 15.8 9.6"/>
                                        </svg>
                                    </span>
                                @endif
                            </button>
                            @foreach ($courses as $c)
                                @php $isSel = (int) $filters['course_id'] === (int) $c['id']; @endphp
                                <button
                                    type="button"
                                    class="act-popover-item {{ $isSel ? 'is-selected' : '' }}"
                                    data-act-pick-course="{{ $c['id'] }}"
                                >
                                    <span class="act-course-item-label">{{ $c['title'] }}</span>
                                    @if ($isSel)
                                        <span class="act-check-circle" aria-hidden="true">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                                <circle cx="12" cy="12" r="9"/>
                                                <polyline points="8.5 12.2 11 14.8 15.8 9.6"/>
                                            </svg>
                                        </span>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- Week selector --}}
                <div class="act-dropdown-wrap" data-act-dropdown="week">
                    <button type="button" class="act-filter-pill act-filter-pill--week" data-act-dropdown-trigger="week" aria-expanded="false">
                        <span class="act-filter-text">
                            <span class="act-filter-caption">{{ $selectedWeek['caption'] }}</span>
                            <span class="act-filter-value">{{ $selectedWeek['short_label'] }}</span>
                        </span>
                        <span class="act-filter-chevron" aria-hidden="true">
                            <img src="{{ asset('assets/images/admin-member-chevron.svg') }}" width="14" height="8" alt="">
                        </span>
                    </button>
                    <div class="act-popover act-popover--week" data-act-dropdown-menu="week" hidden>
                        <div class="act-popover-head">Chọn tuần</div>
                        <div class="act-week-list">
                            @foreach ($weekOptions as $wk)
                                @php $isCurSel = $wk['key'] === $selectedWeek['key']; @endphp
                                <button
                                    type="button"
                                    class="act-week-item {{ $isCurSel ? 'is-selected' : '' }}"
                                    data-act-pick-week="{{ $wk['key'] }}"
                                >
                                    <span class="act-week-item-sub">Tuần {{ $wk['week_num'] }}/{{ $wk['year'] }}</span>
                                    <span class="act-week-item-main">{{ $wk['picker_label'] }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>
            </form>

            <div class="act-results" id="act-results" aria-busy="false">
            {{-- Summary Line --}}
            <div class="act-count-line" role="status">
                <span>{{ $countSummary }}</span>
            </div>

            {{-- Data Table OR Empty State --}}
            @if ($totalCount === 0)
                <div class="act-empty-state">
                    <div class="act-empty-ico" aria-hidden="true">
                        <svg width="100" height="100" viewBox="0 0 80 80" fill="none">
                            <circle cx="40" cy="40" r="40" fill="#E8EFF9"/>
                            <path d="M27 25C27 22.8 28.8 21 31 21H45L53 29V55C53 57.2 51.2 59 49 59H31C28.8 59 27 57.2 27 55V25Z" fill="#FFFFFF"/>
                            <path d="M33 49H47M33 53H42" stroke="#E4E8ED" stroke-width="2.4" stroke-linecap="round"/>
                            <circle cx="40" cy="37" r="10" fill="#0D99FF"/>
                            <path d="M36.5 33.5L43.5 40.5M43.5 33.5L36.5 40.5" stroke="#FFFFFF" stroke-width="2.4" stroke-linecap="round"/>
                        </svg>
                    </div>
                    <h2 class="act-empty-title">{{ $emptyTitle }}</h2>
                    <p class="act-empty-desc">{{ $emptyDesc }}</p>
                </div>
            @elseif ($activeTab === 'access')
                {{-- TAB 1 TABLE: Lịch sử truy cập --}}
                <div class="act-table-wrap">
                    <table class="act-table">
                        <thead>
                            <tr>
                                <th>Tài khoản</th>
                                <th>Vai trò</th>
                                <th>Hoạt động</th>
                                <th>Thời gian</th>
                                <th class="is-action">Hành động</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $r)
                                <tr class="act-clickable-row" tabindex="0" data-act-open-access="{{ $r['session_id'] }}">
                                    <td>
                                        <div class="act-user-cell">
                                            @if ($r['avatar_url'])
                                                <img src="{{ $r['avatar_url'] }}" alt="{{ $r['full_name'] }}" class="act-avatar act-avatar--img" data-avatar-fallback="{{ $r['initials'] }}" data-avatar-tone="{{ $r['avatar_tone'] }}">
                                            @else
                                                <span class="act-avatar act-avatar--{{ $r['avatar_tone'] }}">{{ $r['initials'] }}</span>
                                            @endif
                                            <span class="act-user-name">{{ $r['full_name'] }}</span>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="act-pill act-pill--role-{{ $r['role_group'] }}">{{ $r['role_label'] }}</span>
                                    </td>
                                    <td>
                                        <span class="act-pill {{ $r['action_type'] === 'login' ? 'act-pill--login' : 'act-pill--logout' }}">
                                            {{ $r['action_label'] }}
                                        </span>
                                    </td>
                                    <td>
                                        <span class="act-cell-text">{{ $r['time_label'] }}</span>
                                    </td>
                                    <td class="is-action">
                                        <button type="button" class="act-link-btn" data-act-open-access="{{ $r['session_id'] }}">Xem</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @elseif ($activeTab === 'comments')
                {{-- TAB 2 TABLE: Nhận xét giáo viên --}}
                <div class="act-table-wrap">
                    <table class="act-table act-table--comments">
                        <thead>
                            <tr>
                                <th>Giáo viên</th>
                                <th>Học sinh</th>
                                <th>Loại</th>
                                <th>Nội dung</th>
                                <th>Ngày</th>
                                <th class="is-action"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $r)
                                <tr class="act-clickable-row" tabindex="0" data-act-open-comment-kind="{{ $r['kind'] }}" data-act-open-comment-id="{{ $r['id'] }}">
                                    <td>
                                        <div class="act-user-cell">
                                            @if ($r['teacher_avatar'])
                                                <img src="{{ $r['teacher_avatar'] }}" alt="{{ $r['teacher_name'] }}" class="act-avatar act-avatar--img" data-avatar-fallback="{{ $r['teacher_initials'] }}" data-avatar-tone="{{ $r['teacher_tone'] }}">
                                            @else
                                                <span class="act-avatar act-avatar--{{ $r['teacher_tone'] }}">{{ $r['teacher_initials'] }}</span>
                                            @endif
                                            <span class="act-user-name">{{ $r['teacher_name'] }}</span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="act-user-cell">
                                            @if ($r['student_avatar'])
                                                <img src="{{ $r['student_avatar'] }}" alt="{{ $r['student_name'] }}" class="act-avatar act-avatar--img" data-avatar-fallback="{{ $r['student_initials'] }}" data-avatar-tone="{{ $r['student_tone'] }}">
                                            @else
                                                <span class="act-avatar act-avatar--{{ $r['student_tone'] }}">{{ $r['student_initials'] }}</span>
                                            @endif
                                            <div class="act-user-stack">
                                                <span class="act-user-name">{{ $r['student_name'] }}</span>
                                                @if ($r['student_code'])
                                                    <span class="act-user-sub">{{ $r['student_code'] }}</span>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="act-pill act-pill--neutral">{{ $r['type_label'] }}</span>
                                    </td>
                                    <td class="act-content-cell">
                                        <span class="act-ellipsis">{{ $r['content'] }}</span>
                                    </td>
                                    <td>
                                        <span class="act-cell-text">{{ $r['date_label'] }}</span>
                                    </td>
                                    <td class="is-action">
                                        <button type="button" class="act-link-btn" data-act-open-comment-kind="{{ $r['kind'] }}" data-act-open-comment-id="{{ $r['id'] }}">Xem</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @elseif ($activeTab === 'reflections')
                {{-- TAB 3 TABLE: Phản hồi học sinh --}}
                <div class="act-table-wrap">
                    <table class="act-table">
                        <thead>
                            <tr>
                                <th>Học sinh</th>
                                <th>Khóa học</th>
                                <th>Nội dung phản hồi</th>
                                <th>Ngày</th>
                                <th class="is-action">Hành động</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $r)
                                <tr class="act-clickable-row" tabindex="0" data-act-open-feedback="{{ $r['id'] }}">
                                    <td>
                                        <div class="act-user-cell">
                                            @if ($r['avatar_url'])
                                                <img src="{{ $r['avatar_url'] }}" alt="{{ $r['student_name'] }}" class="act-avatar act-avatar--img" data-avatar-fallback="{{ $r['initials'] }}" data-avatar-tone="{{ $r['avatar_tone'] }}">
                                            @else
                                                <span class="act-avatar act-avatar--{{ $r['avatar_tone'] }}">{{ $r['initials'] }}</span>
                                            @endif
                                            <span class="act-user-name">{{ $r['student_name'] }}</span>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="act-cell-text">{{ $r['course_title'] }}</span>
                                    </td>
                                    <td class="act-content-cell">
                                        <span class="act-ellipsis">{{ $r['content'] }}</span>
                                    </td>
                                    <td>
                                        <span class="act-cell-text">{{ $r['date_label'] }}</span>
                                    </td>
                                    <td class="is-action">
                                        <button type="button" class="act-link-btn" data-act-open-feedback="{{ $r['id'] }}">Xem</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @elseif ($activeTab === 'attendance')
                {{-- TAB 4 TABLE: Điểm danh --}}
                <div class="act-table-wrap">
                    <table class="act-table act-table--attendance">
                        <thead>
                            <tr>
                                <th>Khóa học</th>
                                <th>Buổi</th>
                                <th>Thời gian</th>
                                <th>Có mặt</th>
                                <th>Vắng</th>
                                <th>Đi muộn</th>
                                <th>Giáo viên điểm danh</th>
                                <th class="is-action">Hành động</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $r)
                                <tr class="act-clickable-row" tabindex="0" data-act-open-attendance="{{ $r['session_id'] }}">
                                    <td>
                                        <span class="act-user-name">{{ $r['course_title'] }}</span>
                                    </td>
                                    <td>
                                        <span class="act-cell-text">{{ $r['session_label'] }}</span>
                                    </td>
                                    <td>
                                        <span class="act-cell-text">{{ $r['time_label'] }}</span>
                                    </td>
                                    <td>
                                        <span class="act-pill act-pill--present">{{ $r['present_count'] }} học sinh</span>
                                    </td>
                                    <td>
                                        <span class="act-count-pill {{ $r['absent_count'] > 0 ? 'is-absent' : 'is-zero' }}">
                                            {{ $r['absent_count'] }}
                                        </span>
                                    </td>
                                    <td>
                                        <span class="act-count-pill {{ $r['late_count'] > 0 ? 'is-late' : 'is-zero' }}">
                                            {{ $r['late_count'] }}
                                        </span>
                                    </td>
                                    <td>
                                        <span class="act-cell-text">{{ $r['teacher_name'] }}</span>
                                    </td>
                                    <td class="is-action">
                                        <button type="button" class="act-link-btn" data-act-open-attendance="{{ $r['session_id'] }}">Xem</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            {{-- Pagination --}}
            @if ($totalCount > 0)
                <div class="act-pagination-bar">
                    <span class="act-pagination-summary">
                        Hiển thị {{ $firstItem }}–{{ $lastItem }} / {{ $totalCount }} {{ $unitLabel }}
                    </span>

                    @php
                        $currentPage = $paginator->currentPage();
                        $lastPage = max(1, $paginator->lastPage());
                        $visiblePages = $lastPage <= 5
                            ? range(1, $lastPage)
                            : ($currentPage <= 3
                                ? [1, 2, 3, $lastPage]
                                : ($currentPage >= $lastPage - 2
                                    ? [1, $lastPage - 2, $lastPage - 1, $lastPage]
                                    : [1, $currentPage - 1, $currentPage, $currentPage + 1, $lastPage]));
                        $previousPage = null;
                    @endphp
                    <nav class="act-pagination" aria-label="Phân trang lịch sử hoạt động">
                        @if ($paginator->onFirstPage())
                            <span class="act-page-btn is-disabled" aria-disabled="true">
                                <img src="{{ asset('assets/images/admin-member-page-prev.svg') }}" width="18" height="18" alt="">
                            </span>
                        @else
                            <a href="{{ $paginator->previousPageUrl() }}" class="act-page-btn" aria-label="Trang trước">
                                <img src="{{ asset('assets/images/admin-member-page-prev.svg') }}" width="18" height="18" alt="">
                            </a>
                        @endif

                        @foreach ($visiblePages as $p)
                            @if (isset($previousPage) && $p > $previousPage + 1)
                                <span class="act-page-btn act-page-dots" aria-hidden="true">…</span>
                            @endif
                            @if ($p === $currentPage)
                                <span class="act-page-btn is-active" aria-current="page">{{ $p }}</span>
                            @else
                                <a href="{{ $paginator->url($p) }}" class="act-page-btn">{{ $p }}</a>
                            @endif
                            @php $previousPage = $p; @endphp
                        @endforeach

                        @if ($paginator->hasMorePages())
                            <a href="{{ $paginator->nextPageUrl() }}" class="act-page-btn" aria-label="Trang sau">
                                <img src="{{ asset('assets/images/admin-member-page-next.svg') }}" width="18" height="18" alt="">
                            </a>
                        @else
                            <span class="act-page-btn is-disabled" aria-disabled="true">
                                <img src="{{ asset('assets/images/admin-member-page-next.svg') }}" width="18" height="18" alt="">
                            </span>
                        @endif
                    </nav>
                </div>
            @endif
            </div>
        </div>
    </section>
</div>

@include('activity_logs.partials.figma-drawers')

<script id="act-page-config" type="application/json">@json($pageConfig)</script>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/admin-activity-figma.js') }}?v=5"></script>
@endpush
