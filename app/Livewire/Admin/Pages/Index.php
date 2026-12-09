<?php

namespace App\Livewire\Admin\Pages;

use App\Jobs\ExportPages;
use App\Jobs\ImportPages;
use App\Models\ActivityLog;
use App\Models\Page;
use App\Support\PageImporter;
use App\Support\Spreadsheet\ImportFile;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Title('Pages')]
class Index extends Component
{
    use WithFileUploads, WithPagination;

    /** @var TemporaryUploadedFile|null */
    public $importFile = null;

    /** @var TemporaryUploadedFile|null CSV / Excel import (titles, contents, SEO) */
    public $sheetFile = null;

    #[Url(as: 'q')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize('content');
    }

    /** Import a page exported from the page builder (JSON) as a hidden page. */
    public function import(): void
    {
        $this->authorize('content');
        $this->validate(['importFile' => PageImporter::rules()]);

        $data = PageImporter::read($this->importFile);
        $page = PageImporter::createPage($data['name'], $data['project'], $data['html'], $data['css'], $data);

        $this->reset('importFile');
        session()->flash('toast', 'Page importée (masquée)');
        $this->redirectRoute('admin.pages.edit', $page, navigate: true);
    }

    /** CSV / Excel import (queue): pages matched by handle, with their SEO fields. */
    public function importSheet(): void
    {
        $this->authorize('content');
        $this->validate(['sheetFile' => ImportFile::rules()]);

        $path = ImportFile::store($this->sheetFile);
        ImportPages::start(auth()->id(), $path);
        ActivityLog::record('page.import_started', null, ['file' => $path]);

        $this->reset('sheetFile');
        $this->dispatch('close-modal', name: 'import-sheet');
        $this->dispatch('toast', message: 'Import lancé : suivez la progression en haut de la page');
    }

    public function export(string $format = 'xlsx'): void
    {
        $this->authorize('content');
        ExportPages::start(auth()->id(), [], $format);
        ActivityLog::record('page.export_started', null, ['format' => $format]);
        $this->dispatch('toast', message: 'Export lancé : suivez la progression en haut de la page');
    }

    /** Refresh the list when an import finishes (event sent by the progress panel). */
    #[On('background-task-finished')]
    public function refreshAfterTask(): void {}

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $term = '%'.str_replace(['%', '_'], ['\%', '\_'], Str::limit(trim($this->search), 100, '')).'%';

        return view('livewire.admin.pages.index', [
            'pages' => Page::query()
                ->when(trim($this->search) !== '', fn ($q) => $q->where('title', 'like', $term))
                ->latest('updated_at')
                ->paginate(50, ['id', 'title', 'slug', 'editor', 'is_published', 'updated_at']),
            'hasAny' => Page::exists(),
            'homeId' => Page::homeId(),
        ]);
    }
}
