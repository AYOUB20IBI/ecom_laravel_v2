<!DOCTYPE html>
<html lang="fr"><head><meta charset="utf-8"><title>Bon de livraison</title>@include('pdf._styles')</head>
<body>
@foreach ($orders as $order)
    @php $a = $order->shipping_address ?? []; @endphp
    <table class="row"><tr>
        <td><h1>{{ $store['name'] }}</h1><div class="muted">Bon de livraison</div></td>
        <td class="right"><h1>{{ $order->name() }}</h1><div class="muted">{{ $order->placed_at->format('d/m/Y') }}</div></td>
    </tr></table>

    <div class="box" style="margin-top: 20px">
        <div class="muted">Livrer à</div>
        <strong style="font-size: 13px">{{ trim(($a['first_name'] ?? '').' '.($a['last_name'] ?? '')) }}</strong><br>
        {{ $a['address1'] ?? '' }} {{ $a['address2'] ?? '' }}<br>
        {{ trim(($a['zip'] ?? '').' '.($a['city'] ?? '')) }} {{ $a['country'] ?? '' }}<br>
        Tél. : {{ $a['phone'] ?? $order->phone }}
    </div>

    <table class="items">
        <thead><tr><th>Article</th><th>SKU</th><th class="right">Quantité</th></tr></thead>
        <tbody>
        @foreach ($order->items as $item)
            <tr>
                <td>{{ $item->title }}@if ($item->variant_title)<br><span class="muted">{{ $item->variant_title }}</span>@endif</td>
                <td class="muted">{{ $item->sku }}</td>
                <td class="right"><strong>{{ $item->quantity - $item->refunded_quantity }}</strong></td>
            </tr>
        @endforeach
        </tbody>
    </table>

    @if ($order->customer_note)
        <div class="box" style="margin-top: 16px"><div class="muted">Note du client</div>{{ $order->customer_note }}</div>
    @endif
    @unless ($loop->last)<div class="page-break"></div>@endunless
@endforeach
</body></html>
