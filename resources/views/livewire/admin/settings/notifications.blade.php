<x-admin.settings-shell title="Notifications">
    <x-ui.save-bar save="save" />

    <form wire:submit="save" class="space-y-4">
        <p class="text-sm text-ink-subdued">
            Tous les e-mails que la boutique peut envoyer. Les e-mails client partent à l'adresse du client ;
            pour chaque notification de l'équipe, choisissez les adresses qui la reçoivent (jusqu'à {{ $max }}, séparées par des virgules).
        </p>

        @foreach (\App\Support\EmailTemplates::GROUPS as $group => $groupLabel)
            @continue (empty($groups[$group]))
            <x-ui.card :title="$groupLabel" :padding="false">
                <ul class="mt-3">
                    @foreach ($groups[$group] as $key => $email)
                        <li class="border-t border-line px-5 py-3" wire:key="email-{{ $key }}">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0 flex-1">
                                    @if ($email['always'])
                                        <div class="flex items-start gap-2">
                                            <flux:icon name="lock-closed" variant="micro" class="mt-0.5 size-4 shrink-0 text-ink-subdued" />
                                            <div>
                                                <span class="block text-sm text-ink">{{ $email['label'] }}</span>
                                                <span class="block text-sm text-ink-subdued">{{ $email['description'] }}</span>
                                            </div>
                                        </div>
                                    @else
                                        <x-ui.checkbox wire:model="emails.{{ $key }}" :label="$email['label']" :help="$email['description']" />
                                    @endif

                                    <div class="mt-1.5 flex flex-wrap items-center gap-2 pl-6 text-xs">
                                        <span class="inline-flex items-center gap-1 text-ink-subdued">
                                            <flux:icon name="envelope" variant="micro" class="size-3.5" />
                                            Envoyé à : <span class="font-medium text-ink">{{ $email['recipient'] }}</span>
                                        </span>
                                        @if ($email['always'])
                                            <x-ui.badge>Toujours envoyé</x-ui.badge>
                                        @endif
                                        @unless ($email['live'])
                                            <x-ui.badge tone="info">Actif quand la boutique sera en ligne</x-ui.badge>
                                        @endunless
                                    </div>
                                </div>
                                <x-ui.button size="sm" variant="tertiary" icon="pencil-square" href="{{ route('admin.settings.email-templates.edit', $key) }}" wire:navigate>Modifier le modèle</x-ui.button>
                            </div>

                            @if ($email['to'] === 'staff')
                                <div class="mt-2 pl-6">
                                    <x-ui.input wire:model="recipients.{{ $key }}" label="Destinataires" label-hidden
                                                placeholder="equipe@boutique.ma, gerant@boutique.ma" maxlength="2000" />
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-ui.card>
        @endforeach

        <x-ui.card title="Alertes de stock">
            <div class="max-w-xs">
                <x-ui.input label="Seuil de stock faible" type="number" min="0" max="10000" wire:model="lowStockThreshold"
                            help="Une alerte apparaît dans la cloche (et par e-mail si « Stock faible » est coché) quand le stock d'une variante descend à ce nombre." />
            </div>
        </x-ui.card>

        <div class="flex justify-end">
            <x-ui.button type="submit" variant="primary" loading="save">Enregistrer</x-ui.button>
        </div>
    </form>
</x-admin.settings-shell>
