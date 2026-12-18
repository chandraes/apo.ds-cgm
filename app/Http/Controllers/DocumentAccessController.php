<?php

namespace App\Http\Controllers;

use App\Services\PrivateDocument;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DocumentAccessController extends Controller
{
    public function __invoke(string $path): BinaryFileResponse
    {
        abort_unless(request()->has('expires') && request()->integer('expires') > now()->timestamp, 403);
        $file = PrivateDocument::path($path);
        abort_unless(is_file($file), 404);

        return response()->file($file, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ])->setPrivate()->setMaxAge(0)->setCache(['no_store' => true]);
    }
}
