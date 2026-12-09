@props(['status'])

@if ($status)
    <div {{ $attributes->merge(['class' => 'mb-4 rounded-xl bg-success-bg px-3.5 py-2.5 text-sm font-medium text-success-ink']) }}>
        {{ $status }}
    </div>
@endif
