<?php

namespace App\Http\Controllers;

use App\Models\GroupWa;
use App\Models\PesanWa;
use App\Services\TelegramSender;
use App\Services\WaStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WaController extends Controller
{
    public function index(TelegramSender $telegram): View
    {
        $data = GroupWa::orderBy('id')->get();

        return view('pengaturan.wa.index', [
            'data' => $data,
            'modes' => GroupWa::MODES,
            'channels' => PesanWa::CHANNELS,
            'telegramReady' => $telegram->configured(),
            'telegramGroups' => $data->whereNotNull('telegram_chat_id')
                ->map(fn (GroupWa $group): array => ['id' => (string) $group->telegram_chat_id, 'title' => (string) $group->telegram_title])
                ->unique('id')->values(),
        ]);
    }

    public function get_group_wa(): JsonResponse
    {
        $group = (new WaStatus)->getGroup();
        if (! is_array($group['data']['groups'] ?? null)) {
            return response()->json(['message' => 'Daftar grup WhatsApp gagal dimuat. Periksa STARSENDER_KEY dan perangkat WhatsApp.'], 422);
        }

        return response()->json($group['data']['groups']);
    }

    public function update(Request $request, GroupWa $group_wa): JsonResponse
    {
        $data = $request->validate([
            'nama_group' => 'required|string|max:255',
            'group_id' => 'required|string|max:255',
        ]);
        $group_wa->update($data);

        return response()->json(['nama_group' => $group_wa->nama_group, 'group_id' => $group_wa->group_id]);
    }

    public function updateMode(Request $request, GroupWa $group_wa, TelegramSender $telegram): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['required', Rule::in(array_keys(GroupWa::MODES))],
            'previous' => ['required', 'string'],
        ]);

        return DB::transaction(function () use ($data, $group_wa, $telegram): JsonResponse {
            $group = GroupWa::lockForUpdate()->findOrFail($group_wa->id);
            abort_unless($group->notification_mode === $data['previous'], 409, 'Kanal sudah diubah di tempat lain. Muat ulang halaman.');
            $group->notification_mode = $data['mode'];
            if ($group->usesWhatsApp() && blank($group->nama_group)) {
                throw ValidationException::withMessages(['mode' => 'Atur grup WhatsApp sebelum mengaktifkan kanal ini.']);
            }
            if ($group->usesTelegram() && (blank($group->telegram_chat_id) || ! $telegram->configured())) {
                throw ValidationException::withMessages(['mode' => 'Atur grup Telegram dan TELEGRAM_BOT_TOKEN sebelum mengaktifkan kanal ini.']);
            }
            $group->save();

            return response()->json(['mode' => $group->notification_mode]);
        });
    }

    public function telegramGroups(TelegramSender $telegram): JsonResponse
    {
        return response()->json(['groups' => $telegram->recentGroups()]);
    }

    public function updateTelegram(Request $request, GroupWa $group_wa, TelegramSender $telegram): JsonResponse
    {
        $chat = $this->chatId($request);
        $title = $telegram->chatTitle($chat);
        $group_wa->update(['telegram_chat_id' => $chat, 'telegram_title' => $title]);

        return response()->json(['title' => $title, 'chat_id' => $chat]);
    }

    public function testTelegram(Request $request, GroupWa $group_wa, TelegramSender $telegram): JsonResponse
    {
        abort_unless($this->chatId($request) === (string) $group_wa->telegram_chat_id, 409, 'Grup Telegram sudah berubah. Muat ulang halaman.');
        [$sent] = $telegram->send((string) $group_wa->telegram_chat_id,
            "✅ *Uji notifikasi Telegram*\nKategori: ".strtoupper($group_wa->untuk)."\nPesan pengujian tanpa data transaksi.");
        if (! $sent) {
            throw ValidationException::withMessages(['telegram' => 'Pesan uji belum terkirim. Periksa TELEGRAM_BOT_TOKEN, Chat ID dan keanggotaan bot di grup.']);
        }

        return response()->json(['title' => $group_wa->telegram_title]);
    }

    private function chatId(Request $request): string
    {
        return $request->validate(['chat_id' => ['required', 'string', 'regex:/^-[1-9][0-9]{0,15}$/D']], [
            'chat_id.regex' => 'Chat ID grup Telegram berupa angka dengan tanda minus di depan.',
        ])['chat_id'];
    }
}
