@assets
@vite('resources/js/passkeys.js')
@endassets

<div
    x-data="{
        supported: false,
        showForm: false,
        name: '',
        loading: false,
        error: null,
        updateSupport() {
            this.supported = Boolean(window.Passkeys?.isSupported());
        },
        getDefaultPasskeyName() {
            const ua = navigator.userAgent;

            const browser = [
                { pattern: /Edg|Edge/, name: 'Edge' },
                { pattern: /OPR|Opera|OPiOS/, name: 'Opera' },
                { pattern: /Firefox|FxiOS/, name: 'Firefox' },
                { pattern: /Chrome|CriOS/, name: 'Chrome' },
                { pattern: /Safari/, name: 'Safari' },
            ].find(({ pattern }) => pattern.test(ua))?.name;

            const os = [
                { pattern: /iPhone/, name: 'iPhone' },
                { pattern: /iPad|Macintosh(?=.*Mobile)/, name: 'iPad' },
                { pattern: /Android/, name: 'Android' },
                { pattern: /Mac/, name: 'Mac' },
                { pattern: /Windows/, name: 'Windows' },
            ].find(({ pattern }) => pattern.test(ua))?.name;

            return [browser, os].filter(Boolean).join(' – ') || '';
        },
        init() {
            this.name = this.getDefaultPasskeyName();
            this.updateSupport();

            window.addEventListener('passkeys:ready', () => this.updateSupport(), { once: true });
        },
        async register() {
            if (!this.name.trim()) return;

            this.loading = true;
            this.error = null;

            try {
                await window.Passkeys.register({ name: this.name });
                this.name = '';
                this.showForm = false;
                await $wire.loadPasskeys();
            } catch (e) {
                if (e.constructor?.name !== 'UserCancelledError') {
                    this.error = e.message;
                }
            } finally {
                this.loading = false;
            }
        },
        cancel() {
            this.showForm = false;
            this.name = '';
            this.error = null;
        },
    }"
>
    <template x-if="!supported">
        <p class="text-sm text-ink-subdued">Les clés d'accès ne sont pas prises en charge par ce navigateur.</p>
    </template>

    <template x-if="supported && !showForm">
        <div><x-ui.button icon="plus" x-on:click="showForm = true">Ajouter une clé d'accès</x-ui.button></div>
    </template>

    <template x-if="supported && showForm">
        <div class="space-y-3 rounded-lg border border-line bg-surface-subdued p-3">
            <div class="space-y-1">
                <label class="block text-sm" for="passkey-name">Nom de la clé</label>
                <input id="passkey-name" type="text" x-model="name" maxlength="100" placeholder="Ex. : MacBook, iPhone" x-ref="passkeyNameInput"
                       x-init="$nextTick(() => $refs.passkeyNameInput?.focus())" x-on:keydown.enter.prevent="register()"
                       class="w-full rounded-lg border border-[#8a8a8a] bg-white px-3 py-1.5 text-sm outline-none focus:outline-2 focus:outline-offset-1 focus:outline-ink-link">
                <p class="text-xs text-ink-subdued">Donnez-lui un nom pour la reconnaître plus tard.</p>
            </div>
            <p x-show="error" x-text="error" x-cloak class="text-sm text-critical-ink"></p>
            <div class="flex gap-2">
                <x-ui.button variant="primary" x-on:click="register()" x-bind:disabled="loading || !name.trim()">
                    <span x-show="!loading">Enregistrer la clé</span><span x-show="loading" x-cloak>Enregistrement…</span>
                </x-ui.button>
                <x-ui.button variant="tertiary" x-on:click="cancel()">Annuler</x-ui.button>
            </div>
        </div>
    </template>
</div>
