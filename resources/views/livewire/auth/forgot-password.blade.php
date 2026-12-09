<x-layouts::auth title="Mot de passe oublié">
    <x-auth.heading title="Réinitialiser le mot de passe" description="Saisissez votre e-mail : nous vous enverrons un lien pour choisir un nouveau mot de passe." />

    <x-auth-session-status :status="session('status') ? 'Si un compte existe pour cette adresse, un lien a été envoyé.' : null" />

    <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
        @csrf
        <x-auth.input label="Adresse e-mail" name="email" type="email" :value="old('email')" required autofocus autocomplete="email" />
        <x-auth.button data-test="email-password-reset-link-button">Envoyer le lien</x-auth.button>
    </form>

    <p class="mt-6 text-center text-sm text-ink-subdued">
        <a href="{{ route('login') }}" class="inline-flex items-center gap-1 font-medium text-ink-link hover:underline">
            <flux:icon.arrow-left variant="micro" class="size-4" /> Retour à la connexion
        </a>
    </p>
</x-layouts::auth>
