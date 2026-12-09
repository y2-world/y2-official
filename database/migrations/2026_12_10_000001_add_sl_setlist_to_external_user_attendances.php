<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Database にライブが無い公演の投稿（Yuki 本人）：Yuki's Setlists の公演を直接指す。セトリは Yuki's Setlists のデータから出す。
// sl_artist_id はフェスのときの出演者（そのステージの曲を出す）。単独のライブは公演のアーティスト。
// Yuki's Setlists は取り込み直しで公演を消して作り直すことがあるので、公演が消えても投稿（コメント・写真）は消さず、つながりだけ外す
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('external_user_attendances', function (Blueprint $table) {
            $table->foreignId('sl_setlist_id')->nullable()->after('user_concert_id')->constrained('sl_setlists')->nullOnDelete();
            $table->foreignId('sl_artist_id')->nullable()->after('sl_setlist_id')->constrained('artists')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('external_user_attendances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sl_artist_id');
            $table->dropConstrainedForeignId('sl_setlist_id');
        });
    }
};
