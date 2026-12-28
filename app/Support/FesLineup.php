<?php

namespace App\Support;

use App\Models\DbConcert;
use App\Models\DbSetlist;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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
        $concerts = static::members($concert);
        $entries = static::entries($concerts);
        $positions = static::positions($key);
        $mine = $entries[$concert->id] ?? collect();
        $sameDayAs = fn ($list) => $list->contains(fn ($entry) => $mine->contains(
            fn ($own) => $own['date'] === $entry['date'] && static::sameVenue($own['venue'], $entry['venue'])));

        // ゲスト出演はメインアーティストの名前で出すが、メインアーティスト本人のライブも並ぶときは、同じ名前が2つになるのでゲストのアーティスト名で出す
        // ほかのアーティストのライブにタブのパターン（共演コーナーなど）があれば、そのアーティストの右隣にタブも並べる（押すとそのライブのそのタブへ）
        // タブとアーティストの名前は、そのライブのパターン番号の順（position。アーティストの名前は mainPosition）
        // 開いているライブも入れる（出演順が入っているかを、分けた出番のキーでも見るため。ボタンはライブのページ側で作る）
        $splitByConcert = DbSetlist::with('tabArtist')->whereIn('tour_id', $concerts->pluck('id'))
            ->orderBy('row')->orderBy('order_no')->get()
            ->groupBy('tour_id')
            // 同じ日の別々の出番（オープニングと本編など）は、アーティスト名のボタンを1つずつ
            ->map(fn ($setlists, $tourId) => DbSetlist::separateSameDayMains(DbSetlist::splitTabs($setlists), $concerts->firstWhere('id', $tourId)?->stageName()));
        $tabsByConcert = $splitByConcert->map(fn ($split, $tourId) => $split['tabs']
                ->filter(fn ($tab) => $tab['setlists']->contains(fn ($model) => !empty($model->setlist) || !empty($model->encore)))
                ->map(fn ($tab) => ['name' => $tab['name'], 'url' => route('live.show', $tourId) . '?part=' . $tab['key'], 'position' => $tab['position'], 'setlistId' => (int) $tab['setlists']->first()->id])
                ->values()->all());

        $artistNames = $concerts->map(fn ($other) => ArtistLink::normalize((string) $other->artist?->name))->all();
        $rows = $concerts->map(fn ($other) => [
            'concert_id' => (int) $other->id,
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
            'mainPosition' => $splitByConcert[$other->id]['mainPosition'] ?? -1,
            // 本編（タブでないパターン）のボタンを出すか。同じ日の別々の出番に分けたときは出さない（分けた出番はタブと同じに並ぶ）
            'hasMain' => !isset($splitByConcert[$other->id]) || $splitByConcert[$other->id]['main']->isNotEmpty() || $splitByConcert[$other->id]['tabs']->isEmpty(),
        ])->values();
        // アーティストの名前とタブの並び：イベントの出演順（最初に出た日）が入っていればその順、無ければパターン番号の順
        $rows = $rows->map(function ($row) use ($positions) {
            $order = static::buttonOrder($positions, $row['concert_id'], $row['first'],
                collect($row['tabs'])->mapWithKeys(fn ($tab) => [$tab['setlistId'] => $tab['position']])->all(), $row['mainPosition']);
            $row['mainPosition'] = $order['main'];
            $row['tabs'] = collect($row['tabs'])->map(fn ($tab) => ['position' => $order[$tab['setlistId']]] + $tab)->all();
            // ボタンをほかのアーティストと交互に並べるための値（オープニングだけ先に出た人など）。出演順が入っていればボタンごとの出演順、無ければアーティストの位置
            $keys = array_merge(['c' . $row['concert_id']], array_map(fn ($tab) => 's' . $tab['setlistId'], $row['tabs']));
            $row['eventOrdered'] = collect($keys)->contains(fn ($key) => isset($positions[$key][$row['first']]));
            $row['rowPosition'] = $positions['c' . $row['concert_id']][$row['first']] ?? PHP_INT_MAX;

            return $row;
        });
        // フェス・ゲスト出演のイベント（type 2）は1組だけでも出す。フェスのチェックなしのイベントは出さない。ほかのライブは2組以上いるときだけ。
        // ゲスト出演でメインアーティストの名前が空なら出さない
        $isEvent = (int) $concert->type === 2;
        $fesEvent = $isEvent && ($concert->fes || $concert->is_guest);
        $noName = $concert->is_guest && blank($concert->guest_of);
        if ($noName || ($isEvent && !$fesEvent) || $rows->count() < ($fesEvent ? 1 : 2)) {
            return collect();
        }

        // 出た日 → その日の出演順（「出演順を並べ替え」で入れたもの。入れていなければ後ろ）→ 登録順。何日か出た人は最初の日の出演順
        return $rows->sortBy(fn ($row) => [$row['first'], $positions['c' . $row['concert_id']][$row['first']] ?? PHP_INT_MAX, $row['artist_id']])
            ->map(fn ($row) => collect($row)->except('concert_id')->all())->values();
    }

    // 同じフェスのライブ（アーティストごとに1つ）
    public static function members(DbConcert $concert): Collection
    {
        $key = static::key($concert->title);

        return DbConcert::with('artist')->get()
            ->filter(fn ($other) => $other->artist && static::key($other->title) === $key)
            // フェスでないゲスト出演（ほかのアーティストのワンマンに出たもの）は、相手（メインアーティスト）のライブのページには並べない。
            // ゲスト出演のページも、メインアーティストのライブに出たものなので、ほかのライブは並べない（メインアーティストの名前だけを出す）
            ->reject(fn ($other) => $other->id !== $concert->id && (static::isGuestOnly($other) || static::isGuestOnly($concert)))
            // 同じアーティストに同じ名前のライブが複数あるとき（毎年の同じ名前のイベントなど）は開いているライブを残す
            ->sortBy(fn ($other) => $other->id === $concert->id ? 0 : 1)
            ->unique('artist_id');
    }

    // ライブ id => 出た日と会場（スケジュールから。無ければ期間から）
    private static function entries(Collection $concerts): Collection
    {
        return $concerts->mapWithKeys(fn ($other) => [$other->id => collect($other->parseScheduleEntries())
            ->filter(fn ($entry) => !empty($entry['date']))
            ->map(fn ($entry) => ['date' => substr((string) $entry['date'], 0, 10), 'venue' => (string) ($entry['venue'] ?? '')])
            ->unique('date')->sortBy('date')->values()]);
    }

    // ライブのページのボタン（アーティストの名前とタブ）の並べる値：イベントの出演順（その日）が入っていればそれ、無ければパターン番号の順。
    // $tabPositions：[タブのパターン id => パターン番号の順での位置]。戻り値：['main' => 値, パターン id => 値]（小さい順に並べる）
    public static function buttonOrder(array $positions, int $concertId, ?string $date, array $tabPositions, $mainPosition): array
    {
        $keys = array_merge(['c' . $concertId], array_map(fn ($id) => 's' . $id, array_keys($tabPositions)));
        $hasEventOrder = $date !== null && collect($keys)->contains(fn ($key) => isset($positions[$key][$date]));
        // 出演順が入っていないタブは、アーティストの位置に（その中はパターン番号の順）
        $value = fn ($key, $patternPosition) => $hasEventOrder
            ? [$positions[$key][$date] ?? $positions['c' . $concertId][$date] ?? PHP_INT_MAX, $patternPosition]
            : [0, $patternPosition];
        $order = ['main' => $value('c' . $concertId, $mainPosition ?? -1)];
        foreach ($tabPositions as $id => $patternPosition) {
            $order[$id] = $value('s' . $id, $patternPosition);
        }

        return $order;
    }

    // [出演順の行のキー => [日付 => 出演順]]。行のキーは、アーティスト（ライブ）なら「c ライブ id」、タブのパターンなら「s パターン id」
    public static function positions(string $key): array
    {
        $positions = [];
        foreach (DB::table('fes_lineup_orders')->where('fes_key', $key)->get() as $order) {
            $rowKey = $order->db_setlist_id ? 's' . $order->db_setlist_id : 'c' . $order->db_concert_id;
            $positions[$rowKey][substr((string) $order->date, 0, 10)] = (int) $order->position;
        }

        return $positions;
    }

    // 日付・会場ごとのまとまり（[['date', 'venue', 'concerts' => [['key', 'id', 'setlistId', 'artist_id', 'name', 'venue', 'patternIds'], …]], …]）。
    // 行はアーティスト（タブでないパターン。key は「c ライブ id」）と、タブのパターン（絢香×コブクロ など。key は「s パターン id」、setlistId あり）。
    // パターンの公演日（schedule_dates）があれば、その日のパターンだけ。タブでないパターンが無ければ、タブがあってもアーティストの行は出さない（パターンが1つも無ければ出す）。
    // 同じ日に別の会場でやるイベントがある（東京と大阪など）。会場の書き方が違えば別のまとまり。
    // まとまりの中は出演順（saveDay で入れたもの）→ 登録順 → パターン番号の順。まとまりは日付 → その日の出演順で最初の行の順。イベントのページと、管理画面のイベントの編集で使う
    public static function groups(DbConcert $concert): array
    {
        $members = static::members($concert)->keyBy('id');
        $positions = static::positions(static::key($concert->title));
        $artistNames = $members->map(fn ($other) => ArtistLink::normalize((string) $other->artist?->name))->all();
        $patterns = DbSetlist::with('tabArtist')->whereIn('tour_id', $members->keys())->orderBy('row')->orderBy('order_no')->get()->groupBy('tour_id');

        $days = [];
        foreach ($members as $id => $member) {
            // ライブのページのボタンと同じ名前（ゲスト出演はメインアーティストの名前。メインアーティストも並ぶときはゲストの名前）
            $name = filled($member->guest_of) && in_array(ArtistLink::normalize((string) $member->guest_of), $artistNames, true)
                ? (string) $member->artist?->name
                : (string) $member->stageName();
            foreach (collect($member->parseScheduleEntries())->filter(fn ($entry) => !empty($entry['date']))->groupBy(fn ($entry) => substr((string) $entry['date'], 0, 10)) as $date => $entries) {
                $venue = (string) ($entries->first()['venue'] ?? '');
                $split = DbSetlist::splitTabs(($patterns[$id] ?? collect())->filter(function ($model) use ($date) {
                    $days = array_filter((array) ($model->schedule_dates ?? []));
                    return $days === [] || collect($days)->contains(fn ($day) => str_starts_with((string) $day, $date));
                })->values());
                // 同じ日の別々の出番（オープニングと本編など）は、1つずつ別の行（名前はアーティスト名）
                $split = DbSetlist::separateSameDayMains($split, $name);
                $base = ['id' => (int) $id, 'artist_id' => (int) $member->artist_id, 'venue' => $venue];
                if ($split['main']->isNotEmpty() || $split['tabs']->isEmpty()) {
                    $days[$date][] = $base + ['key' => 'c' . $id, 'setlistId' => null, 'name' => $name,
                        'patternIds' => $split['main']->pluck('id')->map(fn ($v) => (int) $v)->all(), 'patternPosition' => $split['mainPosition'] ?? -1];
                }
                foreach ($split['tabs'] as $tab) {
                    $setlistId = (int) $tab['setlists']->first()->id;
                    $days[$date][] = $base + ['key' => 's' . $setlistId, 'setlistId' => $setlistId, 'name' => (string) $tab['name'],
                        'patternIds' => [$setlistId], 'patternPosition' => $tab['position']];
                }
            }
        }
        ksort($days);

        // 出演順が入っていないタブのパターンは、そのアーティストの行の位置に（その中はパターン番号の順）
        $position = fn ($row, $date) => $positions[$row['key']][$date] ?? $positions['c' . $row['id']][$date] ?? PHP_INT_MAX;
        $order = fn ($row, $date) => [$position($row, $date), $row['artist_id'], $row['patternPosition']];
        $groups = [];
        foreach ($days as $date => $rows) {
            foreach (collect($rows)->groupBy('venue') as $venue => $venueRows) {
                $groups[] = [
                    'date' => $date,
                    'venue' => (string) $venue,
                    'concerts' => $venueRows->sortBy(fn ($row) => $order($row, $date))->map(fn ($row) => collect($row)->except('patternPosition')->all())->values()->all(),
                ];
            }
        }
        usort($groups, fn ($a, $b) => [$a['date'], $position($a['concerts'][0], $a['date']), $a['venue']]
            <=> [$b['date'], $position($b['concerts'][0], $b['date']), $b['venue']]);

        return $groups;
    }

    // その日の出演順を保存する（$rowKeys：上から順。「c ライブ id」か「s タブのパターン id」）
    public static function saveDay(DbConcert $concert, string $date, array $rowKeys): void
    {
        $key = static::key($concert->title);
        $memberIds = static::members($concert)->pluck('id')->map(fn ($id) => (int) $id)->all();
        // タブのパターンと、同じ日の別々の出番として分けたパターン（「s パターン id」で来る）
        $tabConcert = DbSetlist::whereIn('tour_id', $memberIds)->get()
            ->mapWithKeys(fn ($model) => [(int) $model->id => (int) $model->tour_id]);
        $rows = [];
        foreach ($rowKeys as $rowKey) {
            if (preg_match('/^c(\d+)$/', (string) $rowKey, $m) && in_array((int) $m[1], $memberIds, true)) {
                $rows[] = ['db_concert_id' => (int) $m[1], 'db_setlist_id' => null];
            } elseif (preg_match('/^s(\d+)$/', (string) $rowKey, $m) && $tabConcert->has((int) $m[1])) {
                $rows[] = ['db_concert_id' => $tabConcert[(int) $m[1]], 'db_setlist_id' => (int) $m[1]];
            }
        }
        DB::transaction(function () use ($key, $date, $rows) {
            DB::table('fes_lineup_orders')->where('fes_key', $key)->where('date', $date)->delete();
            foreach ($rows as $index => $row) {
                DB::table('fes_lineup_orders')->insert($row + ['fes_key' => $key, 'date' => $date, 'position' => $index + 1, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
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
