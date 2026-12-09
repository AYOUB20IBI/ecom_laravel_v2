<x-ui.page :title="$discountId ? ($method === 'automatic' ? ($title ?: 'Remise automatique') : $code) : 'Créer une remise'" :back="route('admin.discounts.index')">
    <x-ui.save-bar save="save" />

    <form wire:submit="save" class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_300px]">
        <div class="space-y-4">
            <x-ui.card title="Méthode">
                <div class="grid grid-cols-2 gap-2">
                    @foreach (\App\Models\Discount::METHODS as $key => $label)
                        <label @class(['flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-2 text-sm', 'border-ink bg-surface-selected font-semibold' => $method === $key, 'border-line' => $method !== $key])>
                            <input type="radio" wire:model.live="method" value="{{ $key }}" class="accent-[#303030]"> {{ $label }}
                        </label>
                    @endforeach
                </div>
                @if ($method === 'code')
                    <div class="mt-4 flex items-end gap-2">
                        <div class="flex-1"><x-ui.input label="Code" wire:model.live.debounce.300ms="code" maxlength="40" placeholder="ETE2026" /></div>
                        <x-ui.button wire:click="generate">Générer</x-ui.button>
                    </div>
                    <p class="mt-1 text-xs text-ink-subdued">Les clients saisissent ce code dans leur panier.</p>
                @else
                    <div class="mt-4"><x-ui.input label="Titre" wire:model.live.debounce.300ms="title" maxlength="120" placeholder="Soldes d'été" help="Affiché au client dans le panier et sur la commande. Appliquée sans code ; si plusieurs remises automatiques sont possibles, la plus avantageuse s'applique." /></div>
                @endif
            </x-ui.card>

            <x-ui.card title="Type et valeur">
                <div class="space-y-4">
                    <x-ui.select wire:model.live="type" label="Type" :options="\App\Enums\DiscountType::options()" />

                    @if (in_array($type, ['percentage', 'fixed'], true))
                        <div class="max-w-xs"><x-ui.input label="Valeur" wire:model.live.debounce.300ms="value" inputmode="decimal" :suffix="$type === 'percentage' ? '%' : 'MAD'" /></div>
                    @endif

                    @if ($type === 'buy_x_get_y')
                        <div class="rounded-xl border border-line p-3">
                            <h3 class="text-sm font-semibold">Le client achète</h3>
                            <div class="mt-2 grid gap-3 sm:grid-cols-[120px_minmax(0,1fr)]">
                                <x-ui.input label="Quantité" type="number" min="1" max="100" wire:model.live.debounce.300ms="buyQuantity" />
                                <x-ui.select wire:model.live="appliesTo" label="Parmi" :options="\App\Models\Discount::APPLIES_TO" />
                            </div>
                            @include('livewire.admin.discounts.partials.targets', ['scope' => $appliesTo, 'model' => 'targetIds'])
                        </div>
                        <div class="rounded-xl border border-line p-3">
                            <h3 class="text-sm font-semibold">Le client obtient</h3>
                            <div class="mt-2 grid gap-3 sm:grid-cols-[120px_minmax(0,1fr)]">
                                <x-ui.input label="Quantité" type="number" min="1" max="100" wire:model.live.debounce.300ms="getQuantity" />
                                <x-ui.select wire:model.live="getAppliesTo" label="Parmi" :options="['same' => 'Les mêmes articles', 'collections' => 'Collections spécifiques', 'products' => 'Produits spécifiques']" />
                            </div>
                            @include('livewire.admin.discounts.partials.targets', ['scope' => $getAppliesTo, 'model' => 'getTargetIds'])
                            <div class="mt-3 space-y-2">
                                <label class="flex items-center gap-2 text-sm"><input type="radio" wire:model.live="getDiscount" value="free" class="accent-[#303030]"> Offert(s)</label>
                                <label class="flex items-center gap-2 text-sm"><input type="radio" wire:model.live="getDiscount" value="percentage" class="accent-[#303030]"> Pourcentage de réduction</label>
                                @if ($getDiscount === 'percentage')
                                    <div class="ml-6 max-w-xs"><x-ui.input label="Réduction" label-hidden wire:model.live.debounce.300ms="value" inputmode="decimal" suffix="%" /></div>
                                @endif
                            </div>
                            <div class="mt-3 space-y-2">
                                <x-ui.checkbox wire:model.live="limitPerOrder" label="Limiter le nombre d'applications par commande" />
                                @if ($limitPerOrder)
                                    <div class="ml-6 max-w-xs"><x-ui.input label="Maximum par commande" label-hidden type="number" min="1" max="100" wire:model.live.debounce.300ms="maxUsesPerOrder" /></div>
                                @endif
                            </div>
                        </div>
                        <p class="text-xs text-ink-subdued">Les articles les moins chers sont réduits en premier.</p>
                    @endif
                </div>
            </x-ui.card>

            @if (in_array($type, ['percentage', 'fixed'], true))
                <x-ui.card title="S'applique à">
                    <div class="space-y-2">
                        @foreach (\App\Models\Discount::APPLIES_TO as $key => $label)
                            <label class="flex items-center gap-2 text-sm"><input type="radio" wire:model.live="appliesTo" value="{{ $key }}" class="accent-[#303030]"> {{ $label }}</label>
                        @endforeach
                    </div>
                    @include('livewire.admin.discounts.partials.targets', ['scope' => $appliesTo, 'model' => 'targetIds'])
                    @if ($type === 'fixed' && $appliesTo !== 'all')
                        <p class="mt-2 text-xs text-ink-subdued">Le montant est déduit une fois, sur le total des articles éligibles.</p>
                    @endif
                </x-ui.card>
            @endif

            <x-ui.card title="Conditions d'achat minimum">
                <div class="space-y-2">
                    <label class="flex items-center gap-2 text-sm"><input type="radio" wire:model.live="requirement" value="none" class="accent-[#303030]"> Aucune condition</label>
                    <label class="flex items-center gap-2 text-sm"><input type="radio" wire:model.live="requirement" value="subtotal" class="accent-[#303030]"> Montant minimum d'achat</label>
                    @if ($requirement === 'subtotal')
                        <div class="ml-6 max-w-xs"><x-ui.input label="Montant minimum" label-hidden wire:model.live.debounce.300ms="minimumSubtotal" suffix="MAD" inputmode="decimal" /></div>
                    @endif
                    <label class="flex items-center gap-2 text-sm"><input type="radio" wire:model.live="requirement" value="quantity" class="accent-[#303030]"> Quantité minimum d'articles</label>
                    @if ($requirement === 'quantity')
                        <div class="ml-6 max-w-xs"><x-ui.input label="Quantité minimum" label-hidden type="number" min="1" wire:model.live.debounce.300ms="minimumQuantity" /></div>
                    @endif
                </div>
            </x-ui.card>

            <x-ui.card title="Nombre maximal d'utilisations">
                <div class="space-y-3">
                    <x-ui.checkbox wire:model.live="limitTotal" label="Limiter le nombre total d'utilisations de cette remise" />
                    @if ($limitTotal)
                        <div class="ml-6 max-w-xs"><x-ui.input label="Limite" label-hidden type="number" min="1" wire:model.live.debounce.300ms="usageLimit" /></div>
                    @endif
                    <x-ui.checkbox wire:model.live="oncePerCustomer" label="Limiter à une utilisation par client" />
                </div>
            </x-ui.card>

            <x-ui.card title="Dates d'activation">
                <div class="space-y-3">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.date-picker label="Date de début" wire:model.live="startsDate" />
                        <x-ui.time-picker label="Heure de début" wire:model="startsTime" />
                    </div>
                    <x-ui.checkbox wire:model.live="hasEnd" label="Définir une date de fin" />
                    @if ($hasEnd)
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-ui.date-picker label="Date de fin" wire:model.live="endsDate" :clearable="false" />
                            <x-ui.time-picker label="Heure de fin" wire:model="endsTime" />
                        </div>
                    @endif
                </div>
            </x-ui.card>

            @if ($discountId)
                <x-ui.button variant="critical" x-on:click="$dispatch('open-modal', 'delete-discount')">Supprimer la remise</x-ui.button>
            @endif
        </div>

        <div class="space-y-4">
            <x-ui.card title="Résumé">
                <p class="text-sm font-semibold">{{ $method === 'automatic' ? ($title !== '' ? $title : 'Remise automatique') : ($code !== '' ? mb_strtoupper($code) : 'Aucun code') }}</p>
                <ul class="mt-2 list-disc space-y-1 pl-4 text-sm">
                    @foreach ($summaryLines as $line)<li>{{ $line }}</li>@endforeach
                </ul>
                @if ($discountId)
                    <h3 class="mt-4 text-sm font-semibold">Performances</h3>
                    <p class="text-sm text-ink-subdued">{{ $usedCount }} utilisation(s)</p>
                @endif
            </x-ui.card>
            <x-ui.card title="Statut">
                <x-ui.checkbox wire:model="isActive" label="Remise active" help="Décochez pour la désactiver sans la supprimer." />
            </x-ui.card>
            <div class="flex justify-end"><x-ui.button type="submit" variant="primary" loading="save">Enregistrer</x-ui.button></div>
        </div>
    </form>

    @if ($discountId)
        <x-ui.modal name="delete-discount" title="Supprimer cette remise ?" size="sm">
            La remise ne pourra plus être utilisée.
            <x-slot:footer>
                <x-ui.button x-on:click="$dispatch('close-modal', 'delete-discount')">Annuler</x-ui.button>
                <x-ui.button variant="critical" wire:click="delete" loading="delete">Supprimer</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</x-ui.page>
