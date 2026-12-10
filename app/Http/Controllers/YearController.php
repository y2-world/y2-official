<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\SlSetlist;
use App\Models\Artist;

class YearController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        // Setlistから年を取得（重複なし、降順）
        $years = SlSetlist::select('year')
            ->whereNotNull('year')
            ->distinct()
            ->orderBy('year', 'desc')
            ->pluck('year')
            ->map(function ($year) {
                return (object)['year' => $year];
            });

        $artists = Artist::orderBy('id', 'asc')->where('visible', 1)
            ->get();
        return view('years.index', compact('artists', 'years'));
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
    public function show($yearParam)
    {
        // 指定された年の SlSetlist を取得
        // 並び順（表示設定のメニュー。?order=new で新しい順。ふだんは古い順）
        $order = request('order') === 'new' ? 'new' : 'old';
        $setlists = SlSetlist::where('year', $yearParam)
            ->orderBy('date', $order === 'new' ? 'desc' : 'asc')
            ->get();

        // SlSetlist が存在しない場合は、404 エラーを返す
        if ($setlists->isEmpty()) {
            abort(404);
        }

        // Live Type（/setlists と同じ）：1 = 単独ライブ、2 = フェス。年そのものの有無は絞り込む前に見る
        $filterType = request()->query('type');
        $yearArtistIds = $setlists->pluck('artist_id')->filter()->unique()->values();
        if ($filterType === '1') {
            $setlists = $setlists->where('fes', 0)->values();
        } elseif ($filterType === '2') {
            $setlists = $setlists->whereIn('fes', [1, 2])->values();
        }
        // 投稿あり（ログインしているときだけ）
        if (\App\Support\YukiSetlistRows::postedOnly()) {
            $setlists = $setlists->filter(fn ($setlist) => \App\Support\YukiSetlistRows::isPosted((string) $setlist->date))->values();
        }

        // アーティストと年のデータを取得
        $artists = Artist::orderBy('id', 'asc')->where('visible', 1)->get();

        // Setlistから年のリストを取得
        $years = SlSetlist::select('year')
            ->whereNotNull('year')
            ->distinct()
            ->orderBy('year', 'asc')
            ->pluck('year')
            ->map(function ($year) {
                return (object)['year' => $year];
            });

        // 年のオブジェクトを作成（ビューで使用）
        $year = (object)['year' => $yearParam];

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

        // ビューにデータを渡す
        return view('years.show', [
            'filterType' => $filterType,
            'yearArtistIds' => $yearArtistIds,
            'setlists' => $setlists,
            'year' => $year,
            'artists' => $artists,
            'years' => $years,
            'suggestions' => $suggestions,
            'order' => $order,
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
