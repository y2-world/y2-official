<?php

namespace App\Http\Controllers;

use App\Models\Artist;
use App\Models\DbSong;
use App\Models\DbAlbum;
use App\Models\DbSingle;
use App\Models\DbConcert;
use Illuminate\Http\Request;
use App\Models\DbSetlist;
use Illuminate\Support\Facades\Auth;

class DbSongController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index($artistId)
    {
        $artist = Artist::findOrFail($artistId);

        $songs = DbSong::where('artist_id', $artistId)
            ->orderBy('sort_order', 'asc')
            ->paginate(10);
        $totalCount = $songs->total();

        $albums = DbAlbum::where('artist_id', $artistId)->orderBy('id', 'asc')->get();
        $bios = $artist->years;

        // 検索用候補（曲名 + アーティスト名）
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

        // アーティスト一覧（検索フォーム用）
        $artists = \App\Support\JapaneseNameSorter::sortBy(Artist::where('visible', 1)->get(), 'name');

        // AJAXリクエストの場合はJSON形式で返す
        if (request()->wantsJson() || request()->ajax()) {
            $html = view('db_songs._list', compact('songs', 'totalCount'))->render();
            return response()->json([
                'html' => $html,
                'next_page_url' => $songs->nextPageUrl(),
                'current_page' => $songs->currentPage(),
                'last_page' => $songs->lastPage(),
            ]);
        }

        return view('db_songs.index', compact('albums', 'songs', 'bios', 'totalCount', 'suggestions', 'artists', 'artist'));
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
    public function show(Request $request, $id)
    {
        // 別曲として扱う表記の仮の曲（マイナスの id。stats・スタンプ帳のリンク）は、元の曲のページをその表記で絞り込んで開く
        if (is_numeric($id) && (int) $id < 0) {
            $title = \App\Support\SeparateTitles::titleOf((int) $id);
            abort_if($title === null, 404);

            return redirect()->route('songs.show', ['id' => \App\Support\SeparateTitles::baseOf((int) $id)] + $request->query() + ['title' => $title]);
        }
        $songs = DbSong::findOrFail($id);

        // 関連する DbSetlist を tour 付きで取得してフィルター
        $tourSetlists = $songs->performedTourSetlists();

        // 関連ツアー一覧（重複除去）
        $tours = $tourSetlists->pluck('tour')->filter()->unique('id')->values();

        // その他データ
        $allSongs = DbSong::orderBy('sort_order')->get();
        $albums = DbAlbum::orderBy('id')->get();
        $singles = DbSingle::orderBy('id')->get();
        // sort_orderがNULLの曲（自動採番前の異常データ等）で例外にならないよう、
        // NULLの場合は前後曲・曲番号を計算不能として扱う
        if ($songs->sort_order === null) {
            $previous = null;
            $next = null;
            $songNumber = null;
        } else {
            $previous = DbSong::where('artist_id', $songs->artist_id)->where('sort_order', '<', $songs->sort_order)->orderBy('sort_order', 'desc')->first();
            $next = DbSong::where('artist_id', $songs->artist_id)->where('sort_order', '>', $songs->sort_order)->orderBy('sort_order')->first();
            $songNumber = DbSong::where('artist_id', $songs->artist_id)->where('sort_order', '<=', $songs->sort_order)->count();
        }

        // 「Live Performances」の隣に出す2つ目のタブは、ログイン中の外部ユーザーが誰かによって
        // 決まる（Referer等の遷移元は見ない）。Yuki本人のアカウント（管理画面でis_yuki=trueに
        // 設定）なら「Yuki's Live Attendances」（セットリストサイト全体＝運営者本人の記録）、
        // それ以外の一般ユーザーなら「My Live Attendances」（自分の参加記録）。未ログインの場合は
        // どちらの参加記録も表示する意味が無いため、2つ目のタブ自体を出さずLive Performancesのみにする。
        // ほかの人のプロフィール（stats）から ?user= で来たときは、その人の参加記録で出す（アーティスト別の stats と同じく、ログインしている人なら誰でも見られる）
        $externalUser = Auth::guard('external')->user();
        $viewedUser = null;
        if ($externalUser && $request->query('user') && (int) $request->query('user') !== (int) $externalUser->id) {
            $externalUser = $viewedUser = \App\Models\ExternalUser::findOrFail((int) $request->query('user'));
        }
        if (!$externalUser) {
            $secondTab = null;
            $secondTabSetlists = collect();
        } elseif ($externalUser->is_yuki) {
            $secondTab = 'yuki';
            $secondTabSetlists = $songs->performedSlSetlists();
        } else {
            $secondTab = 'mine';
            $secondTabSetlists = $songs->myAttendedTours($tourSetlists, $externalUser);
        }
        // 2つ目のタブ・聴いた記録の見出しは、その人のユーザー名（「J's Live Attendances」。名前が無ければ My）
        $ownerName = $secondTab === 'yuki' ? 'Yuki' : (filled($externalUser?->name) ? $externalUser->name : null);
        $secondTabLabel = $ownerName ? $ownerName . "'s Live Attendances" : 'My Live Attendances';
        $listensLabel = $ownerName ? $ownerName . "'s Listens" : 'My Listens';
        // ほかの人の記録を見ているときは、前後の曲のリンクにも ?user= を付けて、同じ人のまま移る
        $userParam = $viewedUser ? ['user' => $viewedUser->id] : [];

        // Databaseを直接見に来た場合はLive Performancesがデフォルト。Timeline経由の
        // リンクや、自分（またはYukiの）参加記録タブを見ていたところからPrevious/Nextで
        // 移動した場合だけ、?tab=mine を引き継いでそちらを維持する（2つ目のタブの種類は
        // mine/yukiどちらもログイン中ユーザーで決まるため、URL上は常にtab=mineで表す）。
        $initialTab = $secondTab && $request->query('tab') === 'mine' ? $secondTab : 'performances';

        // Analyze のタブ：アーティストの stats と同じ決まりで、この曲の演奏の stats（ArtistTopics::songStats）。
        // ログイン中は、2つ目のタブと同じ人（Yuki は Yuki's Setlists、ほかの人はマイページの参加記録）の聴いた記録も出す
        $songStats = (new \App\Support\ArtistTopics((int) $songs->artist_id, false, false))->songStats((int) $songs->id);
        $songListens = null;
        $heardShows = null;
        if ($songStats && $secondTab === 'yuki') {
            $heardShows = (new StatsController())
                ->yukiHeard($songs->artist, \App\Models\SlSetlist::where('date', '<=', now()->toDateString())->get())['heard'];
        } elseif ($songStats && $secondTab === 'mine') {
            $heardShows = \App\Support\ArtistTopics::heardFromAttendances(
                $externalUser->attendances()->with('dbSetlist.tour')->whereHas('dbSetlist.tour', fn ($q) => $q->ofSongArtist($songs->artist_id))->get());
        }
        // 聴いた記録。Yuki's Listens は回数の順位も出す（Yuki's Setlists の曲のページと同じ）
        $listensOf = function (int $songId, ?array $heard) use ($secondTab) {
            $listens = $heard === null ? null : \App\Support\ArtistTopics::songListens($songId, $heard);
            if ($listens && $secondTab === 'yuki' && ($rank = \App\Support\ArtistTopics::listenRank($songId, $heard))) {
                $listens['count_rank'] = $rank;
            }

            return $listens;
        };
        $songListens = $listensOf((int) $songs->id, $heardShows);
        // 別曲として扱う表記（SeparateTitles）がある曲は、Analyze に「All / 曲名 / 表記」のタブを出す。
        // All はいままでどおりまとめた数字、曲名はその表記以外、表記はその表記だけで数える（演奏・視聴の記録がある表記だけ）
        $analyzeTitles = [];
        $separatedTitles = \App\Support\SeparateTitles::virtualsOf((int) $songs->id);
        if ($songStats && $separatedTitles) {
            $splitTopics = new \App\Support\ArtistTopics((int) $songs->artist_id, false, true);
            $splitHeard = $heardShows === null ? null : \App\Support\SeparateTitles::splitHeard($heardShows);
            foreach ([(int) $songs->id => $songs->title] + $separatedTitles as $id => $label) {
                $stats = $splitTopics->songStats($id);
                $listens = $listensOf($id, $splitHeard);
                if ($stats || $listens) {
                    $analyzeTitles[] = ['label' => $label, 'songStats' => $stats, 'songListens' => $listens];
                }
            }
            if ($analyzeTitles) {
                array_unshift($analyzeTitles, ['label' => 'All', 'songStats' => $songStats, 'songListens' => $songListens]);
            }
        }
        if ($songStats && $request->query('tab') === 'analyze') {
            $initialTab = 'analyze';
        }

        $secondTabSongNumber = null;
        $secondTabPrevious = null;
        $secondTabNext = null;
        if ($secondTab === 'yuki') {
            // Yuki's Live Attendancesタブ用：sl_songs側の番号・前後の曲。setlists/songs のページと同じく
            // 聴いた順（はじめてセットリストに出てきた順、SlSong::heardOrderIds）で求める
            // （db_song_idで逆引きしたSlSongが無い＝このDbSongがまだSlSongに紐付いていない場合はタブ内の曲番を出さない）。
            $mySlSong = $songs->slSongs()->first();
            if ($mySlSong) {
                $heardOrder = \App\Models\SlSong::heardOrderIds((int) $mySlSong->artist_id);
                $position = array_search((int) $mySlSong->id, $heardOrder, true);
                $secondTabSongNumber = $position + 1;
                $secondTabPrevious = $position > 0 ? \App\Models\SlSong::find($heardOrder[$position - 1]) : null;
                $secondTabNext = isset($heardOrder[$position + 1]) ? \App\Models\SlSong::find($heardOrder[$position + 1]) : null;
            }
        } elseif ($secondTab === 'mine') {
            // My Live Attendancesタブ用：自分の参加記録内での初めて聴いた順・前後の曲
            // （AttendanceController::index / UserSongController::show と同じ考え方）
            $firstSeenOrder = DbSong::firstSeenOrderFor($externalUser, $songs->artist_id);
            $secondTabSongNumber = $firstSeenOrder[$songs->id] ?? null;
            $orderedSongIds = array_keys($firstSeenOrder);
            $currentIndex = array_search($songs->id, $orderedSongIds, true);
            $previousId = $currentIndex !== false && $currentIndex > 0 ? $orderedSongIds[$currentIndex - 1] : null;
            $nextId = $currentIndex !== false && $currentIndex < count($orderedSongIds) - 1 ? $orderedSongIds[$currentIndex + 1] : null;
            $secondTabPrevious = $previousId ? DbSong::find($previousId) : null;
            $secondTabNext = $nextId ? DbSong::find($nextId) : null;
        }

        // ツアーの全パターンではやっていない曲は、やったパターン（段を全部やっていれば段のタイトル）をツアー名の下に出す。
        // このページだけ、会場が1つのライブでも公演日に会場名を付ける（「1.10 サンストリート亀戸 マーケット広場」）
        $partialPatterns = \App\Support\PartialPatterns::of($tourSetlists, true);
        $onlyPatterns = \App\Support\PartialPatterns::onlyOne($tourSetlists);

        // 表記ごとの絞り込み用：各行（ツアー／参加記録）がどの表記で演奏されたか。
        // 表記が2つ以上ある曲だけ「All / 表記1 / 表記2」を出す（並びは古い公演で使われた順）
        $tourTitles = [];
        foreach ($tourSetlists->sortBy(fn ($s) => optional($s->tour)->date1) as $setlist) {
            $titles = $songs->performanceTitlesIn(array_merge($setlist->setlist ?? [], $setlist->encore ?? []));
            $tourTitles[$setlist->tour_id] = array_values(array_unique(array_merge($tourTitles[$setlist->tour_id] ?? [], $titles)));
        }
        $secondTabTitles = [];
        $secondTabAttendances = collect();
        if ($secondTab === 'yuki') {
            $slSongIds = $songs->slSongs()->pluck('id')->map(fn ($id) => (string) $id)->all();
            $expandFes = fn ($items) => collect($items ?? [])->flatMap(fn ($item) => ($item['type'] ?? 'song') === 'block' ? ($item['songs'] ?? []) : [$item])->all();
            foreach ($secondTabSetlists as $setlist) {
                $secondTabTitles[$setlist->id] = $songs->performanceTitlesIn(array_merge(
                    $setlist->setlist ?? [], $setlist->encore ?? [], $expandFes($setlist->fes_setlist), $expandFes($setlist->fes_encore)
                ), $slSongIds);
            }
        } elseif ($secondTab === 'mine') {
            $attended = $externalUser->attendances()->whereIn('db_setlist_id', $tourSetlists->pluck('id'))->with('dbSetlist.tour')->get();
            // 表の行は参加記録（1公演1行。新しい順）。日付・会場は参加記録のもの
            $secondTabAttendances = $attended->filter(fn ($attendance) => $attendance->dbSetlist?->tour)
                ->sortByDesc(fn ($attendance) => $attendance->attended_date?->format('Y-m-d') . sprintf('%010d', $attendance->id))->values();
            foreach ($attended as $attendance) {
                $setlist = $attendance->dbSetlist;
                $titles = $songs->performanceTitlesIn(array_merge($setlist->setlist ?? [], $setlist->encore ?? []));
                $secondTabTitles[$setlist->tour_id] = array_values(array_unique(array_merge($secondTabTitles[$setlist->tour_id] ?? [], $titles)));
            }
        }
        // 福山雅治のDOUBLE ENCOREは弾き語りなので、DOUBLE ENCOREで演奏した公演の行にギターアイコンを出す
        $isHikigatariArtist = (int) $songs->artist_id === \App\Support\EncoreBlocks::HIKIGATARI_ARTIST_ID;
        $hikigatariTourIds = [];
        $hikigatariSecondTabIds = [];
        $normalTourIds = [];
        $normalSecondTabIds = [];
        if ($isHikigatariArtist) {
            foreach ($tourSetlists as $setlist) {
                if ($songs->isHikigatariIn($setlist)) {
                    $hikigatariTourIds[$setlist->tour_id] = true;
                }
                if ($songs->isNormalIn($setlist)) {
                    $normalTourIds[$setlist->tour_id] = true;
                }
            }
            if ($secondTab === 'yuki') {
                foreach ($secondTabSetlists as $setlist) {
                    if ($songs->performanceTitlesIn(\App\Support\EncoreBlocks::doubleEncore((array) ($setlist->encore ?? [])), $slSongIds) !== []) {
                        $hikigatariSecondTabIds[$setlist->id] = true;
                    }
                    $normalLists = array_merge((array) ($setlist->setlist ?? []), \App\Support\EncoreBlocks::withoutDoubleEncore((array) ($setlist->encore ?? [])), $expandFes($setlist->fes_setlist), $expandFes($setlist->fes_encore));
                    if ($songs->performanceTitlesIn($normalLists, $slSongIds) !== []) {
                        $normalSecondTabIds[$setlist->id] = true;
                    }
                }
            } elseif ($secondTab === 'mine') {
                foreach ($attended as $attendance) {
                    if ($attendance->dbSetlist && $songs->isHikigatariIn($attendance->dbSetlist)) {
                        $hikigatariSecondTabIds[$attendance->dbSetlist->tour_id] = true;
                    }
                    if ($attendance->dbSetlist && $songs->isNormalIn($attendance->dbSetlist)) {
                        $normalSecondTabIds[$attendance->dbSetlist->tour_id] = true;
                    }
                }
            }
        }

        // DOUBLE ENCOREで演奏されたことが無い曲では、弾き語りの列と「DOUBLE ENCOREを除く」を出さない
        $isHikigatariArtist = $isHikigatariArtist && ($hikigatariTourIds || $hikigatariSecondTabIds);

        $performanceTitles = \App\Support\PerformanceTitles::options($songs->title, ...array_values($tourTitles), ...array_values($secondTabTitles));
        // スタンプ等から ?title= で来た場合は、その表記を選んだ状態で開く
        $initialTitle = \App\Support\PerformanceTitles::pick($performanceTitles, $request->query('title'));

        // Analyze の Stamp：この曲が入っているスタンプ帳のリスト（Singles・アルバム・Themes）と、そのリストの曲をすべて聴いたか（Yuki のときだけ）。
        // スタンプ帳を作るのは重いので、関係する表が変わるまでキャッシュ
        $songStamp = null;
        $songStampLists = [];
        if ($secondTab === 'yuki') {
            $stampVersion = collect([\App\Models\SlSetlist::class, \App\Models\SlSong::class, DbSong::class, \App\Models\DbSingle::class, \App\Models\DbAlbum::class, \App\Models\StampMark::class, \App\Models\StampColor::class])
                ->map(fn ($model) => $model::max('updated_at') . '/' . $model::count())->implode('|');
            $stampBook = \Illuminate\Support\Facades\Cache::remember('song_stamp_lists:v2:' . $songs->artist_id . ':' . sha1($stampVersion), 86400, function () use ($songs) {
                $data = (new StatsController())->getStampBook($songs->artist_id)->getData();
                // リストの key => [title, 曲数, 聴いた曲数]（key はスタンプ帳の ?filter= の値）
                $lists = [];
                if (count($data['stampFilters']['single_song_ids'] ?? [])) {
                    $lists['single'] = ['title' => 'Singles', 'total' => 0, 'done' => 0];
                }
                foreach ($data['stampFilters']['albums'] ?? [] as $album) {
                    $lists[$album['key']] = ['title' => $album['title'], 'total' => 0, 'done' => 0];
                }
                foreach ($data['stampColors'] ?? [] as $color) {
                    $lists['theme:' . $color->id] = ['title' => $color->label, 'color' => $color->color, 'total' => 0, 'done' => 0];
                }
                $songKeys = [];
                // 曲の欄（スタンプ帳と同じはんこを押すための値）
                $songStamps = [];
                foreach ($data['stamps'] as $stamp) {
                    $songStamps[$stamp['song_id']] = \Illuminate\Support\Arr::only($stamp, ['song_id', 'title', 'base_title', 'done', 'never_performed', 'fes_only', 'hikigatari_only', 'stamp_layers', 'color_id']);
                    $keys = array_merge($stamp['filter_keys'] ?? [], !empty($stamp['color_id']) ? ['theme:' . $stamp['color_id']] : []);
                    foreach ($keys as $key) {
                        if (isset($lists[$key])) {
                            $lists[$key]['total']++;
                            $lists[$key]['done'] += $stamp['done'] ? 1 : 0;
                        }
                    }
                    $songKeys[$stamp['song_id']] = $keys;
                }

                return compact('lists', 'songKeys', 'songStamps');
            });
            if ($songStamp = $stampBook['songStamps'][$songs->id] ?? null) {
                $songStamp['color'] = $songStamp['color_id'] ? ($stampBook['lists']['theme:' . $songStamp['color_id']]['color'] ?? null) : null;
            }
            foreach ($stampBook['songKeys'][$songs->id] ?? [] as $key) {
                if ($list = $stampBook['lists'][$key] ?? null) {
                    $songStampLists[] = $list + ['url' => route('stats.stamps', ['id' => $songs->artist_id, 'view' => 'hanko', 'filter' => $key])];
                }
            }
        }

        return view('db_songs.show', compact(
            'songStamp',
            'songStampLists',
            'songStats',
            'songListens',
            'analyzeTitles',
            'secondTabLabel',
            'listensLabel',
            'userParam',
            'tourTitles',
            'partialPatterns',
            'onlyPatterns',
            'secondTabTitles',
            'isHikigatariArtist',
            'hikigatariTourIds',
            'hikigatariSecondTabIds',
            'normalTourIds',
            'normalSecondTabIds',
            'performanceTitles',
            'initialTitle',
            'songs',
            'allSongs',
            'albums',
            'singles',
            'previous',
            'next',
            'tourSetlists',
            'tours',
            'songNumber',
            'secondTab',
            'secondTabSetlists',
            'secondTabAttendances',
            'viewedUser',
            'secondTabSongNumber',
            'secondTabPrevious',
            'secondTabNext',
            'initialTab'
        ));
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

    // 登録していない曲（セットリストに名前だけで入っている曲）のページ：その曲を演奏したライブの一覧。会場のページと同じ考え方
    public function textSong(Request $request, $artistId)
    {
        $artist = \App\Models\Artist::findOrFail($artistId);
        $title = trim((string) $request->query('title', ''));
        abort_if($title === '', 404);
        $setlists = \App\Support\TextSongs::setlists((int) $artist->id, $title);

        return view('db_songs.text_song', compact('artist', 'title', 'setlists'));
    }

    public function search(Request $request)
    {
        try {
            $query = $request->input('q', '');
            $rawQuery = $request->input('q', '');
            
            // デバッグ: リクエスト情報をログに記録
            \Log::info('=== DbSong Search API Called ===');
            \Log::info('Raw query: "' . $rawQuery . '"');
            \Log::info('Query length: ' . mb_strlen($rawQuery));
            \Log::info('Request method: ' . $request->method());
            \Log::info('Request URL: ' . $request->fullUrl());
            \Log::info('Request IP: ' . $request->ip());
            
            // クエリ文字列をトリム
            $query = trim($query);

            // 空文字列の場合はA-Z順に最初の10件を返す
            if ($query === '') {
                \Log::info('Query is empty, returning songs in alphabetical order');
                $songs = \App\Support\JapaneseNameSorter::sortBy(DbSong::all(), 'title')
                    ->take(10)
                    ->values()
                    ->map(function ($song) {
                        return [
                            'id' => $song->id,
                            'title' => $song->title,
                            'artist' => null,
                        ];
                    });
                return response()->json($songs->toArray());
            }

            // 前方一致検索（大文字小文字を区別しない）
            // エスケープ処理を追加
            $escapedQuery = str_replace(['%', '_'], ['\%', '\_'], $query);
            \Log::info('Escaped query: "' . $escapedQuery . '"');
            \Log::info('Search pattern: "' . $escapedQuery . '%"');

            $songs = \App\Support\JapaneseNameSorter::sortBy(
                DbSong::whereRaw('LOWER(title) LIKE LOWER(?)', [$escapedQuery . '%'])->get(),
                'title'
            )
                ->take(10)
                ->values()
                ->map(function ($song) {
                    return [
                        'id' => $song->id,
                        'title' => $song->title,
                        'artist' => null, // songsテーブルにはartist_idがないため
                    ];
                });

            // デバッグ: 検索結果をログに記録
            \Log::info('Search results count: ' . $songs->count());
            if ($songs->count() > 0) {
                \Log::info('First 3 results:');
                foreach ($songs->take(3) as $index => $song) {
                    \Log::info('  [' . ($index + 1) . '] ID: ' . $song['id'] . ', Title: "' . $song['title'] . '"');
                }
            } else {
                \Log::info('No results found');
            }
            
            $response = $songs->toArray();
            \Log::info('Response JSON length: ' . strlen(json_encode($response)) . ' bytes');
            \Log::info('=== DbSong Search API End ===');

            return response()->json($response);
        } catch (\Exception $e) {
            \Log::error('=== DbSong Search API Error ===');
            \Log::error('Error message: ' . $e->getMessage());
            \Log::error('Error file: ' . $e->getFile() . ':' . $e->getLine());
            \Log::error('Stack trace: ' . $e->getTraceAsString());
            \Log::error('=== DbSong Search API Error End ===');
            return response()->json([]);
        }
    }
}
