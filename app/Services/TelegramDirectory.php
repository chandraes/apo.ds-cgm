<?php

namespace App\Services;

use App\Models\GroupWa;
use Illuminate\Support\Facades\DB;

class TelegramDirectory
{
    /** @return list<array{id: string, title: string}> */
    public function groups(): array
    {
        return DB::table('telegram_groups')->whereNotIn('chat_id', DB::table('telegram_chat_migrations')->select('old_chat_id'))->select('chat_id', 'title')->get()
            ->concat(GroupWa::whereNotNull('telegram_chat_id')->get(['telegram_chat_id as chat_id', 'telegram_title as title']))
            ->unique('chat_id')->sortBy('title', SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn (object $row): array => ['id' => (string) $row->chat_id, 'title' => (string) $row->title])
            ->values()->all();
    }

    /** @param list<array<string,mixed>> $updates */
    public function ingest(array $updates): int
    {
        $groups = [];
        foreach ($updates as $update) {
            if (isset($update['message']['migrate_to_chat_id']) || isset($update['message']['migrate_from_chat_id'])) {
                continue;
            }
            $chat = $update['my_chat_member']['chat'] ?? $update['message']['chat'] ?? null;
            if (! in_array($chat['type'] ?? null, ['group', 'supergroup'], true)
                || ! is_int($chat['id'] ?? null) || $chat['id'] >= 0
                || ! is_string($chat['title'] ?? null) || blank($chat['title']) || mb_strlen($chat['title']) > 255) {
                continue;
            }
            $groups[$chat['id']] = $chat['title'];
            if (in_array($update['my_chat_member']['new_chat_member']['status'] ?? null, ['left', 'kicked'], true)) {
                unset($groups[$chat['id']]);
            }
        }
        $this->remember($groups);

        return count($groups);
    }

    /** @param array<int, string> $groups */
    public function remember(array $groups): void
    {
        if (! $groups) {
            return;
        }
        $retired = DB::table('telegram_chat_migrations')->whereIn('old_chat_id', array_keys($groups))->pluck('old_chat_id')->all();
        $groups = array_diff_key($groups, array_flip($retired));
        $rows = [];
        foreach ($groups as $id => $title) {
            $rows[] = ['chat_id' => $id, 'title' => $title, 'created_at' => now(), 'updated_at' => now()];
        }
        DB::table('telegram_groups')->upsert($rows, ['chat_id'], ['title', 'updated_at']);
    }
}
