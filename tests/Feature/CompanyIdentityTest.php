<?php

namespace Tests\Feature;

use App\Models\InvoicePpn;
use App\Models\InvoiceTagihan;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CompanyIdentityTest extends TestCase
{
    use DatabaseTransactions;

    public function test_admin_confirms_legacy_once_and_preserves_the_logo_and_actor(): void
    {
        Storage::fake('public');
        $user = new User(['role' => 'admin', 'name' => 'Uji']);
        $user->id = 77;
        $this->actingAs($user);
        $customer = DB::table('customers')->insertGetId(['nama' => 'Tes', 'singkatan' => 'Tes', 'cp' => 'T', 'no_wa' => '0', 'npwp' => '0', 'alamat' => 'A', 'harga' => 1]);
        $data = ['customer_id' => $customer, 'tanggal' => '2025-01-02', 'total_tagihan' => 1000, 'no_invoice' => 1];
        $old = DB::table('invoice_tagihans')->insertGetId($data);
        $form = ['app_name' => 'Nama A', 'app_perusahaan' => 'Perusahaan A', 'app_singkatan' => 'A', 'app_keuangan' => 'Awal', 'app_alamat' => 'Alamat'];
        $url = route('admin.settings.update');
        $this->post($url, $form + ['app_logo' => UploadedFile::fake()->image('logo.png')])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('document_identities', 0);
        $ppn = InvoicePpn::create(['no_invoice' => 1, 'customer_id' => $customer, 'tanggal' => today(), 'total_ppn' => 100]);
        $this->assertDatabaseHas('document_identities', ['document_type' => 'invoice_ppns', 'document_id' => $ppn->id, 'source' => 'issued']);
        $new = InvoiceTagihan::create(['no_invoice' => 2] + $data);
        $this->post($url, $form + ['confirm_legacy' => '1'])->assertSessionHasNoErrors();
        $this->post($url, ['app_name' => 'Nama B', 'delete_app_logo' => 'on'] + $form)->assertSessionHasNoErrors();
        $this->post($url, $form + ['confirm_legacy' => '1'])->assertSessionHasErrors();
        $this->assertDatabaseHas('document_identities', ['document_type' => 'invoice_tagihans', 'document_id' => $old, 'source' => 'migration']);
        $this->assertDatabaseHas('document_identities', ['document_type' => 'invoice_tagihans', 'document_id' => $new->id, 'source' => 'issued']);
        $snapshot = DB::table('document_identities')->where('document_type', 'invoice_tagihans')->where('document_id', $new->id)->value('identity');
        $identity = json_decode($snapshot, true);
        $this->assertSame('Nama A', $identity['app_name']);
        Storage::disk('public')->assertExists($identity['app_logo']);
        $this->assertDatabaseHas('identity_changes', ['actor_id' => 77]);
        $this->assertDatabaseHas('settings', ['key' => 'app_name', 'value' => 'Nama B']);
        $this->assertDatabaseHas('invoice_tagihans', ['id' => $old, 'total_tagihan' => 1000]);
        $this->get(route('admin.settings.index'))->assertOk()->assertSee('Nama B');
    }
}
