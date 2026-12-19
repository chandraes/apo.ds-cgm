<?php

namespace App\Services;

use App\Jobs\DeliverGroupNotification;
use App\Models\PesanWa;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class NotificationMonitor
{
    private const PULSE_INTERVAL = 10;

    private const STALE_AFTER = 60;

    /** @var array<string, int> */
    private array $lastWrite = [];

    private function listenerKey(): string
    {
        return 'cgm:telegram-listener:'.TelegramSender::botId();
    }

    public function listenerPulse(bool $successful): void
    {
        try {
            Cache::put($this->listenerKey(), ['at' => now()->timestamp, 'success' => $successful], 86400);
        } catch (Throwable $error) {
            Log::warning('Status listener Telegram gagal disimpan.', ['type' => $error::class]);
        }
    }

    public function pulse(Looping $event): void
    {
        if ($event->connectionName !== DeliverGroupNotification::CONNECTION) {
            return;
        }

        $now = now()->timestamp;
        foreach (array_intersect(DeliverGroupNotification::QUEUES, explode(',', (string) $event->queue)) as $queue) {
            if ($now - ($this->lastWrite[$queue] ?? 0) < self::PULSE_INTERVAL) {
                continue;
            }
            $this->lastWrite[$queue] = $now;
            try {
                Cache::put('cgm:worker:'.$queue, $now, 86400);
            } catch (Throwable $error) {
                Log::warning('Aktivitas worker tidak dapat dicatat.', ['queue' => $queue, 'type' => $error::class]);
            }
        }
    }

    /** @return array<string, mixed> */
    public function snapshot(): array
    {
        $now = now();
        $result = ['enabled' => (bool) config('queue.group_notifications'), 'checked_at' => $now->format('H:i:s'), 'channels' => []];
        $listener = Cache::get($this->listenerKey());
        $age = $listener ? max(0, $now->timestamp - $listener['at']) : null;
        $result['listener'] = [
            'heartbeat_age' => $age,
            'state' => match (true) {
                blank(config('services.telegram.token')) => 'unconfigured',
                $age === null => 'unknown',
                $age >= self::STALE_AFTER => 'stale',
                ! $listener['success'] => 'error',
                default => 'active',
            },
        ];
        $jobs = DB::table('notification_jobs')->whereIn('queue', array_values(DeliverGroupNotification::QUEUES))
            ->select('queue')->selectRaw('COUNT(*) AS total, SUM(CASE WHEN reserved_at IS NULL AND available_at > ? THEN 1 ELSE 0 END) AS scheduled_count, MIN(CASE WHEN reserved_at IS NULL AND available_at <= ? THEN available_at END) AS oldest', [$now->timestamp, $now->timestamp])
            ->groupBy('queue')->get()->keyBy('queue');
        foreach (DeliverGroupNotification::QUEUES as $channel => $queue) {
            $last = Cache::get('cgm:worker:'.$queue);
            $age = $last === null ? null : max(0, $now->timestamp - (int) $last);
            $job = $jobs->get($queue);
            $state = $channel.'_state';
            $at = $channel.'_at';
            $counts = PesanWa::whereNotNull('category')->where($channel.'_attempts', '>', 0)
                ->whereIn($state, ['failed', 'unknown', 'sending'])
                ->selectRaw("COUNT(CASE WHEN {$state}='failed' AND {$at} >= ? THEN 1 END) AS failed,
                    COUNT(CASE WHEN {$state}='unknown' THEN 1 END) AS unresolved,
                    COUNT(CASE WHEN {$state}='sending' AND {$at} <= ? THEN 1 END) AS stalled",
                    [$now->copy()->startOfDay(), $now->copy()->subSeconds(config('queue.connections.notifications.retry_after'))])->first();
            $result['channels'][$channel] = [
                'active' => $age !== null && $age < self::STALE_AFTER,
                'heartbeat_age' => $age,
                'pending' => (int) ($job->total ?? 0),
                'delayed' => (int) ($job->scheduled_count ?? 0),
                'oldest_ready' => $job?->oldest !== null ? max(0, $now->timestamp - $job->oldest) : null,
                'stalled' => (int) $counts->stalled,
                'failed_today' => (int) $counts->failed,
                'unknown' => (int) $counts->unresolved,
            ];
        }

        return $result;
    }
}
