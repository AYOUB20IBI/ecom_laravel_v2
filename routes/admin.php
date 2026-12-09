<?php

use App\Http\Controllers\Admin\ExportController;
use App\Http\Controllers\Admin\GoogleConnectController;
use App\Http\Controllers\Admin\ImportTemplateController;
use App\Http\Controllers\Admin\OrderDocumentController;
use App\Http\Controllers\Admin\PageBuilderController;
use App\Http\Controllers\Admin\PageTemplateController;
use App\Http\Controllers\Admin\PaymentConnectController;
use App\Livewire\Admin;
use App\Support\EmailTemplates;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin (dashboard) — prefix /admin, name admin.
|--------------------------------------------------------------------------
| Each Livewire screen also authorizes its own permission in mount() and
| in every write action (CLAUDE.md, règle 4).
*/

Route::livewire('/', Admin\Home\Index::class)->name('home');

// Files of queued CSV exports: owner only, with the task's permission.
Route::get('/taches/{task}/telecharger', [ExportController::class, 'download'])->name('tasks.download');

Route::middleware('can:orders')->group(function () {
    Route::livewire('/commandes', Admin\Orders\Index::class)->name('orders.index');
    Route::get('/commandes-import/modele', [ImportTemplateController::class, 'orders'])->name('orders.import-template');
    Route::livewire('/commandes/{order}', Admin\Orders\Show::class)->name('orders.show');
    Route::livewire('/commandes/{order}/modifier', Admin\Orders\Edit::class)->name('orders.edit');
    Route::livewire('/retours', Admin\Returns\Index::class)->name('returns.index');
    Route::livewire('/brouillons', Admin\DraftOrders\Index::class)->name('draft-orders.index');
    Route::livewire('/brouillons/nouveau', Admin\DraftOrders\Form::class)->name('draft-orders.create');
    Route::livewire('/brouillons/{draftOrder}', Admin\DraftOrders\Form::class)->name('draft-orders.edit');
    Route::get('/commandes-documents/{type}', OrderDocumentController::class)->middleware('signed')->name('orders.documents');
});

Route::middleware('can:customers')->group(function () {
    Route::livewire('/clients', Admin\Customers\Index::class)->name('customers.index');
    Route::get('/clients-import/modele', [ImportTemplateController::class, 'customers'])->name('customers.import-template');
    Route::livewire('/clients/{customer}', Admin\Customers\Show::class)->name('customers.show');
});

Route::middleware('can:products')->group(function () {
    Route::livewire('/produits', Admin\Products\Index::class)->name('products.index');
    Route::livewire('/produits/nouveau', Admin\Products\Form::class)->name('products.create');
    Route::livewire('/produits/editeur-en-masse', Admin\Products\BulkEditor::class)->name('products.bulk-edit');
    Route::livewire('/avis', Admin\Reviews\Index::class)->name('reviews.index');
    Route::livewire('/produits/{product}', Admin\Products\Form::class)->name('products.edit');
    Route::get('/produits-import/modele', [ImportTemplateController::class, 'products'])->name('products.import-template');

    Route::livewire('/collections', Admin\Collections\Index::class)->name('collections.index');
    Route::get('/collections-import/modele', [ImportTemplateController::class, 'collections'])->name('collections.import-template');
    Route::livewire('/collections/nouvelle', Admin\Collections\Form::class)->name('collections.create');
    Route::livewire('/collections/{collection}', Admin\Collections\Form::class)->name('collections.edit');

    Route::livewire('/stock', Admin\Inventory\Index::class)->name('inventory.index');

    Route::livewire('/taches-planifiees', Admin\ScheduledImports\Index::class)->name('scheduled-imports.index');
    Route::livewire('/taches-planifiees/nouvelle', Admin\ScheduledImports\Form::class)->name('scheduled-imports.create');
    Route::livewire('/taches-planifiees/{scheduledImport}', Admin\ScheduledImports\Form::class)->name('scheduled-imports.edit');
});

Route::livewire('/analyse', Admin\Analytics\Index::class)->middleware('can:analytics')->name('analytics.index');

Route::middleware('can:discounts')->group(function () {
    Route::livewire('/remises', Admin\Discounts\Index::class)->name('discounts.index');
    Route::livewire('/remises/nouvelle', Admin\Discounts\Form::class)->name('discounts.create');
    Route::livewire('/remises/{discount}', Admin\Discounts\Form::class)->name('discounts.edit');
    Route::livewire('/cartes-cadeaux', Admin\GiftCards\Index::class)->name('gift-cards.index');
    Route::livewire('/cartes-cadeaux/nouvelle', Admin\GiftCards\Form::class)->name('gift-cards.create');
    Route::livewire('/cartes-cadeaux/{giftCard}', Admin\GiftCards\Form::class)->name('gift-cards.edit');
});

Route::middleware('can:content')->group(function () {
    Route::livewire('/fichiers', Admin\Files\Index::class)->name('files.index');
    Route::livewire('/metaobjets', Admin\Metaobjects\Index::class)->name('metaobjects.index');
    Route::livewire('/metaobjets/definitions/nouvelle', Admin\Metaobjects\DefinitionForm::class)->name('metaobjects.definitions.create');
    Route::livewire('/metaobjets/definitions/{definition}', Admin\Metaobjects\DefinitionForm::class)->name('metaobjects.definitions.edit');
    Route::livewire('/metaobjets/{definition:type}', Admin\Metaobjects\Entries::class)->name('metaobjects.entries');
    Route::livewire('/metaobjets/{definition:type}/nouvelle', Admin\Metaobjects\EntryForm::class)->name('metaobjects.entries.create');
    Route::livewire('/metaobjets/{definition:type}/{metaobject}', Admin\Metaobjects\EntryForm::class)->name('metaobjects.entries.edit');

    Route::livewire('/blog', Admin\Blog\Index::class)->name('blog.index');
    Route::get('/blog-import/modele', [ImportTemplateController::class, 'blogPosts'])->name('blog.import-template');
    Route::livewire('/blog/nouveau', Admin\Blog\Form::class)->name('blog.create');
    Route::livewire('/blog/{post}', Admin\Blog\Form::class)->name('blog.edit');

    Route::livewire('/audit-seo', Admin\Seo\Audit::class)->name('seo-audit');
    Route::livewire('/pages', Admin\Pages\Index::class)->name('pages.index');
    Route::get('/pages-import/modele', [ImportTemplateController::class, 'pages'])->name('pages.import-template');
    Route::livewire('/pages/nouvelle', Admin\Pages\Form::class)->name('pages.create');
    Route::livewire('/pages/{page}', Admin\Pages\Form::class)->name('pages.edit');

    // Constructeur de pages (GrapesJS) + modèles.
    Route::get('/pages/{page}/editeur', [PageBuilderController::class, 'edit'])->name('pages.builder');
    Route::put('/pages/{page}/editeur', [PageBuilderController::class, 'update'])->name('pages.builder.update');
    Route::get('/pages/{page}/export', [PageBuilderController::class, 'export'])->name('pages.export');
    Route::post('/editeur/images', [PageBuilderController::class, 'upload'])->name('pages.builder.upload');
    Route::post('/editeur/widget', [PageBuilderController::class, 'widget'])->name('builder.widget');
    Route::post('/editeur/import', [PageBuilderController::class, 'import'])->name('builder.import');
    Route::get('/modeles/{template}/editeur', [PageBuilderController::class, 'editTemplate'])->name('page-templates.builder');
    Route::put('/modeles/{template}/editeur', [PageBuilderController::class, 'updateTemplate'])->name('page-templates.builder.update');
    Route::patch('/modeles/{template}/nom', [PageBuilderController::class, 'renameTemplate'])->name('page-templates.rename');
    Route::patch('/pages/{page}/titre', [PageBuilderController::class, 'renamePage'])->name('pages.builder.rename');
    Route::post('/modeles', [PageTemplateController::class, 'store'])->name('page-templates.store');
    Route::get('/modeles/{template}/export', [PageTemplateController::class, 'export'])->name('page-templates.export');
    Route::livewire('/boutique-en-ligne/modeles', Admin\PageTemplates\Index::class)->name('page-templates.index');

    Route::livewire('/redirections', Admin\Redirects\Index::class)->name('redirects.index');

    Route::livewire('/menus', Admin\Menus\Index::class)->name('menus.index');
    Route::livewire('/menus/nouveau', Admin\Menus\Form::class)->name('menus.create');
    Route::livewire('/menus/{menu}', Admin\Menus\Form::class)->name('menus.edit');

    Route::livewire('/boutique-en-ligne', Admin\Theme\Index::class)->name('theme.index');
    Route::livewire('/boutique-en-ligne/personnaliser', Admin\Theme\Edit::class)->name('theme.edit');
});

Route::middleware('can:settings')->prefix('parametres')->name('settings.')->group(function () {
    Route::livewire('/', Admin\Settings\General::class)->name('general');
    Route::livewire('/utilisateurs', Admin\Settings\Users\Index::class)->name('users.index');
    Route::livewire('/utilisateurs/inviter', Admin\Settings\Users\Form::class)->name('users.create');
    Route::livewire('/utilisateurs/{user}', Admin\Settings\Users\Form::class)->name('users.edit');
    Route::livewire('/expedition', Admin\Settings\Shipping::class)->name('shipping');
    Route::livewire('/taxes', Admin\Settings\Taxes::class)->name('taxes');
    Route::livewire('/notifications', Admin\Settings\Notifications::class)->name('notifications');
    Route::livewire('/notifications/{key}', Admin\Settings\EmailTemplateForm::class)->whereIn('key', array_keys(EmailTemplates::DEFINITIONS))->name('email-templates.edit');
    Route::livewire('/journal', Admin\Settings\ActivityLogs::class)->name('activity');
    Route::livewire('/google', Admin\Settings\Google::class)->name('google');
    Route::get('/google/connecter', [GoogleConnectController::class, 'connect'])->middleware('throttle:10,1')->name('google.connect');
    Route::get('/google/connecte', [GoogleConnectController::class, 'callback'])->middleware('throttle:10,1')->name('google.callback');
    Route::livewire('/paiements', Admin\Settings\Payments\Index::class)->name('payments');
    Route::livewire('/paiements/{provider}', Admin\Settings\Payments\Edit::class)->whereIn('provider', ['cod', 'stripe', 'paypal', 'payzone'])->name('payments.edit');
    Route::get('/paiements/{provider}/connecter', [PaymentConnectController::class, 'connect'])->whereIn('provider', ['stripe', 'paypal'])->name('payments.connect');
    Route::get('/paiements/{provider}/connecte', [PaymentConnectController::class, 'callback'])->whereIn('provider', ['stripe', 'paypal'])->name('payments.callback');
    Route::livewire('/champs-meta', Admin\Settings\Metafields\Index::class)->name('metafields.index');
    Route::livewire('/champs-meta/{ownerType}', Admin\Settings\Metafields\Definitions::class)->name('metafields.definitions');
});
