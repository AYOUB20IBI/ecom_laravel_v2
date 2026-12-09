<?php

namespace App\Actions\Orders;

use App\Enums\FinancialStatus;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** Manual payment (no payment gateway: CLAUDE.md). */
class MarkOrderPaid
{
    public function handle(Order $order): bool
    {
        return DB::transaction(function () use ($order) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($order->financial_status !== FinancialStatus::Pending || $order->isCancelled()) {
                return false;
            }

            $order->update(['financial_status' => FinancialStatus::Paid]);
            $order->addEvent('paid', 'Paiement de '.Money::format($order->total).' marqué comme reçu.');
            ActivityLog::record('order.paid', $order, ['total' => $order->total]);

            return true;
        }, 3);
    }
}
