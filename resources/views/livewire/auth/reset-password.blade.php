<x-layouts::auth title="Nouveau mot de passe">
    <x-auth.heading title="Choisir un mot de passe" description="Utilisez au moins 8 caractères." />

    <form method="POST" action="{{ route('password.update') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ request()->route('token') }}">

        <x-auth.input label="Adresse e-mail" name="email" type="email" value="{{ old('email', request('email')) }}" required autocomplete="email" />
        <x-auth.input label="Nouveau mot de passe" name="password" type="password" required autocomplete="new-password"
                      passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}" />
        <x-auth.input label="Confirmer le mot de passe" name="password_confirmation" type="password" required autocomplete="new-password" />

        <x-auth.button data-test="reset-password-button">Enregistrer le mot de passe</x-auth.button>
    </form>
</x-layouts::auth>
