<?php

namespace App\Support;

use App\Models\StampColor;
use App\Models\StampMark;
use Illuminate\Support\Collection;

// スタンプ帳の枠の色とタイトル（マイページの利用者ごと。Yukiのスタンプ帳はYukiのアカウントのもの）。
// 色とタイトルはその人の全部のスタンプ帳で共通、どのスタンプをどの色にしたかはスタンプ帳（artist_ref）ごと
class StampDeco
{
    public static function colors(int $userId): Collection
    {
        return StampColor::where('external_user_id', $userId)->orderBy('sort_order')->orderBy('id')->get(['id', 'color', 'label']);
    }

    // 各スタンプに color_id と、タイトルに出す表記 title_key、選んだバージョン title_keys（元の曲名は ""）を足す。
    // title は選んだ表記（versions の中から）に差し替え、元の曲名は base_title に残す
    public static function withColors(Collection $stamps, int $userId, string $artistRef): Collection
    {
        $marks = StampMark::where('external_user_id', $userId)->where('artist_ref', $artistRef)->get(['song_id', 'stamp_color_id', 'title_key', 'title_keys'])->keyBy('song_id');

        return $stamps->map(function ($stamp) use ($marks) {
            $mark = $marks[$stamp['song_id']] ?? null;
            // 選んだ表記が今は無い（アルバムの表記が変わった等）ときは、曲名のまま
            $titleKey = $mark && $mark->title_key && isset($stamp['versions'][$mark->title_key]) ? $mark->title_key : null;

            // 選んだバージョンのうち、今もあるもの
            $titleKeys = $mark ? array_values(array_filter($mark->selectedTitleKeys(), fn ($key) => $key === '' || isset($stamp['versions'][$key]))) : [];

            return array_merge($stamp, [
                'color_id' => $mark?->stamp_color_id,
                'title_key' => $titleKey,
                'title_keys' => $titleKeys,
                'base_title' => $stamp['title'],
                'title' => $titleKey ? $stamp['versions'][$titleKey] : $stamp['title'],
            ]);
        });
    }

    // colors: [{id?, color, label}]。送られなかった色は消す（その色のスタンプは色なしに戻る）
    public static function saveColors(int $userId, array $rows): void
    {
        $keep = [];
        foreach (array_values($rows) as $i => $row) {
            $color = !empty($row['id']) ? StampColor::where('external_user_id', $userId)->find($row['id']) : null;
            $color ??= new StampColor(['external_user_id' => $userId]);
            $color->fill(['color' => strtolower($row['color']), 'label' => trim($row['label']), 'sort_order' => $i])->save();
            $keep[] = $color->id;
        }
        $removed = StampColor::where('external_user_id', $userId)->whereNotIn('id', $keep)->pluck('id');
        // 消した色のスタンプは色なしに戻す（曲名の表記を選んでいれば、それは残す）
        StampMark::whereIn('stamp_color_id', $removed)->update(['stamp_color_id' => null]);
        StampMark::where('external_user_id', $userId)->whereNull('stamp_color_id')->whereNull('title_key')
            ->get()->filter(fn ($mark) => $mark->selectedTitleKeys() === [])->each->delete();
        StampColor::whereIn('id', $removed)->delete();
    }

    // $changes に入っているもの（color_id / title_key / title_keys）だけ変える。空なら色なし・曲名のまま。
    // タイトルに出す表記（title_key）は、選んだバージョン（title_keys）の中から。色もバージョンも選んでいなければ消す。自分の色でなければ false
    public static function saveMark(int $userId, string $artistRef, int $songId, array $changes): bool
    {
        $key = ['external_user_id' => $userId, 'artist_ref' => $artistRef, 'song_id' => $songId];
        $values = [];
        if (array_key_exists('color_id', $changes)) {
            $colorId = $changes['color_id'] ?: null;
            if ($colorId && !StampColor::where('external_user_id', $userId)->whereKey($colorId)->exists()) {
                return false;
            }
            $values['stamp_color_id'] = $colorId;
        }
        if (array_key_exists('title_key', $changes)) {
            $values['title_key'] = $changes['title_key'] ?: null;
        }
        if (array_key_exists('title_keys', $changes)) {
            $values['title_keys'] = array_values(array_unique(array_map(fn ($k) => (string) $k, (array) ($changes['title_keys'] ?? []))));
        }
        $mark = StampMark::firstOrNew($key);
        $mark->fill($values);
        if (is_array($mark->title_keys)) {
            // バージョンを1つも選んでいなければ曲名のまま。タイトルに出す表記が選んだ中に無ければ、選んだ中の最初
            if ($mark->title_keys === []) {
                $mark->title_keys = null;
                $mark->title_key = null;
            } elseif (!in_array((string) $mark->title_key, $mark->title_keys, true)) {
                $mark->title_key = $mark->title_keys[0] ?: null;
            }
        }
        if (!$mark->stamp_color_id && !$mark->title_key && $mark->selectedTitleKeys() === []) {
            if ($mark->exists) {
                $mark->delete();
            }
            return true;
        }
        $mark->save();

        return true;
    }

    // ライブで演奏した別表記の title_key（表記の文字から作る。同じ表記なら同じ印）
    public static function liveTitleKey(string $title): string
    {
        return 'live-' . substr(md5($title), 0, 12);
    }

    public static function colorRules(): array
    {
        return [
            'colors' => ['array'],
            'colors.*.id' => ['nullable', 'integer'],
            'colors.*.color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'colors.*.label' => ['required', 'string', 'max:50'],
        ];
    }

    public static function markRules(): array
    {
        $key = 'regex:/^(single|single-[0-9]+|album-[0-9]+|live-[0-9a-f]{12})$/';

        return [
            'song_id' => ['required', 'integer'],
            'color_id' => ['nullable', 'integer'],
            'title_key' => ['nullable', 'string', $key],
            // 選んだバージョン（元の曲名は ""）
            'title_keys' => ['nullable', 'array', 'max:50'],
            'title_keys.*' => ['nullable', 'string', 'regex:/^(|single|single-[0-9]+|album-[0-9]+|live-[0-9a-f]{12})$/'],
        ];
    }
}
