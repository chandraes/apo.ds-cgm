<?php

namespace Tests\Feature;

use App\Models\Legalitas\LegalitasDokumen;
use App\Models\Legalitas\LegalitasKategori;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    public function test_settings_and_document_upload_require_admin(): void
    {
        $this->get(route('admin.settings.index'))->assertRedirect('/login');
        $this->actingAs(new User(['role' => 'user']));
        $this->get(route('admin.settings.index'))->assertForbidden();
        $this->post(route('admin.settings.update'))->assertForbidden();
        $this->post(route('legalitas.store'))->assertForbidden();

        $this->actingAs(new User(['role' => 'admin']));
        $this->get(route('admin.settings.index'))->assertOk();
    }

    public function test_private_upload_and_expiring_document_delivery(): void
    {
        Storage::fake('local');
        Http::preventStrayRequests();
        Http::fake(['api.starsender.online/api/send' => Http::response(['success' => true])]);
        config(['services.starsender.key' => 'test-key']);
        $this->actingAs(new User(['role' => 'admin']));
        $category = LegalitasKategori::create(['nama' => 'Uji lokal']);
        $this->post(route('legalitas.store'), [
            'nama' => 'Contoh',
            'legalitas_kategori_id' => $category->id,
            'file' => UploadedFile::fake()->create('uji.pdf', 10240, 'application/pdf'),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $doc = LegalitasDokumen::where('legalitas_kategori_id', $category->id)->sole();
        Storage::disk('local')->assertExists($doc->file);
        $this->assertFileDoesNotExist(public_path($doc->file));
        $this->post(route('legalitas.kirim-wa', $doc), ['tujuan' => '000'])
            ->assertSessionHas('success');
        Http::assertSentCount(1);
        $url = Http::recorded()->first()[0]['file'];
        $this->app['auth']->forgetGuards();
        $this->get($url)->assertOk();
        $this->travel(10)->minutes();
        $this->get($url)->assertForbidden();
    }
}
