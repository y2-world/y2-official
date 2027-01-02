<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\SlSetlist;
use App\Models\DbSetlist;
use App\Models\DbConcert;
use App\Models\Artist;
use App\Models\DbSong;
use App\Models\DbSingle;
use App\Models\DbAlbum;
use App\Models\SlSong;
use App\Http\Controllers\Concerns\ComputesDbSongStamps;
use Illuminate\Support\Facades\DB;

class StatsController extends Controller
{

    use ComputesDbSongStamps;

    // MySQL/PostgreSQL両対応：日付から年・月を取り出すSQL関数式を接続ドライバに応じて返す。
    // MySQLはYEAR()/MONTH()、PostgreSQLはEXTRACT(... FROM ...)と構文が異なるため。
    private function dateExtractRaw(string $column, string $part): string
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            return "EXTRACT({$part} FROM {$column})";
        }

        $fn = strtoupper($part) === 'YEAR' ? 'YEAR' : 'MONTH';
        return "{$fn}({$column})";
    }

    // フェスのセットリスト（fes_setlist/fes_encore）は、通常の曲を直接並べた形式（interleaved）と、
    // アーティストごとに曲をまとめたブロック形式（type: 'block', songs: [...]）が混在し得る。
    // ブロック形式の要素はそれ自体に song キーを持たず、ネストされた songs 配列の中に曲がある。
    // 集計処理はすべてこのヘルパーを通し、ブロックを展開した「曲エントリのフラットな配列」を得る。
    // その公演に出演したアーティスト（単独ライブはそのアーティスト、フェスは出演したステージ・曲の歌った人）。Recap の「一番ライブに行ったアーティスト」で使う
    public function showArtistIds($setlist): array
    {
        if ($setlist->fes == 1) {
            return $this->fesPerformerIds($setlist);
        }

        return $setlist->artist_id ? [(int) $setlist->artist_id] : [];
    }

    // ステージのラベルのうち、アーティスト名の書き方が違うだけのもの（ラベル => アーティストの id）。このラベルのステージは、そのアーティストの出演に数える（2027-01-02 に決定）
    private const NAME_ONLY_LABELS = ['櫻井和寿' => 17];

    // フェスに出演したアーティスト（ステージ・曲の歌った人）。公演数に数えるときに使う。
    // ラベルのあるステージ（「櫻井和寿 × 小林武史」など、アーティスト名とは別の名前で出たステージ）は、そのアーティストの出演に数えない（聴いた曲は数える）。
    // ただしラベルがアーティスト名の書き方が違うだけのもの（NAME_ONLY_LABELS）は数える
    public function fesPerformerIds($setlist): array
    {
        $ids = [];
        foreach (array_merge($setlist->fes_setlist ?? [], $setlist->fes_encore ?? []) as $item) {
            $label = trim((string) ($item['label'] ?? ''));
            if (($item['type'] ?? 'song') === 'block' && $label !== ''
                && !in_array(self::NAME_ONLY_LABELS[$label] ?? null, \App\Support\Performers::ids($item), true)) {
                continue;
            }
            foreach (\App\Support\Performers::ids($item) as $id) {
                $ids[$id] = true;
            }
        }

        return array_keys($ids);
    }

    private function flattenFesSongs(array $fesItems): array
    {
        $flattened = [];
        foreach ($fesItems as $item) {
            if (($item['type'] ?? 'song') === 'block') {
                foreach ($item['songs'] ?? [] as $song) {
                    // 2人以上で歌ったステージは、一緒に歌った人（co_artists）も曲に付ける（App\Support\Performers）
                    $flattened[] = $song + ['artist' => $item['artist'] ?? null] + (isset($item['co_artists']) ? ['co_artists' => $item['co_artists']] : []);
                }
            } else {
                $flattened[] = $item;
            }
        }
        return $flattened;
    }

    private array $crossoverCache = [];

    // 組になっているアーティスト（ソロプロジェクトと、そのグループ）のライブか。
    // Yuki's Stats では、そのライブで聴いた自分の曲も「聴いた曲」に数える（Database の stats と同じ考え方）。参加公演数には入れない
    private function isCrossoverLive($setlist, int $artistId): bool
    {
        $this->crossoverCache[$artistId] ??= [
            'artists' => array_flip(array_diff(Artist::songArtistIds($artistId), [$artistId])),
            // まとめて計算するとき（ベルのお知らせなど）は、全曲を1回だけ読んで分けて使う（SlSong::sungBy と同じ曲）
            'songs' => \App\Support\BatchMemo::active() ? array_flip(array_keys(SlSetlistController::sungByTitles($artistId))) : SlSong::sungBy($artistId)->pluck('id')->flip()->all(),
        ];

        return $setlist->artist_id && isset($this->crossoverCache[$artistId]['artists'][(int) $setlist->artist_id]);
    }

    // そのライブの曲のうち、そのアーティストの曲（SlSong）だけ。isCrossoverLive の後に使う
    private function ownSongsIn(array $items, int $artistId): array
    {
        return array_values(array_filter($items, fn ($songData) => is_numeric($songData['song'] ?? null)
            && isset($this->crossoverCache[$artistId]['songs'][(int) $songData['song']])));
    }

    public function index(Request $request)
    {
        $tab = $request->get('tab', 'database');

        if ($tab === 'database') {
            $artistId = $request->get('artist_id');
            if (!$artistId) {
                return redirect('/database');
            }
            return $this->getDatabaseStats((int)$artistId);
        }

        // アーティストごとの集計で同じ表を何度も読まないよう、このページを作る間だけ覚えて使い回す（BatchMemo。2026-12-27）
        return \App\Support\BatchMemo::run(fn () => $this->personalIndex());
    }

    private function personalIndex()
    {
        // Personal stats (参加したライブの履歴)
        $overallStats = $this->getPersonalOverallStats();
        $songStats = $this->getPersonalSongStats();
        $songStatsUnique = $this->getPersonalSongStats(true); // 同名ツアーを1回カウント
        // 順位の下に出す、同ツアーを除く／除かないのもう一方での順位は、25曲より下の曲も入れた全曲の回数で決める
        $songRankCounts = ['normal' => $this->getPersonalSongStats(false, true), 'unique' => $this->getPersonalSongStats(true, true)];
        $artistStats = $this->getPersonalArtistStats();
        $venueStats = $this->getPersonalVenueStats();
        // Map のタブ：都道府県ランキング
        $prefectureStats = \App\Support\VenueMap::build($this->personalVenueCounts())['prefectures'];
        $yearStats = $this->getPersonalYearStats();
        // Recap のカード（年ごとの公演数と写真。新しい年から）
        $recapYears = \App\Support\YearRecap::cardYears(SlSetlist::where('date', '<=', now()->toDateString())->get(['id', 'date'])
            ->map(fn ($s) => ['date' => substr((string) $s->date, 0, 10), 'cover' => \App\Support\YukiSetlistRows::coverFor($s->id)])->all());
        $monthStats = $this->getPersonalMonthStats();

        // Stamp BookはDbSong（database側の楽曲マスタ）を台紙にするため、
        // 楽曲が1件も登録されていないアーティストは表示対象から除く
        $artistIdsWithDbSongs = DbSong::select('artist_id')->distinct()->pluck('artist_id')->flip();

        // Live Stamp Bookの下に表示する、アーティストごとのUnique Songs（演奏済み曲数）統計
        $dbSongTotalsByArtist = DbSong::select('artist_id', DB::raw('count(*) as total'))
            ->groupBy('artist_id')
            ->pluck('total', 'artist_id');
        // 別曲として扱う表記（SeparateTitles）も、スタンプ帳と同じく1曲として数える
        foreach (\App\Support\SeparateTitles::countByArtist() as $separatedArtistId => $separatedCount) {
            $dbSongTotalsByArtist[$separatedArtistId] = ($dbSongTotalsByArtist[$separatedArtistId] ?? 0) + $separatedCount;
        }
        $playedDbSongIdsByArtist = $this->playedDbSongIdsByArtist();
        $stampBookSongStats = collect($artistIdsWithDbSongs->keys())
            ->map(function ($artistId) use ($dbSongTotalsByArtist, $playedDbSongIdsByArtist) {
                $artist = $this->artistById($artistId);
                if (!$artist) {
                    return null;
                }
                $doneCount = count($playedDbSongIdsByArtist[$artistId] ?? []);
                $totalCount = $dbSongTotalsByArtist[$artistId] ?? 0;
                $performedTotal = $this->performedDbSongTotal((int) $artistId, $totalCount);
                return [
                    'id' => $artist->id,
                    'name' => $artist->name,
                    'done_count' => $doneCount,
                    'total_count' => $totalCount,
                    'percentage' => $totalCount > 0 ? round($doneCount / $totalCount * 100, 1) : 0,
                    'performed_total' => $performedTotal,
                    'performed_percentage' => $performedTotal > 0 ? round($doneCount / $performedTotal * 100, 1) : 0,
                ];
            })
            ->filter()
            // 公式の Database に曲が無くても、マイページで作られた同じ名前のアーティストと結び付いていれば、その曲で数えて入れる
            ->concat($this->linkedStampBookSongStats())
            ->sortByDesc('percentage')
            ->values();
        // 「演奏曲のみ」にしたときの表：全曲をライブで演奏されたことがある曲だけにして数え、割合の順に並べ直す
        $stampBookSongStatsPerformed = $stampBookSongStats
            ->map(fn ($stat) => array_merge($stat, ['total_count' => $stat['performed_total'], 'percentage' => $stat['performed_percentage']]))
            ->sortByDesc('percentage')
            ->values();
        foreach ($stampBookSongStats as $stat) {
            $artistIdsWithDbSongs[$stat['id']] ??= true;
        }

        // トピックス（最近初めて聴いた曲・久しぶりに聴いた曲・自分が聴いた「久しぶり」・初めて聴いた曲の年表）を全アーティスト分まとめる。
        // 参加記録の曲（SlSong）を紐付いたDatabaseの曲（DbSong）に置き換え、その曲のアーティストごとに分ける
        $heardByArtist = $this->yukiHeardByArtist();
        extract(\App\Support\ArtistTopics::combined($heardByArtist));

        $tab = 'personal';

        return view('stats.index', compact(
            'topicHeardRevivals',
            'topicFirstHeard',
            'topicWelcomeBack',
            'topicRecentFirst',
            'topicRecentFirstAll',
            'overallStats',
            'songStats',
            'songStatsUnique',
            'songRankCounts',
            'artistStats',
            'venueStats',
            'prefectureStats',
            'yearStats',
            'recapYears',
            'monthStats',
            'artistIdsWithDbSongs',
            'stampBookSongStats',
            'stampBookSongStatsPerformed',
            'tab'
        ));
    }

    // =====================================
    // Personal統計（参加したライブ履歴）
    // =====================================

    private function getPersonalOverallStats()
    {
        $today = now()->toDateString();

        $totalShows = SlSetlist::where('date', '<=', $today)->count();

        // ユニークなアーティスト数（単独ライブ + フェス出演アーティスト）
        $allArtistIds = [];
        $allSetlists = SlSetlist::where('date', '<=', $today)->get();
        foreach ($allSetlists as $setlist) {
            if ($setlist->artist_id) {
                $allArtistIds[$setlist->artist_id] = true;
            }
            if ($setlist->fes == 1) {
                foreach (array_merge($setlist->fes_setlist ?? [], $setlist->fes_encore ?? []) as $songData) {
                    foreach (\App\Support\Performers::ids($songData) as $performerId) {
                        $allArtistIds[$performerId] = true;
                    }
                }
            }
        }
        $uniqueArtists = count($allArtistIds);

        // 聴いた曲数（setlistsから全曲のユニークID）
        $allSongIds = [];
        foreach ($allSetlists as $setlist) {
            $songs = array_merge(
                $setlist->setlist ?? [],
                $setlist->encore ?? [],
                $this->flattenFesSongs($setlist->fes_setlist ?? []),
                $this->flattenFesSongs($setlist->fes_encore ?? [])
            );
            foreach ($songs as $songData) {
                if (isset($songData['song']) && is_numeric($songData['song'])) {
                    $allSongIds[(int)$songData['song']] = true;
                }
            }
        }
        $uniqueSongs = count($allSongIds);

        // 訪れた会場数
        // 別名でまとめた会場（同じ会場の別の書き方は1つ）
        $uniqueVenues = SlSetlist::where('date', '<=', $today)
            ->whereNotNull('venue')
            ->where('venue', '!=', '')
            ->distinct()->pluck('venue')
            ->map(fn ($v) => \App\Models\VenueAlias::resolve(trim($v)))->unique()->count();

        return [
            'total_shows' => $totalShows,
            'total_artists' => $uniqueArtists,
            'total_songs' => $uniqueSongs,
            'total_venues' => $uniqueVenues,
        ];
    }

    // $countsOnly: 全曲の [['song_id' => .., 'count' => ..], ...]（多い順）。表に出す25曲より下の曲の順位を出すのに使う
    private function getPersonalSongStats($uniqueTourOnly = false, bool $countsOnly = false)
    {
        // 最も聴いた曲トップ10（IDのみ使用）
        $today = now()->toDateString();
        $setlists = SlSetlist::where('date', '<=', $today)->get();
        $songPlayCounts = [];

        if ($uniqueTourOnly) {
            // 同名ツアーを1回だけカウント
            $songTourCounts = []; // [songId => [tourName1, tourName2, ...]]

            foreach ($setlists as $setlist) {
                $allSongs = array_merge(
                    $setlist->setlist ?? [],
                    $setlist->encore ?? [],
                    $this->flattenFesSongs($setlist->fes_setlist ?? []),
                    $this->flattenFesSongs($setlist->fes_encore ?? [])
                );

                $tourName = $setlist->title ?? 'Unknown';

                // このセットリスト内で既に登場した曲を記録
                $songsInThisSetlist = [];
                foreach ($allSongs as $songData) {
                    if (isset($songData['song']) && is_numeric($songData['song'])) {
                        $songId = (int)$songData['song'];

                        // このセットリスト内で初めて登場する場合のみ処理
                        if (!in_array($songId, $songsInThisSetlist)) {
                            $songsInThisSetlist[] = $songId;

                            if (!isset($songTourCounts[$songId])) {
                                $songTourCounts[$songId] = [];
                            }

                            // 同じツアー名で複数回出ても1カウント
                            if (!in_array($tourName, $songTourCounts[$songId])) {
                                $songTourCounts[$songId][] = $tourName;
                            }
                        }
                    }
                }
            }

            // ツアー数をカウント
            foreach ($songTourCounts as $songId => $tours) {
                $songPlayCounts[$songId] = count($tours);
            }
        } else {
            // 通常のカウント（1ライブ内で同じ曲が複数回演奏されても1回カウント）
            foreach ($setlists as $setlist) {
                $allSongs = array_merge(
                    $setlist->setlist ?? [],
                    $setlist->encore ?? [],
                    $this->flattenFesSongs($setlist->fes_setlist ?? []),
                    $this->flattenFesSongs($setlist->fes_encore ?? [])
                );

                // このセットリスト内で既に登場した曲を記録
                $songsInThisSetlist = [];
                foreach ($allSongs as $songData) {
                    if (isset($songData['song']) && is_numeric($songData['song'])) {
                        $songId = (int)$songData['song'];

                        // このセットリスト内で初めて登場する場合のみカウント
                        if (!in_array($songId, $songsInThisSetlist)) {
                            $songsInThisSetlist[] = $songId;

                            if (!isset($songPlayCounts[$songId])) {
                                $songPlayCounts[$songId] = 0;
                            }
                            $songPlayCounts[$songId]++;
                        }
                    }
                }
            }
        }

        // 回数の多い順。同じ回数なら、初めて聴いた日が古い順
        $firstHeard = [];
        foreach ($setlists as $setlist) {
            $date = substr((string) $setlist->date, 0, 10);
            foreach (array_merge($setlist->setlist ?? [], $setlist->encore ?? [], $this->flattenFesSongs($setlist->fes_setlist ?? []), $this->flattenFesSongs($setlist->fes_encore ?? [])) as $songData) {
                if (isset($songData['song']) && is_numeric($songData['song'])) {
                    $songId = (int) $songData['song'];
                    if (!isset($firstHeard[$songId]) || $date < $firstHeard[$songId]) {
                        $firstHeard[$songId] = $date;
                    }
                }
            }
        }
        uksort($songPlayCounts, fn ($a, $b) => [$songPlayCounts[$b], $firstHeard[$a] ?? ''] <=> [$songPlayCounts[$a], $firstHeard[$b] ?? '']);
        if ($countsOnly) {
            return array_map(fn ($songId) => ['song_id' => $songId, 'count' => $songPlayCounts[$songId]], array_keys($songPlayCounts));
        }
        // 25曲まで（最初の10曲だけ見せて、残りは Show More で開く）
        $topSongIds = array_slice(array_keys($songPlayCounts), 0, 25, true);

        $topSongs = [];
        $topSlSongs = SlSong::whereIn('id', $topSongIds)->get()->keyBy('id');
        foreach ($topSongIds as $songId) {
            $setlistSong = $topSlSongs->get($songId);
            if ($setlistSong) {
                $artist = $this->artistById($setlistSong->artist_id);
                $setlistSong->setRelation('artist', $artist);
                $topSongs[] = [
                    'song_id' => $songId,
                    'title' => $setlistSong->title,
                    'artist_id' => $setlistSong->artist_id,
                    // 2人以上で歌った曲は「鈴木亜美・後藤真希」のように歌った人を並べる
                    'artist_name' => $artist ? ($setlistSong->performer_name ?? $artist->name) : '不明',
                    'count' => $songPlayCounts[$songId],
                ];
            }
        }

        return $topSongs;
    }

    // アーティストをまとめて1回で読んでおく（1件ずつ find するとページあたり数百回の問い合わせになるため）
    private ?\Illuminate\Support\Collection $artistsById = null;

    private function artistById($artistId): ?Artist
    {
        $this->artistsById ??= Artist::all()->keyBy('id');

        return $this->artistsById->get((int) $artistId);
    }

    // 同じページの中で何度も呼ばれるので、1回だけ作る
    private $personalArtistStatsCache = null;

    private function getPersonalArtistStats()
    {
        return $this->personalArtistStatsCache ??= $this->buildPersonalArtistStats();
    }

    private function buildPersonalArtistStats()
    {
        // アーティスト別の参加公演数（単独ライブ + フェス出演）
        $today = now()->toDateString();
        $setlists = SlSetlist::where('date', '<=', $today)->get();
        $artistShowCounts = [];
        // アーティストごとに初めてライブに行った日（ドロップダウンの並びに使う）
        $firstDates = [];
        $markFirst = function ($artistId, $date) use (&$firstDates) {
            $date = substr((string) $date, 0, 10);
            if (!isset($firstDates[$artistId]) || $date < $firstDates[$artistId]) {
                $firstDates[$artistId] = $date;
            }
        };

        foreach ($setlists as $setlist) {
            // 単独ライブ
            if ($setlist->artist_id) {
                $artistId = $setlist->artist_id;
                if (!isset($artistShowCounts[$artistId])) {
                    $artistShowCounts[$artistId] = 0;
                }
                $artistShowCounts[$artistId]++;
                $markFirst($artistId, $setlist->date);
            }

            // フェスの場合、出演アーティストごとにカウント
            if ($setlist->fes == 1) {
                // ラベルのあるステージは数えない（fesPerformerIds）
                foreach ($this->fesPerformerIds($setlist) as $fesArtistId) {
                    if (!isset($artistShowCounts[$fesArtistId])) {
                        $artistShowCounts[$fesArtistId] = 0;
                    }
                    $artistShowCounts[$fesArtistId]++;
                    $markFirst($fesArtistId, $setlist->date);
                }
            }
        }

        arsort($artistShowCounts);

        $artistStats = [];
        foreach ($artistShowCounts as $artistId => $count) {
            $artist = $this->artistById($artistId);
            // 公開しているアーティストだけ（ランキング・タブの切り替えの両方）
            // マイページで作られた同じ名前のアーティストと結び付いていれば、非公開でも出す（そのデータで stats・スタンプ帳を見せる）
            if ($artist && ((int) $artist->visible === 1 || \App\Support\ArtistLink::userArtistFor($artist))) {
                $artistStats[] = [
                    'id' => $artist->id,
                    'name' => $artist->name,
                    'show_count' => $count,
                    'first_date' => $firstDates[$artistId] ?? null,
                ];
            }
        }

        return collect($artistStats);
    }

    // 参加したライブの会場ごとの回数（[会場 => 回数]。会場の前後の空白は除く）
    public function personalVenueCounts(): \Illuminate\Support\Collection
    {
        // 改称する前の名前・書き方の違いは同じ会場（VenueAlias）。会場名は最後に行ったときの名前
        return \App\Models\VenueAlias::countByVenue(SlSetlist::where('date', '<=', now()->toDateString())
            ->whereNotNull('venue')->where('venue', '!=', '')
            ->get(['venue', 'date'])->map(fn ($s) => [$s->venue, $s->date]))
            ->mapWithKeys(fn ($v) => [$v->venue => $v->count]);
    }

    // Map：行った会場の都道府県を、行った回数で染めた日本地図。都道府県を押すと会場の一覧が出る
    public function map()
    {
        return view('stats.map', [
            'map' => \App\Support\VenueMap::build($this->personalVenueCounts()),
            'shapes' => \App\Support\VenueMap::shapes(),
            'title' => "Yuki's Map",
            'venueUrl' => fn ($venue) => url('/venue') . '?keyword=' . urlencode($venue),
            // ライブ以外で行った場所（Yuki のもの。Yuki でログインしているときだけパネルのチェックで付け外しできる）
            'visitedPlaces' => \App\Models\VisitedPlace::placesOf(\App\Models\ExternalUser::where('is_yuki', true)->value('id')),
            'canEditVisited' => (bool) \Illuminate\Support\Facades\Auth::guard('external')->user()?->is_yuki,
        ]);
    }

    private function getPersonalVenueStats()
    {
        // 最も訪れた会場トップ10
        // 改称する前の名前・書き方の違いは同じ会場（VenueAlias）。会場名は最後に行ったときの名前
        $today = now()->toDateString();

        return \App\Models\VenueAlias::countByVenue(SlSetlist::where('date', '<=', $today)
            ->whereNotNull('venue')->where('venue', '!=', '')
            ->get(['venue', 'date'])->map(fn ($s) => [$s->venue, $s->date]))
            ->take(10);
    }

    private function getPersonalYearStats()
    {
        // 年別の参加公演数（多い順）
        $today = now()->toDateString();
        $yearStats = SlSetlist::where('date', '<=', $today)
            ->select('year', DB::raw('count(*) as count'))
            ->whereNotNull('year')
            ->groupBy('year')
            ->orderBy('count', 'desc')
            ->limit(10)
            ->get();

        return $yearStats;
    }

    private function getPersonalMonthStats()
    {
        // 月別の参加公演数分布
        $today = now()->toDateString();
        $monthCounts = SlSetlist::where('date', '<=', $today)
            ->select(DB::raw($this->dateExtractRaw('date', 'MONTH') . ' as month'), DB::raw('count(*) as count'))
            ->whereNotNull('date')
            ->groupBy('month')
            ->get()
            ->pluck('count', 'month')
            ->toArray();

        $monthStats = [];
        $monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        for ($i = 1; $i <= 12; $i++) {
            $monthStats[] = (object)[
                'month' => $monthNames[$i - 1],
                'count' => $monthCounts[$i] ?? 0,
            ];
        }

        return collect($monthStats);
    }

    // Yuki のプロフィール（mypage/users/{Yuki}）に出す数字。Yuki's Stats と同じ数え方で、Yuki's Setlists の記録から
    public function yukiProfile(\App\Models\ExternalUser $yuki): array
    {
        // 同じ日に Yuki の投稿（参加記録）があればその投稿ページへ、無ければ Yuki's Setlists のセットリストへ（YukiSetlistRows と同じ、同じ日に何件かあれば最初のもの）
        $posted = $yuki->attendances()->whereNotNull('attended_date')->orderBy('id')->get()
            ->groupBy(fn ($attendance) => $attendance->attended_date->format('Y-m-d'));

        $recentShows = SlSetlist::where('date', '<=', now()->toDateString())
            ->with('artist')
            ->chronological('desc')
            ->get()
            ->map(function ($setlist) use ($posted, $yuki) {
                $sameDay = $posted->get($setlist->date?->format('Y-m-d'), collect());
                $attendance = $sameDay->first();
                return [
                    'date' => $setlist->date?->format('Y.m.d') ?? '-',
                    // フェスはアーティストを出さない（初期のプロフィールと同じ）
                    'artist_name' => (int) $setlist->fes === 0 && $setlist->artist ? $setlist->artist->name : null,
                    'title' => $setlist->title ?? '-',
                    'url' => $attendance
                        ? route('mypage.attendances.show', ['attendance' => $attendance, 'from' => 'profile-' . $yuki->id])
                        : route('setlists.show', $setlist->id),
                    'venue' => $setlist->venue,
                    // その公演のカバー写真（カードの背景。Yuki's Setlists の一覧と同じ：公演に付けた写真、無ければその公演の投稿の写真）
                    'cover_image_url' => \App\Support\YukiSetlistRows::coverFor($setlist->id),
                ];
            });

        return [
            'overallStats' => $this->getPersonalOverallStats(),
            'recentShows' => $recentShows,
        ];
    }

    // =====================================
    // Database統計（ツアー情報）
    // =====================================

    private function getDatabaseStats(int $artistId)
    {
        $artist = Artist::findOrFail($artistId);
        // 「公演数統計に切替」（?count=shows）：パネルと曲のランキングを、ツアー・ライブの数ではなく公演の数で出す。
        // 画面のチェックでページを読み込み直さずに切り替えるので、両方の数え方を用意する（$countModes）
        $byShows = request('count') === 'shows';
        // 福山雅治のみ：DOUBLE ENCORE（弾き語り）を除いた版も用意して、画面上のチェックでその場で切り替える
        $isHikigatariArtist = $artistId === \App\Support\EncoreBlocks::HIKIGATARI_ARTIST_ID;
        $topics = new \App\Support\ArtistTopics($artistId);
        // 本編ラスト曲（トピックス）の公演の数（イベントは closingSongs の中で除く）
        $ownShows = \App\Support\PatternShows::of(DbSetlist::whereIn('tour_id', $this->databaseConcertIds([$artistId]))->get());
        $countModes = [];
        foreach (['tours' => false, 'shows' => true] as $mode => $modeByShows) {
            $countModes[$mode] = [
                'overall' => $this->getDatabaseOverallStats($artistId, $modeByShows),
                'songs' => $this->getDatabaseSongStats($artistId, false, $modeByShows),
                'songsNoDoubleEncore' => $isHikigatariArtist ? $this->getDatabaseSongStats($artistId, true, $modeByShows) : [],
                'encore' => $this->getDatabaseEncoreSongStats($artistId, false, $modeByShows, null),
                'encoreNoDoubleEncore' => $isHikigatariArtist ? $this->getDatabaseEncoreSongStats($artistId, true, $modeByShows, null) : [],
                'doubleEncore' => $isHikigatariArtist ? $this->getDatabaseDoubleEncoreSongStats($artistId, $modeByShows) : [],
                'opening' => $this->getDatabaseOpeningSongStats($artistId, $modeByShows, null),
                'closing' => $topics->closingSongs($modeByShows ? $ownShows : null),
            ];
        }
        // 順位の横に、もう一方の数え方での順位（other_rank）を出す。全曲で順位を付けてから、表に出す曲数に切る
        $limits = ['songs' => null, 'songsNoDoubleEncore' => null, 'encore' => 10, 'encoreNoDoubleEncore' => 10, 'doubleEncore' => 25, 'opening' => 10, 'closing' => 10];
        foreach ($limits as $list => $limit) {
            $ranks = ['tours' => $this->statsRanks($countModes['tours'][$list]), 'shows' => $this->statsRanks($countModes['shows'][$list])];
            foreach (['tours' => 'shows', 'shows' => 'tours'] as $mode => $other) {
                $countModes[$mode][$list] = array_map(fn ($song) => $song + [
                    'rank' => $ranks[$mode][$song['song_id']] ?? null,
                    'other_rank' => $ranks[$other][$song['song_id']] ?? null,
                ], $limit === null ? $countModes[$mode][$list] : array_slice($countModes[$mode][$list], 0, $limit));
            }
        }
        $current = $countModes[$byShows ? 'shows' : 'tours'];
        $overallStats = $current['overall'];
        $songStats = $current['songs'];
        $encoreSongStats = $current['encore'];
        $songStatsNoDoubleEncore = $current['songsNoDoubleEncore'];
        // トピックス（久しぶりに演奏された曲など）。$topics は上で作ったもの
        // Long-Awaited Returns も50曲まで（最初の10曲だけ見せて、残りは折りたたむ）
        $topicRevivals = $topics->revivals(50);
        // 福山雅治の「DOUBLE ENCOREを除く」（DOUBLE ENCORE で演奏した回を数えない一覧）
        $topicRevivalsNoDouble = $isHikigatariArtist ? $topics->revivals(50, true) : null;
        // Long Time No Play は50曲まで（最初の10曲だけ見せて、残りは折りたたむ）
        $topicDormant = $topics->dormant(1, false, 50);
        $topicDormantSingles = $topics->dormant(1, true, 50);
        $topicLateDebuts = $topics->lateDebuts();
        // Performed Only Once は全曲（最初は10曲だけ見せて、残りは折りたたむ）
        $topicOnlyOnce = $topics->performedOnlyOnce();
        $topicOnlyOnceTours = $topics->performedOnlyOnce(true);
        $topicClosingSongs = $current['closing'];
        $encoreSongStatsNoDoubleEncore = $current['encoreNoDoubleEncore'];
        $doubleEncoreSongStats = $current['doubleEncore'];
        $openingSongStats = $current['opening'];
        $longestSetlists = $this->getDatabaseLongestSetlists($artistId);
        $yearStats = $this->getDatabaseYearStats($artistId);
        $venueStats = $this->getDatabaseVenueStats($artistId);
        $tourShowStats = $this->getDatabaseTourShowStats($artistId);

        // タブの「Artists」：セットリストが登録されているアーティストのDatabaseのstatsに切り替える（今のアーティストを選んだ状態）
        $tourArtistIds = DbConcert::whereIn('id', DbSetlist::distinct()->pluck('tour_id'))->distinct()->pluck('artist_id');
        $tabArtists = \App\Support\JapaneseNameSorter::sortBy(Artist::whereIn('id', $tourArtistIds)->where('visible', 1)->get(), 'name')
            ->map(fn ($a) => ['name' => $a->name, 'url' => route('stats.index', ['tab' => 'database', 'artist_id' => $a->id]), 'current' => (int) $a->id === $artistId])
            ->values()->all();

        // Yuki が参加したライブの stats（Setlists）があるか（単独ライブかフェスで参加していれば）
        $hasPersonalStats = $this->getPersonalArtistStats()->contains(fn ($a) => (int) data_get($a, 'id') === $artistId);

        // 参加記録の stats へのリンク（未ログインなら出さない）。Yuki 本人なら Yuki の stats（Yuki's Stats）、
        // それ以外のログイン中のユーザーなら、そのアーティストの参加記録があるときだけ自分の stats（My Statistics）
        $externalUser = \Illuminate\Support\Facades\Auth::guard('external')->user();
        $personalStatsLink = null;
        if (!$externalUser) {
            $personalStatsLink = null;
        } elseif (!$externalUser->is_yuki) {
            $attended = $externalUser->attendances()->whereHas('dbSetlist.tour', fn ($q) => $q->ofSongArtist($artistId))->exists();
            if ($attended) {
                $personalStatsLink = ['url' => route('mypage.stats.artist', 'official-' . $artistId), 'label' => 'My Statistics'];
            }
        } elseif ($hasPersonalStats) {
            $personalStatsLink = ['url' => route('stats.artist', $artistId), 'label' => "Yuki's Stats"];
        }

        return view('stats.database', compact(
            'personalStatsLink',
            'tabArtists',
            'artist',
            'overallStats',
            'songStats',
            'encoreSongStats',
            'doubleEncoreSongStats',
            'isHikigatariArtist',
            'songStatsNoDoubleEncore',
            'byShows',
            'countModes',
            'encoreSongStatsNoDoubleEncore',
            'topicRevivals',
            'topicRevivalsNoDouble',
            'topicDormant',
            'topicDormantSingles',
            'topicLateDebuts', 'topicOnlyOnce', 'topicOnlyOnceTours',
            'topicClosingSongs',
            'openingSongStats',
            'longestSetlists',
            'yearStats',
            'venueStats',
            'tourShowStats'
        ));
    }

    // 曲を数えるか：そのアーティストの曲。ソロプロジェクトは、自分のライブで演奏した帰属しているバンドの曲も数える（桜井和寿のライブの Mr.Children の曲など）
    private function statsSongCounter(int $artistId, $tourIds): callable
    {
        $songArtistIds = $this->songArtistIdsCache ??= DbSong::pluck('artist_id', 'id');
        $bandId = Artist::whereKey($artistId)->value('band_artist_id');
        $ownTourIds = $bandId ? DbConcert::whereIn('id', $tourIds)->where('artist_id', $artistId)->pluck('id')->flip() : collect();

        return function ($song, $tourId) use ($songArtistIds, $artistId, $bandId, $ownTourIds) {
            if (!is_numeric($song)) {
                return false;
            }
            $songArtistId = $songArtistIds[(int) $song] ?? null;

            return $songArtistId === $artistId || ($bandId && $songArtistId === (int) $bandId && isset($ownTourIds[(int) $tourId]));
        };
    }

    // $byShows: ツアー・ライブの数の代わりに公演の数（Total Shows）、平均曲数も公演ごとに数える
    private function getDatabaseOverallStats(int $artistId, bool $byShows = false)
    {
        $tourIds = $this->databaseConcertIds([$artistId]);
        $totalTours = $tourIds->count();
        $totalSetlistPatterns = DbSetlist::whereIn('tour_id', $tourIds)->count();
        $totalSongs = DbSong::where('artist_id', $artistId)->count() + (\App\Support\SeparateTitles::countByArtist()[$artistId] ?? 0);

        // 回数はこのアーティストのライブだけ（組のアーティストのライブは曲の履歴・トピックスだけに入れる）
        $isCounted = $this->statsSongCounter($artistId, $tourIds);
        $uniqueSongIds = [];
        $tourSetlists = DbSetlist::whereIn('tour_id', $tourIds)->get();
        foreach ($tourSetlists as $setlist) {
            foreach (array_merge($setlist->setlist ?? [], $setlist->encore ?? []) as $s) {
                if (isset($s['song']) && $isCounted($s['song'], $setlist->tour_id)) {
                    $uniqueSongIds[\App\Support\SeparateTitles::idFor((int) $s['song'], $s['alternative_title'] ?? null)] = true;
                }
            }
        }
        $uniqueSongsInTours = count($uniqueSongIds);

        // 平均曲数は、そのアーティストのツアーと単発ライブ（type 0・1）のセットリストだけで数える
        // （イベント、組になっているソロプロジェクト・バンドのツアーは入れない）
        $averageTourIds = DbConcert::whereIn('id', $tourIds)->whereIn('type', [0, 1])->pluck('id');
        $ownSetlists = $tourSetlists->whereIn('tour_id', $averageTourIds->all());
        // 公演数のときは、パターンの曲数をそのパターンの公演の数だけ数える
        $patternShows = $byShows ? \App\Support\PatternShows::of($ownSetlists) : [];
        $totalSongCount = 0;
        $setlistCount = 0;
        foreach ($ownSetlists as $setlist) {
            $weight = $byShows ? count($patternShows[$setlist->id] ?? []) : 1;
            // メドレーは1曲、日替わりの候補は1か所につき1曲として数える
            $totalSongCount += (countActualSongs($setlist->setlist ?? []) + countActualSongs($setlist->encore ?? [])) * $weight;
            $setlistCount += $weight;
        }
        $avgSetlistLength = $setlistCount > 0 ? round($totalSongCount / $setlistCount, 1) : 0;

        if ($byShows) {
            $totalTours = array_sum($this->databaseTourShowCounts($tourIds, $patternShows));
        }

        return [
            'total_tours' => $totalTours,
            'total_setlist_patterns' => $totalSetlistPatterns,
            'total_songs' => $totalSongs,
            'unique_songs_in_tours' => $uniqueSongsInTours,
            'avg_setlist_length' => $avgSetlistLength,
        ];
    }

    // ツアーごとの公演の数（[ツアーの id => 公演数]）。スケジュールの公演（中止・延期は入れない）と、パターンの公演（PatternShows）を合わせたもの。
    // どちらも無いライブは1公演
    private function databaseTourShowCounts($tourIds, ?array $patternShows = null): array
    {
        $patternShows ??= \App\Support\PatternShows::of(DbSetlist::whereIn('tour_id', $tourIds)->get());
        $showKeys = [];
        foreach (DbConcert::whereIn('id', $tourIds)->get() as $tour) {
            $showKeys[$tour->id] = [];
            foreach ($tour->parseScheduleEntries() as $entry) {
                $showKeys[$tour->id][\App\Support\PatternTitle::key($entry)] = true;
            }
        }
        foreach ($patternShows as $keys) {
            foreach ($keys as $key) {
                [$tourId, $show] = explode('|', $key, 2);
                if (isset($showKeys[$tourId])) {
                    $showKeys[$tourId][$show] = true;
                }
            }
        }

        return array_map(fn ($keys) => max(1, count($keys)), $showKeys);
    }

    // Most Shows Tours：公演の多いツアー・ライブ。多い順に25件、同じ数なら新しい順
    private function getDatabaseTourShowStats(int $artistId)
    {
        $tourIds = $this->databaseConcertIds([$artistId]);
        $counts = $this->databaseTourShowCounts($tourIds);
        $tours = DbConcert::whereIn('id', array_keys($counts))->get(['id', 'title', 'date1'])->keyBy('id');

        return collect($counts)
            ->map(fn ($count, $tourId) => (object) ['id' => $tourId, 'title' => $tours[$tourId]->title ?? '', 'date1' => (string) ($tours[$tourId]->date1 ?? ''), 'count' => $count])
            ->sort(fn ($a, $b) => [$b->count, $b->date1] <=> [$a->count, $a->date1])
            ->take(25)
            ->values();
    }

    // DOUBLE ENCOREを除くときは、アンコールのうちENCORE 1だけを数える
    private function statsEncore($setlist, bool $excludeDoubleEncore): array
    {
        $encore = array_values((array) ($setlist->encore ?? []));

        return $excludeDoubleEncore ? \App\Support\EncoreBlocks::withoutDoubleEncore($encore) : $encore;
    }

    // 曲の順位（[曲の id => 順位]）。同じ回数は同じ順位（1, 1, 3…）。一度も演奏されていない曲（0回）は順位なし
    private function statsRanks(array $stats): array
    {
        $ranks = [];
        $prev = null;
        $rank = 0;
        foreach (array_values($stats) as $i => $song) {
            if ($song['count'] <= 0) {
                continue;
            }
            if ($song['count'] !== $prev) {
                $rank = $i + 1;
                $prev = $song['count'];
            }
            $ranks[$song['song_id']] = $rank;
        }

        return $ranks;
    }

    // 曲を数える単位：ツアー、または公演（「ツアーid|公演日」。パターンごとの公演は PatternShows）
    private function statsCountUnits($setlist, array $patternShows, bool $byShows): array
    {
        return $byShows ? ($patternShows[$setlist->id] ?? []) : [$setlist->tour_id];
    }

    // $byShows: 演奏されたツアーの数ではなく、公演の数で数える
    private function getDatabaseSongStats(int $artistId, bool $excludeDoubleEncore = false, bool $byShows = false)
    {
        $tourIds = $this->databaseConcertIds([$artistId]);
        $isCounted = $this->statsSongCounter($artistId, $tourIds);
        $tourSetlists = DbSetlist::whereIn('tour_id', $tourIds)->get();
        $patternShows = $byShows ? \App\Support\PatternShows::of($tourSetlists) : [];
        $songTourCounts = [];

        foreach ($tourSetlists as $setlist) {
            foreach (array_merge($setlist->setlist ?? [], $this->statsEncore($setlist, $excludeDoubleEncore)) as $s) {
                if (isset($s['song']) && $isCounted($s['song'], $setlist->tour_id)) {
                    $songId = \App\Support\SeparateTitles::idFor((int) $s['song'], $s['alternative_title'] ?? null);
                    foreach ($this->statsCountUnits($setlist, $patternShows, $byShows) as $unit) {
                        $songTourCounts[$songId][$unit] = true;
                    }
                }
            }
        }

        $counts = array_map('count', $songTourCounts);
        arsort($counts);
        uksort($counts, fn($a, $b) => $counts[$b] !== $counts[$a] ? $counts[$b] - $counts[$a] : $a - $b);

        $stats = [];
        foreach ($counts as $songId => $count) {
            $title = $this->dbSongTitle((int) $songId);
            if ($title !== null) $stats[] = ['song_id' => $songId, 'title' => $title, 'count' => $count];
        }

        // ツアーで一度も演奏されていない曲をリストの最後に追加（演奏回数0）
        $unplayedSongs = DbSong::where('artist_id', $artistId)
            ->whereNotIn('id', array_keys($songTourCounts))
            ->orderBy('id')
            ->get();
        foreach ($unplayedSongs as $song) {
            $stats[] = ['song_id' => $song->id, 'title' => $song->title, 'count' => 0];
        }
        // 別曲として扱う表記で、まだ演奏されていないもの
        foreach (DbSong::where('artist_id', $artistId)->whereNotNull('separate_titles')->orderBy('id')->get() as $song) {
            foreach (\App\Support\SeparateTitles::virtualsOf((int) $song->id) as $id => $title) {
                if (!isset($songTourCounts[$id])) {
                    $stats[] = ['song_id' => $id, 'title' => $title, 'count' => 0];
                }
            }
        }

        return $stats;
    }

    private function getDatabaseYearStats(int $artistId)
    {
        return DbConcert::where('artist_id', $artistId)
            ->select(DB::raw($this->dateExtractRaw('date1', 'YEAR') . ' as year'), DB::raw('count(*) as count'))
            ->whereNotNull('date1')
            ->groupBy('year')
            ->orderBy('count', 'desc')
            ->limit(10)
            ->get();
    }

    // Top Venues：スケジュールに出てくる会場ごとの公演数（今日までの公演）。多い順に25件、同じ数なら最後の公演が新しい順。
    // 会場のページと同じく、ツアーと単発ライブだけで数える（DbConcert::venuePageEntries）
    private function getDatabaseVenueStats(int $artistId)
    {
        $today = now()->toDateString();

        return DbConcert::venuePageEntries($artistId)
            ->filter(fn ($entry) => $entry['date'] <= $today)
            ->groupBy('venue')
            ->map(fn ($rows, $venue) => (object) ['venue' => $venue, 'count' => $rows->count(), 'last' => $rows->max('date')])
            ->sort(fn ($a, $b) => [$b->count, $b->last] <=> [$a->count, $a->last])
            ->take(25)
            ->values();
    }

    // 福山雅治のDOUBLE ENCORE（弾き語り）で演奏された曲。数え方は他のランキングと同じく、演奏されたツアーの数
    private function getDatabaseDoubleEncoreSongStats(int $artistId, bool $byShows = false)
    {
        $tourIds = $this->databaseConcertIds([$artistId], true);
        $isCounted = $this->statsSongCounter($artistId, $tourIds);
        $tourSetlists = DbSetlist::whereIn('tour_id', $tourIds)->get();
        $patternShows = $byShows ? \App\Support\PatternShows::of($tourSetlists) : [];
        $counts = [];
        foreach ($tourSetlists as $setlist) {
            foreach (\App\Support\EncoreBlocks::doubleEncore((array) ($setlist->encore ?? [])) as $s) {
                if (isset($s['song']) && $isCounted($s['song'], $setlist->tour_id)) {
                    foreach ($this->statsCountUnits($setlist, $patternShows, $byShows) as $unit) {
                        $counts[\App\Support\SeparateTitles::idFor((int) $s['song'], $s['alternative_title'] ?? null)][$unit] = true;
                    }
                }
            }
        }
        $counts = array_map('count', $counts);
        uksort($counts, fn($a, $b) => $counts[$b] !== $counts[$a] ? $counts[$b] - $counts[$a] : $a - $b);

        $titles = DbSong::whereIn('id', array_keys($counts))->pluck('title', 'id');
        $stats = [];
        foreach ($counts as $songId => $count) {
            if (isset($titles[$songId])) $stats[] = ['song_id' => $songId, 'title' => $titles[$songId], 'count' => $count];
        }
        return $stats;
    }

    // $limit: 上位何曲まで（null なら全曲。もう一方の数え方での順位を出すのに使う）
    private function getDatabaseEncoreSongStats(int $artistId, bool $excludeDoubleEncore = false, bool $byShows = false, ?int $limit = 10)
    {
        $tourIds = $this->databaseConcertIds([$artistId], true);
        $isCounted = $this->statsSongCounter($artistId, $tourIds);
        $tourSetlists = DbSetlist::whereIn('tour_id', $tourIds)->get();
        $patternShows = $byShows ? \App\Support\PatternShows::of($tourSetlists) : [];
        $counts = [];

        foreach ($tourSetlists as $setlist) {
            foreach ($this->statsEncore($setlist, $excludeDoubleEncore) as $s) {
                if (isset($s['song']) && $isCounted($s['song'], $setlist->tour_id)) {
                    foreach ($this->statsCountUnits($setlist, $patternShows, $byShows) as $unit) {
                        $counts[\App\Support\SeparateTitles::idFor((int) $s['song'], $s['alternative_title'] ?? null)][$unit] = true;
                    }
                }
            }
        }

        $counts = array_map('count', $counts);
        arsort($counts);
        uksort($counts, fn($a, $b) => $counts[$b] !== $counts[$a] ? $counts[$b] - $counts[$a] : $a - $b);

        $stats = [];
        foreach (array_slice($counts, 0, $limit, true) as $songId => $count) {
            $title = $this->dbSongTitle((int) $songId);
            if ($title !== null) $stats[] = ['song_id' => $songId, 'title' => $title, 'count' => $count];
        }
        return $stats;
    }

    private function getDatabaseOpeningSongStats(int $artistId, bool $byShows = false, ?int $limit = 10)
    {
        $tourIds = $this->databaseConcertIds([$artistId], true);
        $isCounted = $this->statsSongCounter($artistId, $tourIds);
        $tourSetlists = DbSetlist::whereIn('tour_id', $tourIds)->get();
        $patternShows = $byShows ? \App\Support\PatternShows::of($tourSetlists) : [];
        $counts = [];

        foreach ($tourSetlists as $setlist) {
            $songs = $setlist->setlist ?? [];
            if (!empty($songs) && isset($songs[0]['song']) && $isCounted($songs[0]['song'], $setlist->tour_id)) {
                foreach ($this->statsCountUnits($setlist, $patternShows, $byShows) as $unit) {
                    $counts[\App\Support\SeparateTitles::idFor((int) $songs[0]['song'], $songs[0]['alternative_title'] ?? null)][$unit] = true;
                }
            }
        }

        $counts = array_map('count', $counts);
        arsort($counts);
        uksort($counts, fn($a, $b) => $counts[$b] !== $counts[$a] ? $counts[$b] - $counts[$a] : $a - $b);

        $stats = [];
        foreach (array_slice($counts, 0, $limit, true) as $songId => $count) {
            $title = $this->dbSongTitle((int) $songId);
            if ($title !== null) $stats[] = ['song_id' => $songId, 'title' => $title, 'count' => $count];
        }
        return $stats;
    }

    private function getDatabaseLongestSetlists(int $artistId)
    {
        // type=2（イベント）は他アーティストとの合同編成のため、
        // そのアーティスト単独のセットリスト長の比較には含めない
        $tourIds = DbConcert::where('artist_id', $artistId)->where('type', '!=', 2)->pluck('id');
        $tourSetlists = DbSetlist::whereIn('tour_id', $tourIds)->get();
        $toursById = DbConcert::whereIn('id', $tourIds)->get()->keyBy('id');
        foreach ($tourSetlists as $setlist) {
            if ($tour = $toursById->get($setlist->tour_id)) {
                $setlist->setRelation('tour', $tour);
            }
        }
        $lengths = [];

        foreach ($tourSetlists as $setlist) {
            // メドレーは1曲、日替わりの候補は1か所につき1曲として数える
            $count = countActualSongs($setlist->setlist ?? []) + countActualSongs($setlist->encore ?? []);
            if ($count > 0) {
                $tour = $toursById->get($setlist->tour_id);
                $lengths[] = [
                    'tour_id' => $setlist->tour_id,
                    'setlist_id' => $setlist->id,
                    'tour_title' => $tour ? $tour->title : '不明',
                    // 公演日（「5.30 大阪城ホール」1公演1行）とタイトル。HTML
                    'subtitle' => \App\Support\PatternTitle::textHtml($setlist),
                    'song_count' => $count,
                ];
            }
        }

        usort($lengths, fn($a, $b) => $b['song_count'] - $a['song_count']);
        return array_slice($lengths, 0, 5);
    }

    // $withoutEvents: イベント（type 2）を除く。曲の位置（1曲目・アンコール・本編最後）は、持ち時間の短いイベントを入れると
    // 定番曲ばかりになったり、2曲だけの演奏が混ざったりして正しく数えられないので、ツアーと単発ライブだけで数える
    private function databaseConcertIds(array $artistIds, bool $withoutEvents = false): \Illuminate\Support\Collection
    {
        // 同じページで同じ組を何度も読まない（Database の stats で10回読んでいた）
        $key = implode(',', $artistIds) . '|' . (int) $withoutEvents;

        return $this->concertIdsCache[$key] ??= DbConcert::whereIn('artist_id', $artistIds)->when($withoutEvents, fn ($q) => $q->where('type', '!=', 2))->pluck('id');
    }

    private array $concertIdsCache = [];

    // =====================================
    // アーティスト詳細ページ
    // =====================================

    // Yuki の参加記録（Yuki's Setlists）から、そのアーティストの「聴いた公演」の一覧（ArtistTopics の $heard の形）と、そのアーティストの ArtistTopics。
    // アーティストの stats のトピックスと、Yuki's Setlists のセットリストのページの「その公演の stats」で使う。$setlists は Yuki's Setlists のセットリスト（今日まで）
    // Yuki's Setlists の公演（今日まで）で聴いた曲を、曲のアーティストごとに（ArtistTopics::combined・YearRecap の形）。
    // 参加記録の曲（SlSong）を紐付いたDatabaseの曲（DbSong）に置き換え、その曲のアーティストごとに分ける
    public function yukiHeardByArtist(): array
    {
        $slToDbSong = SlSong::whereNotNull('db_song_id')->pluck('db_song_id', 'id');
        $dbSongArtist = DbSong::pluck('artist_id', 'id');
        $heardByArtist = [];
        foreach (SlSetlist::where('date', '<=', now()->toDateString())->get() as $setlist) {
            $byArtist = [];
            $items = array_merge($setlist->setlist ?? [], $setlist->encore ?? [],
                $this->flattenFesSongs($setlist->fes_setlist ?? []), $this->flattenFesSongs($setlist->fes_encore ?? []));
            foreach ($items as $songData) {
                $dbSongId = is_numeric($songData['song'] ?? null) ? ($slToDbSong[(int) $songData['song']] ?? null) : null;
                if ($dbSongId && isset($dbSongArtist[$dbSongId])) {
                    $byArtist[$dbSongArtist[$dbSongId]][] = (int) $dbSongId;
                }
            }
            $titles = \App\Support\ArtistTopics::versionTitles($items, fn ($id) => $slToDbSong[$id] ?? null);
            foreach ($byArtist as $artistId => $songIds) {
                $heardByArtist[$artistId][] = ['date' => substr((string) $setlist->date, 0, 10), 'title' => $setlist->title, 'url' => route('setlists.show', $setlist->id), 'song_ids' => $songIds, 'titles' => $titles];
            }
        }

        return $heardByArtist;
    }

    // $setlistSongs：公式にもマイページにも曲がないアーティストは、Yuki's Setlists の曲で数える（Playback だけ。ArtistTopics::useSetlistSongs）
    public function yukiHeard(Artist $artist, $setlists, bool $setlistSongs = false): array
    {
        // まとめて計算するとき（BatchMemo::run の中。ベルのお知らせなど）は、アーティストごとに同じ表を読み直さない
        $memo = \App\Support\BatchMemo::active();
        $hasDbSongs = $memo
            ? isset(\App\Support\BatchMemo::remember('yukiHeard:dbSongArtists', fn () => DbSong::query()->whereNotNull('artist_id')->distinct()->pluck('artist_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all())[(int) $artist->id])
            : DbSong::where('artist_id', (int) $artist->id)->exists();
        $topicUserArtist = $hasDbSongs ? null : \App\Support\ArtistLink::userArtistFor($artist);
        // 組になっているアーティスト（桜井和寿と Mr.Children など）に Database の曲があれば、今までどおり（組のアーティストの曲で数える）
        $useSetlistSongs = $setlistSongs && !$hasDbSongs && !$topicUserArtist
            && !DbSong::whereIn('artist_id', Artist::songArtistIds((int) $artist->id))->exists();
        if ($useSetlistSongs) {
            // Yuki's Setlists の曲の ID をそのまま曲の ID にする
            $slToDbSong = SlSong::sungBy($artist->id)->pluck('id', 'id');
        } elseif ($topicUserArtist) {
            $userSongIdsByTitle = \App\Models\UserSong::where('user_artist_id', $topicUserArtist->id)->get()
                ->mapWithKeys(fn ($song) => [\App\Support\ArtistLink::normalize($song->title) => $song->id]);
            $slToDbSong = SlSong::sungBy($artist->id)->get()
                ->mapWithKeys(fn ($slSong) => [$slSong->id => $userSongIdsByTitle[\App\Support\ArtistLink::normalize($slSong->title)] ?? null])
                ->filter();
        } else {
            $slToDbSong = \App\Support\BatchMemo::remember('yukiHeard:slToDbSong', fn () => SlSong::whereNotNull('db_song_id')->pluck('db_song_id', 'id'));
        }
        // フェスでは、組になっているアーティスト（ソロプロジェクトとそのバンド。桜井和寿と Mr.Children など）のステージで演奏したそのアーティストの曲も、聴いた曲にする
        $pairArtistIds = collect(Artist::songArtistIds((int) $artist->id))->reject(fn ($id) => $id === (int) $artist->id)->map(fn ($id) => (string) $id)->flip();
        $ownSlSongIds = $memo ? collect(SlSetlistController::sungByTitles($artist->id))->keys()->flip() : SlSong::sungBy($artist->id)->pluck('id')->flip();
        $slTitleById = \App\Support\BatchMemo::remember('yukiHeard:slTitles', fn () => SlSong::pluck('title', 'id'));
        $heard = [];
        foreach ($setlists as $setlist) {
            $items = [];
            if ($setlist->artist_id == $artist->id) {
                $items = array_merge($setlist->setlist ?? [], $setlist->encore ?? []);
            } elseif ($this->isCrossoverLive($setlist, (int) $artist->id)) {
                $items = $this->ownSongsIn(array_merge($setlist->setlist ?? [], $setlist->encore ?? []), (int) $artist->id);
            } elseif ($setlist->fes == 1) {
                $items = array_filter($this->flattenFesSongs(array_merge($setlist->fes_setlist ?? [], $setlist->fes_encore ?? [])),
                    fn ($songData) => \App\Support\Performers::has($songData, $artist->id)
                        || (isset($songData['artist']) && isset($pairArtistIds[(string) $songData['artist']])
                            && is_numeric($songData['song'] ?? null) && isset($ownSlSongIds[(int) $songData['song']])));
            }
            $songIds = [];
            $slTitles = [];
            foreach ($items as $songData) {
                if (is_numeric($songData['song'] ?? null) && isset($slToDbSong[(int) $songData['song']])) {
                    $songIds[] = (int) $slToDbSong[(int) $songData['song']];
                    $slTitles[(int) $slToDbSong[(int) $songData['song']]] ??= $slTitleById[(int) $songData['song']] ?? null;
                }
            }
            if ($songIds) {
                $heard[] = ['date' => substr((string) $setlist->date, 0, 10), 'title' => $setlist->title, 'url' => route('setlists.show', $setlist->id), 'song_ids' => $songIds,
                    'titles' => \App\Support\ArtistTopics::versionTitles($items, fn ($id) => $slToDbSong[$id] ?? null),
                    // First Listens で出すセットリストの曲名（Database の曲 ID => Yuki's Setlists の曲名）
                    'sl_titles' => array_filter($slTitles),
                    // セットリストのページの「その公演の stats」で、自分の公演を見つけるため
                    'sl_setlist_id' => $setlist->id,
                    // DOUBLE ENCORE（弾き語り）で聴いた曲の印（福山雅治の単独の公演だけ。Stats の聴いた記録の欄で公演名の後に付ける）
                    'marks' => (int) $artist->id === \App\Support\EncoreBlocks::HIKIGATARI_ARTIST_ID && $setlist->artist_id == $artist->id
                        ? \App\Support\ArtistTopics::showMarks($setlist->setlist ?? [], $setlist->encore ?? [], fn ($s) => is_numeric($s['song'] ?? null) && isset($slToDbSong[(int) $s['song']]) ? (int) $slToDbSong[(int) $s['song']] : null) : []];
            }
        }
        $topics = $topicUserArtist ? new \App\Support\ArtistTopics($topicUserArtist->id, true) : new \App\Support\ArtistTopics((int) $artist->id);
        if ($useSetlistSongs) {
            $topics->useSetlistSongs(SlSong::sungBy($artist->id)->pluck('title', 'id')->all());
        }

        return ['heard' => $heard, 'topics' => $topics, 'topicUserArtist' => $topicUserArtist];
    }

    // Recap & Playback：Recap（年ごと。Stats の Recap と同じカード）と Playback（アーティストごと。参加公演の多い順）のカード（Playback の通知から）
    public function recapPlayback()
    {
        $setlists = SlSetlist::where('date', '<=', now()->toDateString())->orderBy('date')->orderBy('id')->get();
        $recapYears = \App\Support\YearRecap::cardYears($setlists
            ->map(fn ($s) => ['date' => substr((string) $s->date, 0, 10), 'cover' => \App\Support\YukiSetlistRows::coverFor($s->id)])->all());
        // アーティストごとの写真：そのアーティストの公演（単独ライブとフェスの出演。Stats の参加公演数と同じ）の写真（公演日の順・重複なし）
        $covers = [];
        foreach ($setlists as $setlist) {
            if (!($cover = \App\Support\YukiSetlistRows::coverFor($setlist->id))) {
                continue;
            }
            foreach ($this->showArtistIds($setlist) as $artistId) {
                if (!in_array($cover, $covers[$artistId] ?? [], true)) {
                    $covers[$artistId][] = $cover;
                }
            }
        }
        $playbackCards = $this->getPersonalArtistStats()->map(fn ($stat) => [
            'name' => $stat['name'],
            'count' => $stat['show_count'],
            'covers' => $covers[$stat['id']] ?? [],
            'url' => route('stats.playback', $stat['id']),
        ])->values()->all();

        return view('stats.recap_playback', [
            'title' => "Yuki's Recap & Playback",
            'recapYears' => $recapYears,
            'recapUrl' => fn ($y) => route('recap.yuki', $y),
            'playbackCards' => $playbackCards,
        ]);
    }

    // Playback：Yuki のこのアーティストのライブの全期間の振り返り（Data タブのいちばん上から）
    public function playback($artistId)
    {
        $artist = Artist::findOrFail($artistId);
        $version = (string) SlSetlist::max('updated_at');
        $playback = \Illuminate\Support\Facades\Cache::remember('playback2:yuki:' . $artist->id . ':' . md5($version . now()->toDateString()), 86400, function () use ($artist) {
            $setlists = SlSetlist::where('date', '<=', now()->toDateString())->get();
            ['heard' => $heard, 'topics' => $topics] = $this->yukiHeard($artist, $setlists, true);
            // よく訪れた会場：アーティストの Stats の Top Venues と同じ（単独ライブとフェスの出演。改称前の名前などは同じ会場）
            $artistSetlists = $setlists->filter(fn ($setlist) => $setlist->artist_id == $artist->id
                || ($setlist->fes == 1 && in_array((int) $artist->id, $this->fesPerformerIds($setlist), true)));
            // 上から5つ。5つ目と同じ回数の会場は全部（Recap の一番ライブに行ったアーティストと同じ）
            $allVenues = \App\Models\VenueAlias::countByVenue($artistSetlists->map(fn ($setlist) => [$setlist->venue, $setlist->date]))->values();
            $venues = $allVenues->filter(fn ($v, $i) => $i < 5 || $v->count === ($allVenues[4]->count ?? null))
                ->map(fn ($v) => ['venue' => $v->venue, 'count' => $v->count])->values()->all();

            // 公演数・始まり・最後に行ったライブは Stats の Total Shows と同じ公演（組になっているアーティストのライブは入れない）
            // 組になっているアーティスト（桜井和寿と Mr.Children など）のライブで聴いた記録（初めて聴いた曲で、先に聴いていた曲を外すため）
            $otherHeard = [];
            foreach (array_diff(Artist::songArtistIds($artist->id), [(int) $artist->id]) as $pairId) {
                if ($pairArtist = Artist::find($pairId)) {
                    $otherHeard = array_merge($otherHeard, $this->yukiHeard($pairArtist, $setlists)['heard']);
                }
            }

            // 写真：公演の写真（公演日の順・重複なし。ライブに行きましたの1枚でフィルムのように流す）と、最後に行ったライブの写真
            $sorted = $artistSetlists->sortBy(fn ($setlist) => substr((string) $setlist->date, 0, 10) . sprintf('%010d', $setlist->id))->values();
            $covers = $sorted->map(fn ($setlist) => \App\Support\YukiSetlistRows::coverFor($setlist->id))->filter()->unique()->values()->all();
            $lastCover = $sorted->isNotEmpty() ? \App\Support\YukiSetlistRows::coverFor($sorted->last()->id) : null;

            return $topics->playback($heard, $artistSetlists->map(fn ($setlist) => ['date' => (string) $setlist->date, 'title' => $setlist->title])->values()->all(), $otherHeard)
                + ['venues' => $venues, 'covers' => $covers, 'lastCover' => $lastCover];
        });

        return view('playback.show', [
            'playback' => $playback,
            'artistName' => $artist->name,
            'name' => 'Yuki',
            'backUrl' => route('stats.artist', $artist->id),
        ]);
    }

    public function getArtistTopSongs($artistId)
    {
        $artist = Artist::find($artistId);
        if (!$artist) {
            abort(404);
        }

        // そのアーティストのライブ + フェスでの出演を取得（未来の公演を除外）
        $today = now()->toDateString();
        $setlists = SlSetlist::where('date', '<=', $today)->get();

        // 通常のカウント（1ライブ内で同じ曲が複数回演奏されても1回カウント）
        $songPlayCounts = [];
        foreach ($setlists as $setlist) {
            $allSongs = [];

            // アーティスト単独ライブの場合
            if ($setlist->artist_id == $artistId) {
                $allSongs = array_merge(
                    $setlist->setlist ?? [],
                    $setlist->encore ?? []
                );
            }
            // 組になっているアーティストのライブは、そのアーティストの曲のみ抽出
            elseif ($this->isCrossoverLive($setlist, (int) $artistId)) {
                $allSongs = $this->ownSongsIn(array_merge($setlist->setlist ?? [], $setlist->encore ?? []), (int) $artistId);
            }
            // フェスの場合は、そのアーティストの曲のみ抽出
            elseif ($setlist->fes == 1) {
                $fesSongs = $this->flattenFesSongs(array_merge($setlist->fes_setlist ?? [], $setlist->fes_encore ?? []));
                foreach ($fesSongs as $songData) {
                    if (\App\Support\Performers::has($songData, $artistId)) {
                        $allSongs[] = $songData;
                    }
                }
            }

            // このセットリスト内で既に登場した曲を記録
            $songsInThisSetlist = [];
            foreach ($allSongs as $songData) {
                if (isset($songData['song']) && is_numeric($songData['song'])) {

                    $songId = $this->slSongKey($songData);

                    // このセットリスト内で初めて登場する場合のみカウント
                    if (!in_array($songId, $songsInThisSetlist)) {
                        $songsInThisSetlist[] = $songId;

                        if (!isset($songPlayCounts[$songId])) {
                            $songPlayCounts[$songId] = 0;
                        }
                        $songPlayCounts[$songId]++;
                    }
                }
            }
        }

        arsort($songPlayCounts);

        // 同名ツアーを1回だけカウント
        $songTourCounts = []; // [songId => [tourName1, tourName2, ...]]
        foreach ($setlists as $setlist) {
            $allSongs = [];

            // アーティスト単独ライブの場合
            if ($setlist->artist_id == $artistId) {
                $allSongs = array_merge(
                    $setlist->setlist ?? [],
                    $setlist->encore ?? []
                );
            } elseif ($this->isCrossoverLive($setlist, (int) $artistId)) {
                $allSongs = $this->ownSongsIn(array_merge($setlist->setlist ?? [], $setlist->encore ?? []), (int) $artistId);
            }

            // フェスの場合は、そのアーティストの曲のみ抽出
            if ($setlist->fes == 1) {
                $fesSongs = $this->flattenFesSongs(array_merge($setlist->fes_setlist ?? [], $setlist->fes_encore ?? []));
                foreach ($fesSongs as $songData) {
                    if (\App\Support\Performers::has($songData, $artistId)) {
                        $allSongs[] = $songData;
                    }
                }
            }

            $tourName = $setlist->title ?? 'Unknown';

            // このセットリスト内で既に登場した曲を記録
            $songsInThisSetlist = [];
            foreach ($allSongs as $songData) {
                if (isset($songData['song']) && is_numeric($songData['song'])) {
                    // フェスの場合はアーティストチェック
                    if ($setlist->fes == 1 && isset($songData['artist']) && !\App\Support\Performers::has($songData, $artistId)) {
                        continue;
                    }

                    $songId = $this->slSongKey($songData);

                    // このセットリスト内で初めて登場する場合のみ処理
                    if (!in_array($songId, $songsInThisSetlist)) {
                        $songsInThisSetlist[] = $songId;

                        if (!isset($songTourCounts[$songId])) {
                            $songTourCounts[$songId] = [];
                        }

                        // 同じツアー名で複数回出ても1カウント
                        if (!in_array($tourName, $songTourCounts[$songId])) {
                            $songTourCounts[$songId][] = $tourName;
                        }
                    }
                }
            }
        }

        // ツアー数をカウント
        $songPlayCountsUnique = [];
        foreach ($songTourCounts as $songId => $tours) {
            $songPlayCountsUnique[$songId] = count($tours);
        }

        arsort($songPlayCountsUnique);

        // 全楽曲リスト（聴いた回数順）- 通常
        $allSongs = [];
        $allSlSongs = SlSong::whereIn('id', array_filter(array_keys($songPlayCounts + $songPlayCountsUnique), 'is_int'))->get()->keyBy('id');
        foreach ($songPlayCounts as $songId => $count) {
            if ($row = $this->slSongRow($songId, $count, $allSlSongs)) {
                $allSongs[] = $row;
            }
        }

        // 全楽曲リスト（同名ツアー1回カウント）
        $allSongsUnique = [];
        foreach ($songPlayCountsUnique as $songId => $count) {
            if ($row = $this->slSongRow($songId, $count, $allSlSongs)) {
                $allSongsUnique[] = $row;
            }
        }

        // そのアーティストに関連するセットリスト（単独ライブ + フェス出演）
        $artistSetlists = $setlists->filter(function ($setlist) use ($artistId) {
            if ($setlist->artist_id == $artistId) {
                return true;
            }
            // フェスは出演したとき（ラベルのあるステージは数えない。fesPerformerIds）
            return $setlist->fes == 1 && in_array((int) $artistId, $this->fesPerformerIds($setlist), true);
        });

        // 総参加公演数
        $totalShows = $artistSetlists->count();

        // 年別の参加公演数（多い順）
        $yearStats = $artistSetlists->whereNotNull('year')
            ->groupBy('year')
            ->map(function ($items, $year) {
                return (object)['year' => $year, 'count' => $items->count()];
            })
            // 回数の多い順（同じ回数なら新しい年から）
            ->sortKeysDesc()
            ->sortByDesc('count')
            ->values();

        // 会場別トップ5
        // 改称する前の名前・書き方の違いは同じ会場（VenueAlias）。会場名は最後に行ったときの名前
        $venueStats = \App\Models\VenueAlias::countByVenue($artistSetlists->map(fn ($setlist) => [$setlist->venue, $setlist->date]))
            ->take(5);

        // 総曲数（ユニーク）
        $totalSongs = count($songPlayCounts);

        // 福山雅治のDOUBLE ENCORE（弾き語り）：除いて数えた版と、DOUBLE ENCOREで聴いた曲のランキング
        $isHikigatariArtist = (int) $artistId === \App\Support\EncoreBlocks::HIKIGATARI_ARTIST_ID;
        $allSongsNoDoubleEncore = $isHikigatariArtist ? $this->listenedSongStats($setlists, (int) $artistId, false, 'exclude') : [];
        $allSongsUniqueNoDoubleEncore = $isHikigatariArtist ? $this->listenedSongStats($setlists, (int) $artistId, true, 'exclude') : [];
        $doubleEncoreSongs = $isHikigatariArtist ? $this->listenedSongStats($setlists, (int) $artistId, false, 'only') : [];

        // トピックス（最近初めて聴いた曲・久しぶりに聴いた曲・自分が聴いた「久しぶり」・初めて聴いた曲の年表）。
        // 参加記録の曲（SlSong）を、紐付いたDatabaseの曲（DbSong）に置き換えて使う。
        // 公式の Database に曲が無く、マイページで作られた同じ名前のアーティストと結び付いていれば、曲名でそのアーティストの曲に置き換える
        ['heard' => $heard, 'topics' => $topics, 'topicUserArtist' => $topicUserArtist] = $this->yukiHeard($artist, $setlists);
        // 曲のリンクは、2つ目のタブ（ログインしている人で決まる。Yuki なら Yuki's Live Attendances）で開く（?tab=mine）。
        // 結び付いたアーティストの曲・ライブは、マイページのページへ
        $topicSongUrl = $topicUserArtist
            ? fn ($songId) => route('mypage.user_songs.show', ['id' => $songId, 'tab' => 'mine'])
            : fn ($songId) => route('songs.show', ['id' => $songId, 'tab' => 'mine']);
        $topicTourUrl = $topicUserArtist ? fn ($tourId) => route('mypage.user_concerts.show', $tourId) : null;
        $topicHeardRevivals = $topics->heardRevivals($heard);
        $topicFirstHeard = $topics->firstHeardTimeline($heard);
        $topicWelcomeBack = $topics->welcomeBack($heard);
        // Long Time No Play（参加記録の版）：自分が最後に聴いてからいちばん長い間聴いていない曲（50曲まで）
        $topicPersonalDormant = $topics->personalDormant($heard);
        $topicRecentFirst = $topics->recentFirstListens($heard);
        $topicRecentFirstAll = $topics->recentFirstListens($heard, false);
        // Album Progress：シングル・アルバムごとに、収録曲のうち聴いた曲の数
        $topicAlbumProgress = $topics->albumProgress($heard);
        // Yet to Hear：ライブで演奏されたことがあるのに、まだ聴いていない曲。
        // 福山雅治は、DOUBLE ENCORE（弾き語り）だけで演奏したツアーを数えない一覧（最初に出す）と、数える一覧（チェックで切り替える）
        $topicNotYetHeard = $topics->notYetHeard($heard);
        $topicNotYetHeardNoDoubleEncore = $isHikigatariArtist ? $topics->notYetHeard($heard, true) : null;
        // 「イベントを除く」にチェックを付けたときの一覧
        $topicNotYetHeardNoEvent = $topics->notYetHeard($heard, false, true);
        $topicNotYetHeardNoDoubleEncoreNoEvent = $isHikigatariArtist ? $topics->notYetHeard($heard, true, true) : null;

        // タブの「Artists」：参加したアーティストに切り替える（今のアーティストを選んだ状態）
        // 初めてライブに行った順
        $tabArtists = collect($this->getPersonalArtistStats())
            ->sortBy('first_date')
            ->map(fn ($a) => ['id' => $a['id'], 'name' => $a['name'], 'url' => route('stats.artist', $a['id']), 'current' => (int) $a['id'] === (int) $artistId])
            ->values()->all();

        // 曲が登録されていないアーティストはスタンプ帳が作れないので、ボタンを出さない。
        // 公式の Database に曲が無くても、マイページで作られた同じ名前のアーティストに曲があれば、その曲でスタンプ帳・stats を出す
        $linkedUserArtist = DbSong::where('artist_id', (int) $artistId)->exists() ? null : \App\Support\ArtistLink::userArtistFor($artist);
        $hasStampBook = DbSong::where('artist_id', (int) $artistId)->exists() || ($linkedUserArtist && $linkedUserArtist->songs()->exists());
        // このアーティストの Database（公式の演奏記録）の stats があるか（曲が1件でもあれば。セットリストは曲が無いと登録できない）
        $hasDatabaseStats = $hasStampBook;
        $databaseStatsUrl = $linkedUserArtist
            ? route('mypage.user_artists.stats', $linkedUserArtist->id)
            : route('stats.index', ['tab' => 'database', 'artist_id' => $artist->id]);

        return view('stats.artist', compact(
            'topicSongUrl',
            'topicTourUrl',
            'hasStampBook',
            'hasDatabaseStats',
            'databaseStatsUrl',
            'tabArtists',
            'artist',
            'allSongs',
            'allSongsUnique',
            'isHikigatariArtist',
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
            'topicNotYetHeardNoDoubleEncoreNoEvent',
            'allSongsNoDoubleEncore',
            'allSongsUniqueNoDoubleEncore',
            'doubleEncoreSongs',
            'yearStats',
            'venueStats',
            'totalShows',
            'totalSongs'
        ));
    }

    // Yuki's Setlists の曲を数えるときのキー。別曲として扱う表記（SeparateTitles）で聴いたものは「v仮の id」（元の曲とは別に数える）
    private ?array $slToDbSongIds = null;

    private function slSongKey(array $songData): int|string
    {
        $slSongId = (int) $songData['song'];
        $this->slToDbSongIds ??= SlSong::whereNotNull('db_song_id')->pluck('db_song_id', 'id')->all();
        if (isset($this->slToDbSongIds[$slSongId])) {
            $id = \App\Support\SeparateTitles::idFor((int) $this->slToDbSongIds[$slSongId], $songData['alternative_title'] ?? null);
            if ($id < 0) {
                return 'v' . $id;
            }
        }

        return $slSongId;
    }

    // 数えたキー（slSongKey）の一覧の1行。別曲として扱う表記は、その表記を曲名にする（リンクは Yuki's Setlists の元の曲）
    private function slSongRow(int|string $key, int $count, $slSongs): ?array
    {
        if (is_string($key) && str_starts_with($key, 'v')) {
            $id = (int) substr($key, 1);
            $dbSongId = \App\Support\SeparateTitles::baseOf($id);
            $slSongId = array_search($dbSongId, $this->slToDbSongIds ?? [], false);

            return $slSongId === false ? null : ['song_id' => (int) $slSongId, 'title' => \App\Support\SeparateTitles::titleOf($id), 'count' => $count];
        }
        $slSong = $slSongs->get($key);

        return $slSong ? ['song_id' => (int) $key, 'title' => $slSong->title, 'count' => $count] : null;
    }

    // Database のランキングの曲名（別曲として扱う表記はその表記）
    private function dbSongTitle(int $songId): ?string
    {
        if ($songId < 0) {
            return \App\Support\SeparateTitles::titleOf($songId);
        }
        // 1曲ずつ問い合わせず、曲名を1回だけまとめて読む（福山の stats で800回問い合わせていた。2026-12-27）
        $this->dbSongTitles ??= DbSong::query()->pluck('title', 'id')->all();

        return $this->dbSongTitles[$songId] ?? null;
    }

    private ?array $dbSongTitles = null;

    private ?\Illuminate\Support\Collection $songArtistIdsCache = null;

    // Most Listened Songs の集計（getArtistTopSongsの通常／同名ツアー1回カウントと同じ数え方）に、
    // DOUBLE ENCOREの扱いを加えたもの。$doubleEncore: 'exclude' = DOUBLE ENCOREを除く / 'only' = DOUBLE ENCOREだけ。
    // フェスの出演にはDOUBLE ENCOREが無いので、'exclude' ではそのまま数え、'only' では数えない
    private function listenedSongStats($setlists, int $artistId, bool $uniqueTour, string $doubleEncore): array
    {
        $counts = [];
        foreach ($setlists as $setlist) {
            $songs = [];
            if ($setlist->artist_id == $artistId) {
                $encore = array_values((array) ($setlist->encore ?? []));
                $songs = $doubleEncore === 'only'
                    ? \App\Support\EncoreBlocks::doubleEncore($encore)
                    : array_merge($setlist->setlist ?? [], \App\Support\EncoreBlocks::withoutDoubleEncore($encore));
            } elseif ($this->isCrossoverLive($setlist, $artistId)) {
                $songs = $doubleEncore === 'only' ? [] : $this->ownSongsIn(array_merge($setlist->setlist ?? [], $setlist->encore ?? []), $artistId);
            } elseif ($setlist->fes == 1 && $doubleEncore !== 'only') {
                foreach ($this->flattenFesSongs(array_merge($setlist->fes_setlist ?? [], $setlist->fes_encore ?? [])) as $songData) {
                    if (\App\Support\Performers::has($songData, $artistId)) {
                        $songs[] = $songData;
                    }
                }
            }
            $key = $uniqueTour ? ($setlist->title ?? 'Unknown') : 'setlist-' . $setlist->id;
            foreach ($songs as $songData) {
                if (isset($songData['song']) && is_numeric($songData['song'])) {
                    $counts[$this->slSongKey($songData)][$key] = true;
                }
            }
        }
        $counts = array_map('count', $counts);
        arsort($counts);

        $slSongs = SlSong::whereIn('id', array_filter(array_keys($counts), 'is_int'))->get()->keyBy('id');
        $stats = [];
        foreach ($counts as $songId => $count) {
            if ($row = $this->slSongRow($songId, $count, $slSongs)) {
                $stats[] = $row;
            }
        }

        return $stats;
    }

    // アーティストのdatabase楽曲カタログを台紙にした「スタンプ帳」。
    // 各曲は、紐付いたsl_songが（演奏したアーティスト名義を問わず）実際にどこかのライブで
    // 演奏された記録（SlSetlist）があれば「済」。ソロ名義でのバンド曲演奏なども実績に含む
    // （曲の詳細ページ SlSongController@show と同じ考え方）。
    public function getStampBook($artistId)
    {
        $artist = Artist::find($artistId);
        if (!$artist) {
            abort(404);
        }

        $today = now()->toDateString();

        // このアーティストのdatabase楽曲IDのうち、実際にライブ演奏された記録があるものを集める。
        // 通常セットリスト（setlist/encore）とフェス（fes_setlist/fes_encore）を別集計にし、
        // フェスでしか演奏されていない曲は台紙上で区別できるようにする
        $playedSlSongIdsNormal = [];
        $playedSlSongIdsFes = [];
        $setlists = SlSetlist::where('date', '<=', $today)->get();

        // 福山雅治のDOUBLE ENCORE（2つ目以降のアンコール）は弾き語りなので、そこでしか聴いていない曲は
        // 台紙上でギター柄のスタンプにする。DOUBLE ENCORE以外（本編・1つ目のアンコール・フェス）で聴いたかも別に集める
        $playedSlSongIdsDoubleEncore = [];
        $playedSlSongIdsOutsideDoubleEncore = [];
        // LIVE・FES・弾き語りのうち2つ以上で聴いた曲は、スタンプを重ねて押す（StampLayers）。聴いた順に押すため、それぞれ初めて聴いた日を集める
        // （[sl_song_id => ['live' => 日付, 'fes' => 日付, 'hikigatari' => 日付]]。弾き語りは福山雅治の DOUBLE ENCORE だけ）
        $firstDates = [];
        $isHikigatariArtist = (int) $artistId === \App\Support\EncoreBlocks::HIKIGATARI_ARTIST_ID;
        // 聴いた記録（スタンプの並べ替え：First heard・Most heard・Last heard）。[sl_song_id => StampHeardOrder::add の記録]
        $heardSl = [];
        $heard = function (int $slSongId, $setlist, int $position, array $songData) use (&$heardSl) {
            \App\Support\StampHeardOrder::add($heardSl, $slSongId, $setlist->date, $setlist->id, $position, $songData['alternative_title'] ?? null);
        };
        $slSongToDbSongId = SlSong::sungBy($artistId)
            ->whereNotNull('db_song_id')
            ->pluck('db_song_id', 'id')
            ->all();
        // 別に数える表記（SeparateTitles）で聴いた曲は、その表記の仮の曲（マイナスの id）として数える。
        // 仮の曲は Yuki's Setlists の曲の id の代わりにも同じ id を使い、そのまま Database の仮の曲につなぐ
        $separated = function (array $songData) use (&$slSongToDbSongId) {
            $slSongId = (int) $songData['song'];
            if (!isset($slSongToDbSongId[$slSongId])) {
                return $songData;
            }
            $id = \App\Support\SeparateTitles::idFor((int) $slSongToDbSongId[$slSongId], $songData['alternative_title'] ?? null);
            if ($id < 0) {
                $slSongToDbSongId[$id] = $id;
                $songData['song'] = $id;
            }

            return $songData;
        };
        foreach ($setlists as $setlist) {
            $encore = array_values((array) ($setlist->encore ?? []));
            $encoreBlocks = \App\Support\EncoreBlocks::blockIndexes($encore);
            foreach (array_merge($setlist->setlist ?? [], $encore) as $position => $songData) {
                if (isset($songData['song']) && is_numeric($songData['song'])) {
                    $songData = $separated($songData);
                    $heard((int) $songData['song'], $setlist, $position, $songData);
                    $playedSlSongIdsNormal[(int)$songData['song']] = true;
                    $encoreIndex = $position - count($setlist->setlist ?? []);
                    if ($encoreIndex >= 0 && ($encoreBlocks[$encoreIndex] ?? 0) >= \App\Support\EncoreBlocks::DOUBLE_ENCORE) {
                        $playedSlSongIdsDoubleEncore[(int)$songData['song']] = true;
                        \App\Support\StampLayers::keepFirst($firstDates, (int) $songData['song'], $isHikigatariArtist ? 'hikigatari' : 'live', $setlist->date);
                    } else {
                        $playedSlSongIdsOutsideDoubleEncore[(int)$songData['song']] = true;
                        \App\Support\StampLayers::keepFirst($firstDates, (int) $songData['song'], 'live', $setlist->date);
                    }
                }
            }

            $fesSongs = $this->flattenFesSongs(array_merge($setlist->fes_setlist ?? [], $setlist->fes_encore ?? []));
            foreach ($fesSongs as $position => $songData) {
                if (isset($songData['song']) && is_numeric($songData['song'])) {
                    $songData = $separated($songData);
                    $heard((int) $songData['song'], $setlist, $position, $songData);
                    $playedSlSongIdsFes[(int)$songData['song']] = true;
                    $playedSlSongIdsOutsideDoubleEncore[(int)$songData['song']] = true;
                    \App\Support\StampLayers::keepFirst($firstDates, (int) $songData['song'], 'fes', $setlist->date);
                }
            }
        }

        $playedDbSongIds = [];
        $fesOnlyDbSongIds = [];
        $hikigatariDbSongIds = [];
        // 曲（db_song）ごとの、LIVE・FES・弾き語りそれぞれ初めて聴いた日
        $firstDatesDb = [];
        $heardDb = [];
        foreach ($slSongToDbSongId as $slSongId => $dbSongId) {
            foreach ($firstDates[$slSongId] ?? [] as $kind => $date) {
                \App\Support\StampLayers::keepFirst($firstDatesDb, (int) $dbSongId, $kind, $date);
            }
            if (isset($heardSl[$slSongId])) {
                \App\Support\StampHeardOrder::merge($heardDb, (int) $dbSongId, $heardSl[$slSongId]);
            }
            $playedNormal = isset($playedSlSongIdsNormal[$slSongId]);
            $playedFes = isset($playedSlSongIdsFes[$slSongId]);
            if ($playedNormal || $playedFes) {
                $playedDbSongIds[(int)$dbSongId] = true;
            }
            if ($playedFes && !$playedNormal) {
                $fesOnlyDbSongIds[(int)$dbSongId] = true;
            }
            if ((int) $artistId === \App\Support\EncoreBlocks::HIKIGATARI_ARTIST_ID && isset($playedSlSongIdsDoubleEncore[$slSongId])) {
                $hikigatariDbSongIds[(int)$dbSongId] = ($hikigatariDbSongIds[(int)$dbSongId] ?? true) && !isset($playedSlSongIdsOutsideDoubleEncore[$slSongId]);
            } elseif ($playedNormal || $playedFes) {
                // 同じ曲に紐づく別のSlSongでDOUBLE ENCORE以外で聴いていれば、弾き語りのみではない
                $hikigatariDbSongIds[(int)$dbSongId] = false;
            }
        }

        // 公式ツアー記録（db_setlists）上、一度でも演奏された曲IDを集める。
        // ここに含まれない曲は「ライブでそもそも未演奏」として台紙自体をグレー表示する。
        $everPerformedDbSongIds = $this->everPerformedDbSongIds((int)$artistId);

        if (!DbSong::where('artist_id', $artistId)->exists() && ($linkedUserArtist = \App\Support\ArtistLink::userArtistFor($artist))) {
            return $this->linkedUserArtistStampBook($artist, $linkedUserArtist, $playedSlSongIdsNormal, $playedSlSongIdsFes);
        }

        $stampFilters = $this->stampDiscographyFilters((int)$artistId);

        $dbSongs = $this->withSeparatedSongs(DbSong::where('artist_id', $artistId)->orderBy('sort_order')->get());
        $performed = $this->performedStats((int) $artistId);
        $stamps = $dbSongs->map(function (DbSong $song) use ($playedDbSongIds, $everPerformedDbSongIds, $fesOnlyDbSongIds, $hikigatariDbSongIds, $firstDatesDb, $stampFilters, $heardDb, $performed) {
            return \App\Support\StampHeardOrder::attributes($heardDb[$song->id] ?? null) + [
                'song_id' => $song->id,
                // 別に数える表記の仮の曲は、元の曲のページをその表記で絞り込んで開く
                'song_url' => $song->id < 0 ? $this->separatedSongUrl($song->id, ['tab' => 'mine']) : null,
                'performed_last' => $performed[$song->id]['performed_last'] ?? null,
                'performed_count' => $performed[$song->id]['performed_count'] ?? 0,
                'performed_last_title' => $performed[$song->id]['performed_last_title'] ?? '',
                'performed_most_title' => $performed[$song->id]['performed_most_title'] ?? '',
                'title' => $song->title,
                // ほかの人との曲のアーティスト表記（スタンプでは曲名のあとに灰色で出す）
                'credit' => $song->credit,
                'done' => isset($playedDbSongIds[$song->id]),
                // セトリの記録が無くて判断できない（null）ときは、未演奏にしない
                'never_performed' => $everPerformedDbSongIds !== null && !isset($everPerformedDbSongIds[$song->id]),
                'fes_only' => isset($fesOnlyDbSongIds[$song->id]),
                'hikigatari_only' => !empty($hikigatariDbSongIds[$song->id]),
                'stamp_layers' => \App\Support\StampLayers::order($firstDatesDb[$song->id] ?? [], isset($fesOnlyDbSongIds[$song->id]), !empty($hikigatariDbSongIds[$song->id])),
                'filter_keys' => $this->stampFilterKeys($song->id, $stampFilters),
                // Singles で絞り込んだときは曲名のまま（シングルの表記にしない）。シングルの表記は長押しのバージョンには出す
                'track_titles' => \Illuminate\Support\Arr::except($this->stampTrackTitles($song->id, $stampFilters), 'single'),
                'versions' => $this->stampVersions($song->id, $stampFilters, $performed[$song->id]['performed_titles'] ?? []),
                'track_orders' => $this->stampTrackOrders($song->id, $stampFilters),
            ];
        });

        $totalCount = $stamps->count();
        $doneCount = $stamps->where('done', true)->count();
        $percentage = $totalCount > 0 ? round(($doneCount / $totalCount) * 100, 1) : 0;

        // ライブでそもそも演奏されたことがある曲だけを分母にした場合の達成率（表示切替用）
        $performedCount = $stamps->where('never_performed', false)->count();
        $performedPercentage = $performedCount > 0 ? round(($doneCount / $performedCount) * 100, 1) : 0;

        $stamps = ($yukiId = $this->yukiUserId()) ? \App\Support\StampDeco::withColors($stamps, $yukiId, 'official-' . $artist->id) : $stamps;

        return view('stats.stamps', array_merge($this->yukiStampDeco('official-' . $artist->id), $this->stampTabArtists($artist->id), compact(
            'artist',
            'stamps',
            'totalCount',
            'doneCount',
            'percentage',
            'performedCount',
            'performedPercentage',
            'stampFilters'
        )));
    }

    // Yukiのスタンプ帳の枠の色とタイトル。マイページのYukiのアカウントのものを出し（同じアーティストならスタンプの色もマイページと共通）、
    // そのアカウントでログインしているときだけ編集できる。保存はマイページと同じところに送る
    private function yukiUserId(): ?int
    {
        return \App\Models\ExternalUser::where('is_yuki', true)->value('id');
    }

    // スタンプ帳のタブの「アーティスト」：参加したアーティストのうち、スタンプ帳があるアーティスト（初めてライブに行った順）に切り替える
    private function stampTabArtists($artistId): array
    {
        $artistIdsWithSongs = DbSong::select('artist_id')->distinct()->pluck('artist_id')->flip();
        $stampTabArtists = collect($this->getPersonalArtistStats())
            ->sortBy('first_date')
            ->filter(function ($a) use ($artistIdsWithSongs) {
                if (isset($artistIdsWithSongs[(int) $a['id']])) {
                    return true;
                }
                $artist = $this->artistById($a['id']);
                $linked = $artist ? \App\Support\ArtistLink::userArtistFor($artist) : null;

                return $linked && $linked->songs()->exists();
            })
            ->map(fn ($a) => ['name' => $a['name'], 'url' => route('stats.stamps', $a['id']), 'current' => (int) $a['id'] === (int) $artistId])
            ->values()->all();

        return compact('stampTabArtists');
    }

    private function yukiStampDeco(string $artistRef): array
    {
        $yukiId = $this->yukiUserId();

        return [
            'stampColors' => $yukiId ? \App\Support\StampDeco::colors($yukiId) : collect(),
            'canEditDeco' => $yukiId && \Illuminate\Support\Facades\Auth::guard('external')->id() === $yukiId,
            'decoColorsUrl' => route('mypage.stats.stamps.colors', $artistRef),
            'decoMarkUrl' => route('mypage.stats.stamps.mark', $artistRef),
        ];
    }

    // トップの Stamps タブ用：公式の Database に曲が無く、マイページで作られた同じ名前のアーティストと結び付いた参加アーティストの、
    // 聴いた曲の数（setlists で聴いた曲を曲名でユーザーの曲に結び付ける）と全曲数
    private function linkedStampBookSongStats(): array
    {
        $artistIdsWithDbSongs = DbSong::select('artist_id')->distinct()->pluck('artist_id')->flip();
        $playedSlSongIds = [];
        foreach (SlSetlist::where('date', '<=', now()->toDateString())->get() as $setlist) {
            foreach (array_merge($setlist->setlist ?? [], $setlist->encore ?? [], $this->flattenFesSongs($setlist->fes_setlist ?? []), $this->flattenFesSongs($setlist->fes_encore ?? [])) as $songData) {
                if (is_numeric($songData['song'] ?? null)) {
                    $playedSlSongIds[(int) $songData['song']] = true;
                }
            }
        }
        $stats = [];
        foreach ($this->getPersonalArtistStats() as $artistStat) {
            $artist = $this->artistById($artistStat['id']);
            if (!$artist || isset($artistIdsWithDbSongs[$artist->id]) || !($userArtist = \App\Support\ArtistLink::userArtistFor($artist))) {
                continue;
            }
            $userTitles = \App\Models\UserSong::where('user_artist_id', $userArtist->id)->pluck('title')->map(fn ($t) => \App\Support\ArtistLink::normalize($t))->flip();
            if ($userTitles->isEmpty()) {
                continue;
            }
            $heardTitles = SlSong::sungBy($artist->id)->get()
                ->filter(fn ($slSong) => isset($playedSlSongIds[$slSong->id]) && isset($userTitles[\App\Support\ArtistLink::normalize($slSong->title)]))
                ->map(fn ($slSong) => \App\Support\ArtistLink::normalize($slSong->title))->unique();
            $heard = $heardTitles->count();
            $total = $userTitles->count();
            // 「演奏曲のみ」：スタンプ帳（linkedUserArtistStampBook）と同じく、聴いた曲と、登録ライブで演奏されたことがある曲を数える
            $everPerformed = $this->everPerformedUserSongIds($userArtist->id);
            $performedTotal = $everPerformed === null ? $total : \App\Models\UserSong::whereIn('id', array_keys($everPerformed))->pluck('title')
                ->map(fn ($t) => \App\Support\ArtistLink::normalize($t))->concat($heardTitles)->unique()->count();
            $stats[] = ['id' => $artist->id, 'name' => $artist->name, 'done_count' => $heard, 'total_count' => $total, 'percentage' => $total > 0 ? round($heard / $total * 100, 1) : 0,
                'performed_total' => $performedTotal, 'performed_percentage' => $performedTotal > 0 ? round($heard / $performedTotal * 100, 1) : 0];
        }

        return $stats;
    }

    // 公式の Database に曲が無いアーティストのスタンプ帳を、マイページで作られた同じ名前のアーティストの曲で作る。
    // setlists で聴いた曲（SlSong）は曲名でユーザーの曲に結び付ける。演奏されたことがあるかは、そのアーティストの登録ライブで見る
    private function linkedUserArtistStampBook(Artist $artist, \App\Models\UserArtist $userArtist, array $playedNormal, array $playedFes)
    {
        $norm = fn ($title) => \App\Support\ArtistLink::normalize((string) $title);
        $slTitles = SlSong::sungBy($artist->id)->pluck('title', 'id');
        $heardNormal = [];
        $heardFes = [];
        foreach ($slTitles as $slSongId => $title) {
            if (isset($playedNormal[$slSongId])) {
                $heardNormal[$norm($title)] = true;
            }
            if (isset($playedFes[$slSongId])) {
                $heardFes[$norm($title)] = true;
            }
        }

        $everPerformed = $this->everPerformedUserSongIds($userArtist->id);
        $stampFilters = $this->stampDiscographyFilters($userArtist->id, true);
        $performed = $this->performedStats($userArtist->id, true);
        $stamps = \App\Models\UserSong::where('user_artist_id', $userArtist->id)->orderBy('sort_order')->get()
            ->map(function ($song) use ($norm, $heardNormal, $heardFes, $everPerformed, $stampFilters, $performed) {
                $key = $norm($song->title);
                $done = isset($heardNormal[$key]) || isset($heardFes[$key]);
                return [
                    'song_id' => $song->id,
                    'performed_last' => $performed[$song->id]['performed_last'] ?? null,
                    'performed_count' => $performed[$song->id]['performed_count'] ?? 0,
                    'performed_last_title' => $performed[$song->id]['performed_last_title'] ?? '',
                    'performed_most_title' => $performed[$song->id]['performed_most_title'] ?? '',
                    // マイページの曲のページを、2つ目のタブ（自分の参加記録）で開く
                    'song_url' => route('mypage.user_songs.show', ['id' => $song->id, 'tab' => 'mine']),
                    'title' => $song->title,
                    'done' => $done,
                    // 聴いた曲は、ライブで演奏されたことがある
                    'never_performed' => !$done && $everPerformed !== null && !isset($everPerformed[$song->id]),
                    'fes_only' => isset($heardFes[$key]) && !isset($heardNormal[$key]),
                    'hikigatari_only' => false,
                    'filter_keys' => $this->stampFilterKeys($song->id, $stampFilters),
                    // Singles で絞り込んだときは曲名のまま（シングルの表記にしない）。シングルの表記は長押しのバージョンには出す
                'track_titles' => \Illuminate\Support\Arr::except($this->stampTrackTitles($song->id, $stampFilters), 'single'),
                    'versions' => $this->stampVersions($song->id, $stampFilters, $performed[$song->id]['performed_titles'] ?? []),
                    'track_orders' => $this->stampTrackOrders($song->id, $stampFilters),
                ];
            });

        $totalCount = $stamps->count();
        $doneCount = $stamps->where('done', true)->count();
        $percentage = $totalCount > 0 ? round(($doneCount / $totalCount) * 100, 1) : 0;
        $performedCount = $stamps->where('never_performed', false)->count();
        $performedPercentage = $performedCount > 0 ? round(($doneCount / $performedCount) * 100, 1) : 0;

        $stamps = ($yukiId = $this->yukiUserId()) ? \App\Support\StampDeco::withColors($stamps, $yukiId, 'user-' . $userArtist->id) : $stamps;

        return view('stats.stamps', array_merge($this->yukiStampDeco('user-' . $userArtist->id), $this->stampTabArtists($artist->id), compact('artist', 'stamps', 'totalCount', 'doneCount', 'percentage', 'performedCount', 'performedPercentage', 'stampFilters')));
    }
}
