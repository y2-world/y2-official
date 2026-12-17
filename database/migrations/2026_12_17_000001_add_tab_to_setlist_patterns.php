<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// パターンのタブ：フェスの共演コーナーなど、本編とは別に見せる同じ公演の一部。
// tab_artist_id（既存のアーティスト。公式は artists、マイページは user_artists）か tab_label（表示だけの名前）のどちらかが入っていればタブのパターン。
// タブの名前は tab_label、無ければアーティスト名
return new class extends Migration
{
    public function up(): void
    {
        foreach (['db_setlists', 'user_setlists'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->unsignedBigInteger('tab_artist_id')->nullable();
                $t->string('tab_label')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['db_setlists', 'user_setlists'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropColumn(['tab_artist_id', 'tab_label']);
            });
        }
    }
};
