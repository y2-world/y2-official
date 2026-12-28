<?php

namespace App\Http\Controllers;

use App\Models\SlSong;
use App\Models\SlSetlist;
use App\Models\DbSong;
use Illuminate\Http\Request;

class SlSongController extends Controller
{
    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show(Request $request, $id)
    {
        $song = SlSong::findOrFail($id);
        $title = $song->title;

        // この曲が含まれるセットリスト（新しい順）
        $setlists = $song->performedSetlists();

        // このページは常に2タブ構成：
        // 「Yuki's Live Attendances」＝上記$setlists（セットリストサイト全体の記録、常に表示・
        // 常にデフォルトタブ）。「Live Performances」＝db_song_id経由でDbSong（公式データベース）
        // に変換した上での実際の演奏記録（DbSetlist）。このページは認証不要でログイン中ユーザー
        // 本人のMy Live Attendancesは出さない（それはmypage配下の専用ページの役割）。
        // db_song_id未紐付けの曲はLive Performances自体が存在しないため、そのタブを出さない。
        $dbSong = $song->db_song_id ? $song->dbSong : null;
        $performedTourSetlists = $dbSong ? $dbSong->performedTourSetlists() : collect();
        $performanceTours = $performedTourSetlists->pluck('tour')->filter()->unique('id')->values();
        $hasLivePerformancesTab = (bool) $dbSong;

        // Previous/Nextで選んだタブをキープしたまま移動できるよう、?tab=performances をURLで
        // 引き継ぐ。Live Performancesタブが無い曲では常にmine（唯一のタブ）。
        $initialTab = $hasLivePerformancesTab && $request->query('tab') === 'performances' ? 'performances' : 'mine';

        // Analyze のタブ：Database の曲のページと同じ。演奏の stats は Database の曲に結び付いているときだけ、
        // Yuki's Listens は Yuki's Live Attendances のタブと同じ公演（今日まで）で数える
        $songStats = $dbSong ? (new \App\Support\ArtistTopics((int) $dbSong->artist_id, false, false))->songStats((int) $dbSong->id) : [];
        $songListens = \App\Support\ArtistTopics::songListens(0, $setlists->filter(fn ($s) => $s->date)->map(fn ($s) => [
            'date' => substr((string) $s->date, 0, 10), 'title' => $s->title, 'url' => route('setlists.show', $s->id), 'song_ids' => [0],
        ])->values()->all());
        // 聴いた回数の、アーティストの曲の中での順位（聴いたことのある曲の中で。Performances と同じ形）
        if ($songListens) {
            $heardCounts = SlSong::heardCounts((int) $song->artist_id);
            $songListens['count_rank'] = ['rank' => 1 + count(array_filter($heardCounts, fn ($count) => $count > $songListens['count'])), 'of' => count($heardCounts)];
        }
        // 別曲として扱う表記（SeparateTitles）がある曲は、Database の曲のページと同じく Analyze に「All / 曲名 / 表記」のタブを出す。
        // 聴いた記録は Yuki's Live Attendances のタブと同じ公演で、そのとき聴いた表記で分ける。回数の順位は Database の曲のページと同じ（Yuki's Setlists の全部の記録で）
        $analyzeTitles = [];
        $separatedTitles = $dbSong ? \App\Support\SeparateTitles::virtualsOf((int) $dbSong->id) : [];
        if ($separatedTitles && ($songStats || $songListens)) {
            $splitTopics = new \App\Support\ArtistTopics((int) $dbSong->artist_id);
            $expand = fn ($items) => collect($items ?? [])->flatMap(fn ($item) => ($item['type'] ?? 'song') === 'block' ? ($item['songs'] ?? []) : [$item])->all();
            $rows = $setlists->filter(fn ($s) => $s->date && substr((string) $s->date, 0, 10) <= now()->toDateString())->map(function ($s) use ($song, $dbSong, $expand) {
                $ids = [];
                foreach (array_merge($s->setlist ?? [], $s->encore ?? [], $expand($s->fes_setlist), $expand($s->fes_encore)) as $item) {
                    if ((string) ($item['song'] ?? '') === (string) $song->id) {
                        $ids[] = \App\Support\SeparateTitles::idFor((int) $dbSong->id, $item['alternative_title'] ?? null);
                    }
                }

                return ['date' => substr((string) $s->date, 0, 10), 'title' => $s->title, 'url' => route('setlists.show', $s->id), 'song_ids' => array_values(array_unique($ids))];
            })->values()->all();
            $yukiHeard = \App\Support\SeparateTitles::splitHeard((new StatsController())
                ->yukiHeard($dbSong->artist, SlSetlist::where('date', '<=', now()->toDateString())->get())['heard']);
            foreach ([(int) $dbSong->id => $dbSong->title] + $separatedTitles as $id => $label) {
                $stats = $splitTopics->songStats($id);
                $listens = \App\Support\ArtistTopics::songListens($id, $rows);
                if ($listens && ($rank = \App\Support\ArtistTopics::listenRank($id, $yukiHeard))) {
                    $listens['count_rank'] = $rank;
                }
                if ($stats || $listens) {
                    $analyzeTitles[] = ['label' => $label, 'songStats' => $stats, 'songListens' => $listens, 'stampId' => $id];
                }
            }
            if ($analyzeTitles) {
                array_unshift($analyzeTitles, ['label' => 'All', 'songStats' => $songStats, 'songListens' => $songListens, 'stampId' => (int) $dbSong->id]);
            }
        }
        // Analyze の Stamp：Database の曲のページと同じ（Database の曲に結び付いているときだけ）。表記のタブは、それぞれの表記のスタンプ
        [$songStamp, $songStampLists] = $dbSong ? \App\Support\SongStamp::for((int) $dbSong->artist_id, (int) $dbSong->id) : [null, []];
        foreach ($analyzeTitles as $i => $analyzeTitle) {
            [$analyzeTitles[$i]['songStamp'], $analyzeTitles[$i]['songStampLists']] = \App\Support\SongStamp::for((int) $dbSong->artist_id, $analyzeTitle['stampId']);
        }
        // All は、表記ごとに、はんことリストの組を並べる（どのリストがどの表記のものか分かるように）
        if ($analyzeTitles) {
            $analyzeTitles[0]['songStampGroups'] = collect(array_slice($analyzeTitles, 1))->map(fn ($t) => ['stamp' => $t['songStamp'], 'lists' => $t['songStampLists']])->values()->all();
        }
        $hasAnalyzeTab = $songStats || $songListens;
        if ($hasAnalyzeTab && $request->query('tab') === 'analyze') {
            $initialTab = 'analyze';
        }

        // 前後のSetlistSongとアーティストごとのナンバリング（Yuki's Live Attendancesタブ用：聴いた順）
        $heardOrder = SlSong::heardOrderIds((int) $song->artist_id);
        $position = array_search((int) $song->id, $heardOrder, true);
        $previous = $position > 0 ? SlSong::find($heardOrder[$position - 1]) : null;
        $next = isset($heardOrder[$position + 1]) ? SlSong::find($heardOrder[$position + 1]) : null;
        $songNumber = $position + 1;

        // Live Performancesタブ用：DbSong詳細ページと同じ、アーティスト内のsort_order順位・前後の曲。
        // 前後の曲があるかどうかの判定は常にDbSong基準（こちらが本来の並び順）で行う。
        // リンク先は選んだタブの中に留まれるよう、対応するSlSong（db_song_idで逆引き、複数あれば
        // 最初の1件）を優先し、そのDbSongがまだSlSongに紐付いていない場合はDbSong詳細ページへ
        // フォールバックする（ボタン自体はDbSongが存在する限り出す）。
        $performanceSongNumber = null;
        $performancePreviousDbSong = null;
        $performancePreviousSlSong = null;
        $performanceNextDbSong = null;
        $performanceNextSlSong = null;
        if ($dbSong) {
            $performanceSongNumber = DbSong::where('artist_id', $dbSong->artist_id)->where('sort_order', '<=', $dbSong->sort_order)->count();

            $performancePreviousDbSong = DbSong::where('artist_id', $dbSong->artist_id)->where('sort_order', '<', $dbSong->sort_order)->orderBy('sort_order', 'desc')->first();
            $performancePreviousSlSong = $performancePreviousDbSong ? $performancePreviousDbSong->slSongs()->first() : null;

            $performanceNextDbSong = DbSong::where('artist_id', $dbSong->artist_id)->where('sort_order', '>', $dbSong->sort_order)->orderBy('sort_order')->first();
            $performanceNextSlSong = $performanceNextDbSong ? $performanceNextDbSong->slSongs()->first() : null;
        }

        // 表記ごとの絞り込み用：各行（参加記録／ツアー）がどの表記で演奏されたか（DbSongControllerと同じ考え方）
        $expandFes = fn ($items) => collect($items ?? [])->flatMap(fn ($item) => ($item['type'] ?? 'song') === 'block' ? ($item['songs'] ?? []) : [$item])->all();
        $setlistTitles = [];
        foreach ($setlists->sortBy('date') as $setlist) {
            $setlistTitles[$setlist->id] = \App\Support\PerformanceTitles::in(
                array_merge($setlist->setlist ?? [], $setlist->encore ?? [], $expandFes($setlist->fes_setlist), $expandFes($setlist->fes_encore)),
                fn ($entry) => is_numeric($entry) ? (int) $entry === (int) $song->id : trim(preg_replace('/\s*\[[^\]]+\]/u', '', $entry)) === $title,
                $title
            );
        }
        $tourTitles = [];
        foreach ($performedTourSetlists->sortBy(fn ($s) => optional($s->tour)->date1) as $tourSetlist) {
            $titles = $dbSong->performanceTitlesIn(array_merge($tourSetlist->setlist ?? [], $tourSetlist->encore ?? []));
            $tourTitles[$tourSetlist->tour_id] = array_values(array_unique(array_merge($tourTitles[$tourSetlist->tour_id] ?? [], $titles)));
        }
        // 福山雅治のDOUBLE ENCOREは弾き語りなので、DOUBLE ENCOREで演奏した公演にはギターアイコンを出す
        $isHikigatariArtist = ($dbSong && (int) $dbSong->artist_id === \App\Support\EncoreBlocks::HIKIGATARI_ARTIST_ID)
            || optional($song->artist)->name === '福山雅治';
        $hikigatariSetlistIds = [];
        $hikigatariTourIds = [];
        $normalSetlistIds = [];
        $normalTourIds = [];
        if ($isHikigatariArtist) {
            foreach ($setlists as $setlist) {
                $doubleEncore = \App\Support\EncoreBlocks::doubleEncore((array) ($setlist->encore ?? []));
                $matches = fn ($entry) => is_numeric($entry) ? (int) $entry === (int) $song->id : trim(preg_replace('/\s*\[[^\]]+\]/u', '', $entry)) === $title;
                if (\App\Support\PerformanceTitles::in($doubleEncore, $matches, $title) !== []) {
                    $hikigatariSetlistIds[$setlist->id] = true;
                }
                $normalLists = array_merge((array) ($setlist->setlist ?? []), \App\Support\EncoreBlocks::withoutDoubleEncore((array) ($setlist->encore ?? [])), $expandFes($setlist->fes_setlist), $expandFes($setlist->fes_encore));
                if (\App\Support\PerformanceTitles::in($normalLists, $matches, $title) !== []) {
                    $normalSetlistIds[$setlist->id] = true;
                }
            }
            foreach ($performedTourSetlists as $tourSetlist) {
                if ($dbSong->isHikigatariIn($tourSetlist)) {
                    $hikigatariTourIds[$tourSetlist->tour_id] = true;
                }
                if ($dbSong->isNormalIn($tourSetlist)) {
                    $normalTourIds[$tourSetlist->tour_id] = true;
                }
            }
        }

        // DOUBLE ENCOREで演奏されたことが無い曲では、弾き語りの列と「DOUBLE ENCOREを除く」を出さない
        $isHikigatariArtist = $isHikigatariArtist && ($hikigatariSetlistIds || $hikigatariTourIds);

        $performanceTitles = \App\Support\PerformanceTitles::options($title, ...array_values($tourTitles), ...array_values($setlistTitles));
        $initialTitle = \App\Support\PerformanceTitles::pick($performanceTitles, $request->query('title'));

        // 検索候補（曲名 + アーティスト名）
        $suggestions = SlSong::query()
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

        // ツアーの全パターンではやっていない曲は、やったパターン（段を全部やっていれば段のタイトル）をツアー名の下に出す
        $partialPatterns = \App\Support\PartialPatterns::of(collect($performedTourSetlists));
        $onlyPatterns = \App\Support\PartialPatterns::onlyOne(collect($performedTourSetlists));

        // Analyze のツアー名・公演名の後のギター：DOUBLE ENCORE（弾き語り）でだけ演奏した・聴いたもの（Database の曲のページと同じ）
        $analyzeHikigatariTours = array_diff_key($hikigatariTourIds, $normalTourIds);
        $analyzeHikigatariShows = collect(array_keys(array_diff_key($hikigatariSetlistIds, $normalSetlistIds)))
            ->mapWithKeys(fn ($id) => [parse_url(route('setlists.show', $id), PHP_URL_PATH) => true])->all();

        return view('sl_songs.show', compact(
            'songStamp',
            'songStampLists',
            'analyzeHikigatariTours',
            'analyzeHikigatariShows',
            'songStats',
            'songListens',
            'analyzeTitles',
            'hasAnalyzeTab',
            'partialPatterns',
            'onlyPatterns',
            'song',
            'dbSong',
            'setlists',
            'suggestions',
            'previous',
            'next',
            'songNumber',
            'performanceTours',
            'performanceSongNumber',
            'performancePreviousDbSong',
            'performancePreviousSlSong',
            'performanceNextDbSong',
            'performanceNextSlSong',
            'hasLivePerformancesTab',
            'initialTab',
            'setlistTitles',
            'tourTitles',
            'performanceTitles',
            'initialTitle',
            'isHikigatariArtist',
            'hikigatariSetlistIds',
            'hikigatariTourIds',
            'normalSetlistIds',
            'normalTourIds'
        ));
    }

    public function search(Request $request)
    {
        try {
            $query = $request->input('q', '');
            $rawQuery = $request->input('q', '');
            
            // デバッグ: リクエスト情報をログに記録
            \Log::info('=== SlSong Search API Called ===');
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
                $songs = SlSong::query()
                    ->leftJoin('artists', 'artists.id', '=', 'sl_songs.artist_id')
                    ->orderBy('sl_songs.title')
                    ->limit(10)
                    ->get([
                        'sl_songs.id as id',
                        'sl_songs.title as title',
                        'artists.name as artist',
                    ]);
                return response()->json($songs->toArray());
            }

            // 前方一致検索（大文字小文字を区別しない）
            // エスケープ処理を追加
            $escapedQuery = str_replace(['%', '_'], ['\%', '\_'], $query);
            \Log::info('Escaped query: "' . $escapedQuery . '"');
            \Log::info('Search pattern: "' . $escapedQuery . '%"');

            $songs = SlSong::query()
                ->leftJoin('artists', 'artists.id', '=', 'sl_songs.artist_id')
                ->whereRaw('LOWER(sl_songs.title) LIKE LOWER(?)', [$escapedQuery . '%'])
                ->orderBy('sl_songs.title')
                ->limit(10)
                ->get([
                    'sl_songs.id as id',
                    'sl_songs.title as title',
                    'artists.name as artist',
                ]);

            // デバッグ: 検索結果をログに記録
            \Log::info('Search results count: ' . $songs->count());
            if ($songs->count() > 0) {
                \Log::info('First 3 results:');
                foreach ($songs->take(3) as $index => $song) {
                    \Log::info('  [' . ($index + 1) . '] ID: ' . $song->id . ', Title: "' . $song->title . '", Artist: "' . ($song->artist ?? 'null') . '"');
                }
            } else {
                \Log::info('No results found');
            }
            
            $response = $songs->toArray();
            \Log::info('Response JSON length: ' . strlen(json_encode($response)) . ' bytes');
            \Log::info('=== SlSong Search API End ===');

            // JSON形式で返す（配列形式）
            return response()->json($response);
        } catch (\Exception $e) {
            \Log::error('=== SlSong Search API Error ===');
            \Log::error('Error message: ' . $e->getMessage());
            \Log::error('Error file: ' . $e->getFile() . ':' . $e->getLine());
            \Log::error('Stack trace: ' . $e->getTraceAsString());
            \Log::error('=== SlSong Search API Error End ===');
            return response()->json([]);
        }
    }
}
