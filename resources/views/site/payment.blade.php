@php use App\Support\Money; @endphp
<x-layouts::site :title="'Paiement de la commande '.$order->name()">
    <x-slot:head><meta name="robots" content="noindex"></x-slot:head>

    <div class="mx-auto max-w-lg px-4 py-12 sm:py-16">
        <h1 class="text-2xl font-bold tracking-tight">Commande {{ $order->name() }}</h1>
        <p class="mt-1 text-black/60">Total à payer : <span class="font-semibold text-black">{{ Money::format($order->total) }}</span></p>

        @if (session('payment_error'))
            <p class="mt-6 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('payment_error') }}</p>
        @endif

        @if ($status === 'paid')
            <div class="mt-8 rounded-2xl bg-green-50 px-5 py-6 text-green-900">
                <p class="text-lg font-semibold">Merci, votre paiement est confirmé.</p>
                <p class="mt-1 text-sm">Nous préparons votre commande et vous tiendrons informé de son expédition.</p>
            </div>
        @elseif ($status === 'cancelled')
            <p class="mt-8 rounded-2xl bg-black/5 px-5 py-6">Cette commande a été annulée.</p>
        @else
            @if (session('payment_returned'))
                <p class="mt-6 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    Paiement en cours de confirmation. Rechargez cette page dans quelques instants ; si vous avez annulé, choisissez à nouveau un moyen de paiement.
                </p>
            @endif

            @if ($providers->isEmpty())
                <p class="mt-8 rounded-2xl bg-black/5 px-5 py-6">Le paiement en ligne n'est pas disponible pour le moment. Vous pourrez payer à la livraison.</p>
            @else
                <h2 class="mt-8 text-sm font-semibold uppercase tracking-wide text-black/50">Choisissez votre moyen de paiement</h2>
                <div class="mt-3 space-y-3">
                    @foreach ($providers as $provider)
                        <form method="POST" action="{{ $startUrl($provider->provider) }}">
                            @csrf
                            <button type="submit" class="flex w-full items-center justify-between rounded-2xl border border-black/10 bg-white px-5 py-4 text-left transition hover:border-black/30">
                                <span>
                                    <span class="block font-semibold">{{ $provider->label() }}</span>
                                    <span class="block text-sm text-black/60">{{ \App\Payments\Gateways::ALL[$provider->provider][1] }}</span>
                                </span>
                                <span aria-hidden="true" class="text-xl">→</span>
                            </button>
                        </form>
                    @endforeach
                </div>
                <p class="mt-4 text-xs text-black/50">Vous serez redirigé vers la page sécurisée du prestataire. Nous ne voyons jamais vos données de carte.</p>
            @endif
        @endif
    </div>
</x-layouts::site>
