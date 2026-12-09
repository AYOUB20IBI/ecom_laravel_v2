<x-layouts::auth title="Vérification de l'e-mail">
    <x-auth.heading title="Vérifiez votre e-mail" description="Cliquez sur le lien que nous venons de vous envoyer pour activer votre accès." />

    @if (session('status') == 'verification-link-sent')
        <x-auth-session-status status="Un nouveau lien de vérification a été envoyé." />
    @endif

    <form method="POST" action="{{ route('verification.send') }}">
        @csrf
        <x-auth.button>Renvoyer l'e-mail</x-auth.button>
    </form>
    <form method="POST" action="{{ route('logout') }}" class="mt-3">
        @csrf
        <x-auth.button variant="secondary" data-test="logout-button">Se déconnecter</x-auth.button>
    </form>
</x-layouts::auth>
