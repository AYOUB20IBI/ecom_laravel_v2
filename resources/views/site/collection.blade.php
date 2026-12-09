<x-layouts::site :title="$collection->seo_title ?: $collection->title"
                 :description="$collection->seo_description ?: \Illuminate\Support\Str::limit(strip_tags((string) $collection->description), 160)"
                 :og-image="($seoImage = \App\Support\Seo\SeoImage::for($collection))['url'] ?? null" :og-image-alt="$seoImage['alt'] ?? null"
                 :canonical="route('collections.show', $collection->slug)">
    @if ($layout)
        {{-- Modèle « Page collection » (constructeur). --}}
        <x-slot:head><style>{!! \App\Support\CssScope::scope($layout->css.PHP_EOL.$layout->custom_css, '.ce-layout') !!}</style></x-slot:head>
        <div class="ce-page ce-layout">
            {!! \App\Support\LayoutTemplate::render($layout, [
                'title' => $collection->title, 'count' => (string) $products->total(), 'image' => $collection->exists ? $collection->imageUrl() : null,
            ], fn (string $block) => view('site.collection.'.$block, ['collection' => $collection, 'products' => $products, 'filters' => $filters, 'sort' => $sort, 'types' => $types])->render()) !!}
        </div>
    @else
    <div class="mx-auto max-w-7xl px-4 pt-10 sm:px-6 lg:pt-14">
        @include('site.collection.breadcrumb')
        <h1 class="text-3xl font-bold tracking-tight sm:text-5xl">{{ $collection->title }}</h1>
        @include('site.collection.description')
    </div>

    @include('site.collection.products')
    @endif
    <x-site.google-event name="view_item_list" :params="[
        'item_list_id' => (string) ($collection->slug ?? 'all'),
        'item_list_name' => $collection->title,
        'items' => $products->values()->map(fn ($p, $i) => array_filter([
            'item_id' => (string) $p->id,
            'item_name' => $p->title,
            'item_brand' => $p->vendor,
            'index' => $i,
            'price' => $p->min_price !== null ? (float) \App\Support\Money::toDecimal(\App\Support\Money::toCents((string) $p->min_price)) : null,
        ], fn ($v) => $v !== null))->all(),
    ]" />
</x-layouts::site>
