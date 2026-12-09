<x-admin.settings-shell title="Champs méta">
    <x-ui.card :padding="false">
        <div class="px-4 pb-3 pt-4">
            <h2 class="text-sm font-semibold text-ink">Définitions de champ méta</h2>
            <p class="mt-0.5 text-sm text-ink-subdued">Ajoutez une donnée personnalisée à une partie spécifique de votre boutique (matière, guide des tailles, date de livraison…).</p>
        </div>
        <ul class="border-t border-line">
            @foreach (\App\Models\MetafieldDefinition::OWNERS as $type => [$label, $icon])
                <li class="border-b border-line last:border-0">
                    <a href="{{ route('admin.settings.metafields.definitions', $type) }}" wire:navigate
                       class="flex items-center gap-3 px-4 py-3 text-sm hover:bg-surface-hover">
                        <flux:icon :name="$icon" variant="micro" class="size-4 text-ink-subdued" />
                        <span class="flex-1 font-medium text-ink">{{ $label }}</span>
                        <span class="tabular-nums text-ink-subdued">{{ (int) ($counts[$type] ?? 0) }}</span>
                        <flux:icon.chevron-right variant="micro" class="size-4 text-ink-subdued" />
                    </a>
                </li>
            @endforeach
        </ul>
    </x-ui.card>
</x-admin.settings-shell>
