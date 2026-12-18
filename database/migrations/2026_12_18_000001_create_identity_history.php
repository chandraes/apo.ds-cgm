<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identity_changes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('actor_id');
            $table->json('previous');
            $table->json('current');
            $table->timestamp('created_at');
            $table->boolean('confirmed_legacy')->nullable()->unique();
        });
        Schema::create('document_identities', function (Blueprint $table) {
            $table->string('document_type', 40);
            $table->unsignedBigInteger('document_id');
            $table->primary(['document_type', 'document_id']);
            $table->string('source', 16);
            $table->json('identity');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        if (DB::table('document_identities')->exists() || DB::table('identity_changes')->exists()) {
            throw new RuntimeException('Riwayat identitas tidak boleh dihapus melalui rollback.');
        }
        Schema::drop('document_identities');
        Schema::drop('identity_changes');
    }
};
