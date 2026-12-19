<?php

namespace App\Support;

use App\Models\DbSetlist;
use App\Models\DbSetlistRow;
use App\Models\UserSetlist;
use Illuminate\Support\Collection;

// 曲ごとのツアー一覧で、ツアーの全パターンではやっていない曲のとき、ツアー名の下に出す「やったパターン」の名前。
// 段（グループ）のタイトルがあって、その段のパターンを全部やっていれば、パターン名の代わりに段のタイトル
//（段の区切りはセトリのページと同じ：DbSetlistRow の (row, order_no) からそのグループが始まる。マイページのアーティストのセトリには段のタイトルがない）
class PartialPatterns
{
    // $played：その曲が入っているパターン（DbSetlist か UserSetlist）。返り値：ツアー id（UserSetlist は user_concert_id） => [名前, ...]（1公演1つ。画面では1行ずつ出す）
    // $withVenue：会場が1つのライブでも公演日に会場名を付ける（Database の曲のページだけ）
    // その曲がツアーの1つのパターンにしか入っていないとき、そのパターン（ツアーのリンクはそのセトリを開く。2つ以上なら Summary のまま）。
    // 返り値：ツアー id（UserSetlist は user_concert_id） => パターンの id。パターンが1つだけのツアーは入れない
    public static function onlyOne(Collection $played): array
    {
        if ($played->isEmpty()) {
            return [];
        }
        $isUser = $played->first() instanceof UserSetlist;
        $key = $isUser ? 'user_concert_id' : 'tour_id';
        $playedIds = $played->groupBy($key)->map(fn ($setlists) => $setlists->pluck('id')->unique()->values())
            ->filter(fn ($ids) => $ids->count() === 1);
        if ($playedIds->isEmpty()) {
            return [];
        }
        $patternCounts = ($isUser ? UserSetlist::query() : DbSetlist::query())->whereIn($key, $playedIds->keys())
            ->selectRaw($key . ', count(*) as c')->groupBy($key)->pluck('c', $key);

        return $playedIds->filter(fn ($ids, $tourId) => ($patternCounts[$tourId] ?? 0) > 1)
            ->map(fn ($ids) => $ids->first())->all();
    }

    public static function of(Collection $played, bool $withVenue = false): array
    {
        if ($played->isEmpty()) {
            return [];
        }
        $isUser = $played->first() instanceof UserSetlist;
        $key = $isUser ? 'user_concert_id' : 'tour_id';
        $tourIds = $played->pluck($key)->unique();
        $patternsByTour = ($isUser ? UserSetlist::query() : DbSetlist::query())->whereIn($key, $tourIds)
            ->get(['id', $key, 'order_no', 'row', 'subtitle', 'schedule_dates', 'tab_artist_id', 'tab_label'])->groupBy($key);
        $groupTitlesByTour = $isUser ? collect() : DbSetlistRow::whereIn('tour_id', $tourIds)->get()->groupBy('tour_id');

        $result = [];
        foreach ($played->groupBy($key) as $tourId => $playedInTour) {
            // タブのパターン（共演コーナーなど、同じ公演の一部）は公演の違いではないので、タブでないパターンだけで比べる。
            // タブのパターンでやった曲は、タブの名前（「コブクロ×絢香」）を出す
            $patterns = ($patternsByTour[$tourId] ?? collect())->sortBy(fn ($p) => [$p->row ?? 1, $p->order_no])->values();
            $all = $patterns->reject(fn ($p) => $p->isTab())->values();
            $tabIds = $patterns->filter(fn ($p) => $p->isTab())->pluck('id')->all();
            $playedTabs = $patterns->filter(fn ($p) => $p->isTab() && $playedInTour->contains('id', $p->id))->values();
            $playedMain = $playedInTour->reject(fn ($p) => in_array($p->id, $tabIds, true))->unique('id');
            $tabNames = $playedTabs->map(fn ($p) => (string) $p->tabName())->filter()->values()->all();
            if ($playedMain->count() >= $all->count()) {
                if ($tabNames && $playedMain->isEmpty()) {
                    $result[$tourId] = $tabNames;
                }
                continue;
            }
            $playedIds = $playedMain->pluck('id')->all();
            // 公演日（「5.30 大阪城ホール」1公演1行）とタイトル。どちらも無ければ「パターンN」
            $label = fn ($p) => \App\Support\PatternTitle::textLines($p, $withVenue) ?: ['パターン' . ($all->search(fn ($x) => $x->id === $p->id) + 1)];
            $titles = ($groupTitlesByTour[$tourId] ?? collect())->groupBy('row')->map(fn ($rows) => $rows->pluck('title', 'order_no'));
            $names = [];
            // 公演日だけが並ぶとき（段のタイトル・パターンのタイトルが無い）は、パターンをまたいで日付の順に並べ直す（公演日 => 1行）
            $datedLines = [];
            $onlyDates = true;
            foreach ($all->groupBy(fn ($p) => $p->row ?? 1) as $row => $rowPatterns) {
                $rowTitles = $titles[$row] ?? collect();
                $groups = [];
                foreach ($rowPatterns->sortBy('order_no') as $p) {
                    if ($rowTitles->has($p->order_no) || empty($groups)) {
                        $groups[] = ['title' => $rowTitles[$p->order_no] ?? null, 'items' => []];
                    }
                    $groups[count($groups) - 1]['items'][] = $p;
                }
                foreach ($groups as $g) {
                    $playedInGroup = array_values(array_filter($g['items'], fn ($p) => in_array($p->id, $playedIds, true)));
                    if (!$playedInGroup) {
                        continue;
                    }
                    if ($g['title'] && count($playedInGroup) === count($g['items'])) {
                        $names[] = $g['title'];
                        $onlyDates = false;
                    } else {
                        foreach ($playedInGroup as $p) {
                            array_push($names, ...$label($p));
                            $byKey = \App\Support\PatternTitle::dateLabelsByKey($p, $withVenue);
                            if ($byKey === [] || trim(strip_tags((string) $p->subtitle)) !== '') {
                                $onlyDates = false;
                            }
                            $datedLines += $byKey;
                        }
                    }
                }
            }
            if ($onlyDates && $datedLines) {
                // 同じ日は 1部・2部…、昼公演 → 夜公演の順（文字の順だと夜が先になる）
                $sortKey = fn ($key) => str_replace(['昼公演', '夜公演'], ['0', '1'], $key);
                uksort($datedLines, fn ($a, $b) => strcmp($sortKey($a), $sortKey($b)));
                $names = array_values($datedLines);
            }
            $result[$tourId] = array_merge($names, $tabNames);
        }

        return $result;
    }
}
