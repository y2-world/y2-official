<?php

namespace App\Support;

use App\Models\DbConcert;
use App\Models\ExternalUserAttendance;
use App\Models\SlSetlist;
use App\Models\UserConcert;
use App\Models\VenueAlias;

// 会場の別名の書き方を、データの方で会場名にそろえる（会場の別名の編集画面の「1つに統合」）。
// 書き換えるのは Yuki's Setlists の公演の会場名、Database のツアーの会場名とスケジュールの中の会場名、マイページの参加記録・ライブ（会場名とスケジュール）の会場名
class VenueUnifier
{
    // 名前ごとの件数：[名前 => ['sl' => 件数, 'db' => 件数, 'attendance' => 件数], …]
    public static function counts(array $names): array
    {
        $counts = array_fill_keys($names, ['sl' => 0, 'db' => 0, 'attendance' => 0]);
        foreach (SlSetlist::whereIn('venue', $names)->pluck('venue') as $venue) {
            $counts[$venue]['sl']++;
        }
        foreach (static::scheduleHits($names) as $hit) {
            $counts[$hit['venue']]['db']++;
        }
        foreach (DbConcert::whereIn('venue', $names)->pluck('venue') as $venue) {
            $counts[$venue]['db']++;
        }
        foreach (ExternalUserAttendance::whereIn('venue', $names)->pluck('venue') as $venue) {
            $counts[$venue]['attendance']++;
        }

        return $counts;
    }

    // どこにも使われていない別名の id（Yuki's Setlists・Database・参加記録のどれにも無い書き方）。データが変わるまで覚えておく
    public static function unusedAliasIds(): array
    {
        $version = implode('|', [
            SlSetlist::max('updated_at'), SlSetlist::count(),
            ExternalUserAttendance::max('updated_at'), ExternalUserAttendance::count(),
            DbConcert::max('updated_at'), DbConcert::count(),
            VenueAlias::max('updated_at'), VenueAlias::count(),
        ]);

        return \Illuminate\Support\Facades\Cache::remember('venue_unused_aliases:v1:' . sha1($version), 86400, function () {
            $aliases = VenueAlias::pluck('alias', 'id');
            $counts = static::counts($aliases->unique()->values()->all());

            return $aliases->filter(fn ($alias) => array_sum($counts[$alias] ?? []) === 0)->keys()->all();
        });
    }

    // どの公演にも使われていない会場名の組：[組の最初の行の id, …]（未使用のタブで、別名から会場名を選び直す）。
    // 別名が1つだけの組は選ぶまでもないので、ここで自動で直す（使われていない会場名を外し、残った別名をそのまま会場名にする＝組は無くなる）。
    // 別名が2つ以上の組だけを返す
    public static function unusedMainIds(): array
    {
        static::fixSingleUnusedMains();

        $version = implode('|', [
            SlSetlist::max('updated_at'), SlSetlist::count(),
            ExternalUserAttendance::max('updated_at'), ExternalUserAttendance::count(),
            DbConcert::max('updated_at'), DbConcert::count(),
            VenueAlias::max('updated_at'), VenueAlias::count(),
        ]);

        return \Illuminate\Support\Facades\Cache::remember('venue_unused_mains:v1:' . sha1($version), 86400, function () {
            $mains = VenueAlias::selectRaw('venue, min(id) as id')->groupBy('venue')->pluck('id', 'venue');
            $counts = static::counts($mains->keys()->all());

            return $mains->filter(fn ($id, $venue) => array_sum($counts[$venue] ?? []) === 0)->values()->all();
        });
    }

    // 会場名が使われていない組のうち、別名が1つだけの組を直す（会場名を外す。残った1つの名前は組にしなくてよい）。データが変わったときだけ調べる
    private static function fixSingleUnusedMains(): void
    {
        $version = implode('|', [
            SlSetlist::max('updated_at'), SlSetlist::count(),
            ExternalUserAttendance::max('updated_at'), ExternalUserAttendance::count(),
            DbConcert::max('updated_at'), DbConcert::count(),
            VenueAlias::max('updated_at'), VenueAlias::count(),
        ]);
        $key = 'venue_single_unused_mains_checked:v1:' . sha1($version);
        if (\Illuminate\Support\Facades\Cache::has($key)) {
            return;
        }
        $groups = VenueAlias::get(['venue', 'alias'])->groupBy('venue')->filter(fn ($rows) => $rows->count() === 1);
        $counts = $groups->isEmpty() ? [] : static::counts($groups->keys()->all());
        $fixed = false;
        foreach ($groups as $venue => $rows) {
            if (array_sum($counts[$venue] ?? []) === 0) {
                VenueAlias::where('venue', $venue)->delete();
                $fixed = true;
            }
        }
        if ($fixed) {
            VenueAlias::flushCache();
        } else {
            \Illuminate\Support\Facades\Cache::put($key, true, 86400);
        }
    }

    // 未使用のタブの件数（未使用の別名と、未使用の会場名の組）
    public static function unusedCount(): int
    {
        return count(static::unusedAliasIds()) + count(static::unusedMainIds());
    }

    // 名前ごとの内訳：[名前 => ['Database' => ['アーティスト名' => ['2024.06.22　ツアー名', …], …], 'Yuki's Setlists' => …, '参加記録' => …], …]
    public static function details(array $names): array
    {
        $date = fn ($d) => $d ? str_replace('-', '.', substr((string) $d, 0, 10)) : '';
        $rows = array_fill_keys($names, []);
        // url：その公演の編集画面（参加記録は付けない）
        $add = function ($name, $where, $artist, $d, $title, $url = null) use (&$rows, $date) {
            // アーティスト名で分ける（アーティストが無いもの＝混合フェスは見出しなしの空のキー）
            $rows[$name][$where][(string) $artist][] = ['sort' => (string) $d, 'text' => $date($d) . '　' . $title, 'url' => $url];
        };
        $hits = static::scheduleHits($names);
        $concerts = DbConcert::with('artist')->whereIn('id', collect($hits)->pluck('concert'))->get()->keyBy('id');
        foreach ($hits as $hit) {
            $c = $concerts[$hit['concert']] ?? null;
            $add($hit['venue'], 'Database', $c?->artist?->name, $hit['date'], $c?->title ?? '', $c ? \App\Filament\Resources\DbConcertResource::getUrl('edit', ['record' => $c->id]) : null);
        }
        foreach (DbConcert::with('artist')->whereIn('venue', $names)->get() as $c) {
            $add($c->venue, 'Database', $c->artist?->name, $c->date1, $c->title, \App\Filament\Resources\DbConcertResource::getUrl('edit', ['record' => $c->id]));
        }
        foreach (SlSetlist::with('artist')->whereIn('venue', $names)->get() as $sl) {
            $add($sl->venue, "Yuki's Setlists", $sl->artist?->name, $sl->date, $sl->title, \App\Filament\Resources\SlSetlistResource::getUrl('edit', ['record' => $sl->id]));
        }
        foreach (ExternalUserAttendance::whereIn('venue', $names)->get() as $a) {
            $tour = $a->attendedTour;
            $add($a->venue, '参加記録', data_get($tour, 'artist.name'), $a->attended_date, $tour?->title ?? '');
        }
        // アーティスト名の順、その中は日付の順
        foreach ($rows as &$byWhere) {
            foreach ($byWhere as &$byArtist) {
                ksort($byArtist);
                foreach ($byArtist as &$list) {
                    usort($list, fn ($x, $y) => strcmp($x['sort'], $y['sort']));
                    $list = array_map(fn ($x) => ['text' => $x['text'], 'url' => $x['url']], $list);
                }
                unset($list);
            }
            unset($byArtist);
        }
        unset($byWhere);

        return $rows;
    }

    // $names の書き方を $target に書き換える。書き換えた件数を返す
    public static function rewrite(array $names, string $target): int
    {
        $names = array_values(array_diff($names, [$target]));
        if (!$names) {
            return 0;
        }
        $changed = 0;
        foreach (SlSetlist::whereIn('venue', $names)->get() as $setlist) {
            $setlist->venue = $target;
            $setlist->save();
            $changed++;
        }
        foreach (DbConcert::whereIn('venue', $names)->get() as $concert) {
            $concert->venue = $target;
            $concert->save();
            $changed++;
        }
        // 参加記録（本人への通知などは出さないよう、まとめて書き換える）
        $changed += ExternalUserAttendance::whereIn('venue', $names)->update(['venue' => $target]);
        foreach (collect(static::scheduleHits($names))->groupBy('concert') as $concertId => $hits) {
            $concert = DbConcert::find($concertId);
            $lines = preg_split('/\r\n|\r|\n/', (string) $concert->schedule);
            foreach ($hits->unique('line') as $hit) {
                if (($pos = mb_strpos($lines[$hit['line']], $hit['venue'])) !== false) {
                    $lines[$hit['line']] = mb_substr($lines[$hit['line']], 0, $pos) . $target . mb_substr($lines[$hit['line']], $pos + mb_strlen($hit['venue']));
                    $changed++;
                }
            }
            $concert->schedule = implode("\n", $lines);
            $concert->save();
        }
        // マイページのライブの会場名・スケジュール
        $changed += UserConcert::whereIn('venue', $names)->update(['venue' => $target]);
        foreach (static::userScheduleHits($names) as $concertId => $lineNumbers) {
            $concert = UserConcert::find($concertId);
            $lines = preg_split('/\r\n|\r|\n/', (string) $concert->schedule);
            foreach ($lineNumbers as $line) {
                foreach ($names as $old) {
                    if (($pos = mb_strpos($lines[$line], $old)) !== false) {
                        $lines[$line] = mb_substr($lines[$line], 0, $pos) . $target . mb_substr($lines[$line], $pos + mb_strlen($old));
                        $changed++;
                        break;
                    }
                }
            }
            // 保存のときのスケジュールの整形を通さない（ほかの行を変えないよう）
            UserConcert::whereKey($concertId)->update(['schedule' => implode("\n", $lines)]);
        }
        static::carryPrefecture($names, $target);

        return $changed;
    }

    // 書き換えた先の会場名に都道府県が無ければ、書き換えた表記に登録してあった都道府県（と国）を移す（地図・通知で未設定にならないよう）
    public static function carryPrefecture(array $names, string $target): void
    {
        $current = \App\Models\VenuePrefecture::where('venue', $target)->first();
        if ($current?->prefecture) {
            return;
        }
        $source = \App\Models\VenuePrefecture::whereIn('venue', array_values(array_diff($names, [$target])))->whereNotNull('prefecture')->orderBy('id')->first();
        if (!$source) {
            return;
        }
        \App\Models\VenuePrefecture::updateOrCreate(['venue' => $target], ['prefecture' => $source->prefecture, 'country' => $source->country]);
    }

    // 会場メニューの編集で会場名を変えたとき：$old で書いてある公演を $new に書き換える（rewrite と同じ範囲）。書き換えた件数を返す
    public static function rename(string $old, string $new): int
    {
        return static::rewrite([$old], $new);
    }

    // rename で書き換える件数
    public static function renameCount(string $name): int
    {
        return array_sum(static::counts([$name])[$name])
            + UserConcert::where('venue', $name)->count()
            + collect(static::userScheduleHits([$name]))->sum(fn ($lines) => count($lines));
    }

    // マイページのライブのスケジュールで $names のどれかが会場名になっている行：[ライブの id => [行, …]]
    private static function userScheduleHits(array $names): array
    {
        $hits = [];
        foreach (UserConcert::whereNotNull('schedule')->get() as $concert) {
            foreach ($concert->parseScheduleEntries(true) as $entry) {
                if (in_array(trim((string) ($entry['venue'] ?? '')), $names, true)) {
                    $hits[$concert->id][$entry['line']] = $entry['line'];
                }
            }
        }

        return array_map('array_values', $hits);
    }

    // スケジュールで $names のどれかが会場名になっている行（同じ行の何日かは1つ）
    // 公開側でこの名前（会場名・別名）の会場を見られるページ：[ラベル => URL]。
    // Database は全アーティストの会場ページ（ツアーと単発ライブ。今の会場名へ自動で移る）、Yuki's Setlists は会場のページ
    public static function siteLinks(array $names): array
    {
        static $memo = [];
        $memoKey = implode("\n", $names);
        if (isset($memo[$memoKey])) {
            return $memo[$memoKey];
        }
        $index = static::concertIdsByVenue();
        $concertIds = collect($names)->flatMap(fn ($name) => $index[$name] ?? [])
            ->merge(DbConcert::whereIn('venue', $names)->pluck('id'))->unique();
        $links = [];
        if (DbConcert::whereIn('id', $concertIds)->whereIn('type', ['0', '1', '2'])->exists()) {
            $links['Database'] = route('database.all_venues', ['keyword' => $names[0]]);
        }
        // Database のページがあればそれだけ（選ぶ画面を出さない）。無ければ Yuki's Setlists の会場のページ
        if (!$links && SlSetlist::whereIn('venue', $names)->exists()) {
            $links["Yuki's Setlists"] = url('/venue?keyword=' . urlencode($names[0]));
        }

        return $memo[$memoKey] = $links;
    }

    // スケジュールの会場名ごとのツアー：[会場名 => [ツアーの id, …]]。一覧の行ごとに使うので、ツアーが変わるまで覚えておく
    private static function concertIdsByVenue(): array
    {
        $version = DbConcert::max('updated_at') . '|' . DbConcert::count();

        return \Illuminate\Support\Facades\Cache::remember('venue_unifier:concerts_by_venue:' . sha1($version), 86400, function () {
            $index = [];
            foreach (DbConcert::whereNotNull('schedule')->get(['id', 'schedule', 'date1', 'date2']) as $concert) {
                foreach ($concert->parseScheduleEntries() as $entry) {
                    $venue = trim((string) ($entry['venue'] ?? ''));
                    if ($venue !== '') {
                        $index[$venue][$concert->id] = $concert->id;
                    }
                }
            }

            return array_map('array_values', $index);
        });
    }

    private static function scheduleHits(array $names): array
    {
        $hits = [];
        foreach (DbConcert::whereNotNull('schedule')->get() as $concert) {
            foreach ($concert->parseScheduleEntries(true) as $entry) {
                $venue = trim((string) ($entry['venue'] ?? ''));
                $key = $concert->id . ':' . $entry['line'];
                if (in_array($venue, $names, true) && !isset($hits[$key])) {
                    $hits[$key] = ['concert' => $concert->id, 'line' => $entry['line'], 'venue' => $venue, 'date' => $entry['date']];
                }
            }
        }

        return array_values($hits);
    }
}
