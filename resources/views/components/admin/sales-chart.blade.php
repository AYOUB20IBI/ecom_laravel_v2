{{--
    Sales line chart (b7al Shopify Analyses): current period = solid line + soft area,
    previous period = dashed line (dash = secondary encoding, colour is not the only cue).
    Crosshair + tooltip on hover, legend, and a table view in <details>.
    <x-admin.sales-chart :points="$series" />
    points: [{label, full, sales, orders, prev_full, prev_sales, prev_orders}] (amounts in cents)
--}}
@props(['points' => [], 'height' => 240])

@php
    use App\Support\Money;
    $count = count($points);
    $hasPrev = $count > 0 && array_key_exists('prev_sales', $points[0]);
    $values = array_merge(array_column($points, 'sales'), $hasPrev ? array_column($points, 'prev_sales') : []);
    $max = max(1, ...($values ?: [0]));
    // Nice ceiling for the y-axis: 1, 2, 2.5, 5 × 10^n
    $mag = 10 ** floor(log10($max));
    $ceil = collect([1, 2, 2.5, 5, 10])->map(fn ($m) => $m * $mag)->first(fn ($v) => $v >= $max);
    $w = 1000; $h = $height; $padT = 10; $padB = 24;
    $plotH = $h - $padT - $padB;
    $x = fn (int $i) => $count > 1 ? $i * $w / ($count - 1) : $w / 2;
    $y = fn (int $v) => $padT + $plotH - ($v / $ceil) * $plotH;
    $line = fn (string $key) => collect($points)->map(fn ($p, $i) => ($i ? 'L' : 'M').round($x($i), 2).','.round($y($p[$key]), 2))->implode(' ');
    $area = $count ? $line('sales').' L'.round($x($count - 1), 2).','.($padT + $plotH).' L'.round($x(0), 2).','.($padT + $plotH).' Z' : '';
    $ticks = [0, $ceil / 2, $ceil];
    $labelEvery = max(1, (int) ceil($count / 7));
    $fmtAxis = fn ($cents) => $cents >= 100000 ? number_format($cents / 100000, $cents % 100000 ? 1 : 0, ',', ' ').' k' : number_format(intdiv((int) $cents, 100), 0, ',', ' ');
    $pct = fn (int $i) => $count > 1 ? $i / ($count - 1) * 100 : 50;
    // X labels: every Nth point, plus the last one when it isn't too close to the previous label
    $shown = array_values(array_filter(range(0, max(0, $count - 1)), fn ($i) => $count && $i % $labelEvery === 0));
    if ($count > 1 && ! in_array($count - 1, $shown, true) && ($count - 1 - end($shown)) >= $labelEvery / 2) {
        $shown[] = $count - 1;
    }
    $range = fn (string $a, string $b) => $a === $b ? $a : $a.' – '.$b;
@endphp

<div {{ $attributes->class('relative') }} x-data="{ i: null }">
    @if ($hasPrev && $count)
        <div class="mb-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-ink-subdued">
            <span class="flex items-center gap-1.5">
                <svg width="18" height="8" aria-hidden="true"><line x1="0" y1="4" x2="18" y2="4" stroke="#257de0" stroke-width="2" stroke-linecap="round" /></svg>
                {{ $range($points[0]['label'], $points[$count - 1]['label']) }}
            </span>
            <span class="flex items-center gap-1.5">
                <svg width="18" height="8" aria-hidden="true"><line x1="1" y1="4" x2="17" y2="4" stroke="#8fb9ec" stroke-width="2" stroke-dasharray="4 3" stroke-linecap="round" /></svg>
                Période précédente
            </span>
        </div>
    @endif

    <div class="flex gap-2">
        <div class="relative w-12 shrink-0 text-right text-[11px] text-ink-subdued" style="height: {{ $h }}px">
            @foreach ($ticks as $t)
                <span class="absolute right-0 -translate-y-1/2" style="top: {{ $y((int) $t) }}px">{{ $fmtAxis($t) }}</span>
            @endforeach
        </div>

        <div class="relative min-w-0 flex-1" @mouseleave="i = null">
            <svg viewBox="0 0 {{ $w }} {{ $h }}" preserveAspectRatio="none" class="block w-full overflow-visible" style="height: {{ $h }}px" role="img" aria-label="Ventes par période">
                <defs>
                    <linearGradient id="sales-area" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0" stop-color="#257de0" stop-opacity="0.16" />
                        <stop offset="1" stop-color="#257de0" stop-opacity="0" />
                    </linearGradient>
                </defs>
                @foreach ($ticks as $t)
                    <line x1="0" x2="{{ $w }}" y1="{{ $y((int) $t) }}" y2="{{ $y((int) $t) }}"
                          stroke="{{ $t == 0 ? '#c9c9c9' : '#ebebeb' }}" stroke-width="1" vector-effect="non-scaling-stroke" />
                @endforeach

                @if ($count > 1)
                    @if ($hasPrev)
                        <path d="{{ $line('prev_sales') }}" fill="none" stroke="#8fb9ec" stroke-width="2" stroke-dasharray="5 4"
                              stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
                    @endif
                    <path d="{{ $area }}" fill="url(#sales-area)" />
                    <path d="{{ $line('sales') }}" fill="none" stroke="#257de0" stroke-width="2"
                          stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
                @endif

                {{-- Hit targets: one column per point, wider than the mark --}}
                @foreach ($points as $idx => $p)
                    @php $half = $count > 1 ? $w / ($count - 1) / 2 : $w / 2; @endphp
                    <rect x="{{ max(0, $x($idx) - $half) }}" y="0" width="{{ $half * 2 }}" height="{{ $padT + $plotH }}" fill="transparent" tabindex="0"
                          aria-label="{{ $p['full'] }} : {{ Money::format($p['sales']) }}"
                          @mouseenter="i = {{ $idx }}" @focus="i = {{ $idx }}" @blur="i = null" />
                @endforeach
            </svg>

            {{-- X labels (HTML so they don't stretch) --}}
            @foreach ($points as $idx => $p)
                @if (in_array($idx, $shown, true))
                    <span @class(['pointer-events-none absolute whitespace-nowrap text-[11px] text-ink-subdued', '-translate-x-1/2' => $idx > 0 && $idx < $count - 1, '-translate-x-full' => $idx === $count - 1 && $count > 1])
                          style="left: {{ $pct($idx) }}%; top: {{ $h - 16 }}px">{{ $p['label'] }}</span>
                @endif
            @endforeach

            {{-- Crosshair, markers and tooltip --}}
            @foreach ($points as $idx => $p)
                <div x-show="i === {{ $idx }}" x-cloak class="pointer-events-none">
                    <span class="absolute w-px bg-[#c9c9c9]" style="left: {{ $pct($idx) }}%; top: {{ $padT }}px; height: {{ $plotH }}px"></span>
                    @if ($hasPrev)
                        <span class="absolute size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-[#8fb9ec] shadow-sm" style="left: {{ $pct($idx) }}%; top: {{ $y($p['prev_sales']) }}px"></span>
                    @endif
                    <span class="absolute size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-[#257de0] shadow-sm" style="left: {{ $pct($idx) }}%; top: {{ $y($p['sales']) }}px"></span>

                    <div class="absolute top-0 z-10 w-64 rounded-xl bg-white px-3 py-2.5 text-xs shadow-popover"
                         style="{{ $pct($idx) > 60 ? 'right: calc('.(100 - $pct($idx)).'% + 12px)' : 'left: calc('.$pct($idx).'% + 12px)' }}">
                        <div class="flex items-start justify-between gap-3">
                            <span class="flex items-center gap-1.5 text-ink-subdued">
                                <svg width="12" height="6" aria-hidden="true"><line x1="0" y1="3" x2="12" y2="3" stroke="#257de0" stroke-width="2" /></svg>
                                {{ $p['full'] }}
                            </span>
                            <span class="whitespace-nowrap font-semibold text-ink">{{ Money::format($p['sales']) }}</span>
                        </div>
                        <p class="pl-[18px] text-ink-subdued">{{ $p['orders'] }} commande(s)</p>
                        @if ($hasPrev)
                            <div class="mt-1.5 flex items-start justify-between gap-3 border-t border-line pt-1.5">
                                <span class="flex items-center gap-1.5 text-ink-subdued">
                                    <svg width="12" height="6" aria-hidden="true"><line x1="0" y1="3" x2="12" y2="3" stroke="#8fb9ec" stroke-width="2" stroke-dasharray="3 2" /></svg>
                                    {{ $p['prev_full'] }}
                                </span>
                                <span class="whitespace-nowrap font-semibold text-ink">{{ Money::format($p['prev_sales']) }}</span>
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <details class="mt-2 text-sm">
        <summary class="cursor-pointer text-ink-subdued hover:text-ink">Afficher les données</summary>
        <div class="mt-2 max-h-64 overflow-y-auto">
            <x-ui.table>
                <x-slot:head>
                    <th>Période</th><th class="text-right">Commandes</th><th class="text-right">Ventes</th>
                    @if ($hasPrev)<th class="text-right">Période précédente</th>@endif
                </x-slot:head>
                @foreach ($points as $p)
                    <tr>
                        <td>{{ $p['full'] }}</td><td class="text-right">{{ $p['orders'] }}</td><td class="text-right">{{ Money::format($p['sales']) }}</td>
                        @if ($hasPrev)<td class="text-right text-ink-subdued">{{ Money::format($p['prev_sales']) }}</td>@endif
                    </tr>
                @endforeach
            </x-ui.table>
        </div>
    </details>
</div>
