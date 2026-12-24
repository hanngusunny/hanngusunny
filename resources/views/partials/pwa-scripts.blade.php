@php
    $pwaRootScope = rtrim((string) (parse_url(url('/'), PHP_URL_PATH) ?: ''), '/').'/';
    $vRegister = @filemtime(public_path('assets/js/pwa-register.js')) ?: 1;
    $vInstall = @filemtime(public_path('assets/js/pwa-install.js')) ?: 1;
@endphp
<script>
    window.__SUNNY_PWA__ = {
        swUrl: @json(route('pwa.sw.root')),
        scope: @json($pwaRootScope),
        legacyScopeSuffix: '/app'
    };
</script>
<script src="{{ asset('assets/js/pwa-register.js') }}?v={{ $vRegister }}" defer></script>
<script src="{{ asset('assets/js/pwa-install.js') }}?v={{ $vInstall }}" defer></script>
