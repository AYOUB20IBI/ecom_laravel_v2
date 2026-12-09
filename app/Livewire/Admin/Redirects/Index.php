<?php

namespace App\Livewire\Admin\Redirects;

use App\Models\ActivityLog;
use App\Models\Redirect;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Contenu › Redirections: old links (WooCommerce, renamed products…) → new pages, 301. */
#[Title('Redirections d\'URL')]
class Index extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    /** @var list<string> */
    public array $selected = [];

    #[Locked]
    public ?int $editingId = null;

    public string $from = '';

    public string $to = '';

    public function mount(): void
    {
        $this->authorize('content');
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
        $this->selected = [];
    }

    public function create(): void
    {
        $this->authorize('content');
        $this->reset('editingId', 'from', 'to');
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'redirect');
    }

    public function edit(int $id): void
    {
        $this->authorize('content');
        $redirect = Redirect::findOrFail($id);
        $this->editingId = $redirect->id;
        $this->from = $redirect->from_path;
        $this->to = $redirect->to_path;
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'redirect');
    }

    public function save(): void
    {
        $this->authorize('content');
        $this->validate([
            'from' => ['required', 'string', 'max:255'],
            'to' => ['required', 'string', 'max:500'],
        ], attributes: ['from' => 'ancien lien', 'to' => 'nouveau lien']);

        $from = Redirect::normalizeFrom($this->from);
        $to = Redirect::normalizeTo($this->to);
        if (! $from) {
            $this->addError('from', 'Indiquez un chemin de la boutique, par exemple /ancien-produit.');

            return;
        }
        if (! $to) {
            $this->addError('to', 'Indiquez un chemin (/produits/caftan) ou un lien https://.');

            return;
        }
        if (Redirect::normalizeFrom($to) === $from) {
            $this->addError('to', 'Le nouveau lien doit être différent de l\'ancien.');

            return;
        }
        if (Redirect::where('from_path', $from)->when($this->editingId, fn ($q) => $q->whereKeyNot($this->editingId))->exists()) {
            $this->addError('from', 'Une redirection existe déjà pour ce lien.');

            return;
        }

        $redirect = $this->editingId ? Redirect::findOrFail($this->editingId) : new Redirect;
        $redirect->fill(['from_path' => $from, 'to_path' => $to])->save();
        ActivityLog::record($redirect->wasRecentlyCreated ? 'redirect.created' : 'redirect.updated', $redirect, ['from' => $from, 'to' => $to]);

        $this->dispatch('close-modal', name: 'redirect');
        $this->dispatch('toast', message: 'Redirection enregistrée');
        $this->reset('editingId', 'from', 'to');
    }

    public function deleteSelected(): void
    {
        $this->authorize('content');
        $this->validate(['selected' => ['required', 'array', 'max:100'], 'selected.*' => ['integer']]);
        $ids = array_map('intval', $this->selected);

        Redirect::whereIn('id', $ids)->delete();
        ActivityLog::record('redirect.bulk_deleted', null, ['ids' => $ids]);

        $this->selected = [];
        $this->dispatch('close-modal', name: 'delete-redirects');
        $this->dispatch('toast', message: count($ids).' redirection(s) supprimée(s)');
    }

    public function render(): View
    {
        $term = '%'.str_replace(['%', '_'], ['\%', '\_'], Str::limit(trim($this->search), 100, '')).'%';

        return view('livewire.admin.redirects.index', [
            'redirects' => Redirect::query()
                ->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($q) => $q->where('from_path', 'like', $term)->orWhere('to_path', 'like', $term)))
                ->latest('id')->paginate(50),
            'hasAny' => Redirect::query()->exists(),
        ]);
    }
}
