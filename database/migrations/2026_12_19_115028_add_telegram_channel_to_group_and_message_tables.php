<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('group_was', function (Blueprint $table) {
            $table->string('notification_mode', 16)->default('whatsapp');
            $table->bigInteger('telegram_chat_id')->nullable();
            $table->string('telegram_title')->nullable();
        });
        Schema::table('pesan_was', function (Blueprint $table) {
            $table->bigInteger('telegram_chat_id')->nullable();
            $table->boolean('telegram_status')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pesan_was', function (Blueprint $table) {
            $table->dropColumn(['telegram_chat_id', 'telegram_status']);
        });
        Schema::table('group_was', function (Blueprint $table) {
            $table->dropColumn(['notification_mode', 'telegram_chat_id', 'telegram_title']);
        });
    }
};
