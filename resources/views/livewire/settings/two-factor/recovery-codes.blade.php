<div class="rounded-xl border border-line p-4" wire:cloak x-data="{ show: false }">
    <p class="flex items-center gap-2 text-sm font-semibold"><flux:icon.lock-closed variant="micro" class="size-4" /> Codes de récupération</p>
    <p class="mt-1 text-sm text-ink-subdued">Ils vous permettent de récupérer l'accès si vous perdez votre téléphone. Conservez-les dans un gestionnaire de mots de passe.</p>

    <div class="mt-3 flex flex-wrap gap-2">
        <x-ui.button size="sm" icon="eye" x-show="!show" wire:click="viewRecoveryCodes" x-on:click="show = true">Afficher les codes</x-ui.button>
        <x-ui.button size="sm" icon="eye-slash" x-show="show" x-cloak x-on:click="show = false">Masquer les codes</x-ui.button>
        @if (filled($recoveryCodes))
            <x-ui.button size="sm" icon="arrow-path" x-show="show" x-cloak wire:click="regenerateRecoveryCodes" wire:confirm="Générer de nouveaux codes ? Les anciens ne fonctionneront plus.">Régénérer</x-ui.button>
        @endif
    </div>

    <div x-show="show" x-cloak class="mt-3 space-y-2">
        @error('recoveryCodes')<p class="rounded-lg bg-critical-bg px-3 py-2 text-sm text-critical-ink">{{ $message }}</p>@enderror
        @if (filled($recoveryCodes))
            <div class="grid grid-cols-2 gap-1 rounded-lg bg-surface-subdued p-3 font-mono text-xs" role="list" aria-label="Codes de récupération">
                @foreach ($recoveryCodes as $code)
                    <div role="listitem" class="select-text" wire:loading.class="opacity-50">{{ $code }}</div>
                @endforeach
            </div>
            <p class="text-xs text-ink-subdued">Chaque code ne peut être utilisé qu'une seule fois.</p>
        @endif
    </div>
</div>
