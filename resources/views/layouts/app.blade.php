<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="color-scheme" content="light">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Tổng quan') · {{ config('app.name') }}</title>
    @php
        $headAuthUser = auth()->user();
        $isLearnerLayout = (bool) $headAuthUser?->isLearner();
    @endphp
    @include('partials.pwa-head', ['pwaThemeColor' => '#EFF5FD', 'pwaStatusBarStyle' => 'default'])
    @if ($isLearnerLayout)
        <meta name="theme-color" media="(max-width: 900px)" content="#FFFFFF">
    @endif
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Ephesis&family=Inter+Tight:ital,wght@0,100..900;1,100..900&family=Noto+Sans+KR:wght@400;500;700&family=Nunito:ital,wght@0,400..900;1,400..900&display=swap" rel="stylesheet">
    <style>
        :root { --app-font: "Inter Tight", ui-sans-serif, system-ui, sans-serif; --app-font-display: "Ephesis", cursive; }
        html, body, button, input, select, textarea { font-family: var(--app-font); }
        body.os-body { font-family: var(--app-font); }
        main :is(.text-slate-300, .text-slate-400, .text-slate-500),
        #drawer :is(.text-slate-300, .text-slate-400, .text-slate-500),
        #toast-root :is(.text-slate-300, .text-slate-400, .text-slate-500) { color: #0f172a; }
        .os-pager { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; justify-content: flex-end; padding: 16px 20px; }
        .os-pager a, .os-pager span { display: inline-flex; min-width: 34px; height: 34px; align-items: center; justify-content: center; border-radius: 8px; border: 1px solid #ececec; font-size: 14px; color: #334155; background: #fff; }
        .os-pager .is-on { background: #f26b21; border-color: #f26b21; color: #fff; }
    </style>
    <script>
        tailwind = window.tailwind || {};
        tailwind.config = { theme: { extend: { fontFamily: { sans: ['"Inter Tight"', 'ui-sans-serif', 'system-ui', 'sans-serif'] } } } };
    </script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('assets/css/office-shell.css') }}?v={{ @filemtime(public_path('assets/css/office-shell.css')) ?: 11 }}">
    <link rel="stylesheet" href="{{ asset('assets/css/office-page.css') }}?v={{ @filemtime(public_path('assets/css/office-page.css')) ?: 8 }}">
    <link rel="stylesheet" href="{{ asset('assets/css/notifications.css') }}?v={{ @filemtime(public_path('assets/css/notifications.css')) ?: 4 }}">
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}?v={{ @filemtime(public_path('assets/css/dashboard.css')) ?: 1 }}">
    <link rel="stylesheet" href="{{ asset('assets/css/sunny-ds.css') }}?v={{ @filemtime(public_path('assets/css/sunny-ds.css')) }}">
    @stack('styles')
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        .os-main.is-pad { font-size: 15px; }
        .os-main .text-sm { font-size: 16px; line-height: 1.5; }
        .os-main .text-xs,
        .os-main small { font-size: 14px; line-height: 1.45; }
        .os-main table,
        .os-main table.text-sm { font-size: 17px; }
        .os-main table thead,
        .os-main table thead.text-xs,
        .os-main table th { font-size: 15px; line-height: 1.4; }
        .os-main table td { font-size: 17px; line-height: 1.5; }
        .os-main table .text-sm { font-size: 17px; }
        .os-main table .text-xs { font-size: 15px; }
        .os-main input:not([type="checkbox"]):not([type="radio"]),
        .os-main select,
        .os-main textarea { font-size: 16px; }
    </style>
    @stack('styles-late')
    <link rel="stylesheet" href="{{ asset('assets/css/sunny-inputs.css') }}?v={{ @filemtime(public_path('assets/css/sunny-inputs.css')) }}">
    @if ($isLearnerLayout)
        <link rel="stylesheet" href="{{ asset('assets/css/student-mobile-figma.css') }}?v={{ @filemtime(public_path('assets/css/student-mobile-figma.css')) ?: 1 }}">
    @endif
</head>
@php
    $authUser = auth()->user();
    $active = $active ?? 'home';
    $isStudentMobile = (bool) $authUser?->isLearner();
    $isStudentSubpage = $isStudentMobile && (
        request()->routeIs(
            'notifications.index',
            'profile.show',
            'profile.password',
            'student.video-library',
            'school-rules.show',
            'student.assessment.show'
        )
        || (request()->routeIs('student.evaluations') && request()->filled('loai'))
    );
    $studentMobilePageTitle = match (true) {
        request()->routeIs('notifications.index') => 'Thông báo',
        request()->routeIs('profile.show') => 'Hồ sơ cá nhân',
        request()->routeIs('profile.password') => 'Đổi mật khẩu',
        request()->routeIs('student.video-library') => 'Thư viện video',
        request()->routeIs('school-rules.show') => 'Nội quy',
        request()->routeIs('student.assessment.show') => 'Bài thi',
        request()->routeIs('student.evaluations') && request()->filled('loai') => 'Chi tiết kết quả',
        default => trim((string) $__env->yieldContent('title', 'Tổng quan')),
    };
    $studentSubpageBackUrl = match (true) {
        request()->routeIs('student.assessment.show') => isset($hubUrl) ? (string) $hubUrl : app(\App\Services\StudentCourseNavService::class)->assessmentsUrlForStudent((int) ($authUser?->id ?? 0)),
        request()->routeIs('student.evaluations') && request()->filled('loai') => route('student.evaluations', array_filter([
            'tab' => 'ket-qua',
            'loc' => request()->query('loc') && request()->query('loc') !== 'all' ? request()->query('loc') : null,
        ])),
        default => $authUser?->homePath() ?? route('dashboard'),
    };
@endphp
<body class="os-body antialiased{{ $isStudentMobile ? ' is-student-mobile' : '' }}{{ $isStudentSubpage ? ' is-student-subpage' : '' }}{{ request()->routeIs('notifications.index') ? ' is-student-notifications' : '' }}">
    @php
        $nav = [];
        if ($authUser?->isGuest()) {
            $nav = [
                ['id' => 'home', 'href' => $authUser->homePath(), 'icon' => 'fa-video', 'svg' => 'classroom', 'label' => 'Phòng chờ'],
            ];
        } elseif (! $authUser?->isAdmin()) {
            $nav[] = ['id' => 'home', 'href' => $authUser?->homePath() ?? route('dashboard'), 'icon' => 'fa-house', 'svg' => 'home', 'label' => 'Tổng quan'];
        }
        if ($authUser?->isLearner()) {
            $studentNav = app(\App\Services\StudentCourseNavService::class);
            $nav[] = [
                'id' => 'course',
                'href' => $studentNav->dashboardUrlForStudent((int) $authUser->id),
                'icon' => 'fa-chalkboard',
                'svg' => 'course',
                'label' => 'Khóa học',
            ];
            $nav[] = [
                'id' => 'assessments',
                'href' => $studentNav->assessmentsUrlForStudent((int) $authUser->id),
                'icon' => 'fa-list-check',
                'svg' => 'exam',
                'label' => 'Bài thi',
            ];
            $nav[] = [
                'id' => 'evaluations',
                'href' => $studentNav->evaluationsUrl(),
                'icon' => 'fa-star-half-stroke',
                'svg' => 'eval',
                'label' => 'Nhận xét & Kết quả',
                'label_html' => '<span class="sn-desk-label">Nhận xét<br>&amp; Kết quả</span><span class="sn-mob-label">Kết quả</span>',
            ];
            $nav[] = [
                'id' => 'videos',
                'href' => $studentNav->videoLibraryUrl(),
                'icon' => 'fa-circle-play',
                'svg' => 'video',
                'label' => 'Thư viện video',
                'desk_only' => true,
            ];
            $nav[] = [
                'id' => 'rules',
                'href' => route('school-rules.show'),
                'icon' => 'fa-book',
                'svg' => 'rules',
                'label' => 'Nội quy',
                'desk_only' => true,
            ];
        }
        if ($authUser?->isTeacher()) {
            $nav[] = [
                'id' => 'courses',
                'href' => route('teacher.course.index'),
                'icon' => 'fa-chalkboard',
                'svg' => 'course',
                'label' => 'Quản lý khóa học',
                'label_html' => 'Quản lý<br>khóa học',
            ];
            $nav[] = [
                'id' => 'schedule',
                'href' => route('teacher.schedule'),
                'icon' => 'fa-calendar-days',
                'svg' => 'schedule',
                'label' => 'Lịch dạy',
            ];
            $nav[] = [
                'id' => 'grading',
                'href' => route('teacher.grading'),
                'icon' => 'fa-pen-to-square',
                'svg' => 'grading',
                'label' => 'Chấm điểm',
            ];
        }
        if ($authUser?->isAdmin()) {
            if ($authUser->canAdmin(\App\Support\AdminPermission::PROGRAMS_MANAGE)) {
                $nav[] = ['id' => 'programs', 'href' => route('admin.programs.index'), 'icon' => 'fa-graduation-cap', 'svg' => 'programs', 'label' => 'Chương trình'];
            }
            if ($authUser->canAdmin(\App\Support\AdminPermission::COURSES_MANAGE)) {
                $nav[] = ['id' => 'courses', 'href' => route('admin.courses.index'), 'icon' => 'fa-chalkboard', 'svg' => 'admin_courses', 'label' => 'Khóa học'];
            }
            if ($authUser->canAdmin(\App\Support\AdminPermission::MEMBERS_VIEW)) {
                $nav[] = ['id' => 'members', 'href' => route('admin.users.index'), 'icon' => 'fa-users', 'svg' => 'members', 'label' => 'Thành viên'];
            }
            if ($authUser->canAdmin(\App\Support\AdminPermission::VOUCHERS_MANAGE)) {
                $nav[] = ['id' => 'vouchers', 'href' => route('admin.vouchers.index'), 'icon' => 'fa-ticket', 'svg' => 'vouchers', 'label' => 'Voucher'];
            }
            if ($authUser->canAdmin(\App\Support\AdminPermission::ACTIVITY_ACCESS)) {
                $nav[] = ['id' => 'activity', 'href' => route('activity-logs.index'), 'icon' => 'fa-clock-rotate-left', 'svg' => 'activity', 'label' => 'Quản lý thành viên'];
            }
            if ($authUser->canAdmin(\App\Support\AdminPermission::CLASSROOMS_MANAGE)) {
                $nav[] = ['id' => 'classroom', 'href' => route('admin.classrooms.index'), 'icon' => 'fa-video', 'svg' => 'classroom', 'label' => 'Phòng học online'];
            }
            $nav[] = ['id' => 'rules', 'href' => route('school-rules.show'), 'icon' => 'fa-book', 'svg' => 'rules', 'label' => 'Nội quy'];
        }
    @endphp

    <aside class="os-sidebar" aria-label="Menu chính">
        <a class="os-brand" href="{{ $authUser?->homePath() ?? route('dashboard') }}" title="{{ config('app.name') }}">
            <span class="os-brand-mark" aria-hidden="true">
                <img src="{{ asset('assets/images/sunny-logo-icon.svg') }}" alt="" width="36" height="34">
            </span>
            <span class="os-brand-name">HÀN NGỮ<br>SUNNY</span>
        </a>
        <span class="os-side-divider" aria-hidden="true"></span>
        <nav class="os-side-nav">
            @foreach ($nav as $item)
                @php
                    $isOn = $item['id'] === $active;
                @endphp
                <a href="{{ $item['href'] }}" class="os-side-item{{ $isOn ? ' is-on' : '' }}{{ ! empty($item['desk_only']) ? ' sn-desk-only-nav' : '' }}" title="{{ $item['label'] }}"@if ($isOn) aria-current="page" @endif>
                    <span class="os-side-ico" aria-hidden="true">
                        @include('partials.sidebar-icon', ['name' => $item['svg'] ?? null, 'fa' => $item['icon'] ?? null, 'active' => $isOn])
                    </span>
                    <span class="os-side-label">@if (! empty($item['label_html'])){!! $item['label_html'] !!}@else{{ $item['label'] }}@endif</span>
                </a>
            @endforeach
            @if ($isStudentMobile)
                @php
                    $isMoreActive = in_array($active, ['videos', 'rules'], true);
                @endphp
                <button
                    type="button"
                    class="os-side-item sn-mob-only-nav{{ $isMoreActive ? ' is-on' : '' }}"
                    id="snMobileMoreTabBtn"
                    data-sn-more-toggle
                    aria-expanded="false"
                    aria-controls="snMobileMoreView"
                    title="Thêm"
                >
                    <span class="os-side-ico" aria-hidden="true">
                        <span class="sn-mob-ico-outline">@include('partials.sidebar-icon', ['name' => 'more', 'active' => false])</span>
                        <span class="sn-mob-ico-bold">@include('partials.sidebar-icon', ['name' => 'more', 'active' => true])</span>
                    </span>
                    <span class="os-side-label">Thêm</span>
                </button>
            @endif
        </nav>
    </aside>

    @php
        $navIds = array_column($nav, 'id');
        $isPrimaryNavScreen = in_array($active, $navIds, true)
            && ! request()->routeIs(
                'notifications.index',
                'profile.show',
                'profile.password',
                'student.assessment.show',
                'classroom.lobby',
                'teacher.course.show',
                'teacher.course.student',
                'school-rules.edit',
                'school-rules.preview',
                'admin.courses.show',
                'admin.courses.create',
                'admin.programs.show',
                'admin.programs.exams.page',
                'admin.programs.records.page',
                'admin.programs.sessions.show',
                'admin.programs.assessments.show',
                'admin.programs.reviews.show'
            );
        $standaloneBackFallback = $authUser?->homePath() ?? route('dashboard');
    @endphp
    <div class="os-wrap">
        <header class="os-top sn-topbar">
            @if ($isStudentMobile && $isStudentSubpage)
                <div class="sn-m-subbar-left">
                    <button
                        type="button"
                        class="sn-m-back-btn"
                        data-pwa-back
                        data-pwa-back-fallback="{{ $studentSubpageBackUrl }}"
                        aria-label="Quay lại"
                        title="Quay lại"
                    >
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <circle cx="12" cy="12" r="9.5" stroke="#171C22" stroke-width="1.6"/>
                            <path d="M15.5 12H9M9 12L11.7 9.3M9 12L11.7 14.7" stroke="#171C22" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </button>
                    <span class="sn-m-subbar-title" id="snMobileSubbarTitle">{{ $studentMobilePageTitle }}</span>
                </div>
            @endif
            <div class="sn-topbar-user">
                @if (! $isPrimaryNavScreen)
                    <button
                        type="button"
                        class="sn-standalone-back"
                        data-pwa-back
                        data-pwa-back-fallback="{{ $standaloneBackFallback }}"
                        aria-label="Quay lại"
                        title="Quay lại"
                    >
                        <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                    </button>
                @endif
                <div class="sn-topbar-avatar-ring">
                    <x-user-avatar class="sn-topbar-avatar" :url="$authUser?->avatarUrl()" :name="$authUser?->name" />
                </div>
                <div class="sn-topbar-meta">
                    <a href="{{ route('profile.show') }}" class="sn-topbar-name" title="Hồ sơ của bạn">
                        {{ $authUser?->name }}
                    </a>
                    <span class="sn-role-badge sn-role-badge--{{ ($active ?? '') === 'courses' && $authUser?->isFullAdmin() ? 'course-admin' : ($authUser?->role ?? 'student') }}">
                        {{ $authUser?->role_label ?? 'Học sinh' }}
                    </span>
                </div>
            </div>

            <div class="os-tools sn-topbar-tools">
                @if ($authUser && ! $authUser->isGuest())
                    @include('partials.notifications-bell')
                @endif
                <details class="os-drop sn-setting-dropdown group relative">
                    <summary class="sn-topbar-circle-btn sn-topbar-setting-btn" title="Cài đặt" aria-label="Cài đặt">
                        <img src="{{ asset('assets/images/figma-setting.svg') }}" alt="Cài đặt" width="24" height="24">
                    </summary>
                    <div class="sn-setting-card" role="menu">
                        <div class="sn-setting-group">
                            <a class="sn-setting-menu-item{{ ($active ?? '') === 'profile' ? ' is-active' : '' }}" href="{{ route('profile.show') }}">
                                <span class="sn-setting-icon-box">
                                    <img src="{{ asset('assets/images/figma-profile.svg') }}" alt="Hồ sơ cá nhân" width="20" height="20">
                                </span>
                                <span class="sn-setting-label">Hồ sơ cá nhân</span>
                            </a>
                            <a class="sn-setting-menu-item{{ ($active ?? '') === 'password' ? ' is-active' : '' }}" href="{{ route('profile.password') }}">
                                <span class="sn-setting-icon-box">
                                    <img src="{{ asset('assets/images/figma-key.svg') }}" alt="Đổi mật khẩu" width="20" height="20">
                                </span>
                                <span class="sn-setting-label">Đổi mật khẩu</span>
                            </a>
                            <button type="button" class="sn-setting-menu-item sn-setting-menu-item--install" data-pwa-install-trigger="mobile-only" hidden>
                                <span class="sn-setting-icon-box">
                                    <i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i>
                                </span>
                                <span class="sn-setting-label">Cài ứng dụng</span>
                            </button>
                        </div>
                        <div class="sn-setting-divider"></div>
                        <form method="post" action="{{ route('logout') }}" class="w-full m-0">
                            @csrf
                            <button type="submit" class="sn-setting-menu-item sn-setting-menu-item--logout">
                                <span class="sn-setting-icon-box sn-setting-icon-box--logout">
                                    <img src="{{ asset('assets/images/figma-logout.svg') }}" alt="Đăng xuất" width="20" height="20">
                                </span>
                                <span class="sn-setting-label sn-setting-label--logout">Đăng xuất</span>
                            </button>
                        </form>
                    </div>
                </details>
            </div>
        </header>

        @hasSection('subnav')
            <nav class="os-sub" aria-label="Menu chuyên mục">@yield('subnav')</nav>
        @endif

        <main class="os-main is-pad" id="os-main">
            @yield('content')
        </main>
    </div>

    <div id="toast-root" class="sn-toast-root" aria-live="polite" aria-atomic="true"></div>
    <div id="drawer" class="fixed inset-0 z-[80] hidden">
        <div id="drawer-backdrop" class="absolute inset-0 z-0 bg-slate-900/40"></div>
        <aside id="drawer-panel" class="absolute inset-y-0 right-0 z-10 flex w-full max-w-md translate-x-full flex-col overflow-hidden bg-white shadow-2xl transition-transform duration-200">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                <div class="flex items-center gap-3">
                    <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-orange-50 text-orange-600">
                        <i class="fa-solid fa-user"></i>
                    </span>
                    <h2 id="drawer-title" class="text-lg font-semibold text-slate-900">Chi tiết</h2>
                </div>
                <button type="button" class="js-drawer-close flex h-9 w-9 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div id="drawer-body" class="flex min-h-0 flex-1 flex-col overflow-y-auto"></div>
        </aside>
    </div>

    @yield('drawer')
    @if ($isStudentMobile)
        {{-- Mobile "Thêm" Screen (Figma #1200:44809) --}}
        <section class="sn-m-more-view" id="snMobileMoreView" aria-label="Mục Thêm" hidden>
            <div class="sn-m-more-inner">
                <h2 class="sn-m-more-heading">Thêm</h2>
                <div class="sn-m-more-list">
                    <a href="{{ $studentNav->videoLibraryUrl() }}" class="sn-m-more-row{{ ($active ?? '') === 'videos' ? ' is-current' : '' }}">
                        <span class="sn-m-more-ico" aria-hidden="true">
                            @include('partials.sidebar-icon', ['name' => 'video', 'active' => false])
                        </span>
                        <span class="sn-m-more-label">Thư viện video</span>
                        <span class="sn-m-more-chevron" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M9 6L15 12L9 18" stroke="#63758D" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </span>
                    </a>
                    <a href="{{ route('school-rules.show') }}" class="sn-m-more-row{{ ($active ?? '') === 'rules' ? ' is-current' : '' }}">
                        <span class="sn-m-more-ico" aria-hidden="true">
                            @include('partials.sidebar-icon', ['name' => 'rules', 'active' => false])
                        </span>
                        <span class="sn-m-more-label">Nội quy</span>
                        <span class="sn-m-more-chevron" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M9 6L15 12L9 18" stroke="#63758D" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </span>
                    </a>
                    <button type="button" class="sn-m-more-row" data-sn-open-settings-sheet>
                        <span class="sn-m-more-ico" aria-hidden="true">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M20.1 9.22C18.29 9.22 17.55 7.94 18.45 6.37C18.97 5.47 18.66 4.3 17.75 3.78L16.02 2.79C15.23 2.32 14.21 2.6 13.74 3.39L13.63 3.58C12.73 5.15 11.25 5.15 10.34 3.58L10.23 3.39C9.78 2.6 8.76 2.32 7.97 2.79L6.24 3.78C5.33 4.3 5.02 5.47 5.54 6.37C6.45 7.94 5.71 9.22 3.9 9.22C2.86 9.22 2 10.07 2 11.12V12.88C2 13.92 2.85 14.78 3.9 14.78C5.71 14.78 6.45 16.06 5.54 17.63C5.02 18.54 5.33 19.7 6.24 20.22L7.97 21.21C8.76 21.68 9.78 21.4 10.25 20.61L10.36 20.42C11.26 18.85 12.74 18.85 13.65 20.42L13.76 20.61C14.23 21.4 15.25 21.68 16.04 21.21L17.77 20.22C18.68 19.7 18.99 18.53 18.47 17.63C17.56 16.06 18.3 14.78 20.11 14.78C21.15 14.78 22.01 13.93 22.01 12.88V11.12C22 10.08 21.15 9.22 20.1 9.22ZM12 15.25C10.21 15.25 8.75 13.79 8.75 12C8.75 10.21 10.21 8.75 12 8.75C13.79 8.75 15.25 10.21 15.25 12C15.25 13.79 13.79 15.25 12 15.25Z" fill="currentColor"/>
                            </svg>
                        </span>
                        <span class="sn-m-more-label">Cài đặt tài khoản</span>
                        <span class="sn-m-more-chevron" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M9 6L15 12L9 18" stroke="#63758D" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </span>
                    </button>
                    <button type="button" class="sn-m-more-row sn-m-more-row--install" data-pwa-install-trigger="mobile-only" hidden>
                        <span class="sn-m-more-ico" aria-hidden="true">
                            <i class="fa-solid fa-mobile-screen-button"></i>
                        </span>
                        <span class="sn-m-more-label">Cài ứng dụng</span>
                        <span class="sn-m-more-chevron" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M9 6L15 12L9 18" stroke="#63758D" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </span>
                    </button>
                </div>
            </div>
        </section>

        {{-- Mobile Settings Bottom Sheet (Figma #1128:38150) --}}
        <div class="sn-m-sheet-backdrop" id="snMobileSettingsSheet" role="dialog" aria-modal="true" aria-labelledby="snMobileSettingsTitle" hidden>
            <div class="sn-m-sheet-card" role="document">
                <div class="sn-m-sheet-handle" aria-hidden="true"><span></span></div>
                <h2 class="sn-m-sheet-title" id="snMobileSettingsTitle">Cài đặt</h2>
                <div class="sn-m-sheet-menu">
                    <div class="sn-m-sheet-group">
                        <a href="{{ route('profile.show') }}" class="sn-m-sheet-option{{ ($active ?? '') === 'profile' ? ' is-active' : '' }}">
                            <span class="sn-m-sheet-option-ico" aria-hidden="true">
                                <img src="{{ asset('assets/images/figma-profile.svg') }}" alt="" width="20" height="20">
                            </span>
                            <span class="sn-m-sheet-option-label">Hồ sơ cá nhân</span>
                        </a>
                        <a href="{{ route('profile.password') }}" class="sn-m-sheet-option{{ ($active ?? '') === 'password' ? ' is-active' : '' }}">
                            <span class="sn-m-sheet-option-ico" aria-hidden="true">
                                <img src="{{ asset('assets/images/figma-key.svg') }}" alt="" width="20" height="20">
                            </span>
                            <span class="sn-m-sheet-option-label">Đổi mật khẩu</span>
                        </a>
                        <button type="button" class="sn-m-sheet-option sn-m-sheet-option--install" data-pwa-install-trigger="mobile-only" hidden>
                            <span class="sn-m-sheet-option-ico" aria-hidden="true">
                                <i class="fa-solid fa-mobile-screen-button"></i>
                            </span>
                            <span class="sn-m-sheet-option-label">Cài ứng dụng</span>
                        </button>
                    </div>
                    <button type="button" class="sn-m-sheet-option sn-m-sheet-option--logout" data-sn-open-logout-sheet>
                        <span class="sn-m-sheet-option-ico sn-m-sheet-option-ico--danger" aria-hidden="true">
                            <img src="{{ asset('assets/images/figma-logout.svg') }}" alt="" width="20" height="20">
                        </span>
                        <span class="sn-m-sheet-option-label sn-m-sheet-option-label--danger">Đăng xuất</span>
                    </button>
                </div>
            </div>
        </div>

        {{-- Mobile Logout Confirmation Bottom Sheet (Figma #1128:41758) --}}
        <div class="sn-m-sheet-backdrop" id="snMobileLogoutSheet" role="dialog" aria-modal="true" aria-labelledby="snMobileLogoutTitle" hidden>
            <div class="sn-m-sheet-card sn-m-sheet-card--confirm" role="document">
                <div class="sn-m-sheet-handle" aria-hidden="true"><span></span></div>
                <div class="sn-m-sheet-copy">
                    <h2 class="sn-m-sheet-title" id="snMobileLogoutTitle">Đăng xuất khỏi tài khoản?</h2>
                    <p class="sn-m-sheet-desc">Bạn sẽ cần đăng nhập lại để tiếp tục học trên Hàn Ngữ SUNNY.</p>
                </div>
                <form method="post" action="{{ route('logout') }}" class="sn-m-sheet-actions">
                    @csrf
                    <button type="submit" class="sn-m-btn-3d sn-m-btn-3d--danger">Đăng xuất</button>
                    <button type="button" class="sn-m-btn-3d sn-m-btn-3d--white-blue" data-sn-close-sheet>Hủy</button>
                </form>
            </div>
        </div>
    @endif
    @include('partials.pwa-install-modal')

    <script src="{{ asset('assets/js/form-validation-vi.js') }}"></script>
    <script src="{{ asset('assets/js/template-ui.js') }}?v={{ @filemtime(public_path('assets/js/template-ui.js')) ?: 5 }}"></script>
    @auth
        <script>
            window.ACTIVITY_PULSE_URL = @json(route('activity.pulse'));
            window.ACTIVITY_PULSE_SECONDS = {{ (int) config('activity.pulse_interval_seconds', 60) }};
        </script>
        <script src="{{ asset('assets/js/activity-tracker.js') }}"></script>
        @if ($authUser && ! $authUser->isGuest())
            <script src="{{ asset('assets/js/notification-read.js') }}"></script>
        @endif
    @endauth
    @if (session('success') || session('error') || session('info'))
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                @if (session('success'))
                    TemplateUI.toast('success', @json(session('success')));
                @endif
                @if (session('info'))
                    TemplateUI.toast('info', @json(session('info')));
                @endif
                @if (session('error'))
                    TemplateUI.toast('error', @json(session('error')));
                @endif
            });
        </script>
    @endif
    <script>
        document.addEventListener('click', function (e) {
            document.querySelectorAll('.os-tools details.os-drop[open]').forEach(function (drop) {
                if (!drop.contains(e.target)) {
                    drop.removeAttribute('open');
                }
            });
        });

        document.querySelectorAll('.os-tools details.os-drop').forEach(function (drop) {
            drop.addEventListener('toggle', function () {
                if (drop.open) {
                    document.querySelectorAll('.os-tools details.os-drop').forEach(function (other) {
                        if (other !== drop && other.open) {
                            other.removeAttribute('open');
                        }
                    });
                }
            });
        });
    </script>
    @include('partials.pwa-scripts')
    @if ($isStudentMobile)
        <script src="{{ asset('assets/js/student-mobile-figma.js') }}?v={{ @filemtime(public_path('assets/js/student-mobile-figma.js')) ?: 1 }}" defer></script>
    @endif
    @stack('scripts')
</body>
</html>
