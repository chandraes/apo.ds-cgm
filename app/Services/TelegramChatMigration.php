<?php

namespace App\Services;

use App\Models\GroupWa;
use App\Models\PesanWa;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class TelegramChatMigration
{
    public function __construct(private TelegramSender $sender, private TelegramDirectory $directory) {}

    /** @param array<string, mixed> $message */
    public function fromMessage(array $message): void
    {
        $chat = $message['chat'] ?? [];
        if (isset($message['forward_origin']) || isset($message['sender_business_bot'])) {
            return;
        }
        if (($chat['type'] ?? null) === 'group' && isset($message['migrate_to_chat_id'])) {
            $this->migrate($chat['id'] ?? null, $message['migrate_to_chat_id'], 'update');
        } elseif (($chat['type'] ?? null) === 'supergroup' && isset($message['migrate_from_chat_id'])) {
            $this->migrate($message['migrate_from_chat_id'], $chat['id'] ?? null, 'update');
        }
    }

    public function fromRejection(PesanWa $record, mixed $response): bool
    {
        if (! $record->category || ! $response instanceof Response
            || $response->status() !== 400 || $response->json('ok') !== false) {
            return false;
        }

        return $this->migrate((int) $record->telegram_chat_id, $response->json('parameters.migrate_to_chat_id'), 'sendMessage');
    }

    private function migrate(mixed $old, mixed $new, string $source): bool
    {
        if (! is_int($old) || ! is_int($new) || $old >= 0 || $new >= 0 || $old === $new) {
            return false;
        }
        $known = DB::table('telegram_chat_migrations')->where('old_chat_id', $old)->value('new_chat_id');
        if ($known !== null) {
            return (int) $known === $new;
        }

        try {
            $title = $this->sender->groupTitle((string) $new, supergroupOnly: true);
        } catch (ValidationException) {
            Log::warning('Tujuan migrasi supergrup Telegram belum dapat diverifikasi.', ['source' => $source]);

            return false;
        }

        return DB::transaction(function () use ($old, $new, $source, $title): bool {
            $categories = GroupWa::where('telegram_chat_id', $old)->orderBy('id')->lockForUpdate()->pluck('untuk');
            $created = DB::table('telegram_chat_migrations')->insertOrIgnore([
                'old_chat_id' => $old, 'new_chat_id' => $new, 'title' => $title, 'source' => $source, 'migrated_at' => now(),
            ]);
            if (! $created) {
                return DB::table('telegram_chat_migrations')->where(['old_chat_id' => $old, 'new_chat_id' => $new])->sharedLock()->first() !== null;
            }

            $this->directory->remember([$new => $title]);
            DB::table('telegram_groups')->where('chat_id', $old)->delete();
            $destination = ['telegram_chat_id' => $new, 'telegram_title' => $title];
            GroupWa::where('telegram_chat_id', $old)->update($destination);
            PesanWa::whereIn('category', $categories)
                ->where('telegram_chat_id', $old)->whereIn('telegram_state', ['queued', 'retry'])->update($destination);

            $until = DB::table('notification_limits')->where('destination', (string) $old)->lockForUpdate()->value('available_at');
            if ($until > now()->timestamp) {
                DB::table('notification_limits')->insertOrIgnore(['destination' => (string) $new]);
                DB::table('notification_limits')->where('destination', (string) $new)
                    ->where('available_at', '<', $until)->update(['available_at' => $until]);
            }

            return true;
        }, 3);
    }

    /** Only follow a verified migration when the category still points to the successor. */
    public function follow(PesanWa $record): bool
    {
        if (! $record->category || $record->telegram_chat_id >= 0) {
            return false;
        }
        $group = $record->group()->first();
        if (! $group || ! $group->telegram_chat_id || ! DB::table('telegram_chat_migrations')
            ->where(['old_chat_id' => $record->telegram_chat_id, 'new_chat_id' => $group->telegram_chat_id])->exists()) {
            return false;
        }

        $record->update(['telegram_chat_id' => $group->telegram_chat_id, 'telegram_title' => $group->telegram_title]);
        $record->setRelation('group', $group);

        return true;
    }
}
