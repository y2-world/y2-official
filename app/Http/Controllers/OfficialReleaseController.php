<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\OfficialRelease;
use App\Models\OfficialLyric;

class OfficialReleaseController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        //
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
        // 無い番号は 404（以前はエラー 500 になっていた）
        $discos = OfficialRelease::findOrFail($id);
        $lyrics = OfficialLyric::orderBy('id', 'asc')
            ->get();
        $previous = OfficialRelease::where('id', '<', $discos->id)->orderBy('id', 'desc')->first();
        $next = OfficialRelease::where('id', '>', $discos->id)->orderBy('id')->first();

        return view('official_releases.show', compact('discos', 'lyrics', 'previous', 'next'));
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
