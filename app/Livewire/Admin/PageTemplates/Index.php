<?php

namespace App\Livewire\Admin\PageTemplates;

use App\Models\ActivityLog;
use App\Models\PageTemplate;
use App\Support\BuilderLoop;
use App\Support\LayoutTemplate;
use App\Support\PageBuilder;
use App\Support\PageImporter;
use App\Support\ThemeParts;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/** Boutique en ligne › Modèles: bibliothèque des modèles du constructeur (b7al Elementor). */
#[Title('Modèles')]
class Index extends Component
{
    use WithFileUploads, WithPagination;

    public const TABS = ['all' => 'Tous', 'page' => 'Pages', 'section' => 'Sections', 'header' => 'En-têtes', 'footer' => 'Pieds de page', 'card' => 'Cartes', 'product' => 'Fiches produit', 'collection' => 'Pages collection'];

    #[Url]
    public string $tab = 'all';

    /** @var TemporaryUploadedFile|null */
    public $importFile = null;

    #[Locked]
    public ?int $renameId = null;

    public string $renameName = '';

    public function mount(): void
    {
        $this->authorize('content');
    }

    public function updatingTab(): void
    {
        $this->resetPage();
    }

    public function import(): void
    {
        $this->authorize('content');
        $this->validate(['importFile' => PageImporter::rules()]);

        $data = PageImporter::read($this->importFile);
        if (! auth()->user()->is_owner) {
            $data['custom_js'] = ''; // custom JavaScript: owner only
        }
        PageImporter::createTemplate(array_merge($data, ['custom_css' => $data['custom_css'] ?: null, 'custom_js' => $data['custom_js'] ?: null]));

        $this->reset('importFile');
        $this->dispatch('close-modal', 'import-template');
        $this->dispatch('toast', message: 'Modèle importé');
    }

    /** New header / footer from the starter layout, opened in the builder. */
    public function createPart(string $kind, string $starter = ''): void
    {
        $this->authorize('content');
        abort_unless(in_array($kind, PageTemplate::THEME_PARTS, true), 404);
        // Variants of a starter: "header_mega" (top bar + méga menu).
        $starterKey = $starter !== '' && array_key_exists($kind.'_'.$starter, PageTemplate::STARTERS) ? $kind.'_'.$starter : $kind;

        $template = PageTemplate::create([
            'name' => PageTemplate::KINDS[$kind].' '.(PageTemplate::where('kind', $kind)->count() + 1),
            'kind' => $kind,
            'project' => [], // loaded from html + css the first time it is opened
            'html' => PageBuilder::cleanHtml(PageTemplate::STARTERS[$starterKey]['html']),
            'css' => PageTemplate::STARTERS[$starterKey]['css'],
            'user_id' => auth()->id(),
        ]);
        ActivityLog::record('page_template.created', $template);

        $this->redirectRoute('admin.page-templates.builder', $template);
    }

    /** New card template (Grille / Carrousel de boucle) for products, collections, articles or pages. */
    public function createCard(string $source): void
    {
        $this->authorize('content');
        abort_unless(array_key_exists($source, PageTemplate::CARD_SOURCES), 404);

        $template = PageTemplate::create([
            'name' => 'Carte '.mb_strtolower(PageTemplate::CARD_SOURCES[$source]).' '.(PageTemplate::where('kind', 'card')->count() + 1),
            'kind' => 'card',
            'source' => $source,
            'project' => [],
            'html' => PageBuilder::cleanHtml(BuilderLoop::STARTERS[$source]['html']),
            'css' => BuilderLoop::STARTERS[$source]['css'],
            'user_id' => auth()->id(),
        ]);
        ActivityLog::record('page_template.created', $template);

        $this->redirectRoute('admin.page-templates.builder', $template);
    }

    /** New « Fiche produit » / « Page collection » layout (dynamic blocks), opened in the builder. */
    public function createLayout(string $kind): void
    {
        $this->authorize('content');
        abort_unless(in_array($kind, PageTemplate::LAYOUTS, true), 404);

        $template = PageTemplate::create([
            'name' => PageTemplate::KINDS[$kind].' '.(PageTemplate::where('kind', $kind)->count() + 1),
            'kind' => $kind,
            'project' => [],
            'html' => PageBuilder::cleanHtml(LayoutTemplate::STARTERS[$kind]['html']),
            'css' => LayoutTemplate::STARTERS[$kind]['css'],
            'user_id' => auth()->id(),
        ]);
        ActivityLog::record('page_template.created', $template);

        $this->redirectRoute('admin.page-templates.builder', $template);
    }

    /** The active header / footer replaces the default one on the storefront. */
    public function toggleActive(int $id): void
    {
        $this->authorize('content');
        $template = PageTemplate::findOrFail($id);
        abort_unless($template->isThemePart(), 404);

        if ($template->is_active) {
            $template->update(['is_active' => false]);
        } else {
            ThemeParts::activate($template);
        }
        ActivityLog::record($template->is_active ? 'page_template.activated' : 'page_template.deactivated', $template);

        $this->dispatch('toast', message: $template->is_active
            ? (PageTemplate::KINDS[$template->kind].' activé sur la boutique')
            : 'Désactivé — la boutique utilise l\'élément par défaut');
    }

    /** New hidden page built from the template, opened in the page builder. */
    public function createPage(int $id): void
    {
        $this->authorize('content');
        $template = PageTemplate::findOrFail($id);

        abort_if($template->isThemePart() || $template->isCard(), 404);
        $page = PageImporter::createPage($template->name, (array) $template->project, $template->html, $template->css, [
            'custom_css' => $template->custom_css, 'custom_js' => $template->custom_js,
        ]);

        $this->redirectRoute('admin.pages.builder', $page);
    }

    public function editName(int $id): void
    {
        $this->authorize('content');
        $template = PageTemplate::findOrFail($id);

        $this->renameId = $template->id;
        $this->renameName = $template->name;
        $this->resetValidation();
        $this->dispatch('open-modal', 'rename-template');
    }

    public function rename(): void
    {
        $this->authorize('content');
        $this->validate(['renameName' => ['required', 'string', 'max:120']]);

        $template = PageTemplate::findOrFail($this->renameId);
        $template->update(['name' => trim(strip_tags($this->renameName)) ?: $template->name]);
        ActivityLog::record('page_template.updated', $template);

        $this->dispatch('close-modal', 'rename-template');
        $this->dispatch('toast', message: 'Modèle renommé');
    }

    public function delete(int $id): void
    {
        $this->authorize('content');
        $template = PageTemplate::findOrFail($id);

        ActivityLog::record('page_template.deleted', $template, ['name' => $template->name]);
        $template->delete();

        $this->dispatch('toast', message: 'Modèle supprimé');
    }

    public function render(): View
    {
        $this->validate(['tab' => [Rule::in(array_keys(self::TABS))]]);

        return view('livewire.admin.page-templates.index', [
            'templates' => PageTemplate::query()
                ->with('user:id,name')
                ->when($this->tab !== 'all', fn ($q) => $q->where('kind', $this->tab))
                ->latest('id')
                ->paginate(30, ['id', 'name', 'kind', 'source', 'is_active', 'user_id', 'created_at', 'updated_at']),
            'currentTab' => $this->tab,
        ]);
    }
}
