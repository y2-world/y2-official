<?php

namespace App\Http\Controllers;

use App\Models\Artist;
use App\Models\DbSong;
use App\Models\DbConcert;
use App\Models\DbSetlist;
use App\Models\DbSetlistRow;
use Illuminate\Http\Request;

class DbConcertController extends Controller
{
    private const SUMMARY_WITHOUT_DIFFERENCES_TOUR_IDS = [47, 218, 220];

    // 一覧の絞り込み（?type=）→ そこに出すライブの type。1 = Live（ツアーと単発ライブ）、6 = Tours、5 = 単発ライブ、2 = イベント、7 = Fes（イベントのうちフェス）、8 = Others（イベントのうちフェスでないもの）
    // マイページのライブ一覧（UserConcertController）でも同じ ?type= を使う
    public static function listTypes($type): ?array
    {
        return match ((string) $type) {
            '1' => [0, 1],
            '6' => [0],
            '5' => [1],
            '2', '7', '8' => [2],
            default => null,
        };
    }

    // 絞り込みの名前（一覧のプルダウンと同じ）。ライブのページのパンくずに使う。絞り込みなしは Live
    public static function listLabel($type): string
    {
        return match ((string) $type) {
            '6' => 'Tours',
            '5' => '単発ライブ',
            '2' => 'Events',
            '7' => 'Fes',
            '8' => 'Others',
            default => 'Live',
        };
    }

    // 一覧から来たとき（from=type-N）の絞り込みの type。それ以外は null
    public static function fromListType($from): ?string
    {
        return preg_match('/^type-(\d+)$/', (string) $from, $m) && self::listTypes($m[1]) !== null ? $m[1] : null;
    }

    // イベントのフェスのスイッチで絞る：?type=7（Fes）はオン、?type=8（Others）はオフ。ほかは絞らない（null）
    public static function listFes($type): ?bool
    {
        return match ((string) $type) {
            '7' => true,
            '8' => false,
            default => null,
        };
    }

    public function index($artistId)
    {
        $artist = Artist::findOrFail($artistId);
        $type = request()->input('type');

        $liveQuery = DbConcert::where('artist_id', $artistId)->orderBy('date1', 'desc');

        if ($types = self::listTypes($type)) {
            $liveQuery->whereIn('type', $types);
        }
        if (($fes = self::listFes($type)) !== null) {
            $liveQuery->where('fes', $fes);
        }

        $bios = $artist->years;

        $tours = $liveQuery->paginate(10);
        $totalCount = $tours->total();

        if (request()->wantsJson() || request()->ajax()) {
            $html = view('db_concerts._list', compact('tours', 'totalCount', 'type'))->render();
            return response()->json([
                'html' => $html,
                'next_page_url' => $tours->appends(['type' => $type])->nextPageUrl(),
                'current_page' => $tours->currentPage(),
                'last_page' => $tours->lastPage(),
            ]);
        }

        return view('db_concerts.index', compact('tours', 'bios', 'type', 'totalCount', 'artist'));
    }

    // 会場（Venues）。ツアー・ライブのスケジュールに出てくる会場の一覧。?keyword=会場名 のときは、その会場の公演（日付とツアー）の一覧
    public function venues($artistId)
    {
        $artist = Artist::findOrFail($artistId);
        $keyword = trim((string) request()->input('keyword'));
        // 会場ごとの公演はイベントも出す。会場ランキングはツアーと単発ライブだけ（venuePageEntries）
        $entries = DbConcert::venuePageEntries((int) $artistId, null, $keyword !== '');

        if ($keyword !== '') {
            // 前の名前・書き方の違い・ほかのアーティストの会場名で開いたときは、このアーティストの会場名のページへ
            $current = DbConcert::venuePageName($artist->id, $keyword, true);
            if ($current !== null && $current !== $keyword) {
                return redirect()->route('database.venues', [$artist->id, 'keyword' => $current]);
            }
            // 前の名前・書き方の違いの公演もまとめて出す（今の会場名で）
            $performances = self::venueShows($keyword, $entries)->reverse()->values();

            return view('db_concerts.venue', compact('artist', 'keyword', 'performances'));
        }

        // 公演の多い順、同じ数なら最後の公演の新しい順
        $venues = $entries->groupBy('venue')
            ->map(fn ($rows, $venue) => (object) ['venue' => $venue, 'count' => $rows->count(), 'last' => $rows->max('date')])
            ->sort(fn ($a, $b) => [$b->count, $b->last] <=> [$a->count, $a->last])
            ->values();

        return view('db_concerts.venues', compact('artist', 'venues'));
    }

    // 全アーティストの会場（/database/venues）。アーティストごとの会場ページと同じく、ツアーと単発ライブだけ
    public function allVenues()
    {
        $keyword = trim((string) request()->input('keyword'));
        // 会場ごとの公演はイベントも出す。会場ランキングはツアーと単発ライブだけ
        $entries = DbConcert::venuePageEntries(null, null, $keyword !== '');

        if ($keyword !== '') {
            $current = DbConcert::venuePageName(null, $keyword, true);
            if ($current !== null && $current !== $keyword) {
                return redirect()->route('database.all_venues', ['keyword' => $current]);
            }
            $performances = self::venueShows($keyword, $entries)->reverse()->values();
            $artist = null;

            return view('db_concerts.venue', compact('artist', 'keyword', 'performances'));
        }

        $venues = $entries->groupBy('venue')
            ->map(fn ($rows, $venue) => (object) ['venue' => $venue, 'count' => $rows->count(), 'last' => $rows->max('date')])
            ->sort(fn ($a, $b) => [$b->count, $b->last] <=> [$a->count, $a->last])
            ->values();
        $artist = null;

        return view('db_concerts.venues', compact('artist', 'venues'));
    }

    // 1つの会場の公演（古い順）。url はその公演のパターンを開くリンクで、Previous/Next が同じ会場の前後の公演になるよう
    // from=venue・会場名・公演日（show）を付ける。公演日に当たるパターンが無ければ、ライブのページの頭
    private static function venueShows(string $venue, \Illuminate\Support\Collection $entries): \Illuminate\Support\Collection
    {
        // 同じ日の昼・夜などは、スケジュールに書いてある順
        $shows = $entries->where('venue', $venue)
            ->map(fn ($entry, $index) => $entry + ['index' => $index])
            ->sort(fn ($a, $b) => [$a['date'], $a['index']] <=> [$b['date'], $b['index']])
            ->values();
        $setlists = DbSetlist::whereIn('tour_id', $shows->pluck('concert.id')->unique()->all())
            ->orderBy('row')->orderBy('order_no')->get();
        $patternOf = [];
        foreach (\App\Support\PatternShows::of($setlists) as $patternId => $keys) {
            foreach ($keys as $key) {
                $patternOf[$key] ??= $patternId;
            }
        }

        return $shows->map(function ($show) use ($venue, $patternOf) {
            $patternId = $patternOf[$show['concert']->id . '|' . $show['key']] ?? null;
            $query = ['view' => 'standard', 'from' => 'venue', 'venue' => $venue, 'show' => $show['key']]
                + ($patternId ? ['pattern' => 'setlist-pattern-' . $patternId] : []);

            // 旧会場名：スケジュールの会場名が今の名前と違うとき（注記・空白・全角半角だけの違いは出さない）
            $name = trim(preg_replace('/《[^》]*》|<[^>]*>|＜[^＞]*＞/u', '', $show['name']));
            $old = \App\Models\VenueAlias::key($name) !== \App\Models\VenueAlias::key($venue) ? $name : null;

            return $show + ['old' => $old, 'url' => route('live.show', $show['concert']->id) . '?' . http_build_query($query)];
        });
    }

    // イベント全体のページ：同じ名前のイベントのライブ（アーティストごと）を、日付・会場ごとに出演順で並べる。出演者からそのアーティストのライブへ
    public function event($id)
    {
        $concert = DbConcert::with('artist')->findOrFail($id);
        abort_unless((int) $concert->type === 2, 404);
        $groups = \App\Support\FesLineup::groups($concert);
        $dates = collect($groups)->pluck('date');
        // 行（アーティストか、タブのパターン）ごとのセトリ（アコーディオンで出す）。どのパターンを出すかは FesLineup::groups の patternIds
        $patterns = DbSetlist::whereIn('id', collect($groups)->flatMap(fn ($group) => collect($group['concerts'])->flatMap(fn ($row) => $row['patternIds'])))
            ->orderBy('row')->orderBy('order_no')->get()->keyBy('id');
        $setlistsFor = fn (array $row) => collect($row['patternIds'])->map(fn ($id) => $patterns->get($id))->filter()
            ->filter(fn ($model) => !empty($model->setlist) || !empty($model->encore))->values();
        // 会場が1つだけなら、会場はタイトルの下（ライブのページと同じ）。2つ以上なら日付のあとに
        $venues = collect($groups)->pluck('venue')->filter()->unique()->values();

        return view('db_concerts.event', [
            'concert' => $concert,
            'groups' => $groups,
            'firstDate' => $dates->first(),
            'lastDate' => $dates->last(),
            'setlistsFor' => $setlistsFor,
            'singleVenue' => $venues->count() === 1 ? $venues->first() : null,
            'songs' => DbSong::orderBy('sort_order', 'asc')->get(),
        ]);
    }

    // 年号だけ違うライブのシリーズ（ROCK IN JAPAN FESTIVAL 2008 / 2009 など）。回ごとに1行、古い順
    public function series($id)
    {
        $concert = DbConcert::with('artist')->findOrFail($id);
        $rows = \App\Support\LiveSeries::dbRows($concert);
        abort_if($rows->isEmpty(), 404);
        $event = (int) $concert->type === 2 && $concert->fes;

        return view('db_concerts.series', [
            'name' => \App\Support\LiveSeries::name($rows),
            'rows' => $rows,
            'seriesId' => $concert->id,
            // Stats のアイコンは、Stats を出せるシリーズだけ（フェスは、2回以上出たアーティストがいるときだけ）
            'hasStats' => \App\Support\LiveSeries::hasStats($rows, $event),
            // フェスはアーティストを問わないシリーズなので、パンくずにアーティストを出さない
            'artist' => $event ? null : $concert->artist,
        ]);
    }

    // シリーズの Stats（Database の Stats と同じ項目のうち、シリーズで意味のあるもの。LiveSeries::dbStats）
    public function seriesStats(Request $request, $id)
    {
        $concert = DbConcert::with('artist')->findOrFail($id);
        $rows = \App\Support\LiveSeries::dbRows($concert);
        abort_if($rows->isEmpty(), 404);
        $event = (int) $concert->type === 2 && $concert->fes;
        // フェスは、アーティストをタブで選んで、そのアーティストの出演分だけで数える（2回以上出たアーティストだけ。?artist= 、無ければ回の多いアーティスト）
        $artistTabs = [];
        $artistPanels = [];
        $statsRows = $rows;
        if ($event) {
            $artists = \App\Support\LiveSeries::eventArtists($rows);
            $selected = isset($artists[(int) $request->query('artist')]) ? (int) $request->query('artist') : array_key_first($artists);
            $tabsFor = fn ($current) => collect($artists)->map(fn ($artistName, $artistId) => [
                'id' => $artistId, 'name' => $artistName, 'url' => route('database.series.stats', [$concert->id, 'artist' => $artistId]), 'current' => $artistId === $current,
            ])->values()->all();
            $artistTabs = $tabsFor($selected);
            $statsRows = $selected ? \App\Support\LiveSeries::rowsForArtist($rows, $selected) : collect();
            // ほかのアーティストの中身も最初から作っておき、タブを押したら読み込まずに切り替える（曲のページのタブと同じ）。Stats を出せないアーティストは普通に開く
            foreach (array_keys($artists) as $artistId) {
                if ($artistId !== $selected && ($artistStats = \App\Support\LiveSeries::dbStats(\App\Support\LiveSeries::rowsForArtist($rows, $artistId))) !== null) {
                    $artistPanels[$artistId] = ['stats' => $artistStats, 'artistTabs' => $tabsFor($artistId)];
                }
            }
        }
        $stats = $statsRows->isEmpty() ? null : \App\Support\LiveSeries::dbStats($statsRows);
        // Stats を出せないシリーズ（プルダウンからほかのシリーズを選んだときなど）は、シリーズのページへ
        if ($stats === null) {
            return redirect()->route('database.series', $concert->id);
        }

        // プルダウンのほかのシリーズ（Stats を出せるシリーズだけ）。いま開いているシリーズを選んだ状態にする
        $seriesIds = $rows->pluck('ids')->flatten()->all();
        $tabSeries = \App\Support\LiveSeries::allSeries()->where('hasStats', true)->map(fn ($series) => $series + [
            'url' => route('database.series.stats', $series['id']),
            'current' => in_array($series['id'], $seriesIds),
        ]);

        return view('db_concerts.series_stats', [
            'name' => \App\Support\LiveSeries::name($rows),
            'seriesId' => $concert->id,
            'tabSeries' => $tabSeries,
            'artistTabs' => $artistTabs,
            'artistPanels' => $artistPanels,
            'stats' => $stats,
            'artist' => $event ? null : $concert->artist,
        ]);
    }

    public function show(Request $request, $id)
    {
        $tours = DbConcert::findOrFail($id);
        $artist = $tours->artist;

        // 一覧ページ（type別に絞り込まれたタブ）から来た場合、Previous/Nextの移動範囲を
        // その一覧と同じtype（ツアー/イベント）内に絞り込む。
        // 該当しない・指定が無い場合は従来通りアーティスト内の全ライブから前後に移動する。
        $from = $request->query('from');
        $tab = $request->query('tab');
        // 曲のページ（database/songs）から来た場合（from=song-{曲ID}）は、その曲を演奏したライブの中だけで前後に移動する
        $songTourIds = null;
        if (preg_match('/^song-(\d+)$/', (string) $from, $m) && ($fromSong = DbSong::find($m[1]))) {
            $songTourIds = $fromSong->performedTourSetlists()->pluck('tour_id')->unique()->values()->all();
        }
        // from=type-{一覧の type}：その一覧と同じ範囲（Live ならツアーと単発ライブ）。from=type は前からのリンク用で、開いたライブと同じ type
        $listTypes = preg_match('/^type-(\d+)$/', (string) $from, $m) ? self::listTypes($m[1]) : null;
        $listFes = isset($m[1]) && $listTypes !== null ? self::listFes($m[1]) : null;
        $scopeQuery = function ($query) use ($from, $tours, $songTourIds, $listTypes, $listFes) {
            if ($listTypes !== null) {
                $query->whereIn('type', $listTypes);
                if ($listFes !== null) {
                    $query->where('fes', $listFes);
                }
            } elseif ($from === 'type') {
                $query->where('type', $tours->type);
            } elseif ($songTourIds !== null) {
                $query->whereIn('id', $songTourIds);
            }
            return $query;
        };
        $songs = DbSong::orderBy('sort_order', 'asc')->get();
        $tourSetlists = DbSetlist::where('tour_id', $id)->orderBy('order_no', 'asc')->get();
        // タブのパターン（共演コーナーなど、同じ公演の一部）は本編と分けて別のタブに出す。Summary は本編だけで作る
        ['main' => $tourSetlists, 'tabs' => $setlistTabs, 'mainPosition' => $setlistMainPosition, 'positions' => $setlistPatternPositions] = DbSetlist::splitTabs($tourSetlists);

        // Summaryテキスト表示（tab=summary）で、各rowを「Row 1」のような機械的な
        // 番号ではなく、そのrowに設定されたグループ名（例: 「ホール・アリーナ公演」）
        // で見出しを付けるための、row => タイトル一覧（重複除去、登場順）のマップ。
        // 同じrow内で日替わりの途中からグループタイトルが切り替わることがある
        // （例: tour155のrow1が「アリーナ公演」→「ドーム・スタジアム公演」）ため、
        // そのrowで使われている全タイトルを保持する（表示側で1件なら単独見出し、
        // 複数件ならすべて列挙する）。
        $summaryRowTitles = DbSetlistRow::where('tour_id', $id)
            ->orderBy('order_no')
            ->get()
            ->groupBy('row')
            ->map(fn ($rows) => $rows->pluck('title')->unique()->values());

        // Summary（マイページのライブのページと共通）
        ['setlistSummaries' => $setlistSummaries, 'summaryRows' => $summaryRows, 'summaryPickedPatterns' => $summaryPickedPatterns]
            = \App\Support\SetlistSummaries::build($tourSetlists, $songs, in_array((int) $tours->id, self::SUMMARY_WITHOUT_DIFFERENCES_TOUR_IDS, true));

        $previousQuery = $scopeQuery(DbConcert::where('artist_id', $tours->artist_id)
            ->where(function ($q) use ($tours) {
                $q->where('date1', '<', $tours->date1)
                  ->orWhere(function ($q2) use ($tours) {
                      $q2->where('date1', $tours->date1)->where('id', '<', $tours->id);
                  });
            }))->orderBy('date1', 'desc')->orderBy('id', 'desc');
        $nextQuery = $scopeQuery(DbConcert::where('artist_id', $tours->artist_id)
            ->where(function ($q) use ($tours) {
                $q->where('date1', '>', $tours->date1)
                  ->orWhere(function ($q2) use ($tours) {
                      $q2->where('date1', $tours->date1)->where('id', '>', $tours->id);
                  });
            }))->orderBy('date1')->orderBy('id');

        // Previous/NextはSummaryの有無に関係なく、隣のライブに移動する
        $previous = $previousQuery->first();
        $next = $nextQuery->first();

        // 会場のページから来たとき（from=venue）は、同じ会場の前後の公演（同じツアーのほかの日も）へ
        $previousUrl = $nextUrl = null;
        if ($from === 'venue' && ($venue = (string) $request->query('venue')) !== '') {
            $venueShows = self::venueShows($venue, DbConcert::venuePageEntries((int) $tours->artist_id, null, true));
            $index = $venueShows->search(fn ($show) => $show['concert']->id === $tours->id && $show['key'] === (string) $request->query('show'));
            if ($index === false) {
                $index = $venueShows->search(fn ($show) => $show['concert']->id === $tours->id);
            }
            if ($index !== false) {
                $previous = $next = null;
                $previousUrl = $venueShows[$index - 1]['url'] ?? null;
                $nextUrl = $venueShows[$index + 1]['url'] ?? null;
            }
        }

        // シリーズのページから来たとき（from=series）は、シリーズの前後の回へ（回のリンクと同じ先。フェスで2組以上出ていればイベントのページ）
        if ($from === 'series') {
            $seriesRows = \App\Support\LiveSeries::dbRows($tours)->values();
            $index = $seriesRows->search(fn ($row) => in_array((int) $tours->id, $row['ids'], true));
            if ($index !== false) {
                $withFrom = fn ($row) => $row ? $row['url'] . (str_contains($row['url'], '?') ? '&' : '?') . 'from=series' : null;
                $previous = $next = null;
                $previousUrl = $withFrom($seriesRows[$index - 1] ?? null);
                $nextUrl = $withFrom($seriesRows[$index + 1] ?? null);
            }
        }

        // Summaryを見ながらPrevious/Nextで移動している間は、Summaryの無いライブを通っても
        // その先のライブでSummaryに戻れるよう、Summaryで見ている状態（?tab=summary）を引き継ぐ。
        // Summaryの無いライブ自体は通常の表示で開く（Summaryで開くと中身が無いため）
        $summaryMode = $tab === 'summary';
        if ($summaryMode && $setlistSummaries->isEmpty()) {
            $tab = null;
        }

        // Analyze・Timeline のタブ：アーティストの stats と同じ決まりで、このライブの stats と発売年の年表（参加記録の人ごとのものは無し）。
        // これがあると、Summary も別の表示ではなく Setlists の右隣のタブになる（?tab=summary はそのタブを開く）
        // 名義の曲が無いソロプロジェクト（桜井和寿など）のライブは、帰属するバンドの記録で見る（参加記録の Analyze と同じ）
        $statsArtistId = (int) $tours->artist_id;
        $bandId = Artist::whereKey($statsArtistId)->value('band_artist_id');
        if ($bandId && !DbSong::where('artist_id', $statsArtistId)->exists()) {
            $statsArtistId = (int) $bandId;
        }
        $liveTopics = new \App\Support\ArtistTopics($statsArtistId);
        $liveStats = $liveTopics->tourStats((int) $tours->id) + ['firstHeard' => [], 'welcomeBack' => []];
        // Yet to Hear：このライブで演奏された曲のうち、Yuki がまだ生で聴いていない曲（Yuki's Stats の Yet to Hear と同じ決まり）。
        // このページでは、最後に演奏されたライブ（Last Performed）の日付の新しい順（同じ日はもとの並び）
        $statsArtist = Artist::find($statsArtistId);
        $yetToHear = $statsArtist
            ? $liveTopics->tourNotYetHeard((int) $tours->id, app(StatsController::class)->yukiHeard($statsArtist, \App\Models\SlSetlist::where('date', '<=', now()->toDateString())->get())['heard'])
            : [];
        uksort($yetToHear, fn ($a, $b) => [(string) ($yetToHear[$b]['last']['date'] ?? ''), $a] <=> [(string) ($yetToHear[$a]['last']['date'] ?? ''), $b]);
        // Analyze の General のタブ（ライブの stats）には Yet to Hear を出さない。Personal のタブ（ログインしている人だけ）に参戦歴と一緒に出す
        $liveStats['yetToHear'] = [];
        $personalStats = null;
        if ($viewer = auth('external')->user()) {
            // 参戦歴：このライブの、ログインしている人の参加記録（参加予定も）。参加日の順
            $mine = \App\Models\ExternalUserAttendance::where('external_user_id', $viewer->id)
                ->where(fn ($q) => $q->where('db_concert_id', $tours->id)->orWhereHas('dbSetlist', fn ($s) => $s->where('tour_id', $tours->id)))
                ->orderBy('attended_date')->orderBy('id')->get();
            // Yet to Hear：Yuki は今までどおり Yuki's Setlists の記録、ほかの人はその人の参加記録で（My Statistics の Yet to Hear と同じ決まり）
            if ($viewer->is_yuki) {
                $personalYet = $yetToHear;
            } else {
                $heard = \App\Support\ArtistTopics::heardFromAttendances($viewer->attendances()->with('dbSetlist.tour')
                    ->whereHas('dbSetlist.tour', fn ($q) => $q->ofSongArtist($statsArtistId))->get());
                $personalYet = $liveTopics->tourNotYetHeard((int) $tours->id, $heard);
                uksort($personalYet, fn ($a, $b) => [(string) ($personalYet[$b]['last']['date'] ?? ''), $a] <=> [(string) ($personalYet[$a]['last']['date'] ?? ''), $b]);
            }
            // 参戦歴：Yuki は Yuki's Setlists の公演（Yuki の参加の記録はそちら）、ほかの人はマイページの参加記録
            // 会場は、自分がその会場に行った記録へ：参加記録の一覧を会場だけで絞ったもの（アーティストは絞らない。Yuki の一覧は Yuki's Setlists の全公演）
            $venueUrl = fn ($venue) => trim((string) $venue) === '' ? null : route('mypage.attendances.index', ['venue' => trim((string) $venue)]);
            $attendanceRows = $viewer->is_yuki
                ? \App\Support\YukiSetlistCandidates::setlistsFor($tours)->map(fn ($setlist) => [
                    'date' => date('Y.m.d', strtotime((string) $setlist->date)),
                    'venue' => trim((string) $setlist->venue),
                    'venueUrl' => $venueUrl(trim((string) $setlist->venue)),
                    'planned' => substr((string) $setlist->date, 0, 10) > now()->toDateString(),
                    'url' => route('setlists.show', $setlist->id),
                ])->all()
                : $mine->map(fn ($a) => [
                    'date' => $a->attended_date?->format('Y.m.d'),
                    'venue' => $a->venue,
                    'venueUrl' => $venueUrl((string) $a->venue),
                    'planned' => $a->is_upcoming_plan,
                    'url' => route('mypage.attendances.show', $a),
                ])->all();
            $personalStats = [
                'attendances' => $attendanceRows,
                'yetToHear' => array_values($personalYet),
            ];
        }

        // フェス・イベント：同じ名前のライブを持っているほかのアーティスト（参加アーティスト）
        $fesLineup = \App\Support\FesLineup::for($tours);
        // タイトルからイベントのページへのリンクは、2組以上が出ているイベントだけ（イベントの編集画面と同じ。混合フェスは出さない）
        $eventLinked = (int) $tours->type === 2 && !($tours->is_guest && blank($tours->guest_of)) && \App\Support\FesLineup::members($tours)->count() >= 2;
        // このライブのボタン（アーティストとタブ）の並び：イベントの出演順（最初に出た日）が入っていればその順
        $firstDate = collect($tours->parseScheduleEntries())->pluck('date')->filter()->map(fn ($d) => substr((string) $d, 0, 10))->sort()->first();
        // フェス・イベントで同じ日の別々の出番（オープニングと本編など）があれば、本編のパターンもアーティスト名のボタンに1つずつ分ける（Summary などは今までどおり $tourSetlists で作る）
        $setlistMainHidden = false;
        if ((int) $tours->type === 2 && ($tours->fes || $tours->is_guest)) {
            $separated = DbSetlist::separateSameDayMains(['main' => $tourSetlists, 'tabs' => $setlistTabs, 'mainPosition' => $setlistMainPosition, 'positions' => $setlistPatternPositions], $tours->stageName());
            if ($separated['main']->isEmpty() && $tourSetlists->isNotEmpty()) {
                $setlistTabs = $separated['tabs'];
                $setlistMainHidden = true;
            }
        }
        $setlistButtonOrder = \App\Support\FesLineup::buttonOrder(
            \App\Support\FesLineup::positions(\App\Support\FesLineup::key($tours->title)), (int) $tours->id, $firstDate,
            $setlistTabs->mapWithKeys(fn ($tab) => [(int) $tab['setlists']->first()->id => $tab['position']])->all(), $setlistMainPosition);

        return view('db_concerts.show', compact('songs', 'previous', 'next', 'previousUrl', 'nextUrl', 'summaryMode', 'tours', 'tourSetlists', 'artist', 'setlistSummaries', 'summaryRows', 'from', 'tab', 'summaryRowTitles', 'summaryPickedPatterns', 'liveStats', 'fesLineup', 'setlistTabs', 'setlistMainPosition', 'setlistButtonOrder', 'eventLinked', 'setlistMainHidden', 'personalStats'));
    }
}
