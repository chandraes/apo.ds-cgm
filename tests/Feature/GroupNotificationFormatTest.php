<?php

namespace Tests\Feature;

use App\Models\PesanWa;
use App\Services\TelegramSender;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

class GroupNotificationFormatTest extends NotificationQueueTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_09_08_122734_create_settings_table.php'))->up();
        config(['queue.group_notifications' => false, 'app.name' => 'CGM Uji']);
    }

    public function test_whatsapp_bold_becomes_escaped_telegram_html(): void
    {
        $this->assertSame("<b>Rp. 1.000</b>\na &lt;b&gt; &amp; *x\ny*", TelegramSender::html("*Rp. 1.000*\na <b> & *x\ny*"));
    }

    public function test_legacy_send_wa_prefixes_identity_and_follows_the_group_mode(): void
    {
        Http::fake([
            'api.starsender.online/*' => Http::response(['success' => true]),
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 5, 'chat' => ['id' => -42]]]),
        ]);

        $this->group->update(['notification_mode' => 'whatsapp']);
        $this->assertTrue($this->group->sendWa('kas@g.us', '*Masuk*'));
        Http::assertSentCount(1);

        $this->group->update(['notification_mode' => 'both']);
        $this->assertTrue($this->group->sendWa('kas@g.us', '*Masuk*'));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/sendMessage') && $request['parse_mode'] === 'HTML'
            && $request['text'] === "<b>CGM Uji</b>\n<b>Masuk</b>");
        $this->assertSame(2, PesanWa::where('pesan', "*CGM Uji*\n*Masuk*")->where('whatsapp_state', 'sent')->count());
        $this->assertDatabaseHas('pesan_was', ['category' => 'kas-besar', 'telegram_state' => 'sent', 'telegram_message_id' => 5]);

        $this->group->update(['notification_mode' => 'off']);
        $this->assertTrue($this->group->sendWa('kas@g.us', 'Diam'));
        Http::assertSentCount(3);
        $this->assertDatabaseMissing('pesan_was', ['pesan' => "*CGM Uji*\nDiam"]);
    }
}
