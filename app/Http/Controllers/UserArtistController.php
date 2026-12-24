<?php

namespace App\Http\Controllers;

use App\Models\UserArtist;
use App\Support\JapaneseNameSorter;

/**
 * ユーザー登録アーティストの「Database」的な入り口（誰でも閲覧できる）。
 * Timelineの「Users' Database」から遷移し、ここからアーティストごとの
 * ツアー一覧（UserConcertController::index）→セットリスト詳細（::show）へ辿る。
 */
class UserArtistController extends Controller
{
    public function index()
    {
        $artists = JapaneseNameSorter::sortBy(
            UserArtist::visibleTo()->withCount(['concerts' => fn ($q) => $q->where('type', 0), 'songs'])->get()
        );

        // 公式の Database のアーティスト（公開していて、曲かライブがあるもの）も、マイページで作られたアーティストと混ぜて名前順に並べる。
        // 公式のアーティストは、公式の Database のページへ
        $officialArtists = \App\Models\Artist::where('visible', 1)
            ->where(fn ($q) => $q->whereHas('songs')->orWhereIn('id', \App\Models\DbConcert::select('artist_id')))
            ->get();
        $songCounts = \App\Models\DbSong::whereIn('artist_id', $officialArtists->pluck('id'))->selectRaw('artist_id, count(*) as c')->groupBy('artist_id')->pluck('c', 'artist_id');
        // ツアーの数は、公式の Database の一覧と同じく type=0（ツアー）だけ（単発ライブ・イベントは数えない）
        $tourCounts = \App\Models\DbConcert::whereIn('artist_id', $officialArtists->pluck('id'))->where('type', 0)->selectRaw('artist_id, count(*) as c')->groupBy('artist_id')->pluck('c', 'artist_id');
        $cards = JapaneseNameSorter::sortBy(
            $officialArtists->map(fn ($a) => (object) [
                'name' => $a->name,
                'songs_count' => $songCounts[$a->id] ?? 0,
                'concerts_count' => $tourCounts[$a->id] ?? 0,
                'stats_url' => route('stats.index', ['tab' => 'database', 'artist_id' => $a->id]),
                'live_url' => route('database.live', $a->id),
                'songs_url' => route('database.songs', $a->id),
                'show_url' => route('database.artist', $a->id),
            ])->concat($artists->map(fn ($a) => (object) [
                'name' => $a->name,
                'songs_count' => $a->songs_count,
                'concerts_count' => $a->concerts_count,
                'stats_url' => route('mypage.user_artists.stats', $a->id),
                'live_url' => route('mypage.user_artists.live', $a->id),
                'songs_url' => route('mypage.user_artists.songs', $a->id),
                'show_url' => route('mypage.user_artists.show', $a->id),
            ])),
            'name'
        )->values();

        return view('mypage.user_artists.index', compact('cards'));
    }

    // アーティストのトップ（Databaseのアーティストのトップ database/artist と同じ形）。Live・Discography への入口
    public function show(int $artistId)
    {
        $artist = UserArtist::visibleTo()->withCount(['concerts', 'songs'])->findOrFail($artistId);
        $bios = \App\Support\Biography::years('user', $artist->id);

        return view('mypage.user_artists.show', compact('artist', 'bios'));
    }

    // Biography の年のページ（公式の Database の Biography と同じ。シングル・アルバム・ツアーから作る）
    public function biography(int $artistId, int $year)
    {
        $artist = UserArtist::visibleTo()->findOrFail($artistId);
        $bios = \App\Support\Biography::years('user', $artist->id);
        abort_unless($bios->contains('year', $year), 404);
        ['songs' => $songs, 'tours' => $tours] = \App\Support\Biography::year('user', $artist->id, $year);

        return view('mypage.user_artists.biography', compact('artist', 'bios', 'year', 'songs', 'tours'));
    }

    public function stats(int $artistId)
    {
        $artist = UserArtist::visibleTo()->with(['songs', 'concerts.setlists'])->findOrFail($artistId);
        $songTitles = $artist->songs->keyBy('id')->map(fn ($song) => $song->title);
        $songCounts = [];
        $encoreCounts = [];
        $openingCounts = [];
        $longestSetlists = [];
        $performedSongIds = [];
        $yearCounts = [];
        $setlistCount = 0;
        $songEntryCount = 0;

        foreach ($artist->concerts as $concert) {
            $year = $concert->date1 ? substr((string) $concert->date1, 0, 4) : null;
            if ($year && ctype_digit($year)) {
                $yearCounts[$year] = ($yearCounts[$year] ?? 0) + 1;
            }

            foreach ($concert->setlists as $setlist) {
                $setlistCount++;
                $mainSongs = $this->songIds($setlist->setlist ?? []);
                $encoreSongs = $this->songIds($setlist->encore ?? []);
                $allSongs = array_merge($mainSongs, $encoreSongs);
                // メドレーは1曲、日替わりの候補は1か所につき1曲として数える
                $songEntryCount += countActualSongs($setlist->setlist ?? []) + countActualSongs($setlist->encore ?? []);

                foreach (array_unique($allSongs) as $songId) {
                    $performedSongIds[$songId] = true;
                    $songCounts[$songId][$concert->id] = true;
                }
                foreach (array_unique($encoreSongs) as $songId) {
                    $encoreCounts[$songId][$concert->id] = true;
                }
                if (isset($mainSongs[0])) {
                    $openingId = $mainSongs[0];
                    $openingCounts[$openingId][$concert->id] = true;
                }

                if (!in_array((int) $concert->type, [2], true)) {
                    $longestSetlists[] = [
                        'concert' => $concert,
                        'setlist' => $setlist,
                        'song_count' => countActualSongs($setlist->setlist ?? []) + countActualSongs($setlist->encore ?? []),
                    ];
                }
            }
        }

        $makeSongStats = function (array $counts) use ($songTitles) {
            foreach ($counts as $id => $concertIds) {
                $counts[$id] = count($concertIds);
            }
            return collect($counts)->map(fn ($count, $id) => [
                'id' => (int) $id,
                'title' => $songTitles[$id] ?? '不明な曲',
                'count' => $count,
            ])->sort(function ($a, $b) {
                return $b['count'] <=> $a['count'] ?: $a['id'] <=> $b['id'];
            })->values();
        };

        usort($longestSetlists, fn ($a, $b) => $b['song_count'] <=> $a['song_count']);

        $overallStats = [
            'total_concerts' => $artist->concerts->count(),
            'total_songs' => $artist->songs->count(),
            'unique_songs_played' => count($performedSongIds),
            'avg_setlist_length' => $setlistCount ? round($songEntryCount / $setlistCount, 1) : 0,
        ];
        foreach ($artist->songs as $song) {
            $songCounts[$song->id] ??= [];
        }
        $songStats = $makeSongStats($songCounts);
        $encoreSongStats = $makeSongStats($encoreCounts)->take(10)->values();
        $openingSongStats = $makeSongStats($openingCounts)->take(10)->values();
        $longestSetlists = array_slice(array_values(array_filter($longestSetlists, fn ($entry) => $entry['song_count'] > 0)), 0, 5);
        arsort($yearCounts);
        $yearStats = collect($yearCounts)->take(10)->map(fn ($count, $year) => (object) ['year' => $year, 'count' => $count])->values();

        // 自分のスタンプ帳・stats へのリンクは、このアーティストの参加記録があるときだけ出す
        $hasAttended = (bool) \Illuminate\Support\Facades\Auth::guard('external')->user()?->attendances()
            ->whereHas('userSetlist.concert', fn ($q) => $q->where('user_artist_id', $artist->id))
            ->exists();

        // 公式の Database Stats と同じトピックス（登録したシングル・アルバムの発売日も使う）
        $topics = new \App\Support\ArtistTopics($artist->id, true);
        $topicRevivals = $topics->revivals(50);
        $topicDormant = $topics->dormant(1, false, 50);
        $topicDormantSingles = $topics->dormant(1, true, 50);
        $topicLateDebuts = $topics->lateDebuts();
        // Performed Only Once は全曲（最初は10曲だけ見せて、残りは折りたたむ）
        $topicOnlyOnce = $topics->performedOnlyOnce();
        $topicOnlyOnceTours = $topics->performedOnlyOnce(true);
        $topicClosingSongs = array_slice($topics->closingSongs(), 0, 10);

        // タブの「Artists」：ほかのアーティストの stats に切り替える。
        // 公式アーティスト（本家の Database Stats と同じく、セットリストが登録されていて Database に出しているもの）を先に、マイページで作られたアーティストを全部その後に
        $officialTourArtistIds = \App\Models\DbConcert::whereIn('id', \App\Models\DbSetlist::distinct()->pluck('tour_id'))->distinct()->pluck('artist_id');
        $tabArtists = \App\Support\JapaneseNameSorter::sortBy(\App\Models\Artist::whereIn('id', $officialTourArtistIds)->where('visible', 1)->get(), 'name')
            ->map(fn ($a) => ['name' => $a->name, 'url' => route('stats.index', ['tab' => 'database', 'artist_id' => $a->id]), 'current' => false])
            ->concat(\App\Support\JapaneseNameSorter::sortBy(UserArtist::get(), 'name')
                ->map(fn ($a) => ['name' => $a->name, 'url' => route('mypage.user_artists.stats', $a->id), 'current' => (int) $a->id === (int) $artist->id]))
            ->values()->all();

        return view('mypage.user_artists.stats', compact(
            'tabArtists',
            'topicRevivals', 'topicDormant', 'topicDormantSingles', 'topicLateDebuts', 'topicOnlyOnce', 'topicOnlyOnceTours', 'topicClosingSongs',
            'hasAttended',
            'artist', 'overallStats', 'songStats', 'encoreSongStats', 'openingSongStats', 'longestSetlists', 'yearStats'
        ));
    }

    private function songIds(array $items): array
    {
        $ids = [];
        foreach ($items as $item) {
            if (isset($item['song']) && is_numeric($item['song'])) {
                $ids[] = (int) $item['song'];
            }
        }
        return $ids;
    }
}
