<?php

namespace App\Actions\Orders;

use App\Enums\ConfirmationStatus;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Support\AdminNotifier;
use App\Support\EmailTemplates;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Confirmation des commandes (paiement à la livraison): the team calls or WhatsApps the customer,
 * then records the result. « Injoignable » counts an attempt; « Annulée par le client » cancels
 * the order and puts the items back in stock.
 */
class ConfirmOrder
{
    public function __construct(private CancelOrder $cancel) {}

    public function handle(Order $order, ConfirmationStatus $status, ?string $note = null): Order
    {
        $order = DB::transaction(function () use ($order, $status, $note) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($order->isCancelled()) {
                throw ValidationException::withMessages(['confirmation' => 'Cette commande est annulée.']);
            }

            $from = $order->confirmation_status;
            $data = ['confirmation_status' => $status, 'last_contact_at' => now()];
            $message = match ($status) {
                ConfirmationStatus::Confirmed => 'Commande confirmée par le client.',
                ConfirmationStatus::Unreachable => 'Client injoignable (tentative '.($order->confirmation_attempts + 1).').',
                ConfirmationStatus::Declined => 'Le client a refusé la commande.',
                ConfirmationStatus::Pending => 'Confirmation remise à « À confirmer ».',
            };
            if ($status === ConfirmationStatus::Unreachable) {
                $data['confirmation_attempts'] = min(255, $order->confirmation_attempts + 1);
            }
            if ($status === ConfirmationStatus::Confirmed) {
                $data['confirmed_at'] = now();
            }
            $order->update($data);

            $note = trim((string) $note);
            $order->addEvent('confirmation', $message.($note !== '' ? ' Note : '.$note : ''));
            ActivityLog::record($status === ConfirmationStatus::Confirmed ? 'order.confirmed' : 'order.confirmation_changed', $order, [
                'confirmation_status' => [$from?->value, $status->value],
            ]);

            return $order;
        }, 3);

        if ($status === ConfirmationStatus::Declined) {
            $this->cancel->handle($order, 'Annulée par le client', true);
            AdminNotifier::mail('staff_order_declined', EmailTemplates::orderVariables($order), route('admin.orders.show', $order, false));
        }
        if ($status === ConfirmationStatus::Confirmed) {
            EmailTemplates::sendToCustomer('order_confirmed', $order->email, EmailTemplates::orderVariables($order));
        }

        return $order->fresh();
    }

    /**
     * International number for wa.me links: digits only, Moroccan 06… / 07… → 2126… / 2127….
     */
    public static function whatsappNumber(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) === 10 && str_starts_with($digits, '0')) {
            $digits = '212'.substr($digits, 1);
        }

        return strlen($digits) >= 8 && strlen($digits) <= 15 ? $digits : null;
    }
}
