{{-- Boutique privée: shown to visitors while the store is private. --}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $store['name'] }} — Bientôt disponible</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-screen items-center justify-center bg-[#f7f7f7] px-6 text-[#1a1a1a] antialiased">
    <main class="w-full max-w-md text-center">
        @if (! empty($store['logo']))
            <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($store['logo']) }}" alt="{{ $store['name'] }}" class="mx-auto mb-8 max-h-16 w-auto">
        @else
            <p class="mb-8 text-2xl font-bold tracking-tight">{{ $store['name'] }}</p>
        @endif
        <h1 class="text-3xl font-bold tracking-tight sm:text-4xl">Bientôt disponible</h1>
        <p class="mt-4 whitespace-pre-line text-[16px] leading-relaxed text-black/70">{{ $message }}</p>
        @if (! empty($store['email']))
            <p class="mt-8 text-sm text-black/55">Une question ? <a href="mailto:{{ $store['email'] }}" class="underline underline-offset-4">{{ $store['email'] }}</a></p>
        @endif
    </main>
</body>
</html>
