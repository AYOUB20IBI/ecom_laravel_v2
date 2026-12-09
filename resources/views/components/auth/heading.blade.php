@props(['title', 'description' => null])

<div class="mb-6">
    <h1 class="text-2xl font-bold tracking-tight text-ink">{{ $title }}</h1>
    @if ($description)
        <p class="mt-1.5 text-sm text-ink-subdued">{{ $description }}</p>
    @endif
</div>
