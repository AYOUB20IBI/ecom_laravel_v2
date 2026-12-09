@if ($products->isNotEmpty())
    <div class="grid {{ $cols }} gap-x-4 gap-y-10 md:gap-x-6">
        @foreach ($products as $product)
            <x-site.product-card :product="$product" />
        @endforeach
    </div>
@endif
