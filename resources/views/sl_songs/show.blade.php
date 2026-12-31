@extends('layouts.app')
@section('title', 'Yuki Official - ' . $song->title)
@section('content')
    <div class="database-hero database-hero--detail">
        <div class="container" style="position: relative;">
            @include('database._breadcrumb', ['breadcrumbs' => [
                ['label' => "Yuki's Setlists", 'url' => '/setlists'],
                ['label' => $song->title],
            ]])
            {{-- #（曲番）は選んでいるタブによって意味が変わる：Yuki's Live Attendances中はsl_songs.id順
                 （常に存在、デフォルト表示）、Live Performances中はDbSong詳細と同じsort_order順位
                 （db_song_id未紐付けならLive Performancesタブ自体が無いので表示しない）。 --}}
            <p class="database-subtitle song-number-mine" style="{{ $initialTab === 'performances' ? 'display: none;' : '' }}">#{{ $songNumber }}</p>
            @if ($performanceSongNumber)
                <p class="database-subtitle song-number-performances" style="{{ $initialTab === 'performances' ? '' : 'display: none;' }}">#{{ $performanceSongNumber }}</p>
            @endif
            <h1 class="database-title" style="">{{ $song->title }}</h1>

            {{-- この曲のアーティスト表記名（グループのメンバーのソロ曲など）。アーティストのボタンより上に出す。
                 Database の曲に表記があるときは、そちらを優先する（下の曲の情報では出さない） --}}
            @php $songCredit = filled($dbSong?->credit) ? $dbSong->credit : $song->credit; @endphp
            @if (filled($songCredit))
                <p class="database-subtitle" style="margin-top: 0;">{{ $songCredit }}</p>
            @endif
            <div style="font-size: 1rem; color: rgba(255, 255, 255, 0.9); line-height: 1.8;">
                {{-- 歌った人の名前（それぞれのページへのリンク。ボタンにはしない。Database の曲のページと同じ文字のリンク）。2人以上で歌った曲（ふたりのステージなど）は全員 --}}
                @if ($song->artist)
                    <p class="database-subtitle" style="margin-top: 0;">
                        @foreach ($song->performers() as $performer)
                            @if (!$loop->first) / @endif<a href="{{ url('/setlists/artists', $performer->id) }}">{{ $performer->name }}</a>
                        @endforeach
                    </p>
                @endif
            </div>
            {{-- Database の曲に結び付いていれば、Database の曲のページと同じ曲の情報を出す --}}
            @if ($dbSong)
                @include('db_songs._song_info', ['dbSong' => $dbSong, 'hideCredit' => true])
            @endif

            {{-- 見出しブロックの右下のアイコン：編集（Database の曲のページと同じく、管理画面の Database の曲の編集へ。Database の曲につながっていない曲は Yuki's Setlists の曲の編集へ。
                 Yuki でログインしているときだけ）と虫眼鏡（SP表示のみ） --}}
            <div class="database-hero-icons">
            @if (\App\Support\YukiSetlistRows::viewerIsYuki() || (auth('web')->check() && !auth('web')->user()->external_user_id))
                <a href="{{ $dbSong ? route('filament.admin.resources.db-songs.edit', ['record' => $dbSong->id]) : route('filament.admin.resources.sl-songs.edit', ['record' => $song->id]) }}" class="database-edit-button" target="_blank" rel="noopener" aria-label="管理画面で編集" title="管理画面で編集">
                    <i class="fa-solid fa-pen"></i>
                </a>
            @endif
            {{-- 虫眼鏡アイコン（SP表示のみ）：押すとフォームが開き、ボタン自体は隠れる --}}
            <button type="button" id="spSearchButtonSetlistSong" class="sp" onclick="document.getElementById('spSearchButtonSetlistSong').style.display='none'; document.getElementById('spSearchFormSetlistSong').style.display='block';" style="background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; padding: 8px; border-radius: 50%; cursor: pointer; width: 36px; height: 36px; display: flex; align-items: center; justify-content: center;">
                <i class="fa-solid fa-magnifying-glass" style="font-size: 14px;"></i>
            </button>
            </div>

            {{-- 検索フォーム（SP表示） --}}
            <div class="sp" id="spSearchFormSetlistSong" style="margin-top: 10px; display: none;">
                <div>
                    @livewire('song-search')
                    {{-- 閉じるボタン --}}
                    <div style="text-align: center; margin-top: 15px;">
                        <button type="button" onclick="document.getElementById('spSearchFormSetlistSong').style.display='none'; document.getElementById('spSearchButtonSetlistSong').style.display='inline-flex';" style="background: rgba(255, 255, 255, 0.2); border: 1px solid rgba(255, 255, 255, 0.3); color: white; padding: 8px; border-radius: 50%; cursor: pointer; width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center;">
                            <i class="fa-solid fa-xmark" style="font-size: 16px;"></i>
                        </button>
                    </div>
                </div>
            </div>

            {{-- 検索フォーム（PC表示のみ） --}}
            <div class="database-search pc song-search-top-right">
                <div>
                    @livewire('song-search')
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
                {{-- 最初のタブは Yuki's Live Attendances（URL の ?tab= なし）。Analyze の #・Previous/Next は Yuki's Live Attendances と同じ。
                     タブ名は、Yuki 本人のアカウントでログインしているときは「Live Attendances」（Yuki's を付けない。Database の曲のページと同じ）、ほかの人・ログインしていないときは「Yuki's Live Attendances」（中身は Yuki の記録なので） --}}
                @include('songs._tabs', ['openTab' => $initialTab, 'songTabs' => array_values(array_filter([
                    $hasLivePerformancesTab ? ['key' => 'performances', 'target' => 'live-performances-panel', 'label' => 'Live Performances', 'query' => 'performances', 'number' => 'song-number-performances', 'nav' => 'song-nav-performances'] : null,
                    ['key' => 'mine', 'target' => 'second-tab-panel', 'label' => auth('external')->user()?->is_yuki ? 'Live Attendances' : "Yuki's Live Attendances", 'query' => null, 'number' => 'song-number-mine', 'nav' => 'song-nav-mine', 'keepTab' => true, 'doubleEncore' => $setlists->isNotEmpty()],
                    $hasAnalyzeTab ? ['key' => 'analyze', 'target' => 'song-analyze-panel', 'label' => 'Analyze', 'query' => 'analyze', 'number' => 'song-number-mine', 'nav' => 'song-nav-mine', 'keepTab' => true, 'filters' => false] : null,
                ]))])

{{-- 表記の絞り込みは一覧のタブだけで使う（Analyze では隠す）ので、タブの下に置く --}}
                <div class="song-list-filters" @if ($initialTab === 'analyze') style="display: none;" @endif>
                @include('songs._title_filter', ['songTitle' => $song->title, 'showDoubleEncoreToggle' => $isHikigatariArtist])
                </div>
                <div class="song-list-filters" @if ($initialTab === 'analyze') style="display: none;" @endif>
                @include('songs._double_encore_toggle', ['hideDoubleEncore' => $initialTab === 'mine' && $setlists->isEmpty()])
                </div>
                @if ($hasLivePerformancesTab)
                    <div id="live-performances-panel" style="display: {{ $initialTab === 'performances' ? 'block' : 'none' }};">
                        @include('songs._performance_tours', ['tours' => $performanceTours, 'tourUrl' => fn ($tour) => route('live.show', ['id' => $tour->id, 'from' => 'song-' . $song->db_song_id])])
                    </div>
                @endif

                @if ($hasAnalyzeTab)
                    <div id="song-analyze-panel" style="display: {{ $initialTab === 'analyze' ? 'block' : 'none' }};">
                        @if (!empty($analyzeTitles))
                            @include('songs._analyze_titles', ['analyzeTitles' => $analyzeTitles, 'initialTitle' => $initialTitle, 'listensLabel' => "Yuki's Listens", 'analyzeFromSong' => ['kind' => 'official', 'id' => (int) $song->db_song_id, 'slsong' => $song->id]])
                        @else
                            @include('db_songs._analyze', ['songStats' => $songStats, 'songListens' => $songListens, 'listensLabel' => "Yuki's Listens", 'analyzeFromSong' => ['kind' => 'official', 'id' => (int) $song->db_song_id, 'slsong' => $song->id]])
                        @endif
                    </div>
                @endif

                <div id="second-tab-panel" style="display: {{ $initialTab === 'mine' ? 'block' : 'none' }};">
                    @if ($setlists->isEmpty())
                        <p style="color: #718096; text-align: center; margin: 0; padding: 0 0 25px;">参加記録がありません。</p>
                    @else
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
                                @foreach ($setlists as $setlist)
                                    <tr data-titles="{{ json_encode($setlistTitles[$setlist->id] ?? [], JSON_UNESCAPED_UNICODE) }}" @if ($isHikigatariArtist && isset($hikigatariSetlistIds[$setlist->id]) && !isset($normalSetlistIds[$setlist->id])) data-double-encore-only="1" @endif>
                                        <td></td>
                                        <td class="td_date">{{ date('Y.m.d', strtotime($setlist->date)) }}</td>
                                        <td class="td_title"><a
                                                href="{{ route('setlists.show', $setlist->id) }}?from=slsong-{{ $song->id }}">{{ $setlist->title }}</a></td>
                                            @if ($isHikigatariArtist)@include('songs._hikigatari_cell', ['hikigatari' => isset($hikigatariSetlistIds[$setlist->id]), 'normal' => isset($normalSetlistIds[$setlist->id])])@endif
                                        <td class="pc"><a
                                                href="{{ url('/venue?keyword=' . urlencode($setlist->venue)) }}">{{ $setlist->venue }}</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>

                {{-- 前後リンクも#と同じくタブに応じて意味が変わる。Live Performances側は
                     対応するDbSongをsort_order順にたどり、db_song_idで逆引きしたSlSongへリンクする
                     （タブを切り替えたままページ間を移動できるようにするため）。 --}}
                <div class="song-nav-mine" style="display: {{ $initialTab === 'performances' ? 'none' : 'flex' }}; justify-content: space-between; margin-top: 40px; padding-bottom: 40px;">
                    @if (isset($previous))
                        <a href="{{ url('/setlists/songs', $previous->id) . ($initialTab === 'analyze' ? '?tab=analyze' : '') }}" rel="prev"
                            style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                            <i class="fa-solid fa-arrow-left" style="margin-right: 8px;"></i>
                            Previous
                        </a>
                    @else
                        <div></div>
                    @endif
                    @if (isset($next))
                        <a href="{{ url('/setlists/songs', $next->id) . ($initialTab === 'analyze' ? '?tab=analyze' : '') }}" rel="next"
                            style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                            Next
                            <i class="fa-solid fa-arrow-right" style="margin-left: 8px;"></i>
                        </a>
                    @endif
                </div>
                @if ($performanceSongNumber)
                    {{-- Previous/Nextの出現判定は常にDbSong基準（本来の並び順）で行う。リンク先は
                         対応するSlSongがあればそちらへ（タブの中に留まれる）、無ければDbSong詳細
                         ページへフォールバックする（まだ「聴いた記録」がない曲でも先には進める）。 --}}
                    <div class="song-nav-performances" style="display: {{ $initialTab === 'performances' ? 'flex' : 'none' }}; justify-content: space-between; margin-top: 40px; padding-bottom: 40px;">
                        @if ($performancePreviousDbSong)
                            <a href="{{ $performancePreviousSlSong ? url('/setlists/songs', $performancePreviousSlSong->id) . '?tab=performances' : route('songs.show', ['id' => $performancePreviousDbSong->id, 'tab' => 'performances']) }}" rel="prev"
                                style="display: inline-flex; align-items: center; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 25px; text-decoration: none; font-weight: 500; transition: all 0.3s ease;">
                                <i class="fa-solid fa-arrow-left" style="margin-right: 8px;"></i>
                                Previous
                            </a>
                        @else
                            <div></div>
                        @endif
                        @if ($performanceNextDbSong)
                            <a href="{{ $performanceNextSlSong ? url('/setlists/songs', $performanceNextSlSong->id) . '?tab=performances' : route('songs.show', ['id' => $performanceNextDbSong->id, 'tab' => 'performances']) }}" rel="next"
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

@section('page-script')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            console.log('=== Setlist Songs Page Script Loaded ===');
            console.log('Livewire available:', typeof Livewire !== 'undefined');
            console.log('Alpine available:', typeof Alpine !== 'undefined');

            // Livewireコンポーネントが読み込まれたか確認
            setTimeout(function() {
                const searchInputs = document.querySelectorAll('.database-search-input');
                console.log('Search inputs found:', searchInputs.length);
                searchInputs.forEach(function(input, index) {
                    console.log('Input ' + index + ':', input);
                    console.log('Input has x-data:', input.closest('[x-data]') !== null);
                });
            }, 1000);
        });
    </script>
    {{-- Analyze の Stamp：Database の曲のページと同じく、画面に入ったら押し、タップで押し直す --}}
    @if (!empty($songStamp) || !empty($songStampLists))
        @include('stats._stamp_book_script')
    @endif
@endsection
