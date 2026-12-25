<?php

namespace App\Support;

use App\Models\DbConcert;
use App\Models\ExternalUserAttendance;
use App\Models\SlSetlist;
use App\Models\VenueAlias;
use Illuminate\Support\Facades\Cache;

// 同じ会場かもしれないのに、別の会場として扱われている名前の組（管理画面のダッシュボードの通知に出す）。
// 名前の形だけで同じとは決めない（まとめるのは人が確かめてから「会場の別名」で）。ここでは怪しいものを挙げるだけ：
// 表記の違い（空白・記号・全角半角・大文字小文字・うしろの「(都道府県)」・かっこの注記・「※振替公演」・都市名の漢字/ローマ字（東京/TOKYO））だけの組は出さない
// ・contains：片方の名前がもう片方に含まれる（フルの呼び名・ホール名などが付いている）
// ・schedule：Yuki's Setlists の公演の会場が、紐付いたツアーのその日のスケジュールの会場と違う
// 会場名は Yuki's Setlists・参加記録・Database のスケジュールから集め、会場の別名（VenueAlias）でまとめたあとで比べる
class VenueMismatch
{
    private const CITIES = [
        '東京' => 'tokyo', '横浜' => 'yokohama', '大阪' => 'osaka', '名古屋' => 'nagoya', '福岡' => 'fukuoka',
        '札幌' => 'sapporo', '仙台' => 'sendai', '神戸' => 'kobe', '京都' => 'kyoto', '広島' => 'hiroshima',
        '静岡' => 'shizuoka', '金沢' => 'kanazawa', '新潟' => 'niigata', '岡山' => 'okayama', '高松' => 'takamatsu',
    ];

    // [['a' => 名前, 'b' => 名前, 'reason' => same|contains|schedule, 'note' => 説明], …]
    public static function pairs(): array
    {
        $version = implode('|', [
            SlSetlist::max('updated_at'), SlSetlist::count(),
            ExternalUserAttendance::max('updated_at'), ExternalUserAttendance::count(),
            DbConcert::max('updated_at'), DbConcert::count(),
            VenueAlias::max('updated_at'), VenueAlias::count(),
        ]);

        return Cache::remember('venue_mismatch:v2:' . sha1($version), 86400, fn () => static::build());
    }

    private static function build(): array
    {
        $names = collect()
            ->merge(SlSetlist::pluck('venue'))
            ->merge(ExternalUserAttendance::pluck('venue'));
        foreach (DbConcert::whereNotNull('schedule')->get() as $concert) {
            foreach ($concert->parseScheduleEntries() as $entry) {
                $names->push($entry['venue'] ?? null);
            }
        }
        $resolved = $names->map(fn ($n) => trim((string) $n))->filter()->unique()
            ->map(fn ($n) => VenueAlias::resolve($n))->unique()->values()->all();
        $keys = [];
        foreach ($resolved as $name) {
            $keys[$name] = static::looseKey($name);
        }

        $pairs = [];
        $count = count($resolved);
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $a = $keys[$resolved[$i]];
                $b = $keys[$resolved[$j]];
                if ($a === '' || $b === '') {
                    continue;
                }
                if ($a === $b) {
                    continue;
                }
                [$short, $long] = mb_strlen($a) <= mb_strlen($b) ? [$a, $b] : [$b, $a];
                if (mb_strlen($short) >= 5 && str_contains($long, $short)) {
                    $pairs[] = static::pair($resolved[$i], $resolved[$j], 'contains');
                }
            }
        }

        // Yuki's Setlists の会場と、紐付いたツアーのその日のスケジュールの会場
        $seen = collect($pairs)->map(fn ($p) => static::pairId($p['a'], $p['b']))->flip();
        foreach (SlSetlist::where('fes', 0)->whereNotNull('db_concert_id')->whereNotNull('venue')->with('dbConcert')->get() as $setlist) {
            if (!$setlist->dbConcert || trim((string) $setlist->venue) === '') {
                continue;
            }
            $date = substr((string) $setlist->date, 0, 10);
            $venues = collect($setlist->dbConcert->parseScheduleEntries())->where('date', $date)
                ->map(fn ($e) => VenueAlias::resolve(trim((string) ($e['venue'] ?? ''))))->filter()->unique();
            $mine = VenueAlias::resolve(trim($setlist->venue));
            if ($venues->isEmpty() || $venues->contains($mine) || $venues->contains(fn ($v) => static::looseKey($v) === static::looseKey($mine))) {
                continue;
            }
            foreach ($venues as $venue) {
                if (!isset($seen[static::pairId($mine, $venue)])) {
                    $seen[static::pairId($mine, $venue)] = true;
                    $pairs[] = static::pair($mine, $venue, 'schedule', str_replace('-', '.', $date) . ' ' . $setlist->title);
                }
            }
        }

        return $pairs;
    }

    private static function pair(string $a, string $b, string $reason, ?string $note = null): array
    {
        return ['a' => $a, 'b' => $b, 'reason' => $reason, 'note' => $note];
    }

    // 組の順番に関係なく同じ値（通知の × の記録に使う）
    public static function pairId(string $a, string $b): string
    {
        $names = [$a, $b];
        sort($names);

        return sha1(implode("\n", $names));
    }

    private static function looseKey(string $name): string
    {
        $key = VenueAlias::key($name);
        $key = preg_replace('/※.*$/u', '', $key);
        $key = preg_replace('/[(（][^)）]*[)）]\s*$/u', '', $key);
        $key = strtr($key, static::CITIES);

        return preg_replace('/[^\p{L}\p{N}]/u', '', $key);
    }
}
