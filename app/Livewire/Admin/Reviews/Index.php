<?php

namespace App\Livewire\Admin\Reviews;

use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\Setting;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Avis clients')]
class Index extends Component
{
    use WithPagination;

    public const TABS = ['pending' => 'En attente', 'published' => 'Publiés', 'hidden' => 'Masqués', 'all' => 'Tous'];

    public const RATINGS = ['' => 'Toutes les notes', '5' => '5 étoiles', '4' => '4 étoiles', '3' => '3 étoiles', '2' => '2 étoiles', '1' => '1 étoile'];

    #[Url]
    public string $tab = 'pending';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $rating = '';

    /** @var list<string> */
    public array $selected = [];

    public bool $autoPublish = false;

    // Reply modal
    #[Locked]
    public ?int $replyingId = null;

    public string $reply = '';

    // Add review modal
    #[Locked]
    public ?int $newProductId = null;

    public string $newProductSearch = '';

    public string $newAuthor = '';

    public string $newEmail = '';

    public int $newRating = 5;

    public string $newTitle = '';

    public string $newBody = '';

    public bool $newPublished = true;

    public function mount(): void
    {
        $this->authorize('products');
        $this->autoPublish = (bool) Setting::get('reviews.auto_publish', false);
    }

    public function updating(string $name): void
    {
        if (in_array($name, ['tab', 'search', 'rating'], true)) {
            $this->resetPage();
            $this->selected = [];
        }
    }

    public function updatedAutoPublish(): void
    {
        $this->authorize('products');
        Setting::put('reviews', array_replace(Setting::group('reviews'), ['auto_publish' => $this->autoPublish]));
        ActivityLog::record('settings.reviews_updated', null, ['auto_publish' => $this->autoPublish]);
        $this->dispatch('toast', message: $this->autoPublish ? 'Les nouveaux avis seront publiés automatiquement' : 'Les nouveaux avis attendront votre validation');
    }

    // ── Modération ──────────────────────────────────────────────

    public function setStatus(int $id, string $status): void
    {
        $this->authorize('products');
        abort_unless(array_key_exists($status, ProductReview::STATUSES), 422);

        $review = ProductReview::query()->findOrFail($id);
        $review->update(['status' => $status]);
        ActivityLog::record('review.'.$status, $review);

        $this->dispatch('toast', message: $status === 'published' ? 'Avis publié' : ($status === 'hidden' ? 'Avis masqué' : 'Avis remis en attente'));
    }

    public function bulkStatus(string $status): void
    {
        $this->authorize('products');
        abort_unless(in_array($status, ['published', 'hidden'], true), 422);

        $ids = $this->selectedIds();
        $count = ProductReview::query()->whereIn('id', $ids)->update(['status' => $status, 'updated_at' => now()]);
        ActivityLog::record('review.bulk_'.$status, null, ['ids' => $ids]);
        $this->selected = [];

        $this->dispatch('toast', message: $count.' avis '.($status === 'published' ? 'publié(s)' : 'masqué(s)'));
    }

    public function bulkDelete(): void
    {
        $this->authorize('products');
        $ids = $this->selectedIds();
        ProductReview::query()->whereIn('id', $ids)->delete();
        ActivityLog::record('review.bulk_deleted', null, ['ids' => $ids]);
        $this->selected = [];

        $this->dispatch('toast', message: count($ids).' avis supprimé(s)');
    }

    public function delete(int $id): void
    {
        $this->authorize('products');
        $review = ProductReview::query()->findOrFail($id);
        ActivityLog::record('review.deleted', $review, $review->only(['product_id', 'author_name', 'rating', 'body']));
        $review->delete();

        $this->dispatch('toast', message: 'Avis supprimé');
    }

    /** @return list<int> */
    private function selectedIds(): array
    {
        $this->validate(['selected' => ['array', 'max:100'], 'selected.*' => ['integer']]);

        return array_values(array_unique(array_map('intval', $this->selected)));
    }

    // ── Réponse ─────────────────────────────────────────────────

    public function editReply(int $id): void
    {
        $this->authorize('products');
        $review = ProductReview::query()->findOrFail($id);
        $this->replyingId = $review->id;
        $this->reply = (string) $review->reply;
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'review-reply');
    }

    public function saveReply(): void
    {
        $this->authorize('products');
        $this->validate(['reply' => ['nullable', 'string', 'max:2000']]);

        $review = ProductReview::query()->findOrFail($this->replyingId);
        $text = trim(strip_tags($this->reply));
        $review->update(['reply' => $text ?: null, 'replied_at' => $text ? now() : null]);
        ActivityLog::record('review.replied', $review);

        $this->dispatch('close-modal', name: 'review-reply');
        $this->dispatch('toast', message: $text ? 'Réponse enregistrée' : 'Réponse supprimée');
    }

    // ── Ajout manuel ────────────────────────────────────────────

    public function chooseProduct(int $id): void
    {
        $this->authorize('products');
        $this->newProductId = Product::query()->findOrFail($id)->id;
        $this->newProductSearch = '';
    }

    public function clearProduct(): void
    {
        $this->newProductId = null;
    }

    public function createReview(): void
    {
        $this->authorize('products');
        $data = $this->validate([
            'newProductId' => ['required', 'integer', 'exists:products,id'],
            'newAuthor' => ['required', 'string', 'max:80'],
            'newEmail' => ['nullable', 'email:rfc', 'max:190'],
            'newRating' => ['required', 'integer', 'between:1,5'],
            'newTitle' => ['nullable', 'string', 'max:120'],
            'newBody' => ['required', 'string', 'max:5000'],
            'newPublished' => ['boolean'],
        ], [], ['newProductId' => 'produit', 'newAuthor' => 'nom', 'newBody' => 'avis', 'newRating' => 'note']);

        $review = ProductReview::create([
            'product_id' => $data['newProductId'],
            'author_name' => trim(strip_tags($data['newAuthor'])),
            'author_email' => $data['newEmail'] ? Str::lower(trim($data['newEmail'])) : null,
            'rating' => $data['newRating'],
            'title' => trim(strip_tags((string) $data['newTitle'])) ?: null,
            'body' => trim(strip_tags($data['newBody'])),
            'status' => $data['newPublished'] ? 'published' : 'pending',
        ]);
        ActivityLog::record('review.created', $review);

        $this->reset('newProductId', 'newProductSearch', 'newAuthor', 'newEmail', 'newTitle', 'newBody');
        $this->newRating = 5;
        $this->dispatch('close-modal', name: 'review-new');
        $this->dispatch('toast', message: 'Avis ajouté');
    }

    public function render(): View
    {
        $this->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'rating' => ['nullable', Rule::in(array_keys(self::RATINGS))],
        ]);
        $tab = array_key_exists($this->tab, self::TABS) ? $this->tab : 'pending';
        $term = trim($this->search);

        $reviews = ProductReview::query()
            ->with('product:id,title,deleted_at')
            ->when($tab !== 'all', fn (Builder $q) => $q->where('status', $tab))
            ->when($this->rating !== '', fn (Builder $q) => $q->where('rating', (int) $this->rating))
            ->when($term !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('author_name', 'like', '%'.$term.'%')
                ->orWhere('title', 'like', '%'.$term.'%')
                ->orWhere('body', 'like', '%'.$term.'%')
                ->orWhereHas('product', fn ($p) => $p->where('title', 'like', '%'.$term.'%'))))
            ->latest()
            ->paginate(25);

        $stats = ProductReview::query()
            ->selectRaw("COUNT(*) as total, SUM(status = 'pending') as pending, AVG(CASE WHEN status = 'published' THEN rating END) as average")
            ->first();

        $productTerm = trim(Str::limit($this->newProductSearch, 100, ''));

        return view('livewire.admin.reviews.index', [
            'reviews' => $reviews,
            'currentTab' => $tab,
            'stats' => $stats,
            'newProduct' => $this->newProductId ? Product::query()->find($this->newProductId, ['id', 'title']) : null,
            'productResults' => $productTerm === '' ? collect() : Product::query()->where('title', 'like', '%'.$productTerm.'%')->limit(8)->get(['id', 'title']),
        ]);
    }
}
