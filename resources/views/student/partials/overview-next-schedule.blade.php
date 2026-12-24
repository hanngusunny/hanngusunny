@php
    $nextSchedule = is_array($nextSchedule ?? null) ? $nextSchedule : [];
    $scheduleLabel = trim((string) ($nextSchedule['label'] ?? ''));
    $session = is_array($nextSchedule['session'] ?? null) ? $nextSchedule['session'] : [];
    $schedulePhase = (string) ($nextSchedule['phase'] ?? '');
    $sessionTitle = trim((string) ($nextSchedule['sessionTitle'] ?? ''));
    $sessionPrefix = trim((string) ($nextSchedule['sessionPrefix'] ?? ''));
    $sessionTopic = trim((string) ($nextSchedule['sessionTopic'] ?? ''));

    if ($sessionPrefix === '' && $sessionTitle !== '') {
        if (preg_match('/^(Buổi\s+\d+)\s*(?:[:\-·–]+\s*|\s+)(.+)$/iu', $sessionTitle, $titleMatches) === 1) {
            $sessionPrefix = trim($titleMatches[1]);
            $sessionTopic = trim($titleMatches[2]);
        } else {
            $sessionPrefix = $sessionTitle;
            $sessionTopic = '';
        }
    }

    $scheduleWhen = trim((string) ($nextSchedule['scheduleWhen'] ?? ''));
    $timeLabel = trim((string) ($nextSchedule['timeLabel'] ?? ''));
    $levelTitle = trim((string) ($nextSchedule['levelTitle'] ?? ''));
    $durationLabel = trim((string) ($nextSchedule['durationLabel'] ?? ''));
    $hasSession = ! empty($nextSchedule['hasSession']) && $session !== [];
    $publicCode = trim((string) ($session['public_code'] ?? $nextSchedule['publicCode'] ?? ''));

    $overviewStatus = (string) ($nextSchedule['overviewStatus'] ?? '');
    if ($overviewStatus === '') {
        $overviewStatus = match ($schedulePhase) {
            'live' => 'live',
            'ended' => 'ended',
            default => 'countdown',
        };
    }

    $overviewStatusLabel = trim((string) ($nextSchedule['overviewStatusLabel'] ?? ''));
    if ($overviewStatusLabel === '') {
        $overviewStatusLabel = match ($overviewStatus) {
            'live' => 'Đang live',
            'ended' => 'Đã kết thúc',
            default => 'Chưa lên lịch',
        };
    }

    $canJoinClass = array_key_exists('canJoinClass', $nextSchedule)
        ? ! empty($nextSchedule['canJoinClass'])
        : ($overviewStatus === 'live' && $publicCode !== '');

    $startTs = $nextSchedule['startTs'] ?? null;
    $endTs = $nextSchedule['endTs'] ?? null;
    $serverNowTs = (int) ($nextSchedule['serverNowTs'] ?? time());

    $scheduleDate = '';
    $scheduleTime = '';
    if ($scheduleWhen !== '' && str_contains($scheduleWhen, ' · ')) {
        [$scheduleDate, $scheduleTime] = array_map('trim', explode(' · ', $scheduleWhen, 2));
    } else {
        $scheduleDate = $scheduleWhen;
    }

    $ariaLabel = match ($overviewStatus) {
        'live' => 'Buổi học đang diễn ra',
        'ended' => 'Buổi học đã kết thúc',
        default => 'Buổi học sắp tới',
    };
@endphp

@if ($scheduleLabel === '')
@elseif ($hasSession)
    <article
        class="sn-next-session-box"
        aria-label="{{ $ariaLabel }}"
        data-sn-schedule-box
        data-status="{{ $overviewStatus }}"
        data-can-join="{{ $canJoinClass ? '1' : '0' }}"
        data-start-ts="{{ $startTs !== null ? (int) $startTs : '' }}"
        data-end-ts="{{ $endTs !== null ? (int) $endTs : '' }}"
        data-now-ts="{{ $serverNowTs }}"
    >
        @php
            $showJoinAction = $canJoinClass && $publicCode !== '';
            $joinButtonLabel = ! empty($session['has_attended']) ? 'Vào lại lớp học' : 'Vào lớp học';
        @endphp

        {{-- Top bar: Trình độ & trạng thái / nút vào lớp --}}
        <header class="sn-session-top-bar">
            <div class="sn-session-badges-left">
                @if ($levelTitle !== '')
                    <span class="sn-session-level-badge">{{ $levelTitle }}</span>
                @else
                    <span class="sn-session-level-badge">Lịch học tiếp theo</span>
                @endif
            </div>

            <div class="sn-session-top-right">
                @if ($overviewStatus === 'live')
                    <span class="sn-session-status-badge is-live">
                        <svg class="sn-status-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <circle cx="12" cy="12" r="2.2" fill="currentColor"/>
                            <path d="M8.5 8.5a5 5 0 0 0 0 7" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                            <path d="M15.5 8.5a5 5 0 0 1 0 7" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                            <path d="M5.7 5.7a9 9 0 0 0 0 12.6" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                            <path d="M18.3 5.7a9 9 0 0 1 0 12.6" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                        </svg>
                        <span data-sn-status-label>Đang live</span>
                    </span>
                @elseif (! $showJoinAction)
                    @if ($overviewStatus === 'ended')
                        <span class="sn-session-status-badge is-ended">
                            <svg class="sn-status-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.9"/>
                                <path d="M8.5 12.3l2.3 2.3 4.8-4.9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                            <span data-sn-status-label>Đã kết thúc</span>
                        </span>
                    @else
                        <span class="sn-session-status-badge is-countdown">
                            <svg class="sn-status-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle cx="12" cy="13" r="7.5" stroke="currentColor" stroke-width="1.9"/>
                                <path d="M12 9.2V13l2.6 1.8" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
                                <path d="M5.2 4.8L3.4 6.6" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                                <path d="M18.8 4.8l1.8 1.8" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                            </svg>
                            <span data-sn-status-label>{{ $overviewStatusLabel }}</span>
                        </span>
                    @endif
                @endif

                @if ($showJoinAction)
                    <form method="post" action="{{ route('student.session.join', $publicCode) }}" class="sn-session-join-form">
                        @csrf
                        <x-sunny.button
                            variant="secondary"
                            size="sm"
                            type="submit"
                            class="sn-session-join-btn"
                            iconRight="fa-solid fa-video"
                            data-open-join-modal
                            data-submit-form="1"
                            data-room-url="{{ route('student.session.join', $publicCode) }}"
                            data-room-id="{{ (int) ($session['online_room_id'] ?? 0) }}"
                            data-modal-subtitle="{{ trim(implode(' · ', array_filter([$levelTitle, $sessionPrefix, $sessionTopic, $scheduleTime]))) }}"
                            data-teacher-name="{{ auth()->user()?->name ?? 'Học viên' }}"
                            data-teacher-initials="{{ collect(preg_split('/\s+/u', trim((string) (auth()->user()?->name ?? 'HV'))))->filter()->map(fn ($part) => mb_substr($part, 0, 1, 'UTF-8'))->take(-2)->implode('') ?: 'HV' }}"
                            data-default-label="{{ $joinButtonLabel }}"
                        >
                            <span class="sn-td-cta-label">{{ $joinButtonLabel }}</span>
                        </x-sunny.button>
                    </form>
                @endif
            </div>
        </header>

        {{-- Tiêu đề buổi học (2 dòng: Buổi X / Tên bài) --}}
        <div class="sn-session-headline">
            <h3 class="sn-session-headline-title">
                <span class="sn-session-headline-prefix">{{ $sessionPrefix !== '' ? $sessionPrefix : ($sessionTitle !== '' ? $sessionTitle : $scheduleLabel) }}</span>
                @if ($sessionTopic !== '')
                    <span class="sn-session-headline-topic">{{ $sessionTopic }}</span>
                @endif
            </h3>
        </div>

        <!-- White Cards Grid: Giờ học & Sẵn sàng buổi học (Figma Node #317:12132) -->
        <div class="sn-session-cards-grid">
            <!-- Card 1: Giờ học (Figma Node #317:12133) -->
            <div class="sn-session-white-card sn-session-time-card">
                <div class="sn-session-card-header">
                    <span class="sn-session-cal-icon-box">
                        <img src="{{ asset('assets/images/figma-calendar.svg') }}" alt="Giờ học" width="20" height="20">
                    </span>
                    <span class="sn-session-cal-label">Giờ học</span>
                </div>
                <div class="sn-session-time-body">
                    @if ($scheduleTime !== '')
                        <div class="sn-session-time-highlight">{{ $scheduleTime }}</div>
                    @elseif ($timeLabel !== '')
                        <div class="sn-session-time-highlight">{{ $timeLabel }}</div>
                    @else
                        <div class="sn-session-time-highlight">Chưa có giờ học</div>
                    @endif

                    @if ($scheduleDate !== '')
                        <div class="sn-session-date-sub">{{ $scheduleDate }}</div>
                    @elseif ($durationLabel !== '')
                        <div class="sn-session-date-sub">Thời lượng: {{ $durationLabel }}</div>
                    @else
                        <div class="sn-session-date-sub">Lịch học trực tuyến SUNNY</div>
                    @endif
                </div>
            </div>

            <!-- Card 2: Sẵn sàng buổi học (Figma Node #317:12141) -->
            <div class="sn-session-white-card sn-session-ready-card">
                <div class="sn-session-ready-content">
                    <h4 class="sn-session-ready-title">Bạn đã <span class="sn-session-ready-highlight">sẵn sàng</span> cho buổi học sắp tới chưa?</h4>
                    <p class="sn-session-ready-desc">Ôn lại bài để tự tin hơn nhé!</p>
                </div>
                <div class="sn-session-ready-visual">
                    <img src="{{ asset('assets/images/figma-ready-mascot.png') }}?v=2" alt="Sẵn sàng" class="sn-session-ready-img" width="240" height="140" loading="lazy">
                </div>
            </div>
        </div>

        @if ($canJoinClass && ! empty($session['waiting_teacher']))
            <p class="text-xs text-amber-700 bg-amber-50 p-3 rounded-xl border border-amber-200 mt-2 flex items-center gap-2">
                <i class="fa-solid fa-hourglass-half"></i>
                <span>Giáo viên chưa vào lớp — bạn vẫn có thể vào phòng trước và chuẩn bị micro, tai nghe.</span>
            </p>
        @endif
    </article>

    @if ($startTs !== null && $endTs !== null && $overviewStatus !== 'ended')
        <script>
            (function () {
                var box = document.querySelector('[data-sn-schedule-box]');
                if (!box) return;

                var startTs = parseInt(box.getAttribute('data-start-ts') || '', 10);
                var endTs = parseInt(box.getAttribute('data-end-ts') || '', 10);
                var serverNow = parseInt(box.getAttribute('data-now-ts') || '', 10);
                var initialStatus = box.getAttribute('data-status') || '';
                var initialCanJoin = box.getAttribute('data-can-join') === '1';
                if (!startTs || !endTs || !serverNow) return;

                var clockOffset = serverNow - Math.floor(Date.now() / 1000);
                var labelEl = box.querySelector('[data-sn-status-label]');
                var earlyWindowSec = {{ \App\Services\StudentOverviewService::JOIN_BEFORE_START_MINUTES * 60 }};
                var reloaded = false;

                function formatCountdown(secLeft) {
                    if (secLeft <= 0) return 'Còn 1p';
                    if (secLeft < 3600) {
                        return 'Còn ' + Math.max(1, Math.ceil(secLeft / 60)) + 'p';
                    }
                    if (secLeft < 86400) {
                        var h = Math.floor(secLeft / 3600);
                        var m = Math.floor((secLeft % 3600) / 60);
                        return m > 0 ? ('Còn ' + h + 'h ' + m + 'p') : ('Còn ' + h + 'h');
                    }
                    return 'Còn ' + Math.floor(secLeft / 86400) + ' ngày';
                }

                function tick() {
                    if (reloaded) return;
                    var now = Math.floor(Date.now() / 1000) + clockOffset;

                    if (initialStatus === 'live' && now > endTs) {
                        reloaded = true;
                        window.location.reload();
                        return;
                    }

                    if (initialStatus === 'countdown') {
                        var secLeft = startTs - now;
                        if (secLeft <= 0) {
                            reloaded = true;
                            window.location.reload();
                            return;
                        }
                        if (!initialCanJoin && secLeft <= earlyWindowSec) {
                            reloaded = true;
                            window.location.reload();
                            return;
                        }
                        if (labelEl) {
                            labelEl.textContent = formatCountdown(secLeft);
                        }
                    }
                }

                window.setInterval(tick, 15000);
            })();
        </script>
    @endif
@else
    <article class="sn-next-session-box text-center py-10" aria-label="Chưa có lịch học">
        <div class="w-16 h-16 rounded-2xl bg-orange-50 text-orange-500 flex items-center justify-center text-2xl mx-auto mb-3">
            <i class="fa-solid fa-calendar-day"></i>
        </div>
        <h4 class="font-bold text-slate-800 text-lg mb-1">{{ $scheduleLabel }}</h4>
        @if (trim((string) ($nextSchedule['detail'] ?? '')) !== '')
            <p class="text-sm text-slate-500 max-w-md mx-auto">{{ $nextSchedule['detail'] }}</p>
        @else
            <p class="text-sm text-slate-500 max-w-md mx-auto">Giáo viên sẽ cập nhật lịch học sớm nhất có thể.</p>
        @endif
    </article>
@endif
