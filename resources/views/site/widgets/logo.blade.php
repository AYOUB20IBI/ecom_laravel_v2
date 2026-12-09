<a href="{{ route('home') }}" class="font-heading inline-flex text-xl font-bold tracking-tight md:text-2xl">
    @if ($store['logo'])
        <img src="{{ \Illuminate\Support\Facades\Storage::url($store['logo']) }}" alt="{{ $store['name'] }}" class="h-9 w-auto md:h-11">
    @else
        {{ $store['name'] }}
    @endif
</a>
