{{-- Storefront layout (Blade + Alpine + Tailwind). --}}
@php
    use App\Support\Theme;
    $store = \App\Models\Setting::group('store');
    $theme = \App\Models\Setting::group('theme');
    $mainMenu = \App\Models\Menu::resolved('main-menu');
    $footerMenu = \App\Models\Menu::resolved('footer');
    $font = array_key_exists($theme['font'] ?? '', Theme::FONTS) ? $theme['font'] : 'Inter';
    $headingFont = array_key_exists($theme['heading_font'] ?? '', Theme::FONTS) ? $theme['heading_font'] : $font;
    // Header / footer built with the page builder (Boutique en ligne › Modèles).
    $customHeader = \App\Support\ThemeParts::active('header');
    $customFooter = \App\Support\ThemeParts::active('footer');
    $pageTitle = isset($title) ? $title.' — '.$store['name'] : $store['name'];
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $description ?? ($store['name'].' — boutique en ligne') }}">
    <link rel="canonical" href="{{ $canonical ?? url()->current() }}">
    <meta property="og:site_name" content="{{ $store['name'] }}">
    <meta property="og:title" content="{{ $title ?? $store['name'] }}">
    <meta property="og:description" content="{{ $description ?? '' }}">
    <meta property="og:type" content="{{ $ogType ?? 'website' }}">
    <meta property="og:url" content="{{ $canonical ?? url()->current() }}">
    <meta property="og:locale" content="fr_FR">
    @if (! empty($ogImage))
        <meta property="og:image" content="{{ url($ogImage) }}">
        <meta property="og:image:alt" content="{{ $ogImageAlt ?? ($title ?? $store['name']) }}">
        <meta name="twitter:image" content="{{ url($ogImage) }}">
    @endif
    <meta name="twitter:card" content="{{ ! empty($ogImage) ? 'summary_large_image' : 'summary' }}">
    <meta name="twitter:title" content="{{ $title ?? $store['name'] }}">
    @if (! empty($description))<meta name="twitter:description" content="{{ $description }}">@endif
    @if (request()->routeIs('home'))
        {{-- Store identity and site search for Google (schema.org). --}}
        <script type="application/ld+json">{!! json_encode([
            '@context' => 'https://schema.org',
            '@graph' => array_values(array_filter([
                array_filter([
                    '@type' => 'Organization',
                    'name' => $store['name'],
                    'url' => route('home'),
                    'logo' => ! empty($store['logo']) ? \Illuminate\Support\Facades\Storage::disk('public')->url($store['logo']) : null,
                    'email' => $store['email'] ?: null,
                    'telephone' => $store['phone'] ?: null,
                ]),
                [
                    '@type' => 'WebSite',
                    'name' => $store['name'],
                    'url' => route('home'),
                    'potentialAction' => ['@type' => 'SearchAction', 'target' => route('search').'?q={search_term_string}', 'query-input' => 'required name=search_term_string'],
                ],
            ])),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    @endif
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
    <link rel="stylesheet" href="{{ Theme::fontUrl($font) }}">
    @if ($headingFont !== $font)<link rel="stylesheet" href="{{ Theme::fontUrl($headingFont) }}">@endif
    {{-- Fonts used by the builder header / footer (e.g. Raleway in the « Pied de page complet »). --}}
    @foreach (Theme::fontUrlsIn(collect([$customHeader, $customFooter])->filter()->map(fn ($p) => $p['css'].$p['custom_css'])->implode(' '), [$font, $headingFont]) as $fontUrl)
        <link rel="stylesheet" href="{{ $fontUrl }}">
    @endforeach
    @vite(['resources/css/app.css', 'resources/js/site.js'])
    <style>
        :root {
            --store-primary: {{ Theme::safeColor($theme['primary_color'] ?? null, '#1a1a1a') }};
            --store-accent: {{ Theme::safeColor($theme['accent_color'] ?? null, '#008060') }};
            --store-bg: {{ Theme::safeColor($theme['background_color'] ?? null, '#ffffff') }};
            --store-radius: 14px;
            --store-font: '{{ $font }}', ui-sans-serif, system-ui, sans-serif;
            --store-heading-font: '{{ $headingFont }}', ui-sans-serif, system-ui, sans-serif;
        }
        .store { font-family: var(--store-font); background: var(--store-bg); }
        .store h1, .store h2, .store h3, .store .font-heading { font-family: var(--store-heading-font); }
    </style>
    {{-- Each part's CSS stays inside it (CssScope): a footer rule never restyles the page. --}}
    @foreach (array_filter(['.ce-header' => $customHeader, '.ce-footer' => $customFooter]) as $scope => $part)
        <style>{!! \App\Support\CssScope::scope($part['css'].PHP_EOL.$part['custom_css'], $scope) !!}</style>
    @endforeach
    @include('site.partials.google-tags')
    {{ $head ?? '' }}
</head>
<body class="store flex min-h-screen flex-col text-[#1a1a1a] antialiased" data-page="{{ request()->routeIs('home') ? 'home' : 'other' }}">
    @if (preg_match('/^GTM-[A-Z0-9]{4,12}$/', (string) \App\Models\Setting::get('google.gtm_id')))
        <noscript><iframe src="https://www.googletagmanager.com/ns.html?id={{ \App\Models\Setting::get('google.gtm_id') }}" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
    @endif
    @include('site.partials.admin-bar')
    <a href="#contenu" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2">Aller au contenu</a>

    @if ($customHeader)
        <header class="ce-header">{!! \App\Support\PageBuilder::render($customHeader['html']) !!}</header>
    @else
        @include('site.partials.default-header')
    @endif

    <main id="contenu" class="flex-1">
        {{ $slot }}
    </main>

    @if ($customFooter)
        <footer class="ce-footer">{!! \App\Support\PageBuilder::render($customFooter['html']) !!}</footer>
    @else
        @include('site.partials.default-footer')
    @endif

    <x-ui.toast />
    @foreach (array_filter([$customHeader, $customFooter]) as $part)
        @if ($part['custom_js'] !== '')<script>{!! \App\Support\PageBuilder::scriptForOutput($part['custom_js']) !!}</script>@endif
    @endforeach
    {{ $scripts ?? '' }}
</body>
</html>
