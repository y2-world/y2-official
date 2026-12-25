<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 曲ごとの「別に数える表記」（セトリの別表記のうち、スタンプ帳・何年ぶりなどを別の曲のように数えるもの。例：I'll be の I’LL BE）
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('db_songs', function (Blueprint $table) {
            $table->json('separate_titles')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('db_songs', function (Blueprint $table) {
            $table->dropColumn('separate_titles');
        });
    }
};
