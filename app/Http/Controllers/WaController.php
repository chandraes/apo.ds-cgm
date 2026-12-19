<?php

namespace App\Http\Controllers;

use App\Models\GroupWa;
use App\Models\PesanWa;
use App\Services\NotificationMonitor;
use App\Services\NotificationQueue;
use App\Services\TelegramDirectory;
use App\Services\TelegramSender;
use App\Services\WaStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WaController extends Controller
{
    public function index(TelegramDirectory $directory, TelegramSender $telegram): View
    {
        return view('pengaturan.wa.index', [
            'data' => GroupWa::orderBy('id')->get(),
            'modes' => GroupWa::MODES,
            'channels' => PesanWa::CHANNELS,
            'telegramReady' => $telegram->configured(),
            'telegramGroups' => $directory->groups(),
        ]);
    }

    public function monitor(NotificationMonitor $monitor): JsonResponse
    {
        return response()->json($monitor->snapshot())->header('Cache-Control', 'private, no-store');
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
        DB::transaction(function () use ($group_wa, $data): void {
            $group = GroupWa::lockForUpdate()->findOrFail($group_wa->id);
            if (config('queue.group_notifications') && $group->nama_group !== $data['nama_group']) {
                NotificationQueue::cancel($group->untuk, 'whatsapp');
            }
            $group->update($data);
        });

        return response()->json($data);
    }

    public function mode(Request $request, GroupWa $group, TelegramSender $telegram): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['required', Rule::in(array_keys(GroupWa::MODES))],
            'previous' => ['required', 'string'],
            'chat_id' => ['nullable', 'string'],
            'wa_id' => ['nullable', 'string'],
        ]);
        $previous = $group->notification_mode;
        $group->notification_mode = $data['mode'];
        $stale = 'Pengaturan sudah berubah. Muat ulang halaman.';
        abort_if($previous !== $data['previous'] || (string) ($data['chat_id'] ?? '') !== (string) $group->telegram_chat_id
            || (string) ($data['wa_id'] ?? '') !== (string) $group->nama_group, 409, $stale);
        if ($group->usesWhatsApp() && (blank($group->nama_group) || blank(config('services.starsender.key')))) {
            throw ValidationException::withMessages(['mode' => 'Lengkapi tujuan WhatsApp dan konfigurasi StarSender terlebih dahulu.']);
        }
        if ($group->usesTelegram()) {
            if (blank($group->telegram_chat_id)) {
                throw ValidationException::withMessages(['mode' => 'Pilih grup Telegram terlebih dahulu.']);
            }
            $telegram->groupTitle((string) $group->telegram_chat_id);
        }
        if ($previous !== $data['mode']) {
            DB::transaction(function () use ($group, $previous, $data, $stale): void {
                $updated = GroupWa::whereKey($group->id)->where('notification_mode', $previous)
                    ->where('telegram_chat_id', $group->telegram_chat_id)->where('nama_group', $group->nama_group)
                    ->update(['notification_mode' => $data['mode']]);
                abort_unless($updated, 409, $stale);
                if (config('queue.group_notifications')) {
                    if (! $group->usesWhatsApp()) {
                        NotificationQueue::cancel($group->untuk, 'whatsapp');
                    }
                    if (! $group->usesTelegram()) {
                        NotificationQueue::cancel($group->untuk, 'telegram');
                    }
                }
            });
            Log::info('Kanal notifikasi grup diubah.', ['user_id' => $request->user()->id, 'kategori' => $group->untuk, 'dari' => $previous, 'ke' => $data['mode']]);
        }

        return response()->json(['mode' => $data['mode']]);
    }
}
