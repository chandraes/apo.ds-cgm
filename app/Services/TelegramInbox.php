<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Membaca pembaruan bot (getUpdates) dengan kursor tersimpan: daftar grup dan migrasi supergrup.
 * Porting TelegramInbox Saind tanpa aktivasi notifikasi pribadi.
 */
class TelegramInbox
{
    public function __construct(private TelegramSender $sender, private TelegramDirectory $directory, private TelegramChatMigration $migration) {}

    public function poll(int $timeout = 0): ?int
    {
        $bot = TelegramSender::botId();
        $count = Cache::lock('telegram-inbox:'.$bot, 60)->get(function () use ($bot, $timeout): int {
            $cursor = DB::table('telegram_cursors')->where('bot_id', $bot);
            $next = (int) $cursor->value('next_update');
            $updates = $this->sender->updates($next, $timeout);
            $groups = $this->directory->ingest($updates);
            foreach ($updates as $update) {
                $id = $update['update_id'] ?? null;
                if (! is_int($id) || $id < $next) {
                    continue;
                }
                $this->migration->fromMessage($update['message'] ?? []);
                DB::transaction(function () use ($id, $bot, $cursor): void {
                    DB::table('telegram_cursors')->insertOrIgnore(['bot_id' => $bot]);
                    if ((clone $cursor)->lockForUpdate()->value('next_update') <= $id) {
                        $cursor->update(['next_update' => $id + 1, 'updated_at' => now()]);
                    }
                }, 3);
            }

            return $groups;
        });

        return $count === false ? null : $count;
    }
}
