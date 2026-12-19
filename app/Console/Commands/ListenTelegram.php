<?php

namespace App\Console\Commands;

use App\Services\NotificationMonitor;
use App\Services\TelegramInbox;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class ListenTelegram extends Command
{
    protected $signature = 'telegram:listen {--once}';

    protected $description = 'Terima pembaruan grup Telegram dan migrasi supergrup';

    public function handle(TelegramInbox $inbox, NotificationMonitor $monitor): int
    {
        if (blank(config('services.telegram.token'))) {
            $this->error('TELEGRAM_BOT_TOKEN belum diatur.');

            return self::FAILURE;
        }
        $once = $this->option('once');
        do {
            try {
                $count = $inbox->poll($once ? 0 : 5);
                if (! $once && $count !== null) {
                    $monitor->listenerPulse(true);
                }
            } catch (Throwable $error) {
                if (! $once) {
                    $monitor->listenerPulse(false);
                }
                Log::warning('Sinkronisasi bot Telegram tertunda.', ['type' => $error::class]);
                $this->error('Periksa koneksi, token, webhook atau listener lain.');
                if ($once) {
                    return self::FAILURE;
                }
                sleep(10);
            }
            if (! $once) {
                sleep(1);
            }
        } while (! $once);

        return self::SUCCESS;
    }
}
