<?php

namespace App\Livewire\Admin\Blog;

use App\Jobs\ExportBlogPosts;
use App\Jobs\ImportBlogPosts;
use App\Models\ActivityLog;
use App\Models\BlogPost;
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

#[Title('Articles de blog')]
class Index extends Component
{
    use WithFileUploads, WithPagination;

    public const TABS = ['all' => 'Tous', 'published' => 'Publiés', 'draft' => 'Brouillons'];

    #[Url]
    public string $tab = 'all';

    #[Url(as: 'q')]
    public string $search = '';

    /** @var TemporaryUploadedFile|null */
    public $importFile = null;

    public function mount(): void
    {
        $this->authorize('content');
    }

    /** CSV / Excel import (queue): posts matched by handle, with their SEO fields. */
    public function import(): void
    {
        $this->authorize('content');
        $this->validate(['importFile' => ImportFile::rules()]);

        $path = ImportFile::store($this->importFile);
        ImportBlogPosts::start(auth()->id(), $path);
        ActivityLog::record('blog_post.import_started', null, ['file' => $path]);

        $this->reset('importFile');
        $this->dispatch('close-modal', name: 'import');
        $this->dispatch('toast', message: 'Import lancé : suivez la progression en haut de la page');
    }

    public function export(string $format = 'xlsx'): void
    {
        $this->authorize('content');
        ExportBlogPosts::start(auth()->id(), [], $format);
        ActivityLog::record('blog_post.export_started', null, ['format' => $format]);
        $this->dispatch('toast', message: 'Export lancé : suivez la progression en haut de la page');
    }

    /** Refresh the list when an import finishes (event sent by the progress panel). */
    #[On('background-task-finished')]
    public function refreshAfterTask(): void {}

    public function updating(string $name): void
    {
        if (in_array($name, ['tab', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $term = '%'.str_replace(['%', '_'], ['\%', '\_'], Str::limit(trim($this->search), 100, '')).'%';

        return view('livewire.admin.blog.index', [
            'posts' => BlogPost::query()
                ->with('author:id,name')
                ->when(in_array($this->tab, ['published', 'draft'], true), fn ($q) => $q->where('status', $this->tab))
                ->when(trim($this->search) !== '', fn ($q) => $q->where('title', 'like', $term))
                ->latest('updated_at')
                ->paginate(50, ['id', 'title', 'slug', 'status', 'published_at', 'image_path', 'author_id', 'updated_at']),
            'hasAny' => BlogPost::exists(),
        ]);
    }
}
