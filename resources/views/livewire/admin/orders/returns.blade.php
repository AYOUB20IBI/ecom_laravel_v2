@php use App\Support\Money; use App\Models\OrderReturn; $items = $order->items->keyBy('id'); $canRefund = ! in_array($order->financial_status, [\App\Enums\FinancialStatus::Pending, \App\Enums\FinancialStatus::Refunded], true); @endphp
<div>
    @if ($order->returns->isNotEmpty() || ($canOpen && array_sum($returnable) > 0))
        <x-ui.card :padding="false">
            <div class="flex items-center justify-between gap-3 px-4 pt-4">
                <h2 class="text-sm font-semibold">Retours et échanges</h2>
                @if ($canOpen && array_sum($returnable) > 0)
                    <x-ui.button size="sm" icon="arrow-uturn-left" wire:click="openReturn">Créer un retour</x-ui.button>
                @endif
            </div>

            @if ($order->returns->isEmpty())
                <p class="px-4 pb-4 pt-2 text-sm text-ink-subdued">Aucun retour. Le client renvoie un article ? Créez un retour ou un échange.</p>
            @else
                <ul class="divide-y divide-line px-4 py-2">
                    @foreach ($order->returns as $return)
                        <li wire:key="ret-{{ $return->id }}" class="py-3">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-sm font-semibold">{{ $return->name() }}</span>
                                <x-ui.badge :tone="$return->isExchange() ? 'info' : 'neutral'">{{ $return->typeLabel() }}</x-ui.badge>
                                <x-ui.badge :tone="$return->statusTone()" dot :strike="$return->status === 'cancelled'">{{ $return->statusLabel() }}</x-ui.badge>
                                @if ($return->restocked)<x-ui.badge tone="success">Remis en stock</x-ui.badge>@endif
                                <span class="ml-auto text-xs text-ink-subdued">{{ $return->created_at->translatedFormat('j M, H:i') }}</span>
                            </div>
                            <ul class="mt-1 text-sm text-ink-subdued">
                                @foreach ($return->items as $line)
                                    @php $item = $items[(int) $line['order_item_id']] ?? null; @endphp
                                    <li>{{ $line['quantity'] }} × {{ $item?->title ?? 'Article supprimé' }}@if ($item?->variant_title) ({{ $item->variant_title }})@endif</li>
                                @endforeach
                            </ul>
                            @if ($return->reason || $return->note)
                                <p class="mt-1 text-sm">{{ $return->reason }}@if ($return->reason && $return->note) — @endif{{ $return->note }}</p>
                            @endif
                            @if ($return->exchangeOrder)
                                <p class="mt-1 text-sm">Commande d'échange : <a href="{{ route('admin.orders.show', $return->exchangeOrder) }}" wire:navigate class="text-ink-link hover:underline">{{ $return->exchangeOrder->name() }}</a></p>
                            @endif

                            @if (in_array($return->status, ['requested', 'received'], true) || ($canRefund && $return->type === 'return' && $return->status !== 'cancelled'))
                                <div class="mt-2 flex flex-wrap justify-end gap-2">
                                    @if ($return->status === 'requested')
                                        <x-ui.button size="sm" variant="tertiary" wire:click="cancelReturn({{ $return->id }})" wire:confirm="Annuler le retour {{ $return->name() }} ?">Annuler le retour</x-ui.button>
                                        <x-ui.button size="sm" variant="primary" wire:click="startReceive({{ $return->id }})">Marquer comme reçu</x-ui.button>
                                    @endif
                                    @if ($canRefund && $return->type === 'return' && $return->status !== 'cancelled')
                                        <x-ui.button size="sm" wire:click="refund({{ $return->id }})">Rembourser</x-ui.button>
                                    @endif
                                    @if ($return->status === 'received')
                                        <x-ui.button size="sm" variant="primary" wire:click="close({{ $return->id }})" loading="close"
                                                     wire:confirm="{{ $return->isExchange() ? 'Clôturer l\'échange et créer la commande de remplacement ?' : 'Clôturer le retour ?' }}">
                                            {{ $return->isExchange() ? 'Créer la commande d\'échange' : 'Clôturer' }}
                                        </x-ui.button>
                                    @endif
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
            @error('return')<p class="px-4 pb-3 text-sm text-critical-ink">{{ $message }}</p>@enderror
        </x-ui.card>
    @endif

    {{-- Créer un retour --}}
    <x-ui.modal name="return-open" title="Créer un retour" size="lg">
        <div class="space-y-4">
            <div class="grid grid-cols-2 gap-2">
                @foreach (OrderReturn::TYPES as $value => $label)
                    <label @class(['flex cursor-pointer items-start gap-2 rounded-xl border px-3 py-2 text-sm', 'border-ink bg-surface-selected' => $returnType === $value, 'border-line' => $returnType !== $value])>
                        <input type="radio" wire:model.live="returnType" value="{{ $value }}" class="mt-0.5 accent-black">
                        <span><span class="font-semibold">{{ $label }}</span><br><span class="text-ink-subdued">{{ $value === 'exchange' ? 'Le client reçoit un autre article (taille, couleur…)' : 'Le client renvoie l\'article' }}</span></span>
                    </label>
                @endforeach
            </div>

            <div class="divide-y divide-line rounded-xl border border-line">
                @foreach ($order->items as $item)
                    <div wire:key="ri-{{ $item->id }}" class="space-y-2 px-3 py-2">
                        <div class="flex items-center gap-3">
                            <div class="min-w-0 flex-1 text-sm">
                                <p class="font-semibold">{{ $item->title }}</p>
                                <p class="text-ink-subdued">{{ $item->variant_title ?? 'Variante unique' }} · {{ Money::format($item->price) }}</p>
                            </div>
                            @if (($returnable[$item->id] ?? 0) > 0)
                                <div class="w-28">
                                    <x-ui.input type="number" min="0" :max="$returnable[$item->id]" wire:model.live.debounce.300ms="returnQuantities.{{ $item->id }}" :suffix="'/ '.$returnable[$item->id]" label="Quantité" label-hidden />
                                </div>
                            @else
                                <span class="text-xs text-ink-subdued">Déjà retourné</span>
                            @endif
                        </div>
                        @if ($returnType === 'exchange' && (int) ($returnQuantities[$item->id] ?? 0) > 0)
                            <x-ui.select wire:model="returnReplacements.{{ $item->id }}" label="Remplacer par" :options="$this->replacementOptions[$item->id] ?? []" />
                        @endif
                    </div>
                @endforeach
            </div>
            @error('returnQuantities')<p class="text-sm text-critical-ink">{{ $message }}</p>@enderror
            @error('returnQuantities.*')<p class="text-sm text-critical-ink">{{ $message }}</p>@enderror
            @error('returnReplacements.*')<p class="text-sm text-critical-ink">{{ $message }}</p>@enderror

            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.select wire:model="returnReason" label="Motif" :options="array_combine(OrderReturn::REASONS, OrderReturn::REASONS)" />
                <x-ui.input label="Note (facultatif)" wire:model="returnNote" maxlength="1000" help="Visible uniquement par votre équipe" />
            </div>
            @if ($returnType === 'exchange')
                <p class="text-xs text-ink-subdued">À la clôture, une nouvelle commande est créée avec les articles de remplacement au prix actuel ; la valeur des articles retournés est déduite.</p>
            @endif
        </div>
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'return-open')">Annuler</x-ui.button>
            <x-ui.button variant="primary" wire:click="save" loading="save">{{ $returnType === 'exchange' ? 'Créer l\'échange' : 'Créer le retour' }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    {{-- Recevoir --}}
    <x-ui.modal name="return-receive" title="Marquer le retour comme reçu">
        <x-ui.checkbox wire:model="receiveRestock" label="Remettre les articles en stock" help="Seulement si les articles sont revendables." />
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'return-receive')">Annuler</x-ui.button>
            <x-ui.button variant="primary" wire:click="receive" loading="receive">Marquer comme reçu</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
