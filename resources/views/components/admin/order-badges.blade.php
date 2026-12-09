@props(['order'])
@if ($order->isCancelled())
    <x-ui.badge strike>Annulée</x-ui.badge>
@endif
<x-ui.badge :tone="$order->financial_status->tone()" dot>{{ $order->financial_status->label() }}</x-ui.badge>
<x-ui.badge :tone="$order->fulfillment_status->tone()" dot>{{ $order->fulfillment_status->label() }}</x-ui.badge>
