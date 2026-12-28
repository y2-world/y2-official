<?php

namespace App\Support;

use App\Http\Controllers\StatsController;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

// 曲のページの Analyze の Stamp：スタンプ帳での、この曲のはんこと、この曲が入っているスタンプリスト（Singles・アルバム・Themes）と、
// そのリストの曲をすべて聴いたか。Yuki は Yuki's のスタンプ帳、マイページの人はその人のマイページのスタンプ帳で出す（ログインしているときに出すものは全員共通）。
// スタンプ帳を作るのは重いので、関係する表が変わるまでキャッシュ
class SongStamp
{
    // Yuki's のスタンプ帳（公式アーティスト）
    /** @return array{0: ?array, 1: array} [曲のはんこ, スタンプリスト] */
    public static function for(int $artistId, int $songId): array
    {
        $book = Cache::remember('song_stamp_lists:v3:yuki:' . $artistId . ':' . static::version(), 86400,
            fn () => static::build((new StatsController())->getStampBook($artistId)->getData()));

        return static::pick($book, $songId, fn ($key) => route('stats.stamps', ['id' => $artistId, 'view' => 'hanko', 'filter' => $key]));
    }

    // その人のスタンプ帳（$kind：official＝公式アーティスト／user＝マイページで作ったアーティスト）。Yuki の公式アーティストは Yuki's のスタンプ帳
    /** @return array{0: ?array, 1: array} [曲のはんこ, スタンプリスト] */
    public static function forUser(\App\Models\ExternalUser $user, string $kind, int $artistId, int $songId): array
    {
        if ($user->is_yuki && $kind === 'official') {
            return static::for($artistId, $songId);
        }
        $ref = $kind . '-' . $artistId;
        // ほかの人のページを見ているときは、その人のスタンプ帳（?user=）
        $userParam = (int) $user->id === (int) \Illuminate\Support\Facades\Auth::guard('external')->id() ? [] : ['user' => $user->id];
        $book = Cache::remember('song_stamp_lists:v3:user-' . $user->id . ':' . $ref . ':' . static::version(), 86400, function () use ($ref, $userParam) {
            $response = app(\App\Http\Controllers\MyPageStatsController::class)->stamps(\Illuminate\Http\Request::create('/', 'GET', $userParam), $ref);
            // Yuki's のスタンプ帳へ移るアーティスト（Yuki のマイページで作ったアーティストなど）は出さない
            return $response instanceof \Illuminate\View\View ? static::build($response->getData()) : ['lists' => [], 'songKeys' => [], 'songStamps' => []];
        });

        return static::pick($book, $songId, fn ($key) => route('mypage.stats.stamps', ['artistId' => $ref, 'view' => 'hanko', 'filter' => $key] + $userParam));
    }

    // キャッシュを作り直す目印：スタンプ帳のもとになる表が変わったら変わる
    private static function version(): string
    {
        return sha1(collect([\App\Models\SlSetlist::class, \App\Models\SlSong::class, \App\Models\DbSong::class, \App\Models\DbSingle::class, \App\Models\DbAlbum::class, \App\Models\DbSetlist::class,
            \App\Models\ExternalUserAttendance::class, \App\Models\UserSong::class, \App\Models\UserSingle::class, \App\Models\UserAlbum::class, \App\Models\UserSetlist::class, \App\Models\StampMark::class, \App\Models\StampColor::class])
            ->map(fn ($model) => $model::max('updated_at') . '/' . $model::count())->implode('|'));
    }

    private static function pick(array $book, int $songId, callable $url): array
    {

        $stamp = $book['songStamps'][$songId] ?? null;
        if ($stamp) {
            $stamp['color'] = $stamp['color_id'] ? ($book['lists']['theme:' . $stamp['color_id']]['color'] ?? null) : null;
        }
        $lists = [];
        foreach ($book['songKeys'][$songId] ?? [] as $key) {
            if ($list = $book['lists'][$key] ?? null) {
                $lists[] = $list + ['url' => $url($key)];
            }
        }

        return [$stamp, $lists];
    }

    private static function build(array $data): array
    {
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
