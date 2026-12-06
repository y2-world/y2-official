<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// フェス：イベント（type 2）のうちフェスのもの。管理画面のライブで「イベント」を選ぶと出るチェックボックスで入れる。
// 今あるライブは全部チェックありで始める（フェスでないイベントは後から外す）
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('db_concerts', function (Blueprint $table) {
            $table->boolean('fes')->default(true)->after('guest_of');
        });
    }

    public function down(): void
    {
        Schema::table('db_concerts', function (Blueprint $table) {
            $table->dropColumn('fes');
        });
    }
};
