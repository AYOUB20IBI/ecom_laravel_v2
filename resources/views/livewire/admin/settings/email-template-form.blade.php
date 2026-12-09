<x-ui.page :title="$label" :back="route('admin.settings.notifications')" full>
    <x-slot:badges>
        <x-ui.badge :tone="$customized ? 'info' : 'neutral'">{{ $customized ? 'Personnalisé' : 'Par défaut' }}</x-ui.badge>
    </x-slot:badges>
    <x-slot:actions>
        @if ($customized)
            <x-ui.button variant="tertiary" wire:click="resetToDefault" wire:confirm="Rétablir le modèle par défaut ? Vos modifications seront perdues.">Rétablir par défaut</x-ui.button>
        @endif
        <x-ui.button icon="paper-airplane" wire:click="sendTest" loading="sendTest">Envoyer un test</x-ui.button>
        <x-ui.button variant="primary" wire:click="save" loading="save">Enregistrer</x-ui.button>
    </x-slot:actions>

    <p class="-mt-2 mb-4 text-sm text-ink-subdued">{{ $description }}
        <span class="mt-1 flex items-center gap-1.5 text-ink"><flux:icon name="envelope" variant="micro" class="size-4 text-ink-subdued" /> Envoyé à : <span class="font-medium">{{ $recipient }}</span></span>
    </p>
    @error('test')<p class="mb-4 rounded-xl bg-critical-bg px-4 py-3 text-sm text-critical-ink">{{ $message }}</p>@enderror

    <div class="grid gap-4 xl:grid-cols-2">
        <div class="space-y-4" x-data="{
                insert(name) {
                    const el = document.getElementById('f-body'); const tag = '{' + '{ ' + name + ' }' + '}';
                    const start = el.selectionStart ?? el.value.length, end = el.selectionEnd ?? el.value.length;
                    el.value = el.value.slice(0, start) + tag + el.value.slice(end);
                    el.dispatchEvent(new Event('input')); el.focus(); el.selectionStart = el.selectionEnd = start + tag.length;
                }
            }">
            <x-ui.card>
                <div class="space-y-4">
                    <x-ui.input label="Objet" wire:model.live.debounce.500ms="subject" maxlength="190" />
                    <x-ui.input label="Message" wire:model.live.debounce.500ms="body" multiline rows="12" maxlength="5000"
                                help="Texte simple. Une ligne vide commence un nouveau paragraphe. « Bonjour {prénom}, » et la signature sont ajoutés automatiquement." />
                    @if ($hasButton)
                        <x-ui.input label="Texte du bouton" wire:model.live.debounce.500ms="buttonLabel" maxlength="60" help="Laissez vide pour ne pas afficher de bouton." />
                    @endif
                </div>
            </x-ui.card>

            <x-ui.card title="Variables">
                <p class="mb-3 text-sm text-ink-subdued">Cliquez pour insérer dans le message.</p>
                <div class="flex flex-wrap gap-2">
                    @foreach ($variables as $name => $help)
                        @php $tag = '{'.'{ '.$name.' }'.'}'; @endphp
                        <button type="button" x-on:click="insert('{{ $name }}')" title="{{ $help }}"
                                class="rounded-full border border-line bg-surface-subdued px-2.5 py-1 font-mono text-xs hover:bg-surface-hover">{{ $tag }}</button>
                    @endforeach
                </div>
                <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-xs text-ink-subdued">
                    @foreach ($variables as $name => $help)<dt class="font-mono">{{ $name }}</dt><dd>{{ $help }}</dd>@endforeach
                </dl>
            </x-ui.card>
        </div>

        <x-ui.card title="Aperçu" :padding="false">
            @if ($previewHtml)
                <p class="border-b border-line px-4 py-2 text-sm"><span class="text-ink-subdued">Objet :</span> <span class="font-semibold">{{ $previewSubject }}</span></p>
                <iframe srcdoc="{{ $previewHtml }}" sandbox title="Aperçu de l'e-mail" class="h-[640px] w-full rounded-b-[inherit] bg-white"></iframe>
            @else
                <p class="px-4 py-10 text-center text-sm text-ink-subdued">Corrigez le modèle pour voir l'aperçu.</p>
            @endif
        </x-ui.card>
    </div>
</x-ui.page>
