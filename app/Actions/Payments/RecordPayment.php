<?php

namespace App\Actions\Payments;

use App\Enums\FinancialStatus;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\PaymentProvider;
use App\Models\PaymentTransaction;
use App\Payments\Gateways;
use App\Payments\Gateways\PayPal;
use App\Payments\PaymentResult;
use App\Support\AdminNotifier;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * A payment confirmed by a gateway (return page or webhook). Recorded once per reference; the order
 * becomes « Payée » only when the amount and currency are the expected ones.
 */
class RecordPayment
{
    /** @return bool true when the order is (now) paid */
    public function handle(PaymentProvider $provider, PaymentResult $result): bool
    {
        return DB::transaction(function () use ($provider, $result) {
            $order = Order::query()->lockForUpdate()->find($result->orderId);
            if (! $order) {
                return false;
            }

            $exists = PaymentTransaction::query()->where(['provider' => $provider->provider, 'reference' => $result->reference, 'kind' => 'sale'])->first();
            if ($exists) {
                return $order->financial_status !== FinancialStatus::Pending;
            }

            $expected = $this->expected($provider, $order);
            $matches = $result->amount === null || ($result->amount === $expected[1] && strtoupper($result->currency) === $expected[0]);
            $status = ! $result->paid ? 'failure' : ($matches ? 'success' : 'mismatch');

            $order->paymentTransactions()->create([
                'provider' => $provider->provider, 'kind' => 'sale', 'status' => $status,
                'amount' => $result->amount ?? $expected[1], 'currency' => strtoupper($result->currency ?: $expected[0]),
                'reference' => $result->reference, 'data' => array_filter($result->data),
            ]);

            if ($status === 'mismatch') {
                $order->addEvent('paid', 'Paiement '.$provider->label().' reçu avec un montant inattendu ('.$result->amount.' '.$result->currency.') : vérifiez avant d\'expédier.');
                AdminNotifier::send('orders', ['kind' => 'order', 'title' => 'Paiement à vérifier '.$order->name(), 'body' => $provider->label().' : montant différent du total', 'url' => route('admin.orders.show', $order, false)]);

                return false;
            }
            if ($status === 'failure' || $order->financial_status !== FinancialStatus::Pending || $order->isCancelled()) {
                return $status === 'success' && $order->financial_status !== FinancialStatus::Pending;
            }

            $order->update(['financial_status' => FinancialStatus::Paid, 'payment_method' => $provider->provider, 'payment_reference' => $result->reference]);
            $order->addEvent('paid', 'Paiement de '.Money::format($order->total).' reçu par '.$provider->label().' (réf. '.$result->reference.').');
            ActivityLog::record('order.paid_online', $order, ['provider' => $provider->provider, 'reference' => $result->reference, 'total' => $order->total]);
            AdminNotifier::send('orders', ['kind' => 'order', 'title' => 'Paiement reçu '.$order->name(), 'body' => $provider->label().' · '.Money::format($order->total), 'url' => route('admin.orders.show', $order, false)]);

            return true;
        }, 3);
    }

    /** Currency and amount the gateway must have taken. @return array{0: string, 1: int} */
    private function expected(PaymentProvider $provider, Order $order): array
    {
        if ($provider->provider === 'paypal') {
            try {
                return PayPal::amount($provider, $order);
            } catch (Throwable) {
                return [Gateways::storeCurrency(), $order->total];
            }
        }

        return [Gateways::storeCurrency(), $order->total];
    }
}
