@extends('layouts.app')
@section('title', 'Yuki Official - ' . $song->title)

@section('content')
    <div class="database-hero database-hero--detail">
        <div class="container" style="position: relative;">
            @include('database._breadcrumb', ['breadcrumbs' => [
                ['label' => 'My Page', 'url' => route('mypage.index')],
                ['label' => $song->artist->name, 'url' => route('mypage.user_artists.show', $song->user_artist_id)],
                ['label' => $song->title],
            ]])
            <p class="database-subtitle">
                <a href="{{ route('mypage.user_artists.show', $song->user_artist_id) }}">{{ $song->artist->name }}</a>
            </p>
            {{-- #（曲番）は選んでいるタブによって意味が変わる：Live Performances中はアーティスト内の
                 sort_order順位（常に存在）、My Live Attendances中は自分の参加記録での初登場順
                 （自分がまだ聴いた記録がなければ非表示）。両方をあらかじめ用意し、タブ切り替えJSで出し分ける。 --}}
            <p class="database-subtitle song-number-performances" style="{{ $secondTab === 'mine' ? 'display: none;' : '' }}"># {{ $songNumber }}</p>
            @if ($songNumberMine)
                <p class="database-subtitle song-number-mine" style="{{ $secondTab === 'mine' ? '' : 'display: none;' }}"># {{ $songNumberMine }}</p>
            @endif
            <h1 class="database-title">{{ $song->title }}</h1>
            {{-- ほかの人との曲は、曲名の下にアーティスト表記（公式の曲のページと同じ） --}}
            @if ($song->credit)
                <p class="database-subtitle" style="margin-top: 0;">{{ $song->credit }}</p>
            @endif
            {{-- 入っているシングル・アルバム（公式の曲のページと同じ） --}}
            @php
                $single = $song->singleFromTracklist;
                $album = $song->albumFromTracklist;
            @endphp
            @if ($single)
                <p class="database-subtitle" style="font-weight: 400;"><strong>Single:</strong> <a href="{{ route('mypage.user_singles.show', $single->id) }}" style="color: white; text-decoration: underline;">{{ $single->title }}</a></p>
                @if ($single->date)
                    <p class="database-subtitle">Release: {{ $single->date->format('Y.m.d') }}</p>
                @endif
            @endif
            @if ($album)
                <p class="database-subtitle" style="font-weight: 400;"><strong>Album:</strong> <a href="{{ route('mypage.user_albums.show', $album->id) }}" style="color: white; text-decoration: underline;">{{ $album->title }}</a></p>
                @if ($album->date)
                    <p class="database-subtitle">Release: {{ $album->date->format('Y.m.d') }}</p>
                @endif
            @elseif (\App\Models\UserAlbum::where('user_artist_id', $song->user_artist_id)->exists())
                {{-- アルバムを1枚も登録していないアーティストでは出さない --}}
                <p class="database-subtitle">アルバム未収録</p>
            @endif
            @if ($song->text)
                <p class="database-subtitle" style="margin-top: 8px;">{{ $song->text }}</p>
            @endif
        </div>
    </div>

    <div class="container database-year-content">
        <div class="row justify-content-center">
        <div class="col-xl-9">
        <style>
            @media (max-width: 768px) {
                .song-performance-tabs {
                    justify-content: center;
                }
            }
        </style>
        {{-- 別表記で演奏されたことがある曲は、公式の楽曲ページと同じく「All / 表記1 / 表記2」で絞り込む（Analyze では隠す） --}}
        {{-- タブは Database の曲のページと共通（songs._tabs）。Analyze の #・Previous/Next は Live Performances と同じ --}}
        @include('songs._tabs', ['openTab' => $secondTab, 'songTabs' => array_values(array_filter([
            ['key' => 'performances', 'target' => 'live-performances-panel', 'label' => 'Live Performances', 'query' => null, 'number' => 'song-number-performances', 'nav' => 'song-nav-performances', 'keepTab' => true],
            ['key' => 'mine', 'target' => 'second-tab-panel', 'label' => $secondTabLabel, 'query' => 'mine', 'number' => 'song-number-mine', 'nav' => 'song-nav-mine'],
            $songStats ? ['key' => 'analyze', 'target' => 'song-analyze-panel', 'label' => 'Analyze', 'query' => 'analyze', 'number' => 'song-number-performances', 'nav' => 'song-nav-performances', 'keepTab' => true, 'filters' => false] : null,
        ]))])
{{-- 表記の絞り込みは一覧のタブだけで使う（Analyze では隠す）ので、タブの下に置く --}}
        <div class="song-list-filters" @if ($secondTab === 'analyze') style="display: none;" @endif>
        @include('songs._title_filter', ['songTitle' => $song->title])
        </div>

        <div id="live-performances-panel" style="display: {{ $secondTab === 'performances' ? 'block' : 'none' }};">
            @include('songs._performance_tours', ['tourUrl' => fn ($tour) => route('mypage.user_concerts.show', ['id' => $tour->id, 'from' => 'song-' . $song->id])])
        </div>

        @if ($songStats)
        <div id="song-analyze-panel" style="display: {{ $secondTab === 'analyze' ? 'block' : 'none' }};">
            @include('db_songs._analyze', ['songStats' => $songStats, 'songListens' => $songListens, 'listensLabel' => $listensLabel, 'analyzeTourUrl' => fn ($id) => route('mypage.user_concerts.show', $id), 'analyzeFromSong' => ['kind' => 'user', 'id' => $song->id]])
        </div>
        @endif

        <div id="second-tab-panel" style="display: {{ $secondTab === 'mine' ? 'block' : 'none' }};">
            @if ($secondTabAttendances->isEmpty())
                <p style="color: #718096; text-align: center; margin: 0; padding: 0 0 25px;">参加記録がありません。</p>
            @else
                <table class="table table-striped count">
                    <thead>
                        <tr>
                            <th class="mobile">#</th>
                            <th class="mobile">開催日</th>
                            <th class="mobile">タイトル</th>
                            <th class="pc">会場</th>
                        </tr>
                    </thead>
                    <tbody>
                        {{-- その人の参加記録（1公演1行）。日付・会場は参加記録のもの、タイトルは参加記録のページへ、会場はその人の My Setlists の会場の一覧へ --}}
                        @foreach ($secondTabAttendances as $attendance)
                            <tr data-titles="{{ json_encode($secondTabTitles[$attendance->userSetlist->user_concert_id] ?? [], JSON_UNESCAPED_UNICODE) }}">
                                <td></td>
                                <td class="td_date">{{ $attendance->attended_date?->format('Y.m.d') ?? '-' }}</td>
                                <td class="td_title"><a href="{{ \App\Support\FromSong::url(route('mypage.attendances.show', $attendance), 'user', $song->id) }}">{{ $attendance->userSetlist->concert->title }}</a></td>
                                <td class="pc">@if ($attendance->venue)<a href="{{ route('mypage.attendances.index', ($viewedUser ? ['user_id' => $viewedUser->id] : []) + ['venue' => $attendance->venue]) }}">{{ $attendance->venue }}</a>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        {{-- 前後リンクも#と同じくタブに応じて意味が変わる（Live Performances: sort_order順、
             My Live Attendances: 初めて聴いた順）。両パターンを用意しJSで出し分ける。 --}}
        <div class="song-nav-performances" style="display: {{ $secondTab === 'mine' ? 'none' : 'flex' }}; justify-content: space-between; margin-top: 40px; padding-bottom: 40px;">
            @if ($previous)
                <a href="{{ route('mypage.user_songs.show', ['id' => $previous->id, 'tab' => $secondTab === 'analyze' ? 'analyze' : 'performances'] + $userParam) }}" rel="prev"
                   style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                    <i class="fa-solid fa-arrow-left" style="margin-right: 8px;"></i>
                    Previous
                </a>
            @else
                <div></div>
            @endif
            @if ($next)
                <a href="{{ route('mypage.user_songs.show', ['id' => $next->id, 'tab' => $secondTab === 'analyze' ? 'analyze' : 'performances'] + $userParam) }}" rel="next"
                   style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                    Next
                    <i class="fa-solid fa-arrow-right" style="margin-left: 8px;"></i>
                </a>
            @endif
        </div>
        <div class="song-nav-mine" style="display: {{ $secondTab === 'mine' ? 'flex' : 'none' }}; justify-content: space-between; margin-top: 40px; padding-bottom: 40px;">
            @if ($previousMine)
                <a href="{{ route('mypage.user_songs.show', ['id' => $previousMine->id, 'tab' => 'mine'] + $userParam) }}" rel="prev"
                   style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                    <i class="fa-solid fa-arrow-left" style="margin-right: 8px;"></i>
                    Previous
                </a>
            @else
                <div></div>
            @endif
            @if ($nextMine)
                <a href="{{ route('mypage.user_songs.show', ['id' => $nextMine->id, 'tab' => 'mine'] + $userParam) }}" rel="next"
                   style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                    Next
                    <i class="fa-solid fa-arrow-right" style="margin-left: 8px;"></i>
                </a>
            @endif
        </div>
        </div>
        </div>
    </div>
@endsection

{{-- Analyze の Stamp：Database の曲のページと同じく、画面に入ったら押し、タップで押し直す --}}
@if (!empty($songStamp) || !empty($songStampLists))
@section('page-script')
@include('stats._stamp_book_script')
@endsection
@endif
