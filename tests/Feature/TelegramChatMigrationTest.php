<?php

namespace Tests\Feature;

use App\Models\GroupWa;
use App\Models\PesanWa;
use App\Models\User;
use App\Services\NotificationQueue;
use App\Services\TelegramChatMigration;
use App\Services\TelegramDirectory;
use App\Services\TelegramInbox;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\TestWith;

class TelegramChatMigrationTest extends NotificationQueueTestCase
{
    private const NEW_ID = -1002345678901;

    private const CHAT = ['id' => self::NEW_ID, 'type' => 'supergroup', 'title' => 'Kas Baru'];

    private const UPDATE = ['chat' => ['type' => 'group', 'id' => -42, 'title' => 'Kas Lama'], 'migrate_to_chat_id' => self::NEW_ID];

    private const REJECTED = ['ok' => false, 'error_code' => 400, 'parameters' => ['migrate_to_chat_id' => self::NEW_ID]];

    private const VERIFIED = ['ok' => true, 'result' => self::CHAT];

    private const SENT = ['ok' => true, 'result' => ['message_id' => 15, 'chat' => self::CHAT]];

    private function runTelegram(): void
    {
        $job = Queue::connection('notifications')->pop('notifications-telegram');
        $this->assertNotNull($job);
        $job->fire();
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_both_migration_events_are_idempotent_and_retarget_only_pending_group_messages(bool $reverse): void
    {
        $directory = app(TelegramDirectory::class);
        $directory->remember([-42 => 'Kas Lama']);
        $second = GroupWa::create(['untuk' => 'kas-kecil', 'nama_group' => '', 'telegram_chat_id' => -42, 'notification_mode' => 'off']);
        $other = GroupWa::create(['untuk' => 'team', 'nama_group' => '', 'telegram_chat_id' => -88, 'notification_mode' => 'telegram']);
        $this->group->notifyGroup('queued');
        foreach (['retry', 'sent', 'unknown', 'sending', 'failed', 'cancelled'] as $state) {
            PesanWa::record($state, $this->group, null, '-42', true)->update(['telegram_state' => $state]);
        }
        $events = [['update_id' => 10, 'message' => self::UPDATE], ['update_id' => 11, 'message' => ['chat' => self::CHAT, 'migrate_from_chat_id' => -42]]];
        if ($reverse) {
            [$events[0]['message'],$events[1]['message']] = [$events[1]['message'], $events[0]['message']];
        }
        Http::fake(['*/getUpdates' => Http::response(['ok' => true, 'result' => $events]), '*/getChat' => Http::response(self::VERIFIED)]);
        app(TelegramInbox::class)->poll();
        $directory->ingest([['message' => ['chat' => self::UPDATE['chat']]]]);
        $this->assertDatabaseMissing('telegram_groups', ['chat_id' => -42]);
        $this->assertDatabaseCount('telegram_chat_migrations', 1);
        $this->assertDatabaseHas('telegram_chat_migrations', ['old_chat_id' => -42, 'new_chat_id' => self::NEW_ID, 'source' => 'update']);
        $this->assertSame(self::NEW_ID, $second->refresh()->telegram_chat_id);
        $this->assertSame('off', $second->notification_mode);
        $this->assertSame(-88, $other->refresh()->telegram_chat_id);
        $this->assertSame(2, PesanWa::where('telegram_chat_id', self::NEW_ID)->count());
        $this->assertSame(5, PesanWa::where('telegram_chat_id', -42)->count());
        $this->assertDatabaseCount('notification_jobs', 2);
        $this->group->notifyGroup('stale model');
        $this->assertDatabaseHas('pesan_was', ['pesan' => 'stale model', 'telegram_chat_id' => self::NEW_ID]);
        Http::assertSentCount(2);
    }

    public function test_worker_retries_only_rejected_part_without_replaying_whatsapp(): void
    {
        Http::fake(['*/getChat' => Http::response(self::VERIFIED), '*/api/send' => Http::response(['success' => true]),
            '*/sendMessage' => Http::sequence()->push(['ok' => true, 'result' => ['message_id' => 2, 'chat' => ['id' => -42]]])->push(self::REJECTED, 400)->push(self::SENT)]);
        $this->group->notifyGroup(str_repeat('a', 4100));
        Queue::connection('notifications')->pop('notifications-wa')->fire();
        $this->runTelegram();
        $this->travel(4)->seconds();
        $this->runTelegram();
        $this->assertDatabaseHas('pesan_was', ['telegram_part' => 2, 'telegram_state' => 'queued', 'telegram_chat_id' => self::NEW_ID]);
        $this->travel(4)->seconds();
        $this->runTelegram();
        $this->assertDatabaseHas('pesan_was', ['whatsapp_state' => 'sent', 'whatsapp_attempts' => 1, 'telegram_state' => 'sent', 'telegram_attempts' => 3]);
        $this->assertDatabaseCount('notification_jobs', 0);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendMessage') && (string) $request['chat_id'] === (string) self::NEW_ID && str_starts_with($request['text'] ?? '', '[2/2]'));
        Http::assertSentCount(5);
    }

    public function test_admin_remap_wins_during_verification_and_retired_id_cannot_be_selected_again(): void
    {
        Http::fake(['*/getChat' => function ($request) {
            if ((int) $request['chat_id'] === -42) {
                return Http::response(['ok' => true, 'result' => self::UPDATE['chat']]);
            }
            $this->group->update(['telegram_chat_id' => -98]);

            return Http::response(self::VERIFIED);
        }]);
        $this->group->notifyGroup('original');
        app(TelegramChatMigration::class)->fromMessage(self::UPDATE);
        $this->runTelegram();
        $this->assertDatabaseHas('pesan_was', ['telegram_state' => 'cancelled']);
        $this->actingAs(User::factory()->make(['id' => 1, 'role' => 'admin', 'password' => 'password']));
        $this->patchJson(route('pengaturan.telegram.update', $this->group), ['chat_id' => '-42'])->assertStatus(409);
        $this->assertSame(-98, $this->group->refresh()->telegram_chat_id);
    }

    public function test_unverified_or_forwarded_event_cannot_change_mapping(): void
    {
        Http::fake(['*/getChat' => Http::response(['ok' => true, 'result' => ['id' => self::NEW_ID, 'type' => 'group', 'title' => 'Kas Baru']])]);
        $migration = app(TelegramChatMigration::class);
        $migration->fromMessage(self::UPDATE + ['forward_origin' => ['type' => 'user']]);
        $migration->fromMessage(['chat' => ['id' => 55, 'type' => 'private'], 'migrate_to_chat_id' => self::NEW_ID]);
        $migration->fromMessage(self::UPDATE);
        Http::assertSentCount(1);
        $this->assertDatabaseCount('telegram_chat_migrations', 0);
        $this->assertSame(-42, $this->group->refresh()->telegram_chat_id);
    }

    public function test_new_destination_waits_for_old_in_flight_part_and_existing_cooldown(): void
    {
        Http::fake(['*/getChat' => Http::response(self::VERIFIED), '*/sendMessage' => Http::response(self::SENT)]);
        $this->group->update(['notification_mode' => 'telegram']);
        $first = PesanWa::record('first', $this->group, null, '-42');
        $this->group->notifyGroup('second');
        app(NotificationQueue::class)->reserve('-42', 30);
        app(TelegramChatMigration::class)->fromMessage(self::UPDATE);
        $this->runTelegram();
        $this->assertDatabaseHas('pesan_was', ['pesan' => 'second', 'telegram_state' => 'queued', 'telegram_attempts' => 0]);
        $first->finish('telegram', true, 1);
        $this->travel(4)->seconds();
        $this->runTelegram();
        Http::assertSentCount(1);
        $this->travel(26)->seconds();
        $this->runTelegram();
        Http::assertSentCount(2);
        $this->assertDatabaseHas('pesan_was', ['pesan' => 'second', 'telegram_state' => 'sent']);
    }

    public function test_in_flight_success_during_migration_continues_with_next_part_only(): void
    {
        $this->group->update(['notification_mode' => 'telegram']);
        $calls = [];
        Http::fake(['*/getChat' => Http::response(self::VERIFIED), '*/sendMessage' => function ($request) use (&$calls) {
            $calls[] = [(int) $request['chat_id'], substr($request['text'], 0, 5)];
            if (count($calls) === 1) {
                app(TelegramChatMigration::class)->fromMessage(self::UPDATE);

                return Http::response(['ok' => true, 'result' => ['message_id' => 1, 'chat' => ['id' => -42]]]);
            }

            return Http::response(self::SENT);
        }]);
        $this->group->notifyGroup(str_repeat('a', 4100));
        $this->runTelegram();
        $this->travel(4)->seconds();
        $this->runTelegram();
        $this->assertSame([[-42, '[1/2]'], [self::NEW_ID, '[2/2]']], $calls);
        $this->assertDatabaseCount('notification_jobs', 0);
    }

    public function test_direct_delivery_resends_only_telegram_after_definitive_rejection(): void
    {
        config(['queue.group_notifications' => false]);
        Http::fake(['*/getChat' => Http::response(self::VERIFIED), '*/api/send' => Http::response(['success' => true]),
            '*/sendMessage' => Http::sequence()->push(self::REJECTED, 400)->push(self::SENT)]);
        $this->assertTrue($this->group->notifyGroup('direct'));
        $this->assertDatabaseHas('pesan_was', ['telegram_state' => 'sent', 'telegram_attempts' => 2, 'whatsapp_attempts' => 1, 'whatsapp_state' => 'sent']);
        Http::assertSentCount(4);
    }
}
