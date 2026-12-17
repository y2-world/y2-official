<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Yuki's Setlists のフェスの公演の投稿で、コーナー名のブロック（「櫻井和寿 × 小林武史」など）を選んだときのコーナー名。
// 同じ人のほかのブロックとは別の投稿にする（無ければその人のコーナー名でないブロック）
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('external_user_attendances', function (Blueprint $table) {
            $table->string('sl_label')->nullable()->after('sl_artist_id');
        });
    }

    public function down(): void
    {
        Schema::table('external_user_attendances', function (Blueprint $table) {
            $table->dropColumn('sl_label');
        });
    }
};
