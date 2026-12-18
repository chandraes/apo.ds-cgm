<?php

namespace Tests\Feature;

use App\Models\KasBesar;
use App\Models\User;
use App\Services\CashReport;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CashReportTest extends TestCase
{
    use DatabaseTransactions;

    private function entry(string $day, int $amount, int $balance): void
    {
        DB::table('kas_besars')->insert([
            'tanggal' => $day, 'jenis' => $amount > 0, 'nominal_transaksi' => abs($amount),
            'saldo' => $balance, 'modal_investor_terakhir' => -250000000,
            'created_at' => '2026-02-03 10:00:00',
        ]);
    }

    public function test_gap_year_boundary_and_cash_movement(): void
    {
        $this->entry('2025-05-31', 344712, 344712);
        $this->entry('2025-11-01', 24000000, 24344712);
        $this->entry('2025-11-01', -712127, 23632585);
        $service = new CashReport;
        $this->assertSame(344712, $service->month(2025, 10)['closing']);
        $nov = $service->month(2025, 11);
        $this->assertSame(344712, $nov['opening']);
        $this->assertSame(23632585, $nov['closing']);
        $this->assertSame(0, $nov['difference']);
        $jan = $service->month(2026, 1);
        $this->assertSame(23632585, $jan['opening']);
        $this->assertSame(-250000000, $jan['capital']);
        $this->assertCount(0, $jan['data']);
    }

    public function test_discrepancy_is_visible_without_altering_the_ledger(): void
    {
        $this->entry('2026-11-30', 105570648, 105570600);
        $args = ['bulan' => 12, 'tahun' => 2026];
        $url = route('rekap.kas-besar', $args);
        $this->actingAs(new User(['role' => 'user', 'name' => 'Uji']));
        $this->get($url)->assertOk()->assertSee('105.570.648')->assertSee('Selisih saldo')->assertDontSee('105.570.600');
        $this->actingAs(new User(['role' => 'admin', 'name' => 'Admin']));
        $this->get($url)->assertOk()->assertSee('105.570.600');
        $this->get(route('rekap.kas-besar.print', $args))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertDatabaseHas('kas_besars', ['saldo' => 105570600]);
    }

    public function test_second_chunk_uses_full_period_totals_and_stable_order(): void
    {
        foreach (range(1, 42) as $i) {
            $this->entry('2025-01-01', 100, $i * 100);
        }
        $result = (new CashReport)->month(2025, 1, 1);
        $this->assertCount(40, $result['data']);
        $this->assertSame(4200, $result['closing']);
        $this->entry('2025-01-01', 100, 4300);
        $this->actingAs(new User(['role' => 'admin']));
        $response = $this->getJson(route('rekap.kas-besar', [
            'bulan' => 1, 'tahun' => 2025, 'through' => $result['through'], 'page' => 2,
        ]))->assertOk()->assertJsonPath('more', false);
        $this->assertStringContainsString('4.200', $response->json('rows'));
        $this->assertStringNotContainsString('4.300', $response->json('rows'));
    }

    public function test_backdated_cash_entry_cannot_be_created(): void
    {
        $this->expectException(ValidationException::class);
        KasBesar::create(['tanggal' => today()->subDay()]);
    }
}
