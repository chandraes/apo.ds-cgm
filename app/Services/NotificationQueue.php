<?php

namespace App\Services;

use App\Jobs\DeliverGroupNotification;
use App\Models\GroupWa;
use App\Models\PesanWa;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Throwable;

class NotificationQueue
{
    private const BACKOFF = [60, 300, 900];

    public function __construct(private TelegramSender $telegram, private NotificationAttempts $history, private TelegramChatMigration $migration) {}

    public function enqueue(GroupWa $group, string $text): PesanWa
    {
        return DB::transaction(function () use ($group, $text): PesanWa {
            if ($group->usesTelegram()) {
                $current = GroupWa::whereKey($group->id)->sharedLock()->firstOrFail();
                if ((string) $current->telegram_chat_id !== (string) $group->telegram_chat_id && DB::table('telegram_chat_migrations')
                    ->where(['old_chat_id' => $group->telegram_chat_id, 'new_chat_id' => $current->telegram_chat_id])->sharedLock()->first()) {
                    $group = clone $group;
                    $group->telegram_chat_id = $current->telegram_chat_id;
                    $group->telegram_title = $current->telegram_title;
                }
            }
            $record = PesanWa::record($text, $group,
                $group->usesWhatsApp() ? (string) $group->nama_group : null,
                $group->usesTelegram() ? (string) $group->telegram_chat_id : null, true);
            $this->scheduleRecord($record);

            return $record;
        });
    }

    public function scheduleRecord(PesanWa $record): void
    {
        if ($record->telegram_chat_id) {
            $record->update(['telegram_parts' => count(TelegramMessage::parts($record->pesan))]);
        }
        foreach (array_keys(PesanWa::CHANNELS) as $channel) {
            if ($record->{$channel.'_state'} === 'queued') {
                $this->schedule($record, $channel);
            }
        }
    }

    public function retry(PesanWa $message, string $channel, int $attempt, string $decision = 'retry', ?int $operator = null): bool
    {
        return DB::transaction(function () use ($message, $channel, $attempt, $decision, $operator): bool {
            $record = PesanWa::lockForUpdate()->findOrFail($message->id);
            $allowed = match ($decision) {
                'retry' => $record->retryAllowed($channel),
                'missing' => $record->canReview($channel) && $record->destinationActive($channel),
                'received' => $record->canReview($channel),
                default => false,
            };
            abort_unless($allowed && (int) $record->{$channel.'_attempts'} === $attempt,
                409, 'Status atau tujuan berubah. Muat ulang histori.');
            abort_if($decision !== 'retry' && $operator === null, 403);
            if ($operator !== null) {
                $this->history->review($record, $channel, $decision, $operator);
            }
            if ($decision === 'received') {
                if ($channel === 'telegram' && $record->telegram_part < $record->telegram_parts) {
                    abort_unless($record->destinationActive($channel), 409);
                    $record->telegram_part++;
                    $record->telegram_reason = null;
                    $this->defer($record, $channel, 4, 0);

                    return true;
                }
                $record->{$channel.'_reason'} = 'Penerimaan dikonfirmasi operator.';

                return $record->finish($channel, true);
            }
            $record->update([$channel.'_state' => 'queued', $channel.'_reason' => null, $channel.'_next_at' => null]);
            $this->schedule($record, $channel);

            return true;
        });
    }

    private function schedule(PesanWa $record, string $channel, int $delay = 0, int $retries = 0): void
    {
        $job = new DeliverGroupNotification($record->id, $channel, (int) $record->{$channel.'_attempts'}, $retries);
        Queue::connection(DeliverGroupNotification::CONNECTION)->later($delay, $job, '', $job->queue);
    }

    public static function cancel(string $category, string $channel): void
    {
        PesanWa::where('category', $category)->whereIn($channel.'_state', ['queued', 'retry'])
            ->update([$channel.'_state' => 'cancelled', $channel.'_next_at' => null, $channel.'_reason' => 'Pengaturan kanal berubah.']);
    }

    public function failedInternally(DeliverGroupNotification $job, ?Throwable $exception): void
    {
        Log::error('Pemrosesan antrean notifikasi terhenti.', [
            'pesan_id' => $job->messageId, 'channel' => $job->channel,
            'type' => $exception ? $exception::class : null,
        ]);
        DB::transaction(function () use ($job): void {
            $record = PesanWa::lockForUpdate()->find($job->messageId);
            if (! $record) {
                return;
            }
            $channel = $job->channel;
            $state = $record->{$channel.'_state'};
            $attempts = (int) $record->{$channel.'_attempts'};
            if ($state === 'sending' && $attempts === $job->attempts + 1) {
                $this->interrupted($record, $channel);

                return;
            }
            if (! in_array($state, ['queued', 'retry'], true) || $attempts !== $job->attempts) {
                return;
            }
            $record->{$channel.'_attempts'} = $attempts + 1;
            $record->{$channel.'_at'} = now();
            $record->{$channel.'_next_at'} = null;
            $record->{$channel.'_reason'} = 'Gangguan internal sebelum pengiriman. Periksa log worker sebelum mencoba lagi.';
            $this->finishInternalFailure($record, $channel, false);
        }, 3);
    }

    private function interrupted(PesanWa $record, string $channel): void
    {
        $record->{$channel.'_reason'} = 'Worker terhenti saat mengirim. Periksa tujuan.';
        $this->finishInternalFailure($record, $channel, null);
    }

    private function finishInternalFailure(PesanWa $record, string $channel, ?bool $accepted): void
    {
        $record->finish($channel, $accepted);
        try {
            DB::transaction(fn () => $this->history->record($record, $channel, $accepted === null ? 'unknown' : 'failed'));
        } catch (QueryException $error) {
            // Preserve the terminal state even if the attempt log itself caused the worker failure.
            Log::error('Rincian kegagalan worker tidak tersimpan.', ['pesan_id' => $record->id, 'channel' => $channel, 'sqlstate' => $error->getCode()]);
        }
    }

    public function process(DeliverGroupNotification $job): void
    {
        $record = DB::transaction(fn () => $this->claim($job), 3);
        if (! $record) {
            return;
        }

        $channel = $job->channel;
        $metrics = [];
        $migrated = false;
        $started = hrtime(true);
        try {
            $result = $this->deliver($record, $channel, $metrics);
            [$accepted, $messageId, $delay, $reason] = $result;
            $migrated = $result[4] ?? false;
        } catch (Throwable $error) {
            Log::error('Hasil pengiriman notifikasi tidak dapat dipastikan.', ['pesan_id' => $record->id, 'channel' => $channel, 'type' => $error::class]);
            [$accepted, $messageId, $delay, $reason] = [null, null, null, 'Hasil pengiriman belum diketahui. Periksa tujuan.'];
        }

        $metrics['duration_ms'] = (int) round((hrtime(true) - $started) / 1000000);
        DB::transaction(function () use ($record, $job, $metrics, $channel, $accepted, $messageId, $delay, $reason, $migrated): void {
            $current = PesanWa::lockForUpdate()->find($record->id);
            if (! $current || $current->{$channel.'_state'} !== 'sending' || $current->{$channel.'_attempts'} !== $record->{$channel.'_attempts'}) {
                return;
            }
            $current->{$channel.'_reason'} = $reason;
            $this->history->record($current, $channel, $accepted === null ? 'unknown' : ($accepted ? 'sent' : 'failed'), $metrics);
            if ($channel === 'telegram' && $delay > 0) {
                $this->reserve((string) $current->telegram_chat_id, $delay);
            }
            if ($migrated) {
                $this->defer($current, 'telegram', 4, $job->retries);
            } elseif ($accepted && $channel === 'telegram' && $current->telegram_part < $current->telegram_parts) {
                $current->telegram_message_id = $messageId;
                $current->telegram_part++;
                $this->defer($current, $channel, 4, 0);
            } elseif ($delay !== null && isset(self::BACKOFF[$job->retries])) {
                $this->defer($current, $channel, max(self::BACKOFF[$job->retries], $delay), $job->retries + 1);
            } else {
                $current->finish($channel, $accepted, $messageId);
            }
        }, 3);
    }

    private function cancelIfDestinationChanged(PesanWa $record, string $channel): bool
    {
        if ($record->destinationActive($channel)) {
            return false;
        }
        if ($channel === 'telegram' && $this->migration->follow($record) && $record->destinationActive($channel)) {
            return false;
        }
        $record->update([$channel.'_state' => 'cancelled', $channel.'_next_at' => null, $channel.'_reason' => 'Kanal nonaktif atau tujuan berubah.']);

        return true;
    }

    private function defer(PesanWa $record, string $channel, int $seconds, int $retries): void
    {
        if ($this->cancelIfDestinationChanged($record, $channel)) {
            return;
        }
        $record->update([$channel.'_state' => $retries ? 'retry' : 'queued', $channel.'_next_at' => now()->addSeconds($seconds)]);
        $this->schedule($record, $channel, $seconds, $retries);
    }

    private function claim(DeliverGroupNotification $job): ?PesanWa
    {
        $record = PesanWa::lockForUpdate()->find($job->messageId);
        if (! $record) {
            return null;
        }
        $channel = $job->channel;
        $state = $record->{$channel.'_state'};
        $attempts = (int) $record->{$channel.'_attempts'};
        if ($state === 'sending' && $attempts === $job->attempts + 1) {
            $remaining = ($record->{$channel.'_at'}?->timestamp ?? 0) + 80 - now()->timestamp;
            if ($remaining > 0) {
                $job->release($remaining);

                return null;
            }
            $this->interrupted($record, $channel);

            return null;
        }
        if (! in_array($state, ['queued', 'retry'], true) || $attempts !== $job->attempts) {
            return null;
        }
        if ($this->cancelIfDestinationChanged($record, $channel)) {
            return null;
        }

        $wait = max(0, ($record->{$channel.'_next_at'}?->timestamp ?? 0) - now()->timestamp);
        if (! $wait && $channel === 'telegram') {
            // A part sent before migration may still be in flight under the old ID.
            $destinations = [$record->telegram_chat_id];
            if ($record->telegram_chat_id < 0) {
                $previous = DB::table('telegram_chat_migrations')->where('new_chat_id', $record->telegram_chat_id)->value('old_chat_id');
                if ($previous !== null) {
                    $destinations[] = $previous;
                }
            }
            $earlier = PesanWa::whereIn('telegram_chat_id', $destinations)->where('id', '<', $record->id)
                ->whereIn('telegram_state', ['queued', 'retry', 'sending'])->orderBy('id')->first();
            $wait = $earlier ? max(4, ($earlier->telegram_next_at?->timestamp ?? 0) - now()->timestamp) : $this->reserve((string) $record->telegram_chat_id);
        }
        if ($wait > 0) {
            // Start a fresh job so a scheduled wait does not consume an exception attempt.
            $this->defer($record, $channel, $wait, $job->retries);

            return null;
        }
        $record->update([$channel.'_state' => 'sending', $channel.'_attempts' => $attempts + 1,
            $channel.'_at' => now(), $channel.'_next_at' => null, $channel.'_reason' => null]);

        return $record;
    }

    /** Reserve one slot per group. Call inside the same transaction as the claim. */
    public function reserve(string $chat, int $cooldown = 0): int
    {
        DB::table('notification_limits')->insertOrIgnore(['destination' => $chat]);
        $slot = DB::table('notification_limits')->where('destination', $chat);
        $until = (int) $slot->lockForUpdate()->value('available_at');
        $now = now()->timestamp;
        if ($cooldown > 0 || $until <= $now) {
            $slot->update(['available_at' => max($until, $now + max(4, $cooldown))]);
        }

        return max(0, $until - $now);
    }

    /** @return array{0: ?bool, 1: ?int, 2: ?int, 3: ?string, 4?: bool} */
    private function deliver(PesanWa $record, string $channel, array &$metrics): array
    {
        $telegram = $channel === 'telegram';
        $chat = (string) $record->telegram_chat_id;
        try {
            if ($telegram) {
                $text = TelegramMessage::parts($record->pesan)[$record->telegram_part - 1];
                $response = $this->telegram->sendPart($chat, $text);
                [$accepted, $messageId] = $this->telegram->deliveryResult($response, $chat);
            } else {
                if (blank(config('services.starsender.key'))) {
                    return [false, null, null, 'Periksa konfigurasi StarSender.'];
                }
                $response = (new StarSender($record->tujuan, $record->pesan))->requestGroup(Http::acceptJson());
                $accepted = StarSender::accepted($response);
                $messageId = null;
            }
        } catch (ValidationException) {
            return [false, null, null, 'Periksa konfigurasi bot Telegram.'];
        } catch (ConnectionException $error) {
            $previous = $error->getPrevious();
            $errno = $previous instanceof ConnectException ? $previous->getHandlerContext()['errno'] ?? null : null;
            if (is_int($errno)) {
                $metrics['curl_errno'] = $errno;
            }
            if (in_array($errno, [5, 6, 7], true)) {
                return [false, null, 0, $errno === 7 ? 'Gagal membuka koneksi ke penyedia.' : 'Resolusi DNS gagal.'];
            }
            if (in_array($errno, [51, 60, 77], true)) {
                return [false, null, null, 'Verifikasi sertifikat gagal. Periksa konfigurasi TLS.'];
            }
            if ($errno === 28) {
                return [null, null, null, 'Batas waktu terlampaui. Periksa tujuan sebelum mengirim lagi.'];
            }

            return [null, null, null, 'Koneksi terputus. Periksa tujuan sebelum mengirim lagi.'];
        }
        $metrics['http_status'] = $response->status();
        if ($accepted) {
            return [true, $messageId, null, null];
        }
        $code = $response->status();
        if ($response->json($telegram ? 'ok' : 'success') === true) {
            return [null, null, null, 'Respons tidak konsisten. Periksa tujuan.'];
        }
        if ($telegram && $response->json('parameters.migrate_to_chat_id')) {
            if ($this->migration->fromRejection($record, $response)) {
                return [false, null, null, 'Telegram mengalihkan grup ke supergrup. Pengiriman dijadwalkan ulang.', true];
            }

            return [false, null, null, 'Grup berubah menjadi supergrup. Verifikasi dan petakan ulang tujuan.'];
        }
        if ($code === 429 || ($telegram && $response->json('error_code') === 429)) {
            $wait = max(1, (int) $response->header('Retry-After'), (int) $response->json('parameters.retry_after'));

            return [false, null, $wait, 'Batas pengiriman penyedia tercapai.'];
        }
        if (in_array($code, [400, 401, 403, 404, 422], true)) {
            return [false, null, null, 'Periksa izin, konfigurasi dan tujuan (HTTP '.$code.').'];
        }
        if ($accepted === false) {
            return [false, null, $code >= 500 ? 0 : null, 'Pengiriman ditolak (HTTP '.$code.').'];
        }

        return [null, null, null, 'Respons tidak pasti. Periksa tujuan.'];
    }
}
