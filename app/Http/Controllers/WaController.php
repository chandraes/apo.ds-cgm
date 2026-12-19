<?php

namespace App\Http\Controllers;

use App\Models\GroupWa;
use App\Services\TelegramSender;
use App\Services\WaStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WaController extends Controller
{
    public function index()
    {
        $data = GroupWa::all();

        return view('pengaturan.wa.index', [
            'data' => $data,
        ]);
    }

    public function get_group_wa()
    {
        $wa = new WaStatus;
        $group = $wa->getGroup();

        return response()->json($group['data']['groups']);
    }

    public function update(Request $request, GroupWa $group_wa)
    {
        $data = $request->validate([
            'nama_group' => 'required',
            'group_id' => 'required',
        ]);

        $group_wa->update($data);

        return redirect()->back()->with('success', 'Data berhasil diubah.');
    }

    public function telegramGroups(TelegramSender $telegram): JsonResponse
    {
        try {
            return response()->json($telegram->recentGroups());
        } catch (ValidationException $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        }
    }

    public function updateTelegram(Request $request, GroupWa $group_wa, TelegramSender $telegram): RedirectResponse
    {
        $data = $request->validate([
            'notification_mode' => ['required', Rule::in(array_keys(GroupWa::MODES))],
            'telegram_chat_id' => ['nullable', 'required_unless:notification_mode,whatsapp', 'regex:/^-[1-9][0-9]{0,15}$/D'],
        ], [
            'telegram_chat_id.required_unless' => 'Chat ID Telegram wajib diisi untuk mode yang memakai Telegram.',
            'telegram_chat_id.regex' => 'Chat ID grup Telegram berupa angka dengan tanda minus di depan.',
        ]);
        if (filled($data['telegram_chat_id'])) {
            $data['telegram_title'] = $telegram->chatTitle($data['telegram_chat_id']);
        } else {
            unset($data['telegram_chat_id']);
        }
        $group_wa->update($data);

        return redirect()->back()->with('success', 'Pengaturan Telegram '.strtoupper($group_wa->untuk).' disimpan.');
    }

    public function testTelegram(GroupWa $group_wa, TelegramSender $telegram): RedirectResponse
    {
        if (! $group_wa->telegram_chat_id) {
            return redirect()->back()->with('error', 'Chat ID Telegram belum diatur.');
        }
        [$sent] = $telegram->send((string) $group_wa->telegram_chat_id,
            "✅ *Uji notifikasi Telegram*\nKategori: ".strtoupper($group_wa->untuk)."\nPesan pengujian tanpa data transaksi.");

        return $sent
            ? redirect()->back()->with('success', 'Pesan uji terkirim ke '.$group_wa->telegram_title.'.')
            : redirect()->back()->with('error', 'Pesan uji belum terkirim. Periksa TELEGRAM_BOT_TOKEN, Chat ID dan keanggotaan bot di grup.');
    }
}
