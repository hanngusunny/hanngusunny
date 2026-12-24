@php
    $pwaThemeColor = $pwaThemeColor ?? '#EFF5FD';
    $pwaStatusBarStyle = $pwaStatusBarStyle ?? 'default';
    $v180 = @filemtime(public_path('assets/images/pwa-icon-180.png')) ?: 1;
    $v192 = @filemtime(public_path('assets/images/pwa-icon-192.png')) ?: 1;
    $v512 = @filemtime(public_path('assets/images/pwa-icon-512.png')) ?: 1;
@endphp
<meta name="theme-color" content="{{ $pwaThemeColor }}">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="{{ $pwaStatusBarStyle }}">
<meta name="application-name" content="Hàn Ngữ SUNNY">
<meta name="apple-mobile-web-app-title" content="Hàn Ngữ SUNNY">
<meta name="format-detection" content="telephone=no">
<link rel="manifest" href="{{ route('pwa.manifest.root') }}">
<link rel="icon" type="image/png" href="{{ asset('assets/images/favicon.png') }}">
<link rel="icon" type="image/png" sizes="192x192" href="{{ asset('assets/images/pwa-icon-192.png') }}?v={{ $v192 }}">
<link rel="icon" type="image/png" sizes="512x512" href="{{ asset('assets/images/pwa-icon-512.png') }}?v={{ $v512 }}">
<link rel="apple-touch-icon" sizes="180x180" href="{{ asset('assets/images/pwa-icon-180.png') }}?v={{ $v180 }}">
