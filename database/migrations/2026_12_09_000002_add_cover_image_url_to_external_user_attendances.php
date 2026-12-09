<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 投稿（参加記録）のカバー写真。客席から撮った写真を1枚、投稿ページの見出しの背景に出す
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('external_user_attendances', function (Blueprint $table) {
            $table->string('cover_image_url')->nullable()->after('rating');
        });
    }

    public function down(): void
    {
        Schema::table('external_user_attendances', function (Blueprint $table) {
            $table->dropColumn('cover_image_url');
        });
    }
};
