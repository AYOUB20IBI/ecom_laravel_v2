<x-layouts::auth title="Connexion">
    <x-auth.heading title="Connexion" description="Continuer vers l'administration de {{ \App\Models\Setting::get('store.name') }}" />

    <x-auth-session-status :status="session('status')" />

    <form method="POST" action="{{ route('login.store') }}" class="space-y-4">
        @csrf

        <x-auth.input label="Adresse e-mail" name="email" type="email" :value="old('email')" required autofocus autocomplete="email" />

        <x-auth.input label="Mot de passe" name="password" type="password" required autocomplete="current-password" />

        <div class="flex items-center justify-between">
            <x-ui.checkbox name="remember" label="Rester connecté" :checked="old('remember')" />
            @if (Route::has('password.request'))
                <a href="{{ route('password.request') }}" class="text-sm font-medium text-ink-link hover:underline">Mot de passe oublié ?</a>
            @endif
        </div>

        <x-auth.button data-test="login-button">Se connecter</x-auth.button>
    </form>

    <x-passkey-verify separator="ou" label="Se connecter avec une clé d'accès" loading-label="Connexion…" />
</x-layouts::auth>
