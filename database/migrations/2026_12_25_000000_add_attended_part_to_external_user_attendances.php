<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 参加予定で選んだ回（「1部」「2部」など。スケジュールの part）。公演日になったら、この回のセットリストを付ける（PlannedSetlistAttacher）
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('external_user_attendances', function (Blueprint $table) {
            $table->string('attended_part', 50)->nullable()->after('attended_date');
        });
    }

    public function down(): void
    {
        Schema::table('external_user_attendances', function (Blueprint $table) {
            $table->dropColumn('attended_part');
        });
    }
};
