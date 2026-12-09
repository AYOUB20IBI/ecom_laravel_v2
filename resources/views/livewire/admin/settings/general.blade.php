<x-admin.settings-shell title="Général">
    <x-ui.save-bar save="save" />

    <form wire:submit="save" class="space-y-4">
        <x-ui.card title="Détails de la boutique">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input label="Nom de la boutique" wire:model="name" class="sm:col-span-2" maxlength="120" />
                <x-ui.input label="Email de la boutique" type="email" wire:model="email" help="Les clients vous contactent à cette adresse." />
                <x-ui.input label="Téléphone" type="tel" wire:model="phone" />
                <x-ui.input label="Adresse" wire:model="address" class="sm:col-span-2" />
            </div>
        </x-ui.card>

        <x-ui.card title="Devise">
            <x-ui.select label="Devise de la boutique" wire:model="currency" :options="\App\Livewire\Admin\Settings\General::CURRENCIES" />
        </x-ui.card>

        <x-ui.card title="Logo">
            <div class="flex items-center gap-4">
                <div class="flex size-20 items-center justify-center overflow-hidden rounded-lg border border-dashed border-line-strong bg-surface-subdued">
                    @if ($logo && $logo->isPreviewable())
                        <img src="{{ $logo->temporaryUrl() }}" alt="" class="size-full object-contain">
                    @elseif ($logoPath)
                        <img src="{{ Storage::url($logoPath) }}" alt="Logo" class="size-full object-contain">
                    @else
                        <flux:icon.photo class="size-7 text-ink-subdued" />
                    @endif
                </div>
                <div class="space-y-2">
                    <label class="inline-flex">
                        <span class="inline-flex h-9 cursor-pointer items-center rounded-full border border-[#d4d4d4] bg-white px-4 text-sm font-semibold shadow-btn hover:bg-surface-hover">Choisir une image</span>
                        <input type="file" wire:model="logo" accept="image/png,image/jpeg,image/webp" class="sr-only">
                    </label>
                    @if ($logoPath)
                        <x-ui.button variant="plain" class="ml-3 text-critical-ink!" wire:click="removeLogo">Supprimer</x-ui.button>
                    @endif
                    <p class="text-xs text-ink-subdued">PNG, JPG ou WebP, 2 Mo max.</p>
                    @error('logo') <p class="text-sm text-critical-ink">{{ $message }}</p> @enderror
                </div>
            </div>
        </x-ui.card>

        <x-ui.card title="Icône de l'administration">
            <div class="flex items-center gap-4">
                <div class="flex size-20 items-center justify-center overflow-hidden rounded-2xl bg-black p-3">
                    @if ($icon && $icon->isPreviewable())
                        <img src="{{ $icon->temporaryUrl() }}" alt="" class="size-full rounded-[10px] object-cover">
                    @elseif ($iconPath)
                        <img src="{{ Storage::url($iconPath) }}" alt="Icône" class="size-full rounded-[10px] object-cover">
                    @else
                        <span class="flex size-full items-center justify-center rounded-[10px] bg-brand text-white"><flux:icon.shopping-bag variant="solid" class="size-6" /></span>
                    @endif
                </div>
                <div class="space-y-2">
                    <div class="flex items-center gap-3">
                        <label class="inline-flex">
                            <span class="inline-flex h-9 cursor-pointer items-center rounded-full border border-[#d4d4d4] bg-white px-4 text-sm font-semibold shadow-btn hover:bg-surface-hover">Choisir une image</span>
                            <input type="file" wire:model="icon" accept="image/png,image/jpeg,image/webp" class="sr-only">
                        </label>
                        @if ($iconPath)
                            <x-ui.button variant="plain" class="text-critical-ink!" wire:click="removeIcon">Supprimer</x-ui.button>
                        @endif
                    </div>
                    <p class="text-xs text-ink-subdued">Image carrée affichée dans la barre latérale et l'en-tête mobile. PNG, JPG ou WebP, 1 Mo max. Sans icône, le logo est utilisé.</p>
                    @error('icon') <p class="text-sm text-critical-ink">{{ $message }}</p> @enderror
                </div>
            </div>
        </x-ui.card>

        <div class="flex justify-end">
            <x-ui.button type="submit" variant="primary" loading="save">Enregistrer</x-ui.button>
        </div>
    </form>
</x-admin.settings-shell>
