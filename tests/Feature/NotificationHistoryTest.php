<?php

namespace Tests\Feature;

use App\Models\GroupWa;
use App\Models\PesanWa;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class NotificationHistoryTest extends TestCase
{
    private GroupWa $group;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'services.telegram.token' => '123:fake', 'services.starsender.key' => 'fake']);
        DB::purge('sqlite');
        foreach (['2023_11_12_190653_create_group_was_table', '2023_11_20_135130_add_group_id_column_to_group_was_table',
            '2023_12_16_103030_create_pesan_was_table'] as $migration) {
            (require database_path('migrations/'.$migration.'.php'))->up();
        }
        DB::table('pesan_was')->insert([
            ['pesan' => 'Lama', 'tujuan' => 'old', 'status' => 1],
            ['pesan' => 'Tanpa konfirmasi', 'tujuan' => 'old', 'status' => 0],
        ]);
        (require database_path('migrations/2026_12_19_121747_add_telegram_channels_to_notifications.php'))->up();
        (require database_path('migrations/2026_12_19_121748_create_notification_queue_tables.php'))->up();
        $this->group = GroupWa::create(['untuk' => 'kas-besar', 'group_id' => 'Keuangan', 'nama_group' => 'kas@g.us',
            'telegram_chat_id' => -42, 'telegram_title' => 'Kas Telegram', 'notification_mode' => 'both']);
        $this->actingAs(User::factory()->make(['id' => 1, 'role' => 'admin', 'password' => 'password']));
        $this->withoutVite();
        Http::preventStrayRequests();
    }

    #[TestWith(['telegram', 'whatsapp'])]
    #[TestWith(['whatsapp', 'telegram'])]
    public function test_one_row_for_both_channels_and_only_failed_channel_is_retried(string $failed, string $sent): void
    {
        $telegram = ['ok' => true, 'result' => ['message_id' => 29, 'chat' => ['id' => -42]]];
        $wa = ['success' => true];
        Http::fake([
            'api.telegram.org/*' => Http::sequence()->push($failed === 'telegram' ? ['ok' => false] : $telegram)->push($telegram),
            'api.starsender.online/*' => Http::sequence()->push($failed === 'whatsapp' ? ['success' => false] : $wa)->push($wa),
        ]);
        $this->assertFalse($this->group->notifyGroup('Deposit contoh'));
        $item = PesanWa::latest('id')->first();
        $this->assertDatabaseCount('pesan_was', 3);
        $this->getJson(route('histori-pesan', ['channel' => $failed, 'state' => 'failed']))
            ->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.'.$failed.'.retry', true)
            ->assertJsonPath('rows.0.'.$sent.'.state', 'sent')->assertJsonPath('rows.0.'.$sent.'.retry', false);
        $url = route('histori.resend', $item);
        $this->postJson($url, ['channel' => $sent, 'attempt' => 1])->assertStatus(409);
        $payload = ['channel' => $failed, 'attempt' => 1, 'text' => 'override', 'target' => 'override'];
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('success', true)->assertJsonPath('row.'.$failed.'.attempts', 2)
            ->assertJsonPath('row.'.$sent.'.attempts', 1)->assertJsonPath('row.telegram.message_id', 29);
        $this->postJson($url, $payload)->assertStatus(409);
        Http::assertSentCount(3);
        $last = Http::recorded()->last()[0];
        $this->assertSame('Deposit contoh', $last['body'] ?? $last['text']);
        $this->assertSame($failed === 'telegram' ? '-42' : 'kas@g.us', $last['chat_id'] ?? $last['to']);
    }

    public function test_legacy_results_and_partial_success_survive_cleanup_appropriately(): void
    {
        $this->get(route('histori-pesan'))->assertOk()->assertSee('Histori notifikasi');
        $this->getJson(route('histori-pesan'))->assertJsonPath('rows.0.whatsapp.state', 'unknown')
            ->assertJsonPath('rows.1.whatsapp.state', 'sent')->assertJsonPath('rows.1.telegram', null);
        $item = PesanWa::record('Parsial', $this->group, 'kas@g.us', '-42');
        $item->finish('whatsapp', true);
        $item->finish('telegram', false);
        $this->deleteJson(route('histori.delete-sended'))->assertJsonPath('count', 1);
        $this->assertDatabaseHas('pesan_was', ['id' => $item->id, 'telegram_state' => 'failed']);
        $this->assertDatabaseHas('pesan_was', ['whatsapp_state' => 'unknown']);
    }

    public function test_retry_rejects_inactive_changed_unknown_in_progress_and_stale_attempts(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false], 403)]);
        $record = PesanWa::record('Uji', $this->group, null, '-42');
        $url = route('histori.resend', $record);
        $payload = ['channel' => 'telegram', 'attempt' => 1];
        $this->postJson($url, $payload)->assertStatus(409);
        $record->finish('telegram', null);
        $this->postJson($url, $payload)->assertStatus(409);
        $record->finish('telegram', false);
        $this->group->update(['notification_mode' => 'off']);
        $this->postJson($url, $payload)->assertStatus(409);
        $this->group->update(['notification_mode' => 'both', 'telegram_chat_id' => -55]);
        $this->postJson($url, $payload)->assertStatus(409);
        $this->group->update(['telegram_chat_id' => -42]);
        $this->postJson($url, $payload)->assertJsonPath('success', false)->assertJsonPath('row.telegram.attempts', 2);
        $this->postJson($url, $payload)->assertStatus(409);
        $this->postJson($url, ['channel' => 'both', 'attempt' => 2])->assertUnprocessable();
        Http::assertSentCount(1);
    }

    public function test_history_loads_incrementally_and_restricts_access(): void
    {
        for ($i = 0; $i < 27; $i++) {
            PesanWa::record('Nominal '.$i, $this->group, null, '-42');
        }
        $url = route('histori-pesan');
        $before = $this->getJson($url.'?search=Nominal')->assertJsonCount(25, 'rows')->json('before');
        $this->getJson($url.'?search=Nominal&before='.$before)->assertJsonCount(2, 'rows')->assertJsonPath('before', null);
        $this->actingAs(User::factory()->make(['id' => 3, 'role' => 'user', 'password' => 'password']));
        $this->getJson($url)->assertForbidden();
        $this->postJson(route('histori.resend', 1))->assertForbidden();
        $this->deleteJson(route('histori.delete-sended'))->assertForbidden();
    }
}
