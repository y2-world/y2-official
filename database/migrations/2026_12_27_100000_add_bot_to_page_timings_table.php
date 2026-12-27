<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// page_timings に、ロボット（検索エンジンなど）が開いたときの印を足す。人が開いたときの速さだけで集計できるようにするため
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('page_timings', function (Blueprint $table) {
            $table->boolean('bot')->default(false)->after('viewer'); // User-Agent がロボット、またはブラウザを自動で動かしている（navigator.webdriver）
        });
    }

    public function down(): void
    {
        Schema::table('page_timings', function (Blueprint $table) {
            $table->dropColumn('bot');
        });
    }
};
