<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Antrean notifikasi grup (koneksi `notifications`), mengikuti skema Saind.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_jobs', function (Blueprint $table): void {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });

        Schema::create('notification_limits', function (Blueprint $table): void {
            $table->string('destination')->primary();
            $table->unsignedBigInteger('available_at')->default(0);
        });

        Schema::table('pesan_was', function (Blueprint $table): void {
            foreach (['whatsapp', 'telegram'] as $channel) {
                $table->timestamp($channel.'_next_at')->nullable();
                $table->string($channel.'_reason')->nullable();
            }
            $table->unsignedInteger('telegram_part')->default(1);
            $table->unsignedInteger('telegram_parts')->default(1);
            $table->index(['telegram_chat_id', 'telegram_state', 'id'], 'telegram_delivery_order');
        });

        Schema::create('notification_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pesan_wa_id')->constrained('pesan_was')->cascadeOnDelete();
            $table->string('channel', 12);
            $table->unsignedInteger('attempt');
            $table->unsignedInteger('part')->nullable();
            $table->string('outcome', 12);
            $table->timestamp('attempted_at')->nullable();
            $table->string('reason')->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedSmallInteger('curl_errno')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('decision', 16)->nullable();
            $table->unsignedBigInteger('operator_id')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->unique(['pesan_wa_id', 'channel', 'attempt']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_attempts');
        Schema::table('pesan_was', function (Blueprint $table): void {
            $table->dropIndex('telegram_delivery_order');
            $table->dropColumn(['whatsapp_next_at', 'whatsapp_reason', 'telegram_next_at', 'telegram_reason', 'telegram_part', 'telegram_parts']);
        });
        Schema::dropIfExists('notification_limits');
        Schema::dropIfExists('notification_jobs');
    }
};
