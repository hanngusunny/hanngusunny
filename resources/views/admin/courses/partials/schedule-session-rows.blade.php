@php
    $sessions = $sessions ?? collect();
    $sessionGlobalNos = $sessionGlobalNos ?? [];
    $svc = app(\App\Services\CourseScheduleService::class);
@endphp
@foreach ($sessions as $session)
    @php
        $no = $sessionGlobalNos[(int) $session->id] ?? $session->sort_order;
        $date = $session->dateForInput();
        $start = $session->timeForInput($session->start_time);
        $end = $session->timeForInput($session->end_time);
        $phase = $session->livePhase();
        $ended = $phase === 'ended';
        if ($ended) { [$pl, $pt] = ['Đã học', 'neutral']; }
        elseif ($phase === 'live') { [$pl, $pt] = ['Đang học', 'success']; }
        elseif ($session->is_makeup) { [$pl, $pt] = ['Buổi bù', 'makeup']; }
        else { [$pl, $pt] = ['Sắp tới', 'info']; }
    @endphp
    <div class="ac-session-item" data-ac-session
        data-id="{{ $session->id }}" data-no="{{ $no }}" data-date="{{ $date }}"
        data-start="{{ $start }}" data-end="{{ $end }}" data-ended="{{ $ended ? '1' : '0' }}"
        data-update-url="{{ route('admin.courses.schedule.session.update', [$course->id, $session->id]) }}">
        <div class="ac-session-row" data-ac-row>
            <span class="ac-session-no">Buổi {{ $no }}</span>
            <span class="ac-session-date" data-ac-date-label>{{ $date !== '' ? $svc->formatVietnameseDateLabel($date, true) : 'Chưa xếp' }}</span>
            <span class="ac-session-time">{{ $start !== '' ? $start.' – '.$end : '—' }}</span>
            <span class="ac-session-title">{{ $session->title }}</span>
            <span class="ac-pill ac-pill--{{ $pt }}" data-ac-pill data-orig-label="{{ $pl }}" data-orig-tone="{{ $pt }}">{{ $pl }}</span>
            <div class="ac-row-actions">
                <button type="button" class="ac-icon-btn" data-ac-shift title="Lùi lịch" aria-label="Lùi lịch" @disabled($ended || $date === '')>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                </button>
                <button type="button" class="ac-icon-btn" data-ac-edit title="Sửa" aria-label="Sửa buổi" @disabled($ended)>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.85 2.85 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/></svg>
                </button>
            </div>
        </div>
    </div>
@endforeach
