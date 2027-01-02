<?php

namespace App\Support;

use Illuminate\Support\Collection;

// Recap・Playback のランキング（同じ数のものを1つの順位にまとめたもの）を短くする。
// 同率の順位が1つでもあれば3位まで。2位から下は、5件以上同率の順位が出たらそこから下を出さない（3位だけ出すと順位が飛ぶため）。1位は何件でも出す
class RankTies
{
    public static function trim(Collection $groups): Collection
    {
        $groups = $groups->values();
        if ($groups->contains(fn ($group) => count($group) > 1)) {
            $groups = $groups->take(3);
        }
        $kept = collect();
        foreach ($groups as $i => $group) {
            if ($i > 0 && count($group) >= 5) {
                break;
            }
            $kept->push($group);
        }

        return $kept;
    }
}
