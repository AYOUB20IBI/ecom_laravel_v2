<?php

namespace App\Actions\Orders;

use App\Enums\FulfillmentStatus;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Notifications\OrderShipped;
use App\Support\EmailTemplates;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class FulfillOrder
{
    public function handle(Order $order, ?string $trackingNumber = null, ?string $trackingUrl = null, bool $notify = true): bool
    {
        $done = DB::transaction(function () use ($order, $trackingNumber, $trackingUrl) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($order->fulfillment_status === FulfillmentStatus::Fulfilled || $order->isCancelled()) {
                return null;
            }

            $order->update([
                'fulfillment_status' => FulfillmentStatus::Fulfilled,
                'tracking_number' => $trackingNumber ?: null,
                'tracking_url' => $trackingUrl ?: null,
            ]);
            $order->addEvent('fulfilled', $trackingNumber ? "Articles traités. N° de suivi : {$trackingNumber}." : 'Articles traités.');
            ActivityLog::record('order.fulfilled', $order, ['tracking_number' => $trackingNumber]);

            return $order;
        }, 3);

        if (! $done) {
            return false;
        }

        if ($notify && EmailTemplates::enabled('shipping_confirmation')) {
            Notification::route('mail', $done->email)->notify(new OrderShipped($done));
            $done->addEvent('email_sent', 'E-mail de confirmation d\'expédition envoyé à '.$done->email.'.');
        }

        return true;
    }
}
