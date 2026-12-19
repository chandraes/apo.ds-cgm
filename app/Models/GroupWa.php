<?php

namespace App\Models;

use App\Services\CompanyIdentity;
use App\Services\GroupNotification;
use App\Services\StarSender;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class GroupWa extends Model
{
    use HasFactory;

    public const MODES = [
        'whatsapp' => 'WhatsApp saja',
        'telegram' => 'Telegram saja',
        'both' => 'Keduanya',
        'off' => 'Nonaktif',
    ];

    protected $guarded = ['id'];

    public function usesWhatsApp(): bool
    {
        return in_array($this->notification_mode ?? 'whatsapp', ['whatsapp', 'both'], true);
    }

    public function usesTelegram(): bool
    {
        return in_array($this->notification_mode, ['telegram', 'both'], true);
    }

    public function notifyGroup(string $text): bool
    {
        return (new GroupNotification($this, $text))->send();
    }

    /**
     * Pintu masuk lama dari form transaksi: tambahkan identitas aplikasi lalu kirim sesuai kanal grup ini.
     */
    public function sendWa($tujuan, $pesan): bool
    {
        return $this->notifyGroup('*'.CompanyIdentity::current()['app_singkatan']."*\n".$pesan);
    }

    public function sendRecordedMessage(PesanWa $message): bool
    {
        try {
            $sent = (new StarSender($message->tujuan, $message->pesan))->sendGroup();
        } catch (\Throwable) {
            $sent = null;
        }

        return $message->finish('whatsapp', $sent);
    }

    /**
     * Kirim pesan yang sudah tercatat; error penyedia WA tidak dilempar
     * (transaksi sudah tersimpan, pesan bisa dikirim ulang dari Histori).
     *
     * @param  array<string, mixed>  $context  konteks log bila gagal
     */
    public function sendRecordedMessageSafely(PesanWa $message, array $context = []): bool
    {
        try {
            $sent = $this->sendRecordedMessage($message);
        } catch (\Throwable $exception) {
            $sent = false;
            $context['exception_type'] = $exception::class;
        }
        if (! $sent) {
            Log::warning('WA belum terkirim.', ['pesan_wa_id' => $message->id] + $context);
        }

        return $sent;
    }
}
