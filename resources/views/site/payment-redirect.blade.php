{{-- Posts the signed payment request to the gateway (Payzone). --}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Redirection vers le paiement…</title>
</head>
<body style="font-family: system-ui, sans-serif; display: flex; min-height: 100vh; align-items: center; justify-content: center; margin: 0; background: #f7f7f7">
    <form id="pay" method="POST" action="{{ $redirect->url }}" style="text-align: center">
        @foreach ($redirect->fields as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <p>Redirection vers la page de paiement sécurisée…</p>
        <noscript><button type="submit">Continuer vers le paiement</button></noscript>
    </form>
    <script>document.getElementById('pay').submit();</script>
</body>
</html>
