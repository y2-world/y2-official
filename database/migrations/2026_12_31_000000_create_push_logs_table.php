<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ブラウザの通知（Web Push）を送った結果。送り先（ブラウザ・端末）ごとに1行（届かなかった通知の原因を調べるため。PushNotifier）。
// 送り先のサーバーが受け取ったか（success）と、受け取らなかったときの理由。端末に表示されたかまでは分からない
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('external_user_id')->nullable()->index();
            $table->string('endpoint_host', 100);          // 送り先のサーバー（web.push.apple.com＝iPhone・Mac の Safari、fcm.googleapis.com＝Chrome など）
            $table->string('endpoint_hash', 64)->nullable(); // どの送り先か（PushSubscription の endpoint_hash）
            $table->string('notice_key', 200)->nullable();  // ベルのお知らせの key（live:sl:200 など）
            $table->string('title', 200)->nullable();       // 通知の見出し
            $table->boolean('success');
            $table->unsignedSmallInteger('status')->nullable(); // 送り先のサーバーの返事（HTTP の番号）
            $table->text('reason')->nullable();             // 受け取らなかったときの理由
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_logs');
    }
};
