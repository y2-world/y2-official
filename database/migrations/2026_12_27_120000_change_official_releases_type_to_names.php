<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// official_releases.type を '0' / '1'（アルバムかどうか）から 'single' / 'album' に。
// あわせて、サブタイトルと食い違っていた種別と、サブタイトルの打ち間違いを直す（直す前の値のときだけ）
return new class extends Migration
{
    public function up(): void
    {
        DB::table('official_releases')->where('type', '0')->update(['type' => 'single']);
        DB::table('official_releases')->where('type', '1')->update(['type' => 'album']);

        // id 96「Thirty」(6th Album)・id 30「First Live "First Records"」(Live Album) はアルバム
        DB::table('official_releases')->whereIn('id', [96, 30])->where('type', 'single')->update(['type' => 'album']);
        // id 10 のサブタイトル「Special SIngle」→「Special Single」
        DB::table('official_releases')->where('id', 10)->where('subtitle', 'Special SIngle')->update(['subtitle' => 'Special Single']);
    }

    public function down(): void
    {
        DB::table('official_releases')->where('id', 10)->where('subtitle', 'Special Single')->update(['subtitle' => 'Special SIngle']);
        DB::table('official_releases')->whereIn('id', [96, 30])->where('type', 'album')->update(['type' => 'single']);

        DB::table('official_releases')->where('type', 'single')->update(['type' => '0']);
        DB::table('official_releases')->where('type', 'album')->update(['type' => '1']);
    }
};
