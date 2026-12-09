{{--
    Shopify « Modifications non enregistrées » bar. Put inside a Livewire form view.
    Shows while any wire:model value differs from the server state.
    <x-ui.save-bar save="save" />
--}}
@props([
    'save' => 'save',
    'discard' => null, // URL or null to reload the page
])

<div wire:dirty.flex class="fixed inset-x-0 top-0 z-50 hidden h-14 items-center bg-topbar px-4 text-white">
    <div class="mx-auto flex w-full max-w-5xl items-center justify-between gap-4">
        <div class="flex items-center gap-2 text-sm font-semibold">
            <flux:icon.exclamation-triangle variant="micro" class="size-4 text-[#ffb800]" />
            Modifications non enregistrées
        </div>
        <div class="flex items-center gap-2">
            <button type="button" onclick="window.location.href = @js($discard ?? '') || window.location.href"
                    class="h-8 rounded-lg bg-white/10 px-3 text-sm font-semibold hover:bg-white/20">Ignorer</button>
            <button type="button" wire:click="{{ $save }}" wire:loading.attr="disabled" wire:target="{{ $save }}"
                    class="h-8 rounded-lg bg-white px-3 text-sm font-semibold text-ink hover:bg-white/90 disabled:opacity-60">Enregistrer</button>
        </div>
    </div>
</div>
