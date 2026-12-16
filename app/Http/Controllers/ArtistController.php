<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Artist;
use App\Models\SlSetlist;
use Illuminate\Support\Facades\DB;

class ArtistController extends Controller
{
    // fes_setlist/fes_encore（JSON配列、各要素が {"artist": "...", ...}）の中に
    // 指定したartistIdを含む要素が1つでもあるかを判定するwhereRaw用のSQL文字列を返す。
    // MySQLはJSON_SEARCHで一発検索できるが、PostgreSQL（json型）には相当関数が無いため
    // json_array_elements で展開してEXISTSするサブクエリに書き換える。
    private function jsonArrayContainsArtistSql(string $column): string
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            return "EXISTS (SELECT 1 FROM json_array_elements({$column}) AS elem WHERE elem->>'artist' = ?)";
        }

        return "JSON_SEARCH({$column}, 'one', ?, NULL, '\$[*].artist') IS NOT NULL";
    }
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $artists = Artist::orderBy('id', 'asc')
            ->paginate(10);

        // Setlistから年のリストを取得
        $years = SlSetlist::select('year')
            ->whereNotNull('year')
            ->distinct()
            ->orderBy('year', 'asc')
            ->pluck('year')
            ->map(function ($year) {
                return (object)['year' => $year];
            });

        return view('artists.index', compact('artists', 'years'));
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
    public function show($artistId)
    {
        // 指定されたアーティストのレコードを取得
        $artist = Artist::find($artistId);

        // 指定されたアーティストのレコードが存在しない場合は、404 エラーを返す
        if (!$artist) {
            abort(404);
        }

        // アーティスト一覧と年のデータを取得
        // アーティスト選択は Live（単独ライブで見た）/ Fes（フェスでだけ見た）に分ける
        $artistGroups = \App\Support\SetlistArtistGroups::groups();
        $artists = $artistGroups['Live']->merge($artistGroups['Fes']);

        // 指定されたアーティストのセットリストを取得
        // 統計の Shows by Year・Top Venues から来たときは、その年・その会場だけに絞り込む（?year= / ?venue=）
        $filterYear = request()->query('year');
        $filterVenue = request()->query('venue');
        // Live Type（/setlists と同じ）：1 = 単独ライブ、2 = フェス
        $filterType = request()->query('type');
        // 並び順（表示設定のメニュー。?order=new で新しい順。ふだんは古い順）
        $order = request('order') === 'new' ? 'new' : 'old';
        $setlists = SlSetlist::where(function ($query) use ($artist, $artistId) {
            $query->where('artist_id', $artist->id)
                ->orWhere(function ($query) use ($artistId) {
                    $query->whereRaw(\App\Support\Performers::containsSql('fes_setlist'), [$artistId, $artistId])
                    ->orWhereRaw(\App\Support\Performers::containsSql('fes_encore'), [$artistId, $artistId]);
                });
        })
        ->when($filterYear, fn ($query) => $query->where('year', $filterYear))
        ->when($filterVenue, fn ($query) => $query->where('venue', $filterVenue))
        ->when($filterType === '1', fn ($query) => $query->where('fes', 0))
        ->when($filterType === '2', fn ($query) => $query->whereIn('fes', [1, 2]))
        ->tap(fn ($query) => \App\Support\YukiSetlistRows::filterPosted($query))
        ->chronological($order === 'old' ? 'asc' : 'desc');

        // ツアーごとにまとめる表示（一覧の表示＝細いカードのときだけ。カードの表示では公演ごとのまま）：Database のツアー（db_concert_id）が同じ公演を1つにまとめる。
        // ツアーにつながっていない公演は1公演ずつ（フェスは同じタイトルでまとめる）。並びはページの並び順で、ツアーが最初に出てくるところ。番号はツアーごと。
        // 公演ごととツアーごとの切り替えはページの中で（アニメを付けるため）。どちらを選んだかはブラウザに覚えておくので、両方を出しておき CSS で出し分ける
        $tourGroups = (clone $setlists)->with('dbConcert')->get()
            // フェスは Database のツアーにつながっていないので、同じタイトル（ap bank fes '23 の2日など）でまとめる
            ->groupBy(fn ($setlist) => $setlist->db_concert_id ? 'c' . $setlist->db_concert_id : ($setlist->fes ? 'f' . $setlist->title : 's' . $setlist->id))
            ->values();
        $setlists = $setlists->paginate(100)->withQueryString();

        // 年のセレクトは、このアーティストのセットリスト（フェスの出演も含む）がある年だけ
        $years = SlSetlist::where(function ($query) use ($artist, $artistId) {
            $query->where('artist_id', $artist->id)
                ->orWhereRaw(\App\Support\Performers::containsSql('fes_setlist'), [$artistId, $artistId])
                ->orWhereRaw(\App\Support\Performers::containsSql('fes_encore'), [$artistId, $artistId]);
        })
            ->whereNotNull('year')
            ->distinct()
            ->orderBy('year', 'asc')
            ->pluck('year')
            ->map(fn ($year) => (object) ['year' => $year]);

        // 検索候補（曲名のみ）- 表示中のアーティストの楽曲のみ
        $suggestions = \App\Models\SlSong::query()
            // 2人以上で歌った曲（一緒に歌った人に入っている曲）も
            ->sungBy($artistId)
            ->orderBy('title', 'asc')
            ->get(['id', 'title'])
            ->map(function ($row) {
                return [
                    'id' => $row->id,
                    'title' => $row->title,
                    'artist_name' => '', // アーティスト名は表示しない
                ];
            })
            ->toArray();

        // Database にライブか曲が登録されているアーティストだけ、名前から Database のアーティストページへ移れるようにする
        $hasDatabase = $artist && $artist->visible
            && (\App\Models\DbConcert::where('artist_id', $artist->id)->exists() || \App\Models\DbSong::where('artist_id', $artist->id)->exists());

        // アーティストを切り替えるとき、年を引き継げる（その年にセットリストがある）アーティスト
        $artistIdsInFilterYear = $filterYear
            ? SlSetlist::where('year', $filterYear)->whereNotNull('artist_id')->distinct()->pluck('artist_id')->all()
            : [];

        return view('artists.show', [
            'artistIdsInFilterYear' => $artistIdsInFilterYear,
            'filterYear' => $filterYear,
            'filterType' => $filterType,
            'filterVenue' => $filterVenue,
            'order' => $order,
            'hasDatabase' => $hasDatabase,
            'setlists' => $setlists,
            'tourGroups' => $tourGroups,
            'artist' => $artist,
            'artists' => $artists,
            'artistGroups' => $artistGroups,
            'years' => $years,
            'suggestions' => $suggestions
        ]);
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
