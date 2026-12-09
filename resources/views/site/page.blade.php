<x-layouts::site :title="$page->seo_title ?: $page->title"
                 :description="$page->seo_description ?: \Illuminate\Support\Str::limit(trim(strip_tags((string) $page->body)), 160)"
                 :og-image="($seoImage = \App\Support\Seo\SeoImage::for($page))['url'] ?? null" :og-image-alt="$seoImage['alt'] ?? null"
                 :canonical="($isHome ?? false) ? route('home') : route('pages.show', $page->slug)">
    @if ($page->usesBuilder())
        {{-- Constructeur de pages: HTML and CSS were sanitized on save (PageBuilder); JS is owner-only. --}}
        @if ($page->builder_css || $page->custom_css)
            <x-slot:head><style>{!! \App\Support\CssScope::scope($page->builder_css.PHP_EOL.$page->custom_css, '.ce-page') !!}</style></x-slot:head>
        @endif
        <div class="ce-page">{!! \App\Support\PageBuilder::render($page->body) !!}</div>
        @if ($page->custom_js)
            <x-slot:scripts><script>{!! \App\Support\PageBuilder::scriptForOutput($page->custom_js) !!}</script></x-slot:scripts>
        @endif
    @else
        <article class="mx-auto max-w-3xl px-4 py-14 sm:px-6 lg:py-20">
            <h1 class="text-center text-3xl font-bold tracking-tight sm:text-5xl">{{ $page->title }}</h1>
            <div class="prose-store mt-10 text-[16px] leading-relaxed text-black/75">{!! $page->body !!}</div>
        </article>
    @endif
</x-layouts::site>
