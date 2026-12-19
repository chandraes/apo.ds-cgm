<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kanal Telegram untuk notifikasi grup, mengikuti skema Saind (codex/telegram-supergroup).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('group_was', function (Blueprint $table): void {
            $table->string('notification_mode', 16)->default('whatsapp');
            $table->bigInteger('telegram_chat_id')->nullable();
            $table->string('telegram_title')->nullable();
        });

        Schema::table('pesan_was', function (Blueprint $table): void {
            $table->string('category')->nullable();
            $table->string('whatsapp_title')->nullable();
            $table->string('telegram_title')->nullable();
            $table->bigInteger('telegram_chat_id')->nullable();
            $table->bigInteger('telegram_message_id')->nullable();
            foreach (['whatsapp', 'telegram'] as $channel) {
                $table->string($channel.'_state', 12)->nullable();
                $table->unsignedInteger($channel.'_attempts')->default(0);
                $table->timestamp($channel.'_at')->nullable();
            }
        });

        DB::table('pesan_was')->whereNull('whatsapp_state')->update([
            'whatsapp_state' => DB::raw("CASE WHEN status = 1 THEN 'sent' ELSE 'unknown' END"),
            'whatsapp_at' => DB::raw('updated_at'),
        ]);
        $groups = DB::table('group_was')->whereNotNull('nama_group')->where('nama_group', '!=', '')
            ->groupBy('nama_group')->havingRaw('COUNT(*) = 1')
            ->selectRaw('nama_group, MAX(untuk) as category')->get();
        foreach ($groups as $group) {
            DB::table('pesan_was')->where('tujuan', $group->nama_group)->whereNull('category')
                ->update(['category' => $group->category]);
        }

        Schema::create('telegram_groups', function (Blueprint $table): void {
            $table->bigInteger('chat_id')->primary();
            $table->string('title');
            $table->timestamps();
        });

        Schema::create('telegram_cursors', function (Blueprint $table): void {
            $table->string('bot_id', 24)->primary();
            $table->unsignedBigInteger('next_update')->default(0);
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('telegram_chat_migrations', function (Blueprint $table): void {
            $table->bigInteger('old_chat_id')->primary();
            $table->bigInteger('new_chat_id')->unique();
            $table->string('title');
            $table->string('source', 16);
            $table->timestamp('migrated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_chat_migrations');
        Schema::dropIfExists('telegram_cursors');
        Schema::dropIfExists('telegram_groups');
        Schema::table('pesan_was', function (Blueprint $table): void {
            $table->dropColumn(['category', 'whatsapp_title', 'telegram_title', 'telegram_chat_id', 'telegram_message_id',
                'whatsapp_state', 'whatsapp_attempts', 'whatsapp_at', 'telegram_state', 'telegram_attempts', 'telegram_at']);
        });
        Schema::table('group_was', function (Blueprint $table): void {
            $table->dropColumn(['notification_mode', 'telegram_chat_id', 'telegram_title']);
        });
    }
};
