<?php

namespace Tests\Feature;

use App\Models\Dokumen\DokumenData;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentCategoryTest extends TestCase
{
    use DatabaseTransactions;

    public function test_only_matching_category_can_send_or_delete_a_document(): void
    {
        Storage::fake('local');
        Http::fake();
        config(['services.starsender.key' => 'test-key']);
        $this->actingAs(new User(['role' => 'admin', 'name' => 'Admin']));
        $routes = ['dokumen.kontrak-tambang', 'dokumen.kontrak-vendor', 'dokumen.sph', 'company-profile'];
        foreach (['kontrak-tambang', 'kontrak-vendor', 'sph', 'company-profile'] as $i => $folder) {
            $path = "files/dokumen/$folder/legacy.pdf";
            Storage::disk('local')->put($path, '%PDF-test');
            $doc = DokumenData::create(['jenis_dokumen' => $i + 1, 'file' => $path, 'nama' => 'Uji']);
            foreach ($routes as $j => $route) {
                if ($i === $j) {
                    continue;
                }
                $this->post(route($route.'.kirim-wa', $doc->id), ['tujuan' => '000'])->assertNotFound();
                $this->delete(route($route.'.destroy', $doc->id))->assertNotFound();
            }
            Http::assertNothingSent();
            $this->assertModelExists($doc);
            Storage::disk('local')->assertExists($path);
            $this->delete(route($routes[$i].'.destroy', $doc->id))->assertRedirect();
            $this->assertModelMissing($doc);
            Storage::disk('local')->assertMissing($path);
        }
    }
}
