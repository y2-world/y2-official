<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ComputesDbSongStamps;
use App\Http\Controllers\Concerns\SplitsKindRef;
use App\Models\Artist;
use App\Models\DbSetlist;
use App\Models\DbSong;
use App\Models\ExternalUser;
use App\Models\UserArtist;
use App\Models\UserSetlist;
use App\Models\UserSong;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MyPageStatsController extends Controller
{
    use ComputesDbSongStamps;
    use SplitsKindRef;

    // My Stamp Books一覧（/mypage/stamp-books）は、My Stamps（My Statistics の Stamps タブと同じ内容：スタンプ帳とアーティストごとのランキング）へ
    public function index()
    {
        return redirect()->route('mypage.stats', ['stats_tab' => 'stamps', 'only' => 'stamps']);
    }

    // スタンプ帳があるアーティスト（[['ref' => 'official-1', 'name' => ...], ...]）。
    // 対象は出席記録を残しているアーティスト（公式・ユーザー登録の両方）のみ。
    private function stampBookArtists(ExternalUser $user)
    {
        $attendances = $user
            ->attendances()
            ->withSetlist()
            ->with(['dbSetlist.tour', 'userSetlist.concert'])
            ->get();

        $attendedOfficialArtistIds = $attendances
            ->pluck('dbSetlist.tour.artist_id')
            ->filter()
            ->unique();
        $attendedUserArtistIds = $attendances
            ->pluck('userSetlist.concert.user_artist_id')
            ->filter()
            ->unique();

        // 曲が登録されていないアーティストはスタンプ帳が作れないので出さない。
        // 公式・ユーザー登録をまとめて、初めてライブに行った順に並べる（My Statistics のスタンプのタブと同じ）
        $firstDates = \App\Models\ExternalUserAttendance::firstDatesByArtistRef($attendances);

        return Artist::whereIn('id', $attendedOfficialArtistIds)->whereHas('songs')->get()
            ->map(fn ($artist) => ['ref' => 'official-' . $artist->id, 'name' => $artist->name])
            ->concat(UserArtist::whereIn('id', $attendedUserArtistIds)
                ->whereIn('id', \App\Models\UserSong::select('user_artist_id'))->get()
                ->map(fn ($artist) => ['ref' => 'user-' . $artist->id, 'name' => $artist->name]))
            ->sortBy(fn ($artist) => $firstDates[$artist['ref']] ?? '9999-12-31')
            ->values();
    }

    // アーティスト別の自分専用統計（/stats/artist/{id} のMy Page版）。
    // $artistId は "official-{id}" / "user-{id}" 形式。
    // 統計を見るユーザー。?user= で他のユーザーを指定すると、その人のアーティスト別のstats・スタンプ帳を見られる
    //（プロフィールと同じく、ログインしている人なら誰でも見られる）
    private ?ExternalUser $statsUser = null;

    private function resolveStatsUser(Request $request): ExternalUser
    {
        $viewer = Auth::guard('external')->user();
        $viewedUserId = $request->query('user');
        if (!$viewedUserId || (int) $viewedUserId === (int) $viewer->id) {
            return $viewer;
        }

        return ExternalUser::findOrFail($viewedUserId);
    }

    // タブの「Artists」：統計を見ているユーザーが参加したアーティスト（公式・自分で登録したもの）に切り替える
    private function tabArtists(string $currentRef): array
    {
        $attendances = $this->statsUser->attendances()->withSetlist()->with(['dbSetlist.tour.artist', 'userSetlist.concert.artist'])->get();
        $artists = [];
        foreach ($attendances as $attendance) {
            if ($artist = $attendance->dbSetlist?->tour?->artist) {
                $artists['official-' . $artist->id] ??= ['name' => $artist->name, 'count' => 0];
                $artists['official-' . $artist->id]['count']++;
            } elseif ($artist = $attendance->userSetlist?->concert?->artist) {
                $artists['user-' . $artist->id] ??= ['name' => $artist->name, 'count' => 0];
                $artists['user-' . $artist->id]['count']++;
            }
        }
        // 初めてライブに行った順
        $firstDates = \App\Models\ExternalUserAttendance::firstDatesByArtistRef($attendances);
        uksort($artists, fn ($a, $b) => strcmp($firstDates[$a] ?? '9999', $firstDates[$b] ?? '9999'));

        return collect($artists)->map(fn ($a, $ref) => [
            'name' => $a['name'],
            'url' => route('mypage.stats.artist', $this->isOwner() ? $ref : ['artistId' => $ref, 'user' => $this->statsUser->id]),
            'current' => $ref === $currentRef,
        ])->values()->all();
    }

    // Yuki 本人の、マイページで作ったアーティストに結び付いている公式アーティストの id。
    // 公式の Database に曲が無く、Yuki's Stats・スタンプ帳がこのアーティストの曲で数えているときだけ（StatsController::yukiHeard と同じ条件）
    private function yukiOfficialFor($userArtistId): ?int
    {
        $userArtist = UserArtist::find($userArtistId);
        $official = $userArtist ? \App\Support\ArtistLink::officialFor($userArtist) : null;
        if (!$official || \App\Models\DbSong::where('artist_id', $official->id)->exists()) {
            return null;
        }

        return (int) $official->id;
    }

    private function isOwner(): bool
    {
        return (int) $this->statsUser->id === (int) Auth::guard('external')->id();
    }

    public function artist(Request $request, $artistId)
    {
        [$kind, $id] = $this->splitRef($artistId);
        $this->statsUser = $this->resolveStatsUser($request);

        // Yuki 本人のアカウントの公式アーティストの stats は、Yuki's Setlists の記録の stats（Yuki's Stats）へ
        if ($kind === 'official' && $this->statsUser->is_yuki) {
            return redirect()->route('stats.artist', $id);
        }
        // マイページで作ったアーティストも、同じ名前の公式アーティストの Yuki's Stats がこのアーティストの曲で数えていれば、そちらへ
        if ($kind === 'user' && $this->statsUser->is_yuki && ($officialId = $this->yukiOfficialFor($id))) {
            return redirect()->route('stats.artist', $officialId);
        }

        if ($kind === 'official') {
            return $this->officialArtistStats($id);
        }

        return $this->userArtistStats($id);
    }

    // Playback：このアーティストのライブの全期間の振り返り（Data タブのいちばん上から）。ほかの人の Stats からも（?user=）
    public function playback(Request $request, $artistId)
    {
        [$kind, $id] = $this->splitRef($artistId);
        $this->statsUser = $this->resolveStatsUser($request);
        if ($kind === 'official' && $this->statsUser->is_yuki) {
            return redirect()->route('stats.playback', $id);
        }
        if ($kind === 'user' && $this->statsUser->is_yuki && ($officialId = $this->yukiOfficialFor($id))) {
            return redirect()->route('stats.playback', $officialId);
        }
        if ($kind === 'official') {
            $artist = Artist::findOrFail($id);
            // Stats のトピックスと同じ（組になっているアーティストの参加記録も入れる）
            $attendances = $this->statsUser->attendances()->with('dbSetlist.tour')->whereHas('dbSetlist.tour', fn ($q) => $q->ofSongArtist($id))->get();
            $heard = \App\Support\ArtistTopics::heardFromAttendances($attendances);
            $topics = new \App\Support\ArtistTopics((int) $artist->id);
        } else {
            $artist = UserArtist::findOrFail($id);
            $attendances = $this->statsUser->attendances()->with('userSetlist.concert')->whereHas('userSetlist.concert', fn ($q) => $q->where('user_artist_id', $id))->get();
            $heard = \App\Support\ArtistTopics::heardFromAttendances($attendances, true);
            $topics = new \App\Support\ArtistTopics((int) $artist->id, true);
        }
        $isOwner = $this->isOwner();
        // 公演数・始まり・最後に行ったライブ・会場は、Stats と同じくそのアーティストのツアーの参加記録だけ（組になっているアーティストのライブは入れない。曲は数える）
        $ownShows = $kind === 'official' ? $attendances->filter(fn ($a) => (int) optional($a->dbSetlist->tour)->artist_id === (int) $id) : $attendances;

        return view('playback.show', [
            // よく訪れた会場（上位5つ。改称前の名前などは同じ会場）
            // 組のアーティストのライブも $heard に入っているので、初めて聴いた曲はそこで先に聴いた曲を外せる（$otherHeard は要らない）
            'playback' => $topics->playback($heard, \App\Support\ArtistTopics::heardFromAttendances($ownShows, $kind !== 'official'))
                // 上から5つ。5つ目と同じ回数の会場は全部
                + ['venues' => ($allVenues = \App\Models\VenueAlias::countByVenue($ownShows->map(fn ($a) => [$a->venue, (string) $a->attended_date]))->values())
                    ->filter(fn ($v, $i) => $i < 5 || $v->count === ($allVenues[4]->count ?? null))
                ->map(fn ($v) => ['venue' => $v->venue, 'count' => $v->count])->values()->all()]
                // 写真：参加記録の写真（公演日の順・重複なし）と、最後に行ったライブの写真
                + ['covers' => ($sortedShows = $ownShows->filter(fn ($a) => $a->attended_date && $a->attended_date->toDateString() <= now()->toDateString())->sortBy(fn ($a) => $a->attended_date->toDateString())->values())
                    ->pluck('cover_image_url')->filter()->unique()->values()->all(),
                    'lastCover' => $sortedShows->last()?->cover_image_url],
            'artistName' => $artist->name,
            'name' => $this->statsUser->name ?: 'My',
            'backUrl' => route('mypage.stats.artist', $isOwner ? $artistId : ['artistId' => $artistId, 'user' => $this->statsUser->id]),
        ]);
    }

    private function officialArtistStats($id)
    {
        $artist = Artist::find($id);
        if (!$artist) {
            abort(404);
        }

        $attendances = $this->statsUser
            ->attendances()
            ->with('dbSetlist.tour')
            ->whereHas('dbSetlist.tour', fn ($q) => $q->where('artist_id', $id))
            ->get();

        $totalShows = $attendances->count();

        $songPlayCounts = [];
        // 同名ツアーを1回だけカウントする版：[songId => [tourTitle1, tourTitle2, ...]]
        $songTourTitles = [];
        foreach ($attendances as $attendance) {
            $setlist = $attendance->dbSetlist;
            if (!$setlist) {
                continue;
            }
            // 1つのセットリスト（＝1回のライブ参加）内で同じ曲が複数回演奏されても1回とカウントする
            $songsInThisSetlist = [];
            $tourTitle = $setlist->tour->title ?? 'Unknown';
            foreach (array_merge($setlist->setlist ?? [], $setlist->encore ?? []) as $s) {
                if (isset($s['song']) && is_numeric($s['song'])) {
                    // 別曲として扱う表記（SeparateTitles）は、その表記の仮の曲（マイナスの id）として数える
                    $songId = \App\Support\SeparateTitles::idFor((int) $s['song'], $s['alternative_title'] ?? null);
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
        }
        arsort($songPlayCounts);

        $songPlayCountsUnique = [];
        foreach ($songTourTitles as $songId => $tourTitles) {
            $songPlayCountsUnique[$songId] = count($tourTitles);
        }
        arsort($songPlayCountsUnique);

        $songs = DbSong::whereIn('id', array_keys($songPlayCounts))->get()->keyBy('id');

        $buildAllSongs = function (array $counts) use ($songs) {
            $result = [];
            foreach ($counts as $songId => $count) {
                $title = $songId < 0 ? \App\Support\SeparateTitles::titleOf((int) $songId) : $songs->get($songId)?->title;
                if ($title !== null) {
                    $result[] = [
                        'song_id' => 'official-' . $songId,
                        'title' => $title,
                        'count' => $count,
                    ];
                }
            }
            return $result;
        };

        $allSongs = $buildAllSongs($songPlayCounts);
        $allSongsUnique = $buildAllSongs($songPlayCountsUnique);

        $totalSongs = count($allSongs);

        $yearStats = $attendances
            ->filter(fn ($a) => $a->attended_date)
            ->groupBy(fn ($a) => $a->attended_date->format('Y'))
            ->map(fn ($group, $year) => (object) ['year' => $year, 'count' => $group->count()])
            // 回数の多い順（同じ回数なら新しい年から）。Yuki の stats と同じ
            ->sortKeysDesc()
            ->sortByDesc('count')
            ->values();

        $venueStats = $attendances
            ->filter(fn ($a) => $a->venue)
            ->groupBy('venue')
            ->map(fn ($group, $venue) => (object) ['venue' => $venue, 'count' => $group->count()])
            ->sortByDesc('count')
            ->values();

        $artistRef = 'official-' . $artist->id;
        // 曲が登録されていないアーティストはスタンプ帳のボタンを出さない（null）
        $stampsRoute = \App\Models\DbSong::where('artist_id', $artist->id)->exists()
            ? route('mypage.stats.stamps', $this->isOwner() ? $artistRef : ['artistId' => $artistRef, 'user' => $this->statsUser->id])
            : null;
        $isOwner = $this->isOwner();
        $statsUser = $this->statsUser;
        $tabArtists = $this->tabArtists($artistRef);

        // トピックス（最近初めて聴いた曲・久しぶりに聴いた曲・自分が聴いた「久しぶり」・初めて聴いた曲の年表）。
        // 生で聴いた曲の記録なので、組になっているアーティスト（ソロプロジェクトとそのバンド）の参加記録も入れる
        $topicAttendances = $this->statsUser
            ->attendances()
            ->with('dbSetlist.tour')
            ->whereHas('dbSetlist.tour', fn ($q) => $q->ofSongArtist($id))
            ->get();
        $heard = \App\Support\ArtistTopics::heardFromAttendances($topicAttendances);
        $topics = new \App\Support\ArtistTopics((int) $artist->id);
        $topicHeardRevivals = $topics->heardRevivals($heard);
        $topicFirstHeard = $topics->firstHeardTimeline($heard);
        $topicWelcomeBack = $topics->welcomeBack($heard);
        // Long Time No Play（参加記録の版）：自分が最後に聴いてからいちばん長い間聴いていない曲（50曲まで）
        $topicPersonalDormant = $topics->personalDormant($heard);
        $topicRecentFirst = $topics->recentFirstListens($heard);
        $topicRecentFirstAll = $topics->recentFirstListens($heard, false);
        // Album Progress：シングル・アルバムごとに、収録曲のうち聴いた曲の数（Yuki's Stats と同じ）
        $topicAlbumProgress = $topics->albumProgress($heard);
        // Yet to Hear：ライブで演奏されたことがあるのに、まだ聴いていない曲（Yuki's Stats と同じ）。福山雅治は DOUBLE ENCORE だけで演奏したツアーを数えない一覧も
        $topicNotYetHeard = $topics->notYetHeard($heard);
        $topicNotYetHeardNoDoubleEncore = (int) $artist->id === \App\Support\EncoreBlocks::HIKIGATARI_ARTIST_ID
            ? $topics->notYetHeard($heard, true) : null;
        // 「イベントを除く」にチェックを付けたときの一覧
        $topicNotYetHeardNoEvent = $topics->notYetHeard($heard, false, true);
        $topicNotYetHeardNoDoubleEncoreNoEvent = (int) $artist->id === \App\Support\EncoreBlocks::HIKIGATARI_ARTIST_ID
            ? $topics->notYetHeard($heard, true, true) : null;

        return view('mypage.stats.artist', compact(
            'artist',
            'artistRef',
            'stampsRoute',
            'isOwner',
            'statsUser',
            'tabArtists',
            'totalShows',
            'totalSongs',
            'allSongs',
            'allSongsUnique',
            'yearStats',
            'venueStats',
            'topicHeardRevivals',
            'topicFirstHeard',
            'topicWelcomeBack',
            'topicPersonalDormant',
            'topicRecentFirst',
            'topicRecentFirstAll',
            'topicAlbumProgress',
            'topicNotYetHeard',
            'topicNotYetHeardNoDoubleEncore',
            'topicNotYetHeardNoEvent',
            'topicNotYetHeardNoDoubleEncoreNoEvent'
        ));
    }

    private function userArtistStats($id)
    {
        $artist = UserArtist::find($id);
        if (!$artist) {
            abort(404);
        }

        $attendances = $this->statsUser
            ->attendances()
            ->with('userSetlist.concert')
            ->whereHas('userSetlist.concert', fn ($q) => $q->where('user_artist_id', $id))
            ->get();

        $totalShows = $attendances->count();

        $songPlayCounts = [];
        $songTourTitles = [];
        foreach ($attendances as $attendance) {
            $setlist = $attendance->userSetlist;
            if (!$setlist) {
                continue;
            }
            $songsInThisSetlist = [];
            $tourTitle = $setlist->concert->title ?? 'Unknown';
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
        }
        arsort($songPlayCounts);

        $songPlayCountsUnique = [];
        foreach ($songTourTitles as $songId => $tourTitles) {
            $songPlayCountsUnique[$songId] = count($tourTitles);
        }
        arsort($songPlayCountsUnique);

        $songs = UserSong::whereIn('id', array_keys($songPlayCounts))->get()->keyBy('id');

        $buildAllSongs = function (array $counts) use ($songs) {
            $result = [];
            foreach ($counts as $songId => $count) {
                $song = $songs->get($songId);
                if ($song) {
                    $result[] = [
                        'song_id' => 'user-' . $songId,
                        'title' => $song->title,
                        'count' => $count,
                    ];
                }
            }
            return $result;
        };

        $allSongs = $buildAllSongs($songPlayCounts);
        $allSongsUnique = $buildAllSongs($songPlayCountsUnique);

        $totalSongs = count($allSongs);

        $yearStats = $attendances
            ->filter(fn ($a) => $a->attended_date)
            ->groupBy(fn ($a) => $a->attended_date->format('Y'))
            ->map(fn ($group, $year) => (object) ['year' => $year, 'count' => $group->count()])
            // 回数の多い順（同じ回数なら新しい年から）。Yuki の stats と同じ
            ->sortKeysDesc()
            ->sortByDesc('count')
            ->values();

        $venueStats = $attendances
            ->filter(fn ($a) => $a->venue)
            ->groupBy('venue')
            ->map(fn ($group, $venue) => (object) ['venue' => $venue, 'count' => $group->count()])
            ->sortByDesc('count')
            ->values();

        $artistRef = 'user-' . $artist->id;
        // 曲が登録されていないアーティストはスタンプ帳のボタンを出さない（null）
        $stampsRoute = \App\Models\UserSong::where('user_artist_id', $artist->id)->exists()
            ? route('mypage.stats.stamps', $this->isOwner() ? $artistRef : ['artistId' => $artistRef, 'user' => $this->statsUser->id])
            : null;
        $isOwner = $this->isOwner();
        $statsUser = $this->statsUser;
        $tabArtists = $this->tabArtists($artistRef);

        // トピックス（公式アーティストと同じ。登録したシングル・アルバムの発売日で新曲を判定する）
        $heard = \App\Support\ArtistTopics::heardFromAttendances($attendances, true);
        $topics = new \App\Support\ArtistTopics((int) $artist->id, true);
        $topicHeardRevivals = $topics->heardRevivals($heard);
        $topicFirstHeard = $topics->firstHeardTimeline($heard);
        $topicWelcomeBack = $topics->welcomeBack($heard);
        // Long Time No Play（参加記録の版）：自分が最後に聴いてからいちばん長い間聴いていない曲（50曲まで）
        $topicPersonalDormant = $topics->personalDormant($heard);
        $topicRecentFirst = $topics->recentFirstListens($heard);
        $topicRecentFirstAll = $topics->recentFirstListens($heard, false);
        // Album Progress：シングル・アルバムごとに、収録曲のうち聴いた曲の数（Yuki's Stats と同じ）
        $topicAlbumProgress = $topics->albumProgress($heard);
        // Yet to Hear：ライブで演奏されたことがあるのに、まだ聴いていない曲（Yuki's Stats と同じ）
        $topicNotYetHeard = $topics->notYetHeard($heard);
        $topicNotYetHeardNoEvent = $topics->notYetHeard($heard, false, true);
        // トピックスの曲・ツアーのリンク先はマイページのページ
        // ほかの人の stats を見ているときは、その人の参加記録のタブ（?user=）で開く
        $topicSongUrl = fn ($songId) => route('mypage.user_songs.show', ['id' => $songId] + ($isOwner ? [] : ['tab' => 'mine', 'user' => $this->statsUser->id]));
        $topicTourUrl = fn ($tourId) => route('mypage.user_concerts.show', $tourId);

        return view('mypage.stats.artist', compact(
            'artist',
            'artistRef',
            'stampsRoute',
            'isOwner',
            'statsUser',
            'tabArtists',
            'totalShows',
            'totalSongs',
            'allSongs',
            'allSongsUnique',
            'yearStats',
            'venueStats',
            'topicHeardRevivals',
            'topicFirstHeard',
            'topicWelcomeBack',
            'topicPersonalDormant',
            'topicRecentFirst',
            'topicRecentFirstAll',
            'topicAlbumProgress',
            'topicNotYetHeard',
            'topicNotYetHeardNoEvent',
            'topicSongUrl',
            'topicTourUrl'
        ));
    }

    // アーティストのdatabase楽曲カタログを台紙にしたスタンプ帳。
    // $artistId は "official-{id}" / "user-{id}" 形式。
    // ?user={id} クエリで他ユーザーのスタンプ帳も閲覧できる（プロフィールページのリンク先）。
    // 省略時はログイン中の自分。
    public function stamps(Request $request, $artistId)
    {
        [$kind, $id] = $this->splitRef($artistId);

        $externalUser = $this->statsUser = $this->resolveStatsUser($request);

        // Yuki 本人のアカウントの公式アーティストのスタンプ帳は、Yuki's Setlists の記録のスタンプ帳へ
        if ($kind === 'official' && $externalUser->is_yuki) {
            return redirect()->route('stats.stamps', $id);
        }
        if ($kind === 'user' && $externalUser->is_yuki && ($officialId = $this->yukiOfficialFor($id))) {
            return redirect()->route('stats.stamps', $officialId);
        }

        if ($kind === 'official') {
            return $this->officialStamps($id, $externalUser);
        }

        return $this->userStamps($id, $externalUser);
    }

    // 判定基準はStatsController::getStampBookと同じ考え方だが、「演奏済み」の元データが
    // SlSetlist（Yuki本人の記録）ではなく、自分が記録したExternalUserAttendanceになる。
    // db_setlistsはSlSetlistと違いフェス形式（block/interleaved）を持たず、songキーが
    // 直接db_song_idを指すため、SlSong経由の変換やフェス展開は不要でシンプルになる。
    private function officialStamps($artistId, $externalUser)
    {
        $artist = Artist::find($artistId);
        if (!$artist) {
            abort(404);
        }

        $attendedSetlistIds = $externalUser
            ->attendances()
            ->whereHas('dbSetlist.tour', fn ($q) => $q->ofSongArtist($artistId))
            ->pluck('db_setlist_id');

        $setlists = DbSetlist::whereIn('id', $attendedSetlistIds)->with('tour')->get();

        // type=0（ツアー）・1（単発ライブ）以外（イベント）はFES扱いとし、
        // そちらでしか演奏されていない曲は台紙上で区別できるようにする
        $playedDbSongIdsNormal = [];
        $playedDbSongIdsFes = [];
        // 福山雅治のDOUBLE ENCORE（2つ目以降のアンコール）は弾き語りなので、そこでしか聴いていない曲はギター柄のスタンプにする
        $playedDbSongIdsDoubleEncore = [];
        $playedDbSongIdsOutsideDoubleEncore = [];
        // LIVE・FES・弾き語りのうち2つ以上で聴いた曲は、スタンプを聴いた順に重ねる（StampLayers）。セトリごとに、初めて参加した日
        $firstDates = [];
        $attendedDates = $this->firstAttendedDates($externalUser, 'db_setlist_id', $setlists);
        $isHikigatariArtist = (int) $artistId === \App\Support\EncoreBlocks::HIKIGATARI_ARTIST_ID;
        foreach ($setlists as $setlist) {
            $isFes = !in_array((int) ($setlist->tour->type ?? 0), [0, 1], true);
            $encore = array_values((array) ($setlist->encore ?? []));
            $encoreBlocks = \App\Support\EncoreBlocks::blockIndexes($encore);
            foreach (array_merge($setlist->setlist ?? [], $encore) as $position => $s) {
                if (isset($s['song']) && is_numeric($s['song'])) {
                    // 別に数える表記（SeparateTitles）で聴いた曲は、その表記の仮の曲（マイナスの id）として数える
                    $s['song'] = \App\Support\SeparateTitles::idFor((int) $s['song'], $s['alternative_title'] ?? null);
                    if ($isFes) {
                        $playedDbSongIdsFes[(int) $s['song']] = true;
                    } else {
                        $playedDbSongIdsNormal[(int) $s['song']] = true;
                    }
                    $encoreIndex = $position - count($setlist->setlist ?? []);
                    $isDoubleEncore = $encoreIndex >= 0 && ($encoreBlocks[$encoreIndex] ?? 0) >= \App\Support\EncoreBlocks::DOUBLE_ENCORE;
                    if ($isDoubleEncore) {
                        $playedDbSongIdsDoubleEncore[(int) $s['song']] = true;
                    } else {
                        $playedDbSongIdsOutsideDoubleEncore[(int) $s['song']] = true;
                    }
                    $kind = $isFes ? 'fes' : ($isDoubleEncore && $isHikigatariArtist ? 'hikigatari' : 'live');
                    \App\Support\StampLayers::keepFirst($firstDates, (int) $s['song'], $kind, $attendedDates[$setlist->id] ?? null);
                }
            }
        }

        $heard = $this->heardStats($externalUser, 'db_setlist_id', $setlists, true);
        $playedDbSongIds = $playedDbSongIdsNormal + $playedDbSongIdsFes;
        $fesOnlyDbSongIds = array_diff_key($playedDbSongIdsFes, $playedDbSongIdsNormal);
        $hikigatariDbSongIds = (int) $artistId === \App\Support\EncoreBlocks::HIKIGATARI_ARTIST_ID
            ? array_diff_key($playedDbSongIdsDoubleEncore, $playedDbSongIdsOutsideDoubleEncore)
            : [];

        $everPerformedDbSongIds = $this->everPerformedDbSongIds((int) $artistId);

        $stampFilters = $this->stampDiscographyFilters((int) $artistId);

        $dbSongs = $this->withSeparatedSongs(DbSong::where('artist_id', $artistId)->orderBy('sort_order')->get());
        $performed = $this->performedStats((int) $artistId);
        $stamps = $dbSongs->map(function (DbSong $song) use ($playedDbSongIds, $everPerformedDbSongIds, $fesOnlyDbSongIds, $hikigatariDbSongIds, $firstDates, $stampFilters, $heard, $performed) {
            return \App\Support\StampHeardOrder::attributes($heard[$song->id] ?? null) + [
                'song_id' => $song->id,
                'performed_last' => $performed[$song->id]['performed_last'] ?? null,
                'performed_count' => $performed[$song->id]['performed_count'] ?? 0,
                'performed_last_title' => $performed[$song->id]['performed_last_title'] ?? '',
                'performed_most_title' => $performed[$song->id]['performed_most_title'] ?? '',
                // 別に数える表記の仮の曲は、元の曲と同じところ（ほかの人のスタンプ帳からは、元の曲のページをその表記で絞り込んで）
                'song_url' => $song->id < 0
                    ? ($this->isOwner() ? route('mypage.attendances.index', ['song_id' => 'official-' . \App\Support\SeparateTitles::baseOf($song->id)]) : $this->separatedSongUrl($song->id, ['tab' => 'mine', 'user' => $this->statsUser->id]))
                    : ($this->isOwner() ? route('mypage.attendances.index', ['song_id' => 'official-' . $song->id]) : route('songs.show', ['id' => $song->id, 'tab' => 'mine', 'user' => $this->statsUser->id])),
                'title' => $song->title,
                // ほかの人との曲のアーティスト表記（スタンプでは曲名のあとに灰色で出す）
                'credit' => $song->credit,
                'done' => isset($playedDbSongIds[$song->id]),
                // セトリの記録が無くて判断できない（null）ときは、未演奏にしない
                'never_performed' => $everPerformedDbSongIds !== null && !isset($everPerformedDbSongIds[$song->id]),
                'fes_only' => isset($fesOnlyDbSongIds[$song->id]),
                'hikigatari_only' => isset($hikigatariDbSongIds[$song->id]),
                'stamp_layers' => \App\Support\StampLayers::order($firstDates[$song->id] ?? [], isset($fesOnlyDbSongIds[$song->id]), isset($hikigatariDbSongIds[$song->id])),
                'filter_keys' => $this->stampFilterKeys($song->id, $stampFilters),
                // Singles で絞り込んだときは曲名のまま（シングルの表記にしない）
                'track_titles' => \Illuminate\Support\Arr::except($this->stampTrackTitles($song->id, $stampFilters), 'single'),
                'versions' => $this->stampVersions($song->id, $stampFilters, $performed[$song->id]['performed_titles'] ?? []),
                'track_orders' => $this->stampTrackOrders($song->id, $stampFilters),
            ];
        });

        return $this->renderStampsView($artist, $stamps, $externalUser, $stampFilters, 'official-' . $artist->id);
    }

    // ユーザー登録アーティストのスタンプ帳。「自分が参加したセットリストで演奏された曲か」
    // に加えて、そのアーティストのmanage画面に登録された全ツアー記録を基準に
    // 「そもそもライブで一度も演奏されていない曲」を never_performed として区別する
    // （公式側のeverPerformedDbSongIdsと同じ考え方。manage画面で全ツアーが登録されて
    // いる前提のため、登録が不完全なアーティストでは正確性が下がる点に留意）。
    // type（0=ツアー・1=単発ライブ以外はフェス扱い）は公式側と同様に区別し、
    // フェスでしか演奏されていない曲はfes_onlyとして台紙上で区別できるようにする。
    private function userStamps($artistId, $externalUser)
    {
        $artist = UserArtist::find($artistId);
        if (!$artist) {
            abort(404);
        }

        $everPerformedUserSongIds = $this->everPerformedUserSongIds((int) $artistId);

        $attendedSetlistIds = $externalUser
            ->attendances()
            ->whereHas('userSetlist.concert', fn ($q) => $q->where('user_artist_id', $artistId))
            ->pluck('user_setlist_id');

        $setlists = UserSetlist::whereIn('id', $attendedSetlistIds)->with('concert')->get();

        $playedUserSongIdsNormal = [];
        $playedUserSongIdsFes = [];
        // LIVE と FES の両方で聴いた曲は、スタンプを聴いた順に重ねる（StampLayers）
        $firstDates = [];
        $attendedDates = $this->firstAttendedDates($externalUser, 'user_setlist_id', $setlists);
        foreach ($setlists as $setlist) {
            $isFes = !in_array((int) ($setlist->concert->type ?? 0), [0, 1], true);
            foreach (array_merge($setlist->setlist ?? [], $setlist->encore ?? []) as $s) {
                if (isset($s['song']) && is_numeric($s['song'])) {
                    \App\Support\StampLayers::keepFirst($firstDates, (int) $s['song'], $isFes ? 'fes' : 'live', $attendedDates[$setlist->id] ?? null);
                    if ($isFes) {
                        $playedUserSongIdsFes[(int) $s['song']] = true;
                    } else {
                        $playedUserSongIdsNormal[(int) $s['song']] = true;
                    }
                }
            }
        }

        $heard = $this->heardStats($externalUser, 'user_setlist_id', $setlists);
        $playedUserSongIds = $playedUserSongIdsNormal + $playedUserSongIdsFes;
        $fesOnlyUserSongIds = array_diff_key($playedUserSongIdsFes, $playedUserSongIdsNormal);

        // 登録したシングル・アルバムで絞り込めるようにする（公式のスタンプ帳と同じ）
        $stampFilters = $this->stampDiscographyFilters((int) $artistId, true);

        $userSongs = UserSong::where('user_artist_id', $artistId)->orderBy('sort_order')->get();
        $performed = $this->performedStats((int) $artistId, true);
        $stamps = $userSongs->map(function (UserSong $song) use ($playedUserSongIds, $everPerformedUserSongIds, $fesOnlyUserSongIds, $firstDates, $stampFilters, $heard, $performed) {
            return \App\Support\StampHeardOrder::attributes($heard[$song->id] ?? null) + [
                'song_id' => $song->id,
                'performed_last' => $performed[$song->id]['performed_last'] ?? null,
                'performed_count' => $performed[$song->id]['performed_count'] ?? 0,
                'performed_last_title' => $performed[$song->id]['performed_last_title'] ?? '',
                'performed_most_title' => $performed[$song->id]['performed_most_title'] ?? '',
                'song_url' => $this->isOwner() ? route('mypage.attendances.index', ['song_id' => 'user-' . $song->id]) : route('mypage.user_songs.show', ['id' => $song->id, 'tab' => 'mine', 'user' => $this->statsUser->id]),
                'title' => $song->title,
                'done' => isset($playedUserSongIds[$song->id]),
                'never_performed' => $everPerformedUserSongIds !== null && !isset($everPerformedUserSongIds[$song->id]),
                'fes_only' => isset($fesOnlyUserSongIds[$song->id]),
                'stamp_layers' => \App\Support\StampLayers::order($firstDates[$song->id] ?? [], isset($fesOnlyUserSongIds[$song->id]), false),
                'filter_keys' => $this->stampFilterKeys($song->id, $stampFilters),
                // Singles で絞り込んだときは曲名のまま（シングルの表記にしない）
                'track_titles' => \Illuminate\Support\Arr::except($this->stampTrackTitles($song->id, $stampFilters), 'single'),
                'versions' => $this->stampVersions($song->id, $stampFilters, $performed[$song->id]['performed_titles'] ?? []),
                'track_orders' => $this->stampTrackOrders($song->id, $stampFilters),
            ];
        });

        return $this->renderStampsView($artist, $stamps, $externalUser, $stampFilters, 'user-' . $artist->id);
    }

    // 聴いた記録（スタンプの並べ替え：First heard・Most heard・Last heard）。参加記録ごとに、参加したセットリストの曲を見る。
    // [曲の id => StampHeardOrder::add の記録]（回数は参加した公演の数）
    // セトリごとの、初めて参加した日（[setlist id => 日付]）。スタンプを聴いた順に重ねるのに使う
    private function firstAttendedDates($externalUser, string $setlistColumn, $setlists): array
    {
        $dates = [];
        foreach ($externalUser->attendances()->whereIn($setlistColumn, $setlists->pluck('id'))->get([$setlistColumn, 'attended_date']) as $attendance) {
            \App\Support\StampLayers::keepFirst($dates, (int) $attendance->$setlistColumn, 'date', $attendance->attended_date);
        }

        return array_map(fn ($d) => $d['date'], $dates);
    }

    // $separate = true（公式のアーティスト）のときは、別に数える表記（SeparateTitles）を仮の曲として数える
    private function heardStats($externalUser, string $setlistColumn, $setlists, bool $separate = false): array
    {
        $setlists = $setlists->keyBy('id');
        $stats = [];
        $attendances = $externalUser->attendances()->whereIn($setlistColumn, $setlists->keys())->get(['id', $setlistColumn, 'attended_date']);
        foreach ($attendances as $attendance) {
            $setlist = $setlists[$attendance->$setlistColumn] ?? null;
            foreach (array_merge($setlist?->setlist ?? [], $setlist?->encore ?? []) as $position => $s) {
                if (isset($s['song']) && is_numeric($s['song'])) {
                    $songId = $separate ? \App\Support\SeparateTitles::idFor((int) $s['song'], $s['alternative_title'] ?? null) : (int) $s['song'];
                    \App\Support\StampHeardOrder::add($stats, $songId, $attendance->attended_date, $attendance->id, $position, $s['alternative_title'] ?? null);
                }
            }
        }

        return $stats;
    }

    // スタンプの枠の色とタイトルを保存する（本人だけ。全部のスタンプ帳で共通）
    public function saveStampColors(Request $request, $artistId)
    {
        $data = $request->validate(\App\Support\StampDeco::colorRules());
        \App\Support\StampDeco::saveColors(Auth::guard('external')->id(), $data['colors'] ?? []);

        return back();
    }

    // スタンプ（曲）の枠の色を選ぶ（本人だけ）。color_id が空なら色なしにする
    public function saveStampMark(Request $request, $artistId)
    {
        $data = $request->validate(\App\Support\StampDeco::markRules());
        abort_unless(\App\Support\StampDeco::saveMark(Auth::guard('external')->id(), $artistId, (int) $data['song_id'], \Illuminate\Support\Arr::only($data, ['color_id', 'title_key', 'title_keys'])), 404);

        return response()->json(['ok' => true]);
    }

    private function renderStampsView($artist, $stamps, $externalUser, ?array $stampFilters = null, string $artistRef = '')
    {
        // スタンプ帳の飾り：枠の色とタイトル（全部のスタンプ帳で共通）と、このスタンプ帳でスタンプ（曲）ごとに選んだ色
        $stampColors = \App\Support\StampDeco::colors($externalUser->id);
        $stamps = \App\Support\StampDeco::withColors($stamps, $externalUser->id, $artistRef);

        $totalCount = $stamps->count();
        $doneCount = $stamps->where('done', true)->count();
        $percentage = $totalCount > 0 ? round(($doneCount / $totalCount) * 100, 1) : 0;

        $performedCount = $stamps->where('never_performed', false)->count();
        $performedPercentage = $performedCount > 0 ? round(($doneCount / $performedCount) * 100, 1) : 0;

        $isOwner = $externalUser->id === Auth::guard('external')->id();
        $canEditDeco = $isOwner;
        $decoColorsUrl = route('mypage.stats.stamps.colors', $artistRef);
        $decoMarkUrl = route('mypage.stats.stamps.mark', $artistRef);

        // タブの「アーティスト」：この人のスタンプ帳があるアーティストに切り替える（ほかの人のスタンプ帳を見ているときは ?user= を付けたまま）
        $userParam = $isOwner ? [] : ['user' => $externalUser->id];
        $stampTabArtists = $this->stampBookArtists($externalUser)
            ->map(fn ($a) => ['name' => $a['name'], 'url' => route('mypage.stats.stamps', array_merge(['artistId' => $a['ref']], $userParam)), 'current' => $a['ref'] === $artistRef])
            ->all();

        return view('mypage.stats.stamps', compact(
            'artist',
            'artistRef',
            'stampColors',
            'canEditDeco',
            'decoColorsUrl',
            'decoMarkUrl',
            'stamps',
            'totalCount',
            'doneCount',
            'percentage',
            'performedCount',
            'performedPercentage',
            'externalUser',
            'isOwner',
            'stampFilters',
            'stampTabArtists'
        ));
    }
}
