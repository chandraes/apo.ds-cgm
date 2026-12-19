<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\NotificationMonitor;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class NotificationMonitorTest extends NotificationQueueTestCase
{
    public function test_listener_reports_only_recent_polls_for_current_bot_to_admin(): void
    {
        $url = route('pengaturan.wa.monitor');
        $this->actingAs(User::factory()->make(['password' => 'password', 'id' => 1, 'role' => 'admin']));
        $monitor = app(NotificationMonitor::class);
        $this->getJson($url)->assertJsonPath('listener.state', 'unknown');
        $monitor->listenerPulse(true);
        $this->getJson($url)->assertJsonPath('listener.state', 'active')->assertDontSee('123:fake');
        $this->travel(60)->seconds();
        $this->getJson($url)->assertJsonPath('listener.state', 'stale');
        $monitor->listenerPulse(false);
        $this->getJson($url)->assertJsonPath('listener.state', 'error');
        config(['services.telegram.token' => '456:other']);
        $this->getJson($url)->assertJsonPath('listener.state', 'unknown');
        config(['services.telegram.token' => null]);
        $this->getJson($url)->assertJsonPath('listener.state', 'unconfigured');
    }

    public function test_idle_worker_pulse_expires_per_channel_and_other_connections_are_ignored(): void
    {
        $this->actingAs(User::factory()->make(['password' => 'password', 'id' => 1, 'role' => 'admin']));
        $url = route('pengaturan.wa.monitor');
        event(new Looping('notifications', 'notifications-wa'));
        event(new Looping('other', 'notifications-telegram'));
        $this->getJson($url)->assertOk()->assertJsonPath('channels.whatsapp.active', true)
            ->assertJsonPath('channels.telegram.active', false);
        $this->travel(61)->seconds();
        event(new Looping('notifications', 'notifications-telegram'));
        $this->getJson($url)->assertJsonPath('channels.whatsapp.active', false)
            ->assertJsonPath('channels.telegram.active', true)->assertJsonPath('channels.whatsapp.heartbeat_age', 61);
        $this->actingAs(User::factory()->make(['password' => 'password', 'id' => 2, 'role' => 'user']));
        $this->getJson($url)->assertForbidden();
    }

    public function test_snapshot_excludes_scheduled_jobs_from_delay_and_never_returns_message_data(): void
    {
        $this->actingAs(User::factory()->make(['password' => 'password', 'id' => 1, 'role' => 'admin']));
        Http::fake();
        $this->group->notifyGroup('private payload');
        DB::table('notification_jobs')->where('queue', 'notifications-telegram')->update(['available_at' => now()->timestamp + 90]);
        $this->travel(65)->seconds();
        $this->getJson(route('pengaturan.wa.monitor'))->assertOk()->assertJsonPath('channels.whatsapp.oldest_ready', 65)
            ->assertJsonPath('channels.telegram.oldest_ready', null)->assertJsonPath('channels.telegram.delayed', 1)
            ->assertJsonPath('channels.telegram.pending', 1)->assertDontSee('private payload')->assertDontSee('kas@g.us');
        Http::assertNothingSent();
    }

    public function test_alerts_count_unresolved_group_messages_and_exclude_old_imports(): void
    {
        $this->actingAs(User::factory()->make(['password' => 'password', 'id' => 1, 'role' => 'admin']));
        foreach ([['failed', 1, 0], ['failed', 1, 90000], ['sending', 1, 95], ['unknown', 1, 5], ['unknown', 0, 10]] as [$state,$attempts,$age]) {
            DB::table('pesan_was')->insert(['category' => 'kas-besar', 'tujuan' => 'kas@g.us', 'pesan' => 'fixture', 'status' => 0, 'whatsapp_state' => $state, 'whatsapp_attempts' => $attempts, 'whatsapp_at' => now()->subSeconds($age)]);
        }
        $this->getJson(route('pengaturan.wa.monitor'))->assertOk()->assertJsonPath('channels.whatsapp.unknown', 1)
            ->assertJsonPath('channels.whatsapp.stalled', 1)->assertJsonPath('channels.whatsapp.failed_today', 1);
    }
}
