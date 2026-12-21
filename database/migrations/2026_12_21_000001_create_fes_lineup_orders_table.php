<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// フェスの出演順（日ごと）。フェスはアーティストごとに別のライブなので、フェス（FesLineup::key）・日付・ライブ → 何番目 で持つ
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fes_lineup_orders', function (Blueprint $table) {
            $table->id();
            $table->string('fes_key');
            $table->date('date');
            $table->foreignId('db_concert_id')->constrained('db_concerts')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->timestamps();
            $table->unique(['fes_key', 'date', 'db_concert_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fes_lineup_orders');
    }
};
