<?php

namespace App\Support;

// セトリの曲の表示形式：共演者・アーティストの欄が空なら「なし」（guest）。
// 「歌唱アーティスト」（artist）は欄の名前を「曲名 / 名前」で出すものなので、名前が無ければ意味がない。
// 「アーティスト表記あり」（credit）は曲のアーティスト欄を出すもので、この欄は使わないのでそのまま
class FeaturingType
{
    // セトリの曲の配列（フェスのブロックの中の曲も）を直したものを返す
    public static function normalize(array $items): array
    {
        return array_map(function ($item) {
            if (!is_array($item)) {
                return $item;
            }
            if (isset($item['songs']) && is_array($item['songs'])) {
                $item['songs'] = static::normalize($item['songs']);
            }
            if (($item['featuring_type'] ?? null) === 'artist' && trim((string) ($item['featuring'] ?? '')) === '') {
                $item['featuring_type'] = 'guest';
            }

            return $item;
        }, $items);
    }
}
