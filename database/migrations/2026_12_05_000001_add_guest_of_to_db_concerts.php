<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ゲスト出演：ほかのアーティストのライブ・ステージに出たライブは、そのメインアーティストの名前を入れる（フェスのアーティストのタブに出す）。
// 管理画面のライブの「ゲスト出演」をチェックすると入れられる。空ならゲスト出演ではない
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('db_concerts', function (Blueprint $table) {
            $table->string('guest_of')->nullable()->after('artist_id');
        });
    }

    public function down(): void
    {
        Schema::table('db_concerts', function (Blueprint $table) {
            $table->dropColumn('guest_of');
        });
    }
};
