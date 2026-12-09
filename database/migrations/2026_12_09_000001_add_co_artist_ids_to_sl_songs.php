<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Yuki's Setlists の曲の「一緒に歌った人」。artist_id に1人、2人以上で歌った曲は残りの人をここに（鈴木亜美と後藤真希のふたりのステージの曲など）
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sl_songs', function (Blueprint $table) {
            $table->json('co_artist_ids')->nullable()->after('artist_id');
        });
    }

    public function down(): void
    {
        Schema::table('sl_songs', function (Blueprint $table) {
            $table->dropColumn('co_artist_ids');
        });
    }
};
