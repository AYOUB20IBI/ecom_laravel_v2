@php use App\Support\Money; @endphp
<x-ui.page :title="'Modifier la commande '.$order->name()" :back="route('admin.orders.show', $order)">
    @error('edit')<p class="mb-4 rounded-xl bg-critical-bg px-4 py-3 text-sm text-critical-ink">{{ $message }}</p>@enderror
    @error('order')<p class="mb-4 rounded-xl bg-critical-bg px-4 py-3 text-sm text-critical-ink">{{ $message }}</p>@enderror

    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_340px]">
        <div class="space-y-4">
            <x-ui.card title="Articles" :clip="false">
                {{-- Ajouter un produit --}}
                <div class="relative mb-3" x-data="{ open: true }" @click.outside="open = false">
                    <x-ui.input wire:model.live.debounce.300ms="productSearch" placeholder="Ajouter un produit : nom, SKU ou code-barres" label="Ajouter un produit" label-hidden search maxlength="100" x-on:focus="open = true" />
                    @if ($productSearch !== '')
                        <div x-show="open" class="absolute inset-x-0 top-full z-40 mt-1 max-h-80 overflow-y-auto rounded-xl bg-white p-1.5 shadow-popover">
                            @forelse ($results as $variant)
                                @php $img = ($variant->image ?? $variant->product->images->first())?->url(); @endphp
                                <button type="button" wire:click="addVariant({{ $variant->id }})" wire:key="res-{{ $variant->id }}"
                                        class="flex w-full items-center gap-3 rounded-lg px-2 py-1.5 text-left hover:bg-surface-selected">
                                    <span class="flex size-9 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-line bg-surface-subdued">
                                        @if ($img)<img src="{{ $img }}" alt="" class="size-full object-cover">@else<flux:icon.photo variant="micro" class="size-4 text-ink-disabled" />@endif
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-medium">{{ $variant->product->title }}</span>
                                        <span class="block truncate text-xs text-ink-subdued">{{ $variant->title() ?? 'Variante unique' }}@if ($variant->sku) · {{ $variant->sku }}@endif</span>
                                    </span>
                                    <span class="text-right">
                                        <span class="block whitespace-nowrap text-sm">{{ Money::format($variant->price) }}</span>
                                        <span @class(['block text-xs', 'text-critical-ink' => $variant->track_inventory && $variant->stock <= 0, 'text-ink-subdued' => ! ($variant->track_inventory && $variant->stock <= 0)])>
                                            {{ $variant->track_inventory ? $variant->stock.' en stock' : 'Non suivi' }}
                                        </span>
                                    </span>
                                </button>
                            @empty
                                <p class="px-2 py-3 text-sm text-ink-subdued">Aucun produit trouvé.</p>
                            @endforelse
                        </div>
                    @endif
                </div>

                <ul class="divide-y divide-line">
                    {{-- Articles de la commande --}}
                    @foreach ($order->items as $item)
                        @php
                            $qty = (int) ($quantities[$item->id] ?? $item->quantity);
                            $img = $item->product?->featuredImage?->url();
                        @endphp
                        <li class="flex items-center gap-3 py-3" wire:key="item-{{ $item->id }}">
                            <span @class(['flex size-11 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-line bg-surface-subdued', 'opacity-40' => $qty === 0])>
                                @if ($img)<img src="{{ $img }}" alt="" class="size-full object-cover">@else<flux:icon.photo variant="micro" class="size-4 text-ink-disabled" />@endif
                            </span>
                            <div @class(['min-w-0 flex-1', 'opacity-50' => $qty === 0])>
                                <p @class(['truncate text-sm font-medium', 'line-through' => $qty === 0])>{{ $item->title }}</p>
                                <p class="truncate text-xs text-ink-subdued">{{ $item->variant_title ?? 'Variante unique' }} · {{ Money::format($item->price) }}</p>
                                @if ($qty !== $item->quantity)
                                    <x-ui.badge :tone="$qty === 0 ? 'critical' : 'attention'" class="mt-1">{{ $qty === 0 ? 'Retiré' : 'Quantité : '.$item->quantity.' → '.$qty }}</x-ui.badge>
                                @endif
                            </div>
                            <div class="w-20">
                                <x-ui.input type="number" min="0" max="9999" wire:model.live.debounce.400ms="quantities.{{ $item->id }}" label="Quantité" label-hidden />
                            </div>
                            <span class="w-28 whitespace-nowrap text-right text-sm">{{ Money::format($item->price * $qty) }}</span>
                            @if ($qty === 0)
                                <x-ui.button variant="tertiary" size="sm" icon="arrow-uturn-left" wire:click="$set('quantities.{{ $item->id }}', '{{ $item->quantity }}')" aria-label="Rétablir" />
                            @else
                                <x-ui.button variant="tertiary" size="sm" icon="x-mark" wire:click="$set('quantities.{{ $item->id }}', '0')" aria-label="Retirer" />
                            @endif
                        </li>
                    @endforeach

                    {{-- Articles ajoutés --}}
                    @foreach ($added as $i => $line)
                        @php $new = $newLines[(int) $line['variant_id']] ?? null; $variant = $new['variant'] ?? null; @endphp
                        @continue(! $variant)
                        @php $img = ($variant->image ?? $variant->product->featuredImage)?->url(); @endphp
                        <li class="flex items-center gap-3 py-3" wire:key="added-{{ $variant->id }}">
                            <span class="flex size-11 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-line bg-surface-subdued">
                                @if ($img)<img src="{{ $img }}" alt="" class="size-full object-cover">@else<flux:icon.photo variant="micro" class="size-4 text-ink-disabled" />@endif
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium">{{ $variant->product->title }}</p>
                                <p class="truncate text-xs text-ink-subdued">{{ $variant->title() ?? 'Variante unique' }} · {{ Money::format($variant->price) }}</p>
                                <x-ui.badge tone="success" class="mt-1">Ajouté</x-ui.badge>
                            </div>
                            <div class="w-20">
                                <x-ui.input type="number" min="1" max="9999" wire:model.live.debounce.400ms="added.{{ $i }}.quantity" label="Quantité" label-hidden />
                            </div>
                            <span class="w-28 whitespace-nowrap text-right text-sm">{{ Money::format($variant->price * $new['quantity']) }}</span>
                            <x-ui.button variant="tertiary" size="sm" icon="x-mark" wire:click="removeAdded({{ $i }})" aria-label="Retirer" />
                        </li>
                    @endforeach
                </ul>
                @error('quantities.*')<p class="mt-2 text-sm text-critical-ink">{{ $message }}</p>@enderror
                @error('added.*.quantity')<p class="mt-2 text-sm text-critical-ink">{{ $message }}</p>@enderror
            </x-ui.card>

            <x-ui.card title="Adresse de livraison">
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-ui.input label="Prénom" wire:model.blur="address.first_name" maxlength="80" />
                    <x-ui.input label="Nom" wire:model.blur="address.last_name" maxlength="80" />
                    <x-ui.input label="Adresse" wire:model.blur="address.address1" maxlength="190" class="sm:col-span-2" />
                    <x-ui.input label="Complément" wire:model.blur="address.address2" maxlength="190" class="sm:col-span-2" />
                    <x-ui.input label="Ville" wire:model.blur="address.city" maxlength="120" />
                    <x-ui.input label="Code postal" wire:model.blur="address.zip" maxlength="20" />
                    <x-ui.input label="Téléphone" wire:model.blur="address.phone" maxlength="30" />
                    <x-ui.input label="Pays (code)" wire:model.blur="address.country" maxlength="2" />
                </div>
            </x-ui.card>
        </div>

        <div class="space-y-4">
            <x-ui.card title="Résumé">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between gap-4"><dt>Sous-total</dt><dd>{{ Money::format($preview['subtotal']) }}</dd></div>
                    @if ($preview['discount_total'] > 0)
                        <div class="flex justify-between gap-4"><dt>Remise <span class="text-ink-subdued">{{ $order->discount_code }}</span></dt><dd>− {{ Money::format($preview['discount_total']) }}</dd></div>
                    @endif
                    <div class="flex justify-between gap-4"><dt>Livraison <span class="text-ink-subdued">· {{ $preview['shipping_title'] }}</span></dt><dd>{{ Money::format($preview['shipping_total']) }}</dd></div>
                    <div class="flex justify-between gap-4 text-ink-subdued"><dt>TVA</dt><dd>{{ Money::format($preview['tax_total']) }}</dd></div>
                    <div class="flex justify-between gap-4 border-t border-line pt-2 font-semibold"><dt>Nouveau total</dt><dd>{{ Money::format($preview['total']) }}</dd></div>
                    <div class="flex justify-between gap-4 text-ink-subdued"><dt>Total actuel</dt><dd>{{ Money::format($order->total) }}</dd></div>
                    @php $diff = $preview['total'] - $order->total; @endphp
                    @if ($diff !== 0)
                        <div @class(['flex justify-between gap-4 rounded-lg px-2 py-1.5', 'bg-attention-bg text-attention-ink' => $diff > 0, 'bg-info-bg text-info-ink' => $diff < 0])>
                            <dt>{{ $diff > 0 ? ($order->financial_status->value === 'paid' ? 'Solde à encaisser' : 'Augmentation') : ($order->financial_status->value === 'paid' ? 'À rendre au client' : 'Diminution') }}</dt>
                            <dd class="font-semibold">{{ Money::format(abs($diff)) }}</dd>
                        </div>
                    @endif
                </dl>

                <div class="mt-4 space-y-3 border-t border-line pt-4">
                    <x-ui.checkbox wire:model.live="recalculateShipping" label="Recalculer la livraison" help="Selon l'adresse et le poids. Sinon, les frais actuels sont conservés." />
                    <x-ui.input label="Motif (facultatif)" wire:model.blur="reason" maxlength="500" help="Ajouté à la chronologie de la commande." />
                </div>

                @if ($preview['errors'])
                    <ul class="mt-4 space-y-1 rounded-lg bg-critical-bg px-3 py-2 text-sm text-critical-ink">
                        @foreach ($preview['errors'] as $error)<li>{{ $error }}</li>@endforeach
                    </ul>
                @endif

                <div class="mt-4 flex justify-end gap-2">
                    <x-ui.button href="{{ route('admin.orders.show', $order) }}" wire:navigate>Annuler</x-ui.button>
                    <x-ui.button variant="primary" wire:click="save" loading="save" :disabled="(bool) $preview['errors']">Mettre à jour la commande</x-ui.button>
                </div>
            </x-ui.card>

            <p class="px-1 text-xs text-ink-subdued">
                Le stock est ajusté pour les articles ajoutés ou retirés. Les articles déjà présents gardent leur prix ; les nouveaux prennent le prix actuel.
            </p>
        </div>
    </div>
</x-ui.page>
