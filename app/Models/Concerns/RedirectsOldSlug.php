<?php

namespace App\Models\Concerns;

use App\Models\Redirect;

/** When the slug changes, the old storefront link redirects (301) to the new one. */
trait RedirectsOldSlug
{
    /** « /produits/ », « /collections/ »… */
    abstract public static function storefrontPrefix(): string;

    protected static function bootRedirectsOldSlug(): void
    {
        static::updated(function (self $model) {
            if ($model->wasChanged('slug') && $model->getOriginal('slug')) {
                Redirect::forSlugChange(static::storefrontPrefix(), (string) $model->getOriginal('slug'), (string) $model->slug);
            }
        });
    }
}
