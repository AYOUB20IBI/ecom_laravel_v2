@php use App\Support\Money; @endphp
<x-ui.page :title="$order->name()" :back="route('admin.orders.index')">
    <x-slot:badges>
        @if ($order->isCancelled())<x-ui.badge strike>Annulée</x-ui.badge>@endif
        <x-ui.badge :tone="$order->financial_status->tone()" dot>{{ $order->financial_status->label() }}</x-ui.badge>
        <x-ui.badge :tone="$order->fulfillment_status->tone()" dot>{{ $order->fulfillment_status->label() }}</x-ui.badge>
        @if ($order->isArchived())<x-ui.badge>Archivée</x-ui.badge>@endif
    </x-slot:badges>

    <x-slot:actions>
        @if (\App\Actions\Orders\EditOrder::editable($order))
            <x-ui.button href="{{ route('admin.orders.edit', $order) }}" wire:navigate icon="pencil-square">Modifier</x-ui.button>
        @endif
        <x-ui.button href="{{ $this->documentUrl('facture') }}" target="_blank" icon="printer">Imprimer</x-ui.button>
        <x-ui.dropdown>
            <x-slot:trigger><x-ui.button icon-trailing="chevron-down">Plus d'actions</x-ui.button></x-slot:trigger>
            <x-ui.dropdown.item icon="document-text" href="{{ $this->documentUrl('facture') }}" target="_blank">Facture (PDF)</x-ui.dropdown.item>
            <x-ui.dropdown.item icon="truck" href="{{ $this->documentUrl('bon-de-livraison') }}" target="_blank">Bon de livraison (PDF)</x-ui.dropdown.item>
            <x-ui.dropdown.item icon="archive-box" wire:click="toggleArchive">{{ $order->isArchived() ? 'Désarchiver' : 'Archiver' }}</x-ui.dropdown.item>
            @unless ($order->isCancelled())
                <x-ui.dropdown.item icon="x-circle" danger x-on:click="$dispatch('open-modal', 'cancel')">Annuler la commande</x-ui.dropdown.item>
            @endunless
        </x-ui.dropdown>
    </x-slot:actions>

    <p class="-mt-2 mb-4 text-sm text-ink-subdued">{{ $order->placed_at->translatedFormat('j F Y \à H:i') }} · Boutique en ligne</p>

    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_320px]">
        <div class="space-y-4">
            {{-- Articles --}}
            <x-ui.card :padding="false">
                <div class="flex items-center justify-between gap-3 px-4 pt-4">
                    <x-ui.badge :tone="$order->fulfillment_status->tone()" dot>{{ $order->fulfillment_status->label() }} ({{ $order->items->sum('quantity') }})</x-ui.badge>
                    @if ($order->tracking_number)
                        <span class="text-sm text-ink-subdued">Suivi :
                            @if ($order->tracking_url && preg_match('#^https?://#i', $order->tracking_url))
                                <a href="{{ $order->tracking_url }}" target="_blank" rel="noopener noreferrer" class="text-ink-link hover:underline">{{ $order->tracking_number }}</a>
                            @else
                                {{ $order->tracking_number }}
                            @endif
                        </span>
                    @endif
                </div>
                <ul class="divide-y divide-line px-4 py-2">
                    @foreach ($order->items as $item)
                        <li wire:key="item-{{ $item->id }}" class="flex items-center gap-3 py-3">
                            <div class="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-line bg-surface-subdued">
                                @if ($item->product?->featuredImage)
                                    <img src="{{ $item->product->featuredImage->url() }}" alt="" class="size-full object-cover" loading="lazy">
                                @else
                                    <flux:icon.photo variant="micro" class="size-4 text-ink-disabled" />
                                @endif
                            </div>
                            <div class="min-w-0 flex-1">
                                @if ($item->product && ! $item->product->trashed())
                                    <a href="{{ route('admin.products.edit', $item->product_id) }}" wire:navigate class="text-sm font-semibold text-ink-link hover:underline">{{ $item->title }}</a>
                                @else
                                    <p class="text-sm font-semibold">{{ $item->title }}</p>
                                @endif
                                @if ($item->variant_title)<p><x-ui.badge>{{ $item->variant_title }}</x-ui.badge></p>@endif
                                @if ($item->sku)<p class="text-xs text-ink-subdued">SKU : {{ $item->sku }}</p>@endif
                                @if ($item->refunded_quantity)<p class="text-xs text-critical-ink">{{ $item->refunded_quantity }} remboursé(s)</p>@endif
                            </div>
                            <div class="whitespace-nowrap text-sm text-ink-subdued">{{ Money::format($item->price) }} × {{ $item->quantity }}</div>
                            <div class="w-28 whitespace-nowrap text-right text-sm">{{ Money::format($item->total) }}</div>
                        </li>
                    @endforeach
                </ul>
                @if (! $order->isCancelled() && $order->fulfillment_status === \App\Enums\FulfillmentStatus::Unfulfilled)
                    <div class="flex justify-end border-t border-line px-4 py-3">
                        <x-ui.button variant="primary" x-on:click="$dispatch('open-modal', 'fulfill')">Traiter les articles</x-ui.button>
                    </div>
                @endif
            </x-ui.card>

            <livewire:admin.orders.returns :order-id="$orderId" :key="'returns-'.$orderId" />

            {{-- Paiement --}}
            <x-ui.card>
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <x-ui.badge :tone="$order->financial_status->tone()" dot>{{ $order->financial_status->label() }}</x-ui.badge>
                    <span class="text-sm text-ink-subdued">{{ $order->paymentMethodLabel() }} @if ($order->payment_reference) · <span class="font-mono text-xs">{{ \Illuminate\Support\Str::limit($order->payment_reference, 28) }}</span>@endif</span>
                </div>
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between gap-4"><dt>Sous-total <span class="text-ink-subdued">· {{ $order->items->sum('quantity') }} article(s)</span></dt><dd>{{ Money::format($order->subtotal) }}</dd></div>
                    @if ($order->discount_total > 0 || $order->discount_code)
                        <div class="flex justify-between gap-4"><dt>Remise @if ($order->discount_code)<span class="text-ink-subdued">· {{ $order->discount_code }}</span>@endif</dt><dd>{{ $order->discount_total > 0 ? '−'.Money::format($order->discount_total) : 'Livraison offerte' }}</dd></div>
                    @endif
                    <div class="flex justify-between gap-4"><dt>Livraison <span class="text-ink-subdued">· {{ $order->shipping_title ?? '—' }}</span></dt><dd>{{ Money::format($order->shipping_total) }}</dd></div>
                    <div class="flex justify-between gap-4"><dt>TVA <span class="text-ink-subdued">{{ \App\Models\Setting::get('taxes.prices_include_tax') ? '(incluse)' : '' }}</span></dt><dd>{{ Money::format($order->tax_total) }}</dd></div>
                    <div class="flex justify-between gap-4 border-t border-line pt-2 font-semibold"><dt>Total</dt><dd>{{ Money::format($order->total) }}</dd></div>
                    @if ($order->refunded_total > 0)
                        <div class="flex justify-between gap-4 text-critical-ink"><dt>Remboursé</dt><dd>−{{ Money::format($order->refunded_total) }}</dd></div>
                        <div class="flex justify-between gap-4 font-semibold"><dt>Solde net</dt><dd>{{ Money::format($order->total - $order->refunded_total) }}</dd></div>
                    @endif
                </dl>
                @if ($order->paymentTransactions->isNotEmpty())
                    <ul class="mt-3 space-y-1 border-t border-line pt-3 text-xs text-ink-subdued">
                        @foreach ($order->paymentTransactions as $transaction)
                            <li class="flex justify-between gap-3">
                                <span>{{ \App\Payments\Gateways::label($transaction->provider) }} · {{ ['success' => 'Réussi', 'failure' => 'Refusé', 'mismatch' => 'Montant à vérifier'][$transaction->status] ?? $transaction->status }} · {{ $transaction->created_at->translatedFormat('j M, H:i') }}</span>
                                <span class="whitespace-nowrap">{{ \App\Support\Money::toDecimal($transaction->amount) }} {{ $transaction->currency }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($paymentLink)
                    <div class="mt-3 border-t border-line pt-3" x-data="{ copied: false }">
                        <p class="text-sm font-medium">Lien de paiement en ligne</p>
                        <p class="text-xs text-ink-subdued">Envoyez-le au client (WhatsApp, e-mail) : il choisit Stripe, PayPal ou Payzone. Valable 30 jours.</p>
                        <div class="mt-2 flex items-center gap-2">
                            <code class="min-w-0 flex-1 truncate rounded-lg bg-surface-subdued px-3 py-1.5 text-xs">{{ $paymentLink }}</code>
                            <x-ui.button size="sm" icon="clipboard" x-on:click="copied = await $copy(@js($paymentLink), 'Lien de paiement copié')"><span x-text="copied ? 'Copié' : 'Copier'"></span></x-ui.button>
                        </div>
                    </div>
                @endif
                @unless ($order->isCancelled())
                    <div class="mt-4 flex justify-end gap-2 border-t border-line pt-3">
                        @if ($canRefund)
                            <x-ui.button wire:click="openRefund">Rembourser</x-ui.button>
                        @endif
                        @if ($order->financial_status === \App\Enums\FinancialStatus::Pending)
                            <x-ui.button variant="primary" wire:click="markPaid" wire:confirm="Confirmer la réception du paiement de {{ Money::format($order->total) }} ?" loading="markPaid">Marquer comme payée</x-ui.button>
                        @endif
                    </div>
                @endunless
            </x-ui.card>

            {{-- Chronologie --}}
            <div>
                <h2 class="mb-2 px-1 text-sm font-semibold">Chronologie</h2>
                <x-ui.card>
                    <form wire:submit="addComment" class="flex items-start gap-2">
                        <div class="flex-1"><x-ui.input wire:model="comment" placeholder="Laisser un commentaire…" label="Commentaire" label-hidden maxlength="2000" /></div>
                        <x-ui.button type="submit" loading="addComment">Publier</x-ui.button>
                    </form>
                    <p class="mt-2 text-xs text-ink-subdued">Seule votre équipe peut voir les commentaires.</p>

                    <ol class="relative mt-4 space-y-4 border-l-2 border-line pl-5">
                        @foreach ($order->events as $event)
                            <li wire:key="ev-{{ $event->id }}" class="relative">
                                <span @class(['absolute -left-[27px] top-1 size-3 rounded-full border-2 border-white', 'bg-ink' => $event->type === 'comment', 'bg-[#8a8a8a]' => $event->type !== 'comment'])></span>
                                <div class="flex items-start justify-between gap-3 text-sm">
                                    <p @class(['rounded-lg bg-surface-subdued px-3 py-2' => $event->type === 'comment'])>
                                        @if ($event->type === 'comment' && $event->user)<span class="font-semibold">{{ $event->user->name }}</span><br>@endif
                                        {{ $event->message }}
                                    </p>
                                    <time class="shrink-0 text-xs text-ink-subdued" datetime="{{ $event->created_at->toIso8601String() }}">{{ $event->created_at->translatedFormat('j M, H:i') }}</time>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </x-ui.card>
            </div>
        </div>

        {{-- Colonne droite --}}
        <div class="space-y-4">
            @if ($order->confirmation_status && ! $order->isCancelled())
                @php $cs = $order->confirmation_status; $phone = $order->contactPhone(); $wa = $this->whatsappUrl(); @endphp
                <x-ui.card title="Confirmation">
                    <div class="flex flex-wrap items-center gap-2">
                        <x-ui.badge :tone="$cs->tone()" dot>{{ $cs->label() }}</x-ui.badge>
                        @if ($order->confirmation_attempts)
                            <span class="text-xs text-ink-subdued">{{ $order->confirmation_attempts }} tentative(s)@if ($order->last_contact_at) · {{ $order->last_contact_at->diffForHumans() }}@endif</span>
                        @endif
                    </div>
                    @if ($cs->isOpen())
                        <p class="mt-2 text-sm text-ink-subdued">Appelez ou écrivez au client pour confirmer la commande avant l'expédition.</p>
                        <div class="mt-3 grid grid-cols-2 gap-2">
                            @if ($phone)
                                <x-ui.button size="sm" icon="phone" href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}">Appeler</x-ui.button>
                            @endif
                            @if ($wa)
                                <x-ui.button size="sm" icon="chat-bubble-left-right" href="{{ $wa }}" target="_blank" rel="noopener noreferrer">WhatsApp</x-ui.button>
                            @endif
                        </div>
                        @unless ($phone)<p class="mt-2 text-sm text-critical-ink">Aucun numéro de téléphone.</p>@endunless
                        <div class="mt-3"><x-ui.input wire:model="confirmationNote" label="Note d'appel (facultatif)" placeholder="Ex. : livrer après 18 h" maxlength="500" /></div>
                        <div class="mt-3 flex flex-wrap justify-end gap-2">
                            <x-ui.button size="sm" wire:click="confirm('unreachable')" loading="confirm">Injoignable</x-ui.button>
                            <x-ui.button size="sm" variant="critical" wire:click="confirm('declined')" wire:confirm="Le client refuse la commande ? Elle sera annulée et les articles remis en stock.">Refusée</x-ui.button>
                            <x-ui.button size="sm" variant="primary" wire:click="confirm('confirmed')" loading="confirm">Confirmée</x-ui.button>
                        </div>
                    @else
                        @if ($order->confirmed_at)<p class="mt-2 text-sm text-ink-subdued">Le {{ $order->confirmed_at->translatedFormat('j M \à H:i') }}</p>@endif
                        <div class="mt-2 flex justify-end"><x-ui.button size="sm" variant="plain" wire:click="confirm('pending')">Remettre à confirmer</x-ui.button></div>
                    @endif
                </x-ui.card>
            @endif

            <x-ui.card title="Notes">
                <p class="text-sm {{ $order->customer_note ? '' : 'text-ink-subdued' }}">{{ $order->customer_note ?: 'Aucune note du client' }}</p>
            </x-ui.card>

            <x-ui.card title="Client">
                @if ($order->customer)
                    @can('customers')
                        <a href="{{ route('admin.customers.show', $order->customer) }}" wire:navigate class="text-sm font-semibold text-ink-link hover:underline">{{ $order->customer->name() }}</a>
                    @else
                        <p class="text-sm font-semibold">{{ $order->customer->name() }}</p>
                    @endcan
                    <p class="text-sm text-ink-subdued">{{ $order->customer->orders_count }} commande(s)</p>
                @else
                    <p class="text-sm">{{ $order->customerName() }} <span class="text-ink-subdued">(invité)</span></p>
                @endif

                <h3 class="mt-4 text-sm font-semibold">Coordonnées</h3>
                <p class="mt-1 break-all text-sm text-ink-link"><a href="mailto:{{ $order->email }}" class="hover:underline">{{ $order->email }}</a></p>
                <p class="text-sm {{ $order->phone ? '' : 'text-ink-subdued' }}">{{ $order->phone ?: 'Aucun numéro de téléphone' }}</p>

                <h3 class="mt-4 text-sm font-semibold">Adresse de livraison</h3>
                @php $a = $order->shipping_address ?? []; @endphp
                <address class="mt-1 text-sm not-italic leading-relaxed">
                    {{ trim(($a['first_name'] ?? '').' '.($a['last_name'] ?? '')) }}<br>
                    {{ $a['address1'] ?? '' }}<br>
                    @if (! empty($a['address2'])){{ $a['address2'] }}<br>@endif
                    {{ trim(($a['zip'] ?? '').' '.($a['city'] ?? '')) }}<br>
                    {{ $a['country'] ?? '' }}
                    @if (! empty($a['phone']))<br>{{ $a['phone'] }}@endif
                </address>

                <h3 class="mt-4 text-sm font-semibold">Adresse de facturation</h3>
                <p class="mt-1 text-sm text-ink-subdued">{{ $order->billing_address ? implode(', ', array_filter([$order->billing_address['address1'] ?? null, $order->billing_address['city'] ?? null])) : 'Identique à l\'adresse de livraison' }}</p>
            </x-ui.card>

            <x-ui.card title="Tags">
                <form wire:submit="saveTags" class="space-y-2">
                    <x-ui.input wire:model="tags" placeholder="vip, cadeau" label="Tags" label-hidden maxlength="500" />
                    <div class="flex flex-wrap gap-1">
                        @foreach ($order->tags ?? [] as $tag)<x-ui.badge>{{ $tag }}</x-ui.badge>@endforeach
                    </div>
                    <div class="flex justify-end"><x-ui.button size="sm" type="submit" loading="saveTags">Enregistrer</x-ui.button></div>
                </form>
            </x-ui.card>

            <livewire:admin.metafields.editor owner-type="order" :owner-id="$orderId" :key="'mf-order-'.$orderId" />

            @if ($order->isCancelled())
                <x-ui.card title="Annulation">
                    <p class="text-sm">{{ $order->cancelled_at->translatedFormat('j F Y \à H:i') }}</p>
                    <p class="text-sm text-ink-subdued">{{ $order->cancel_reason }}</p>
                </x-ui.card>
            @endif
        </div>
    </div>

    {{-- Traiter --}}
    <x-ui.modal name="fulfill" title="Traiter les articles">
        <form wire:submit="fulfill" class="space-y-4">
            <x-ui.input label="Numéro de suivi" wire:model="trackingNumber" maxlength="120" />
            <x-ui.input label="Lien de suivi" wire:model="trackingUrl" type="url" placeholder="https://" maxlength="500" />
            <x-ui.checkbox wire:model="notifyCustomer" label="Envoyer un e-mail d'expédition au client" :help="$order->email" />
        </form>
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'fulfill')">Annuler</x-ui.button>
            <x-ui.button variant="primary" wire:click="fulfill" loading="fulfill">Traiter les articles</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    {{-- Rembourser --}}
    <x-ui.modal name="refund" title="Rembourser" size="lg">
        <div class="space-y-4">
            <div class="divide-y divide-line rounded-xl border border-line">
                @foreach ($order->items as $item)
                    <div wire:key="rf-{{ $item->id }}" class="flex items-center gap-3 px-3 py-2">
                        <div class="min-w-0 flex-1 text-sm">
                            <p class="font-semibold">{{ $item->title }}</p>
                            <p class="text-ink-subdued">{{ $item->variant_title }} · {{ Money::format($item->price) }}</p>
                        </div>
                        @if ($item->refundableQuantity() > 0)
                            <div class="w-28">
                                <x-ui.input type="number" min="0" :max="$item->refundableQuantity()" wire:model.live.debounce.300ms="refundQuantities.{{ $item->id }}" :suffix="'/ '.$item->refundableQuantity()" label="Quantité" label-hidden />
                            </div>
                        @else
                            <span class="text-xs text-ink-subdued">Déjà remboursé</span>
                        @endif
                    </div>
                @endforeach
            </div>
            <x-ui.checkbox wire:model="refundRestock" label="Remettre les articles en stock" />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input label="Montant du remboursement" wire:model="refundAmount" suffix="MAD" inputmode="decimal" :help="'Maximum remboursable : '.Money::format($order->refundableCents())" />
                <x-ui.input label="Motif (facultatif)" wire:model="refundReason" maxlength="255" help="Visible uniquement par votre équipe" />
            </div>
            <p class="text-xs text-ink-subdued">Aucun moyen de paiement n'est connecté : effectuez le remboursement au client vous-même, puis enregistrez-le ici.</p>
        </div>
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'refund')">Annuler</x-ui.button>
            <x-ui.button variant="primary" wire:click="refund" loading="refund">Rembourser {{ is_numeric(str_replace(',', '.', $refundAmount)) ? Money::format(Money::toCents($refundAmount)) : '' }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    {{-- Annuler --}}
    <x-ui.modal name="cancel" title="Annuler la commande {{ $order->name() }} ?">
        <div class="space-y-4">
            <x-ui.select wire:model="cancelReason" label="Motif" :options="array_combine(\App\Livewire\Admin\Orders\Show::CANCEL_REASONS, \App\Livewire\Admin\Orders\Show::CANCEL_REASONS)" />
            <x-ui.checkbox wire:model="cancelRestock" label="Remettre les articles en stock" />
            <p class="text-sm text-ink-subdued">Le client recevra un e-mail d'annulation (si activé dans les notifications). Pensez à rembourser un éventuel paiement reçu.</p>
        </div>
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'cancel')">Retour</x-ui.button>
            <x-ui.button variant="critical" wire:click="cancel" loading="cancel">Annuler la commande</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</x-ui.page>
