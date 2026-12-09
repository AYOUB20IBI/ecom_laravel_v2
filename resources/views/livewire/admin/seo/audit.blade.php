@php
    use App\Support\Seo\SeoAudit;
    use App\Support\Seo\SeoScore;
    $dot = fn (string $status) => match ($status) { 'good' => 'bg-emerald-500', 'warning' => 'bg-amber-400', default => 'bg-critical' };
@endphp
<x-ui.page title="Audit SEO">
    <x-slot:actions>
        <x-ui.button href="{{ route('admin.settings.google') }}" wire:navigate icon="cog-6-tooth">Google, SEO et IA</x-ui.button>
    </x-slot:actions>

    <div class="grid gap-4 lg:grid-cols-3">
        {{-- Score global --}}
        <x-ui.card>
            <x-admin.seo-ring title="Score SEO de la boutique" :score="$overall"
                              :detail="$good.' page(s) réussie(s) · '.$toImprove.' à améliorer'" />
            <dl class="mt-4 space-y-1.5 text-sm">
                @foreach (SeoAudit::TYPES as $key => $label)
                    <div class="flex items-center justify-between">
                        <dt class="text-ink-subdued">{{ $label }}</dt>
                        <dd>
                            @if ($averages[$key] === null)
                                <span class="text-ink-disabled">—</span>
                            @else
                                <x-ui.badge :tone="SeoScore::tone($averages[$key])">{{ $averages[$key] }}/100</x-ui.badge>
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
            <p class="mt-4 text-xs text-ink-subdued">Moyenne des scores (titre, méta-description, contenu, mots du titre, image, URL). Le score de chaque fiche se met à jour pendant la saisie.</p>
        </x-ui.card>

        {{-- Contrôles techniques --}}
        <x-ui.card title="Contrôles techniques" class="lg:col-span-2">
            <x-slot:actions><x-ui.badge :tone="$technicalOk === count($technical) ? 'success' : 'attention'">{{ $technicalOk }}/{{ count($technical) }} OK</x-ui.badge></x-slot:actions>
            <ul class="divide-y divide-line">
                @foreach ($technical as $check)
                    <li class="flex items-start gap-3 py-2.5">
                        <span class="mt-1.5 size-2.5 shrink-0 rounded-full {{ $dot($check['status']) }}"></span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium">{{ $check['label'] }}</p>
                            <p class="break-words text-sm text-ink-subdued">{{ $check['message'] }}</p>
                        </div>
                        @if ($check['url'] && $check['status'] !== 'good')
                            <x-ui.button size="sm" href="{{ $check['url'] }}" wire:navigate>Corriger</x-ui.button>
                        @endif
                    </li>
                @endforeach
            </ul>
        </x-ui.card>
    </div>

    {{-- Pages de la boutique --}}
    <x-ui.card :padding="false" class="mt-4">
        <div class="border-b border-line"><x-ui.tabs :tabs="SeoAudit::TYPES" model="tab" :current="$tab" /></div>
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-2.5">
            <x-ui.checkbox wire:model.live="onlyToImprove" label="Seulement à améliorer (moins de 80)" />
            <span class="text-sm text-ink-subdued">{{ $items->total() }} élément(s), du plus faible au meilleur score</span>
        </div>

        @if ($items->isEmpty())
            <x-ui.empty-state heading="{{ $typeCount > 0 ?'Tout est au-dessus de 80 : bravo !' : 'Rien à analyser pour le moment.' }}" icon="magnifying-glass" />
        @else
            <ul class="divide-y divide-line">
                @foreach ($items as $item)
                    <li class="flex flex-wrap items-start gap-3 px-4 py-3" wire:key="seo-{{ $tab }}-{{ $item['id'] }}">
                        <span class="w-14 shrink-0"><x-ui.badge :tone="SeoScore::tone($item['score'])">{{ $item['score'] }}/100</x-ui.badge></span>
                        <div class="min-w-0 flex-1">
                            <p class="flex flex-wrap items-center gap-2 text-sm font-semibold">
                                <a href="{{ $item['url'] }}" wire:navigate class="hover:underline">{{ $item['title'] }}</a>
                                @unless ($item['published'])<x-ui.badge>Non publié</x-ui.badge>@endunless
                            </p>
                            @if ($item['issues'])
                                <ul class="mt-1 space-y-0.5 text-sm text-ink-subdued">
                                    @foreach (array_slice($item['issues'], 0, 3) as $issue)<li>· {{ $issue }}</li>@endforeach
                                    @if (count($item['issues']) > 3)<li class="text-xs">+ {{ count($item['issues']) - 3 }} autre(s) conseil(s)</li>@endif
                                </ul>
                            @else
                                <p class="mt-1 text-sm text-success-ink">Rien à améliorer.</p>
                            @endif
                        </div>
                        <x-ui.button size="sm" href="{{ $item['url'] }}" wire:navigate>Améliorer</x-ui.button>
                    </li>
                @endforeach
            </ul>
            @if ($items->hasPages())<div class="border-t border-line px-4 py-2">{{ $items->links() }}</div>@endif
        @endif
    </x-ui.card>
</x-ui.page>
