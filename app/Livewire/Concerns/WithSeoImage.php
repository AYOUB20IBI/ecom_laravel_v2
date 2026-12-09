<?php

namespace App\Livewire\Concerns;

use App\Models\Media;
use App\Support\ImageUploader;
use App\Support\Seo\SeoImage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * « Image de partage » of the SEO card: automatic (taken from the item), uploaded, or picked in
 * Fichiers. The component uses WithFileUploads and calls seoImageMount() / seoImageAttributes().
 */
trait WithSeoImage
{
    /** Chosen image (public disk path); null = automatic. Changed only by the methods below. */
    #[Locked]
    public ?string $seoImagePath = null;

    /** @var TemporaryUploadedFile|null */
    public $seoImageUpload = null;

    public string $seoImageAlt = '';

    public string $seoMediaSearch = '';

    /** The Fichiers picker was opened (its images are loaded only then). */
    public bool $seoMediaOpen = false;

    protected function seoImageMount(?Model $model): void
    {
        $this->seoImagePath = $model?->seo_image_path;
        $this->seoImageAlt = (string) $model?->seo_image_alt;
    }

    /** @return array<string, mixed> */
    protected function seoImageRules(): array
    {
        return [
            'seoImageUpload' => ['nullable', ...ImageUploader::rules(5120)],
            'seoImageAlt' => ['nullable', 'string', 'max:190'],
        ];
    }

    public function updatedSeoImageUpload(): void
    {
        $this->validateOnly('seoImageUpload', $this->seoImageRules());
    }

    /** Picks an image of Fichiers (images only). */
    public function pickSeoImage(int $mediaId): void
    {
        $this->authorizeSeoImage();
        $media = Media::query()->whereKey($mediaId)->where('mime', 'like', 'image/%')->where('mime', '!=', 'image/svg+xml')->firstOrFail();
        $this->seoImagePath = $media->path;
        $this->seoImageUpload = null;
        if ($this->seoImageAlt === '' && $media->alt) {
            $this->seoImageAlt = (string) $media->alt;
        }
        $this->dispatch('close-modal', name: 'seo-media');
    }

    /** Back to the automatic image. */
    public function useAutomaticSeoImage(): void
    {
        $this->authorizeSeoImage();
        $this->seoImagePath = null;
        $this->seoImageUpload = null;
    }

    /** Fichiers images for the picker. */
    #[Computed]
    public function seoMedia()
    {
        $term = trim($this->seoMediaSearch);

        return Media::query()->where('mime', 'like', 'image/%')->where('mime', '!=', 'image/svg+xml')
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q->where('original_name', 'like', '%'.addcslashes(mb_substr($term, 0, 100), '%_\\').'%')
                ->orWhere('alt', 'like', '%'.addcslashes(mb_substr($term, 0, 100), '%_\\').'%')))
            ->latest('id')->limit(48)->get(['id', 'path', 'original_name', 'alt']);
    }

    /** Preview of the uploaded, chosen or automatic image. @return array{url: string, alt: string, auto: bool, pending?: bool}|null */
    public function seoImagePreview(?Model $model): ?array
    {
        if ($this->seoImageUpload instanceof TemporaryUploadedFile && ! $this->getErrorBag()->has('seoImageUpload')) {
            try {
                return ['url' => $this->seoImageUpload->temporaryUrl(), 'alt' => $this->seoImageAlt, 'auto' => false, 'pending' => true];
            } catch (\Throwable) {
                // not previewable: shown after saving
            }
        }
        if ($this->seoImagePath) {
            return ['url' => Storage::disk('public')->url($this->seoImagePath), 'alt' => $this->seoImageAlt, 'auto' => false];
        }
        $auto = $model ? SeoImage::automatic($model) : null;

        return $auto ? [...$auto, 'auto' => true] : null;
    }

    /**
     * Stores an uploaded image and returns the columns to save. The previous uploaded SEO image
     * (folder « seo ») is deleted when replaced; images picked in Fichiers are never deleted.
     *
     * @return array{seo_image_path: ?string, seo_image_alt: ?string}
     */
    protected function seoImageAttributes(?string $previous): array
    {
        if ($this->seoImageUpload instanceof TemporaryUploadedFile) {
            $this->seoImagePath = ImageUploader::store($this->seoImageUpload, SeoImage::DIRECTORY, 1200)['path'];
            $this->seoImageUpload = null;
        }
        if ($previous !== $this->seoImagePath && SeoImage::isOwnUpload($previous)) {
            Storage::disk('public')->delete($previous);
        }

        return ['seo_image_path' => $this->seoImagePath, 'seo_image_alt' => trim($this->seoImageAlt) ?: null];
    }

    /** Each form checks its own permission. */
    abstract protected function authorizeSeoImage(): void;
}
