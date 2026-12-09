{{-- GA4 / Tag Manager e-commerce event (Paramètres › Google et SEO › événements e-commerce). --}}
@props(['name', 'params' => []])
@php
    $google = \App\Models\Setting::group('google');
    $on = $google['track_ecommerce'] && ($google['ga_id'] || $google['gtm_id']);
@endphp
@if ($on)
    <script>
        (function () {
            const params = @js($params);
            window.dataLayer = window.dataLayer || [];
            @if ($google['ga_id']) if (typeof gtag === 'function') gtag('event', @js($name), params); @endif
            @if ($google['gtm_id']) dataLayer.push({ ecommerce: null }); dataLayer.push({ event: @js($name), ecommerce: params }); @endif
        })();
    </script>
@endif
