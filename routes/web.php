<?php

use App\Http\Controllers\Site\CollectionController;
use App\Http\Controllers\Site\HomeController;
use App\Http\Controllers\Site\NewsletterController;
use App\Http\Controllers\Site\PageController;
use App\Http\Controllers\Site\PaymentController;
use App\Http\Controllers\Site\ProductController;
use App\Http\Controllers\Site\SearchController;
use App\Http\Controllers\Site\SeoController;
use App\Http\Middleware\StorefrontVisibility;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Boutique
|--------------------------------------------------------------------------
*/

// Paiement en ligne d'une commande (lien signé), retour du prestataire et notifications (webhooks, sans CSRF).
Route::get('/commande/{order:number}/paiement', [PaymentController::class, 'show'])->middleware('signed')->name('payments.show');
Route::post('/commande/{order:number}/paiement/{provider}', [PaymentController::class, 'start'])
    ->whereIn('provider', ['stripe', 'paypal', 'payzone'])->middleware(['signed', 'throttle:checkout'])->name('payments.start');
Route::get('/commande/{order:number}/paiement/{provider}/retour', [PaymentController::class, 'return'])
    ->whereIn('provider', ['stripe', 'paypal', 'payzone'])->middleware('throttle:checkout')->name('payments.return');
Route::post('/webhooks/paiements/{provider}', [PaymentController::class, 'webhook'])
    ->whereIn('provider', ['stripe', 'paypal', 'payzone'])->withoutMiddleware([ValidateCsrfToken::class])->middleware('throttle:120,1')->name('payments.webhook');

// SEO: robots.txt, sitemap and the Google Shopping feed (Paramètres › Google et SEO).
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('seo.robots');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');
Route::get('/llms.txt', [SeoController::class, 'llms'])->middleware('throttle:60,1')->name('seo.llms');
Route::get('/feeds/google-shopping.xml', [SeoController::class, 'googleFeed'])->middleware('throttle:30,1')->name('seo.google-feed');

// Boutique privée (Boutique en ligne › Privé): only signed-in staff can browse it.
Route::middleware(StorefrontVisibility::class)->group(function () {
    Route::get('/', HomeController::class)->name('home');
    Route::get('/collections/{slug}', [CollectionController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('collections.show');
    Route::get('/produits/{slug}', [ProductController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('products.show');
    Route::get('/pages/{slug}', [PageController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('pages.show');
    Route::post('/newsletter', [NewsletterController::class, 'subscribe'])->middleware('throttle:newsletter')->name('newsletter.subscribe');
    Route::get('/recherche', SearchController::class)->middleware('throttle:search')->name('search');
});

// Old starter-kit URL → admin.
Route::redirect('/dashboard', '/admin')->name('dashboard');

require __DIR__.'/settings.php';
