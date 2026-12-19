<?php

namespace App\Services;

use App\Models\GroupWa;
use App\Models\PesanWa;

/**
 * Satu pintu notifikasi grup (porting Saind): antre bila NOTIFICATION_QUEUE_ENABLED, kirim langsung bila tidak.
 */
class GroupNotification
{
    private ?PesanWa $record = null;

    public function __construct(private GroupWa $group, private string $text) {}

    public function recordBeforeCommit(): self
    {
        $wa = $this->group->usesWhatsApp();
        $telegram = $this->group->usesTelegram();
        if ($wa || $telegram) {
            if (config('queue.group_notifications')) {
                $this->record ??= app(NotificationQueue::class)->enqueue($this->group, $this->text);

                return $this;
            }
            $this->record ??= PesanWa::record($this->text, $this->group,
                $wa ? (string) $this->group->nama_group : null,
                $telegram ? (string) $this->group->telegram_chat_id : null);
        }

        return $this;
    }

    /** @param array<string, mixed> $context */
    public function send(array $context = []): bool
    {
        $this->recordBeforeCommit();
        if (config('queue.group_notifications') || $this->record === null) {
            return true;
        }
        if (! $this->group->usesTelegram()) {
            return $this->group->sendRecordedMessageSafely($this->record, $context);
        }

        return app(NotificationDelivery::class)->sendTelegram($this->record, $this->group->usesWhatsApp());
    }
}
