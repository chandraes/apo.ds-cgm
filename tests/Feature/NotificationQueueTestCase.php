<?php

namespace Tests\Feature;

use App\Models\GroupWa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

abstract class NotificationQueueTestCase extends TestCase
{
    protected GroupWa $group;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array', 'queue.group_notifications' => true, 'services.telegram.token' => '123:fake', 'services.starsender.key' => 'fake']);
        DB::purge('sqlite');
        foreach (['2023_11_12_190653_create_group_was_table', '2023_11_20_135130_add_group_id_column_to_group_was_table',
            '2023_12_16_103030_create_pesan_was_table', '2026_12_19_121747_add_telegram_channels_to_notifications',
            '2026_12_19_121748_create_notification_queue_tables'] as $migration) {
            (require database_path('migrations/'.$migration.'.php'))->up();
        }
        $this->group = GroupWa::create(['untuk' => 'kas-besar', 'nama_group' => 'kas@g.us', 'telegram_chat_id' => -42, 'notification_mode' => 'both']);
        $this->freezeTime();
        Http::preventStrayRequests();
    }
}
