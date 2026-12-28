@extends('layouts.app')
@section('title', 'Yuki Official - ' . $songs->title)

@section('og_title', $songs->title . ' - Yuki Official')
@section('og_description', 'Song ID: ' . $songs->id . ' - ' . $songs->title)
@section('og_type', 'music.song')

@section('content')
    @php
        // 2つ目のタブ（Yuki's / My Live Attendances）を開いているか。Analyze は Live Performances と同じ #・前後の曲
        $isSecondTab = $secondTab && $initialTab === $secondTab;
        $hasSongTabs = $secondTab || !empty($songStats);
    @endphp
    <div class="database-hero database-hero--detail">
        <div class="container" style="position: relative;">
            @include('database._breadcrumb', ['breadcrumbs' => [
            ['label' => 'Database', 'url' => '/database'],
            ['label' => $songs->artist->name, 'url' => route('database.artist', $songs->artist_id)],
            ['label' => 'Songs', 'url' => route('database.songs', $songs->artist_id)],
            ['label' => $songs->title],
        ]])
            <p class="database-subtitle" style="">
                <a href="{{ route('database.artist', $songs->artist_id) }}">{{ $songs->artist->name }}</a>
            </p>
            {{-- #（曲番）は選んでいるタブによって意味が変わる：Live Performances中はアーティスト内の
                 sort_order順位（常に存在、初期表示）。2つ目のタブ（未ログインなら存在しない）中は、
                 'yuki'なら対応するSlSongのid順位（まだSlSongに紐付いていなければ非表示）、
                 'mine'なら自分の参加記録内での初登場順（まだ聴いた記録がなければ非表示）。 --}}
            <p class="database-subtitle song-number-performances" style="{{ $isSecondTab ? 'display: none;' : '' }}"># {{ $songNumber }}</p>
            @if ($secondTabSongNumber)
                <p class="database-subtitle song-number-second" style="{{ $isSecondTab ? '' : 'display: none;' }}"># {{ $secondTabSongNumber }}</p>
            @endif
            <h1 class="database-title" style="">{{ $songs->title }}</h1>
            @include('db_songs._song_info', ['dbSong' => $songs])

            {{-- 見出しブロックの右下のアイコン：編集（管理画面のこの曲の編集へ。ライブのページと同じく Yuki でログインしているときだけ）と虫眼鏡（SP表示のみ） --}}
            <div class="database-hero-icons">
            @if (\App\Support\YukiSetlistRows::viewerIsYuki() || (auth('web')->check() && !auth('web')->user()->external_user_id))
                <a href="{{ route('filament.admin.resources.db-songs.edit', ['record' => $songs->id]) }}" class="database-edit-button" target="_blank" rel="noopener" aria-label="管理画面で編集" title="管理画面で編集">
                    <i class="fa-solid fa-pen"></i>
                </a>
            @endif
            {{-- 虫眼鏡アイコン（SP表示のみ）：押すとフォームが開き、ボタン自体は隠れる（セットリストの曲のページと同じ） --}}
            <button type="button" id="spSearchButtonSongs" class="sp" onclick="document.getElementById('spSearchButtonSongs').style.display='none'; document.getElementById('spSearchFormSongs').style.display='block';" style="background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; padding: 8px; border-radius: 50%; cursor: pointer; width: 36px; height: 36px; display: flex; align-items: center; justify-content: center;">
                <i class="fa-solid fa-magnifying-glass" style="font-size: 14px;"></i>
            </button>
            </div>

            {{-- 検索フォーム（SP表示） --}}
             <div class="sp" id="spSearchFormSongs" style="margin-top: 10px; display: none;">
                <div>
                    @livewire('database-song-search', ['artistId' => $songs->artist_id])
                    {{-- 閉じるボタン --}}
                    <div style="text-align: center; margin-top: 15px;">
                        <button type="button" onclick="document.getElementById('spSearchFormSongs').style.display='none'; document.getElementById('spSearchButtonSongs').style.display='flex';" style="background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; padding: 8px; border-radius: 50%; cursor: pointer; width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center;">
                            <i class="fa-solid fa-xmark" style="font-size: 16px;"></i>
                        </button>
                    </div>
                </div>
            </div>

            {{-- 検索フォーム（PC表示のみ） --}}
            <div class="database-search pc song-search-top-right" style="width: 320px; max-width: 320px;">
                <div>
                    @livewire('database-song-search', ['artistId' => $songs->artist_id])
                </div>
            </div>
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
        {{-- 表記・DOUBLE ENCORE の絞り込みは一覧のタブだけ（Analyze では隠す） --}}
        @if ($hasSongTabs)
            @include('songs._tabs', ['openTab' => $isSecondTab ? 'second' : $initialTab, 'songTabs' => array_values(array_filter([
                ['key' => 'performances', 'target' => 'live-performances-panel', 'label' => 'Live Performances', 'query' => null, 'number' => 'song-number-performances', 'nav' => 'song-nav-performances', 'keepTab' => true],
                $secondTab ? ['key' => 'second', 'target' => 'second-tab-panel', 'label' => $secondTabLabel, 'query' => 'mine', 'number' => 'song-number-second', 'nav' => 'song-nav-second', 'doubleEncore' => $secondTabSetlists->isNotEmpty()] : null,
                !empty($songStats) ? ['key' => 'analyze', 'target' => 'song-analyze-panel', 'label' => 'Analyze', 'query' => 'analyze', 'number' => 'song-number-performances', 'nav' => 'song-nav-performances', 'keepTab' => true, 'filters' => false] : null,
            ]))])
        @else
            <h3 style="margin-top: 0; margin-bottom: 15px;">Live Performances</h3>
        @endif

{{-- 表記の絞り込みは一覧のタブだけで使う（Analyze では隠す）ので、タブの下に置く --}}
        <div class="song-list-filters" @if ($initialTab === 'analyze') style="display: none;" @endif>
        @include('songs._title_filter', ['songTitle' => $songs->title, 'showDoubleEncoreToggle' => $isHikigatariArtist])
        </div>
        <div class="song-list-filters" @if ($initialTab === 'analyze') style="display: none;" @endif>
        @include('songs._double_encore_toggle', ['hideDoubleEncore' => $isSecondTab && $secondTabSetlists->isEmpty()])
        </div>
        <div id="live-performances-panel" style="display: {{ $initialTab !== 'performances' ? 'none' : 'block' }};">
            @include('songs._performance_tours', ['tourUrl' => fn ($tour) => route('live.show', ['id' => $tour->id, 'from' => 'song-' . $songs->id])])
        </div>

        @if ($secondTab)
        <div id="second-tab-panel" style="display: {{ $isSecondTab ? 'block' : 'none' }};">
            @if ($secondTabSetlists->isEmpty())
                <p style="color: #718096; text-align: center; margin: 0; padding: 0 0 25px;">参加記録がありません。</p>
            @else
                {{-- SlSetlist: date/title/venueを直接持つ --}}
                <table class="table table-striped count fixed-cols">
                    <thead>
                        <tr>
                            <th class="mobile col-no">#</th>
                            <th class="mobile col-date">開催日</th>
                            <th class="mobile">タイトル</th>
                            @if ($isHikigatariArtist)<th class="mobile col-icon" title="弾き語り（DOUBLE ENCORE）"><i class="fa-solid fa-guitar"></i></th>@endif
                            <th class="pc col-venue">会場</th>
                        </tr>
                    </thead>
                    <tbody>
                        @if ($secondTab === 'mine')
                            {{-- その人の参加記録（1公演1行）。日付・会場は参加記録のもの、タイトルは参加記録のページへ、会場はその人の My Setlists の会場の一覧へ --}}
                            @foreach ($secondTabAttendances as $attendance)
                                @php $attendedTourId = $attendance->dbSetlist->tour_id; @endphp
                                <tr data-titles="{{ json_encode($secondTabTitles[$attendedTourId] ?? [], JSON_UNESCAPED_UNICODE) }}" @if ($isHikigatariArtist && isset($hikigatariSecondTabIds[$attendedTourId]) && !isset($normalSecondTabIds[$attendedTourId])) data-double-encore-only="1" @endif>
                                    <td></td>
                                    <td class="td_date">{{ $attendance->attended_date?->format('Y.m.d') ?? '-' }}</td>
                                    <td class="td_title"><a href="{{ \App\Support\FromSong::url(route('mypage.attendances.show', $attendance), 'official', $songs->id) }}">{{ $attendance->dbSetlist->tour->title }}</a></td>
                                    @if ($isHikigatariArtist)@include('songs._hikigatari_cell', ['hikigatari' => isset($hikigatariSecondTabIds[$attendedTourId]), 'normal' => isset($normalSecondTabIds[$attendedTourId])])@endif
                                    <td class="pc">@if ($attendance->venue)<a href="{{ route('mypage.attendances.index', ($viewedUser ? ['user_id' => $viewedUser->id] : []) + ['venue' => $attendance->venue]) }}">{{ $attendance->venue }}</a>@endif</td>
                                </tr>
                            @endforeach
                        @else
                        @foreach ($secondTabSetlists as $setlist)
                            <tr data-titles="{{ json_encode($secondTabTitles[$setlist->id] ?? [], JSON_UNESCAPED_UNICODE) }}" @if ($isHikigatariArtist && isset($hikigatariSecondTabIds[$setlist->id]) && !isset($normalSecondTabIds[$setlist->id])) data-double-encore-only="1" @endif>
                                <td></td>
                                <td class="td_date">{{ date('Y.m.d', strtotime($setlist->date)) }}</td>
                                <td class="td_title"><a href="{{ route('setlists.show', $setlist->id) }}{{ $secondTab === 'yuki' ? '?from=song-' . $songs->id : '' }}">{{ $setlist->title }}</a></td>
                                @if ($isHikigatariArtist)@include('songs._hikigatari_cell', ['hikigatari' => isset($hikigatariSecondTabIds[$setlist->id]), 'normal' => isset($normalSecondTabIds[$setlist->id])])@endif
                                <td class="pc"><a href="{{ url('/venue?keyword=' . urlencode($setlist->venue)) }}">{{ $setlist->venue }}</a></td>
                            </tr>
                        @endforeach
                        @endif
                    </tbody>
                </table>
            @endif
        </div>
        @endif

        @if (!empty($songStats))
        <div id="song-analyze-panel" style="display: {{ $initialTab === 'analyze' ? 'block' : 'none' }};">
            @if (!empty($analyzeTitles))
                @include('songs._analyze_titles', ['analyzeTitles' => $analyzeTitles, 'initialTitle' => $initialTitle, 'listensLabel' => $listensLabel, 'analyzeFromSong' => ['kind' => 'official', 'id' => $songs->id]])
            @else
                @include('db_songs._analyze', ['songStats' => $songStats, 'songListens' => $songListens, 'listensLabel' => $listensLabel, 'analyzeFromSong' => ['kind' => 'official', 'id' => $songs->id]])
            @endif
        </div>
        @endif

        {{-- 前後リンクも#と同じくタブに応じて意味が変わる。'yuki'側は対応するDbSongをsort_order順
             にたどり、db_song_idで逆引きしたSlSongへリンクする。'mine'側は自分の参加記録内での
             初めて聴いた順の前後のDbSongへ直接リンクする（タブを切り替えたままページ間を
             移動できるようにするため）。未ログイン（$secondTabがnull）の場合はLive Performances
             のみなので、常にこちら（song-nav-performances）を表示する。 --}}
        <div class="song-nav-performances" style="display: {{ $isSecondTab ? 'none' : 'flex' }}; justify-content: space-between; margin-top: 40px; padding-bottom: 40px;">
            @if (isset($previous))
                <a href="{{ route('songs.show', array_filter(['id' => $previous->id, 'tab' => $initialTab === 'analyze' ? 'analyze' : null]) + $userParam) }}" rel="prev"
                    style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                    <i class="fa-solid fa-arrow-left" style="margin-right: 8px;"></i>
                    Previous
                </a>
            @else
                <div></div>
            @endif
            @if (isset($next))
                <a href="{{ route('songs.show', array_filter(['id' => $next->id, 'tab' => $initialTab === 'analyze' ? 'analyze' : null]) + $userParam) }}" rel="next"
                    style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                    Next
                    <i class="fa-solid fa-arrow-right" style="margin-left: 8px;"></i>
                </a>
            @endif
        </div>
        @if ($secondTabSongNumber)
            <div class="song-nav-second" style="display: {{ $isSecondTab ? 'flex' : 'none' }}; justify-content: space-between; margin-top: 40px; padding-bottom: 40px;">
                @if ($secondTabPrevious)
                    <a href="{{ $secondTab === 'mine' ? route('songs.show', ['id' => $secondTabPrevious->id, 'tab' => 'mine'] + $userParam) : url('/setlists/songs', $secondTabPrevious->id) }}" rel="prev"
                        style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                        <i class="fa-solid fa-arrow-left" style="margin-right: 8px;"></i>
                        Previous
                    </a>
                @else
                    <div></div>
                @endif
                @if ($secondTabNext)
                    <a href="{{ $secondTab === 'mine' ? route('songs.show', ['id' => $secondTabNext->id, 'tab' => 'mine'] + $userParam) : url('/setlists/songs', $secondTabNext->id) }}" rel="next"
                        style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                        Next
                        <i class="fa-solid fa-arrow-right" style="margin-left: 8px;"></i>
                    </a>
                @endif
            </div>
        @endif
            </div>
        </div>
    </div>
@endsection

{{-- Analyze の Stamp：スタンプ帳と同じく、画面に入ったら押し、タップで押し直す --}}
@if (!empty($songStamp) || !empty($songStampLists))
@section('page-script')
@include('stats._stamp_book_script')
@endsection
@endif
