<?php

namespace App\Http\Controllers;

use App\Models\Artist;
use App\Models\DbSetlist;
use App\Models\DbSong;
use App\Models\ExternalUser;
use App\Models\UserArtist;
use App\Models\UserSetlist;
use App\Models\UserSong;
use Illuminate\Support\Facades\Auth;

class MyPageController extends Controller
{
    // Unique Songs by Artist の「演奏曲のみ」で、スタンプ帳と同じ「ライブで演奏されたことがある曲」の数え方を使う
    use \App\Http\Controllers\Concerns\ComputesDbSongStamps;

    public function index()
    {
        // Yuki 本人のアカウントは、マイページに一部しか参加記録を登録していないので、Yuki's Setlists の記録の stats（Yuki's Stats）へ
        if (Auth::guard('external')->user()->is_yuki) {
            // 開くタブ（?stats_tab=）と、そのタブだけを出す指定（?only=map / ?only=stamps、マイページの My Map・My Stamps から）はそのまま引き継ぐ
            return redirect()->route('stats.index', ['tab' => 'personal'] + request()->only('stats_tab', 'only'));
        }

        return $this->render(Auth::guard('external')->user());
    }

    // Recap & Playback（本人）：Recap（年ごと。Stats の Recap と同じカード）と Playback（アーティストごと。参加公演の多い順）のカード（Playback の通知から）
    public function recapPlayback()
    {
        $user = Auth::guard('external')->user();
        // Yuki 本人は Yuki's Setlists の記録の方へ（Stats と同じ）
        if ($user->is_yuki) {
            return redirect()->route('stats.recapPlayback');
        }
        $attendances = $user->attendances()->withSetlist()->with(['dbSetlist.tour.artist', 'userSetlist.concert.artist'])->get()
            ->filter(fn ($a) => $a->attended_date && $a->attended_date->toDateString() <= now()->toDateString())
            ->sortBy(fn ($a) => $a->attended_date->toDateString())->values();
        $recapYears = \App\Support\YearRecap::cardYears($attendances
            ->map(fn ($a) => ['date' => $a->attended_date->format('Y-m-d'), 'cover' => $a->cover_image_url])->all());
        // アーティストごと（マイページの Stats のアーティストと同じ：公式はツアーのアーティスト、マイページで作ったアーティストはそのライブ）。写真は公演日の順・重複なし
        $cards = [];
        foreach ($attendances as $attendance) {
            if ($artist = $attendance->dbSetlist?->tour?->artist) {
                $ref = 'official-' . $artist->id;
            } elseif ($artist = $attendance->userSetlist?->concert?->artist) {
                $ref = 'user-' . $artist->id;
            } else {
                continue;
            }
            $cards[$ref] ??= ['name' => $artist->name, 'count' => 0, 'covers' => [], 'url' => route('mypage.stats.playback', $ref)];
            $cards[$ref]['count']++;
            if ($attendance->cover_image_url && !in_array($attendance->cover_image_url, $cards[$ref]['covers'], true)) {
                $cards[$ref]['covers'][] = $attendance->cover_image_url;
            }
        }
        // 参加公演の多い順（同じ数なら初めてライブに行った順）
        $playbackCards = collect($cards)->values()->sortByDesc('count')->values()->all();

        return view('stats.recap_playback', [
            'title' => 'My Recap & Playback',
            'recapYears' => $recapYears,
            'recapUrl' => fn ($y) => route('mypage.recap', $y),
            'playbackCards' => $playbackCards,
        ]);
    }

    // Map：行った会場の都道府県を、行った回数で染めた日本地図（本人）
    public function map()
    {
        if (Auth::guard('external')->user()->is_yuki) {
            return redirect()->route('stats.map');
        }

        return $this->renderMap(Auth::guard('external')->user());
    }

    // Map（他ユーザーのプロフィールから）
    public function showMap(ExternalUser $user)
    {
        if ($user->is_yuki) {
            return redirect()->route('stats.map');
        }

        return $this->renderMap($user);
    }

    private function renderMap(ExternalUser $user)
    {
        $isOwner = (int) optional(Auth::guard('external')->user())->id === (int) $user->id;
        $attendances = $user->attendances()->withSetlist()->get(['id', 'venue']);

        return view('stats.map', [
            'map' => \App\Support\VenueMap::build(static::venueCounts($attendances)),
            'shapes' => \App\Support\VenueMap::shapes(),
            'title' => ($isOwner ? 'My' : $user->name . "'s") . ' Map',
            // 会場はその人の My Setlists の会場の一覧へ（ほかの人なら user_id 付き）
            'venueUrl' => fn ($venue) => route('mypage.attendances.index', ($isOwner ? [] : ['user_id' => $user->id]) + ['venue' => $venue]),
            // ライブ以外で行った場所（本人だけパネルのチェックで付け外しできる）
            'visitedPlaces' => \App\Models\VisitedPlace::placesOf($user->id),
            'canEditVisited' => $isOwner,
        ]);
    }

    // Venue Map のパネルのチェック：ライブ以外で行った場所を付け外しする（自分の地図だけ）
    public function toggleVisitedPlace(\Illuminate\Http\Request $request)
    {
        $data = $request->validate(['place' => ['required', 'string', 'max:40'], 'visited' => ['required', 'boolean']]);
        abort_unless(\App\Models\VisitedPlace::isValidPlace($data['place']), 422);
        $userId = Auth::guard('external')->id();
        if ($data['visited']) {
            \App\Models\VisitedPlace::firstOrCreate(['external_user_id' => $userId, 'place' => $data['place']]);
        } else {
            \App\Models\VisitedPlace::where('external_user_id', $userId)->where('place', $data['place'])->delete();
        }

        return response()->json(['place' => $data['place'], 'visited' => (bool) $data['visited']]);
    }

    // 参加記録の会場ごとの回数（[会場 => 回数]。会場の前後の空白は除く）
    public static function venueCounts($attendances): \Illuminate\Support\Collection
    {
        // 改称する前の名前・書き方の違いは同じ会場（VenueAlias）。会場名は最後に行ったときの名前
        return \App\Models\VenueAlias::countByVenue($attendances->map(fn ($a) => [$a->venue, $a->attended_date]))
            ->mapWithKeys(fn ($v) => [$v->venue => $v->count]);
    }

    // プロフィール：アイコン・名前・自己紹介文、Stats・編集のボタン、Shows / Artists / Venues の数、最近の参加記録、最近のコメント。
    // 初期のプロフィール（10/1 に Stats へまとめる前の画面）がもと。Yuki は Yuki's Setlists の記録（Yuki's Stats と同じ数え方）で出す
    public function profile(ExternalUser $user)
    {
        $isOwner = (int) Auth::guard('external')->id() === (int) $user->id;
        // Stats：本人は自分の My Statistics、Yuki は Yuki's Stats（users.stats が転送する）、ほかの人はその人の Stats
        $statsUrl = $isOwner ? route('mypage.stats') : route('mypage.users.stats', $user);
        $common = [
            'user' => $user,
            'isOwner' => $isOwner,
            'statsUrl' => $statsUrl,
            'recentComments' => $this->profileComments($user),
        ];

        if ($user->is_yuki) {
            return view('mypage.users.profile', $common + app(StatsController::class)->yukiProfile($user));
        }

        // 参加予定（セットリストを選んでいない記録）は数えない
        $attendances = $user->attendances()
            ->withSetlist()
            ->with(['dbSetlist.tour.artist', 'userSetlist.concert.artist', 'dbConcert.artist', 'userConcert.artist'])
            ->get();

        $totalShows = $attendances->count();
        $totalArtists = $attendances
            ->map(fn ($a) => $a->db_setlist_id
                ? 'official-' . $a->dbSetlist?->tour?->artist_id
                : 'user-' . $a->userSetlist?->concert?->user_artist_id)
            ->filter(fn ($ref) => $ref !== 'official-' && $ref !== 'user-')
            ->unique()
            ->count();
        // 別名でまとめた会場（同じ会場の別の書き方は1つ）
        $totalVenues = $attendances->pluck('venue')->map(fn ($v) => trim((string) $v))->filter()->map(fn ($v) => \App\Models\VenueAlias::resolve($v))->unique()->count();

        $overallStats = [
            'total_shows' => $totalShows,
            'total_artists' => $totalArtists,
            'total_venues' => $totalVenues,
        ];

        // 最近の参加記録（新しい順）。画面では3件だけ出して、残りは Show More で開く
        $recentShows = $attendances
            ->sortByDesc(fn ($a) => $a->attended_date?->format('Y-m-d') ?? '')
            ->values()
            ->map(function ($attendance) use ($user) {
                $tour = $attendance->attendedTour;
                $isFes = in_array((int) ($tour?->type ?? 0), [2, 3, 4], true);
                return [
                    'date' => $attendance->attended_date?->format('Y.m.d') ?? '-',
                    'artist_name' => $tour?->artist && !$isFes ? $tour->artist->name : null,
                    'title' => $tour->title ?? '-',
                    'url' => route('mypage.attendances.show', ['attendance' => $attendance, 'from' => 'profile-' . $user->id]),
                    'venue' => $attendance->venue,
                    // カバー写真（あれば My Setlists・Timeline と同じくカードの背景にする）
                    'cover_image_url' => $attendance->cover_image_url,
                ];
            });

        return view('mypage.users.profile', $common + compact('overallStats', 'recentShows'));
    }

    // そのユーザーが書いたコメント（新しい順）。ツアーが消えている投稿へのコメントは出さない
    private function profileComments(ExternalUser $user)
    {
        $tourRelations = ['dbSetlist.tour.artist', 'userSetlist.concert.artist', 'dbConcert.artist', 'userConcert.artist'];

        return \App\Models\TimelineComment::with(array_merge(['attendance.externalUser'], array_map(fn ($r) => 'attendance.' . $r, $tourRelations)))
            ->where('external_user_id', $user->id)
            ->whereHas('attendance')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->filter(fn ($comment) => $comment->attendance->attendedTour?->artist)
            ->values();
    }

    // 他ユーザーのプロフィール（Timelineのユーザー名クリック経由）。
    // ログインしてプロフィールを見た人には、アバター・自己紹介の下に My Statistics をすべて出す
    public function show(ExternalUser $user)
    {
        // Yuki 本人のアカウントのプロフィールは、Yuki's Setlists の記録の stats（Yuki's Stats）へ
        if ($user->is_yuki) {
            return redirect()->route('stats.index', ['tab' => 'personal']);
        }

        return $this->render($user, true);
    }

    // $asProfile: プロフィール画面として出す（アバター・自己紹介の下に統計）。見ている人が本人でなければ、
    // 本人だけが開ける参加記録のページへのリンクは外し、Databaseのページにする
    private function render(ExternalUser $user, bool $asProfile = false)
    {
        $isOwner = (int) optional(Auth::guard('external')->user())->id === (int) $user->id;
        $statsUser = $user;
        // 参加予定（セットリストを選んでいない記録）は統計に数えない
        $attendances = $user->attendances()
            ->withSetlist()
            ->with(['dbSetlist.tour.artist', 'userSetlist.concert.artist'])
            ->orderByDesc('attended_date')
            ->get();

        $totalShows = $attendances->count();
        $totalArtists = $attendances
            ->map(fn ($a) => $a->db_setlist_id
                ? 'official-' . $a->dbSetlist?->tour?->artist_id
                : 'user-' . $a->userSetlist?->concert?->user_artist_id)
            ->filter(fn ($ref) => $ref !== 'official-' && $ref !== 'user-')
            ->unique()
            ->count();
        // 別名でまとめた会場（同じ会場の別の書き方は1つ）
        $totalVenues = $attendances->pluck('venue')->map(fn ($v) => trim((string) $v))->filter()->map(fn ($v) => \App\Models\VenueAlias::resolve($v))->unique()->count();

        // 公式（db_setlists）とユーザー登録（user_setlists）、それぞれの出席記録からセットリストを引く
        $dbAttendances = $attendances->filter(fn ($a) => $a->db_setlist_id);
        $userAttendances = $attendances->filter(fn ($a) => $a->user_setlist_id);

        $dbSetlists = DbSetlist::whereIn('id', $dbAttendances->pluck('db_setlist_id')->unique())->with('tour')->get();
        $userSetlists = UserSetlist::whereIn('id', $userAttendances->pluck('user_setlist_id')->unique())->with('concert')->get();

        // 曲を初めて聴いた日（Most Listened Songs で回数が同じときは、初めて聴いた日が古い順）。['official-曲' / 'user-曲' => 日付]
        $firstHeard = [];
        $setlistDate = function ($attendances, string $key) {
            return $attendances->filter(fn ($a) => $a->attended_date)->groupBy($key)->map(fn ($g) => $g->min(fn ($a) => $a->attended_date->format('Y-m-d')));
        };
        foreach ([['official-', $dbSetlists ?? collect(), 'db_setlist_id'], ['user-', $userSetlists ?? collect(), 'user_setlist_id']] as [$prefix, $list, $key]) {
            $dates = $setlistDate($key === 'db_setlist_id' ? $dbAttendances : $userAttendances, $key);
            foreach ($list as $setlist) {
                $date = $dates[$setlist->id] ?? null;
                if (!$date) {
                    continue;
                }
                foreach (array_merge($setlist->setlist ?? [], $setlist->encore ?? []) as $s) {
                    if (isset($s['song']) && is_numeric($s['song'])) {
                        $ref = $prefix . (int) $s['song'];
                        if (!isset($firstHeard[$ref]) || $date < $firstHeard[$ref]) {
                            $firstHeard[$ref] = $date;
                        }
                    }
                }
            }
        }

        $songPlayCounts = [];
        $songTourTitles = [];
        $countSetlistSongs = function ($setlist, $tourTitle) use (&$songPlayCounts, &$songTourTitles) {
            $songsInThisSetlist = [];
            foreach (array_merge($setlist->setlist ?? [], $setlist->encore ?? []) as $s) {
                if (isset($s['song']) && is_numeric($s['song'])) {
                    $songId = (int) $s['song'];
                    if (!in_array($songId, $songsInThisSetlist, true)) {
                        $songsInThisSetlist[] = $songId;
                        $songPlayCounts[$songId] = ($songPlayCounts[$songId] ?? 0) + 1;

                        if (!isset($songTourTitles[$songId])) {
                            $songTourTitles[$songId] = [];
                        }
                        if (!in_array($tourTitle, $songTourTitles[$songId], true)) {
                            $songTourTitles[$songId][] = $tourTitle;
                        }
                    }
                }
            }
        };

        // 公式楽曲IDとユーザー登録楽曲IDは同じテーブルではないため、
        // 曲の集計キーを "official-{id}" / "user-{id}" の複合参照にして混在させない
        $officialSongPlayCounts = [];
        $officialSongTourTitles = [];
        foreach ($dbSetlists as $setlist) {
            $tourTitle = $setlist->tour->title ?? 'Unknown';
            $countSetlistSongs($setlist, $tourTitle);
        }
        $officialSongPlayCounts = $songPlayCounts;
        $officialSongTourTitles = $songTourTitles;

        $songPlayCounts = [];
        $songTourTitles = [];
        foreach ($userSetlists as $setlist) {
            $tourTitle = $setlist->concert->title ?? 'Unknown';
            $countSetlistSongs($setlist, $tourTitle);
        }
        $userSongPlayCounts = $songPlayCounts;
        $userSongTourTitles = $songTourTitles;

        arsort($officialSongPlayCounts);
        arsort($userSongPlayCounts);

        $officialSongPlayCountsUnique = [];
        foreach ($officialSongTourTitles as $songId => $tourTitles) {
            $officialSongPlayCountsUnique[$songId] = count($tourTitles);
        }
        arsort($officialSongPlayCountsUnique);

        $userSongPlayCountsUnique = [];
        foreach ($userSongTourTitles as $songId => $tourTitles) {
            $userSongPlayCountsUnique[$songId] = count($tourTitles);
        }
        arsort($userSongPlayCountsUnique);

        // アーティストも一緒に読む（1曲ずつ読んでいて、曲の多い人で問い合わせが数百回になっていた）
        $officialSongs = DbSong::with('artist')->whereIn('id', array_keys($officialSongPlayCounts))->get()->keyBy('id');
        $userSongs = UserSong::with('artist')->whereIn('id', array_keys($userSongPlayCounts))->get()->keyBy('id');

        $buildTopSongs = function (array $officialCounts, array $userCounts) use ($officialSongs, $userSongs, $firstHeard) {
            $result = [];
            foreach ($officialCounts as $songId => $count) {
                $song = $officialSongs->get($songId);
                if ($song) {
                    $artist = $song->artist;
                    $result[] = [
                        'song_id' => 'official-' . $songId,
                        'title' => $song->title,
                        'artist_id' => $artist ? 'official-' . $artist->id : null,
                        'artist_name' => $artist ? $artist->name : '不明',
                        'count' => $count,
                    ];
                }
            }
            foreach ($userCounts as $songId => $count) {
                $song = $userSongs->get($songId);
                if ($song) {
                    $artist = $song->artist;
                    $result[] = [
                        'song_id' => 'user-' . $songId,
                        'title' => $song->title,
                        'artist_id' => $artist ? 'user-' . $artist->id : null,
                        'artist_name' => $artist ? $artist->name : '不明',
                        'count' => $count,
                    ];
                }
            }
            // 回数の多い順。同じ回数なら、初めて聴いた日が古い順
            usort($result, fn ($a, $b) => [$b['count'], $firstHeard[$a['song_id']] ?? '9999'] <=> [$a['count'], $firstHeard[$b['song_id']] ?? '9999']);
            return $result;
        };

        $topSongs = $buildTopSongs($officialSongPlayCounts, $userSongPlayCounts);
        $topSongsUnique = $buildTopSongs($officialSongPlayCountsUnique, $userSongPlayCountsUnique);

        $overallStats = [
            'total_shows' => $totalShows,
            'total_artists' => $totalArtists,
            'total_songs' => count($officialSongPlayCounts) + count($userSongPlayCounts),
            'total_venues' => $totalVenues,
        ];

        $officialArtists = Artist::whereIn('id', $dbSetlists->pluck('tour.artist_id')->filter()->unique())->get();
        $userArtists = UserArtist::whereIn('id', $userSetlists->pluck('concert.user_artist_id')->filter()->unique())->get();

        // Live Stamp Bookの下に表示する、アーティストごとのUnique Songs（自分が聴いた曲数）統計
        $songIdsByArtist = [];
        foreach ($dbAttendances as $attendance) {
            $tour = $attendance->dbSetlist?->tour;
            if (!$tour || !$tour->artist_id) {
                continue;
            }
            $setlist = $attendance->dbSetlist;
            foreach (array_merge($setlist->setlist ?? [], $setlist->encore ?? []) as $s) {
                if (isset($s['song']) && is_numeric($s['song'])) {
                    $songIdsByArtist['official-' . $tour->artist_id][(int) $s['song']] = true;
                }
            }
        }
        foreach ($userAttendances as $attendance) {
            $concert = $attendance->userSetlist?->concert;
            if (!$concert || !$concert->user_artist_id) {
                continue;
            }
            $setlist = $attendance->userSetlist;
            foreach (array_merge($setlist->setlist ?? [], $setlist->encore ?? []) as $s) {
                if (isset($s['song']) && is_numeric($s['song'])) {
                    $songIdsByArtist['user-' . $concert->user_artist_id][(int) $s['song']] = true;
                }
            }
        }

        $artistSongStats = collect();
        foreach ($officialArtists as $artist) {
            $ref = 'official-' . $artist->id;
            if (!isset($songIdsByArtist[$ref])) {
                continue;
            }
            $uniqueSongs = count($songIdsByArtist[$ref]);
            $totalSongs = DbSong::where('artist_id', $artist->id)->count();
            // 曲が登録されていないアーティストはスタンプ帳が作れないので出さない
            if ($totalSongs === 0) {
                continue;
            }
            $performedTotal = $this->performedDbSongTotal($artist->id, $totalSongs);
            $artistSongStats->push([
                'id' => $ref,
                'name' => $artist->name,
                'unique_songs' => $uniqueSongs,
                'total_songs' => $totalSongs,
                'percentage' => $totalSongs > 0 ? round($uniqueSongs / $totalSongs * 100, 1) : 0,
                'performed_total' => $performedTotal,
                'performed_percentage' => $performedTotal > 0 ? round($uniqueSongs / $performedTotal * 100, 1) : 0,
            ]);
        }
        foreach ($userArtists as $artist) {
            $ref = 'user-' . $artist->id;
            if (!isset($songIdsByArtist[$ref])) {
                continue;
            }
            $uniqueSongs = count($songIdsByArtist[$ref]);
            $totalSongs = UserSong::where('user_artist_id', $artist->id)->count();
            if ($totalSongs === 0) {
                continue;
            }
            $performedTotal = $this->performedUserSongTotal($artist->id, $totalSongs);
            $artistSongStats->push([
                'id' => $ref,
                'name' => $artist->name,
                'unique_songs' => $uniqueSongs,
                'total_songs' => $totalSongs,
                'percentage' => $totalSongs > 0 ? round($uniqueSongs / $totalSongs * 100, 1) : 0,
                'performed_total' => $performedTotal,
                'performed_percentage' => $performedTotal > 0 ? round($uniqueSongs / $performedTotal * 100, 1) : 0,
            ]);
        }
        $artistSongStats = $artistSongStats->sortByDesc('percentage')->values();
        // 「演奏曲のみ」にしたときの表：全曲をライブで演奏されたことがある曲だけにして数え、割合の順に並べ直す
        $artistSongStatsPerformed = $artistSongStats
            ->map(fn ($stat) => array_merge($stat, ['total_songs' => $stat['performed_total'], 'percentage' => $stat['performed_percentage']]))
            ->sortByDesc('percentage')
            ->values();
        // スタンプ帳へのボタンとアーティストのドロップダウンは、初めてライブに行った順に並べる（表は回数・割合の順のまま）
        $firstDates = \App\Models\ExternalUserAttendance::firstDatesByArtistRef($attendances);
        $stampBookArtists = $artistSongStats->sortBy(fn ($stat) => $firstDates[$stat['id']] ?? '9999-12-31')->values();

        $officialArtistStats = $dbAttendances
            ->filter(fn ($a) => $a->dbSetlist?->tour?->artist)
            ->groupBy(fn ($a) => $a->dbSetlist->tour->artist_id)
            ->map(function ($group) {
                $artist = $group->first()->dbSetlist->tour->artist;
                return [
                    'id' => 'official-' . $artist->id,
                    'name' => $artist->name,
                    'show_count' => $group->count(),
                ];
            });

        $userArtistStats = $userAttendances
            ->filter(fn ($a) => $a->userSetlist?->concert?->artist)
            ->groupBy(fn ($a) => $a->userSetlist->concert->user_artist_id)
            ->map(function ($group) {
                $artist = $group->first()->userSetlist->concert->artist;
                return [
                    'id' => 'user-' . $artist->id,
                    'name' => $artist->name,
                    'show_count' => $group->count(),
                ];
            });

        $artistStats = collect($officialArtistStats)->merge($userArtistStats)->sortByDesc('show_count')->values();
        $tabArtistStats = $artistStats->sortBy(fn ($stat) => $firstDates[$stat['id']] ?? '9999-12-31')->values();

        $venueStats = \App\Models\VenueAlias::countByVenue($attendances->map(fn ($a) => [$a->venue, $a->attended_date]))
            ->take(10);
        // Map のタブ：都道府県ランキング
        $prefectureStats = \App\Support\VenueMap::build(static::venueCounts($attendances))['prefectures'];

        $yearStats = $attendances
            ->filter(fn ($a) => $a->attended_date)
            ->groupBy(fn ($a) => $a->attended_date->format('Y'))
            ->map(fn ($group, $year) => (object) ['year' => $year, 'count' => $group->count()])
            ->sortByDesc('count')
            ->take(10)
            ->values();
        // Recap のカード（年ごとの公演数と写真。新しい年から）。リンクは本人だけ（Recap は自分の分しか開けない）
        $recapYears = \App\Support\YearRecap::cardYears($attendances
            ->filter(fn ($a) => $a->attended_date && $a->attended_date->toDateString() <= now()->toDateString())
            ->map(fn ($a) => ['date' => $a->attended_date->format('Y-m-d'), 'cover' => $a->cover_image_url])->values()->all());

        // トピックス（最近初めて聴いた曲・久しぶりに聴いた曲・自分が聴いた「久しぶり」・初めて聴いた曲の年表）を、公式アーティストの参加記録からまとめる
        $heardByArtist = static::heardByArtist($attendances);
        ['topicHeardRevivals' => $topicHeardRevivals, 'topicFirstHeard' => $topicFirstHeard,
         'topicWelcomeBack' => $topicWelcomeBack, 'topicRecentFirst' => $topicRecentFirst, 'topicRecentFirstAll' => $topicRecentFirstAll]
            = \App\Support\ArtistTopics::combined($heardByArtist);

        return view('mypage.index', compact('attendances', 'overallStats', 'topSongs', 'topSongsUnique', 'artistStats', 'tabArtistStats', 'artistSongStats', 'artistSongStatsPerformed', 'stampBookArtists', 'venueStats', 'prefectureStats', 'yearStats', 'recapYears', 'topicHeardRevivals', 'topicFirstHeard', 'topicWelcomeBack', 'topicRecentFirst', 'topicRecentFirstAll', 'isOwner', 'asProfile', 'statsUser'));
    }

    // 参加記録（公式のアーティストのセトリがあるもの）で聴いた曲を、アーティストごとに（ArtistTopics::combined・YearRecap の形）。
    // $attendances は dbSetlist.tour.artist を読み込んでおく
    public static function heardByArtist($attendances): array
    {
        $heardByArtist = [];
        $artistsWithSongs = \App\Models\DbSong::whereNotNull('artist_id')->distinct()->pluck('artist_id')->flip();
        foreach ($attendances as $attendance) {
            $setlist = $attendance->dbSetlist;
            if (!$setlist || !$setlist->tour) {
                continue;
            }
            // 名義の曲が無いソロプロジェクト（桜井和寿など）のライブは、帰属しているバンドの曲を演奏しているので、バンドの記録に入れる
            $tourArtist = $setlist->tour->artist;
            $heardArtistId = $tourArtist?->band_artist_id && !isset($artistsWithSongs[(int) $tourArtist->id]) ? (int) $tourArtist->band_artist_id : $setlist->tour->artist_id;
            $heardByArtist[$heardArtistId][] = [
                'date' => $attendance->attended_date ? $attendance->attended_date->format('Y-m-d') : substr((string) $setlist->tour->date1, 0, 10),
                'title' => $setlist->tour->title,
                'url' => route('mypage.attendances.show', ['attendance' => $attendance, 'from' => 'stats']),
                'song_ids' => collect(array_merge($setlist->setlist ?? [], $setlist->encore ?? []))
                    ->filter(fn ($s) => is_numeric($s['song'] ?? null))->map(fn ($s) => (int) $s['song'])->values()->all(),
                'titles' => \App\Support\ArtistTopics::versionTitles(array_merge($setlist->setlist ?? [], $setlist->encore ?? [])),
            ];
        }

        return $heardByArtist;
    }
}
