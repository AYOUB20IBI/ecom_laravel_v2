<?php

namespace App\Livewire\Admin\Files;

use App\Models\ActivityLog;
use App\Models\Media;
use App\Support\ImageUploader;
use App\Support\MediaLibrary;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Title('Fichiers')]
class Index extends Component
{
    use WithFileUploads, WithPagination;

    public const PDF_MIME = 'application/pdf';

    #[Url(as: 'q')]
    public string $search = '';

    /** Folder filter (products, collections, blog, theme, logos, files). */
    #[Url(as: 'source')]
    public string $source = '';

    public array $uploads = [];

    public function mount(): void
    {
        $this->authorize('content');
        MediaLibrary::syncIfStale();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingSource(): void
    {
        $this->resetPage();
    }

    /** Re-scan the store's files now. */
    public function refresh(): void
    {
        $this->authorize('content');
        [$added, $removed] = MediaLibrary::sync();
        $this->dispatch('toast', message: $added || $removed ? "Fichiers mis à jour ({$added} ajouté(s), {$removed} retiré(s))" : 'Tous les fichiers sont à jour');
    }

    public function updatedUploads(): void
    {
        $this->authorize('content');
        $this->validate([
            'uploads' => ['array', 'max:20'],
            'uploads.*' => ['file', 'mimes:jpg,jpeg,png,webp,gif,pdf', 'max:10240'],
        ]);

        foreach ($this->uploads as $file) {
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());

            if ($mime === self::PDF_MIME) {
                $path = 'files/'.Str::uuid().'.pdf';
                Storage::disk('public')->putFileAs('files', $file, basename($path));
                $data = ['path' => $path, 'mime' => $mime, 'size' => $file->getSize(), 'width' => null, 'height' => null];
            } elseif (in_array($mime, ImageUploader::ALLOWED_MIMES, true)) {
                $data = ImageUploader::store($file, 'files');
            } else {
                throw ValidationException::withMessages(['uploads' => 'Format de fichier non autorisé.']);
            }

            Media::create($data + [
                'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
                'user_id' => auth()->id(),
            ]);
        }

        $this->uploads = [];
        $this->dispatch('toast', message: 'Fichiers ajoutés');
    }

    public function updateAlt(int $id, string $alt): void
    {
        $this->authorize('content');
        validator(['alt' => $alt], ['alt' => ['nullable', 'string', 'max:255']])->validate();

        Media::findOrFail($id)->update(['alt' => trim($alt) ?: null]);
        $this->dispatch('toast', message: 'Texte alternatif enregistré');
    }

    public function delete(int $id): void
    {
        $this->authorize('content');
        $media = Media::findOrFail($id);

        $usedBy = MediaLibrary::usage([$media->path])[$media->path] ?? [];
        if ($usedBy !== []) {
            $this->dispatch('toast', message: 'Fichier utilisé par : '.$usedBy[0]['type'].' « '.$usedBy[0]['name'].' ». Retirez-le d’abord.', tone: 'critical');

            return;
        }

        Storage::disk('public')->delete($media->path);
        ActivityLog::record('media.deleted', $media, ['name' => $media->original_name]);
        $media->delete();

        $this->dispatch('toast', message: 'Fichier supprimé');
    }

    public function render(): View
    {
        $term = '%'.str_replace(['%', '_'], ['\%', '\_'], Str::limit(trim($this->search), 100, '')).'%';

        $source = array_key_exists($this->source, MediaLibrary::SOURCES) ? $this->source : '';

        $files = Media::query()
            ->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($q) => $q->where('original_name', 'like', $term)->orWhere('alt', 'like', $term)))
            ->when($source !== '', fn ($q) => $q->where('path', 'like', $source.'/%'))
            ->latest('created_at')->latest('id')
            ->paginate(48);

        return view('livewire.admin.files.index', [
            'files' => $files,
            'usage' => MediaLibrary::usage($files->pluck('path')->all()),
            'sources' => ['' => 'Toutes les sources'] + MediaLibrary::SOURCES,
            'total' => $files->total(),
        ]);
    }
}
