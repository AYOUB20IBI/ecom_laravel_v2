{{-- Paramètres › Google et SEO: Search Console tag, Google Analytics 4 and Tag Manager. --}}
@php
    $google = \App\Models\Setting::group('google');
    $gaId = preg_match('/^G-[A-Z0-9]{4,15}$/', (string) $google['ga_id']) ? $google['ga_id'] : null;
    $gtmId = preg_match('/^GTM-[A-Z0-9]{4,12}$/', (string) $google['gtm_id']) ? $google['gtm_id'] : null;
@endphp
@if ($google['verification'])
    <meta name="google-site-verification" content="{{ $google['verification'] }}">
@endif
@if ($gaId || $gtmId)
    <script>
        window.dataLayer = window.dataLayer || [];
        function gtag(){ dataLayer.push(arguments); }
        // Consent Mode v2: measurement on, advertising storage off by default.
        gtag('consent', 'default', { ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: 'granted' });
    </script>
    @if ($gtmId)
        <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer',@js($gtmId));</script>
    @endif
    @if ($gaId)
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ $gaId }}"></script>
        <script>gtag('js', new Date()); gtag('config', @js($gaId));</script>
    @endif
@endif
