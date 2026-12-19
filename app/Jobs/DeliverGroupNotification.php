<?php

namespace App\Jobs;

use App\Services\NotificationQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DeliverGroupNotification implements ShouldQueue
{
    use Queueable;

    public const CONNECTION = 'notifications';

    public const QUEUES = ['whatsapp' => 'notifications-wa', 'telegram' => 'notifications-telegram'];

    public int $timeout = 40;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30];

    public function __construct(
        public int $messageId,
        public string $channel,
        public int $attempts,
        public int $retries = 0,
    ) {
        $this->onConnection(self::CONNECTION)->onQueue(self::QUEUES[$channel]);
    }

    public function handle(NotificationQueue $queue): void
    {
        try {
            $queue->process($this);
        } catch (\Throwable $error) {
            // Database exceptions may contain bindings with the notification text.
            throw new \RuntimeException(sprintf('Notifikasi #%d (%s) gagal diproses [%s, %s].', $this->messageId, $this->channel, $error::class, $error->getCode()));
        }
    }

    public function failed(?\Throwable $exception): void
    {
        app(NotificationQueue::class)->failedInternally($this, $exception);
    }
}
