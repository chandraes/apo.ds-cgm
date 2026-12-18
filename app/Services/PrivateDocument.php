<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

final class PrivateDocument
{
    public static function store(UploadedFile $file, string $folder): string
    {
        $path = $file->storeAs($folder, bin2hex(random_bytes(20)).'.pdf', 'local');
        abort_if($path === false, 500, 'Dokumen gagal disimpan.');

        return $path;
    }

    public static function url(string $path): string
    {
        return URL::temporarySignedRoute('documents.open', now()->addMinutes(10), ['path' => $path]);
    }

    public static function path(string $path): string
    {
        abort_unless(preg_match('~^files/(legalitas|dokumen/(mutasi-rekening|kontrak-tambang|kontrak-vendor|sph|company-profile))/[a-zA-Z0-9_-]+\.[pP][dD][fF]$~D', $path), 404);

        return Storage::disk('local')->path($path);
    }

    public static function delete(string $path): void
    {
        self::path($path);
        Storage::disk('local')->delete($path);
    }
}
