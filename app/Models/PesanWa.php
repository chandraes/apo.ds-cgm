<?php

namespace App\Models;

use App\Services\StarSender;
use App\Services\TelegramSender;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PesanWa extends Model
{
    use HasFactory;

    public const CHANNELS = ['whatsapp' => 'WhatsApp', 'telegram' => 'Telegram'];

    public const STATES = ['sent' => 'Terkirim', 'failed' => 'Gagal'];

    protected $fillable = [
        'pesan',
        'tujuan',
        'status',
        'telegram_chat_id',
        'telegram_status',
    ];

    protected $casts = [
        'telegram_status' => 'boolean',
    ];

    public function short_pesan()
    {
        return substr($this->pesan, 0, 100).'.............';
    }

    public function state(string $channel): ?string
    {
        $sent = $channel === 'whatsapp' ? ($this->tujuan === '' ? null : (bool) $this->status) : $this->telegram_status;

        return $sent === null ? null : ($sent ? 'sent' : 'failed');
    }

    public function deliverWhatsApp(): bool
    {
        $sent = (new StarSender($this->tujuan, $this->pesan))->sendGroup();
        if ($sent) {
            $this->update(['status' => 1]);
        }

        return $sent;
    }

    /**
     * Kirim ke Telegram; bila grup sudah menjadi supergrup, ikuti chat id baru sekali.
     */
    public function deliverTelegram(): bool
    {
        $telegram = app(TelegramSender::class);
        [$sent, $migrateTo] = $telegram->send((string) $this->telegram_chat_id, $this->pesan);
        if (! $sent && $migrateTo !== null) {
            GroupWa::where('telegram_chat_id', $this->telegram_chat_id)->update(['telegram_chat_id' => $migrateTo]);
            $this->telegram_chat_id = $migrateTo;
            [$sent] = $telegram->send($migrateTo, $this->pesan);
        }
        $this->update(['telegram_chat_id' => $this->telegram_chat_id, 'telegram_status' => $sent]);

        return $sent;
    }
}
