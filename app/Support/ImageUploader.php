<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;

/**
 * Stores an uploaded image as WebP under a random UUID name (CLAUDE.md, règle 7).
 * The real MIME type is checked with finfo, not trusted from the browser.
 */
class ImageUploader
{
    public const ALLOWED_MIMES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    /** Laravel rule list to use in `validate()`. */
    public static function rules(int $maxKb = 5120): array
    {
        return ['image', 'mimes:jpg,jpeg,png,webp,gif', 'mimetypes:'.implode(',', self::ALLOWED_MIMES), "max:{$maxKb}"];
    }

    /** @return array{path: string, width: int, height: int, size: int, mime: string} */
    public static function store(UploadedFile $file, string $directory, int $maxWidth = 2048): array
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());

        if (! in_array($mime, self::ALLOWED_MIMES, true)) {
            throw ValidationException::withMessages(['file' => 'Format de fichier non autorisé.']);
        }

        $image = ImageManager::usingDriver(Driver::class)
            ->decodePath($file->getRealPath())
            ->scaleDown(width: $maxWidth);

        $encoded = $image->encode(new WebpEncoder(quality: 82))->toString();
        $path = trim($directory, '/').'/'.Str::uuid().'.webp';

        Storage::disk('public')->put($path, $encoded);

        MediaLibrary::touch();

        return [
            'path' => $path,
            'width' => $image->width(),
            'height' => $image->height(),
            'size' => strlen($encoded),
            'mime' => 'image/webp',
        ];
    }
}
