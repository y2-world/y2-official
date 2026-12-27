<?php

namespace App\Support;

use App\Models\Artist;
use App\Models\DbConcert;
use App\Models\DbSetlist;
use App\Models\ExternalUser;
use App\Models\SlSetlist;
use App\Models\SlSong;

// Yuki 本人のアカウントの参加登録で、Yuki's Setlists の公演から選ぶための一覧。マイページにまだ参加記録が無い日の公演を、新しい順に。
// 公演ごと（フェスは出演したアーティストごと）に、Database のライブとその日のパターンを当てはめる：
// ライブは Yuki's Setlists に付いている Database のライブ（db_concert_id）、無ければそのアーティストのその日を含むライブ。
// パターンはスケジュールから選んだ公演日（schedule_dates）にその日があるもの、どのパターンにも公演日が無ければ全部（選ぶ）。
// 日替わりの曲は、Yuki's Setlists の曲目と同じ曲（Database の曲）を選んでおく
class YukiSetlistCandidates
{
    /**
     * @return array{matched: array<int, array>, unmatched: array<int, array>}
     *   matched：['date', 'title', 'artist', 'fes'（フェスの公演か）, 'venue', 'tour' => DbConcert, 'patterns' => [['pattern' => DbSetlist, 'daily' => [_uuid, ...]], ...]]
     *   unmatched：['date', 'title', 'artist', 'tour' => DbConcert|null]（Database のパターンが見つからない公演。ライブが見つかっていれば tour）
     *   planned：['date', 'title', 'artist', 'venue', 'tour' => DbConcert]（これからの公演。参加予定として登録する。日付の近い順）
     *   slOnly：['date', 'title', 'artist', 'artist_id', 'fes', 'venue', 'setlist' => SlSetlist]（Database にライブが無い公演。Yuki's Setlists の公演のまま投稿する）
     *   slPlanned：slOnly と同じ形（Database にライブが無い、これからの公演。Yuki's Setlists の公演のまま参加予定にする。日付の近い順）
     */
    public static function for(ExternalUser $yuki): array
    {
        // ライブ・パターンを公演ごとに読み直さないよう、この計算の間だけ覚えて使い回す（BatchMemo）
        return BatchMemo::run(fn () => static::build($yuki));
    }

    private static function build(ExternalUser $yuki): array
    {
        // もう投稿した日。フェスは出演者ごとに投稿するので、日ごとに投稿したアーティスト（Database のアーティストの id）も持つ。
        // 単独のライブはその日に投稿があれば出さず、フェスはまだ投稿していない出演者だけ出す
        $registeredDates = [];
        foreach ($yuki->attendances()->whereNotNull('attended_date')->with(['dbSetlist.tour', 'dbConcert', 'userSetlist.concert.artist', 'userConcert.artist'])->get() as $attendance) {
            // コーナー名のブロックの投稿は、同じ人のほかのブロックとは別
            $registeredDates[$attendance->attended_date->format('Y-m-d')][(int) static::artistIdOf($attendance) . '|' . ($attendance->is_sl_post ? (string) $attendance->sl_label : '')] = true;
        }
        $isRegistered = fn (SlSetlist $setlist, string $date, int $artistId, ?string $label = null) => $setlist->fes
            ? isset($registeredDates[$date][$artistId . '|' . (string) $label])
            : isset($registeredDates[$date]);
        $slToDbSong = SlSong::whereNotNull('db_song_id')->pluck('db_song_id', 'id');
        $artists = Artist::pluck('name', 'id');
        $matched = $unmatched = $slOnly = [];
        $pastSetlists = SlSetlist::where('date', '<=', now()->toDateString())->chronological('desc')->get();
        // パターンをライブごとに問い合わせないよう、使うライブのパターンを先に1回でまとめて読む（下の patternsOn と同じ並び）
        $tourIds = [];
        foreach ($pastSetlists as $setlist) {
            $date = substr((string) $setlist->date, 0, 10);
            foreach (static::stageEntries($setlist) as ['artist_id' => $artistId, 'label' => $label]) {
                if ($label === null && !$isRegistered($setlist, $date, (int) $artistId, $label)) {
                    $tour = ($setlist->db_concert_id && !$setlist->fes ? static::concert((int) $setlist->db_concert_id) : null) ?? static::tourOn((int) $artistId, $date);
                    if ($tour) {
                        $tourIds[(int) $tour->id] = true;
                    }
                }
            }
        }
        if ($tourIds) {
            $byTour = DbSetlist::whereIn('tour_id', array_keys($tourIds))->orderBy('tour_id')->orderBy('row')->orderBy('order_no')->get()->groupBy('tour_id');
            foreach (array_keys($tourIds) as $tourId) {
                BatchMemo::remember('yukiCandidates:patterns:' . $tourId, fn () => $byTour->get($tourId) ?? new \Illuminate\Database\Eloquent\Collection());
            }
        }
        foreach ($pastSetlists as $setlist) {
            $date = substr((string) $setlist->date, 0, 10);
            foreach (static::stageEntries($setlist) as ['artist_id' => $artistId, 'label' => $label, 'items' => $items]) {
                if ($isRegistered($setlist, $date, (int) $artistId, $label)) {
                    continue;
                }
                $entry = ['date' => $date, 'title' => $setlist->title, 'artist' => $label ?? $artists[$artistId] ?? '', 'label' => $label, 'fes' => (bool) $setlist->fes];
                // コーナー名のブロックは Database のライブにつながないで、Yuki's Setlists の公演のまま投稿する
                $tour = $label !== null ? null : (($setlist->db_concert_id && !$setlist->fes ? static::concert((int) $setlist->db_concert_id) : null)
                    ?? static::tourOn((int) $artistId, $date));
                $patterns = $tour ? static::patternsOn($tour, $date) : collect();
                if ($patterns->isEmpty()) {
                    $unmatched[] = $entry + ['tour' => $tour];
                    // Database にライブが無い公演は、Yuki's Setlists の公演のまま投稿できる
                    if (!$tour && isset($artists[$artistId])) {
                        $slOnly[] = $entry + ['artist_id' => (int) $artistId, 'venue' => trim((string) $setlist->venue), 'setlist' => $setlist];
                    }
                    continue;
                }
                $heardDbSongIds = collect($items)->pluck('song')->filter(fn ($song) => is_numeric($song))
                    ->map(fn ($song) => $slToDbSong[(int) $song] ?? null)->filter()->map(fn ($id) => (string) $id)->flip();
                // 会場：その日の Database のスケジュールの会場、無ければ Yuki's Setlists の会場
                $scheduled = collect($tour->parseScheduleEntries())->firstWhere('date', $date);
                $venue = trim((string) ($scheduled['venue'] ?? '')) ?: trim((string) $setlist->venue);
                $matched[] = $entry + ['venue' => $venue, 'tour' => $tour, 'patterns' => $patterns->map(fn ($pattern) => [
                    'pattern' => $pattern,
                    'daily' => static::dailySelection($pattern, $heardDbSongIds),
                ])->values()->all()];
            }
        }

        // これからの公演（Yuki's Setlists に日付・会場を入れてあるもの）は、参加予定として選べるようにする。ライブの決め方は上と同じ
        $planned = $slPlanned = [];
        foreach (SlSetlist::where('date', '>', now()->toDateString())->chronological()->get() as $setlist) {
            $date = substr((string) $setlist->date, 0, 10);
            $plannedEntries = static::stageEntries($setlist) ?: array_map(fn ($id) => ['artist_id' => $id, 'label' => null], array_filter([(int) $setlist->artist_id]));
            foreach ($plannedEntries as ['artist_id' => $artistId, 'label' => $label]) {
                if ($isRegistered($setlist, $date, (int) $artistId, $label)) {
                    continue;
                }
                $tour = $label !== null ? null : (($setlist->db_concert_id && !$setlist->fes ? static::concert((int) $setlist->db_concert_id) : null)
                    ?? static::tourOn((int) $artistId, $date));
                if (!$tour) {
                    // Database にライブが無い公演は、Yuki's Setlists の公演のまま参加予定にする
                    if (isset($artists[$artistId])) {
                        $slPlanned[] = ['date' => $date, 'title' => $setlist->title, 'artist' => $label ?? $artists[$artistId], 'label' => $label, 'artist_id' => (int) $artistId, 'fes' => (bool) $setlist->fes,
                            'venue' => trim((string) $setlist->venue), 'setlist' => $setlist];
                    }
                    continue;
                }
                $scheduled = collect($tour->parseScheduleEntries())->firstWhere('date', $date);
                $planned[] = ['date' => $date, 'title' => $setlist->title, 'artist' => $artists[$artistId] ?? '', 'fes' => (bool) $setlist->fes, 'tour' => $tour,
                    'venue' => trim((string) ($scheduled['venue'] ?? '')) ?: trim((string) $setlist->venue)];
            }
        }

        return compact('matched', 'unmatched', 'planned', 'slOnly', 'slPlanned');
    }

    // 投稿のアーティスト（Database のアーティストの id）。Database のライブはそのアーティスト、Yuki's Setlists の公演の投稿はその出演者、
    // マイページで作ったアーティストのライブは同じ名前の Database のアーティスト（ArtistLink。Yuki's Stats と同じ結び付け）
    public static function artistIdOf(\App\Models\ExternalUserAttendance $attendance): ?int
    {
        if ($attendance->db_setlist_id || $attendance->db_concert_id) {
            return ($attendance->dbSetlist?->tour ?? $attendance->dbConcert)?->artist_id;
        }
        if ($attendance->is_sl_post) {
            return $attendance->sl_artist_id;
        }
        $userArtist = ($attendance->userSetlist?->concert ?? $attendance->userConcert)?->artist;

        return $userArtist instanceof \App\Models\UserArtist ? \App\Support\ArtistLink::officialFor($userArtist)?->id : null;
    }

    // Yuki の投稿が Yuki's Setlists のどの公演の記録か（カバー写真の共用に使う）。
    // 公演から投稿したもの（sl_setlist_id）はその公演。ほかは同じ日の公演のうち、投稿のアーティストが出た公演が1つならそれ。
    // その日の公演が1つだけならそれ。同じ日に同じアーティストの公演が2つ以上あるなど決まらなければ null。
    // $sameDay：その日の公演（まとめて調べるときに渡す。渡さなければ読む）
    public static function setlistIdOf(\App\Models\ExternalUserAttendance $attendance, $sameDay = null): ?int
    {
        if ($attendance->sl_setlist_id) {
            return (int) $attendance->sl_setlist_id;
        }
        if (!$attendance->attended_date) {
            return null;
        }
        return static::setlistIdOn($attendance->attended_date->format('Y-m-d'), static::artistIdOf($attendance), $sameDay);
    }

    // その日・そのアーティストの Yuki's Setlists の公演（setlistIdOf と同じ決め方）。決まらなければ null
    public static function setlistIdOn(string $date, ?int $artistId, $sameDay = null): ?int
    {
        $sameDay = collect($sameDay ?? SlSetlist::whereDate('date', $date)->get());
        $hits = $artistId ? $sameDay->filter(fn ($setlist) => isset(static::stages($setlist)[$artistId])) : collect();
        if ($hits->count() === 1) {
            return (int) $hits->first()->id;
        }

        return $hits->isEmpty() && $sameDay->count() === 1 ? (int) $sameDay->first()->id : null;
    }

    // その公演の記録の Yuki の投稿（setlistIdOf がその公演になるもの）
    public static function attendancesOf(SlSetlist $setlist, ExternalUser $yuki)
    {
        if (!$setlist->date) {
            return collect();
        }
        $date = substr((string) $setlist->date, 0, 10);
        $sameDay = SlSetlist::whereDate('date', $date)->get();

        return $yuki->attendances()->whereDate('attended_date', $date)
            ->with(['dbSetlist.tour', 'dbConcert', 'userSetlist.concert.artist', 'userConcert.artist'])->get()
            ->filter(fn ($attendance) => static::setlistIdOf($attendance, $sameDay) === (int) $setlist->id)
            ->values();
    }

    // そのアーティストのその日を含むライブ
    // そのライブにつながる Yuki's Setlists の公演（ライブのページの Analyze の Personal の参戦歴。これからの公演も）。日付の順。
    // つなぎ方は投稿の候補（for）と同じ：Yuki's Setlists で Database のライブを選んでいればそれ、無ければその日のそのアーティストのライブ
    public static function setlistsFor(DbConcert $tour): \Illuminate\Support\Collection
    {
        $from = substr((string) $tour->date1, 0, 10);
        $to = substr((string) ($tour->date2 ?: $tour->date1), 0, 10);
        if ($from === '') {
            return collect();
        }

        return SlSetlist::whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->chronological()->get()
            ->filter(function (SlSetlist $setlist) use ($tour) {
                $date = substr((string) $setlist->date, 0, 10);
                $entries = static::stageEntries($setlist) ?: array_map(fn ($id) => ['artist_id' => $id, 'label' => null], array_filter([(int) $setlist->artist_id]));
                foreach ($entries as ['artist_id' => $artistId, 'label' => $label]) {
                    if ($label !== null || (int) $artistId !== (int) $tour->artist_id) {
                        continue;
                    }
                    $linked = ($setlist->db_concert_id && !$setlist->fes ? static::concert((int) $setlist->db_concert_id) : null) ?? static::tourOn((int) $artistId, $date);
                    if ($linked && (int) $linked->id === (int) $tour->id) {
                        return true;
                    }
                }

                return false;
            })->values();
    }

    // id のライブ（まとめて計算するときは、ライブを1回だけ全部読んで使い回す）
    private static function concert(int $id): ?DbConcert
    {
        if (!BatchMemo::active()) {
            return DbConcert::find($id);
        }

        return static::allConcerts()['byId'][$id] ?? null;
    }

    private static function allConcerts(): array
    {
        return BatchMemo::remember('yukiCandidates:concerts', function () {
            $byId = $byArtist = [];
            foreach (DbConcert::orderBy('id')->get() as $concert) {
                $byId[(int) $concert->id] = $concert;
                if ($concert->date1 !== null) {
                    $byArtist[(int) $concert->artist_id][] = $concert;
                }
            }

            return ['byId' => $byId, 'byArtist' => $byArtist];
        });
    }

    private static function tourOn(int $artistId, string $date): ?DbConcert
    {
        if (BatchMemo::active()) {
            // 下の問い合わせと同じ：その日を含むライブ（1日だけのライブは date2 が無い）の、始まりの新しいもの
            $best = null;
            foreach (static::allConcerts()['byArtist'][$artistId] ?? [] as $concert) {
                $start = substr((string) $concert->date1, 0, 10);
                $end = $concert->date2 !== null ? substr((string) $concert->date2, 0, 10) : null;
                if ($start <= $date && ($end !== null ? $end >= $date : $start === $date) && ($best === null || $start > substr((string) $best->date1, 0, 10))) {
                    $best = $concert;
                }
            }

            return $best;
        }
        $on = fn ($query) => $query->whereDate('date1', '<=', $date)
            ->where(fn ($q) => $q->whereDate('date2', '>=', $date)->orWhere(fn ($q2) => $q2->whereNull('date2')->whereDate('date1', $date)))
            ->orderByDesc('date1')->first();

        return $on(DbConcert::where('artist_id', $artistId));
    }

    // その公演の出演アーティストと、その曲（[アーティストの id => 曲目]）。フェスはステージごと
    public static function stages(SlSetlist $setlist): array
    {
        if (!$setlist->fes) {
            return $setlist->artist_id ? [(int) $setlist->artist_id => array_merge($setlist->setlist ?? [], $setlist->encore ?? [])] : [];
        }
        $stages = [];
        foreach (array_merge((array) ($setlist->fes_setlist ?? []), (array) ($setlist->fes_encore ?? [])) as $block) {
            // 2人以上で歌ったステージ（co_artists）は、歌った人それぞれのステージにも入れる
            foreach (\App\Support\Performers::ids($block) as $performerId) {
                if (($block['type'] ?? 'song') === 'block') {
                    $stages[$performerId] = array_merge($stages[$performerId] ?? [], (array) ($block['songs'] ?? []));
                } else {
                    // 塊にせず、曲ごとにアーティストを付けたフェス（Golden Circle など）
                    $stages[$performerId][] = $block;
                }
            }
        }

        return $stages;
    }

    // その公演の投稿の単位（[['artist_id', 'label', 'items'], ...]。出演順）。ふつうはアーティストごとにそのステージの曲をまとめる（stages と同じ）。
    // コーナー名のブロック（「櫻井和寿 × 小林武史」など）はブロックが別なので、別の単位にする（アーティストはそのブロックの1人目、label はコーナー名）
    public static function stageEntries(SlSetlist $setlist): array
    {
        if (!$setlist->fes) {
            return array_map(fn ($items) => ['artist_id' => (int) $setlist->artist_id, 'label' => null, 'items' => $items], static::stages($setlist));
        }
        $entries = [];
        foreach (array_merge((array) ($setlist->fes_setlist ?? []), (array) ($setlist->fes_encore ?? [])) as $block) {
            $isBlock = ($block['type'] ?? 'song') === 'block';
            if ($isBlock && filled($block['label'] ?? null)) {
                $first = \App\Support\Performers::ids($block)[0] ?? null;
                if ($first === null) continue;
                $key = $first . '|' . $block['label'];
                $entries[$key] ??= ['artist_id' => (int) $first, 'label' => (string) $block['label'], 'items' => []];
                $entries[$key]['items'] = array_merge($entries[$key]['items'], (array) ($block['songs'] ?? []));
                continue;
            }
            // 2人以上で歌ったステージ（co_artists）は、歌った人それぞれのステージにも入れる
            foreach (\App\Support\Performers::ids($block) as $performerId) {
                $key = $performerId . '|';
                $entries[$key] ??= ['artist_id' => (int) $performerId, 'label' => null, 'items' => []];
                if ($isBlock) {
                    $entries[$key]['items'] = array_merge($entries[$key]['items'], (array) ($block['songs'] ?? []));
                } else {
                    $entries[$key]['items'][] = $block;
                }
            }
        }

        return array_values($entries);
    }

    // その投稿の単位（アーティストとコーナー名）の曲目。無ければ null
    public static function stageItems(SlSetlist $setlist, int $artistId, ?string $label): ?array
    {
        $entry = collect(static::stageEntries($setlist))->first(fn ($entry) => $entry['artist_id'] === $artistId && $entry['label'] === (filled($label) ? $label : null));

        return $entry['items'] ?? null;
    }

    // その日のパターン。公演日（schedule_dates）にその日があるパターン。公演日のあるパターンが1つも当たらなければ、公演日の無いパターン
    private static function patternsOn(DbConcert $tour, string $date)
    {
        // タブのパターン（共演コーナーなど、同じ公演の一部）は参加記録に選ばない
        $patterns = BatchMemo::remember('yukiCandidates:patterns:' . $tour->id, fn () => DbSetlist::where('tour_id', $tour->id)->orderBy('row')->orderBy('order_no')->get())->reject(fn ($pattern) => $pattern->isTab());
        $dated = $patterns->filter(fn ($pattern) => collect((array) ($pattern->schedule_dates ?? []))->contains(fn ($key) => str_starts_with((string) $key, $date)));

        return $dated->isNotEmpty() ? $dated->values() : $patterns->filter(fn ($pattern) => empty($pattern->schedule_dates))->values();
    }

    // 日替わりの塊（候補2曲以上）で、Yuki's Setlists の曲目にある曲を選ぶ（参加登録の日替わりの曲の選択と同じ _uuid の並び）。
    // 候補1曲の塊は、参加登録と同じく自動で選ぶ
    private static function dailySelection(DbSetlist $pattern, $heardDbSongIds): array
    {
        $selected = [];
        foreach ([(array) ($pattern->setlist ?? []), (array) ($pattern->encore ?? [])] as $items) {
            foreach (groupDailySongClusters($items) as $cluster) {
                $items = $cluster['items'];
                if (count($items) <= 1) {
                    if (isset($items[0]['_uuid'])) $selected[] = $items[0]['_uuid'];
                    continue;
                }
                foreach ($items as $item) {
                    if (isset($item['_uuid']) && isset($heardDbSongIds[(string) ($item['song'] ?? '')])) {
                        $selected[] = $item['_uuid'];
                    }
                }
            }
        }

        return $selected;
    }
}
