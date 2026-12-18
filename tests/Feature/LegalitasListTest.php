<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LegalitasListTest extends TestCase
{
    use DatabaseTransactions;

    public function test_list_is_paged_filtered_and_stable_after_an_insert(): void
    {
        $this->actingAs(new User(['role' => 'admin', 'name' => 'Uji']));
        $category = DB::table('legalitas_kategoris')->insertGetId(['nama' => 'Dokumen izin']);
        $insert = fn ($n) => DB::table('legalitas_dokumens')->insertGetId(['legalitas_kategori_id' => $category, 'nama' => "Berkas $n", 'file' => "files/legalitas/$n.pdf"]);
        foreach (range(1, 21) as $n) {
            $through = $insert($n);
        }
        $url = route('legalitas');
        $this->get($url)->assertOk()->assertSee('Berkas 21')->assertDontSee('Berkas 1</strong>', false)->assertDontSee('rowspan=');
        $insert(22);
        $this->getJson(route('legalitas', ['page' => 2, 'through' => $through, 'category' => $category]))->assertOk()->assertJsonPath('more', false)->assertSee('Berkas 1')->assertDontSee('Berkas 2');
        $this->getJson(route('legalitas', ['q' => 'Berkas 22']))->assertOk()->assertSee('Berkas 22')->assertDontSee('Berkas 21');
        $this->getJson(route('legalitas', ['page' => 0]))->assertUnprocessable();
        $update = route('legalitas.update', $through);
        $fields = ['nama' => 'Perpanjangan', 'legalitas_kategori_id' => $category, 'apa_expired' => 'on'];
        $this->patch($update, $fields + ['tanggal_expired' => '31-02-2027'])->assertSessionHasErrors('tanggal_expired');
        $this->patch($update, $fields + ['tanggal_expired' => '28-02-2027'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('legalitas_dokumens', ['id' => $through, 'tanggal_expired' => '2027-02-28']);
    }
}
