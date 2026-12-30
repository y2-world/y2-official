<?php

namespace App\Support;

use App\Models\DbConcert;
use App\Models\ExternalUserAttendance;
use App\Models\SlSetlist;
use App\Models\VenueAlias;
use Illuminate\Support\Facades\Cache;

// 同じ会場かもしれないのに、別の会場として扱われている名前の組（管理画面のダッシュボードの通知に出す）。
// 名前の形だけで同じとは決めない（まとめるのは人が確かめてから「会場の別名」で）。ここでは怪しいものを挙げるだけ：
// 機種で変わる表記の違い（DeviceNotation）だけの組は出さない
// ・same：空白・記号・うしろの「(都道府県)」・「※振替公演」・都市名の漢字/ローマ字（東京/TOKYO）の違い
// ・contains：片方の名前がもう片方に含まれる（フルの呼び名・ホール名・かっこの注記などが付いている）
// ・schedule：Yuki's Setlists の公演の会場が、紐付いたツアーのその日のスケジュールの会場と違う
// 会場名は Yuki's Setlists・参加記録・Database のスケジュールから集め、会場の別名（VenueAlias）でまとめたあとで比べる。
// 全アーティストのデータ（スケジュール・スケジュールの無いツアー・Yuki's Setlists・参加記録）から組を出す（artists：どちらかの名前を使っているアーティストの名前）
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

        return Cache::remember('venue_mismatch:v11:' . sha1($version), 86400, fn () => static::build());
    }

    private static function build(): array
    {
        // 会場名ごとに、その名前を使っているツアー・公演（通知に出す）
        // どこに書いてある名前か（Yuki's Setlists・Database・参加記録）も覚える（会場の別名のダイアログの見出しに使う）
        $tours = [];
        $sources = [];
        $artists = [];
        $add = function ($venue, $title, $source, $artistId = null) use (&$tours, &$sources, &$artists) {
            $venue = trim((string) $venue);
            $title = trim((string) $title);
            if ($venue === '') {
                return;
            }
            $name = VenueAlias::resolve($venue);
            $tours[$name] ??= [];
            $sources[$name][$source] = true;
            if ($artistId) {
                $artists[$name][$artistId] = true;
            }
            if ($title !== '') {
                $tours[$name][$title] = true;
            }
        };
        foreach (SlSetlist::with('artist:id,name')->get(['venue', 'title', 'artist_id', 'fes']) as $setlist) {
            // フェスの artist_id は最初の出演者なので、同じアーティストの判定には使わない
            $add($setlist->venue, $setlist->fes ? $setlist->title : static::tourName($setlist->artist?->name, $setlist->title), "Yuki's Setlists", $setlist->fes ? null : $setlist->artist_id);
        }
        foreach (ExternalUserAttendance::with(['dbConcert.artist:id,name', 'userConcert.artist:id,name'])->get() as $attendance) {
            $tour = $attendance->dbConcert ?? $attendance->userConcert;
            $add($attendance->venue, $tour ? static::tourName($tour->artist?->name, $tour->title) : null, '参加記録', $attendance->dbConcert?->artist_id);
        }
        foreach (DbConcert::with('artist:id,name')->get() as $concert) {
            $entries = $concert->schedule ? $concert->parseScheduleEntries() : [];
            foreach ($entries as $entry) {
                $add($entry['venue'] ?? null, static::tourName($concert->artist?->name, $concert->title), 'Database', $concert->artist_id);
            }
            // スケジュールの無いツアーは、ツアーの会場名
            if (!$entries) {
                $add($concert->venue, static::tourName($concert->artist?->name, $concert->title), 'Database', $concert->artist_id);
            }
        }
        $resolved = array_keys($tours);
        $artistNames = \App\Models\Artist::pluck('name', 'id')->all();
        $shared = fn ($a, $b) => array_values(array_filter(array_map(fn ($id) => $artistNames[$id] ?? null, array_keys(($artists[$a] ?? []) + ($artists[$b] ?? []))))); 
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
                if (DeviceNotation::fold($resolved[$i]) === DeviceNotation::fold($resolved[$j])) {
                    continue;
                }
                if ($a === $b) {
                    $pairs[] = static::pair($resolved[$i], $resolved[$j], 'same', null, $tours, $sources) + ['artists' => $shared($resolved[$i], $resolved[$j])];
                    continue;
                }
                [$short, $long] = mb_strlen($a) <= mb_strlen($b) ? [$a, $b] : [$b, $a];
                // フェスなどの複数会場の一覧（「〇〇会場 [A / B]」「A / B」）と、その中の1つの会場は類似としない
                if (static::isVenueList($resolved[$i]) || static::isVenueList($resolved[$j])) {
                    continue;
                }
                if (mb_strlen($short) >= 5 && str_contains($long, $short)) {
                    $pairs[] = static::pair($resolved[$i], $resolved[$j], 'contains', null, $tours, $sources) + ['artists' => $shared($resolved[$i], $resolved[$j])];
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
            if ($venues->isEmpty() || $venues->contains($mine) || $venues->contains(fn ($v) => DeviceNotation::fold($v) === DeviceNotation::fold($mine))) {
                continue;
            }
            foreach ($venues as $venue) {
                if (!isset($seen[static::pairId($mine, $venue)])) {
                    $seen[static::pairId($mine, $venue)] = true;
                    $pairs[] = static::pair($mine, $venue, 'schedule', str_replace('-', '.', $date) . ' ' . $setlist->title, $tours, $sources) + ['artists' => array_values(array_filter([$artistNames[$setlist->artist_id] ?? null]))];
                }
            }
        }

        return $pairs;
    }

    // フェスなどの複数会場の一覧の名前（「 / 」で区切った会場名、かっこの中に「/」で区切った会場名）
    private static function isVenueList(string $name): bool
    {
        return (bool) preg_match('/\s[\/／]\s|[\[［][^\]］]*[\/／][^\]］]*[\]］]/u', $name);
    }

    // a_tours・b_tours：その名前を使っているツアー・公演（5件まで）と、全部の数
    // a_from・b_from：その名前が書いてある所（「Yuki's Setlists・Database」）
    private static function pair(string $a, string $b, string $reason, ?string $note, array $tours, array $sources): array
    {
        $list = fn ($name) => array_keys($tours[$name] ?? []);
        $from = fn ($name) => implode('・', array_keys($sources[$name] ?? []));

        return ['a' => $a, 'b' => $b, 'reason' => $reason, 'note' => $note,
            'a_from' => $from($a), 'b_from' => $from($b),
            'a_tours' => array_slice($list($a), 0, 5), 'a_count' => count($list($a)),
            'b_tours' => array_slice($list($b), 0, 5), 'b_count' => count($list($b))];
    }

    // 組の順番に関係なく同じ値（通知の × の記録に使う）
    public static function pairId(string $a, string $b): string
    {
        $names = [$a, $b];
        sort($names);

        return sha1(implode("\n", $names));
    }

    // ツアー名だけ（アーティスト名は付けない）
    private static function tourName(?string $artist, ?string $title): string
    {
        return trim((string) $title);
    }

    private static function looseKey(string $name): string
    {
        $key = VenueAlias::key($name);
        $key = preg_replace('/※.*$/u', '', $key);
        $key = strtr($key, static::CITIES);

        return preg_replace('/[^\p{L}\p{N}]/u', '', $key);
    }
}
