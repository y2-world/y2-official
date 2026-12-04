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
     */
    public static function for(ExternalUser $yuki): array
    {
        // もう投稿した日。フェスは出演者ごとに投稿するので、日ごとに投稿したアーティスト（Database のアーティストの id）も持つ。
        // 単独のライブはその日に投稿があれば出さず、フェスはまだ投稿していない出演者だけ出す
        $registeredDates = [];
        foreach ($yuki->attendances()->whereNotNull('attended_date')->with(['dbSetlist.tour', 'dbConcert'])->get() as $attendance) {
            $tour = $attendance->dbSetlist?->tour ?? $attendance->dbConcert;
            $artistId = $tour?->artist_id;
            $registeredDates[$attendance->attended_date->format('Y-m-d')][(int) $artistId] = true;
            // バンドのソロ（種別4）のライブは、そのバンドを「バンド」にしているソロプロジェクトの投稿でもある
            if ($tour && (int) $tour->type === 4) {
                foreach (Artist::where('band_artist_id', $artistId)->pluck('id') as $soloId) {
                    $registeredDates[$attendance->attended_date->format('Y-m-d')][(int) $soloId] = true;
                }
            }
        }
        $isRegistered = fn (SlSetlist $setlist, string $date, int $artistId) => $setlist->fes
            ? isset($registeredDates[$date][$artistId])
            : isset($registeredDates[$date]);
        $slToDbSong = SlSong::whereNotNull('db_song_id')->pluck('db_song_id', 'id');
        $artists = Artist::pluck('name', 'id');
        // ソロプロジェクト（アーティストの「バンド」）。Database にソロのライブが無いときは、バンドのソロ（種別4）のライブを使う（櫻井和寿 → Mr.Children のソロ）
        $bands = Artist::whereNotNull('band_artist_id')->pluck('band_artist_id', 'id')->map(fn ($id) => (int) $id)->all();
        $matched = $unmatched = [];
        foreach (SlSetlist::where('date', '<=', now()->toDateString())->orderByDesc('date')->orderByDesc('id')->get() as $setlist) {
            $date = substr((string) $setlist->date, 0, 10);
            foreach (static::stages($setlist) as $artistId => $items) {
                if ($isRegistered($setlist, $date, (int) $artistId)) {
                    continue;
                }
                $entry = ['date' => $date, 'title' => $setlist->title, 'artist' => $artists[$artistId] ?? '', 'fes' => (bool) $setlist->fes];
                $tour = ($setlist->db_concert_id && !$setlist->fes ? DbConcert::find($setlist->db_concert_id) : null)
                    ?? static::tourOn((int) $artistId, $date, $bands);
                $patterns = $tour ? static::patternsOn($tour, $date) : collect();
                if ($patterns->isEmpty()) {
                    $unmatched[] = $entry + ['tour' => $tour];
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
        $planned = [];
        foreach (SlSetlist::where('date', '>', now()->toDateString())->orderBy('date')->orderBy('id')->get() as $setlist) {
            $date = substr((string) $setlist->date, 0, 10);
            foreach (array_keys(static::stages($setlist)) ?: array_filter([(int) $setlist->artist_id]) as $artistId) {
                if ($isRegistered($setlist, $date, (int) $artistId)) {
                    continue;
                }
                $tour = ($setlist->db_concert_id && !$setlist->fes ? DbConcert::find($setlist->db_concert_id) : null)
                    ?? static::tourOn((int) $artistId, $date, $bands);
                if (!$tour) {
                    continue;
                }
                $scheduled = collect($tour->parseScheduleEntries())->firstWhere('date', $date);
                $planned[] = ['date' => $date, 'title' => $setlist->title, 'artist' => $artists[$artistId] ?? '', 'fes' => (bool) $setlist->fes, 'tour' => $tour,
                    'venue' => trim((string) ($scheduled['venue'] ?? '')) ?: trim((string) $setlist->venue)];
            }
        }

        return compact('matched', 'unmatched', 'planned');
    }

    // そのアーティストのその日を含むライブ。無ければ、バンドのソロ（種別4）のその日を含むライブ
    private static function tourOn(int $artistId, string $date, array $bands): ?DbConcert
    {
        $on = fn ($query) => $query->whereDate('date1', '<=', $date)
            ->where(fn ($q) => $q->whereDate('date2', '>=', $date)->orWhere(fn ($q2) => $q2->whereNull('date2')->whereDate('date1', $date)))
            ->orderByDesc('date1')->first();

        return $on(DbConcert::where('artist_id', $artistId))
            ?? (isset($bands[$artistId]) ? $on(DbConcert::where('artist_id', $bands[$artistId])->where('type', 4)) : null);
    }

    // その公演の出演アーティストと、その曲（[アーティストの id => 曲目]）。フェスはステージごと
    private static function stages(SlSetlist $setlist): array
    {
        if (!$setlist->fes) {
            return $setlist->artist_id ? [(int) $setlist->artist_id => array_merge($setlist->setlist ?? [], $setlist->encore ?? [])] : [];
        }
        $stages = [];
        foreach (array_merge((array) ($setlist->fes_setlist ?? []), (array) ($setlist->fes_encore ?? [])) as $block) {
            if (($block['type'] ?? 'song') === 'block' && is_numeric($block['artist'] ?? null)) {
                $stages[(int) $block['artist']] = array_merge($stages[(int) $block['artist']] ?? [], (array) ($block['songs'] ?? []));
            } elseif (($block['type'] ?? 'song') !== 'block' && is_numeric($block['artist'] ?? null)) {
                // 塊にせず、曲ごとにアーティストを付けたフェス（Golden Circle など）
                $stages[(int) $block['artist']][] = $block;
            }
        }

        return $stages;
    }

    // その日のパターン。公演日（schedule_dates）にその日があるパターン。公演日のあるパターンが1つも当たらなければ、公演日の無いパターン
    private static function patternsOn(DbConcert $tour, string $date)
    {
        $patterns = DbSetlist::where('tour_id', $tour->id)->orderBy('row')->orderBy('order_no')->get();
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
