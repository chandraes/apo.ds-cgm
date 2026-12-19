<?php

namespace Tests\Feature;

use App\Models\GroupWa;
use App\Models\PesanWa;
use App\Models\User;
use App\Services\CompanyIdentity;
use App\Services\TelegramSender;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TelegramNotificationTest extends TestCase
{
    use DatabaseTransactions;

    private const CHAT = '-1001234567890';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.starsender.key' => 'fake', 'services.telegram.token' => '123:abc_DEF-9']);
    }

    private function group(string $mode, ?string $chat = self::CHAT): GroupWa
    {
        return GroupWa::create(['untuk' => 'uji-'.$mode, 'nama_group' => '120@g.us', 'group_id' => 'WA Uji',
            'notification_mode' => $mode, 'telegram_chat_id' => $chat, 'telegram_title' => 'TG Uji']);
    }

    private static function sent(string $chat = self::CHAT): array
    {
        return ['ok' => true, 'result' => ['message_id' => 7, 'chat' => ['id' => (int) $chat]]];
    }

    public function test_formats_whatsapp_bold_as_escaped_telegram_html_and_splits_long_text(): void
    {
        $this->assertSame("<b>Rp. 1.000</b>\na &lt;b&gt; &amp; *x\ny*", TelegramSender::html("*Rp. 1.000*\na <b> & *x\ny*"));

        $parts = TelegramSender::parts(str_repeat(str_repeat('a', 99)."\n", 60));
        $this->assertCount(2, $parts);
        $this->assertStringStartsWith("[1/2]\n", $parts[0]);
        $this->assertStringEndsWith("\n", $parts[0]);
        $this->assertSame(6000, mb_strlen(implode('', $parts)) - 12);
    }

    public function test_whatsapp_mode_keeps_the_existing_behaviour(): void
    {
        Http::fake(['api.starsender.online/*' => Http::response(['success' => true])]);

        $this->assertTrue($this->group('whatsapp')->sendWa('120@g.us', 'Halo'));

        Http::assertSentCount(1);
        $this->assertDatabaseHas('pesan_was', ['tujuan' => '120@g.us', 'status' => 1, 'telegram_chat_id' => null, 'telegram_status' => null]);
    }

    public function test_both_mode_sends_to_each_channel_and_records_their_status(): void
    {
        Http::fake([
            'api.starsender.online/*' => Http::response(['success' => true]),
            'api.telegram.org/*' => Http::response(self::sent()),
        ]);

        $this->assertTrue($this->group('both')->sendWa('120@g.us', '*Masuk*'));

        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.telegram.org/bot123:abc_DEF-9/sendMessage'
            && $request['chat_id'] === self::CHAT && $request['parse_mode'] === 'HTML' && str_contains($request['text'], '<b>Masuk</b>'));
        $this->assertDatabaseHas('pesan_was', ['tujuan' => '120@g.us', 'status' => 1, 'telegram_chat_id' => self::CHAT, 'telegram_status' => 1]);
    }

    public function test_missing_token_fails_telegram_without_any_request(): void
    {
        config(['services.telegram.token' => '']);
        Http::fake();

        $this->assertFalse($this->group('telegram')->sendWa('120@g.us', 'Halo'));

        Http::assertNothingSent();
        $this->assertDatabaseHas('pesan_was', ['tujuan' => '', 'status' => 1, 'telegram_status' => 0]);
    }

    public function test_follows_a_group_that_became_a_supergroup(): void
    {
        $new = '-1009999999999';
        Http::fake(['api.telegram.org/*' => Http::sequence()
            ->push(['ok' => false, 'error_code' => 400, 'parameters' => ['migrate_to_chat_id' => (int) $new]], 400)
            ->push(self::sent($new))]);
        $group = $this->group('telegram', '-123');

        $this->assertTrue($group->sendWa('120@g.us', 'Halo'));

        $this->assertSame($new, (string) $group->fresh()->telegram_chat_id);
        $this->assertDatabaseHas('pesan_was', ['telegram_chat_id' => $new, 'telegram_status' => 1]);
    }

    public function test_settings_validate_chat_and_store_the_group_title(): void
    {
        $this->actingAs(new User(['role' => 'admin', 'name' => 'Admin']));
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['id' => (int) self::CHAT, 'type' => 'supergroup', 'title' => 'Kas Besar TG']])]);
        $group = $this->group('whatsapp', null);
        $url = route('pengaturan.wa.telegram', $group);

        $this->patchJson($url, ['chat_id' => '12345'])->assertUnprocessable()->assertJsonValidationErrors('chat_id');
        Http::assertNothingSent();

        $this->patchJson($url, ['chat_id' => self::CHAT])->assertOk()->assertJson(['title' => 'Kas Besar TG', 'chat_id' => self::CHAT]);
        $this->assertDatabaseHas('group_was', ['id' => $group->id, 'notification_mode' => 'whatsapp', 'telegram_chat_id' => self::CHAT, 'telegram_title' => 'Kas Besar TG']);
    }

    public function test_mode_switch_requires_a_mapped_channel_and_the_current_mode(): void
    {
        $this->actingAs(new User(['role' => 'admin', 'name' => 'Admin']));
        $unmapped = $this->group('whatsapp', null);
        $this->patchJson(route('pengaturan.wa.mode', $unmapped), ['mode' => 'both', 'previous' => 'whatsapp'])->assertJsonValidationErrors('mode');

        $group = $this->group('whatsapp');
        $url = route('pengaturan.wa.mode', $group);
        $this->patchJson($url, ['mode' => 'both', 'previous' => 'telegram'])->assertConflict();
        $this->patchJson($url, ['mode' => 'both', 'previous' => 'whatsapp'])->assertOk()->assertJson(['mode' => 'both']);
        $this->patchJson($url, ['mode' => 'off', 'previous' => 'both'])->assertOk();

        Http::fake();
        $this->assertTrue($group->fresh()->sendWa('120@g.us', 'Halo'));
        Http::assertNothingSent();
        $this->assertDatabaseMissing('pesan_was', ['pesan' => '*'.CompanyIdentity::current()['app_singkatan']."*\nHalo"]);
    }

    public function test_history_lists_channel_states_and_resends_only_the_failed_channel(): void
    {
        $this->actingAs(new User(['role' => 'admin', 'name' => 'Admin']));
        Http::fake(['api.telegram.org/*' => Http::response(self::sent())]);
        $this->group('both');
        $message = PesanWa::create(['pesan' => 'Halo uji histori', 'tujuan' => '120@g.us', 'status' => 1, 'telegram_chat_id' => self::CHAT, 'telegram_status' => false]);

        $this->getJson(route('histori-pesan', ['channel' => 'telegram', 'state' => 'failed', 'search' => 'uji histori']))->assertOk()
            ->assertJsonPath('rows.0.id', $message->id)
            ->assertJsonPath('rows.0.whatsapp.state', 'sent')
            ->assertJsonPath('rows.0.telegram', ['state' => 'failed', 'at' => $message->updated_at->format('d/m/Y H:i:s'), 'title' => 'TG Uji', 'target' => self::CHAT, 'retry' => true]);

        $this->postJson(route('histori.resend', $message), ['channel' => 'whatsapp'])->assertConflict();
        $this->postJson(route('histori.resend', $message), ['channel' => 'telegram'])->assertOk()
            ->assertJsonPath('success', true)->assertJsonPath('row.telegram.state', 'sent');

        Http::assertSentCount(1);
        $this->assertTrue($message->fresh()->telegram_status);
    }
}
