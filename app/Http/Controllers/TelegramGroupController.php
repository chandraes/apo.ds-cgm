<?php

namespace App\Http\Controllers;

use App\Models\GroupWa;
use App\Models\PesanWa;
use App\Services\NotificationDelivery;
use App\Services\NotificationQueue;
use App\Services\TelegramDirectory;
use App\Services\TelegramInbox;
use App\Services\TelegramSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TelegramGroupController extends Controller
{
    public function sync(TelegramDirectory $directory, TelegramInbox $inbox): JsonResponse
    {
        $count = $inbox->poll() ?? 0;

        return response()->json(['groups' => $directory->groups(), 'count' => $count]);
    }

    public function update(Request $request, GroupWa $group, TelegramSender $telegram, TelegramDirectory $directory): JsonResponse
    {
        $id = $this->chatId($request);
        $title = $telegram->groupTitle($id);
        DB::transaction(function () use ($group, $directory, $id, $title): void {
            $group = GroupWa::lockForUpdate()->findOrFail($group->id);
            abort_if(DB::table('telegram_chat_migrations')->where('old_chat_id', $id)->sharedLock()->first(), 409, 'Grup sudah menjadi supergrup. Muat ulang daftar dan pilih ID baru.');
            if (config('queue.group_notifications') && (string) $group->telegram_chat_id !== $id) {
                NotificationQueue::cancel($group->untuk, 'telegram');
            }
            $directory->remember([(int) $id => $title]);
            $group->update(['telegram_chat_id' => $id, 'telegram_title' => $title]);
        });

        return response()->json(['title' => $title, 'chat_id' => $id]);
    }

    public function test(Request $request, GroupWa $group, NotificationDelivery $delivery): JsonResponse
    {
        $id = $this->chatId($request);
        abort_unless($id === (string) $group->telegram_chat_id, 409, 'Pemetaan grup berubah. Muat ulang halaman.');
        if (config('queue.group_notifications') && DB::transaction(fn (): int => app(NotificationQueue::class)->reserve($id)) > 0) {
            throw ValidationException::withMessages(['chat_id' => 'Grup sedang dibatasi. Coba lagi setelah jeda pengiriman.']);
        }
        $record = PesanWa::record("✅ *Uji notifikasi Telegram*\nKategori: {$group->untuk}\nPesan pengujian tanpa data transaksi.", $group, null, $id);
        if (! $delivery->sendTelegram($record)) {
            throw ValidationException::withMessages(['telegram' => 'Pengiriman tidak terkonfirmasi. Periksa grup dan histori notifikasi.']);
        }

        return response()->json(['message_id' => $record->telegram_message_id]);
    }

    private function chatId(Request $request): string
    {
        return $request->validate(['chat_id' => ['required', 'string', 'regex:/^-[1-9][0-9]{0,15}$/D']], [
            'chat_id.regex' => 'Masukkan Chat ID grup berupa angka dengan tanda minus di depan.',
        ])['chat_id'];
    }
}
