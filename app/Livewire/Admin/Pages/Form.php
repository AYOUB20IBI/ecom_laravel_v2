<?php

namespace App\Livewire\Admin\Pages;

use App\Livewire\Concerns\WithSeoImage;
use App\Models\ActivityLog;
use App\Models\Page;
use App\Support\Html;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Title('Page')]
class Form extends Component
{
    use WithFileUploads, WithSeoImage;

    #[Locked]
    public ?int $pageId = null;

    #[Locked]
    public string $editor = 'rich';

    public string $title = '';

    public string $body = '';

    public bool $isPublished = true;

    /** Page d'accueil de la boutique (instead of the theme sections). */
    public bool $isHome = false;

    public string $slug = '';

    public string $seoTitle = '';

    public string $seoDescription = '';

    public function mount(?Page $page = null): void
    {
        $this->authorize('content');

        if ($page?->exists) {
            $this->pageId = $page->id;
            $this->title = $page->title;
            $this->body = (string) $page->body;
            $this->editor = $page->editor;
            $this->isPublished = $page->is_published;
            $this->isHome = $page->isHome();
            $this->slug = $page->slug;
            $this->seoTitle = (string) $page->seo_title;
            $this->seoDescription = (string) $page->seo_description;
            $this->seoImageMount($page);
        }
    }

    public function save(): void
    {
        $this->authorize('content');

        $this->validate([
            'title' => ['required', 'string', 'max:190'],
            'body' => ['nullable', 'string', 'max:200000'],
            'isPublished' => ['boolean'],
            'isHome' => ['boolean'],
            'slug' => ['nullable', 'string', 'max:190', 'alpha_dash:ascii', Rule::unique('pages', 'slug')->ignore($this->pageId)],
            'seoTitle' => ['nullable', 'string', 'max:70'],
            'seoDescription' => ['nullable', 'string', 'max:320'],
            ...$this->seoImageRules(),
        ]);

        $page = $this->pageId ? Page::findOrFail($this->pageId) : new Page;
        $isNew = ! $page->exists;

        $page->fill([
            'title' => trim($this->title),
            'slug' => $this->slug !== '' ? Str::slug($this->slug) : Page::uniqueSlug($this->title, $page->id),
            // A builder page is edited (and sanitized) in the page builder only.
            'body' => $page->usesBuilder() ? $page->body : Html::clean($this->body),
            'is_published' => $this->isPublished,
            'seo_title' => $this->seoTitle ?: null,
            'seo_description' => $this->seoDescription ?: null,
            ...$this->seoImageAttributes($page->seo_image_path),
        ])->save();

        ActivityLog::record($isNew ? 'page.created' : 'page.updated', $page);

        if ($this->isHome && $this->isPublished && ! $page->isHome()) {
            Page::setHome($page->id);
            ActivityLog::record('storefront.home_page_changed', null, ['page_id' => $page->id]);
        } elseif ((! $this->isHome || ! $this->isPublished) && $page->isHome()) {
            Page::setHome(null);
            ActivityLog::record('storefront.home_page_changed', null, ['page_id' => null]);
        }
        $this->isHome = $page->isHome();

        if ($isNew) {
            session()->flash('toast', 'Page créée');
            $this->redirectRoute('admin.pages.edit', $page, navigate: true);

            return;
        }

        $this->slug = $page->slug;
        $this->dispatch('toast', message: 'Page enregistrée');
    }

    /** Back to the text editor: the builder layout and styles are dropped, the text is kept. */
    public function useRichEditor(): void
    {
        $this->authorize('content');
        $page = Page::findOrFail($this->pageId);

        $page->fill([
            'editor' => 'rich',
            'body' => Html::clean(strip_tags((string) $page->body, '<h1><h2><h3><h4><p><a><ul><ol><li><strong><em><b><i><br><img><blockquote>')),
            'builder' => null,
            'builder_css' => null,
        ])->save();
        ActivityLog::record('page.editor_changed', $page, ['editor' => 'rich']);

        $this->editor = 'rich';
        $this->body = (string) $page->body;
        $this->dispatch('close-modal', 'use-rich');
        $this->dispatch('toast', message: 'Éditeur de texte activé');
    }

    public function delete(): void
    {
        $this->authorize('content');
        $page = Page::findOrFail($this->pageId);

        ActivityLog::record('page.deleted', $page, ['title' => $page->title]);
        $page->delete();

        session()->flash('toast', 'Page supprimée');
        $this->redirectRoute('admin.pages.index', navigate: true);
    }

    protected function authorizeSeoImage(): void
    {
        $this->authorize('content');
    }

    public function render(): View
    {
        return view('livewire.admin.pages.form');
    }
}
