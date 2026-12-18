<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SupplierPaymentTest extends TestCase
{
    use DatabaseTransactions;

    private int $supplier;

    private array $form;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.starsender.key' => 'fake']);
        $this->actingAs(new User(['role' => 'admin', 'name' => 'Admin']));
        $supplier = DB::table('suppliers')->insertGetId(['nama' => 'Uji', 'nickname' => 'Uji', 'alamat' => 'A', 'no_wa' => '0', 'npwp' => '0', 'no_ktp' => '0', 'bank' => 'Bank', 'no_rek' => '0', 'nama_rek' => 'Uji']);
        $customer = DB::table('customers')->insertGetId(['nama' => 'Tes', 'singkatan' => 'Tes', 'cp' => 'T', 'no_wa' => '0', 'npwp' => '0', 'alamat' => 'A', 'harga' => 1]);
        DB::table('transaksis')->insert(['status' => 1, 'supplier_id' => $supplier, 'customer_id' => $customer, 'tanggal' => today(), 'nota_timbangan' => 'TEST', 'berat' => 1000, 'harga' => 10, 'total' => 10000, 'pph' => 0, 'profit' => 0, 'total_tagihan' => 10000, 'total_bayar' => 10000, 'total_ppn' => 0]);
        DB::table('kas_besars')->insert(['tanggal' => today(), 'jenis' => 1, 'nominal_transaksi' => 25000, 'saldo' => 25000, 'modal_investor_terakhir' => 0]);
        $this->supplier = $supplier;
        $this->url = route('nota-bayar.cutoff', $supplier);
        $response = $this->get(route('nota-bayar.index', ['supplier_id' => $supplier]))->assertOk()->assertViewHas('fingerprint');
        $this->form = ['total_bayar' => 10000, 'fingerprint' => $response->viewData('fingerprint')];
    }

    public function test_account_lookup(): void
    {
        $this->getJson(route('form-supplier.get-rek-supplier', $this->supplier))->assertOk()->assertJsonFragment(['bank' => 'Bank', 'nama_rek' => 'Uji', 'no_rek' => '0']);
        $this->getJson(route('form-supplier.get-rek-supplier', 0))->assertNotFound();
    }

    public function test_rejects_modified_amount_stale_form_and_backdate(): void
    {
        foreach ([['total_bayar' => 1], ['fingerprint' => str_repeat('a', 64)], ['tanggal' => '2020-01-01']] as $invalid) {
            $this->post($this->url, $invalid + $this->form)->assertSessionHasErrors();
        }
        $this->assertDatabaseCount('invoice_bayars', 0);
        Http::assertNothingSent();
    }

    public function test_duplicate_is_rejected_even_when_groups_are_missing(): void
    {
        $this->post($this->url, $this->form)->assertSessionHas('warning');
        $this->post($this->url, $this->form)->assertSessionHasErrors();
        $this->assertDatabaseCount('invoice_bayars', 1);
        $this->assertDatabaseHas('document_identities', ['document_type' => 'invoice_bayars', 'source' => 'issued']);
        $this->assertDatabaseCount('invoice_bayar_details', 1);
        $this->assertDatabaseCount('kas_suppliers', 2);
        $this->assertDatabaseHas('kas_besars', ['saldo' => 15000]);
        Http::assertNothingSent();
    }

    public function test_failure_in_first_group_does_not_cancel_second_or_payment(): void
    {
        foreach (['kas-ram', 'kas-besar'] as $name) {
            DB::table('group_was')->insert(['untuk' => $name, 'nama_group' => $name]);
        }
        Http::fakeSequence()->pushStatus(503)->push(['success' => true]);
        $this->post($this->url, $this->form)->assertSessionHas('warning');
        Http::assertSentCount(2);
        $this->assertDatabaseHas('pesan_was', ['tujuan' => 'kas-besar', 'status' => 1]);
        $this->assertDatabaseHas('transaksis', ['supplier_id' => $this->supplier, 'bayar' => 1]);
        $this->assertDatabaseCount('invoice_bayars', 1);
    }
}
