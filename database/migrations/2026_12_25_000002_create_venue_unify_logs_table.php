<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 会場名の統合の記録（会場の別名の「統合済み」タブ）
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('venue_unify_logs', function (Blueprint $table) {
            $table->id();
            $table->string('target');          // 統合先の会場名
            $table->json('names');             // 書き換えた表記
            $table->unsignedInteger('changed')->default(0); // 書き換えた件数
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('venue_unify_logs');
    }
};
