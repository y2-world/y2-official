<?php

namespace App\Support;

use App\Http\Controllers\StatsController;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

// 曲のページの Analyze の Stamp：Yuki's のスタンプ帳での、この曲のはんこと、この曲が入っているスタンプリスト（Singles・アルバム・Themes）と、
// そのリストの曲をすべて聴いたか。Database の曲のページと Yuki's Setlists の曲のページで共通。
// スタンプ帳を作るのは重いので、関係する表が変わるまでキャッシュ
class SongStamp
{
    /** @return array{0: ?array, 1: array} [曲のはんこ, スタンプリスト] */
    public static function for(int $artistId, int $songId): array
    {
        $version = collect([\App\Models\SlSetlist::class, \App\Models\SlSong::class, \App\Models\DbSong::class, \App\Models\DbSingle::class, \App\Models\DbAlbum::class, \App\Models\StampMark::class, \App\Models\StampColor::class])
            ->map(fn ($model) => $model::max('updated_at') . '/' . $model::count())->implode('|');
        $book = Cache::remember('song_stamp_lists:v2:' . $artistId . ':' . sha1($version), 86400, fn () => static::build($artistId));

        $stamp = $book['songStamps'][$songId] ?? null;
        if ($stamp) {
            $stamp['color'] = $stamp['color_id'] ? ($book['lists']['theme:' . $stamp['color_id']]['color'] ?? null) : null;
        }
        $lists = [];
        foreach ($book['songKeys'][$songId] ?? [] as $key) {
            if ($list = $book['lists'][$key] ?? null) {
                $lists[] = $list + ['url' => route('stats.stamps', ['id' => $artistId, 'view' => 'hanko', 'filter' => $key])];
            }
        }

        return [$stamp, $lists];
    }

    private static function build(int $artistId): array
    {
        $data = (new StatsController())->getStampBook($artistId)->getData();
        // リストの key => [title, 曲数, 聴いた曲数]（key はスタンプ帳の ?filter= の値）
        $lists = [];
        if (count($data['stampFilters']['single_song_ids'] ?? [])) {
            $lists['single'] = ['title' => 'Singles', 'total' => 0, 'done' => 0];
        }
        foreach ($data['stampFilters']['albums'] ?? [] as $album) {
            $lists[$album['key']] = ['title' => $album['title'], 'total' => 0, 'done' => 0];
        }
        foreach ($data['stampColors'] ?? [] as $color) {
            $lists['theme:' . $color->id] = ['title' => $color->label, 'color' => $color->color, 'total' => 0, 'done' => 0];
        }
        $songKeys = [];
        // 曲のはんこ（スタンプ帳と同じはんこを押すための値）
        $songStamps = [];
        foreach ($data['stamps'] as $stamp) {
            $songStamps[$stamp['song_id']] = Arr::only($stamp, ['song_id', 'title', 'base_title', 'done', 'never_performed', 'fes_only', 'hikigatari_only', 'stamp_layers', 'color_id']);
            $keys = array_merge($stamp['filter_keys'] ?? [], !empty($stamp['color_id']) ? ['theme:' . $stamp['color_id']] : []);
            foreach ($keys as $key) {
                if (isset($lists[$key])) {
                    $lists[$key]['total']++;
                    $lists[$key]['done'] += $stamp['done'] ? 1 : 0;
                }
            }
            $songKeys[$stamp['song_id']] = $keys;
        }

        return compact('lists', 'songKeys', 'songStamps');
    }
}
