<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Venue Map の「ライブ以外で行った場所」。地図のパネルのチェックで付け外しする。
// place は都道府県のコード（'13' など）か、世界地図の国（'world:US' など。ISO の2文字）
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visited_places', function (Blueprint $table) {
            $table->id();
            $table->foreignId('external_user_id')->constrained('external_users')->cascadeOnDelete();
            $table->string('place', 40);
            $table->timestamps();
            $table->unique(['external_user_id', 'place']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visited_places');
    }
};
