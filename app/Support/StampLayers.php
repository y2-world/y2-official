<?php

namespace App\Support;

// スタンプ帳：LIVE・FES・弾き語り（福山雅治の DOUBLE ENCORE）のうち2つ以上で聴いた曲は、同じマスにスタンプを重ねて押す。
// いつものスタンプ（LIVE。FES だけなら FES、弾き語りだけならギター）はそのまま、ほかは薄く。聴いた順に押し、あとで聴いた方が上
class StampLayers
{
    // 同じ日なら、本編（LIVE）→ DOUBLE ENCORE（弾き語り）の順に聴いている。FES は同じ日に重なることはまず無いので最後
    private const SAME_DAY_ORDER = ['live' => 0, 'hikigatari' => 1, 'fes' => 2];

    // $dates[$id][$kind] に、初めて聴いた日（いちばん早い日）を残す
    public static function keepFirst(array &$dates, int $id, string $kind, $date): void
    {
        $date = substr((string) $date, 0, 10);
        if ($date !== '' && (!isset($dates[$id][$kind]) || $date < $dates[$id][$kind])) {
            $dates[$id][$kind] = $date;
        }
    }

    // 押す順のスタンプ（[['kind' => 'live' | 'fes' | 'hikigatari', 'main' => いつものスタンプか], ...]）。重ねないときは空
    public static function order(array $firstDates, bool $fesOnly, bool $hikigatariOnly): array
    {
        $main = $hikigatariOnly ? 'hikigatari' : ($fesOnly ? 'fes' : 'live');
        $kinds = array_keys(array_filter($firstDates));
        if (count($kinds) < 2) {
            return [];
        }
        if (!in_array($main, $kinds, true)) {
            // いつものスタンプの種類の日が無い（例：DOUBLE ENCORE とフェスだけ）ときは、いつものスタンプを最初に押したことにする
            $firstDates[$main] = min($firstDates);
            $kinds[] = $main;
        }
        usort($kinds, fn ($a, $b) => [$firstDates[$a], self::SAME_DAY_ORDER[$a]] <=> [$firstDates[$b], self::SAME_DAY_ORDER[$b]]);

        return array_map(fn ($kind) => ['kind' => $kind, 'main' => $kind === $main], $kinds);
    }
}
