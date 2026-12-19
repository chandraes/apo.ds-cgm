<?php

namespace App\Http\Controllers;

use App\Models\GroupWa;
use App\Models\PesanWa;

class HistoriController extends Controller
{
    public function index()
    {
        $data = PesanWa::leftJoin('group_was', 'pesan_was.tujuan', '=', 'group_was.nama_group')
            ->select('pesan_was.*', 'group_was.group_id')
            ->addSelect(['telegram_title' => GroupWa::select('telegram_title')->whereColumn('group_was.telegram_chat_id', 'pesan_was.telegram_chat_id')->limit(1)])
            ->orderBy('pesan_was.id', 'desc')
            ->get();

        return view('histori.index', [
            'data' => $data,
        ]);
    }

    public function resend(PesanWa $pesanWa)
    {
        $sent = true;
        if ($pesanWa->tujuan !== '' && ! $pesanWa->status) {
            $sent = $pesanWa->deliverWhatsApp();
        }
        if ($pesanWa->telegram_status === false) {
            $sent = $pesanWa->deliverTelegram() && $sent;
        }

        return $sent
            ? redirect()->back()->with('success', 'Berhasil mengirim ulang pesan')
            : redirect()->back()->with('error', 'Gagal mengirim ulang pesan! Silahkan hubungi admin');
    }

    public function delete_sended()
    {
        PesanWa::where('status', 1)->where(fn ($query) => $query->whereNull('telegram_status')->orWhere('telegram_status', true))->delete();

        return redirect()->back()->with('success', 'Berhasil menghapus pesan yang sudah terkirim');
    }
}
