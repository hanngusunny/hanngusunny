@php
    $isClassroomMeetingRoom = trim($__env->yieldContent('body_class')) === 'page-classroom-room';
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Lớp học online') · {{ config('app.name') }}</title>
    @include('partials.pwa-head', [
        'pwaThemeColor' => $isClassroomMeetingRoom ? '#101820' : '#EFF5FD',
        'pwaStatusBarStyle' => $isClassroomMeetingRoom ? 'black-translucent' : 'default',
    ])
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter+Tight:ital,wght@0,100..900;1,100..900&family=Noto+Sans+KR:wght@400;500;700&family=Nunito:ital,wght@0,400..900;1,400..900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    @if ($isClassroomMeetingRoom)
        <link rel="stylesheet" href="{{ asset('assets/css/classroom-meeting.css') }}?v={{ @filemtime(public_path('assets/css/classroom-meeting.css')) ?: 14 }}">
    @else
        <link rel="stylesheet" href="{{ asset('assets/css/office-shell.css') }}?v={{ @filemtime(public_path('assets/css/office-shell.css')) ?: 11 }}">
        <link rel="stylesheet" href="{{ asset('assets/css/classroom.css') }}?v={{ @filemtime(public_path('assets/css/classroom.css')) ?: 1 }}">
    @endif
    @stack('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/sunny-ds.css') }}?v={{ @filemtime(public_path('assets/css/sunny-ds.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/sunny-inputs.css') }}?v={{ @filemtime(public_path('assets/css/sunny-inputs.css')) }}">
</head>
<body class="cr-body @yield('body_class')">
    @yield('content')
    @if (session('success') || session('error') || session('info'))
        @php
            $flashType = session('error') ? 'error' : (session('success') ? 'success' : 'info');
            $flashMsg = session('error') ?: (session('success') ?: session('info'));
        @endphp
        <div
            id="classroomFlashToast"
            role="status"
            aria-live="polite"
            style="position:fixed;top:calc(18px + env(safe-area-inset-top, 0px));left:50%;transform:translateX(-50%);z-index:2000;display:inline-flex;align-items:center;gap:10px;padding:12px 18px;border-radius:12px;font-family:'Nunito',sans-serif;font-size:14px;font-weight:700;box-shadow:0 12px 28px rgba(15,23,41,.28);background:{{ $flashType === 'error' ? '#FCE9E9' : '#E8FBF2' }};color:{{ $flashType === 'error' ? '#B91C1C' : '#171C22' }};max-width:calc(100vw - 32px);"
        >
            <span>{{ $flashMsg }}</span>
        </div>
        <script>
            window.setTimeout(function () {
                var el = document.getElementById('classroomFlashToast');
                if (el) el.remove();
            }, 4200);
        </script>
    @endif
    <script src="{{ asset('assets/js/form-validation-vi.js') }}"></script>
    @include('partials.pwa-scripts')
    @stack('scripts')
</body>
</html>
