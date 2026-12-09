<?php

namespace App\Livewire\Admin\Home;

use App\Enums\FinancialStatus;
use App\Enums\FulfillmentStatus;
use App\Livewire\Concerns\WithDateRange;
use App\Models\Order;
use App\Models\Setting;
use App\Support\SalesStats;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Accueil')]
class Index extends Component
{
    use WithDateRange;

    public const PERIODS = ['today' => "Aujourd'hui", '7' => '7 derniers jours', '30' => '30 derniers jours'];

    #[Url]
    public string $period = '7';

    public function render(): View
    {
        $user = auth()->user();
        $range = $this->customRange();
        $period = $range ? 'custom' : (array_key_exists($this->period, self::PERIODS) ? $this->period : '7');
        $canSales = $user->can('orders') || $user->can('analytics');
        $data = ['store' => Setting::group('store'), 'canSales' => $canSales, 'hasOrders' => false, 'rangeLabel' => $this->rangeLabel(), 'currentPeriod' => $period];

        if ($canSales && Order::exists()) {
            $stats = $range ? new SalesStats('custom', ...$range) : new SalesStats($period);
            $data = [
                ...$data,
                'hasOrders' => true,
                'bucket' => $stats->bucket,
                'stats' => $stats->comparison(),
                'series' => $stats->series(),
                'topProducts' => $stats->topProducts(5),
            ];
        }

        if ($user->can('orders')) {
            $data += [
                'todo' => [
                    'unfulfilled' => Order::query()->open()->where('fulfillment_status', FulfillmentStatus::Unfulfilled)->count(),
                    'unpaid' => Order::query()->whereNull('cancelled_at')->where('financial_status', FinancialStatus::Pending)->count(),
                ],
                'latestOrders' => Order::query()->latest('placed_at')->latest('id')->limit(5)->get(),
            ];
        }

        if ($user->can('products')) {
            $data['outOfStock'] = SalesStats::outOfStockCount();
        }

        return view('livewire.admin.home.index', $data);
    }
}
