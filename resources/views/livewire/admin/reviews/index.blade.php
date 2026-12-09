<x-ui.page title="Avis clients" full>
    <x-slot:actions>
        <x-ui.button variant="primary" x-on:click="$dispatch('open-modal', 'review-new')">Ajouter un avis</x-ui.button>
    </x-slot:actions>

    <div class="mb-4 grid grid-cols-2 gap-3 md:grid-cols-4">
        <x-ui.card :padding="false"><x-admin.stat-tile label="Avis" :value="number_format((int) $stats->total, 0, ',', ' ')" /></x-ui.card>
        <x-ui.card :padding="false"><x-admin.stat-tile label="En attente" :value="number_format((int) $stats->pending, 0, ',', ' ')" /></x-ui.card>
        <x-ui.card :padding="false"><x-admin.stat-tile label="Note moyenne" :value="$stats->average ? number_format((float) $stats->average, 1, ',', ' ').' / 5' : '—'" /></x-ui.card>
        <x-ui.card :padding="false">
            <div class="px-5 py-4">
                <x-ui.checkbox wire:model.live="autoPublish" label="Publication automatique" help="Publier les nouveaux avis sans validation." />
            </div>
        </x-ui.card>
    </div>

    <x-ui.card :padding="false">
        <div class="border-b border-line">
            <x-ui.tabs :tabs="\App\Livewire\Admin\Reviews\Index::TABS" model="tab" :current="$currentTab" />
        </div>
        <div class="flex flex-wrap items-center gap-2 border-b border-line px-3 py-2">
            <div class="min-w-48 flex-1">
                <x-ui.input wire:model.live.debounce.400ms="search" placeholder="Rechercher par produit, auteur ou contenu" label="Rechercher" label-hidden search maxlength="100" />
            </div>
            <x-ui.select wire:model.live="rating" :options="\App\Livewire\Admin\Reviews\Index::RATINGS" label="Note" label-hidden chip class="w-[calc(50%-0.25rem)] sm:w-40" />
        </div>

        @if (count($selected))
            <div class="flex flex-wrap items-center gap-2 border-b border-line bg-surface-subdued px-3 py-2">
                <span class="text-sm font-semibold">{{ count($selected) }} sélectionné(s)</span>
                <x-ui.button size="sm" wire:click="bulkStatus('published')">Publier</x-ui.button>
                <x-ui.button size="sm" wire:click="bulkStatus('hidden')">Masquer</x-ui.button>
                <x-ui.button size="sm" variant="critical" wire:click="bulkDelete" wire:confirm="Supprimer définitivement les avis sélectionnés ?">Supprimer</x-ui.button>
            </div>
        @endif

        @if ($reviews->isEmpty())
            <x-ui.empty-state heading="Aucun avis" icon="star">
                Les avis laissés par vos clients apparaîtront ici. Vous pouvez aussi en ajouter manuellement (avis reçus par WhatsApp, e-mail…).
            </x-ui.empty-state>
        @else
            <ul class="divide-y divide-line">
                @foreach ($reviews as $review)
                    <li class="flex gap-3 px-4 py-4" wire:key="review-{{ $review->id }}">
                        <x-ui.checkbox wire:model.live="selected" value="{{ $review->id }}" aria-label="Sélectionner" />
                        <div class="min-w-0 flex-1 space-y-1.5">
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                <span class="flex text-[#1a1a1a]" aria-label="{{ $review->rating }} sur 5">
                                    @for ($s = 1; $s <= 5; $s++)
                                        <flux:icon.star variant="micro" @class(['size-4', 'text-[#ffb800]' => $s <= $review->rating, 'text-[#d4d4d4]' => $s > $review->rating]) />
                                    @endfor
                                </span>
                                <x-ui.badge :tone="$review->statusTone()">{{ $review->statusLabel() }}</x-ui.badge>
                                @if ($review->is_verified)<x-ui.badge tone="info">Achat vérifié</x-ui.badge>@endif
                                <span class="text-xs text-ink-subdued">{{ $review->author_name }} · {{ $review->created_at->translatedFormat('j M Y') }}</span>
                            </div>
                            @if ($review->title)<p class="text-sm font-semibold">{{ $review->title }}</p>@endif
                            <p class="whitespace-pre-line text-sm text-ink">{{ Str::limit($review->body, 600) }}</p>
                            <p class="text-xs text-ink-subdued">
                                Produit :
                                @if ($review->product && ! $review->product->trashed())
                                    <a href="{{ route('admin.products.edit', $review->product_id) }}" wire:navigate class="text-ink-link hover:underline">{{ $review->product->title }}</a>
                                @else
                                    {{ $review->product?->title ?? 'Supprimé' }}
                                @endif
                            </p>
                            @if ($review->reply)
                                <div class="mt-2 rounded-xl bg-[#f7f7f7] px-3 py-2 text-sm">
                                    <p class="text-xs font-semibold text-ink-subdued">Votre réponse · {{ $review->replied_at?->translatedFormat('j M Y') }}</p>
                                    <p class="whitespace-pre-line">{{ $review->reply }}</p>
                                </div>
                            @endif
                        </div>
                        <div class="flex shrink-0 flex-col items-end gap-1.5 sm:flex-row sm:items-start">
                            @if ($review->status !== 'published')
                                <x-ui.button size="sm" variant="primary" wire:click="setStatus({{ $review->id }}, 'published')">Publier</x-ui.button>
                            @else
                                <x-ui.button size="sm" wire:click="setStatus({{ $review->id }}, 'hidden')">Masquer</x-ui.button>
                            @endif
                            <x-ui.dropdown>
                                <x-slot:trigger><x-ui.button size="sm" icon="ellipsis-horizontal" aria-label="Plus d'actions" /></x-slot:trigger>
                                <x-ui.dropdown.item icon="chat-bubble-left" wire:click="editReply({{ $review->id }})">{{ $review->reply ? 'Modifier la réponse' : 'Répondre' }}</x-ui.dropdown.item>
                                @if ($review->status === 'pending')
                                    <x-ui.dropdown.item icon="eye-slash" wire:click="setStatus({{ $review->id }}, 'hidden')">Masquer</x-ui.dropdown.item>
                                @elseif ($review->status === 'hidden')
                                    <x-ui.dropdown.item icon="clock" wire:click="setStatus({{ $review->id }}, 'pending')">Remettre en attente</x-ui.dropdown.item>
                                @endif
                                <x-ui.dropdown.item icon="trash" danger wire:click="delete({{ $review->id }})" wire:confirm="Supprimer définitivement cet avis ?">Supprimer</x-ui.dropdown.item>
                            </x-ui.dropdown>
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="px-4 py-3">{{ $reviews->links() }}</div>
        @endif
    </x-ui.card>

    {{-- Réponse --}}
    <x-ui.modal name="review-reply" title="Répondre à l'avis">
        <x-ui.input wire:model="reply" multiline rows="5" maxlength="2000" label="Réponse publique" help="Affichée sous l'avis sur la page produit. Laissez vide pour supprimer la réponse." />
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'review-reply')">Annuler</x-ui.button>
            <x-ui.button variant="primary" wire:click="saveReply" loading="saveReply">Enregistrer</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    {{-- Ajout manuel --}}
    <x-ui.modal name="review-new" title="Ajouter un avis">
        <div class="space-y-4">
            <div>
                <span class="mb-1 block text-sm">Produit</span>
                @if ($newProduct)
                    <div class="field-box flex h-9 items-center justify-between px-3 text-sm">
                        <span class="truncate">{{ $newProduct->title }}</span>
                        <button type="button" wire:click="clearProduct" class="text-ink-subdued hover:text-ink" aria-label="Changer">
                            <flux:icon.x-mark variant="micro" class="size-4" />
                        </button>
                    </div>
                @endif
                @if (! $newProduct)
                    <div class="relative">
                        <x-ui.input wire:model.live.debounce.300ms="newProductSearch" placeholder="Rechercher un produit" label="Produit" label-hidden search maxlength="100" :error="$errors->first('newProductId')" />
                        @if ($productResults->isNotEmpty())
                            <div class="absolute inset-x-0 top-full z-40 mt-1 rounded-xl bg-white p-1.5 shadow-popover">
                                @foreach ($productResults as $p)
                                    <button type="button" wire:click="chooseProduct({{ $p->id }})" class="block w-full truncate rounded-lg px-2 py-1.5 text-left text-sm hover:bg-[#f1f1f1]">{{ $p->title }}</button>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input label="Nom du client" wire:model="newAuthor" maxlength="80" />
                <x-ui.input label="E-mail (facultatif)" type="email" wire:model="newEmail" maxlength="190" />
            </div>
            <x-ui.select label="Note" wire:model="newRating" :options="[5 => '★★★★★ (5)', 4 => '★★★★ (4)', 3 => '★★★ (3)', 2 => '★★ (2)', 1 => '★ (1)']" />
            <x-ui.input label="Titre (facultatif)" wire:model="newTitle" maxlength="120" />
            <x-ui.input label="Avis" wire:model="newBody" multiline rows="4" maxlength="5000" />
            <x-ui.checkbox wire:model="newPublished" label="Publier immédiatement" />
        </div>
        <x-slot:footer>
            <x-ui.button x-on:click="$dispatch('close-modal', 'review-new')">Annuler</x-ui.button>
            <x-ui.button variant="primary" wire:click="createReview" loading="createReview">Ajouter</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</x-ui.page>
