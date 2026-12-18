<?php

namespace App\Services;

use App\Models\KasBesar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class CashReport
{
    public function month(int $year, int $month, ?int $page = null, ?int $through = null): array
    {
        $start = CarbonImmutable::create($year, $month, 1)->locale('id');
        $from = $start->toDateString();
        $until = $start->addMonth()->toDateString();
        $through ??= (int) KasBesar::max('id');
        $ledger = KasBesar::where('id', '<=', $through)->where('tanggal', '<', $until);
        $before = (clone $ledger)->where('tanggal', '<', $from);
        $current = (clone $ledger)->where('tanggal', '>=', $from);
        $last = (clone $ledger)->orderByDesc('tanggal')->orderByDesc('id')->first();
        $previous = (clone $before)->orderByDesc('tanggal')->orderByDesc('id')->first();
        $net = 'CASE WHEN jenis = 1 THEN nominal_transaksi ELSE -nominal_transaksi END';
        $opening = (int) $before->sum(DB::raw($net));
        $incoming = (int) (clone $current)->where('jenis', 1)->sum('nominal_transaksi');
        $outgoing = (int) (clone $current)->where('jenis', 0)->sum('nominal_transaksi');
        $closing = $opening + $incoming - $outgoing;
        $stored = $last->saldo ?? 0;
        $difference = $closing - $stored;
        $capital = $last->modal_investor_terakhir ?? 0;
        $openingCapital = $previous->modal_investor_terakhir ?? 0;
        $rows = $current->select('kas_besars.*')
            ->selectRaw("? + SUM($net) OVER (ORDER BY tanggal, id) AS running_balance", [$opening])
            ->orderBy('tanggal')->orderBy('id');
        $data = $page ? $rows->simplePaginate(40, ['*'], 'page', $page) : $rows->get();

        return compact('data', 'opening', 'openingCapital', 'incoming', 'outgoing', 'closing', 'capital', 'stored', 'difference', 'through') + [
            'bulan' => $month, 'tahun' => $year, 'stringBulanNow' => $start->monthName,
        ];
    }
}
