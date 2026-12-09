<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Yuki's Setlists の公演のカバー写真（Yuki の投稿のカバー写真と共用。投稿していない公演にも付けられる）
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sl_setlists', function (Blueprint $table) {
            $table->string('cover_image_url')->nullable()->after('note');
        });
    }

    public function down(): void
    {
        Schema::table('sl_setlists', function (Blueprint $table) {
            $table->dropColumn('cover_image_url');
        });
    }
};
