<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ページを開いたときにブラウザが測った時間（実際の表示の速さを見るため。PageTimingController）
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('page_timings', function (Blueprint $table) {
            $table->id();
            $table->string('path', 300);              // ページのパス（? 以降は残さない）
            $table->string('viewer', 10);             // yuki / member / guest
            $table->string('nav_type', 20)->nullable(); // navigate / reload / back_forward
            $table->unsignedInteger('ttfb');          // 開き始めてから最初の1バイトまで（ms）
            $table->unsignedInteger('download');      // 受け取りにかかった時間（ms）
            $table->unsignedInteger('dom')->nullable();  // 開き始めてから DOMContentLoaded まで（ms）
            $table->unsignedInteger('load')->nullable(); // 開き始めてから load まで（ms）
            $table->unsignedInteger('bytes')->nullable(); // 受け取った HTML の大きさ（圧縮後）
            $table->unsignedInteger('app_ms')->nullable(); // サーバーの中の時間（Server-Timing。Yuki のときだけ）
            $table->unsignedInteger('db_ms')->nullable();
            $table->unsignedInteger('queries')->nullable();
            $table->timestamp('created_at')->nullable()->index();
            $table->index('path');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_timings');
    }
};
