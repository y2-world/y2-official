<?php

namespace App\Support;

use App\Models\Artist;
use Illuminate\Support\Facades\DB;

// Yuki's Setlists の「歌った人」。フェスのまとまり（と、まとまりにしない曲）は artist に1人、
// 2人以上で歌ったところは co_artists に一緒に歌った人を入れる（鈴木亜美と後藤真希のふたりのステージなど）。
// 曲（SlSong）も同じで、artist_id に1人、co_artist_ids に一緒に歌った人。
class Performers
{
    // まとまり・曲の歌った人の id（artist が先、そのあと co_artists）
    public static function ids(array $item): array
    {
        $ids = [];
        foreach (array_merge([$item['artist'] ?? null], (array) ($item['co_artists'] ?? [])) as $id) {
            if (is_numeric($id) && !in_array((int) $id, $ids, true)) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }

    // そのアーティストが歌ったまとまり・曲か
    public static function has(array $item, $artistId): bool
    {
        return is_numeric($artistId) && in_array((int) $artistId, static::ids($item), true);
    }

    // 保存するときの co_artists：artist と同じ人・空・重複を外し、文字の id にそろえる（無ければ持たない）
    public static function normalizeItem(array $item): array
    {
        // 管理画面の「アーティスト」（複数選択）の値があれば、そこから決める（1人目が artist、残りが co_artists）
        if (array_key_exists('artists', $item)) {
            $item['co_artists'] = (array) $item['artists'];
            unset($item['artists']);
            if (!is_numeric($item['artist'] ?? null) && ($first = collect($item['co_artists'])->first(fn ($id) => is_numeric($id))) !== null) {
                $item['artist'] = (string) (int) $first;
            }
        }
        if (!array_key_exists('co_artists', $item)) {
            return $item;
        }
        $main = is_numeric($item['artist'] ?? null) ? (int) $item['artist'] : null;
        $co = collect((array) $item['co_artists'])->filter(fn ($id) => is_numeric($id) && (int) $id !== $main)
            ->map(fn ($id) => (string) (int) $id)->unique()->values()->all();
        if ($co) {
            $item['co_artists'] = $co;
        } else {
            unset($item['co_artists']);
        }

        return $item;
    }

    // 表示する名前（「鈴木亜美・後藤真希」）。$names は [id => 名前]（無ければ読む）
    public static function name(array $item, $names = null): string
    {
        $ids = static::ids($item);
        $names ??= Artist::whereIn('id', $ids)->pluck('name', 'id');

        return collect($ids)->map(fn ($id) => $names[$id] ?? null)->filter()->implode('・');
    }

    // fes_setlist / fes_encore（JSON の配列）に、そのアーティストが歌ったまとまり・曲が1つでもあるか（whereRaw 用。? を2つ使う：同じ id を2回渡す）
    public static function containsSql(string $column): string
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            return "EXISTS (SELECT 1 FROM json_array_elements({$column}) AS elem WHERE elem->>'artist' = ? OR (json_typeof(elem->'co_artists') = 'array' AND EXISTS (SELECT 1 FROM json_array_elements_text(elem->'co_artists') AS co WHERE co = ?)))";
        }

        return "(JSON_SEARCH({$column}, 'one', ?, NULL, '\$[*].artist') IS NOT NULL OR JSON_SEARCH({$column}, 'one', ?, NULL, '\$[*].co_artists[*]') IS NOT NULL)";
    }
}
