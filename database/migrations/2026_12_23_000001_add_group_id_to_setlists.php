<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 段のグループをパターンから切り離す：パターンに、入っているグループ（db_setlist_rows / user_setlist_rows の行）を持たせる。
// これまではグループタイトルを先頭のパターンの番号に付けていたので、公演日の順に並べ直すと区切りがずれることがあった。
// グループの行の order_no は、これからはグループの先頭のパターンの番号（並べ直すたびに合わせる。公開のページはこれまでどおり読める）
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('db_setlists', function (Blueprint $table) {
            $table->unsignedBigInteger('group_id')->nullable()->index();
        });
        Schema::table('user_setlists', function (Blueprint $table) {
            $table->unsignedBigInteger('group_id')->nullable()->index();
        });

        // 今のグループ：タイトルの付いたパターンから、次のタイトルの前までを、そのグループにする
        foreach ([['db_setlists', 'db_setlist_rows', 'tour_id'], ['user_setlists', 'user_setlist_rows', 'user_concert_id']] as [$setlists, $rows, $tourColumn]) {
            $titles = DB::table($rows)->orderBy($tourColumn)->orderBy('row')->orderBy('order_no')->get()
                ->groupBy(fn ($r) => $r->{$tourColumn} . '-' . $r->row);
            foreach ($titles as $rowTitles) {
                $first = $rowTitles->first();
                $patterns = DB::table($setlists)->where($tourColumn, $first->{$tourColumn})->where('row', $first->row)->orderBy('order_no')->get(['id', 'order_no']);
                $current = null;
                $byOrderNo = $rowTitles->keyBy(fn ($r) => (int) $r->order_no);
                foreach ($patterns as $pattern) {
                    $current = $byOrderNo->get((int) $pattern->order_no)?->id ?? $current;
                    if ($current) {
                        DB::table($setlists)->where('id', $pattern->id)->update(['group_id' => $current]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('db_setlists', fn (Blueprint $table) => $table->dropColumn('group_id'));
        Schema::table('user_setlists', fn (Blueprint $table) => $table->dropColumn('group_id'));
    }
};
