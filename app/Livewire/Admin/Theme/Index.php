<?php

namespace App\Livewire\Admin\Theme;

use App\Models\ActivityLog;
use App\Models\Page;
use App\Models\PageTemplate;
use App\Models\Setting;
use App\Support\LayoutTemplate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Boutique en ligne (b7al Shopify): visibilité, aperçu du thème, pages et modèles. Réglages du thème: Theme\Edit. */
#[Title('Boutique en ligne')]
class Index extends Component
{
    public string $privateMessage = '';

    public string $themeName = '';

    /** « sections » (sections du thème) or a page id: what « / » shows. */
    public string $homePage = 'sections';

    /** Modèles des fiches par défaut ('' = thème). */
    public string $productTemplate = '';

    public string $collectionTemplate = '';

    public function mount(): void
    {
        $this->authorize('content');

        $this->privateMessage = (string) Setting::get('storefront.private_message');
        $this->themeName = (string) Setting::get('storefront.theme_name');
        $this->homePage = (string) (Page::homeId() ?? 'sections');
        $this->productTemplate = (string) (Setting::get('storefront.product_template_id') ?? '');
        $this->collectionTemplate = (string) (Setting::get('storefront.collection_template_id') ?? '');
    }

    /** Page d'accueil: the theme sections or a published page (b7al WordPress). */
    public function updatedHomePage(): void
    {
        $this->authorize('content');
        $this->validate(['homePage' => ['required', 'string', 'max:20', function ($attribute, $value, $fail) {
            if ($value !== 'sections' && ! Page::query()->whereKey((int) $value)->where('is_published', true)->exists()) {
                $fail('Choisissez une page visible sur la boutique.');
            }
        }]]);

        $id = $this->homePage === 'sections' ? null : (int) $this->homePage;
        Page::setHome($id);
        ActivityLog::record('storefront.home_page_changed', null, ['page_id' => $id]);

        $this->dispatch('toast', message: "Page d'accueil mise à jour");
    }

    /** Public / Privé: changes who can see the store, so it needs the « settings » permission. */
    public function setVisibility(string $visibility): void
    {
        $this->authorize('settings');
        validator(['visibility' => $visibility], ['visibility' => ['required', 'in:public,private']])->validate();

        $this->putStorefront(['visibility' => $visibility]);
        ActivityLog::record('storefront.visibility_changed', null, ['visibility' => $visibility]);

        $this->dispatch('close-modal', 'store-private');
        $this->dispatch('toast', message: $visibility === 'private' ? 'Boutique privée' : 'Boutique publique');
    }

    public function makePrivate(): void
    {
        $this->authorize('settings');
        $this->validate(['privateMessage' => ['required', 'string', 'max:500']]);

        $this->putStorefront(['visibility' => 'private', 'private_message' => trim(strip_tags($this->privateMessage))]);
        ActivityLog::record('storefront.visibility_changed', null, ['visibility' => 'private']);

        $this->dispatch('close-modal', 'store-private');
        $this->dispatch('toast', message: 'Boutique privée');
    }

    public function savePrivateMessage(): void
    {
        $this->authorize('settings');
        $this->validate(['privateMessage' => ['required', 'string', 'max:500']]);

        $this->putStorefront(['private_message' => trim(strip_tags($this->privateMessage))]);
        ActivityLog::record('storefront.updated');

        $this->dispatch('close-modal', 'store-private');
        $this->dispatch('toast', message: 'Message enregistré');
    }

    public function renameTheme(): void
    {
        $this->authorize('content');
        $this->validate(['themeName' => ['required', 'string', 'max:60']]);

        $this->putStorefront(['theme_name' => trim(strip_tags($this->themeName))]);
        ActivityLog::record('theme.renamed', null, ['name' => $this->themeName]);

        $this->dispatch('close-modal', 'rename-theme');
        $this->dispatch('toast', message: 'Thème renommé');
    }

    public function updatedProductTemplate(): void
    {
        $this->saveDefaultTemplate('product', $this->productTemplate, 'productTemplate');
    }

    public function updatedCollectionTemplate(): void
    {
        $this->saveDefaultTemplate('collection', $this->collectionTemplate, 'collectionTemplate');
    }

    /** Modèle par défaut of every product / collection that has not chosen its own. */
    private function saveDefaultTemplate(string $kind, string $value, string $property): void
    {
        $this->authorize('content');
        $this->validate([$property => ['nullable', 'integer', Rule::exists('page_templates', 'id')->where('kind', $kind)]]);

        $id = $value !== '' ? (int) $value : null;
        $this->putStorefront([LayoutTemplate::DEFAULT_SETTING[$kind] => $id]);
        ActivityLog::record('storefront.default_template_changed', null, ['kind' => $kind, 'template_id' => $id]);

        $this->dispatch('toast', message: 'Modèle par défaut mis à jour');
    }

    private function putStorefront(array $values): void
    {
        Setting::put('storefront', array_replace(Setting::group('storefront'), $values));
    }

    public function render(): View
    {
        $themeRow = Setting::query()->where('key', 'theme')->first(['created_at', 'updated_at']);

        return view('livewire.admin.theme.index', [
            'visibility' => Setting::get('storefront.visibility'),
            'installedAt' => $themeRow?->created_at ?? Carbon::parse(Setting::query()->min('created_at') ?? now()),
            'savedAt' => $themeRow?->updated_at,
            'pages' => Page::query()->latest('updated_at')->limit(5)->get(['id', 'title', 'slug', 'editor', 'is_published', 'updated_at']),
            'pagesCount' => Page::count(),
            'templatesCount' => PageTemplate::count(),
            'productTemplates' => ['' => 'Thème par défaut'] + LayoutTemplate::options('product'),
            'collectionTemplates' => ['' => 'Thème par défaut'] + LayoutTemplate::options('collection'),
            'homeOptions' => ['sections' => 'Sections du thème (par défaut)']
                + Page::query()->where('is_published', true)->orderBy('title')->limit(500)->pluck('title', 'id')->mapWithKeys(fn ($t, $id) => [(string) $id => $t])->all(),
            'homePageModel' => Page::homeId() ? Page::query()->find(Page::homeId(), ['id', 'title', 'slug', 'is_published']) : null,
            'parts' => PageTemplate::query()->whereIn('kind', PageTemplate::THEME_PARTS)->where('is_active', true)->get(['id', 'name', 'kind'])->keyBy('kind'),
        ]);
    }
}
