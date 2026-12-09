@props([
    'optionsRoute' => 'passkey.login-options',
    'submitRoute' => 'passkey.login',
    'label' => __('Sign in with a passkey'),
    'loadingLabel' => __('Authenticating...'),
    'separator' => __('Or continue with email'),
])

@assets
@vite('resources/js/passkeys.js')
@endassets

<div
    x-data="{
        supported: false,
        loading: false,
        error: null,
        updateSupport() {
            this.supported = Boolean(window.Passkeys?.isSupported());
        },
        init() {
            this.updateSupport();

            window.addEventListener('passkeys:ready', () => this.updateSupport(), { once: true });
        },
        async verify() {
            this.loading = true;
            this.error = null;
            try {
                const response = await window.Passkeys.verify({
                    routes: {
                        options: '{{ route($optionsRoute) }}',
                        submit: '{{ route($submitRoute) }}',
                    },
                });
                Livewire.navigate(response.redirect || '/admin');
            } catch (e) {
                if (e.constructor?.name !== 'UserCancelledError') {
                    this.error = e.message;
                }
            } finally {
                this.loading = false;
            }
        },
    }"
>
    <template x-if="supported">
        <div>
            <div class="my-6 flex items-center gap-3 text-xs text-ink-subdued">
                <span class="h-px flex-1 bg-line"></span>{{ $separator }}<span class="h-px flex-1 bg-line"></span>
            </div>
            <button type="button" x-on:click="verify()" x-bind:disabled="loading"
                    class="inline-flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-white text-sm font-semibold text-ink ring-1 ring-[#d4d4d4] hover:bg-surface-hover disabled:opacity-60">
                <flux:icon.finger-print variant="mini" class="size-5" />
                <span x-show="!loading">{{ $label }}</span>
                <span x-show="loading" x-cloak>{{ $loadingLabel }}</span>
            </button>
            <p x-show="error" x-text="error" x-cloak class="mt-2 text-center text-sm text-critical-ink"></p>
        </div>
    </template>
</div>
