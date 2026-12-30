@extends('layouts.app', ['active' => 'members'])

@section('title', 'Thành viên')

@push('styles-late')
    <link rel="stylesheet" href="{{ asset('assets/css/admin-members-figma.css') }}?v={{ @filemtime(public_path('assets/css/admin-members-figma.css')) }}">
@endpush

@php
    $statusLabels = [
        '' => 'Tất cả',
        'active' => 'Hoạt động',
        'inactive' => 'Ngưng hoạt động',
    ];
    $currentStatusLabel = $statusLabels[$filters['status']] ?? 'Tất cả';
    $totalCount = $users->total();
    $firstItem = $users->firstItem() ?? 0;
    $lastItem = $users->lastItem() ?? 0;

    $canManageMembers = isset($canManageMembers) ? (bool) $canManageMembers : (auth()->user()?->canAdmin(\App\Support\AdminPermission::MEMBERS_MANAGE) === true);
    $isFullAdmin = isset($isFullAdmin) ? (bool) $isFullAdmin : (auth()->user()?->isFullAdmin() === true);
    $adminRoleDescriptions = [
        \App\Support\UserRole::ADMIN => \App\Support\AdminPermission::roleDescription(\App\Support\UserRole::ADMIN),
        \App\Support\UserRole::MANAGER_TEACHER => \App\Support\AdminPermission::roleDescription(\App\Support\UserRole::MANAGER_TEACHER),
        \App\Support\UserRole::SALE => \App\Support\AdminPermission::roleDescription(\App\Support\UserRole::SALE),
        \App\Support\UserRole::ACCOUNTANT => \App\Support\AdminPermission::roleDescription(\App\Support\UserRole::ACCOUNTANT),
    ];

    $pageConfig = [
        'activeTab' => $activeTab,
        'defaultRole' => $tabMeta['default_role'],
        'createTitle' => $tabMeta['create_title'],
        'currentWeek' => $selectedWeek['key'],
        'nextStudentCode' => $nextStudentCode,
        'canManageMembers' => $canManageMembers,
        'isFullAdmin' => $isFullAdmin,
        'adminRoleDescriptions' => $adminRoleDescriptions,
        'csrf' => csrf_token(),
        'routes' => [
            'index' => route('admin.users.index'),
            'store' => route('admin.users.store'),
            'updateBase' => url('nguoi-dung/update'),
            'deleteBase' => url('nguoi-dung/delete'),
            'toggleBase' => url('nguoi-dung'),
            'teacherDetailBase' => url('nguoi-dung/giao-vien'),
        ],
        'weekOptions' => $weekOptions,
        'activeCourses' => $activeCourses,
        'initialToast' => session('member_toast') ?: null,
        'initialError' => ! session('error') && $errors->any() ? $errors->first() : null,
    ];
@endphp

@section('content')
<div class="mb-page" id="mb-app" data-active-tab="{{ $activeTab }}">
    <section class="mb-card">
        {{-- Header --}}
        <header class="mb-header">
            <div class="mb-header-text">
                <h1 class="mb-title">Thành viên</h1>
                <p class="mb-subtitle">{{ $tabMeta['subtitle'] }}</p>
            </div>
            @if ($canManageMembers)
                <button type="button" class="mb-btn mb-btn--primary" data-mb-open-create>
                    {{ $tabMeta['create_title'] }}
                </button>
            @endif
        </header>

        {{-- 3 Role Tabs --}}
        @unless ($activeTab === 'teacher' && $totalCount === 0)
        <nav class="mb-role-tabs" aria-label="Phân loại vai trò thành viên">
            @foreach ($tabs as $tabKey => $tab)
                @php
                    $tabUrl = route('admin.users.index', array_filter([
                        'tab' => $tabKey,
                        'week' => $filters['week'],
                    ]));
                @endphp
                <a
                    href="{{ $tabUrl }}"
                    class="mb-role-tab {{ $activeTab === $tabKey ? 'is-active' : '' }}"
                    aria-current="{{ $activeTab === $tabKey ? 'page' : 'false' }}"
                >
                    <span>{{ $tab['label'] }}</span>
                </a>
            @endforeach
        </nav>
        @endunless

        @if ($activeTab === 'teacher' && $totalCount === 0)
            <section class="mb-overview" aria-label="Tổng quan thành viên">
                <article class="mb-overview-card">
                    <span class="mb-overview-icon"><i class="fa-solid fa-users" aria-hidden="true"></i></span>
                    <span class="mb-overview-copy">
                        <span class="mb-overview-label">Tổng thành viên</span>
                        <span class="mb-overview-sub">Toàn bộ tài khoản</span>
                    </span>
                    <strong class="mb-overview-value">{{ $memberOverview['total'] }}</strong>
                </article>
                <article class="mb-overview-card">
                    <span class="mb-overview-icon"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i></span>
                    <span class="mb-overview-copy">
                        <span class="mb-overview-label">Quản trị viên</span>
                        <span class="mb-overview-sub">Có quyền admin</span>
                    </span>
                    <strong class="mb-overview-value">{{ $memberOverview['admins'] }}</strong>
                </article>
                <article class="mb-overview-card">
                    <span class="mb-overview-icon"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></span>
                    <span class="mb-overview-copy">
                        <span class="mb-overview-label">Đang hoạt động</span>
                        <span class="mb-overview-sub">Tài khoản mở</span>
                    </span>
                    <strong class="mb-overview-value">{{ $memberOverview['active'] }}</strong>
                </article>
                <article class="mb-overview-card">
                    <span class="mb-overview-icon"><i class="fa-regular fa-clock" aria-hidden="true"></i></span>
                    <span class="mb-overview-copy">
                        <span class="mb-overview-label">Mới trong tháng</span>
                        <span class="mb-overview-sub">{{ $memberOverview['month'] }}</span>
                    </span>
                    <strong class="mb-overview-value">{{ $memberOverview['new'] }}</strong>
                </article>
            </section>
        @endif
        {{-- Main Filter + Table Surface --}}
        <div class="mb-surface {{ $activeTab === 'teacher' && $totalCount === 0 ? 'mb-surface--empty-teacher' : '' }}">
            @if ($activeTab === 'teacher' && $totalCount === 0)
                <p class="mb-teacher-filter-title">Title</p>
            @endif
            {{-- Filter Toolbar --}}
            <form
                method="get"
                action="{{ route('admin.users.index') }}"
                class="mb-toolbar {{ $activeTab === 'teacher' && $totalCount === 0 ? 'mb-toolbar--empty-teacher' : '' }}"
                id="mb-filter-form"
            >
                <input type="hidden" name="tab" value="{{ $activeTab }}">
                <input type="hidden" name="status" value="{{ $filters['status'] }}" id="mb-status-input">
                <input type="hidden" name="week" value="{{ $filters['week'] }}" id="mb-week-input">

                {{-- Search --}}
                <div class="mb-search-box {{ $filters['search'] !== '' ? 'has-value' : '' }}" id="mb-search-box">
                    <span class="mb-search-ico" aria-hidden="true">
                        @if ($activeTab === 'teacher' && $totalCount === 0)
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.79 19.79 0 0 1 2.12 4.2 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.12.9.34 1.78.65 2.62a2 2 0 0 1-.45 2.11L8.04 9.72a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.84.31 1.72.53 2.62.65a2 2 0 0 1 1.96 2.27z"/>
                            </svg>
                        @else
                            <img src="{{ asset('assets/images/admin-member-search.svg') }}" width="24" height="24" alt="">
                        @endif
                    </span>
                    <input
                        type="search"
                        name="q"
                        id="mb-search-input"
                        class="mb-search-input sn-search-input-bare"
                        value="{{ $filters['search'] }}"
                        placeholder="{{ $tabMeta['search_placeholder'] }}"
                        autocomplete="off"
                    >
                    <button
                        type="button"
                        class="mb-search-clear"
                        id="mb-search-clear"
                        aria-label="Xóa từ khóa tìm kiếm"
                        @if ($filters['search'] === '') hidden @endif
                    >
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="9"/>
                            <line x1="15" y1="9" x2="9" y2="15"/>
                            <line x1="9" y1="9" x2="15" y2="15"/>
                        </svg>
                    </button>
                </div>

                @if ($activeTab === 'teacher' && $totalCount === 0)
                    <div class="mb-dropdown-wrap mb-dropdown-wrap--static-role" role="group" aria-label="Vai trò: Giáo viên">
                        <div class="mb-filter-pill mb-filter-pill--role">
                            <span class="mb-filter-pill-text">
                                <span class="mb-filter-caption">Vai trò</span>
                                <span class="mb-filter-value">Giáo viên</span>
                            </span>
                            <span class="mb-filter-chevron" aria-hidden="true"><img src="{{ asset('assets/images/admin-member-chevron.svg') }}" width="13.5" height="7.29289" alt=""></span>
                        </div>
                    </div>
                @endif
                {{-- Status Popover Dropdown --}}
                <div class="mb-dropdown-wrap" data-mb-dropdown="status">
                    <button type="button" class="mb-filter-pill" data-mb-dropdown-trigger="status" aria-expanded="false">
                        <span class="mb-filter-pill-text">
                            <span class="mb-filter-caption">Trạng thái</span>
                            <span class="mb-filter-value">{{ $currentStatusLabel }}</span>
                        </span>
                        <span class="mb-filter-chevron" aria-hidden="true"><img src="{{ asset('assets/images/admin-member-chevron.svg') }}" width="13.5" height="7.29289" alt=""></span>
                    </button>
                    <div class="mb-popover mb-popover--status" data-mb-dropdown-menu="status" hidden>
                        @foreach ($statusLabels as $stKey => $stLabel)
                            <button
                                type="button"
                                class="mb-popover-item {{ $filters['status'] === $stKey ? 'is-selected' : '' }}"
                                data-mb-pick-status="{{ $stKey }}"
                            >
                                <span>{{ $stLabel }}</span>
                                @if ($filters['status'] === $stKey)
                                    <i class="fa-solid fa-check" aria-hidden="true"></i>
                                @endif
                            </button>
                        @endforeach
                    </div>
                </div>

                {{-- Week Popover Dropdown --}}
                <div class="mb-dropdown-wrap" data-mb-dropdown="week">
                    <button type="button" class="mb-filter-pill mb-filter-pill--week" data-mb-dropdown-trigger="week" aria-expanded="false">
                        <span class="mb-filter-pill-text">
                            <span class="mb-filter-caption">{{ $selectedWeek['caption'] }}</span>
                            <span class="mb-filter-value">{{ $selectedWeek['short_label'] }}</span>
                        </span>
                        <span class="mb-filter-chevron" aria-hidden="true"><img src="{{ asset('assets/images/admin-member-chevron.svg') }}" width="13.5" height="7.29289" alt=""></span>
                    </button>
                    <div class="mb-popover mb-popover--week" data-mb-dropdown-menu="week" hidden>
                        <div class="mb-popover-head">Danh sách tuần</div>
                        <div class="mb-week-list">
                            @foreach ($weekOptions as $wk)
                                <button
                                    type="button"
                                    class="mb-week-item {{ $wk['key'] === $selectedWeek['key'] ? 'is-selected' : '' }}"
                                    data-mb-pick-week="{{ $wk['key'] }}"
                                >
                                    <span class="mb-week-item-sub">
                                        Tuần{{ $wk['is_current'] ? ' · Hiện tại' : '' }}
                                    </span>
                                    <span class="mb-week-item-main">
                                        {{ $wk['is_current'] ? "Tuần {$wk['week_num']} ({$wk['range_short']})" : $wk['full_label'] }}
                                    </span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>
            </form>
            @if ($activeTab === 'teacher' && $totalCount === 0)
                <p class="mb-teacher-filter-hint">Hint text</p>
            @endif

            {{-- Result Counter --}}
            <div class="mb-count-line">
                @if ($activeTab === 'teacher' && $totalCount > 0)
                    <span>{{ $totalCount }} giáo viên · {{ $selectedWeek['summary_suffix'] }}</span>
                @else
                    <span>{{ $totalCount }} {{ $tabMeta['unit'] }}</span>
                @endif
            </div>

            @if ($totalCount === 0 && $activeTab !== 'teacher')
                </div>
            @endif

            {{-- Table or Empty State --}}
            @if ($totalCount === 0)
                <div class="mb-empty-state {{ $activeTab === 'teacher' ? 'mb-empty-state--teacher' : '' }}">
                    <img
                        src="{{ asset('assets/images/classroom-empty-state.svg') }}"
                        alt=""
                        width="100"
                        height="100"
                        class="mb-empty-ico"
                    >
                    <div class="mb-empty-copy">
                        <h2 class="mb-empty-title">{{ $tabMeta['empty_title'] }}</h2>
                        <p class="mb-empty-desc">
                            @if ($filters['search'] !== '')
                                @if ($activeTab === 'teacher')
                                    Không có giáo viên nào khớp với “{{ $filters['search'] }}”. Thử tìm theo SĐT, email hoặc kiểm tra bộ lọc Trạng thái và Tuần.
                                @else
                                    Không có {{ $tabMeta['unit'] }} nào khớp với “{{ $filters['search'] }}”. Thử tìm theo SĐT, email hoặc kiểm tra bộ lọc Trạng thái và Tuần.
                                @endif
                            @else
                                Chưa có {{ $tabMeta['unit'] }} nào phù hợp với bộ lọc hiện tại.
                            @endif
                        </p>
                    </div>
                </div>
            @elseif ($activeTab === 'teacher')
                {{-- TEACHER TABLE (5 Columns — Weekly Quality View) --}}
                <div class="mb-table-wrap">
                    <table class="mb-table mb-table--teacher">
                        <thead>
                            <tr>
                                <th>Giáo viên</th>
                                <th class="is-num">Bài đã đánh giá</th>
                                <th class="is-num">Số khóa đang dạy</th>
                                <th class="is-num">Bài kiểm tra đã chấm</th>
                                <th class="is-action">Hành động</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($users as $teacher)
                                @php
                                    $m = $teacherMetrics[$teacher->id] ?? ['evaluated' => 0, 'active_courses' => 0, 'assessments_graded' => 0];
                                    $tone = $memberService->avatarTone((int) $teacher->id);
                                    $teacherCourseIds = $teacherCourseIdsMap[$teacher->id] ?? [];
                                @endphp
                                <tr
                                    class="mb-teacher-row"
                                    data-mb-view-teacher="{{ $teacher->id }}"
                                    data-course-ids="{{ implode(',', $teacherCourseIds) }}"
                                >
                                    <td>
                                        <div class="mb-user-cell">
                                            @if ($teacher->avatarUrl())
                                                <img src="{{ $teacher->avatarUrl() }}" alt="{{ $teacher->name }}" class="mb-avatar mb-avatar--img">
                                            @else
                                                <span class="mb-avatar mb-avatar--{{ $tone }}">{{ $teacher->initials }}</span>
                                            @endif
                                            <div class="mb-user-meta">
                                                <div class="mb-user-name-row">
                                                    <span class="mb-user-name">{{ $teacher->full_name ?: $teacher->username }}</span>
                                                    @if ($teacher->role === \App\Support\UserRole::LECTURER)
                                                        <span class="mb-mini-pill">Giảng viên</span>
                                                    @endif
                                                    @if ($teacher->status === 'inactive')
                                                        <span class="mb-badge mb-badge--danger">Đã khóa</span>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="is-num">
                                        <span class="mb-metric-num {{ $m['evaluated'] === 0 ? 'is-zero' : '' }}">{{ $m['evaluated'] }}</span>
                                    </td>
                                    <td class="is-num">
                                        <span class="mb-metric-num {{ $m['active_courses'] === 0 ? 'is-zero' : '' }}">{{ $m['active_courses'] }}</span>
                                    </td>
                                    <td class="is-num">
                                        <span class="mb-metric-num {{ $m['assessments_graded'] === 0 ? 'is-zero' : '' }}">{{ $m['assessments_graded'] }}</span>
                                    </td>
                                    <td class="is-action">
                                        <div class="mb-row-actions">
                                            @if ($canManageMembers)
                                                <button
                                                    type="button"
                                                    class="mb-icon-btn mb-icon-btn--edit"
                                                    title="Sửa giáo viên"
                                                    aria-label="Sửa {{ $teacher->name }}"
                                                    data-mb-open-edit
                                                    data-id="{{ $teacher->id }}"
                                                    data-full-name="{{ $teacher->full_name }}"
                                                    data-username="{{ $teacher->username }}"
                                                    data-phone="{{ $teacher->phone }}"
                                                    data-email="{{ $teacher->email }}"
                                                    data-role="{{ $teacher->role }}"
                                                    data-status="{{ $teacher->status }}"
                                                    data-student-code="{{ $teacher->student_code }}"
                                                    data-course-ids="{{ implode(',', $teacherCourseIds) }}"
                                                >
                                                    <img src="{{ asset('assets/images/admin-member-edit.svg') }}" width="18" height="18" alt="">
                                                </button>
                                            @endif
                                            <button
                                                type="button"
                                                class="mb-link-btn"
                                                data-mb-view-teacher="{{ $teacher->id }}"
                                            >
                                                Xem
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                {{-- ADMIN & STUDENT TABLE (6 Columns) --}}
                <div class="mb-table-wrap">
                    <table class="mb-table">
                        <thead>
                            <tr>
                                <th>Thành viên</th>
                                <th>Liên hệ</th>
                                <th>Vai trò</th>
                                <th>{{ $activeTab === 'admin' ? 'Quyền' : 'Mã HV' }}</th>
                                <th>Đăng nhập cuối</th>
                                <th class="is-action">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($users as $user)
                                @php
                                    $tone = $memberService->avatarTone((int) $user->id);
                                    $isSelf = (int) $user->id === (int) auth()->id();
                                    $isInactive = $user->status === 'inactive';
                                    $canManageRow = $canManageMembers && (auth()->user()?->canManageAccount($user) === true);
                                @endphp
                                <tr class="{{ $isInactive ? 'is-muted-row' : '' }}">
                                    <td>
                                        <div class="mb-user-cell">
                                            @if ($user->avatarUrl())
                                                <img src="{{ $user->avatarUrl() }}" alt="{{ $user->name }}" class="mb-avatar mb-avatar--img">
                                            @else
                                                <span class="mb-avatar mb-avatar--{{ $tone }}">{{ $user->initials }}</span>
                                            @endif
                                            <div class="mb-user-meta">
                                                <div class="mb-user-name-row">
                                                    <span class="mb-user-name">{{ $user->full_name ?: $user->username }}</span>
                                                    @if ($isSelf)
                                                        <span class="mb-self-pill">Bạn</span>
                                                    @endif
                                                </div>
                                                <span class="mb-user-handle">{{ '@'.$user->username }}</span>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="mb-contact-cell">
                                            <span class="mb-contact-phone">{{ $user->phone ?: '—' }}</span>
                                            <span class="mb-contact-email">{{ $user->email }}</span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="mb-badges">
                                            <span class="mb-badge {{ \App\Support\UserRole::isAdminRole((string) $user->role) ? 'mb-badge--admin' : 'mb-badge--neutral' }}">
                                                {{ $user->role_label }}
                                            </span>
                                            @if ($isInactive)
                                                <span class="mb-badge mb-badge--danger">Đã khóa</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        @if ($activeTab === 'admin')
                                            <span class="mb-cell-text">{{ $memberService->permissionLabel($user) }}</span>
                                        @else
                                            <span class="mb-code-text {{ $isInactive || ! $user->student_code ? 'is-muted' : '' }}">
                                                {{ $user->student_code ?: '—' }}
                                            </span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($user->last_login_at)
                                            <span class="mb-cell-text">{{ $user->last_login_at->format('d/m/Y H:i') }}</span>
                                        @else
                                            <span class="mb-cell-text is-muted">Chưa đăng nhập</span>
                                        @endif
                                    </td>
                                    <td class="is-action">
                                        @if ($canManageRow)
                                            <div class="mb-row-actions">
                                                <button
                                                    type="button"
                                                    class="mb-icon-btn mb-icon-btn--edit"
                                                    title="Sửa thành viên"
                                                    aria-label="Sửa {{ $user->name }}"
                                                    data-mb-open-edit
                                                    data-id="{{ $user->id }}"
                                                    data-full-name="{{ $user->full_name }}"
                                                    data-username="{{ $user->username }}"
                                                    data-phone="{{ $user->phone }}"
                                                    data-email="{{ $user->email }}"
                                                    data-role="{{ $user->role }}"
                                                    data-status="{{ $user->status }}"
                                                    data-student-code="{{ $user->student_code }}"
                                                    data-course-ids="{{ $activeTab === 'student' ? implode(',', $studentCourseIdsMap[$user->id] ?? []) : '' }}"
                                                >
                                                    <img src="{{ asset('assets/images/admin-member-edit.svg') }}" width="18" height="18" alt="">
                                                </button>

                                                @if (! $isSelf)
                                                    <button
                                                        type="button"
                                                        class="mb-icon-btn {{ $isInactive ? 'mb-icon-btn--unlock' : 'mb-icon-btn--lock' }}"
                                                        title="{{ $isInactive ? 'Mở khóa tài khoản' : 'Khóa tài khoản' }}"
                                                        aria-label="{{ $isInactive ? 'Mở khóa' : 'Khóa' }} {{ $user->name }}"
                                                        data-mb-toggle-status="{{ $user->id }}"
                                                        data-user-name="{{ $user->full_name ?: $user->username }}"
                                                        data-current-status="{{ $user->status }}"
                                                    >
                                                        @if ($isInactive)
                                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                                                                <path d="M7 11V7a5 5 0 0 1 9.9-1"/>
                                                            </svg>
                                                        @else
                                                            <img src="{{ asset('assets/images/admin-member-lock.svg') }}" width="18" height="18" alt="">
                                                        @endif
                                                    </button>

                                                    <button
                                                        type="button"
                                                        class="mb-icon-btn mb-icon-btn--delete"
                                                        title="Xóa tài khoản"
                                                        aria-label="Xóa {{ $user->name }}"
                                                        data-mb-open-delete="{{ $user->id }}"
                                                        data-user-name="{{ $user->full_name ?: $user->username }}"
                                                    >
                                                        <img src="{{ asset('assets/images/admin-member-trash.svg') }}" width="18" height="18" alt="">
                                                    </button>
                                                @endif
                                            </div>
                                        @elseif ($canManageMembers && $user->role === \App\Support\UserRole::ADMIN)
                                            <span class="mb-cell-text is-muted" title="Chỉ Quản trị viên toàn quyền mới được thao tác">Chỉ QTV</span>
                                        @else
                                            <span class="mb-cell-text is-muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            {{-- Pagination Bar --}}
            @if ($totalCount > 0)
                <div class="mb-pagination-bar">
                    <span class="mb-pagination-summary">
                        Hiển thị {{ $firstItem }}–{{ $lastItem }} / {{ $totalCount }} {{ $tabMeta['unit'] }}
                    </span>

                    @php
                        $currentPage = $users->currentPage();
                        $lastPage = max(1, $users->lastPage());
                        $startPage = max(1, $currentPage - 2);
                        $endPage = min($lastPage, $currentPage + 2);
                    @endphp
                    <nav class="mb-pagination" aria-label="Phân trang danh sách thành viên">
                        @if ($users->onFirstPage())
                            <span class="mb-page-btn is-disabled" aria-disabled="true">
                                <img src="{{ asset('assets/images/admin-member-page-prev.svg') }}" width="18" height="18" alt="">
                            </span>
                        @else
                            <a href="{{ $users->previousPageUrl() }}" class="mb-page-btn" aria-label="Trang trước">
                                <img src="{{ asset('assets/images/admin-member-page-prev.svg') }}" width="18" height="18" alt="">
                            </a>
                        @endif

                        @if ($startPage > 1)
                            <a href="{{ $users->url(1) }}" class="mb-page-btn">1</a>
                            @if ($startPage > 2)
                                <span class="mb-page-dots">…</span>
                            @endif
                        @endif

                        @for ($p = $startPage; $p <= $endPage; $p++)
                            @if ($p === $currentPage)
                                <span class="mb-page-btn is-active" aria-current="page">{{ $p }}</span>
                            @else
                                <a href="{{ $users->url($p) }}" class="mb-page-btn">{{ $p }}</a>
                            @endif
                        @endfor

                        @if ($endPage < $lastPage)
                            @if ($endPage < $lastPage - 1)
                                <span class="mb-page-dots">…</span>
                            @endif
                            <a href="{{ $users->url($lastPage) }}" class="mb-page-btn">{{ $lastPage }}</a>
                        @endif

                        @if ($users->hasMorePages())
                            <a href="{{ $users->nextPageUrl() }}" class="mb-page-btn" aria-label="Trang sau">
                                <img src="{{ asset('assets/images/admin-member-page-next.svg') }}" width="18" height="18" alt="">
                            </a>
                        @else
                            <span class="mb-page-btn is-disabled" aria-disabled="true">
                                <img src="{{ asset('assets/images/admin-member-page-next.svg') }}" width="18" height="18" alt="">
                            </span>
                        @endif
                    </nav>
                </div>
            @endif
        @if ($totalCount > 0 || $activeTab === 'teacher')
            </div>
        @endif
    </section>
</div>

@include('admin.users.partials.drawers', [
    'roles' => $roles,
    'statuses' => $statuses,
    'activeCourses' => $activeCourses,
    'weekOptions' => $weekOptions,
    'selectedWeek' => $selectedWeek,
    'nextStudentCode' => $nextStudentCode,
])

<script id="mb-page-config" type="application/json">@json($pageConfig)</script>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/admin-members-figma.js') }}?v={{ @filemtime(public_path('assets/js/admin-members-figma.js')) }}"></script>
@endpush
