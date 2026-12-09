<?php

namespace App\Support\Spreadsheet;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/** Uploaded import file: CSV or Excel (.xlsx), checked on its real content (CLAUDE.md, règle 7). */
class ImportFile
{
    public const MAX_KB = 10240;

    public const ACCEPT = '.csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /** @return list<mixed> */
    public static function rules(): array
    {
        return ['required', 'file', 'max:'.self::MAX_KB, function (string $attribute, mixed $file, Closure $fail) {
            if (! $file instanceof UploadedFile || ! self::valid($file)) {
                $fail('Choisissez un fichier CSV ou Excel (.xlsx).');
            }
        }];
    }

    public static function valid(UploadedFile $file): bool
    {
        $extension = Str::lower($file->getClientOriginalExtension());
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());

        if ($extension === 'xlsx') {
            return SheetReader::isXlsx($file->getRealPath())
                && in_array($mime, ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'], true);
        }

        return in_array($extension, ['csv', 'txt'], true)
            && ! SheetReader::isXlsx($file->getRealPath())
            && in_array($mime, ['text/csv', 'text/plain', 'application/csv', 'text/x-csv', 'application/vnd.ms-excel'], true);
    }

    /** Store in storage/app/private/imports with a random name; returns the path. */
    public static function store(UploadedFile $file): string
    {
        $extension = SheetReader::isXlsx($file->getRealPath()) ? 'xlsx' : 'csv';

        return $file->storeAs('imports', Str::uuid().'.'.$extension, 'local');
    }
}
