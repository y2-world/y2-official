<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// マイページのお知らせ（MyPageNotices）のうち、見たら消えるものの「見た」印。
// key はお知らせの種類と対象（'first_listens:123' ＝ 参加記録 123 の First Listens）
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mypage_notice_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('external_user_id')->constrained('external_users')->cascadeOnDelete();
            $table->string('key', 80);
            $table->timestamps();
            $table->unique(['external_user_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mypage_notice_reads');
    }
};
