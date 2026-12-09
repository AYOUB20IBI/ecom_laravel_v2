<x-ui.page title="Fichiers" full>
    <x-slot:actions>
        <x-ui.button icon="arrow-path" wire:click="refresh" loading="refresh">Actualiser</x-ui.button>
        <label class="inline-flex h-9 cursor-pointer items-center rounded-full bg-[#1a1a1a] px-4 text-sm font-semibold text-white shadow-btn-primary hover:bg-black">
            Téléverser des fichiers
            <input type="file" multiple wire:model="uploads" accept="image/jpeg,image/png,image/webp,image/gif,application/pdf" class="sr-only">
        </label>
    </x-slot:actions>

    <x-ui.card :padding="false"
               x-data="{ over: false }" @dragover.prevent="over = true" @dragleave.prevent="over = false"
               @drop.prevent="over = false; $wire.uploadMultiple('uploads', $event.dataTransfer.files)"
               ::class="over && 'ring-2 ring-ink-link'">
        <div class="flex items-center gap-3 border-b border-line px-3 py-2">
            <div class="flex-1"><x-ui.input wire:model.live.debounce.400ms="search" placeholder="Rechercher des fichiers" label="Rechercher" label-hidden search maxlength="100" /></div>
            <div class="w-52"><x-ui.select wire:model.live="source" :options="$sources" label="Source" label-hidden chip /></div>
            <span class="whitespace-nowrap text-xs text-ink-subdued">{{ $total }} fichier{{ $total > 1 ? 's' : '' }}</span>
            <span wire:loading wire:target="uploads" class="text-xs text-ink-subdued">Téléversement…</span>
        </div>
        @error('uploads.*') <p class="px-4 pt-2 text-sm text-critical-ink">{{ $message }}</p> @enderror
        @error('uploads') <p class="px-4 pt-2 text-sm text-critical-ink">{{ $message }}</p> @enderror

        @if ($files->isEmpty())
            <x-ui.empty-state heading="Aucun fichier" icon="photo">Glissez-déposez des images ou des PDF ici. Les images des produits, collections, articles et de la boutique apparaissent aussi ici.</x-ui.empty-state>
        @else
            <div class="grid grid-cols-2 gap-3 p-4 sm:grid-cols-4 lg:grid-cols-6">
                @foreach ($files as $file)
                    @php $uses = $usage[$file->path] ?? []; @endphp
                    <div wire:key="m-{{ $file->id }}" class="group overflow-hidden rounded-xl border border-line bg-white" x-data="{ copied: false }">
                        <div class="relative flex aspect-square items-center justify-center bg-surface-subdued">
                            <span class="absolute left-1.5 top-1.5 rounded-md bg-white/90 px-1.5 py-0.5 text-[11px] font-medium text-ink shadow-sm">{{ \App\Support\MediaLibrary::sourceOf($file->path) }}</span>
                            @if ($file->isImage())
                                <img src="{{ $file->url() }}" alt="{{ $file->alt }}" class="size-full object-cover" loading="lazy">
                            @else
                                <flux:icon.document-text class="size-10 text-ink-subdued" />
                            @endif
                        </div>
                        <div class="space-y-1 p-2">
                            <p class="truncate text-xs font-medium" title="{{ $file->original_name }}">{{ $file->original_name }}</p>
                            <p class="text-[11px] text-ink-subdued">{{ number_format($file->size / 1024, 0, ',', ' ') }} Ko @if ($file->width) · {{ $file->width }}×{{ $file->height }} @endif</p>
                            @if ($uses)
                                <p class="truncate text-[11px]" title="{{ collect($uses)->map(fn ($u) => $u['type'].' : '.$u['name'])->implode(', ') }}">
                                    <span class="text-ink-subdued">Utilisé :</span>
                                    @if ($uses[0]['url'])
                                        <a href="{{ $uses[0]['url'] }}" wire:navigate class="text-ink-link hover:underline">{{ $uses[0]['name'] }}</a>
                                    @else
                                        {{ $uses[0]['name'] }}
                                    @endif
                                    @if (count($uses) > 1)<span class="text-ink-subdued">+{{ count($uses) - 1 }}</span>@endif
                                </p>
                            @else
                                <p class="text-[11px] text-ink-subdued">Non utilisé</p>
                            @endif
                            <div class="flex items-center gap-1 pt-1">
                                <button type="button" class="rounded-md p-1 text-ink-subdued hover:bg-black/5" title="Copier le lien"
                                        @click="copied = await $copy(@js($file->url()), 'Lien copié'); setTimeout(() => copied = false, 1500)">
                                    <flux:icon.link x-show="!copied" variant="micro" class="size-4" />
                                    <flux:icon.check x-show="copied" x-cloak variant="micro" class="size-4 text-success-ink" />
                                </button>
                                @if ($file->isImage())
                                    <button type="button" class="rounded-md p-1 text-ink-subdued hover:bg-black/5" title="Texte alternatif"
                                            @click="const alt = prompt('Texte alternatif', @js((string) $file->alt)); if (alt !== null) $wire.updateAlt({{ $file->id }}, alt)">
                                        <flux:icon.pencil variant="micro" class="size-4" />
                                    </button>
                                @endif
                                @if ($uses)
                                    <span class="ml-auto rounded-md p-1 text-ink-disabled" title="Utilisé : retirez-le d’abord pour le supprimer">
                                        <flux:icon.lock-closed variant="micro" class="size-4" />
                                    </span>
                                @else
                                    <button type="button" class="ml-auto rounded-md p-1 text-critical-ink hover:bg-critical-bg/60" title="Supprimer"
                                            wire:click="delete({{ $file->id }})" wire:confirm="Supprimer définitivement ce fichier ?">
                                        <flux:icon.trash variant="micro" class="size-4" />
                                    </button>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
            @if ($files->hasPages())<div class="border-t border-line px-4 py-2">{{ $files->links() }}</div>@endif
        @endif
    </x-ui.card>
</x-ui.page>
