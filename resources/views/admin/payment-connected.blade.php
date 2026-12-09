<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $failed ? 'Connexion échouée' : 'Connecté' }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; font-family: ui-sans-serif, system-ui, sans-serif; background: #f1f1f1; color: #303030; }
        .box { max-width: 22rem; margin: 1rem; padding: 1.5rem; border-radius: 1rem; background: #fff; box-shadow: 0 1px 3px rgba(0,0,0,.12); text-align: center; }
        p { margin: .5rem 0 0; font-size: .875rem; color: #616161; }
        a { display: inline-block; margin-top: 1rem; padding: .5rem 1rem; border-radius: .6rem; background: #303030; color: #fff; text-decoration: none; font-size: .875rem; font-weight: 600; }
    </style>
</head>
<body>
    <div class="box">
        <strong>{{ $message }}</strong>
        <p>Cette fenêtre va se fermer. Sinon, revenez à la boutique.</p>
        <a href="{{ $url }}">Revenir aux paramètres</a>
    </div>
    <script>
        // The settings page listens to this key (localStorage works between our own windows even
        // when the gateway pages cut the link with the opener).
        try { localStorage.setItem('integration-connected', @js($provider.':'.now()->getTimestampMs())); } catch (e) {}
        setTimeout(() => window.close(), 600);
    </script>
</body>
</html>
