<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

// 曲の検索（Database・Yuki's Setlists）で、セトリの別表記（「I'LL BE」など、バージョン別の表記）も候補に出すための表記探し。
// 検索の文字から始まる別表記と、その曲。曲名と同じ表記（記号の揺れだけの違いも）は出さない
class SearchVersions
{
    // $table：db_setlists か sl_setlists。$like：LIKE に渡す文字（エスケープ済み。アポストロフィは ' にそろえたもの）
    // 戻り値：[[曲の id, 表記], ...]
    public static function find(string $table, string $like): array
    {
        abort_unless(in_array($table, ['db_setlists', 'sl_setlists'], true), 500);
        // セトリ・アンコールの曲と、フェスの塊（fes_setlist / fes_encore の songs）の中の曲
        $items = "select x from {$table} s, jsonb_array_elements(coalesce(s.setlist::jsonb, '[]') || coalesce(s.encore::jsonb, '[]')) x";
        if ($table === 'sl_setlists') {
            $items .= " union all select y from {$table} s, jsonb_array_elements(coalesce(s.fes_setlist::jsonb, '[]') || coalesce(s.fes_encore::jsonb, '[]')) b,"
                . " jsonb_array_elements(case when jsonb_typeof(b->'songs') = 'array' then b->'songs' else jsonb_build_array(b) end) y";
        }
        $rows = DB::select("select distinct x->>'song' as song, trim(x->>'alternative_title') as title from ({$items}) t(x)"
            . " where coalesce(trim(x->>'alternative_title'), '') <> '' and x->>'song' ~ '^[0-9]+$'"
            . " and lower(translate(trim(x->>'alternative_title'), '’‘', '''''')) like lower(?)", [$like . '%']);

        $seen = [];
        $found = [];
        foreach ($rows as $row) {
            $key = $row->song . "\n" . PerformanceTitles::normalize($row->title);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $found[] = [(int) $row->song, $row->title];
        }

        return $found;
    }

    // 別表記でしか聴いていない曲（Yuki's Setlists の曲の id）。Yuki's Setlists のセトリにあって、曲名の表記（別表記なし・曲名と同じ別表記）では一度も載っていない曲。
    // 検索では、この曲の曲名の候補は出さない（聴いた表記だけ出す）。$slSongIds：調べる曲
    public static function versionOnly(array $slSongIds): array
    {
        $slSongIds = array_values(array_unique(array_map('intval', $slSongIds)));
        if ($slSongIds === []) {
            return [];
        }
        $titles = \App\Models\SlSong::whereIn('id', $slSongIds)->pluck('title', 'id');
        $items = "select x from sl_setlists s, jsonb_array_elements(coalesce(s.setlist::jsonb, '[]') || coalesce(s.encore::jsonb, '[]')) x"
            . " union all select y from sl_setlists s, jsonb_array_elements(coalesce(s.fes_setlist::jsonb, '[]') || coalesce(s.fes_encore::jsonb, '[]')) b,"
            . " jsonb_array_elements(case when jsonb_typeof(b->'songs') = 'array' then b->'songs' else jsonb_build_array(b) end) y";
        $in = implode(',', array_fill(0, count($slSongIds), '?'));
        $rows = DB::select("select distinct (x->>'song')::int as song, coalesce(trim(x->>'alternative_title'), '') as title from ({$items}) t(x)"
            . " where x->>'song' ~ '^[0-9]+$' and (x->>'song')::int in ({$in})", $slSongIds);
        $heard = [];
        $plain = [];
        foreach ($rows as $row) {
            $heard[$row->song] = true;
            if ($row->title === '' || static::sameAsTitle($row->title, (string) ($titles[$row->song] ?? ''))) {
                $plain[$row->song] = true;
            }
        }

        return array_keys(array_diff_key($heard, $plain));
    }

    // 曲名と同じ表記か（記号の揺れ・前後の空白の違いは同じ。大文字・小文字の違いは別の表記）
    public static function sameAsTitle(string $version, string $title): bool
    {
        return PerformanceTitles::normalize($version) === PerformanceTitles::normalize($title);
    }
}
