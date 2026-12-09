<?php

namespace App\Livewire\Admin\Collections;

use App\Jobs\ExportCollections;
use App\Jobs\ImportCollections;
use App\Models\ActivityLog;
use App\Models\Collection;
use App\Support\Spreadsheet\ImportFile;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Title('Collections')]
class Index extends Component
{
    use WithFileUploads, WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    public $importFile = null;

    public function mount(): void
    {
        $this->authorize('products');
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function import(): void
    {
        $this->authorize('products');
        $this->validate(['importFile' => ImportFile::rules()]);

        $path = ImportFile::store($this->importFile);
        ImportCollections::start(auth()->id(), $path);
        ActivityLog::record('collection.import_started', null, ['file' => $path]);

        $this->reset('importFile');
        $this->dispatch('close-modal', name: 'import');
        $this->dispatch('background-task-started');
        $this->dispatch('toast', message: 'Import lancé : suivez la progression en haut de la page');
    }

    public function export(string $format = 'xlsx'): void
    {
        $this->authorize('products');
        ExportCollections::start(auth()->id(), [], $format);

        $this->dispatch('background-task-started');
        $this->dispatch('toast', message: 'Export lancé : suivez la progression en haut de la page');
    }

    /** Refresh the list when an import finishes (event sent by the progress panel). */
    #[On('background-task-finished')]
    public function refreshAfterTask(): void {}

    public function render(): View
    {
        $term = '%'.str_replace(['%', '_'], ['\%', '\_'], Str::limit(trim($this->search), 100, '')).'%';

        return view('livewire.admin.collections.index', [
            'collections' => Collection::query()
                ->withCount('products')
                ->when(trim($this->search) !== '', fn ($q) => $q->where('title', 'like', $term))
                ->orderBy('title')
                ->paginate(50),
            'hasAny' => Collection::exists(),
        ]);
    }
}
