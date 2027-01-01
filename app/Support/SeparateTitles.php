<?php

namespace App\Support;

use App\Models\DbSong;

// 曲ごとの「別に数える表記」（db_songs.separate_titles）。曲は1つのまま、選んだ別表記で演奏・視聴したものだけを
// 別の曲のように数える（スタンプ帳のスタンプ、曲のページの Analyze の表記のタブ）。
// 別に数える表記には、仮の曲の id（マイナスの数）を付けて、元の曲の id の代わりに使う
class SeparateTitles
{
    // [曲の id => [表記（記号の揺れをそろえたもの） => 仮の id]]（1リクエストに1回だけ作る）
    protected static ?array $map = null;

    // [仮の id => ['song_id' => 元の曲の id, 'title' => 表記]]
    protected static array $virtual = [];

    public static function map(): array
    {
        if (static::$map !== null) {
            return static::$map;
        }
        static::$map = [];
        static::$virtual = [];
        foreach (DbSong::whereNotNull('separate_titles')->get(['id', 'separate_titles']) as $song) {
            foreach (array_values((array) $song->separate_titles) as $index => $title) {
                $title = trim((string) $title);
                if ($title === '') {
                    continue;
                }
                $id = -((int) $song->id * 100 + $index + 1);
                static::$map[(int) $song->id][PerformanceTitles::normalize($title)] = $id;
                static::$virtual[$id] = ['song_id' => (int) $song->id, 'title' => $title];
            }
        }

        return static::$map;
    }

    // 保存し直したあとに作り直す（テスト・同じリクエストの中で変えたとき）
    public static function flush(): void
    {
        static::$map = null;
        static::$virtual = [];
    }

    // セトリの曲（曲の id と別表記）を数えるときの id。別に数える表記なら仮の id、それ以外は曲の id のまま
    public static function idFor(int $songId, ?string $alternativeTitle): int
    {
        $alternativeTitle = trim((string) $alternativeTitle);
        if ($alternativeTitle === '') {
            return $songId;
        }

        return static::map()[$songId][PerformanceTitles::normalize($alternativeTitle)] ?? $songId;
    }

    public static function isVirtual(int $id): bool
    {
        return $id < 0;
    }

    // 仮の id の元の曲の id（仮の id でなければそのまま）
    public static function baseOf(int $id): int
    {
        static::map();

        return static::$virtual[$id]['song_id'] ?? $id;
    }

    public static function titleOf(int $id): ?string
    {
        static::map();

        return static::$virtual[$id]['title'] ?? null;
    }

    // その曲の別に数える表記 [仮の id => 表記]（設定の順）
    public static function virtualsOf(int $songId): array
    {
        $ids = array_values(static::map()[$songId] ?? []);

        return array_combine($ids, array_map(fn ($id) => static::$virtual[$id]['title'], $ids)) ?: [];
    }

    // アーティストごとの、別曲として扱う表記の数 [アーティストの id => 数]（スタンプ帳の曲数に足す）
    public static function countByArtist(): array
    {
        $artistIds = DbSong::whereIn('id', array_keys(static::map()))->pluck('artist_id', 'id');
        $counts = [];
        foreach (static::map() as $songId => $titles) {
            if (isset($artistIds[$songId])) {
                $counts[(int) $artistIds[$songId]] = ($counts[(int) $artistIds[$songId]] ?? 0) + count($titles);
            }
        }

        return $counts;
    }

    // 管理画面の「別曲として扱う」の選択肢：その曲の別表記（SongVersions::forDbSong）と、保存してある表記。
    // 並びはセトリで初めて使われた日の古い順（Database のライブの開始日・Yuki's Setlists の公演日。使われていない表記は最後）
    public static function optionsFor(DbSong $song): array
    {
        $titles = collect(SongVersions::forDbSong($song->id))->merge((array) $song->separate_titles)
            ->unique(fn ($title) => PerformanceTitles::normalize((string) $title))->values();
        if ($titles->isEmpty()) {
            return [];
        }
        $items = fn (string $table) => "select x, s.* from {$table} s, jsonb_array_elements(coalesce(s.setlist::jsonb, '[]') || coalesce(s.encore::jsonb, '[]')) x";
        $rows = \Illuminate\Support\Facades\DB::select(
            "select trim(t.x->>'alternative_title') as title, min(c.date1)::text as date from ({$items('db_setlists')}) t join db_concerts c on c.id = t.tour_id"
            . " where t.x->>'song' = ? and coalesce(trim(t.x->>'alternative_title'), '') <> '' group by 1"
            . " union all select trim(t.x->>'alternative_title'), min(t.date)::text from ({$items('sl_setlists')}) t join sl_songs ss on ss.id::text = t.x->>'song'"
            . " where ss.db_song_id = ? and coalesce(trim(t.x->>'alternative_title'), '') <> '' group by 1",
            [(string) $song->id, $song->id]
        );
        $first = [];
        foreach ($rows as $row) {
            $key = PerformanceTitles::normalize((string) $row->title);
            $date = substr((string) $row->date, 0, 10);
            $first[$key] = isset($first[$key]) ? min($first[$key], $date) : $date;
        }

        return $titles->sortBy(fn ($title) => $first[PerformanceTitles::normalize((string) $title)] ?? '9999-12-31')
            ->mapWithKeys(fn ($title) => [$title => $title])->all();
    }

    // 参加記録の一覧（ArtistTopics の $heard の形）の曲を、別に数える表記なら仮の id に置き換える
    public static function splitHeard(array $heard): array
    {
        if (static::map() === []) {
            return $heard;
        }
        foreach ($heard as &$show) {
            $titles = $show['titles'] ?? [];
            $newTitles = [];
            $show['song_ids'] = array_map(function ($songId) use ($titles, &$newTitles) {
                $id = static::idFor((int) $songId, $titles[$songId] ?? null);
                if (isset($titles[$songId])) {
                    $newTitles[$id] = $titles[$songId];
                }

                return $id;
            }, $show['song_ids'] ?? []);
            $show['titles'] = $newTitles + $titles;
            // DOUBLE ENCORE の印（marks）も、分けた曲の id に付け直す
            if (!empty($show['marks'])) {
                $marks = [];
                foreach ($show['marks'] as $songId => $mark) {
                    $marks[static::idFor((int) $songId, $titles[$songId] ?? null)] = $mark;
                }
                $show['marks'] = $marks;
            }
        }
        unset($show);

        return $heard;
    }
}
