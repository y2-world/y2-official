<?php

namespace App\Support;

// Yuki's Setlists のフェスの fes_setlist・fes_encore を、出演者の一覧の行に分ける。
// 行は、出演者のまとまり（type が block。1つで1行）と、続いて並ぶ曲ごとの行（type が song。混合フェスの曲。続いているものをまとめて1行。
// 頭の曲に mixed_block_start があればそこから別の行。コーナー名は頭の曲の corner_label）。
// アンコールは encore_block_start の付いた行から次のまとまり（group。0 から）
class YukiFesUnits
{
    // [['key', 'kind' => 'block'|'songs', 'from', 'to', 'group', 'encoreStart'], …]（from・to は $items の位置）
    public static function units(array $items): array
    {
        $units = [];
        $group = 0;
        foreach (array_values($items) as $i => $item) {
            $start = !empty($item['encore_block_start']);
            if ($start && $i > 0) $group++;
            $isSong = ($item['type'] ?? 'block') === 'song';
            $last = count($units) - 1;
            // 曲ごとの行は、続いていれば1つ（コーナーの頭 mixed_block_start からは次の行）
            if ($isSong && !$start && empty($item['mixed_block_start']) && $last >= 0 && $units[$last]['kind'] === 'songs' && $units[$last]['to'] === $i - 1) {
                $units[$last]['to'] = $i;
                continue;
            }
            $uuid = (string) ($item['_uuid'] ?? $i);
            $units[] = ['key' => $isSong ? 'songs-' . $uuid : $uuid, 'kind' => $isSong ? 'songs' : 'block',
                'from' => $i, 'to' => $i, 'group' => $group, 'encoreStart' => $start];
        }

        return $units;
    }

    public static function find(array $items, string $key): ?array
    {
        foreach (static::units($items) as $unit) {
            if ($unit['key'] === $key) return $unit;
        }

        return null;
    }

    // そのまとまり（group）の最後の位置。無ければ null
    public static function groupEnd(array $items, int $group): ?int
    {
        $end = null;
        foreach (static::units($items) as $unit) {
            if ($unit['group'] === $group) $end = $unit['to'];
        }

        return $end;
    }

    // $from〜$to を $new に置き換える（$to が $from - 1 なら $from に差し込む）。アンコールの区切り（encore_block_start）は置き換えた所の頭に残す
    public static function replace(array $items, int $from, int $to, array $new, bool $startsEncore = false): array
    {
        $items = array_values($items);
        $hadStart = $startsEncore || ($to >= $from && !empty($items[$from]['encore_block_start']));
        $new = array_values(array_map(function ($item) {
            unset($item['encore_block_start']);
            return $item;
        }, $new));
        array_splice($items, $from, max(0, $to - $from + 1), $new);
        if ($hadStart) {
            // 頭の行が無くなったら、続く行（同じアンコール）に区切りを移す
            if (isset($items[$from]) && ($new !== [] || empty($items[$from]['encore_block_start']))) {
                $items[$from]['encore_block_start'] = true;
            }
        }

        return $items;
    }

    // そのまとまり（group）の中の行を $keys の順に並べる（$keys に無い行は後ろに、元の順で）
    public static function reorder(array $items, array $keys, ?int $group): array
    {
        $items = array_values($items);
        $units = array_values(array_filter(static::units($items), fn ($unit) => $group === null || $unit['group'] === $group));
        if ($units === []) return $items;
        $from = $units[0]['from'];
        $to = $units[count($units) - 1]['to'];
        $byKey = collect($units)->keyBy('key');
        $sorted = collect($keys)->map(fn ($key) => $byKey->get((string) $key))->filter()
            ->merge($byKey->reject(fn ($unit, $key) => in_array($key, $keys, true)))->values();
        $new = $sorted->flatMap(fn ($unit) => array_slice($items, $unit['from'], $unit['to'] - $unit['from'] + 1))->all();

        return static::replace($items, $from, $to, $new);
    }
}
