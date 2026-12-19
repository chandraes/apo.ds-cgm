<?php

namespace App\Console\Commands;

use App\Jobs\DeliverGroupNotification;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class WorkNotifications extends Command
{
    protected $signature = 'notifications:work';

    protected $description = 'Jalankan worker WhatsApp dan Telegram bersama selama proses berjalan';

    public function handle(): int
    {
        if (! config('queue.group_notifications')) {
            $this->error('Aktifkan NOTIFICATION_QUEUE_ENABLED di konfigurasi aplikasi terlebih dahulu.');

            return self::FAILURE;
        }
        $stopping = false;
        $this->trap([SIGINT, SIGTERM], function () use (&$stopping): void {
            $stopping = true;
        });
        $workers = [];
        try {
            foreach (DeliverGroupNotification::QUEUES as $name) {
                $process = new Process([PHP_BINARY, base_path('artisan'), 'queue:work', DeliverGroupNotification::CONNECTION,
                    '--queue='.$name, '--sleep=1', '--timeout=40', '--backoff=10', '--no-interaction'], base_path());
                $process->setTimeout(null);
                $process->disableOutput();
                $process->start();
                $workers[$name] = $process;
                $this->info($name.' PID '.$process->getPid());
            }
            while (! $stopping) {
                foreach ($workers as $name => $worker) {
                    if (! $worker->isRunning()) {
                        $this->error($name.' berhenti. Periksa log Laravel dan jalankan ulang kedua worker.');

                        return self::FAILURE;
                    }
                }
                usleep(300000);
            }
        } finally {
            foreach ($workers as $worker) {
                $worker->stop(45);
            }
        }

        return self::SUCCESS;
    }
}
