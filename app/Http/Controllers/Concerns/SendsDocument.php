<?php

namespace App\Http\Controllers\Concerns;

use App\Services\PrivateDocument;
use App\Services\StarSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

trait SendsDocument
{
    private function sendDocument(Request $request, string $caption, string $path): RedirectResponse
    {
        $data = $request->validate(['tujuan' => 'required|string']);
        if (! is_file(PrivateDocument::path($path))) {
            return back()->with('error', 'Berkas dokumen tidak ditemukan.');
        }

        $destination = str_replace('-', '', $data['tujuan']);
        $sender = new StarSender($destination, $caption, PrivateDocument::url($path));

        return $sender->sendWaLama()
            ? back()->with('success', 'Dokumen berhasil dikirim')
            : back()->with('error', 'Pengiriman dokumen belum terkonfirmasi.');
    }
}
