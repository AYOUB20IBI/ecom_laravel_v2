{{-- Page collection · Description. Vars: $collection, $products, $filters, $sort, $types. --}}
@if ($collection->description)
    <div class="prose-store mt-4 max-w-2xl text-black/65">{!! $collection->description !!}</div>
@endif
