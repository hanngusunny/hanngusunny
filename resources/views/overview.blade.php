@extends('layouts.app', ['active' => 'home'])

@section('title', 'Tổng quan')

@push('styles-late')
    <link rel="stylesheet" href="{{ asset('assets/css/student-overview.css') }}?v={{ @filemtime(public_path('assets/css/student-overview.css')) ?: 10 }}">
    <link rel="stylesheet" href="{{ asset('assets/css/student-join-device.css') }}?v={{ @filemtime(public_path('assets/css/student-join-device.css')) ?: 2 }}">
@endpush

@section('content')
@php
    $levels = $levels ?? [];
    $hasLevels = $levels !== [];
    $course = $course ?? null;
    $hasPendingHomework = ! empty($hasPendingHomework);
@endphp

<div class="so-page">
    @if (! $course)
        <article class="sn-next-session-box text-center py-12">
            <div class="w-16 h-16 rounded-2xl bg-orange-50 text-orange-500 flex items-center justify-center text-3xl mx-auto mb-4">
                <i class="fa-solid fa-graduation-cap"></i>
            </div>
            <h3 class="text-xl font-bold text-slate-800 mb-2">Chưa có khóa học</h3>
            <p class="text-sm text-slate-500 max-w-md mx-auto">Bạn chưa được phân vào khóa học nào. Vui lòng liên hệ giáo viên hoặc bộ phận đào tạo SUNNY để được kích hoạt khóa học.</p>
        </article>
    @else
        <!-- 1. Banner nhắc việc bài tập (Figma Node #135:1583) -->
        @if ($hasPendingHomework)
            <section class="sn-homework-reminder" aria-label="Nhắc nhở bài tập">
                <div class="sn-reminder-content">
                    <div class="sn-reminder-mascot-box">
                        <img
                            src="{{ asset('assets/images/mascot-reminder.png') }}"
                            alt="Anh Cam nhắc bài"
                            class="sn-reminder-mascot-img"
                            width="248"
                            height="140"
                            loading="eager"
                        >
                    </div>
                    <div class="sn-reminder-text">
                        <h2 class="sn-reminder-title">Bạn còn bài tập chưa làm!!!</h2>
                        <p class="sn-reminder-desc">Hoàn thành bài tập để sẵn sàng cho buổi học sắp tới nhé!</p>
                    </div>
                </div>
                <div class="sn-reminder-action">
                    <x-sunny.button
                        href="{{ $homeworkUrl ?? route('dashboard') }}"
                        variant="primary"
                        iconRight="fa-solid fa-arrow-right"
                    >
                        Làm bài tập
                    </x-sunny.button>
                </div>
            </section>
        @else
            <section class="sn-homework-reminder sn-homework-reminder--done sn-mob-only-block" aria-label="Đã hoàn thành bài tập">
                <div class="sn-reminder-content">
                    <div class="sn-reminder-mascot-box">
                        <img
                            src="{{ asset('assets/images/mascot-reminder.png') }}"
                            alt="Anh Cam chúc mừng"
                            class="sn-reminder-mascot-img"
                            width="248"
                            height="140"
                            loading="eager"
                        >
                    </div>
                    <div class="sn-reminder-text">
                        <h2 class="sn-reminder-title">Bạn đã hoàn thành bài tập!</h2>
                        <p class="sn-reminder-desc">Tuyệt vời! Bạn đã sẵn sàng cho buổi học sắp tới.</p>
                    </div>
                </div>
                <div class="sn-reminder-action">
                    <a href="{{ $homeworkUrl ?? route('dashboard') }}" class="sn-m-btn-3d sn-m-btn-3d--white-blue">
                        Ôn lại
                    </a>
                </div>
            </section>
        @endif

        <!-- 2. Header Tổng quan & Tabs chuyển đổi (Figma Node #317:12112) -->
        <header class="sn-overview-header">
            <h1 class="sn-overview-title">Tổng quan</h1>
            <div class="sn-overview-tabs" role="tablist" id="overviewTabs">
                <button
                    type="button"
                    class="sn-pill-tab is-active"
                    id="tabScheduleBtn"
                    data-target="paneSchedule"
                    role="tab"
                    aria-selected="true"
                    aria-controls="paneSchedule"
                >
                    Lịch học sắp tới
                </button>
                <button
                    type="button"
                    class="sn-pill-tab"
                    id="tabLevelsBtn"
                    data-target="paneLevels"
                    role="tab"
                    aria-selected="false"
                    aria-controls="paneLevels"
                >
                    Danh sách cấp độ
                </button>
            </div>
        </header>

        <!-- 3. Nội dung Tab 1: Lịch học sắp tới -->
        <div id="paneSchedule" role="tabpanel" aria-labelledby="tabScheduleBtn" class="space-y-6">
            @include('student.partials.overview-next-schedule', ['nextSchedule' => $nextSchedule ?? []])
        </div>

        <!-- 4. Nội dung Tab 2: Danh sách cấp độ đầy đủ (Figma Node #488:26450 / #488:26455) -->
        <div id="paneLevels" role="tabpanel" aria-labelledby="tabLevelsBtn" class="sn-level-list-container" hidden>
            @if ($hasLevels)
                @foreach ($levels as $level)
                    @php
                        $isUnlocked = ! empty($level['is_unlocked']);
                        $thumbPath = $level['thumbnail_path'] ?? 'assets/images/figma-level-socap1.png';
                    @endphp
                    <div class="sn-course-card {{ $isUnlocked ? 'is-unlocked' : 'is-locked' }}">
                        <div class="sn-course-card-thumb-wrap">
                            <img
                                src="{{ asset($thumbPath) }}"
                                alt="{{ $level['display_title'] ?? 'Cấp độ' }}"
                                class="sn-course-card-thumb"
                                width="222"
                                height="182"
                                loading="lazy"
                            >
                        </div>
                        <div class="sn-course-card-body">
                            <div class="sn-course-card-top">
                                <div class="sn-course-card-header">
                                    <h3 class="sn-course-card-title">{{ $level['display_title'] ?? 'Trình độ' }}</h3>
                                    @if ($isUnlocked)
                                        <span class="sn-course-card-badge is-unlocked">Đã mở khoá</span>
                                    @else
                                        <span class="sn-course-card-badge is-locked">Chưa mở khoá</span>
                                    @endif
                                </div>

                                <div class="sn-course-card-stat">
                                    <div class="sn-course-card-stat-icon {{ $isUnlocked ? 'is-unlocked' : 'is-locked' }}" aria-hidden="true">
                                        <img src="{{ asset('assets/images/figma-book.svg') }}" width="20" height="20" alt="">
                                    </div>
                                    <span class="sn-course-card-stat-text">{{ (int) ($level['session_count'] ?? 0) }} Buổi</span>
                                </div>
                            </div>

                            <div class="sn-course-card-bottom">
                                @if ($isUnlocked)
                                    <a href="{{ $level['url'] ?? '#' }}" class="sn-course-card-btn is-unlocked">
                                        <span>Xem khoá học</span>
                                        <i class="fa-solid fa-circle-arrow-right" aria-hidden="true"></i>
                                    </a>
                                @else
                                    <button type="button" class="sn-course-card-btn is-locked" disabled aria-disabled="true">
                                        <span>Xem khoá học</span>
                                        <i class="fa-solid fa-circle-arrow-right" aria-hidden="true"></i>
                                    </button>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            @else
                <div class="sn-next-session-box text-center py-8">
                    <p class="text-slate-500">Chưa có dữ liệu trình độ học.</p>
                </div>
            @endif
        </div>
    @endif
</div>
@if (auth()->user()?->isLearner())
    @php
        $studentJoinName = trim((string) auth()->user()->name) ?: 'Học viên';
        $studentJoinParts = array_values(array_filter(preg_split('/\s+/u', $studentJoinName) ?: []));
        $studentJoinInitials = mb_strtoupper(collect(array_slice($studentJoinParts, -2))->map(fn ($part) => mb_substr($part, 0, 1, 'UTF-8'))->implode(''), 'UTF-8') ?: 'HV';
    @endphp
    @include('teacher.partials.join-device-modal', [
        'teacherMeta' => ['name' => $studentJoinName, 'initials' => $studentJoinInitials],
        'studentMode' => true,
    ])
@endif
@endsection

@push('scripts')
@if (auth()->user()?->isLearner())
    <script src="{{ asset('assets/js/teacher-overview.js') }}?v={{ @filemtime(public_path('assets/js/teacher-overview.js')) ?: 3 }}" defer></script>
@endif
<script>
    (function () {
        var tabs = document.querySelectorAll('#overviewTabs [data-target]');
        var panes = {
            paneSchedule: document.getElementById('paneSchedule'),
            paneLevels: document.getElementById('paneLevels')
        };

        tabs.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var targetId = btn.getAttribute('data-target');
                tabs.forEach(function (b) {
                    var isCurrent = b === btn;
                    b.classList.toggle('is-active', isCurrent);
                    b.setAttribute('aria-selected', isCurrent ? 'true' : 'false');
                });

                Object.keys(panes).forEach(function (id) {
                    if (panes[id]) {
                        panes[id].hidden = (id !== targetId);
                    }
                });
            });
        });
    })();
</script>
@endpush
