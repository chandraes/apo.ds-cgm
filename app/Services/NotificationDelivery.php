<?php

namespace App\Services;

use App\Models\GroupWa;
use App\Models\PesanWa;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class NotificationDelivery
{
    public function __construct(private TelegramSender $telegram, private TelegramChatMigration $migration) {}

    public function sendTelegram(PesanWa $record, bool $includeWhatsApp = false): bool
    {
        $chat = (string) $record->telegram_chat_id;
        $queued = false;
        try {
            $responses = Http::pool(function (Pool $pool) use ($record, $includeWhatsApp, $chat, &$queued): void {
                if ($includeWhatsApp && filled(config('services.starsender.key'))) {
                    (new StarSender($record->tujuan, $record->pesan))->requestGroup($pool->as('wa'));
                }
                $queued = $this->telegram->queueText($pool, $chat, $record->pesan);
            });
        } catch (Throwable) {
            $responses = [];
            $queued = true;
        }

        [$accepted, $id] = $queued
            ? $this->telegram->deliveryResult($responses['telegram'] ?? null, $chat)
            : [false, null];
        $waOk = ! $includeWhatsApp || $record->finish('whatsapp',
            filled(config('services.starsender.key')) ? StarSender::accepted($responses['wa'] ?? null) : false);
        if ($accepted === false && $this->migration->fromRejection($record, $responses['telegram'] ?? null)
            && $this->migration->follow($record)) {
            $record->increment('telegram_attempts');
            try {
                $chat = (string) $record->telegram_chat_id;
                [$accepted,$id] = $this->telegram->deliveryResult($this->telegram->sendPart($chat, $record->pesan), $chat);
            } catch (Throwable) {
                [$accepted,$id] = [null, null];
            }
        }
        $telegramOk = $record->finish('telegram', $accepted, $id);
        if (! $waOk || ! $telegramOk) {
            Log::warning('Notifikasi belum lengkap.', ['pesan_id' => $record->id, 'whatsapp' => $record->whatsapp_state, 'telegram' => $record->telegram_state]);
        }

        return $waOk && $telegramOk;
    }

    public function retry(PesanWa $record, string $channel, int $attempt, string $decision = 'retry', ?int $operator = null): bool
    {
        if (config('queue.group_notifications') && $record->category !== null) {
            return app(NotificationQueue::class)->retry($record, $channel, $attempt, $decision, $operator);
        }
        abort_unless($decision === 'retry', 409);
        abort_if($channel === 'telegram' && $record->telegram_parts > 1, 409, 'Aktifkan antrean untuk melanjutkan pesan bertahap.');
        abort_unless($record->retryAllowed($channel), 409, 'Status atau tujuan berubah. Periksa kembali kanal ini.');
        $state = $channel.'_state';
        $attempts = $channel.'_attempts';
        $claimed = PesanWa::whereKey($record->id)->where($state, 'failed')->where($attempts, $attempt)
            ->update([$state => 'sending', $attempts => $attempt + 1, $channel.'_at' => now()]);
        abort_unless($claimed, 409, 'Pesan sudah diproses. Muat ulang histori.');
        $record->refresh();

        return $channel === 'whatsapp'
            ? app(GroupWa::class)->sendRecordedMessageSafely($record)
            : $this->sendTelegram($record);
    }
}
