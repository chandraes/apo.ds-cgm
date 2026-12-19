<?php

namespace Tests\Feature;

use App\Jobs\DeliverGroupNotification;
use App\Models\PesanWa;
use App\Models\User;
use App\Services\GroupNotification;
use App\Services\NotificationDelivery;
use App\Services\TelegramMessage;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

class NotificationQueueTest extends NotificationQueueTestCase
{
    private function runNext(string $channel): void
    {
        $job = Queue::connection('notifications')->pop('notifications-'.$channel);
        $this->assertNotNull($job);
        $job->fire();
    }

    /** @return array<string, mixed> */
    private function success(): array
    {
        return ['ok' => true, 'result' => ['message_id' => 9, 'chat' => ['id' => -42]]];
    }

    public function test_committed_transaction_dispatches_both_without_contacting_providers_and_rollback_dispatches_nothing(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response($this->success()), 'api.starsender.online/*' => Http::response(['success' => true])]);
        DB::beginTransaction();
        (new GroupNotification($this->group, 'rollback'))->recordBeforeCommit();
        DB::rollBack();
        $this->assertDatabaseCount('notification_jobs', 0);
        $this->assertDatabaseCount('pesan_was', 0);
        $notice = DB::transaction(fn () => (new GroupNotification($this->group, 'saldo rahasia'))->recordBeforeCommit());
        $notice->send();
        $this->assertDatabaseCount('notification_jobs', 2);
        Http::assertNothingSent();
        $this->assertStringNotContainsString('saldo rahasia', DB::table('notification_jobs')->value('payload'));
        $this->runNext('telegram');
        $this->assertDatabaseHas('pesan_was', ['whatsapp_state' => 'queued', 'telegram_state' => 'sent']);
        $this->runNext('wa');
        $this->assertDatabaseHas('pesan_was', ['whatsapp_state' => 'sent', 'telegram_state' => 'sent']);
        $this->assertDatabaseCount('notification_jobs', 0);
        Http::assertSentCount(2);
    }

    public function test_transient_rejection_has_three_delays_then_manual_retry_only_on_failed_channel(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response($this->success()), 'api.starsender.online/*' => Http::sequence()
            ->push(['success' => false], 503)->push(['success' => false], 503)->push(['success' => false], 503)
            ->push(['success' => false], 503)->push(['success' => true])]);
        $this->group->notifyGroup('uji');
        $this->runNext('telegram');
        $row = PesanWa::first();
        foreach ([60, 300, 900] as $delay) {
            $this->runNext('wa');
            $this->assertSame('retry', $row->refresh()->whatsapp_state);
            $this->assertSame(now()->timestamp + $delay, $row->whatsapp_next_at->timestamp);
            $this->assertNull(Queue::connection('notifications')->pop('notifications-wa'));
            $this->travel($delay)->seconds();
        }
        $this->runNext('wa');
        $this->assertSame('failed', $row->refresh()->whatsapp_state);
        $this->assertDatabaseCount('notification_jobs', 0);
        app(NotificationDelivery::class)->retry($row, 'whatsapp', 4);
        $this->runNext('wa');
        $this->assertDatabaseHas('pesan_was', ['whatsapp_state' => 'sent', 'whatsapp_attempts' => 5, 'telegram_attempts' => 1]);
        Http::assertSentCount(6);
    }

    public function test_split_message_resumes_only_rejected_part_and_obeys_retry_after(): void
    {
        $this->group->update(['notification_mode' => 'telegram']);
        $text = str_repeat('💡', 4096);
        $this->assertSame([$text], TelegramMessage::parts($text));
        $text .= 'extra';
        $parts = TelegramMessage::parts($text);
        $this->assertCount(2, $parts);
        $this->assertLessThanOrEqual(4096, mb_strlen($parts[0]));
        Http::fake(['api.telegram.org/*' => Http::sequence()->push($this->success())->push(['ok' => false, 'parameters' => ['retry_after' => 120]], 429)->push($this->success())]);
        $this->group->notifyGroup($text);
        $this->runNext('telegram');
        $this->travel(4)->seconds();
        $this->runNext('telegram');
        $this->assertDatabaseHas('pesan_was', ['telegram_state' => 'retry', 'telegram_part' => 2]);
        $this->travel(119)->seconds();
        $this->assertNull(Queue::connection('notifications')->pop('notifications-telegram'));
        $this->travel(1)->seconds();
        $this->runNext('telegram');
        $this->assertSame([$parts[0], $parts[1], $parts[1]], Http::recorded()->map(fn ($pair) => $pair[0]['text'])->all());
        $this->assertDatabaseHas('pesan_was', ['telegram_state' => 'sent', 'telegram_attempts' => 3]);
    }

    public function test_shared_destination_waits_and_preserves_order(): void
    {
        Http::fake(['*' => Http::response($this->success())]);
        $this->group->update(['notification_mode' => 'telegram']);
        $this->group->notifyGroup('first');
        $this->group->notifyGroup('second');
        $this->runNext('telegram');
        $this->runNext('telegram');
        Http::assertSentCount(1);
        $this->travel(4)->seconds();
        $this->runNext('telegram');
        Http::assertSentCount(2);
    }

    public function test_no_automatic_replay_after_timeout_or_permanent_failure(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'parameters' => ['migrate_to_chat_id' => -99]], 400),
            'api.starsender.online/*' => Http::failedConnection()]);
        $this->group->notifyGroup('uji');
        $this->runNext('wa');
        $this->runNext('telegram');
        $this->assertDatabaseHas('pesan_was', ['whatsapp_state' => 'unknown', 'telegram_state' => 'failed']);
        $this->assertStringContainsString('supergrup', PesanWa::first()->telegram_reason);
        $this->assertDatabaseCount('notification_jobs', 0);
    }

    public function test_disabled_and_remapped_destinations_are_cancelled_without_replay(): void
    {
        Http::fake();
        $this->group->notifyGroup('uji');
        $this->actingAs(User::factory()->make(['id' => 1, 'role' => 'admin', 'password' => 'password']));
        $this->patchJson(route('pengaturan.wa.mode', $this->group), ['mode' => 'whatsapp', 'previous' => 'both', 'wa_id' => 'kas@g.us', 'chat_id' => '-42'])->assertOk();
        $this->group->refresh()->update(['notification_mode' => 'both', 'nama_group' => 'new@g.us']);
        $this->runNext('telegram');
        $this->runNext('wa');
        $this->assertDatabaseHas('pesan_was', ['whatsapp_state' => 'cancelled', 'telegram_state' => 'cancelled']);
        Http::assertNothingSent();
    }

    public function test_stale_claim_after_worker_crash_is_not_replayed(): void
    {
        Http::fake();
        $this->group->update(['notification_mode' => 'telegram']);
        $this->group->notifyGroup('uji');
        $row = PesanWa::first();
        $row->update(['telegram_state' => 'sending', 'telegram_attempts' => 1, 'telegram_at' => now()]);
        $this->runNext('telegram');
        $this->assertDatabaseCount('notification_jobs', 1);
        $this->travel(91)->seconds();
        $this->runNext('telegram');
        $this->assertSame('unknown', $row->refresh()->telegram_state);
        Http::assertNothingSent();
    }

    public function test_review_requires_explicit_confirmation_and_preserves_previous_failure_without_replaying_telegram(): void
    {
        Http::fake(['api.starsender.online/*' => Http::response(['success' => true]), 'api.telegram.org/*' => Http::response($this->success())]);
        $this->actingAs(User::factory()->make(['id' => 1, 'role' => 'admin', 'password' => 'password']));
        $this->group->notifyGroup('private payload');
        $this->runNext('telegram');
        DB::table('notification_jobs')->where('queue', 'notifications-wa')->delete();
        $row = PesanWa::first();
        $row->update(['whatsapp_state' => 'unknown', 'whatsapp_attempts' => 2, 'whatsapp_reason' => 'Koneksi terputus.']);
        $url = route('histori.resend', $row);
        $data = ['channel' => 'whatsapp', 'attempt' => 2];
        $this->postJson($url, $data)->assertStatus(409);
        $data['decision'] = 'missing';
        $this->postJson($url, $data)->assertUnprocessable();
        $data['confirmed'] = 1;
        $this->postJson($url, ['attempt' => 1] + $data)->assertStatus(409);
        $this->postJson($url, $data)->assertOk()->assertJsonPath('row.whatsapp.state', 'queued');
        $this->postJson($url, $data)->assertStatus(409);
        $this->assertDatabaseCount('notification_jobs', 1);
        $this->runNext('wa');
        $this->assertDatabaseHas('pesan_was', ['whatsapp_attempts' => 3, 'whatsapp_state' => 'sent', 'telegram_attempts' => 1]);
        $this->getJson(route('histori.attempts', $row))->assertOk()->assertJsonCount(3)->assertJsonPath('0.http_status', 200)->assertJsonPath('1.decision', 'missing')->assertJsonPath('1.outcome', 'unknown')->assertDontSee('private payload');
        Http::assertSentCount(2);
    }

    public function test_timeout_is_sanitized_and_manual_receipt_does_not_send(): void
    {
        $this->actingAs(User::factory()->make(['id' => 1, 'role' => 'admin', 'password' => 'password']));
        $this->group->update(['notification_mode' => 'whatsapp']);
        Http::fake(fn ($request) => Create::rejectionFor(new ConnectException('secret key', $request->toPsrRequest(), null, ['errno' => 28])));
        $this->group->notifyGroup('test');
        $this->runNext('wa');
        $row = PesanWa::first();
        $this->assertDatabaseHas('notification_attempts', ['curl_errno' => 28, 'outcome' => 'unknown']);
        $this->assertStringNotContainsString('secret key', json_encode(DB::table('notification_attempts')->get()));
        $this->group->update(['nama_group' => 'new@g.us']);
        $url = route('histori.resend', $row);
        $data = ['channel' => 'whatsapp', 'attempt' => 1, 'confirmed' => 1];
        $this->postJson($url, $data + ['decision' => 'missing'])->assertStatus(409);
        $this->postJson($url, $data + ['decision' => 'received'])->assertOk()->assertJsonPath('row.whatsapp.state', 'sent');
        $this->assertDatabaseHas('notification_attempts', ['decision' => 'received', 'operator_id' => 1, 'outcome' => 'unknown']);
        $this->assertDatabaseCount('notification_jobs', 0);
    }

    public function test_dns_failure_retries_without_storing_sensitive_transport_details(): void
    {
        $this->group->update(['notification_mode' => 'whatsapp']);
        Http::fake(fn ($request) => Create::rejectionFor(new ConnectException('secret key', $request->toPsrRequest(), null, ['errno' => 6])));
        $this->group->notifyGroup('test');
        $this->runNext('wa');
        $this->assertDatabaseHas('notification_attempts', ['curl_errno' => 6, 'outcome' => 'failed']);
        $this->assertDatabaseHas('pesan_was', ['whatsapp_state' => 'retry', 'whatsapp_attempts' => 1]);
        $this->assertDatabaseCount('notification_jobs', 1);
    }

    public function test_worker_limits_internal_exceptions_and_does_not_retry_a_terminal_job(): void
    {
        Http::fake();
        $this->group->update(['notification_mode' => 'whatsapp']);
        $this->group->notifyGroup('invoice');
        DB::statement("CREATE TRIGGER refuse_claim BEFORE UPDATE ON pesan_was WHEN NEW.whatsapp_state='sending' BEGIN SELECT RAISE(ABORT, 'claim error'); END");
        $worker = app('queue.worker');
        foreach ([10, 30] as $seconds) {
            $worker->runNextJob('notifications', 'notifications-wa', new WorkerOptions(sleep: 0));
            $this->assertDatabaseHas('notification_jobs', ['available_at' => now()->timestamp + $seconds]);
            $this->travel($seconds)->seconds();
        }
        $worker->runNextJob('notifications', 'notifications-wa', new WorkerOptions(sleep: 0));
        $this->assertDatabaseCount('notification_jobs', 0);
        $this->assertDatabaseHas('pesan_was', ['whatsapp_state' => 'failed', 'whatsapp_attempts' => 1]);
        $this->assertDatabaseHas('notification_attempts', ['outcome' => 'failed', 'http_status' => null]);
        Http::assertNothingSent();
    }

    public function test_legitimate_waits_can_exceed_worker_attempt_limit_without_sending_twice(): void
    {
        Http::fake(['*' => Http::response($this->success())]);
        $this->group->update(['notification_mode' => 'telegram']);
        $this->group->notifyGroup('message');
        $row = PesanWa::first();
        $worker = app('queue.worker');
        for ($i = 0; $i < 5; $i++) {
            $row->update(['telegram_next_at' => now()->addSeconds(4)]);
            $worker->runNextJob('notifications', 'notifications-telegram', new WorkerOptions(sleep: 0));
            $this->travel(4)->seconds();
        }
        Http::assertNothingSent();
        $this->runNext('telegram');
        $this->assertSame('sent', $row->refresh()->telegram_state);
        Http::assertSentCount(1);
    }

    public function test_second_worker_during_provider_call_and_late_failure_cannot_replay_or_overwrite_success(): void
    {
        $this->group->update(['notification_mode' => 'whatsapp']);
        $this->group->notifyGroup('message');
        $duplicate = new DeliverGroupNotification(PesanWa::first()->id, 'whatsapp', 0);
        Queue::connection('notifications')->push($duplicate, '', 'notifications-wa');
        Http::fake(function () {
            $this->runNext('wa');

            return Http::response(['success' => true]);
        });
        $this->runNext('wa');
        $duplicate->failed(new \RuntimeException('stale'));
        $this->travel(91)->seconds();
        $this->runNext('wa');
        Http::assertSentCount(1);
        $this->assertDatabaseHas('pesan_was', ['whatsapp_state' => 'sent', 'whatsapp_attempts' => 1]);
        $this->assertDatabaseCount('notification_attempts', 1);
    }

    public function test_remapping_during_an_http_request_prevents_the_next_part_from_being_scheduled(): void
    {
        $this->group->update(['notification_mode' => 'telegram']);
        Http::fake(function () {
            $this->group->update(['telegram_chat_id' => -43]);

            return Http::response($this->success());
        });
        $this->group->notifyGroup(str_repeat('a', 4200));
        $this->runNext('telegram');
        $this->assertDatabaseHas('pesan_was', ['telegram_state' => 'cancelled', 'telegram_chat_id' => -42]);
        $this->assertDatabaseHas('notification_attempts', ['part' => 1, 'outcome' => 'sent']);
        $this->assertDatabaseCount('notification_jobs', 0);
        Http::assertSentCount(1);
    }

    public function test_unavailable_attempt_history_after_provider_acceptance_cannot_trigger_a_second_send(): void
    {
        $this->group->update(['notification_mode' => 'whatsapp']);
        Http::fake(['*' => Http::response(['success' => true])]);
        $this->group->notifyGroup('invoice');
        DB::statement("CREATE TRIGGER refuse_history BEFORE INSERT ON notification_attempts BEGIN SELECT RAISE(ABORT, 'history error'); END");
        foreach ([0, 10, 71] as $seconds) {
            $this->travel($seconds)->seconds();
            app('queue.worker')->runNextJob('notifications', 'notifications-wa', new WorkerOptions(sleep: 0));
        }
        $this->assertDatabaseHas('pesan_was', ['whatsapp_state' => 'unknown', 'whatsapp_attempts' => 1]);
        $this->assertDatabaseCount('notification_jobs', 0);
        Http::assertSentCount(1);
    }
}
