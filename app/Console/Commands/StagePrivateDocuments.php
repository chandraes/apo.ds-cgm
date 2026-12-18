<?php

namespace App\Console\Commands;

use App\Services\PrivateDocument;
use App\Services\SawitTarget;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class StagePrivateDocuments extends Command
{
    protected $signature = 'sawit:stage-documents {--target=} {--domain=} {--copy= : SHA-256 hasil simulasi}';

    protected $description = 'Periksa dan salin PDF lama tanpa menghapus sumber atau mengubah database';

    public function handle(): int
    {
        $copy = $this->option('copy');
        $source = public_path();
        if (app()->environment('production')) {
            $source = SawitTarget::verify((string) $this->option('domain'), (string) $this->option('target'))['public'];
            if ($copy !== null && ! app()->isDownForMaintenance()) {
                throw new RuntimeException('Salin dokumen hanya selama pemeliharaan.');
            }
        } elseif (! app()->environment(['testing', 'local'])) {
            return self::FAILURE;
        }

        $root = realpath(Storage::disk('local')->path(''));
        if (! $root || realpath($source) !== $source || $root !== storage_path('app')
            || str_starts_with($root.'/', $source.'/') || str_starts_with($root.'/', public_path().'/')) {
            throw new RuntimeException('Akar dokumen tidak sesuai.');
        }
        $files = [];
        foreach ($this->records() as [$path,$folder]) {
            $dest = PrivateDocument::path($path);
            $src = $source.'/'.$path;
            if (dirname($path) !== 'files/'.$folder || isset($files[$path])
                || realpath($src) !== $src || ! is_file($src) || ! is_readable($src)
                || ! str_contains(file_get_contents($src, false, null, 0, 1024), '%PDF-')) {
                throw new RuntimeException('Sumber PDF tidak valid, hilang atau ganda.');
            }
            for ($dir = dirname($dest); $dir !== $root; $dir = dirname($dir)) {
                if ($dir === dirname($dir) || is_link($dir) || (file_exists($dir) && ! is_dir($dir))) {
                    throw new RuntimeException('Direktori privat tidak aman.');
                }
            }
            $hash = hash_file('sha256', $src);
            if (! $hash || is_link($dest) || (file_exists($dest) && (! is_file($dest) || hash_file('sha256', $dest) !== $hash))) {
                throw new RuntimeException('Konflik pada berkas privat.');
            }
            $files[$path] = $hash;
        }
        ksort($files);
        $manifest = hash('sha256', json_encode([DB::getDatabaseName(), config('app.url'), $files], JSON_THROW_ON_ERROR));
        $this->line('PDF '.count($files).' SHA256 '.$manifest);
        if ($copy === null) {
            return self::SUCCESS;
        }
        if (! hash_equals($manifest, $copy)) {
            throw new RuntimeException('Manifest berubah. Ulangi simulasi.');
        }
        foreach ($files as $path => $hash) {
            $dest = PrivateDocument::path($path);
            $src = $source.'/'.$path;
            if (! file_exists($dest)) {
                $dir = dirname($dest);
                if (! is_dir($dir)) {
                    mkdir($dir, 0700, true);
                }
                $temp = tempnam($dir, '.stage-');
                if (! $temp) {
                    throw new RuntimeException('Berkas sementara gagal dibuat.');
                }
                try {
                    if (! copy($src, $temp) || ! chmod($temp, 0600) || hash_file('sha256', $temp) !== $hash || ! link($temp, $dest)) {
                        throw new RuntimeException('Salinan tidak dapat diverifikasi.');
                    }
                } finally {
                    unlink($temp);
                }
            }
            if (hash_file('sha256', $dest) !== $hash || hash_file('sha256', $src) !== $hash) {
                throw new RuntimeException('Verifikasi akhir dokumen gagal.');
            }
        }
        $this->info('Salinan privat terverifikasi. Sumber tetap tersedia dan perlu dikarantina.');

        return self::SUCCESS;
    }

    private function records(): iterable
    {
        foreach (['legalitas_dokumens' => 'legalitas', 'mutasi_rekenings' => 'dokumen/mutasi-rekening'] as $table => $folder) {
            foreach (DB::table($table)->pluck('file') as $path) {
                yield [$path, $folder];
            }
        }
        $folders = [1 => 'kontrak-tambang', 2 => 'kontrak-vendor', 3 => 'sph', 4 => 'company-profile'];
        foreach (DB::table('dokumen_data')->get(['jenis_dokumen', 'file']) as $row) {
            yield [$row->file, 'dokumen/'.($folders[$row->jenis_dokumen] ?? '')];
        }
    }
}
