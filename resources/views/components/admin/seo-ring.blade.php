{{--
    « SEO Score » with its ring. Static: :score, :passed, :to-improve. Live (inside seoScore Alpine data): live.
    Green ≥ 80 (Bon référencement), amber ≥ 50 (Référencement moyen), red below (Référencement faible).
--}}
@props(['score' => null, 'passed' => 0, 'toImprove' => 0, 'live' => false, 'title' => 'SEO Score', 'detail' => null])
@php
    $circumference = 2 * M_PI * 34; // r = 34
    $tone = fn (?int $s) => $s === null ? 'none' : ($s >= 80 ? 'good' : ($s >= 50 ? 'medium' : 'poor'));
    $colors = ['good' => '#1f9d55', 'medium' => '#d48a00', 'poor' => '#d72c0d', 'none' => '#8a8a8a'];
    $labels = ['good' => 'Bon référencement', 'medium' => 'Référencement moyen', 'poor' => 'Référencement faible', 'none' => 'Pas encore analysé'];
    $static = $tone($score);
@endphp

<div {{ $attributes->class('flex items-center justify-between gap-4') }}
     @if ($live) x-data="{
         get tone() { return score >= 80 ? 'good' : (score >= 50 ? 'medium' : 'poor') },
         colors: {{ Js::from($colors) }},
         labels: {{ Js::from($labels) }},
     }" @endif>
    <div class="min-w-0">
        <p class="text-lg font-bold tracking-tight text-ink">{{ $title }}</p>
        <p class="mt-1 text-[15px] font-medium" style="color: {{ $colors[$static] }}"
           @if ($live) :style="'color:' + colors[tone]" x-text="labels[tone]" @endif>{{ $labels[$static] }}</p>
        <p class="mt-1 text-sm text-ink-subdued"
           @if ($live) x-text="((n) => n + (n > 1 ? ' tests réussis' : ' test réussi'))(checks.filter(c => c.status === 'good').length) + ' · ' + checks.filter(c => c.status !== 'good').length + ' à améliorer'" @endif>
            {{ $detail ?? $passed.($passed > 1 ? ' tests réussis' : ' test réussi').' · '.$toImprove.' à améliorer' }}
        </p>
    </div>

    <div class="relative size-[84px] shrink-0" role="img"
         aria-label="{{ $score === null ? 'Score SEO non disponible' : 'Score SEO '.$score.' sur 100' }}"
         @if ($live) :aria-label="'Score SEO ' + score + ' sur 100'" @endif>
        <svg viewBox="0 0 84 84" class="size-full -rotate-90">
            <circle cx="42" cy="42" r="34" fill="none" stroke="#ebebeb" stroke-width="8" />
            <circle cx="42" cy="42" r="34" fill="none" stroke-width="8" stroke-linecap="round"
                    stroke="{{ $colors[$static] }}" stroke-dasharray="{{ $circumference }}"
                    stroke-dashoffset="{{ $circumference * (1 - ($score ?? 0) / 100) }}"
                    class="transition-[stroke-dashoffset] duration-500"
                    @if ($live) :stroke="colors[tone]" :stroke-dashoffset="{{ $circumference }} * (1 - score / 100)" @endif />
        </svg>
        <div class="absolute inset-0 flex flex-col items-center justify-center leading-none">
            <span class="text-[26px] font-bold tabular-nums" style="color: {{ $colors[$static] }}"
                  @if ($live) :style="'color:' + colors[tone]" x-text="score" @endif>{{ $score ?? '—' }}</span>
            <span class="mt-0.5 text-[11px] text-ink-subdued">/ 100</span>
        </div>
    </div>
</div>
