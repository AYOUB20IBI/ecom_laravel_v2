<x-layouts::auth title="Authentification à deux facteurs">
    <div x-cloak x-data="{
            recovery: @js($errors->has('recovery_code')),
            toggle() { this.recovery = !this.recovery; this.$nextTick(() => (this.recovery ? this.$refs.recovery : this.$refs.code).focus()) },
         }">
        <div x-show="!recovery">
            <x-auth.heading title="Code de vérification" description="Saisissez le code à 6 chiffres de votre application d'authentification." />
        </div>
        <div x-show="recovery">
            <x-auth.heading title="Code de récupération" description="Saisissez l'un de vos codes de récupération d'urgence." />
        </div>

        <form method="POST" action="{{ route('two-factor.login.store') }}" class="space-y-4">
            @csrf
            <div x-show="!recovery">
                <input x-ref="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" autofocus
                       x-bind:disabled="recovery" aria-label="Code"
                       class="h-14 w-full rounded-xl border border-[#8a8a8a] text-center font-mono text-2xl tracking-[.5em] outline-none focus:border-[#303030] focus:ring-2 focus:ring-[#303030]/15">
                @error('code') <p class="mt-1.5 text-sm text-critical-ink">{{ $message }}</p> @enderror
            </div>
            <div x-show="recovery">
                <input x-ref="recovery" name="recovery_code" autocomplete="one-time-code" x-bind:disabled="!recovery" aria-label="Code de récupération"
                       class="h-11 w-full rounded-xl border border-[#8a8a8a] px-3.5 text-sm outline-none focus:border-[#303030] focus:ring-2 focus:ring-[#303030]/15">
                @error('recovery_code') <p class="mt-1.5 text-sm text-critical-ink">{{ $message }}</p> @enderror
            </div>

            <x-auth.button>Continuer</x-auth.button>
        </form>

        <button type="button" @click="toggle()" class="mt-5 w-full text-center text-sm font-medium text-ink-link hover:underline">
            <span x-show="!recovery">Utiliser un code de récupération</span>
            <span x-show="recovery">Utiliser un code d'authentification</span>
        </button>
    </div>
</x-layouts::auth>
