<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BackgroundTask;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    /** File of a finished export: only its owner, still allowed to see that data. */
    public function download(Request $request, BackgroundTask $task): StreamedResponse
    {
        abort_unless(
            $task->user_id === $request->user()->id
                && $task->isExport()
                && $task->status === 'done'
                && $task->file_path
                && Storage::disk('local')->exists($task->file_path),
            404,
        );
        Gate::authorize($task->permission());

        $name = ['products.export' => 'produits', 'products-woo.export' => 'produits-woocommerce', 'collections.export' => 'collections', 'orders.export' => 'commandes', 'customers.export' => 'clients', 'analytics.export' => 'ventes', 'pages.export' => 'pages', 'blog.export' => 'articles'][$task->type] ?? 'export';

        return Storage::disk('local')->download($task->file_path, $name.'-'.$task->finished_at->format('Y-m-d').'.'.pathinfo($task->file_path, PATHINFO_EXTENSION));
    }
}
