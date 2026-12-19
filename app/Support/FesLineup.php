<?php

namespace App\Support;

use App\Models\DbConcert;
use App\Models\DbSetlist;
use Illuminate\Support\Collection;

// Database のフェス・イベント：同じ名前のライブを持っているアーティストを、同じフェスの出演者としてまとめる。
// フェス・イベントはアーティストごとに別のライブとして登録しているので、ライブ名で結び付ける
// （空白・全角半角・波ダッシュ（〜・～）・' と ’ の違いは無視する。年が名前に入っているフェスは年ごとに分かれる）。
// 出た日と会場はスケジュールから（スケジュールが無いライブは期間から）。// 開いているライブのアーティストと同じ日・同じ会場に出たアーティストには印（同じ日に見られた人）
class FesLineup
{
    /**
     * @return Collection<int, array{artist_id: int, name: string, url: ?string, current: bool, sameDay: bool, dates: string}> 2組以上いなければ空（フェス・イベントは1組でも）
     */
    public static function for(DbConcert $concert): Collection
    {
        $key = static::key($concert->title);
        $concerts = DbConcert::with('artist')->get()
            ->filter(fn ($other) => $other->artist && static::key($other->title) === $key)
            // フェスでないゲスト出演（ほかのアーティストのワンマンに出たもの）は、相手（メインアーティスト）のライブのページには並べない。
            // ゲスト出演のページには、メインアーティストを並べる
            ->reject(fn ($other) => $other->id !== $concert->id && static::isGuestOnly($other) && !static::isGuestOnly($concert))
            // 同じアーティストに同じ名前のライブが複数あるとき（毎年の同じ名前のイベントなど）は開いているライブを残す
            ->sortBy(fn ($other) => $other->id === $concert->id ? 0 : 1)
            ->unique('artist_id');

        $entries = $concerts->mapWithKeys(fn ($other) => [$other->id => collect($other->parseScheduleEntries())
            ->filter(fn ($entry) => !empty($entry['date']))
            ->map(fn ($entry) => ['date' => substr((string) $entry['date'], 0, 10), 'venue' => (string) ($entry['venue'] ?? '')])
            ->unique('date')->sortBy('date')->values()]);
        $mine = $entries[$concert->id] ?? collect();
        $sameDayAs = fn ($list) => $list->contains(fn ($entry) => $mine->contains(
            fn ($own) => $own['date'] === $entry['date'] && static::sameVenue($own['venue'], $entry['venue'])));

        // ゲスト出演はメインアーティストの名前で出すが、メインアーティスト本人のライブも並ぶときは、同じ名前が2つになるのでゲストのアーティスト名で出す
        // ほかのアーティストのライブにタブのパターン（共演コーナーなど）があれば、そのアーティストの右隣にタブも並べる（押すとそのライブのそのタブへ）
        $tabsByConcert = DbSetlist::with('tabArtist')->whereIn('tour_id', $concerts->pluck('id')->reject(fn ($id) => $id === $concert->id))
            ->orderBy('order_no')->orderBy('row')->get()
            ->groupBy('tour_id')
            ->map(fn ($setlists, $tourId) => DbSetlist::splitTabs($setlists)['tabs']
                ->filter(fn ($tab) => $tab['setlists']->contains(fn ($model) => !empty($model->setlist) || !empty($model->encore)))
                ->map(fn ($tab) => ['name' => $tab['name'], 'url' => route('live.show', $tourId) . '?part=' . $tab['key']])
                ->values()->all());

        $artistNames = $concerts->map(fn ($other) => ArtistLink::normalize((string) $other->artist?->name))->all();
        $rows = $concerts->map(fn ($other) => [
            'artist_id' => (int) $other->artist_id,
            'name' => filled($other->guest_of) && in_array(ArtistLink::normalize((string) $other->guest_of), $artistNames, true)
                ? $other->artist?->name
                : $other->stageName(),
            'url' => route('live.show', $other->id),
            'current' => $other->id === $concert->id,
            'sameDay' => $other->id !== $concert->id && $sameDayAs($entries[$other->id]),
            'dates' => static::dateLabel($entries[$other->id]->pluck('date')->all()),
            'first' => $entries[$other->id]->first()['date'] ?? substr((string) $other->date1, 0, 10),
            'tabs' => $tabsByConcert[$other->id] ?? [],
        ])->values();
        // フェス・ゲスト出演のイベント（type 2）は1組だけでも出す。フェスのチェックなしのイベントは出さない。ほかのライブは2組以上いるときだけ。
        // ゲスト出演でメインアーティストの名前が空なら出さない
        $isEvent = (int) $concert->type === 2;
        $fesEvent = $isEvent && ($concert->fes || $concert->is_guest);
        $noName = $concert->is_guest && blank($concert->guest_of);
        if ($noName || ($isEvent && !$fesEvent) || $rows->count() < ($fesEvent ? 1 : 2)) {
            return collect();
        }

        return $rows->sortBy(fn ($row) => [$row['first'], $row['artist_id']])->values();
    }

    // フェスでないゲスト出演（ゲスト出演で、フェスのチェックなし）
    private static function isGuestOnly(DbConcert $concert): bool
    {
        return $concert->is_guest && !$concert->fes;
    }

    public static function key(?string $title): string
    {
        return preg_replace('/[〜～~’‘`\']/u', '~', ArtistLink::normalize((string) $title));
    }

    // 会場の書き方が違うことがある（「SUMMER SONIC 2019会場 [ZOZOマリンスタジアム / 幕張メッセ]」と「ZOZOマリンスタジアム」など）ので、
    // どちらかがもう一方を含んでいれば同じ会場。会場が無いときは日付だけで決める。
    // 最後のホールの番号（「1～4ホール」「1・2・3・4ホール」など）は書き方がまちまちなので外して比べる
    // 1つのフェスの会場の中の別々の場所（ap bank fes のつま恋は「多目的広場・スポーツ広場」の両方）。どちらで書いても同じ会場にする
    private const SAME_SITE = [
        'つま恋' => ['つま恋多目的広場', 'つま恋スポーツ広場'],
    ];

    private static function sameVenue(string $a, string $b): bool
    {
        $hall = '/[0-9・～〜~\-,、]+ホール$/u';
        $a = preg_replace($hall, '', ArtistLink::normalize($a));
        $b = preg_replace($hall, '', ArtistLink::normalize($b));
        foreach (static::SAME_SITE as $site => $places) {
            $places = array_map(fn ($place) => ArtistLink::normalize($place), $places);
            $a = in_array(str_replace(' ', '', $a), $places, true) ? ArtistLink::normalize($site) : $a;
            $b = in_array(str_replace(' ', '', $b), $places, true) ? ArtistLink::normalize($site) : $b;
        }

        return $a === '' || $b === '' || str_contains($a, $b) || str_contains($b, $a);
    }

    // 出た日（7/14〜16・8/4〜5 のように、続いた日はまとめる。年はフェス名にあるので出さない）
    private static function dateLabel(array $dates): string
    {
        $ranges = [];
        foreach ($dates as $date) {
            $last = $ranges ? $ranges[count($ranges) - 1] : null;
            if ($last && date('Y-m-d', strtotime($last[1] . ' +1 day')) === $date) {
                $ranges[count($ranges) - 1][1] = $date;
            } else {
                $ranges[] = [$date, $date];
            }
        }

        return implode('・', array_map(function ($range) {
            [$from, $to] = $range;
            $label = (int) substr($from, 5, 2) . '/' . (int) substr($from, 8, 2);
            if ($to !== $from) {
                $label .= '〜' . (substr($to, 5, 2) === substr($from, 5, 2) ? '' : (int) substr($to, 5, 2) . '/') . (int) substr($to, 8, 2);
            }

            return $label;
        }, $ranges));
    }
}
