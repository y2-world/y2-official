<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// ゲスト出演のチェックを列で持つ（メインアーティストの名前が空のゲスト出演もあるため）。
// 今までのゲスト出演（メインアーティストの名前が入っているもの）はチェックありにする
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('db_concerts', function (Blueprint $table) {
            $table->boolean('is_guest')->default(false)->after('artist_id');
        });
        DB::table('db_concerts')->whereNotNull('guest_of')->where('guest_of', '<>', '')->update(['is_guest' => true]);
    }

    public function down(): void
    {
        Schema::table('db_concerts', function (Blueprint $table) {
            $table->dropColumn('is_guest');
        });
    }
};
