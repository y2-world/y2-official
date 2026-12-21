<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// イベントの出演順に、タブのパターン（共演コーナーなど。絢香×コブクロ）も1行として入れられるようにする。
// db_setlist_id が空ならアーティスト（ライブ）、入っていればそのライブのタブのパターン
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fes_lineup_orders', function (Blueprint $table) {
            $table->foreignId('db_setlist_id')->nullable()->after('db_concert_id')->constrained('db_setlists')->cascadeOnDelete();
            $table->dropUnique(['fes_key', 'date', 'db_concert_id']);
            $table->unique(['fes_key', 'date', 'db_concert_id', 'db_setlist_id']);
        });
    }

    public function down(): void
    {
        Schema::table('fes_lineup_orders', function (Blueprint $table) {
            $table->dropUnique(['fes_key', 'date', 'db_concert_id', 'db_setlist_id']);
            $table->dropConstrainedForeignId('db_setlist_id');
            $table->unique(['fes_key', 'date', 'db_concert_id']);
        });
    }
};
