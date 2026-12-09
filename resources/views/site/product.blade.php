@php
    $store = \App\Models\Setting::group('store');
    $images = $product->images->values();
    $first = $product->variants->firstWhere('id', $initialId);
    $description = $product->seo_description ?: \Illuminate\Support\Str::limit(trim(strip_tags((string) $product->description)), 160);
    $jsonLd = [
        '@context' => 'https://schema.org',
        '@type' => 'Product',
        'name' => $product->title,
        'description' => $description,
        'image' => $images->map(fn ($i) => url($i->url()))->all(),
        'sku' => $first->sku,
        'brand' => $product->vendor ? ['@type' => 'Brand', 'name' => $product->vendor] : null,
        'offers' => $product->variants->map(fn ($v) => [
            '@type' => 'Offer',
            'price' => \App\Support\Money::toDecimal($v->price),
            'priceCurrency' => $store['currency'],
            'availability' => $v->isAvailable() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
            'url' => route('products.show', $product->slug),
        ])->all(),
    ];
@endphp

<x-layouts::site :title="$product->seo_title ?: $product->title" :description="$description"
                 :og-image="($seoImage = \App\Support\Seo\SeoImage::for($product))['url'] ?? null" :og-image-alt="$seoImage['alt'] ?? null" og-type="product" :canonical="route('products.show', $product->slug)">
    <x-slot:head>
        @if ($layout)<style>{!! \App\Support\CssScope::scope($layout->css.PHP_EOL.$layout->custom_css, '.ce-layout') !!}</style>@endif
        <script type="application/ld+json">{!! json_encode(array_filter($jsonLd), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    </x-slot:head>

    @if ($layout)
        {{-- Modèle « Fiche produit » (constructeur): blocks are the same partials as the default page. --}}
        <div class="ce-page ce-layout" x-data="productPage(@js($variants), {{ $initialId }}, @js($product->options->pluck('name')))">
            {!! \App\Support\LayoutTemplate::render($layout, [
                'title' => $product->title, 'vendor' => $product->vendor, 'type' => $product->product_type,
                'sku' => $first->sku, 'image' => $images->first()?->url(),
            ], fn (string $block) => view('site.product.'.$block, ['product' => $product, 'images' => $images, 'first' => $first, 'initialId' => $initialId, 'similar' => $similar])->render()) !!}
        </div>
    @else
    <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:py-12"
         x-data="productPage(@js($variants), {{ $initialId }}, @js($product->options->pluck('name')))">
        @include('site.product.breadcrumb')


        <div class="grid gap-10 lg:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)] lg:gap-16">
            {{-- Gallery --}}
            @include('site.product.gallery')

            {{-- Details --}}
            <div>
                @if ($product->vendor)<p class="text-xs uppercase tracking-[.16em] text-black/50">{{ $product->vendor }}</p>@endif
                <h1 class="mt-2 text-3xl font-bold leading-tight tracking-tight sm:text-4xl">{{ $product->title }}</h1>

                @include('site.product.price')

                @include('site.product.buy')

                @include('site.product.description')

                @include('site.product.details')
            </div>
        </div>

        @include('site.product.similar')
    </div>
    @endif

    <script>
        function productPage(variants, initialId, optionNames) {
            const initial = variants.find(v => v.id === initialId) ?? variants[0];
            return {
                variants,
                selected: [...(initial?.options ?? [])],
                qty: 1,
                image: initial?.image ?? 0,
                get variant() {
                    return this.variants.find(v => v.options.every((o, i) => o === this.selected[i])) ?? null;
                },
                choose(index, value) {
                    this.selected[index] = value;
                    if (!this.variant) {
                        const match = this.variants.find(v => v.options[index] === value && v.available) ?? this.variants.find(v => v.options[index] === value);
                        if (match) this.selected = [...match.options];
                    }
                    if (this.variant && this.variant.image !== null) this.image = this.variant.image;
                },
                isPossible(index, value) {
                    return this.variants.some(v => v.available && v.options[index] === value
                        && v.options.every((o, i) => i === index || i > index || o === this.selected[i]));
                },
            };
        }
    </script>
    <x-site.google-event name="view_item" :params="[
        'currency' => $store['currency'] ?? 'MAD',
        'value' => (float) \App\Support\Money::toDecimal($first->price),
        'items' => [[
            'item_id' => $first->sku ?: (string) $first->id,
            'item_name' => $product->title,
            'item_brand' => $product->vendor,
            'item_category' => $product->product_type,
            'item_variant' => $first->title(),
            'price' => (float) \App\Support\Money::toDecimal($first->price),
        ]],
    ]" />
</x-layouts::site>
