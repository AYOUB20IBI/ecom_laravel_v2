<x-layouts::auth title="Confirmer le mot de passe">
    <x-auth.heading title="Confirmez votre identité" description="Zone sécurisée : saisissez votre mot de passe pour continuer." />

    <x-auth-session-status :status="session('status')" />

    <form method="POST" action="{{ route('password.confirm.store') }}" class="space-y-4">
        @csrf
        <x-auth.input label="Mot de passe" name="password" type="password" required autofocus autocomplete="current-password" />
        <x-auth.button data-test="confirm-password-button">Confirmer</x-auth.button>
    </form>

    <x-passkey-verify options-route="passkey.confirm-options" submit-route="passkey.confirm"
                      label="Confirmer avec une clé d'accès" loading-label="Confirmation…" separator="ou" />
</x-layouts::auth>
