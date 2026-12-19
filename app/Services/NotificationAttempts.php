<?php

namespace App\Services;

use App\Models\PesanWa;
use Illuminate\Support\Facades\DB;

class NotificationAttempts
{
    /** @param array{curl_errno?:int,http_status?:int,duration_ms?:int} $metrics */
    public function record(PesanWa $message, string $channel, string $outcome, array $metrics = []): void
    {
        DB::table('notification_attempts')->insert([
            'pesan_wa_id' => $message->id, 'channel' => $channel, 'attempt' => $message->{$channel.'_attempts'},
            'part' => $channel === 'telegram' && $message->telegram_parts > 1 ? $message->telegram_part : null,
            'outcome' => $outcome, 'attempted_at' => $message->{$channel.'_at'}, 'reason' => $message->{$channel.'_reason'},
            ...$metrics,
        ]);
    }

    public function review(PesanWa $message, string $channel, string $decision, int $operator): void
    {
        $attempt = DB::table('notification_attempts')->where('pesan_wa_id', $message->id)
            ->where('channel', $channel)->where('attempt', $message->{$channel.'_attempts'});
        if (! $attempt->exists()) {
            $this->record($message, $channel, $message->{$channel.'_state'});
        }
        $attempt->update(['decision' => $decision, 'operator_id' => $operator, 'reviewed_at' => now()]);
    }
}
