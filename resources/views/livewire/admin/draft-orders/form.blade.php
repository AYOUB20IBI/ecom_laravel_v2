@php use App\Support\Money; @endphp
<x-ui.page :title="$draft ? 'Brouillon '.$draft->name() : 'Créer une commande'" :back="route('admin.draft-orders.index')">
    @if ($draft)
        <x-slot:badges>
            @if ($locked)
                <x-ui.badge>Terminé</x-ui.badge>
            @else
                <x-ui.badge tone="info">Ouvert</x-ui.badge>
            @endif
        </x-slot:badges>
        @unless ($locked)
            <x-slot:actions>
                <x-ui.button variant="tertiary" icon="trash" x-on:click="$dispatch('open-modal', 'delete-draft')">Supprimer</x-ui.button>
            </x-slot:actions>
        @endunless
    @endif

    @if ($locked)
        <div class="mb-4 flex items-center gap-2 rounded-2xl bg-[#e0f0ff] px-4 py-3 text-sm text-[#00527c]">
            <flux:icon.information-circle variant="micro" class="size-4" />
            Ce brouillon a été converti en commande
            @if ($draft->order)<a href="{{ route('admin.orders.show', $draft->order) }}" wire:navigate class="font-semibold underline">{{ $draft->order->name() }}</a>@endif
            le {{ $draft->completed_at?->translatedFormat('j F Y \à H:i') }}.
        </div>
    @endif

    @error('draft')<p class="mb-4 rounded-xl bg-critical-bg px-4 py-3 text-sm text-critical-ink">{{ $message }}</p>@enderror

    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_320px]">
        <div class="space-y-4">
            {{-- Produits --}}
            <x-ui.card title="Produits" :clip="false">
                @unless ($locked)
                    <div class="relative mb-3" x-data="{ open: true }" @click.outside="open = false">
                        <x-ui.input wire:model.live.debounce.300ms="productSearch" placeholder="Rechercher un produit, un SKU ou un code-barres" label="Rechercher des produits" label-hidden search maxlength="100" x-on:focus="open = true" />
                        @if ($productSearch !== '')
                            <div x-show="open" class="absolute inset-x-0 top-full z-40 mt-1 max-h-80 overflow-y-auto rounded-xl bg-white p-1.5 shadow-popover">
                                @forelse ($results as $variant)
                                    @php $img = ($variant->image ?? $variant->product->images->first())?->url(); @endphp
                                    <button type="button" wire:click="addVariant({{ $variant->id }})" wire:key="res-{{ $variant->id }}"
                                            class="flex w-full items-center gap-3 rounded-lg px-2 py-1.5 text-left hover:bg-[#f1f1f1]">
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
                @endunless

                @error('lines')<p class="mb-2 text-sm text-critical-ink">{{ $message }}</p>@enderror
                @error('items')<p class="mb-2 text-sm text-critical-ink">{{ $message }}</p>@enderror

                @if ($rows->isEmpty())
                    <div class="rounded-xl border border-dashed border-line-strong/40 px-4 py-8 text-center text-sm text-ink-subdued">
                        Recherchez un produit pour l'ajouter à la commande.
                    </div>
                @else
                    <ul class="divide-y divide-line">
                        @foreach ($rows as $i => $row)
                            @php
                                $variant = $row['variant'];
                                $img = ($variant?->image ?? $variant?->product?->images->first())?->url();
                            @endphp
                            <li class="flex items-center gap-3 py-3" wire:key="line-{{ $row['variant_id'] }}">
                                <span class="flex size-11 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-line bg-surface-subdued">
                                    @if ($img)<img src="{{ $img }}" alt="" class="size-full object-cover">@else<flux:icon.photo variant="micro" class="size-4 text-ink-disabled" />@endif
                                </span>
                                <div class="min-w-0 flex-1">
                                    @if ($variant)
                                        <p class="truncate text-sm font-medium">{{ $variant->product->title }}</p>
                                        <p class="truncate text-xs text-ink-subdued">{{ $variant->title() ?? 'Variante unique' }} · {{ Money::format($variant->price) }}</p>
                                        @if ($variant->track_inventory && ! $variant->continue_selling && $variant->stock < $row['quantity'])
                                            <p class="mt-0.5 text-xs text-critical-ink">Stock insuffisant : {{ max(0, $variant->stock) }} disponible(s)</p>
                                        @endif
                                    @else
                                        <p class="text-sm font-medium text-critical-ink">Produit supprimé</p>
                                    @endif
                                </div>
                                <div class="w-20">
                                    <x-ui.input type="number" min="1" max="9999" wire:model.live.debounce.400ms="lines.{{ $i }}.quantity" label="Quantité" label-hidden :disabled="$locked" />
                                </div>
                                <span class="w-28 whitespace-nowrap text-right text-sm">{{ $variant ? Money::format($variant->price * $row['quantity']) : '—' }}</span>
                                @unless ($locked)
                                    <x-ui.button variant="tertiary" size="sm" icon="x-mark" wire:click="removeLine({{ $i }})" aria-label="Retirer" />
                                @endunless
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>

            {{-- Paiement --}}
            <x-ui.card title="Paiement">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between gap-4"><dt>Sous-total</dt><dd>{{ Money::format($totals['subtotal']) }}</dd></div>
                    <div class="flex items-start justify-between gap-4">
                        <dt class="pt-2">Remise</dt>
                        <dd class="w-56">
                            <x-ui.input wire:model.live.debounce.500ms="discountCode" placeholder="Code promo" label="Code promo" label-hidden maxlength="40" :disabled="$locked" :error="$discountError ?? $errors->first('discountCode')" />
                            @if ($totals['discount_total'] > 0)
                                <p class="mt-1 text-right text-success-ink">@if (trim($discountCode) === '' && $totals['discount_code'])<span class="text-ink-subdued">{{ $totals['discount_code'] }} · </span>@endif− {{ Money::format($totals['discount_total']) }}</p>
                            @endif
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt>Livraison <span class="text-ink-subdued">{{ $totals['shipping_title'] ? '· '.$totals['shipping_title'] : '' }}</span></dt>
                        <dd>{{ $totals['shipping_available'] ? ($totals['shipping_total'] ? Money::format($totals['shipping_total']) : 'Gratuite') : '—' }}</dd>
                    </div>
                    @if (! $totals['shipping_available'] && $rows->isNotEmpty())
                        <p class="text-xs text-warning-ink">Aucun tarif de livraison ne couvre cette adresse.</p>
                    @endif
                    <div class="flex justify-between gap-4 text-ink-subdued"><dt>TVA {{ \App\Models\Setting::get('taxes.prices_include_tax') ? '(incluse)' : '' }}</dt><dd>{{ Money::format($totals['tax_total']) }}</dd></div>
                    <div class="flex justify-between gap-4 border-t border-line pt-2 text-base font-semibold"><dt>Total</dt><dd>{{ Money::format($totals['total']) }}</dd></div>
                </dl>

                @unless ($locked)
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                        <x-ui.checkbox wire:model="markPaid" label="Marquer comme payée" help="Paiement déjà reçu (espèces, virement…)." />
                        <div class="flex gap-2">
                            <x-ui.button wire:click="save" loading="save">Enregistrer le brouillon</x-ui.button>
                            <x-ui.button variant="primary" wire:click="complete" loading="complete" :disabled="$rows->isEmpty()">Créer la commande</x-ui.button>
                        </div>
                    </div>
                @endunless
            </x-ui.card>
        </div>

        <div class="space-y-4">
            {{-- Client --}}
            <x-ui.card title="Client" :clip="false">
                @if ($this->customer)
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <a href="{{ route('admin.customers.show', $this->customer) }}" wire:navigate class="block truncate text-sm font-semibold text-ink-link hover:underline">{{ $this->customer->name() }}</a>
                            <p class="truncate text-sm text-ink-subdued">{{ $this->customer->email }}</p>
                        </div>
                        @unless ($locked)
                            <x-ui.button variant="tertiary" size="sm" icon="x-mark" wire:click="removeCustomer" aria-label="Retirer le client" />
                        @endunless
                    </div>
                @elseif (! $locked)
                    <div class="relative" x-data="{ open: true }" @click.outside="open = false">
                        <x-ui.input wire:model.live.debounce.300ms="customerSearch" placeholder="Rechercher un client" label="Rechercher un client" label-hidden search maxlength="100" x-on:focus="open = true" />
                        @if ($customerSearch !== '')
                            <div x-show="open" class="absolute inset-x-0 top-full z-40 mt-1 rounded-xl bg-white p-1.5 shadow-popover">
                                @forelse ($customers as $c)
                                    <button type="button" wire:click="selectCustomer({{ $c->id }})" wire:key="cust-{{ $c->id }}" class="block w-full rounded-lg px-2 py-1.5 text-left hover:bg-[#f1f1f1]">
                                        <span class="block truncate text-sm font-medium">{{ $c->name() }}</span>
                                        <span class="block truncate text-xs text-ink-subdued">{{ $c->email }}</span>
                                    </button>
                                @empty
                                    <p class="px-2 py-2 text-sm text-ink-subdued">Aucun client trouvé. Saisissez l'e-mail ci-dessous.</p>
                                @endforelse
                            </div>
                        @endif
                    </div>
                @else
                    <p class="text-sm text-ink-subdued">Aucun client</p>
                @endif

                <div class="mt-4 space-y-3 border-t border-line pt-4">
                    <x-ui.input label="E-mail" type="email" wire:model.blur="email" maxlength="190" :disabled="$locked" />
                    <x-ui.input label="Téléphone" type="tel" wire:model="phone" maxlength="30" :disabled="$locked" />
                </div>
            </x-ui.card>

            {{-- Adresse --}}
            <x-ui.card title="Adresse de livraison">
                @error('address')<p class="mb-2 text-sm text-critical-ink">{{ $message }}</p>@enderror
                <div class="grid grid-cols-2 gap-3">
                    <x-ui.input label="Prénom" wire:model="address.first_name" maxlength="80" :disabled="$locked" />
                    <x-ui.input label="Nom" wire:model="address.last_name" maxlength="80" :disabled="$locked" />
                    <x-ui.input label="Adresse" wire:model="address.address1" maxlength="190" class="col-span-2" :disabled="$locked" />
                    <x-ui.input label="Complément" wire:model="address.address2" maxlength="190" class="col-span-2" :disabled="$locked" />
                    <x-ui.input label="Ville" wire:model.blur="address.city" maxlength="120" :disabled="$locked" />
                    <x-ui.input label="Code postal" wire:model="address.zip" maxlength="20" :disabled="$locked" />
                    <x-ui.input label="Pays (code)" wire:model.blur="address.country" maxlength="2" :disabled="$locked" />
                    <x-ui.input label="Téléphone" wire:model="address.phone" maxlength="30" :disabled="$locked" />
                </div>
            </x-ui.card>

            {{-- Note --}}
            <x-ui.card title="Note">
                <x-ui.input wire:model="note" multiline rows="3" maxlength="5000" label="Note" label-hidden placeholder="Visible dans la commande" :disabled="$locked" />
            </x-ui.card>
        </div>
    </div>

    @if ($draft && ! $locked)
        <x-ui.modal name="delete-draft" title="Supprimer le brouillon ?" size="sm">
            Le brouillon {{ $draft->name() }} sera supprimé définitivement.
            <x-slot:footer>
                <x-ui.button x-on:click="$dispatch('close-modal', 'delete-draft')">Annuler</x-ui.button>
                <x-ui.button variant="critical" wire:click="delete" loading="delete">Supprimer</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</x-ui.page>
