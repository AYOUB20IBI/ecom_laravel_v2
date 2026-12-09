@php use App\Support\Money; @endphp
<!DOCTYPE html>
<html lang="fr"><head><meta charset="utf-8"><title>Facture</title>@include('pdf._styles')</head>
<body>
@foreach ($orders as $order)
    @php $a = $order->shipping_address ?? []; $b = $order->billing_address ?: $a; @endphp
    <table class="row"><tr>
        <td>
            <h1>{{ $store['name'] }}</h1>
            <div class="muted">{{ $store['address'] }}<br>{{ $store['email'] }} {{ $store['phone'] ? '· '.$store['phone'] : '' }}</div>
        </td>
        <td class="right">
            <h1>Facture</h1>
            <div>Commande <strong>{{ $order->name() }}</strong></div>
            <div class="muted">{{ $order->placed_at->format('d/m/Y') }}</div>
            <div class="muted">{{ $order->financial_status->label() }}</div>
        </td>
    </tr></table>

    <table class="row" style="margin-top: 20px"><tr>
        <td style="width: 50%">
            <div class="muted">Facturé à</div>
            <strong>{{ trim(($b['first_name'] ?? '').' '.($b['last_name'] ?? '')) }}</strong><br>
            {{ $b['address1'] ?? '' }} {{ $b['address2'] ?? '' }}<br>
            {{ trim(($b['zip'] ?? '').' '.($b['city'] ?? '')) }} {{ $b['country'] ?? '' }}<br>
            {{ $order->email }}
        </td>
        <td>
            <div class="muted">Livré à</div>
            <strong>{{ trim(($a['first_name'] ?? '').' '.($a['last_name'] ?? '')) }}</strong><br>
            {{ $a['address1'] ?? '' }} {{ $a['address2'] ?? '' }}<br>
            {{ trim(($a['zip'] ?? '').' '.($a['city'] ?? '')) }} {{ $a['country'] ?? '' }}<br>
            {{ $order->phone }}
        </td>
    </tr></table>

    <table class="items">
        <thead><tr><th>Article</th><th>SKU</th><th class="right">Prix</th><th class="right">Qté</th><th class="right">Total</th></tr></thead>
        <tbody>
        @foreach ($order->items as $item)
            <tr>
                <td>{{ $item->title }}@if ($item->variant_title)<br><span class="muted">{{ $item->variant_title }}</span>@endif</td>
                <td class="muted">{{ $item->sku }}</td>
                <td class="right">{{ Money::format($item->price) }}</td>
                <td class="right">{{ $item->quantity }}</td>
                <td class="right">{{ Money::format($item->total) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>Sous-total</td><td class="right">{{ Money::format($order->subtotal) }}</td></tr>
        @if ($order->discount_total > 0)<tr><td>Remise {{ $order->discount_code }}</td><td class="right">−{{ Money::format($order->discount_total) }}</td></tr>@endif
        <tr><td>Livraison</td><td class="right">{{ Money::format($order->shipping_total) }}</td></tr>
        <tr><td>TVA {{ $taxes['rate'] }} % {{ $taxes['prices_include_tax'] ? '(incluse)' : '' }}</td><td class="right">{{ Money::format($order->tax_total) }}</td></tr>
        <tr class="grand"><td>Total</td><td class="right">{{ Money::format($order->total) }}</td></tr>
        @if ($order->refunded_total > 0)<tr><td>Remboursé</td><td class="right">−{{ Money::format($order->refunded_total) }}</td></tr>@endif
    </table>

    <p class="muted" style="margin-top: 30px">Merci pour votre commande.</p>
    @unless ($loop->last)<div class="page-break"></div>@endunless
@endforeach
</body></html>
