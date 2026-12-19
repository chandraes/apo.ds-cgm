<?php

namespace App\Models;

use App\Services\CompanyIdentity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GroupWa extends Model
{
    use HasFactory;

    public const MODES = ['whatsapp' => 'WhatsApp', 'telegram' => 'Telegram', 'both' => 'WhatsApp + Telegram', 'off' => 'Nonaktif'];

    protected $guarded = ['id'];

    public function usesWhatsApp(): bool
    {
        return in_array($this->notification_mode ?? 'whatsapp', ['whatsapp', 'both'], true);
    }

    public function usesTelegram(): bool
    {
        return in_array($this->notification_mode, ['telegram', 'both'], true);
    }

    /**
     * Kirim notifikasi grup ke kanal sesuai mode grup ini.
     */
    public function sendWa($tujuan, $pesan): bool
    {
        $whatsapp = $this->usesWhatsApp();
        $telegram = $this->usesTelegram();
        if (! $whatsapp && ! $telegram) {
            return true;
        }

        $storeWa = PesanWa::create([
            'pesan' => '*'.CompanyIdentity::current()['app_singkatan']."*\n".$pesan,
            'tujuan' => $whatsapp ? (string) $tujuan : '',
            'status' => ! $whatsapp,
            'telegram_chat_id' => $telegram ? $this->telegram_chat_id : null,
            'telegram_status' => $telegram ? false : null,
        ]);

        $whatsappOk = ! $whatsapp || $storeWa->deliverWhatsApp();
        $telegramOk = ! $telegram || $storeWa->deliverTelegram();

        return $whatsappOk && $telegramOk;
    }
}
