<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PesanWa extends Model
{
    use HasFactory;

    public const CHANNELS = ['whatsapp' => 'WhatsApp', 'telegram' => 'Telegram'];

    public const STATES = ['queued' => 'Menunggu', 'retry' => 'Dijadwalkan ulang', 'cancelled' => 'Dibatalkan', 'sending' => 'Diproses', 'sent' => 'Terkirim', 'failed' => 'Gagal', 'unknown' => 'Perlu diperiksa'];

    protected $guarded = ['id'];

    protected $casts = ['whatsapp_next_at' => 'datetime', 'telegram_next_at' => 'datetime', 'whatsapp_at' => 'datetime', 'telegram_at' => 'datetime'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(GroupWa::class, 'category', 'untuk');
    }

    public static function record(string $text, ?GroupWa $group, ?string $whatsapp, ?string $telegram, bool $queued = false): self
    {
        $fields = [
            'pesan' => $text, 'category' => $group?->untuk,
            'tujuan' => $whatsapp ?? '', 'status' => 0,
            'whatsapp_title' => $whatsapp !== null ? $group?->group_id : null,
            'telegram_chat_id' => $telegram, 'telegram_title' => $telegram !== null ? $group?->telegram_title : null,
        ];
        foreach (['whatsapp' => $whatsapp, 'telegram' => $telegram] as $channel => $destination) {
            if ($destination !== null) {
                $fields[$channel.'_state'] = $queued ? 'queued' : 'sending';
                $fields[$channel.'_attempts'] = $queued ? 0 : 1;
                $fields[$channel.'_at'] = now();
            }
        }

        return self::create($fields);
    }

    public function retryAllowed(string $channel): bool
    {
        if (! isset(self::CHANNELS[$channel]) || $this->{$channel.'_state'} !== 'failed') {
            return false;
        }

        return $this->destinationActive($channel);
    }

    public function canReview(string $channel): bool
    {
        return config('queue.group_notifications') && $this->category !== null && isset(self::CHANNELS[$channel])
            && $this->{$channel.'_state'} === 'unknown' && $this->{$channel.'_attempts'} > 0;
    }

    public function destinationActive(string $channel): bool
    {
        if ($this->category === null) {
            return $channel === 'whatsapp' && filled($this->tujuan);
        }

        return $channel === 'telegram'
            ? $this->group?->usesTelegram() && filled($this->telegram_chat_id) && (string) $this->group->telegram_chat_id === (string) $this->telegram_chat_id
            : $this->group?->usesWhatsApp() && filled($this->tujuan) && $this->group->nama_group === $this->tujuan;
    }

    public function finish(string $channel, ?bool $accepted, ?int $messageId = null): bool
    {
        $fields = [$channel.'_state' => $accepted === null ? 'unknown' : ($accepted ? 'sent' : 'failed'), $channel.'_at' => now()];
        if ($channel === 'whatsapp') {
            $fields['status'] = (int) $accepted;
        } else {
            $fields['telegram_message_id'] = $messageId;
        }
        $this->update($fields);

        return $accepted === true;
    }

    public function short_pesan(): string
    {
        return mb_strimwidth($this->pesan, 0, 1000, '…');
    }
}
