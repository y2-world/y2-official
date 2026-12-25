<?php

namespace App\Http\Controllers;

use App\Models\Artist;
use Illuminate\Http\Request;
use App\Models\SlSetlist;

class VenueController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $query = SlSetlist::query();
        $keyword = $request->input('keyword');

        // 検索結果ではなく、その会場のすべてのセットリスト（My Page の会場のページと同じく、会場名が一致するもの）。
        // 前の名前・書き方の違いの公演もまとめて出す（VenueAlias）
        if (!empty($keyword)) {
            $query->whereIn('venue', \App\Models\VenueAlias::sameVenueNames($keyword, SlSetlist::distinct()->pluck('venue')));
        }

        $artists = Artist::orderBy('id', 'asc')->get();

        \App\Support\YukiSetlistRows::filterPosted($query);
        // 古い順（年・アーティストの一覧と同じ）
        $data = $query->chronological('asc')->get()
            ->map(fn ($setlist) => (object) [
                'kind' => 'official',
                'setlist_id' => $setlist->id,
                'date' => $setlist->date,
                // フェスはアーティスト名を出さない（Yuki's Setlists の一覧と同じ）
                'artist_name' => $setlist->fes ? null : ($setlist->artist->name ?? null),
                'artist_url' => $setlist->artist_id ? url('/setlists/artists', $setlist->artist_id) : null,
                'title' => $setlist->title,
                'url' => route('setlists.show', $setlist->id) . '?from=venue',
            ]);

        // 見出しのプルダウン（Yuki's Setlists の一覧と同じ選択肢）
        $artistGroups = \App\Support\SetlistArtistGroups::groups();
        $years = SlSetlist::whereNotNull('year')->distinct()->orderBy('year', 'asc')->pluck('year');

        return view('venue', compact('artists', 'data', 'keyword', 'artistGroups', 'years'));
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
    public function show($id)
    {
        //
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
