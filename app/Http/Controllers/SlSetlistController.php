<?php

namespace App\Http\Controllers;

use App\Models\Artist;
use App\Models\SlSetlist;
use App\Models\SlSong;
use Illuminate\Http\Request;

class SlSetlistController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $type = request()->input('type');
        $today = now()->toDateString();

        // これからのライブ（今日以降）
        $upcomingQuery = SlSetlist::where('date', '>=', $today)->chronological();

        if ($type === '1') {
            $upcomingQuery->where('fes', 0);
        } elseif ($type === '2') {
            $upcomingQuery->whereIn('fes', [1, 2]);
        }

        \App\Support\YukiSetlistRows::filterPosted($upcomingQuery);
        $upcomingSetlists = $upcomingQuery->with('artist')->get();
        $upcomingTotalCount = $upcomingSetlists->count();

        // 今までのライブ（今日より前）
        // 並び順（表示設定のメニュー。?order=old で古い順。ふだんは新しい順）
        $order = request('order') === 'old' ? 'old' : 'new';
        $pastQuery = SlSetlist::where('date', '<', $today)->chronological($order === 'old' ? 'asc' : 'desc');

        if ($type === '1') {
            $pastQuery->where('fes', 0);
        } elseif ($type === '2') {
            $pastQuery->whereIn('fes', [1, 2]);
        }

        \App\Support\YukiSetlistRows::filterPosted($pastQuery);
        $pastSetlists = $pastQuery->with('artist')->paginate(10)->withQueryString();
        $pastTotalCount = $pastSetlists->total();

        // アーティスト選択は Live（単独ライブで見た）/ Fes（フェスでだけ見た）に分ける
        $artistGroups = \App\Support\SetlistArtistGroups::groups();
        $artists = $artistGroups['Live']->merge($artistGroups['Fes']);
        $allArtists = $artists;

        // Setlistから年のリストを取得
        $years = SlSetlist::select('year')
            ->whereNotNull('year')
            ->distinct()
            ->orderBy('year', 'asc')
            ->pluck('year')
            ->map(function ($year) {
                return (object)['year' => $year];
            });

        // AJAXリクエストの場合はJSON形式で返す（過去のライブのみページネーション対応）
        if (request()->wantsJson() || request()->ajax()) {
            $html = view('sl_setlists._list', [
                'setlists' => $pastSetlists,
                'totalCount' => $pastTotalCount,
                'type' => $type,
                'order' => $order,
            ])->render();
            return response()->json([
                'html' => $html,
                'next_page_url' => $pastSetlists->nextPageUrl(),
                'current_page' => $pastSetlists->currentPage(),
                'last_page' => $pastSetlists->lastPage(),
            ]);
        }

        // 検索候補を取得（曲名 + アーティスト名）
        $suggestions = \App\Models\SlSong::query()
            ->leftJoin('artists', 'artists.id', '=', 'sl_songs.artist_id')
            ->orderBy('sl_songs.title', 'asc')
            ->get([
                'sl_songs.id as id',
                'sl_songs.title as title',
                'artists.name as artist_name',
            ])
            ->map(function ($row) {
                return [
                    'id' => $row->id,
                    'title' => $row->title,
                    'artist_name' => $row->artist_name ?? '',
                ];
            })
            ->toArray();

        // ビューにデータを渡して表示する
        return view('sl_setlists.index', compact('artists', 'allArtists', 'artistGroups', 'upcomingSetlists', 'pastSetlists', 'upcomingTotalCount', 'pastTotalCount', 'years', 'type', 'suggestions', 'order'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    // カバー写真を足す・替える・外す（Yuki 本人だけ）。写真は Yuki の投稿と共用：同じ日の Yuki の投稿（フェスは出演者ごとの投稿すべて）にも同じ写真を付ける
    public function updateCover(Request $request, $id)
    {
        $user = \Illuminate\Support\Facades\Auth::guard('external')->user();
        abort_unless($user?->is_yuki, 403);
        $setlist = SlSetlist::findOrFail($id);
        $request->validate([
            'cover_image' => ['nullable', 'image', 'max:5120'],
            'remove_cover_image' => ['nullable', 'boolean'],
        ], [
            'cover_image.image' => 'カバー写真には画像を選択してください。',
            'cover_image.max' => 'カバー写真は 5MB までです。',
        ]);

        if ($request->hasFile('cover_image')) {
            // 投稿のカバー写真と同じ置き場所（Cloudinary。ULID でファイル名の重なりを避ける）
            $path = $request->file('cover_image')->storeAs('attendance-covers', (string) str()->ulid(), 'cloudinary');
            $cover = \Illuminate\Support\Facades\Storage::disk('cloudinary')->url($path);
        } elseif ($request->boolean('remove_cover_image')) {
            $cover = null;
        } else {
            return back();
        }

        // この公演の記録の Yuki の投稿にも同じ写真を（同じ日でも別の公演の投稿は替えない）
        $setlist->update(['cover_image_url' => $cover]);
        $attendanceIds = \App\Support\YukiSetlistCandidates::attendancesOf($setlist, $user)->pluck('id');
        if ($attendanceIds->isNotEmpty()) {
            \App\Models\ExternalUserAttendance::whereIn('id', $attendanceIds)->update(['cover_image_url' => $cover]);
        }

        $message = $cover ? 'カバー写真を保存しました。' : 'カバー写真を削除しました。';
        // 公演のページの窓からは画面を移らずに送る（写真を選んだ画面を履歴に残さない）。読み直したページでお知らせを出す
        if ($request->expectsJson()) {
            session()->flash('success', $message);

            return response()->json(['ok' => true]);
        }

        return back()->with('success', $message);
    }

    public function show(Request $request, $id)
    {
        // メモリリミットを増やす
        ini_set('memory_limit', '256M');

        $setlists = SlSetlist::with('artist')->findOrFail($id);
        $artists = Artist::orderBy('id', 'asc')
        ->get(['id', 'name']); // 必要なカラムのみ取得

        // 年別ページ・アーティストページ・会場検索結果のどれから来たかを ?from= で引き継ぎ、
        // Previous/Nextの移動範囲をその一覧と同じ範囲（年内 / アーティスト内 / 同一会場内）に絞り込む。
        // 該当しない・指定が無い場合は従来通り全セットリスト中で前後に移動する。
        $from = $request->query('from');
        // 曲のページから来た場合は、その曲を演奏したセットリストの中だけで前後に移動する
        // （setlists/songs からは from=slsong-{曲ID}、database/songs の Yuki's Live Attendances からは from=song-{曲ID}）
        $songSetlistIds = null;
        if (preg_match('/^slsong-(\d+)$/', (string) $from, $m) && ($fromSong = \App\Models\SlSong::find($m[1]))) {
            $songSetlistIds = $fromSong->performedSetlists()->pluck('id')->all();
        } elseif (preg_match('/^song-(\d+)$/', (string) $from, $m) && ($fromSong = \App\Models\DbSong::find($m[1]))) {
            $songSetlistIds = $fromSong->performedSlSetlists()->pluck('id')->all();
        }
        // アーティストのページから来た場合（from=artist-{アーティストID}）は、そのページの一覧と同じく、フェスの出演も含めて前後に移動する
        $fromArtistId = preg_match('/^artist-(\d+)$/', (string) $from, $m) ? $m[1] : null;
        $scopeQuery = function ($query) use ($from, $setlists, $songSetlistIds, $fromArtistId) {
            if ($songSetlistIds !== null) {
                $query->whereIn('id', $songSetlistIds);
            } elseif ($fromArtistId !== null) {
                $query->where(function ($q) use ($fromArtistId) {
                    $q->where('artist_id', $fromArtistId)
                        ->orWhereRaw(\App\Support\Performers::containsSql('fes_setlist'), [$fromArtistId, $fromArtistId])
                        ->orWhereRaw(\App\Support\Performers::containsSql('fes_encore'), [$fromArtistId, $fromArtistId]);
                });
            } elseif ($from === 'year') {
                $query->where('year', $setlists->year);
            } elseif ($from === 'artist' && $setlists->artist_id) {
                $query->where('artist_id', $setlists->artist_id);
            } elseif ($from === 'venue' && $setlists->venue) {
                $query->where('venue', $setlists->venue);
            }
            return $query;
        };

        // 前・次は一覧と同じ並び（日付、同じ日はメモの時刻、登録した順。SlSetlist::chronological）
        $orderedIds = $scopeQuery(SlSetlist::query())->chronological()->pluck('id')->values();
        $position = $orderedIds->search($setlists->id);
        $previous = $position !== false && $position > 0 ? SlSetlist::find($orderedIds[$position - 1]) : null;
        $next = $position !== false && $position + 1 < $orderedIds->count() ? SlSetlist::find($orderedIds[$position + 1]) : null;

        $liveStatsByArtist = $this->liveStats($setlists);

        // タイトルのリンク先（Database のライブ）。フェスでも、ソロプロジェクトのアーティスト（桜井和寿など）が出ていて
        // その日に Database でそのアーティストのライブが1つだけあれば、そのライブへ
        $titleConcertId = $setlists->db_concert_id ?: ($this->soloConcertIdFor($setlists) ?: $this->fesConcertIdFor($setlists));

        return view('sl_setlists.show', compact('artists', 'setlists', 'previous', 'next', 'from', 'liveStatsByArtist', 'titleConcertId'));
    }

    // Yuki's Setlists の曲のまま（Database の曲に置き換えずに）の、そのアーティストの「聴いた公演」の一覧（ArtistTopics の $heard の形）。
    // そのアーティストのライブの曲と、フェスでそのアーティストが出たステージの曲
    private function slHeard(Artist $artist, $setlists): array
    {
        $heard = [];
        foreach ($setlists as $setlist) {
            $items = (int) $setlist->artist_id === (int) $artist->id ? array_merge($setlist->setlist ?? [], $setlist->encore ?? []) : [];
            if ($setlist->fes) {
                foreach (array_merge((array) ($setlist->fes_setlist ?? []), (array) ($setlist->fes_encore ?? [])) as $block) {
                    // 2人以上で歌ったステージ（co_artists）は、歌った人それぞれのステージ
                    if (($block['type'] ?? 'song') === 'block' && \App\Support\Performers::has($block, $artist->id)) {
                        $items = array_merge($items, (array) ($block['songs'] ?? []));
                    }
                }
            }
            $songIds = array_values(array_map('intval', array_filter(array_column($items, 'song'), 'is_numeric')));
            if ($songIds) {
                $heard[] = ['date' => substr((string) $setlist->date, 0, 10), 'title' => $setlist->title, 'url' => route('setlists.show', $setlist->id),
                    'song_ids' => $songIds, 'titles' => \App\Support\ArtistTopics::versionTitles($items), 'sl_setlist_id' => $setlist->id];
            }
        }

        return $heard;
    }

    // フェス：その日を含む、同じ名前（FesLineup::key の比べ方）の Database のライブ。
    // 同じフェスはアーティストごとに別のライブなので、出演したアーティストのライブ（出た順の最初）、無ければ id のいちばん小さいもの
    private function fesConcertIdFor(SlSetlist $setlist): ?int
    {
        if (!$setlist->fes || $setlist->date === null || blank($setlist->title)) {
            return null;
        }
        $date = substr((string) $setlist->date, 0, 10);
        $key = \App\Support\FesLineup::key($setlist->title);
        $concerts = \App\Models\DbConcert::whereDate('date1', '<=', $date)
            ->where(fn ($q) => $q->whereDate('date2', '>=', $date)->orWhere(fn ($q2) => $q2->whereNull('date2')->whereDate('date1', $date)))
            ->orderBy('id')->get(['id', 'artist_id', 'title'])
            ->filter(fn ($concert) => \App\Support\FesLineup::key($concert->title) === $key)->values();
        if ($concerts->isEmpty()) {
            return null;
        }
        $performerIds = collect(array_merge((array) ($setlist->fes_setlist ?? []), (array) ($setlist->fes_encore ?? [])))
            ->flatMap(fn ($item) => \App\Support\Performers::ids($item))->unique()->values();
        $byPerformer = $performerIds->map(fn ($id) => $concerts->firstWhere('artist_id', (int) $id))->filter()->first();

        return (int) ($byPerformer ?? $concerts->first())->id;
    }

    private function soloConcertIdFor(SlSetlist $setlist): ?int
    {
        if (!$setlist->fes || $setlist->date === null) {
            return null;
        }
        $date = substr((string) $setlist->date, 0, 10);
        $artistIds = collect(array_merge((array) ($setlist->fes_setlist ?? []), (array) ($setlist->fes_encore ?? [])))
            ->flatMap(fn ($item) => \App\Support\Performers::ids($item))->unique()->all();
        $soloIds = Artist::whereIn('id', $artistIds)->whereNotNull('band_artist_id')->pluck('id')->all();
        if (!$soloIds) {
            return null;
        }
        $ids = \App\Models\DbConcert::whereIn('artist_id', $soloIds)
            ->whereDate('date1', '<=', $date)
            ->where(fn ($q) => $q->whereDate('date2', '>=', $date)->orWhere(fn ($q2) => $q2->whereNull('date2')->whereDate('date1', $date)))
            ->pluck('id');

        // 1つに決まるときだけ
        return $ids->count() === 1 ? (int) $ids->first() : null;
    }

    // セトリの下の、その公演の stats（初めて聴いた曲・久しぶりに聴いた曲・久しぶりに演奏された曲・初披露の曲）。Yuki の参加記録（Yuki's Setlists）で見る。
    // アーティストごと（フェスは出演したアーティストごと）。[['artist' => Artist, 'stats' => ArtistTopics::attendanceSummary, 'songUrl', 'tourUrl'], ...]。
    // 「このツアー」は、その日を含む Database のそのアーティスト（組になっているアーティストを含む）のライブ
    // Yuki's Setlists の公演の投稿（参加記録のページ）でも、その出演者の分を使う
    // まとめて何公演も計算するとき（ベルのお知らせ）だけ、アーティストごとの集計を覚えて使い回す。
    // 1公演ずつだと、そのアーティストの全公演の集計（yukiHeard）を毎回やり直していて、ベルの計算に数十秒かかっていた（2026-12-27）
    private static ?array $memo = null;

    public static function withMemo(callable $callback)
    {
        $previous = static::$memo;
        static::$memo ??= [];
        try {
            return $callback();
        } finally {
            static::$memo = $previous;
        }
    }

    private static function memo(string $key, callable $compute)
    {
        if (static::$memo === null) {
            return $compute();
        }
        if (!array_key_exists($key, static::$memo)) {
            static::$memo[$key] = $compute();
        }

        return static::$memo[$key];
    }

    public function liveStats(SlSetlist $setlist): array
    {
        if ($setlist->date === null || substr((string) $setlist->date, 0, 10) > now()->toDateString()) {
            return [];
        }
        // フェスはステージ（ブロック）と、曲ごとに付けたアーティスト。出た順
        $artistIds = $setlist->fes
            ? collect(array_merge((array) ($setlist->fes_setlist ?? []), (array) ($setlist->fes_encore ?? [])))
                // 2人以上で歌ったところは、歌った人それぞれ
                ->flatMap(fn ($item) => \App\Support\Performers::ids($item))->unique()->values()->all()
            : array_filter([(int) $setlist->artist_id]);
        $date = substr((string) $setlist->date, 0, 10);
        // 名義の曲が無いソロプロジェクト（桜井和寿など）：その日に Database でそのアーティストのライブがあれば、帰属しているバンドの曲で数える
        $soloConcertOf = fn (Artist $artist) => $artist->band_artist_id && !static::memo('hasSongs:' . $artist->id, fn () => \App\Models\DbSong::where('artist_id', $artist->id)->exists())
            ? \App\Models\DbConcert::where('artist_id', $artist->id)
                ->whereDate('date1', '<=', $date)
                ->where(fn ($q) => $q->whereDate('date2', '>=', $date)->orWhere(fn ($q2) => $q2->whereNull('date2')->whereDate('date1', $date)))
                ->orderByDesc('date1')->first()
            : null;
        $setlistsUntilToday = static::memo('setlistsUntilToday', fn () => SlSetlist::where('date', '<=', now()->toDateString())->get());
        $stats = new StatsController();
        $result = [];
        // フェスはステージに出た順（セットリストのブロックの順）に並べる
        foreach (Artist::whereIn('id', $artistIds)->get()->sortBy(fn ($artist) => array_search($artist->id, $artistIds, true)) as $artist) {
            if ($soloConcert = $soloConcertOf($artist)) {
                $band = Artist::find($artist->band_artist_id);
                ['heard' => $heard, 'topics' => $topics] = static::memo('yukiHeard:' . $band->id, fn () => $stats->yukiHeard($band, $setlistsUntilToday));
                $show = collect($heard)->firstWhere('sl_setlist_id', $setlist->id);
                if ($show) {
                    $show['tour_id'] = $soloConcert->id;
                    $result[] = [
                        'artist' => $artist,
                        'stats' => $topics->attendanceSummary($show, $heard),
                        'songUrl' => fn ($id) => route('songs.show', ['id' => $id, 'tab' => 'mine']),
                        'tourUrl' => fn ($id) => route('live.show', $id),
                        'context' => ['topics' => $topics, 'heard' => $heard, 'show' => $show],
                    ];
                }
                continue;
            }
            // Database に曲が無く、マイページで作ったアーティストとも結び付いていないアーティストは、Yuki's Setlists の曲で
            // 初めて聴いた曲・久しぶりに聴いた曲だけ出す（久しぶりに演奏された曲・初披露の曲は演奏記録が要るので出さない）
            if (!static::memo('hasSongs:' . $artist->id, fn () => \App\Models\DbSong::where('artist_id', $artist->id)->exists()) && !\App\Support\ArtistLink::userArtistFor($artist)) {
                $heard = static::memo('slHeard:' . $artist->id, fn () => $this->slHeard($artist, $setlistsUntilToday));
                $show = collect($heard)->firstWhere('sl_setlist_id', $setlist->id);
                if ($show) {
                    $result[] = [
                        'artist' => $artist,
                        'stats' => \App\Support\ArtistTopics::personalListens($show, $heard, static::memo('sungBy:' . $artist->id, fn () => SlSong::sungBy($artist->id)->pluck('title', 'id')->all())) + ['returns' => [], 'debuts' => [], 'releaseYears' => []],
                        'songUrl' => fn ($id) => url('/setlists/songs/' . $id),
                        'tourUrl' => fn ($id) => route('setlists.show', $id),
                        // お知らせで使う（初めて行ったアーティストか）。Complete は出さないので topics は無し
                        'context' => ['topics' => null, 'heard' => $heard, 'show' => $show],
                    ];
                }
                continue;
            }
            ['heard' => $heard, 'topics' => $topics, 'topicUserArtist' => $userArtist] = static::memo('yukiHeard:' . $artist->id, fn () => $stats->yukiHeard($artist, $setlistsUntilToday));
            $show = collect($heard)->firstWhere('sl_setlist_id', $setlist->id);
            if (!$show) {
                continue;
            }
            $show['tour_id'] = $userArtist
                ? null
                : \App\Models\DbConcert::whereIn('artist_id', static::memo('songArtistIds:' . $artist->id, fn () => Artist::songArtistIds($artist->id)))
                    ->whereDate('date1', '<=', $date)
                    ->where(fn ($q) => $q->whereDate('date2', '>=', $date)->orWhere(fn ($q2) => $q2->whereNull('date2')->whereDate('date1', $date)))
                    ->orderByDesc('date1')->value('id');
            $result[] = [
                'artist' => $artist,
                'stats' => $topics->attendanceSummary($show, $heard),
                // マイページで作ったアーティストと結び付いた曲は、マイページの曲・ライブのページへ（アーティストの stats と同じ）
                'songUrl' => $userArtist ? fn ($id) => route('mypage.user_songs.show', ['id' => $id, 'tab' => 'mine']) : fn ($id) => route('songs.show', ['id' => $id, 'tab' => 'mine']),
                'tourUrl' => $userArtist ? fn ($id) => route('mypage.user_concerts.show', $id) : fn ($id) => route('live.show', $id),
                // お知らせの Complete で使う（[ArtistTopics, Yuki の参加記録, この公演]）
                'context' => ['topics' => $topics, 'heard' => $heard, 'show' => $show],
            ];
        }

        return $result;
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        //
    }
}
