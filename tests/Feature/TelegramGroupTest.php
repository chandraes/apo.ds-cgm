<?php

namespace Tests\Feature;

use App\Models\GroupWa;
use App\Models\PesanWa;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TelegramGroupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        foreach (['2023_11_12_190653_create_group_was_table', '2023_11_20_135130_add_group_id_column_to_group_was_table',
            '2023_12_16_103030_create_pesan_was_table', '2026_12_19_121747_add_telegram_channels_to_notifications',
            '2026_12_19_121748_create_notification_queue_tables'] as $migration) {
            (require database_path('migrations/'.$migration.'.php'))->up();
        }
        config(['services.starsender.key' => 'fake-key']);
        config(['services.telegram.token' => '123:dummy']);
        Http::preventStrayRequests();
        $this->login();
        $this->withoutVite();
    }

    public function test_admin_receives_worker_panel_and_other_roles_are_forbidden(): void
    {
        $this->get(route('pengaturan.wa'))->assertOk()->assertSee('telegram-listener')->assertSee('queue-monitor')->assertSee('checkWorkers');
        $this->actingAs(User::factory()->make(['id' => 2, 'role' => 'user', 'password' => 'password']));
        $this->get(route('pengaturan.wa'))->assertForbidden();
    }

    private function group(): GroupWa
    {
        return GroupWa::create(['untuk' => 'kas-uang-jalan', 'nama_group' => 'old@g.us', 'group_id' => 'Grup lama']);
    }

    private function login(): void
    {
        $this->actingAs(User::factory()->make(['id' => 1, 'role' => 'admin', 'password' => 'password']));
    }

    public function test_verified_group_is_saved_and_test_uses_only_saved_destination(): void
    {
        $group = $this->group();
        $id = '-1001234567890';
        $chat = ['id' => (int) $id, 'type' => 'supergroup', 'title' => 'Uji & Tim'];
        Http::fake([
            'https://api.telegram.org/bot123:dummy/getChat' => Http::response(['ok' => true, 'result' => $chat]),
            'https://api.telegram.org/bot123:dummy/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 7, 'chat' => $chat]]),
        ]);
        $this->patchJson(route('pengaturan.telegram.update', $group), ['chat_id' => $id])->assertOk()->assertJsonPath('chat_id', $id);
        $this->assertDatabaseHas('group_was', ['id' => $group->id, 'telegram_title' => 'Uji & Tim', 'telegram_chat_id' => $id, 'nama_group' => 'old@g.us']);
        $this->get(route('pengaturan.wa'))->assertOk()->assertSee('Uji & Tim')->assertSee('Tes kirim')->assertDontSee('123:dummy');
        $url = route('pengaturan.telegram.test', $group);
        $this->postJson($url, ['chat_id' => '-99'])->assertStatus(409);
        $this->postJson($url, ['chat_id' => $id, 'text' => 'override'])->assertOk()->assertJsonPath('message_id', 7);
        Http::assertSentCount(2);
        Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/sendMessage') && $request['chat_id'] === $id && str_contains($request['text'], $group->untuk) && ! str_contains($request['text'], 'override'));
    }

    public static function invalidResponses(): array
    {
        return [
            [['ok' => true, 'result' => ['id' => -42, 'type' => 'channel', 'title' => 'Channel']], 200],
            [['ok' => true, 'result' => ['id' => -22, 'type' => 'group', 'title' => 'Other']], 200],
            [['ok' => false, 'description' => '123:dummy'], 403],
            ['error', 500],
        ];
    }

    #[DataProvider('invalidResponses')]
    public function test_rejected_mapping_preserves_previous_group(mixed $body, int $status): void
    {
        Http::fake(['*' => Http::response($body, $status)]);
        $group = $this->group();
        $group->update(['telegram_chat_id' => -11, 'telegram_title' => 'Awal']);
        $this->patchJson(route('pengaturan.telegram.update', $group), ['chat_id' => '-42'])->assertUnprocessable()->assertDontSee('dummy');
        $this->assertSame(-11, (int) $group->refresh()->telegram_chat_id);
    }

    public function test_missing_token_invalid_id_and_unauthorized_user_cannot_send_requests(): void
    {
        Http::fake();
        $group = $this->group();
        $url = route('pengaturan.telegram.update', $group);
        $this->patchJson($url, ['chat_id' => '123'])->assertUnprocessable();
        config(['services.telegram.token' => null]);
        $this->patchJson($url, ['chat_id' => '-42'])->assertUnprocessable();
        $this->actingAs(User::factory()->make(['id' => 2, 'role' => 'user', 'password' => 'password']));
        $this->patchJson($url, ['chat_id' => '-42'])->assertForbidden();
        $this->postJson(route('pengaturan.telegram.test', $group), ['chat_id' => '-42'])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_timeout_does_not_retry_or_expose_token(): void
    {
        $group = $this->group();
        $group->update(['telegram_chat_id' => -42]);
        Http::fake(['*' => Http::failedConnection()]);
        $this->postJson(route('pengaturan.telegram.test', $group), ['chat_id' => '-42'])->assertUnprocessable()->assertDontSee('dummy')->assertSee('Periksa grup');
    }

    public function test_sync_discovers_only_groups_and_does_not_change_mapping(): void
    {
        $group = $this->group();
        $group->update(['telegram_chat_id' => -11, 'telegram_title' => 'Awal']);
        $chat = ['type' => 'supergroup', 'id' => -1005555555555, 'title' => 'Kas'];
        Http::fake(['*/getUpdates' => Http::response(['ok' => true, 'result' => [
            ['message' => ['chat' => $chat, 'text' => 'private-text']],
            ['my_chat_member' => ['chat' => $chat]],
            ['message' => ['chat' => ['type' => 'private', 'title' => 'Pribadi', 'id' => 23]]],
            ['message' => ['chat' => ['type' => 'channel', 'title' => 'Kanal', 'id' => -23]]],
        ]])]);
        $this->postJson(route('pengaturan.telegram.sync'))->assertOk()->assertJsonCount(2, 'groups')
            ->assertJsonFragment(['title' => 'Kas', 'id' => '-1005555555555'])->assertDontSee('private-text');
        $this->assertDatabaseCount('telegram_groups', 1);
        $this->assertSame(-11, $group->refresh()->telegram_chat_id);
        $this->get(route('pengaturan.wa'))->assertOk()->assertSee('Sinkronkan grup')->assertSee('aria-label="WhatsApp untuk Kas Uang Jalan"', false)
            ->assertSee('aria-label="Telegram untuk Kas Uang Jalan"', false)->assertDontSee('Ubah kanal')->assertSee('-1005555555555');
    }

    public function test_mode_is_scoped_validated_and_protected_against_stale_edits(): void
    {
        $group = $this->group();
        $other = GroupWa::create(['untuk' => 'team', 'nama_group' => '']);
        $url = route('pengaturan.wa.mode', $group);
        $payload = ['previous' => 'whatsapp', 'wa_id' => 'old@g.us'];
        Http::fake(['*/getChat' => Http::response(['ok' => true, 'result' => ['id' => -12, 'title' => 'Kas', 'type' => 'group']])]);
        $this->patchJson($url, $payload + ['mode' => 'invalid'])->assertUnprocessable();
        $this->patchJson($url, $payload + ['mode' => 'both'])->assertUnprocessable();
        $this->patchJson($url, $payload + ['mode' => 'off'])->assertOk();
        $this->patchJson($url, $payload + ['mode' => 'whatsapp'])->assertStatus(409);
        $group->update(['telegram_chat_id' => -12, 'telegram_title' => 'Kas']);
        $this->patchJson($url, ['mode' => 'both', 'previous' => 'off', 'wa_id' => 'old@g.us', 'chat_id' => '-12'])->assertOk();
        $this->assertSame('both', $group->refresh()->notification_mode);
        $this->assertSame('whatsapp', $other->refresh()->notification_mode);
        $this->actingAs(User::factory()->make(['id' => 2, 'role' => 'user', 'password' => 'password']));
        $this->patchJson($url, ['mode' => 'off'])->assertForbidden();
        $this->postJson(route('pengaturan.telegram.sync'))->assertForbidden();
        Http::assertSentCount(1);
    }

    public function test_telegram_only_does_not_need_starsender_and_blocks_wa_resend(): void
    {
        config(['services.starsender.key' => null]);
        $group = $this->group();
        $group->update(['telegram_chat_id' => -12, 'telegram_title' => 'Kas']);
        Http::fake(['*/getChat' => Http::response(['ok' => true, 'result' => ['id' => -12, 'title' => 'Kas', 'type' => 'group']])]);
        $url = route('pengaturan.wa.mode', $group);
        $payload = ['wa_id' => 'old@g.us', 'chat_id' => '-12'];
        $this->patchJson($url, $payload + ['mode' => 'telegram', 'previous' => 'whatsapp'])->assertOk();
        $this->patchJson($url, $payload + ['mode' => 'both', 'previous' => 'telegram'])->assertUnprocessable();
        $message = PesanWa::record('Uji', $group, 'old@g.us', null);
        $message->finish('whatsapp', false);
        $this->postJson(route('histori.resend', $message), ['channel' => 'whatsapp', 'attempt' => 1])->assertStatus(409);
        Http::assertSentCount(1);
    }
}
