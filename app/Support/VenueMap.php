<?php

namespace App\Support;

use App\Models\VenuePrefecture;
use Illuminate\Support\Collection;

// Statistics の Map：会場ごとの回数（[会場 => 回数]）を、都道府県ごとにまとめる
class VenueMap
{
    // 濃さの段階（この回数以上で次の段階）
    public const LEVELS = [1, 2, 5, 20];

    // 戻り値：prefectures（[コード => [code, name, overseas, count, level, venues => [[venue, count], …]]]、回数の多い順）、
    // unassigned（都道府県が決まっていない会場）。海外は国ごとに「country:国の名前」のコードでまとめる
    public static function build(Collection $venueCounts): array
    {
        $rows = VenuePrefecture::whereIn('venue', $venueCounts->keys()->all())->get(['venue', 'prefecture', 'country'])->keyBy('venue');
        // 同じ会場の別の名前（改称する前の名前・書き方の違い。VenueAlias）で都道府県を登録していれば、それを使う
        // （例：「福岡 PayPayドーム」で登録済みのとき、今の名前「みずほPayPayドーム福岡」の公演が増えても登録し直さなくてよい）
        $byGroup = null;
        $prefectures = [];
        $unassigned = [];
        foreach ($venueCounts->sortDesc() as $venue => $count) {
            $row = $rows[$venue] ?? null;
            if (!$row || !$row->prefecture) {
                $byGroup ??= VenuePrefecture::whereNotNull('prefecture')->where('prefecture', '!=', '')->get(['venue', 'prefecture', 'country'])
                    ->groupBy(fn ($r) => \App\Models\VenueAlias::resolve(trim($r->venue)))->map->first();
                $row = $byGroup[\App\Models\VenueAlias::resolve(trim((string) $venue))] ?? $row;
            }
            $code = $row?->prefecture;
            $country = trim((string) $row?->country);
            if ($code === VenuePrefecture::OVERSEAS && $country !== '') {
                [$code, $name, $overseas] = ['country:' . $country, $country, true];
            } elseif ($code && $code !== VenuePrefecture::OVERSEAS && isset(VenuePrefecture::NAMES[$code])) {
                [$name, $overseas] = [VenuePrefecture::NAMES[$code], false];
            } else {
                // 都道府県が空、または海外で国が決まっていない
                $unassigned[] = ['venue' => $venue, 'count' => $count];
                continue;
            }
            $prefectures[$code] ??= ['code' => $code, 'name' => $name, 'overseas' => $overseas, 'count' => 0, 'venues' => []];
            $prefectures[$code]['count'] += $count;
            $prefectures[$code]['venues'][] = ['venue' => $venue, 'count' => $count];
        }
        foreach ($prefectures as &$p) {
            $p['level'] = static::level($p['count']);
        }
        unset($p);
        uasort($prefectures, fn ($a, $b) => $b['count'] <=> $a['count'] ?: strcmp($a['code'], $b['code']));

        return ['prefectures' => $prefectures, 'unassigned' => $unassigned];
    }

    public static function level(int $count): int
    {
        $level = 0;
        foreach (static::LEVELS as $i => $min) {
            if ($count >= $min) $level = $i + 1;
        }

        return $level;
    }

    // 地図の形（resources/data/japan_prefectures.json）
    public static function shapes(): array
    {
        return json_decode(file_get_contents(resource_path('data/japan_prefectures.json')), true);
    }

    // 世界地図の形（resources/data/world_countries.json。paths・names は ISO の2文字の国コードごと、small は小さい国の中心）
    public static function worldShapes(): array
    {
        return json_decode(file_get_contents(resource_path('data/world_countries.json')), true);
    }

    // 地図の国の正式な名前と違う、よく使う呼び方
    private const COUNTRY_ALIASES = [
        'アメリカ' => 'US', '米国' => 'US', 'USA' => 'US', 'イギリス' => 'GB', '英国' => 'GB', 'UK' => 'GB',
        '韓国' => 'KR', '中国' => 'CN', 'ロシア' => 'RU', 'ベトナム' => 'VN', 'ラオス' => 'LA', 'イラン' => 'IR',
        'シリア' => 'SY', 'ボリビア' => 'BO', 'ベネズエラ' => 'VE', 'タンザニア' => 'TZ', 'モルドバ' => 'MD',
        'チェコ' => 'CZ', 'オランダ' => 'NL', 'ブルネイ' => 'BN', '北朝鮮' => 'KP',
    ];

    // 会場の国の名前（日本語）を地図の国コードにする。地図に無い名前は null
    public static function countryCode(string $name, array $world): ?string
    {
        $name = trim($name);
        if (isset(self::COUNTRY_ALIASES[$name])) return self::COUNTRY_ALIASES[$name];
        $code = array_search($name, $world['names'], true);

        return $code === false ? null : $code;
    }
}
