<?php

namespace App\Http\Controllers;

use App\Models\GroupWa;
use App\Models\InvoiceBayar;
use App\Models\InvoiceBayarDetail;
use App\Models\InvoicePpn;
use App\Models\KasBesar;
use App\Models\KasSupplier;
use App\Models\Supplier;
use App\Models\Transaksi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class NotaBayarController extends Controller
{
    public function index(Request $request)
    {
        $supplier = Supplier::findOrFail($request->supplier_id);
        $data = Transaksi::unpaidFor($supplier->id)->with('customer')->get();

        return view('billing.nota-bayar.index', [
            'data' => $data,
            'supplier' => $supplier,
            'fingerprint' => $this->fingerprint($data),
            'totalBerat' => number_format($data->sum('berat'), 0, ',', '.'),
            'totalBayar' => $data->sum('total_bayar'),
        ]);
    }

    private function fingerprint($rows): string
    {
        return hash_hmac('sha256', $rows->map->only(['id', 'supplier_id', 'customer_id', 'nota_timbangan', 'berat', 'harga', 'total_bayar'])->toJson(), config('app.key'));
    }

    public function cutoff(Supplier $supplier, Request $request)
    {
        $input = $request->validate([
            'total_bayar' => 'required|integer|min:1',
            'tanggal' => 'prohibited',
            'fingerprint' => 'required|string|size:64',
        ]);

        [$invoice, $store, $storeKeluar, $customer] = DB::transaction(function () use ($supplier, $input) {
            Supplier::whereKey($supplier->id)->lockForUpdate()->firstOrFail();
            $list = Transaksi::unpaidFor($supplier->id)->lockForUpdate()->get();
            $total = $list->sum('total_bayar');
            if ($list->isEmpty() || $total !== (int) $input['total_bayar'] || ! hash_equals($this->fingerprint($list), $input['fingerprint'])) {
                throw ValidationException::withMessages(['total_bayar' => 'Daftar tagihan sudah berubah atau telah dibayar. Muat ulang nota sebelum melanjutkan.']);
            }
            $last = KasBesar::orderByDesc('id')->lockForUpdate()->first();
            if (($last->saldo ?? 0) < $total) {
                throw ValidationException::withMessages(['total_bayar' => 'Saldo kas besar tidak cukup.']);
            }
            $data = ['total_bayar' => $total, 'supplier_id' => $supplier->id];
            $invoice = (new InvoiceBayar)->insertBayar($data);
            $kasSupplier = new KasSupplier;
            $kasBesar = new KasBesar;
            $k['uraian'] = 'Pembayaran BS'.$invoice->no_invoice;
            $k['nominal_transaksi'] = $data['total_bayar'];
            $k['supplier_id'] = $invoice->supplier_id;
            $k['invoice_bayar_id'] = $invoice->id;

            $j['uraian'] = 'Pembelian BS'.$invoice->no_invoice;
            $j['nominal_transaksi'] = $data['total_bayar'];
            $j['supplier_id'] = $invoice->supplier_id;

            $kasSupplier->insertBayar($k);

            $storeKeluar = $kasSupplier->insertKeluar($j);

            $b['nominal_transaksi'] = $data['total_bayar'];
            $b['supplier_id'] = $invoice->supplier_id;
            $b['nomor_bayar'] = $invoice->no_invoice;
            $b['invoice_bayar_id'] = $invoice->id;

            $store = $kasBesar->insertBayar($b);

            foreach ($list as $row) {
                InvoiceBayarDetail::create(['invoice_bayar_id' => $invoice->id, 'transaksi_id' => $row->id]);
            }
            Transaksi::whereKey($list->modelKeys())->update(['bayar' => 1]);

            return [$invoice, $store, $storeKeluar, $list->first()->customer->singkatan];
        }, 3);

        try {
            $failed = $this->notifyGroups($invoice, $store, $storeKeluar, $customer);
        } catch (\Throwable $error) {
            report($error);
            $failed = ['Kas RAM', 'Kas Besar'];
        }
        $message = "Pembayaran {$invoice->format_no_invoice} untuk {$supplier->nickname} berhasil disimpan.";
        if ($failed) {
            return redirect()->route('billing')->with('warning', $message.' WhatsApp belum terkonfirmasi untuk '.implode(', ', $failed).'. Jangan ulangi pembayaran.');
        }

        return redirect()->route('billing')->with('success', $message);
    }

    private function notifyGroups($invoice, $store, $storeKeluar, $customer): array
    {
        $totalBeratTon = Transaksi::where('supplier_id', $invoice->supplier_id)
            ->whereBetween('tanggal', [today()->startOfMonth(), today()->endOfMonth()])->sum('berat') / 1000;
        $pesan = "🔴🔴🔴🔴🔴🔴🔴🔴🔴\n".
                    "*Form Pembayaran Supplier*\n".
                    "🔴🔴🔴🔴🔴🔴🔴🔴🔴\n\n".
                    '*BS'.$store->nomor_bayar."*\n\n".
                    'Customer : '.$customer."\n".
                    'Supplier : '.$invoice->supplier->nickname."\n\n".
                    'Nilai :  *Rp. '.number_format($store->nominal_transaksi, 0, ',', '.')."*\n\n".
                    "Ditransfer ke rek:\n\n".
                    'Bank      : '.$store->bank."\n".
                    'Nama    : '.$store->nama_rek."\n".
                    'No. Rek : '.$store->no_rek."\n\n".
                    "==========================\n".
                    "Total Tonase Supplier Bulan Ini : \n".
                    number_format($totalBeratTon, 3, ',', '.')." Ton\n\n".
                    "Sisa Saldo Supplier: \n".
                    'Rp. '.number_format($storeKeluar->saldo, 0, ',', '.')."\n\n";
        $end = "Terima kasih 🙏🙏🙏\n";
        $failed = [];
        foreach (['kas-ram' => 'Kas RAM', 'kas-besar' => 'Kas Besar'] as $key => $label) {
            try {
                $group = GroupWa::where('untuk', $key)->first();
                $text = $pesan;
                if ($key === 'kas-besar') {
                    $totalPpn = InvoicePpn::where('bayar', 0)->sum('total_ppn');
                    $total_profit_bulan = (new KasSupplier)->saldoTitipan() + (new Transaksi)->totalTagihan()->sum('total_tagihan')
                        + $store->saldo + $store->modal_investor_terakhir - $totalPpn;
                    $text .= "Sisa Saldo Kas Besar : \n".
                    'Rp. '.number_format($store->saldo, 0, ',', '.')."\n\n".
                    'Total Profit Saat Ini :'."\n".
                    'Rp. '.number_format($total_profit_bulan, 0, ',', '.')."\n\n".
                    "Total PPN Belum Disetor : \n".
                    'Rp. '.number_format($totalPpn, 0, ',', '.')."\n\n".
                    "Total Modal Investor : \n".
                    'Rp. '.number_format($store->modal_investor_terakhir, 0, ',', '.')."\n\n";
                }
                if (! $group?->nama_group || ! $group->sendWa($group->nama_group, $text.$end)) {
                    $failed[] = $label;
                }
            } catch (\Throwable $error) {
                report($error);
                $failed[] = $label;
            }
        }

        return $failed;
    }
}
