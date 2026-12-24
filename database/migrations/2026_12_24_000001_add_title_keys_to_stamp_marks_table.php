<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// スタンプ（曲）ごとに選んだバージョン（複数。"single" / "album-{id}" / "live-…"、元の曲名は ""）。
// テーマで絞り込んだとき、盤の表記がこのどれかなら枠を付ける。タイトルに出すのはこれまでどおり title_key
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stamp_marks', function (Blueprint $table) {
            $table->json('title_keys')->nullable()->after('title_key');
        });
    }

    public function down(): void
    {
        Schema::table('stamp_marks', function (Blueprint $table) {
            $table->dropColumn('title_keys');
        });
    }
};
