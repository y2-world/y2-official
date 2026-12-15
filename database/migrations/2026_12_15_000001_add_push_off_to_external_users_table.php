<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 通知の設定：受け取らない通知の種類（ExternalUser::PUSH_TYPES のキー）。空なら全部受け取る
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('external_users', function (Blueprint $table) {
            $table->json('push_off')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('external_users', function (Blueprint $table) {
            $table->dropColumn('push_off');
        });
    }
};
