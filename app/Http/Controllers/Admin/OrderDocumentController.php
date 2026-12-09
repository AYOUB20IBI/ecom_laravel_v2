<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Setting;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Invoice / packing slip PDF (signed link + can:orders). */
class OrderDocumentController extends Controller
{
    public function __invoke(Request $request, string $type): Response
    {
        abort_unless(in_array($type, ['facture', 'bon-de-livraison'], true), 404);

        $ids = collect(explode(',', (string) $request->query('ids')))
            ->filter(fn ($id) => ctype_digit($id))->map(fn ($id) => (int) $id)->unique()->take(100)->all();
        abort_if($ids === [], 404);

        $orders = Order::query()->with('items')->whereIn('id', $ids)->orderBy('id')->get();
        abort_if($orders->isEmpty(), 404);

        $pdf = Pdf::loadView('pdf.'.$type, [
            'orders' => $orders,
            'store' => Setting::group('store'),
            'taxes' => Setting::group('taxes'),
        ])->setPaper('a4');

        $name = $type.'-'.($orders->count() === 1 ? $orders->first()->number : now()->format('Ymd-His')).'.pdf';

        return $pdf->stream($name);
    }
}
