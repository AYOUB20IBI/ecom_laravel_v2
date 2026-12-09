{{-- Shopify-like sign-in layout: soft gradient background + centred white card. --}}
@php $store = \App\Models\Setting::group('store'); @endphp
<!DOCTYPE html>
<html lang="fr">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-[#f1f1f1] font-sans text-ink antialiased">
        <div aria-hidden="true" class="pointer-events-none fixed inset-0 overflow-hidden">
            <div class="absolute -left-40 -top-40 size-[640px] rounded-full bg-[#b8f1d7] opacity-70 blur-[120px]"></div>
            <div class="absolute -right-32 top-1/4 size-[560px] rounded-full bg-[#c9d8ff] opacity-70 blur-[120px]"></div>
            <div class="absolute -bottom-48 left-1/3 size-[620px] rounded-full bg-[#ffe3c2] opacity-70 blur-[120px]"></div>
        </div>

        <div class="relative flex min-h-svh flex-col items-center justify-center px-4 py-10">
            <main class="w-full max-w-[440px] rounded-3xl bg-white p-8 shadow-[0_24px_48px_-12px_rgba(26,26,26,.18),0_0_0_1px_rgba(26,26,26,.06)] sm:p-10">
                <a href="{{ route('home') }}" class="mb-8 inline-flex items-center gap-2">
                    @if ($store['logo'])
                        <img src="{{ Storage::url($store['logo']) }}" alt="{{ $store['name'] }}" class="h-8 w-auto">
                    @else
                        <span class="flex size-8 items-center justify-center rounded-lg bg-brand text-sm font-bold text-white">{{ mb_substr($store['name'], 0, 1) }}</span>
                        <span class="text-base font-bold tracking-tight">{{ $store['name'] }}</span>
                    @endif
                </a>

                {{ $slot }}
            </main>

            <footer class="mt-6 flex gap-5 text-xs text-ink-subdued">
                <a href="{{ route('home') }}" class="hover:text-ink">Boutique</a>
                <a href="mailto:{{ $store['email'] }}" class="hover:text-ink">Aide</a>
                <span>© {{ date('Y') }} {{ $store['name'] }}</span>
            </footer>
        </div>

        <x-ui.toast />
        @fluxScripts
    </body>
</html>
