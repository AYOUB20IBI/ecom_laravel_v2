{{-- Prix normal / prix promo (b7al WooCommerce) + coût, profit, marge. $v = variant index. --}}
<div x-data="{
        num(value) { const n = parseFloat(String(value ?? '').replace(/\s/g, '').replace(',', '.')); return isNaN(n) ? null : n },
        get regular() { return this.num($wire.variants[{{ $v }}]?.regular_price) },
        get sale() { return this.num($wire.variants[{{ $v }}]?.sale_price) },
        get cost() { return this.num($wire.variants[{{ $v }}]?.cost) },
        get price() { return this.sale !== null ? this.sale : this.regular },
        get onSale() { return this.sale !== null && this.regular !== null && this.sale < this.regular },
        get profit() { return (this.price === null || this.cost === null) ? null : this.price - this.cost },
     }">
    <div class="grid gap-4 sm:grid-cols-2">
        <x-ui.input label="Prix normal" wire:model="variants.{{ $v }}.regular_price" inputmode="decimal" :suffix="$currency" />
        <div>
            <x-ui.input label="Prix promo" wire:model="variants.{{ $v }}.sale_price" inputmode="decimal" :suffix="$currency" placeholder="—" help="Laisser vide sans promotion. Le prix normal s’affiche alors barré." />
        </div>
    </div>
    <p x-show="onSale" x-cloak class="mt-2 inline-flex items-center gap-1.5 rounded-lg bg-success-bg px-2 py-1 text-xs font-medium text-success-ink">
        <flux:icon.tag variant="micro" class="size-3.5" />
        <span x-text="'En promotion : −' + Math.round((1 - sale / regular) * 100) + ' %'"></span>
    </p>
    <div class="mt-4 grid gap-4 border-t border-line pt-4 sm:grid-cols-3">
        <x-ui.input label="Coût par article" wire:model="variants.{{ $v }}.cost" inputmode="decimal" :suffix="$currency" help="Les clients ne le verront pas." />
        <div class="space-y-1">
            <span class="block text-sm">Profit</span>
            <p class="py-1.5 text-sm text-ink-subdued" x-text="profit === null ? '—' : profit.toFixed(2) + ' {{ $currency }}'"></p>
        </div>
        <div class="space-y-1">
            <span class="block text-sm">Marge</span>
            <p class="py-1.5 text-sm text-ink-subdued" x-text="(profit === null || !price) ? '—' : Math.round(profit / price * 1000) / 10 + ' %'"></p>
        </div>
    </div>
</div>
