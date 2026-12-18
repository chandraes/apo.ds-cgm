<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class StagePrivateDocumentsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_preview_copy_replay_and_conflicts(): void
    {
        $base = realpath(sys_get_temp_dir()).'/sawit-'.bin2hex(random_bytes(10));
        $public = public_path();
        $storage = storage_path();
        $path = 'files/dokumen/sph/123.pdf';
        $src = "$base/public/$path";
        $dest = "$base/private/app/$path";
        mkdir(dirname($src), 0700, true);
        mkdir(dirname($dest), 0700, true);
        try {
            $this->app->usePublicPath("$base/public");
            $this->app->useStoragePath("$base/private");
            config(['filesystems.disks.local.root' => storage_path('app')]);
            Storage::forgetDisk('local');
            DB::table('dokumen_data')->insert(['file' => $path, 'nama' => 'Uji', 'jenis_dokumen' => 3]);
            $cmd = 'sawit:stage-documents';
            $reject = function (string $expected, array $args = []) use ($cmd) {
                try {
                    Artisan::call($cmd, $args);
                    $this->fail('Penolakan diharapkan');
                } catch (RuntimeException $e) {
                    $this->assertStringContainsString($expected, $e->getMessage());
                }
            };
            $reject('Sumber PDF');
            file_put_contents($src, '%PDF-1.4 example');
            $this->assertSame(0, Artisan::call($cmd));
            $args = ['--copy' => substr(trim(Artisan::output()), -64)];
            $this->assertFileDoesNotExist($dest);
            file_put_contents($src, '%PDF-1.4 changed');
            $reject('Manifest berubah', $args);
            file_put_contents($src, '%PDF-1.4 example');
            symlink($src, $dest);
            $reject('Konflik', $args);
            unlink($dest);
            file_put_contents($dest, 'different');
            $reject('Konflik', $args);
            $this->assertSame('different', file_get_contents($dest));
            unlink($dest);
            $this->assertSame(0, Artisan::call($cmd, $args));
            $this->assertSame(0, Artisan::call($cmd, $args));
            $this->assertFileEquals($src, $dest);
        } finally {
            $this->app->usePublicPath($public);
            $this->app->useStoragePath($storage);
            File::deleteDirectory($base);
        }
    }
}
