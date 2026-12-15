<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// お知らせの見た印の分け方を変えた（2026-12-15）：今までは × も「押して開いた」も同じ印（key そのもの）で一覧から消していた。
// これからは × だけ消し、押して開いたものは「read:key」で薄く残す。ここ30日のお知らせを一覧に戻すため、今までの印（都道府県の会場以外）を
// 「read:key」と「seen:key」（件数に数えない）に置き換える。都道府県が未設定の会場（venue:）は × でしか消せなかったので、そのまま
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $rows = DB::table('mypage_notice_reads')
            ->where(fn ($q) => $q->where('key', 'like', 'live:%')->orWhere('key', 'like', 'complete:%')->orWhere('key', 'like', 'welcome:%')
                ->orWhere('key', 'like', 'post:%')->orWhere('key', 'like', 'comment:%'))
            ->get(['id', 'external_user_id', 'key']);
        foreach ($rows as $row) {
            foreach (['read:', 'seen:'] as $prefix) {
                DB::table('mypage_notice_reads')->insertOrIgnore(['external_user_id' => $row->external_user_id, 'key' => $prefix . $row->key, 'created_at' => $now, 'updated_at' => $now]);
            }
            DB::table('mypage_notice_reads')->where('id', $row->id)->delete();
        }
    }

    // 戻す：read: の印を元の印に戻し、read:・seen: の印を消す（このあとに付いた印も消える）
    public function down(): void
    {
        $now = now();
        foreach (DB::table('mypage_notice_reads')->where('key', 'like', 'read:%')->get(['external_user_id', 'key']) as $row) {
            DB::table('mypage_notice_reads')->insertOrIgnore(['external_user_id' => $row->external_user_id, 'key' => substr($row->key, 5), 'created_at' => $now, 'updated_at' => $now]);
        }
        DB::table('mypage_notice_reads')->where('key', 'like', 'read:%')->orWhere('key', 'like', 'seen:%')->delete();
    }
};
