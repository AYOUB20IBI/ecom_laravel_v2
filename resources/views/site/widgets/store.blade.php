@php $value = (string) ($store[$field] ?? ''); @endphp
@if ($value !== '')
    @if ($field === 'email')
        <a href="mailto:{{ $value }}" class="hover:underline">{{ $value }}</a>
    @elseif ($field === 'phone')
        <a href="tel:{{ preg_replace('/\s+/', '', $value) }}" class="hover:underline">{{ $value }}</a>
    @else
        <span class="whitespace-pre-line">{{ $value }}</span>
    @endif
@endif
