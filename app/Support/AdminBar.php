<?php

namespace App\Support;

use App\Models\Collection;
use App\Models\Page;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Barre d'administration sur la boutique (b7al Shopify / WordPress): shown to signed-in, active staff
 * only, with « Modifier » for what the page shows (product, collection, page, home page).
 */
class AdminBar
{
    /**
     * @return array{user: User, private: bool, actions: list<array{label: string, url: string, icon: string}>}|null
     */
    public static function data(): ?array
    {
        $user = auth('web')->user();
        if (! $user instanceof User || ! $user->is_active) {
            return null;
        }

        $route = request()->route();
        $slug = (string) ($route?->parameter('slug') ?? '');
        $can = fn (string $permission) => Gate::forUser($user)->allows($permission);
        $actions = [];

        switch ($route?->getName()) {
            case 'home':
                if ($page = Page::home()) {
                    $can('content') && $actions[] = ['label' => 'Modifier la page d\'accueil', 'url' => route('admin.pages.edit', $page), 'icon' => 'pencil'];
                    $can('content') && $page->usesBuilder() && $actions[] = ['label' => 'Concevoir', 'url' => route('admin.pages.builder', $page), 'icon' => 'paint-brush'];
                } elseif ($can('content')) {
                    $actions[] = ['label' => 'Personnaliser l\'accueil', 'url' => route('admin.theme.edit'), 'icon' => 'paint-brush'];
                }
                break;
            case 'products.show':
                if ($can('products') && ($id = Product::query()->where('slug', $slug)->value('id'))) {
                    $actions[] = ['label' => 'Modifier le produit', 'url' => route('admin.products.edit', $id), 'icon' => 'pencil'];
                }
                break;
            case 'collections.show':
                if ($can('products') && ($id = Collection::query()->where('slug', $slug)->value('id'))) {
                    $actions[] = ['label' => 'Modifier la collection', 'url' => route('admin.collections.edit', $id), 'icon' => 'pencil'];
                }
                break;
            case 'pages.show':
                if ($can('content') && ($page = Page::query()->where('slug', $slug)->first(['id', 'editor']))) {
                    $actions[] = ['label' => 'Modifier la page', 'url' => route('admin.pages.edit', $page), 'icon' => 'pencil'];
                    $page->usesBuilder() && $actions[] = ['label' => 'Concevoir', 'url' => route('admin.pages.builder', $page), 'icon' => 'paint-brush'];
                }
                break;
        }

        return ['user' => $user, 'private' => Setting::get('storefront.visibility') === 'private', 'actions' => $actions];
    }
}
